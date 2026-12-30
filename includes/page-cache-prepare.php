<?php
/**
 * Cache delle pagine (oc:9252): le poche pagine principali che il sito tiene pronte senza aspettare una visita. Le dichiara il tema con
 * la chiave `prepare` del filtro `wmwp_page_cache_config`; di base è la home. Si preparano poco dopo uno svuotamento e dopo ogni
 * pulizia, quindi anche dopo la mezzanotte. Le altre pagine si calcolano quando qualcuno le chiede.
 *
 * @package wp-package
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Quante pagine al massimo: tenere pronto tutto il sito costerebbe più delle visite
const WMWP_PAGE_CACHE_PREPARE_MAX = 10;
// Secondi fra uno svuotamento e la preparazione: chi salva un contenuto scrive più volte di seguito
const WMWP_PAGE_CACHE_PREPARE_AFTER = 5;
// Secondi fra due preparazioni chieste da uno svuotamento
const WMWP_PAGE_CACHE_PREPARE_EVERY = 60;
// Secondi di pausa dopo ogni calcolo; se il calcolo è durato di più, la pausa dura quanto lui
const WMWP_PAGE_CACHE_PREPARE_PAUSE = 0.5;
// Una pagina che ci mette più secondi dice che il server è lento: si lascia stare
const WMWP_PAGE_CACHE_PREPARE_SLOW = 5;
// Secondi in tutto: nella stessa richiesta aspettano gli altri lavori di WP-Cron
const WMWP_PAGE_CACHE_PREPARE_TOTAL = 30;

/** Programma la preparazione dopo uno svuotamento. Gli svuotamenti vicini ne programmano una sola. */
function wmwp_page_cache_plan_prepare(): void {
	if ( ! wmwp_page_cache_is_enabled() || wmwp_page_cache_is_stopped() || wp_next_scheduled( WMWP_PAGE_CACHE_PREPARE_HOOK ) ) {
		return;
	}
	$last = (int) @filemtime( wmwp_page_cache_dir() . '/prepared' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	wp_schedule_single_event( max( time() + WMWP_PAGE_CACHE_PREPARE_AFTER, $last + WMWP_PAGE_CACHE_PREPARE_EVERY ), WMWP_PAGE_CACHE_PREPARE_HOOK );
}

/**
 * Prepara le pagine dichiarate che non hanno una copia valida. Serve una richiesta vera, come quella di WP-Cron: la copia vale per
 * l'host e il protocollo con cui si chiede, e da WP-CLI non ci sono.
 */
function wmwp_page_cache_prepare(): void {
	$home = (array) wp_parse_url( (string) get_option( 'home' ) );
	$host = strtolower( ( $home['host'] ?? '' ) . ( isset( $home['port'] ) ? ':' . $home['port'] : '' ) );
	if ( ! wmwp_page_cache_is_enabled() || wmwp_page_cache_is_stopped() || 'cli' === PHP_SAPI || empty( $_SERVER['SERVER_ADDR'] ) || strtolower( (string) ( $_SERVER['HTTP_HOST'] ?? '' ) ) !== $host || is_ssl() !== ( 'https' === ( $home['scheme'] ?? '' ) ) ) {
		return;
	}
	require_once __DIR__ . '/page-cache-serve.php';
	$lock = wmwp_page_cache_lock( 'prepare' );
	if ( null === $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
		return;
	}
	wmwp_page_cache_write( wmwp_page_cache_dir() . '/prepared', '' );
	wmwp_page_cache_prepare_each( (array) ( wmwp_page_cache_conf()['prepare'] ?? [] ), 'wmwp_page_cache_prepare_page' );
	flock( $lock, LOCK_UN );
}
add_action( WMWP_PAGE_CACHE_PREPARE_HOOK, 'wmwp_page_cache_prepare' );

/**
 * Una pagina alla volta, con una pausa dopo ogni calcolo. Ci si ferma se il server è lento o non risponde: ci riprova la pulizia dopo.
 *
 * @param list<string>             $paths
 * @param callable(string): ?float $ask   Chiede una pagina e dice quanti secondi ci ha messo: 0 se era già pronta, null se non è arrivata.
 * @return int Quante pagine si sono calcolate.
 */
function wmwp_page_cache_prepare_each( array $paths, callable $ask ): int {
	$end   = microtime( true ) + WMWP_PAGE_CACHE_PREPARE_TOTAL;
	$count = 0;
	foreach ( $paths as $path ) {
		$took = $ask( $path );
		if ( null === $took || $took > WMWP_PAGE_CACHE_PREPARE_SLOW ) {
			break;
		}
		if ( $took > 0 ) {
			++$count;
			usleep( (int) ( 1000000 * max( WMWP_PAGE_CACHE_PREPARE_PAUSE, $took ) ) );
		}
		if ( microtime( true ) > $end ) {
			break;
		}
	}
	return $count;
}

/** Chiede una pagina al server come farebbe una visita, se la sua copia non vale più. */
function wmwp_page_cache_prepare_page( string $path ): ?float {
	$request = wmwp_page_cache_request(
		[
			'REQUEST_METHOD' => 'GET',
			'REQUEST_URI'    => $path,
		] + $_SERVER,
		[],
		wmwp_page_cache_conf()
	);
	if ( isset( $request['bypass'] ) || null !== wmwp_page_cache_find( $request['key'] ) ) {
		return 0.0;
	}
	$start  = microtime( true );
	$socket = wmwp_page_cache_call_self( $request['uri'] );
	if ( null === $socket ) {
		return null;
	}
	// La risposta si legge fino in fondo: la copia si salva alla fine del calcolo
	stream_set_timeout( $socket, 2 * WMWP_PAGE_CACHE_PREPARE_SLOW );
	do {
		$is_open = false !== fread( $socket, 65536 ) && ! feof( $socket ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	} while ( $is_open && ! stream_get_meta_data( $socket )['timed_out'] );
	fclose( $socket ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return microtime( true ) - $start;
}
