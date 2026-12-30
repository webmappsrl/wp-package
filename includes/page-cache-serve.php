<?php
/**
 * Cache delle pagine (oc:9252): la parte che gira a ogni visita, chiamata da `wp-content/advanced-cache.php` prima che WordPress
 * parta. Se c'è una copia valida la serve e finisce qui; altrimenti lascia calcolare la pagina, una visita per volta, e la salva.
 *
 * Ogni risposta dice com'è andata: `X-WMWP-Cache: hit` (dalla copia), `stale` (dalla copia di prima, mentre un'altra visita calcola
 * quella nuova), `miss` (calcolata) o `bypass; <motivo>` (non passa dalla cache); con `miss`, `X-WMWP-Cache-Saved: yes` o
 * `no; <motivo>`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/page-cache-engine.php';
require_once __DIR__ . '/page-cache-watch.php';

// Secondi di attesa per una pagina che sta calcolando un'altra visita; poi si calcola lo stesso
const WMWP_PAGE_CACHE_WAIT = 15;
// Secondi dall'inizio di un calcolo in cui chi arriva riceve la copia di prima; poi aspetta
const WMWP_PAGE_CACHE_PREVIOUS_FOR = 10;
// Secondi dopo i quali non si aspetta più il turno, se la copia arrivata è già superata
const WMWP_PAGE_CACHE_STALE_WAIT = 2;
// Secondi in cui una pagina che non si può salvare si calcola senza mettere in fila le visite
const WMWP_PAGE_CACHE_REFUSED_AGE = 30;
// Una pagina più corta è un errore
const WMWP_PAGE_CACHE_MIN_LENGTH = 500;
// Secondi fra due partenze di WP-Cron: almeno una ogni minuto, e al massimo una ogni dieci secondi quando c'è un lavoro in ritardo
const WMWP_PAGE_CACHE_CRON_EVERY = 60;
const WMWP_PAGE_CACHE_CRON_LEAST = 10;

// Dove un proxy scrive l'indirizzo di chi visita
const WMWP_PAGE_CACHE_VISITOR_HEADERS = [ 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP' ];

/** Serve la copia della pagina chiesta e finisce la richiesta, oppure prepara il salvataggio di quella che si calcola. */
function wmwp_page_cache_serve(): void {
	$conf = wmwp_page_cache_conf();
	if ( 'cli' === PHP_SAPI || ! $conf ) {
		return;
	}
	wmwp_page_cache_watch();
	add_action( 'plugins_loaded', 'wmwp_page_cache_check_plugin', -9999 );
	if ( '' === wmwp_page_cache_generation() ) {
		wmwp_page_cache_clear( 'start' );
	}
	$request = wmwp_page_cache_request( $_SERVER, $_COOKIE, $conf );
	if ( isset( $request['bypass'] ) ) {
		header( 'X-WMWP-Cache: bypass; ' . $request['bypass'] );
		return;
	}
	$copy = wmwp_page_cache_find( $request['key'] );
	if ( null !== $copy && '' === $copy['refused'] ) {
		wmwp_page_cache_send( $copy );
	}
	if ( 'HEAD' === $_SERVER['REQUEST_METHOD'] ) {
		header( 'X-WMWP-Cache: bypass; head' );
		return;
	}
	if ( null === $copy ) {
		if ( '?' === wmwp_page_cache_code_state() || '?' === wmwp_page_cache_db_state() ) {
			header( 'X-WMWP-Cache: bypass; check-failed' ); // Le copie non si possono usare: aspettare il proprio turno non serve
			return;
		}
		$since = time();
		$lock  = wmwp_page_cache_lock( 'page-' . substr( $request['key'], 0, 3 ) );
		if ( null === $lock ) {
			header( 'X-WMWP-Cache: bypass; lock' );
			return;
		}
		$waited = false;
		$copy   = wmwp_page_cache_wait( $lock, $request['key'], $waited );
		if ( null !== $copy ) {
			flock( $lock, LOCK_UN );
			$lock = null;
			if ( '' === $copy['refused'] ) {
				wmwp_page_cache_send( $copy );
			}
		} elseif ( $waited && ( time() - $since >= WMWP_PAGE_CACHE_STALE_WAIT || ! wmwp_page_cache_is_written( $request['key'], $since ) ) ) {
			// Chi l'aveva prima non ha potuto scrivere niente, o ha scritto una copia già superata e si aspetta da un po', per
			// esempio durante un'importazione: in fila aspetterebbero tutti per niente
			flock( $lock, LOCK_UN );
			$lock = null;
		}
		// Il lucchetto si lascia da solo alla fine della richiesta
		$GLOBALS['wmwp_page_cache']['lock'] = $lock;
	}
	wmwp_page_cache_compute( $request );
}

/**
 * Il plugin non è stato caricato, anche se i suoi file ci sono: disattivato senza avvisare (aggiornamento dal pannello, elenco
 * cambiato nel database) o con un errore. Nessuno seguirebbe più le modifiche, quindi la cache si toglie; quando il plugin torna la
 * rimette lui. Durante un'installazione o nella modalità di ripristino manca solo a questa richiesta.
 */
function wmwp_page_cache_check_plugin(): void {
	if ( ! function_exists( 'wmwp_page_cache_sync' ) && ! wp_installing() && ! wp_is_recovery_mode() ) {
		wmwp_page_cache_remove();
	}
}

/** Copia valida di una pagina, controllata per intero: file, database e dati dello shard. */
function wmwp_page_cache_find( string $key ): ?array {
	$copy = wmwp_page_cache_load( $key );
	if ( null === $copy ) {
		return null;
	}
	$database = wmwp_page_cache_db_state();
	if ( '?' === $database || $database !== $copy['db'] ) {
		return null;
	}
	return '' !== $copy['refused'] || wmwp_page_cache_sources_ok( (array) $copy['sources'] ) ? $copy : null;
}

/**
 * Aspetta il turno per calcolare una pagina. Se nel frattempo un'altra visita l'ha salvata la restituisce; se la sta calcolando da
 * poco restituisce subito la copia di prima, con `is_previous`.
 *
 * @param resource $lock
 * @param bool     $waited Diventa vero se c'era già un'altra visita.
 */
function wmwp_page_cache_wait( $lock, string $key, bool &$waited ): ?array {
	$end = microtime( true ) + WMWP_PAGE_CACHE_WAIT;
	while ( ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
		$waited = true;
		$copy   = time() - wmwp_page_cache_started( $key ) <= WMWP_PAGE_CACHE_PREVIOUS_FOR ? wmwp_page_cache_previous( $key ) : null;
		if ( null !== $copy ) {
			// Chi calcola può averla appena scritta: allora è quella nuova
			return wmwp_page_cache_find( $key ) ?? [
				'is_previous' => true,
				'refused'     => '',
			] + $copy;
		}
		usleep( 25000 );
		$copy = wmwp_page_cache_find( $key );
		if ( null !== $copy || microtime( true ) >= $end ) {
			return $copy;
		}
	}
	$copy = $waited ? wmwp_page_cache_find( $key ) : null;
	if ( null === $copy && 0 === wmwp_page_cache_started( $key ) ) {
		ftruncate( $lock, 0 );
		fwrite( $lock, $key . ' ' . time() ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	return $copy;
}

/**
 * Quando è cominciato il calcolo di una pagina; 0 se chi ha il lucchetto ne sta calcolando un'altra. Lo toglie chi arriva in fondo: dopo
 * un calcolo interrotto resta l'ora del primo, e la copia di prima non si mostra più a lungo del dovuto.
 */
function wmwp_page_cache_started( string $key ): int {
	$mark = explode( ' ', (string) @file_get_contents( wmwp_page_cache_dir() . '/lock/page-' . substr( $key, 0, 3 ) ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	return $key === $mark[0] ? (int) ( $mark[1] ?? 0 ) : 0;
}

/** Dal momento dato qualcuno ha scritto la copia di questa pagina, o il motivo per cui non si salva; può già non valere più. */
function wmwp_page_cache_is_written( string $key, int $since ): bool {
	clearstatcache();
	$file = wmwp_page_cache_file( $key );
	return max( (int) @filemtime( $file ), (int) @filemtime( $file . WMWP_PAGE_CACHE_REFUSED_SUFFIX ) ) >= $since; // phpcs:ignore WordPress.PHP.NoSilencedErrors
}

/** Chi chiede la pagina ha già quella con questa impronta. */
function wmwp_page_cache_is_known( string $etag ): bool {
	$known = array_map( 'trim', explode( ',', (string) ( $_SERVER['HTTP_IF_NONE_MATCH'] ?? '' ) ) );
	return in_array( '"' . $etag . '"', array_map( 'wmwp_page_cache_etag_print', $known ), true );
}

/** Manda una copia e finisce la richiesta. A chi ha già la stessa pagina manda solo la conferma (304). */
function wmwp_page_cache_send( array $copy ): void {
	$is_known = wmwp_page_cache_is_known( $copy['etag'] );
	http_response_code( $is_known ? 304 : 200 );
	foreach ( (array) $copy['headers'] as $header ) {
		header( $header, false );
	}
	header( 'X-WMWP-Cache: ' . ( isset( $copy['is_previous'] ) ? 'stale' : 'hit' ) );
	header( 'Vary: Accept-Encoding', false );
	header( 'ETag: W/"' . $copy['etag'] . '"' );
	if ( ! preg_grep( '/^cache-control:/i', (array) $copy['headers'] ) ) {
		header( 'Cache-Control: no-cache' ); // Il browser tiene la pagina, ma ogni volta chiede se vale ancora
	}
	$body = $copy['body'];
	if ( $is_known ) {
		$body = '';
	} elseif ( preg_match( '/\bgzip\b(?!\s*;\s*q=0(?:\.0*)?\s*(?:,|$))/i', (string) ( $_SERVER['HTTP_ACCEPT_ENCODING'] ?? '' ) ) ) {
		@ini_set( 'zlib.output_compression', '0' ); // phpcs:ignore WordPress.PHP -- già compressa
		header( 'Content-Encoding: gzip' );
		header( 'Content-Length: ' . strlen( $body ) );
	} else {
		$body = (string) gzdecode( $body );
	}
	if ( 'HEAD' !== $_SERVER['REQUEST_METHOD'] ) {
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- la pagina già calcolata da WordPress
		flush();
	}
	wmwp_page_cache_start_cron();
	exit;
}

/**
 * Fa partire WP-Cron, che di solito parte con le pagine calcolate: con tutte le pagine pronte i lavori programmati si
 * fermerebbero. Non si aspetta la risposta.
 */
function wmwp_page_cache_start_cron(): void {
	$path = (string) ( wmwp_page_cache_conf()['cron_path'] ?? '' );
	if ( '' === $path || empty( $_SERVER['SERVER_ADDR'] ) || ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
		return;
	}
	$dir  = wmwp_page_cache_dir();
	$last = (int) @filemtime( $dir . '/cron-last' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	$next = (int) @file_get_contents( $dir . '/cron-next' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	$wait = $next > 0 && $next <= time() ? WMWP_PAGE_CACHE_CRON_LEAST : WMWP_PAGE_CACHE_CRON_EVERY;
	if ( time() - $last < $wait ) {
		return;
	}
	$lock = wmwp_page_cache_lock( 'cron' );
	if ( null === $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) || ! wmwp_page_cache_write( $dir . '/cron-last', '' ) ) {
		return;
	}
	$socket = wmwp_page_cache_call_self( $path );
	if ( null !== $socket ) {
		fclose( $socket ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
}

/**
 * Chiede un indirizzo del sito al server stesso, con lo stesso host e lo stesso protocollo della richiesta in corso.
 *
 * @return resource|null Connessione da cui arriva la risposta; null se il server non risponde.
 */
function wmwp_page_cache_call_self( string $path ) {
	$address = false !== strpos( $_SERVER['SERVER_ADDR'], ':' ) ? '[' . $_SERVER['SERVER_ADDR'] . ']' : $_SERVER['SERVER_ADDR'];
	$context = stream_context_create( [ 'ssl' => wmwp_page_cache_own_ssl( $_SERVER['HTTP_HOST'] ) ] );
	// phpcs:disable WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	// Dietro un proxy o in un container la porta dichiarata può essere quella dell'indirizzo del sito, non quella del server
	foreach ( array_unique( [ (int) ( $_SERVER['SERVER_PORT'] ?? 80 ), 80 ] ) as $port ) {
		$socket = @stream_socket_client( ( 443 === $port ? 'tls://' : 'tcp://' ) . $address . ':' . $port, $code, $error, 0.5, STREAM_CLIENT_CONNECT, $context );
		if ( $socket ) {
			// Come l'ha scritto il proxy: il sito può trattare `HTTPS` in modo diverso, e la copia deve essere quella di chi visita
			$proto = (string) ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' );
			$proto = 'https' === strtolower( $proto ) ? "X-Forwarded-Proto: {$proto}\r\n" : '';
			fwrite( $socket, "GET {$path} HTTP/1.1\r\nHost: {$_SERVER['HTTP_HOST']}\r\n{$proto}User-Agent: WP Package page cache\r\nConnection: close\r\n\r\n" );
			return $socket;
		}
	}
	// phpcs:enable
	return null;
}

/** Il server chiama sé stesso per indirizzo: il certificato, fatto per il nome del sito, non si controlla ma si chiede con quel nome. */
function wmwp_page_cache_own_ssl( string $host ): array {
	return [
		'verify_peer'      => false,
		'verify_peer_name' => false,
		'peer_name'        => (string) preg_replace( '/:\d+$/', '', $host ),
	];
}

/**
 * Indirizzi di chi visita, per non salvare una pagina che li contiene. Restano a disposizione dei plugin che limitano le visite,
 * ma nelle intestazioni si lasciano solo indirizzi: il resto lo può scrivere chiunque.
 *
 * @return list<string>
 */
function wmwp_page_cache_visitor(): array {
	$visitor = [ (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ];
	foreach ( WMWP_PAGE_CACHE_VISITOR_HEADERS as $name ) {
		$valid = [];
		foreach ( explode( ',', (string) ( $_SERVER[ $name ] ?? '' ) ) as $entry ) {
			$address = (string) preg_replace( '/^(\d+(?:\.\d+){3}):\d+$/', '$1', trim( $entry ) ); // Alcuni proxy aggiungono la porta
			if ( false !== filter_var( $address, FILTER_VALIDATE_IP ) ) {
				$valid[]   = trim( $entry );
				$visitor[] = $address;
			}
		}
		if ( $valid ) {
			$_SERVER[ $name ] = implode( ', ', $valid );
		} else {
			unset( $_SERVER[ $name ] );
		}
	}
	return array_values( array_unique( array_filter( $visitor ) ) );
}

/** Aggiunge i parametri di una campagna a un redirect verso il sito stesso. */
function wmwp_page_cache_add_campaign( string $location, string $campaign ): string {
	$host = parse_url( $location, PHP_URL_HOST );
	if ( '' === $location || ( null !== $host && strtolower( (string) $host ) !== preg_replace( '/:\d+$/', '', $_SERVER['HTTP_HOST'] ) ) ) {
		return $location;
	}
	[ $url, $anchor ] = explode( '#', $location, 2 ) + [ 1 => null ];
	return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . $campaign . ( null === $anchor ? '' : '#' . $anchor );
}

/**
 * Lascia calcolare la pagina con ciò che sta nella chiave e nient'altro: indirizzo ripulito, nessun cookie, nessuna intestazione
 * di chi la chiede. Quando è finita la salva.
 *
 * @param array{key: string, uri: string, query: string, get: array<string, string>} $request
 */
function wmwp_page_cache_compute( array $request ): void {
	$visitor  = wmwp_page_cache_visitor();
	$campaign = array_filter( explode( '&', (string) ( $_SERVER['QUERY_STRING'] ?? '' ) ), fn( string $part ): bool => (bool) preg_match( WMWP_PAGE_CACHE_CAMPAIGN_PARAMS, explode( '=', $part )[0] ) );
	foreach ( array_keys( $_SERVER ) as $name ) {
		if ( 0 === strpos( (string) $name, 'HTTP_' ) && ! in_array( $name, array_merge( [ 'HTTP_HOST', 'HTTP_X_FORWARDED_PROTO' ], WMWP_PAGE_CACHE_VISITOR_HEADERS ), true ) ) {
			unset( $_SERVER[ $name ] );
		}
	}
	// La pagina legge solo il protocollo che sta nella chiave
	if ( 'https' === strtolower( (string) ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' ) ) ) {
		$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
	} else {
		unset( $_SERVER['HTTP_X_FORWARDED_PROTO'] );
	}
	foreach ( [ 'PHP_AUTH_USER', 'PHP_AUTH_PW', 'PHP_AUTH_DIGEST', 'AUTH_TYPE', 'REMOTE_USER', 'REDIRECT_HTTP_AUTHORIZATION', 'REDIRECT_REMOTE_USER', 'REDIRECT_QUERY_STRING', 'argv', 'argc' ] as $name ) {
		unset( $_SERVER[ $name ] );
	}
	$_SERVER['HTTP_HOST']       = strtolower( $_SERVER['HTTP_HOST'] );
	$_SERVER['HTTP_USER_AGENT'] = 'WP Package page cache';
	$_SERVER['REQUEST_URI']     = $request['uri'];
	$_SERVER['QUERY_STRING']    = $request['query'];
	$_GET                       = $request['get'];
	$_REQUEST                   = $request['get'];
	$_COOKIE                    = [];
	if ( $campaign ) {
		// La pagina non li vede, ma un redirect del sito li porta con sé, come farebbe senza cache: li legge chi conta le visite
		add_filter( 'wp_redirect', fn( $location ) => wmwp_page_cache_add_campaign( (string) $location, implode( '&', $campaign ) ), PHP_INT_MAX );
	}

	// Tutto ciò che può cambiare mentre la pagina si calcola si legge adesso: se cambia, la copia nasce già non valida
	$start = [
		'gen'     => wmwp_page_cache_generation(),
		'hide'    => wmwp_page_cache_hide_mark(),
		'db'      => wmwp_page_cache_db_state(),
		'code'    => wmwp_page_cache_code_state(),
		'is_new'  => wmwp_page_cache_code_is_new(),
		'day'     => wmwp_page_cache_day(),
		'unread'  => wmwp_page_cache_unread_mark(),
		'visitor' => $visitor,
	];
	$GLOBALS['wmwp_page_cache']['page'] = true;
	header( 'X-WMWP-Cache: miss' );
	$html = '';
	ob_start(
		function ( string $chunk, int $phase ) use ( &$html, $request, $start ): string {
			// Chi butta via ciò che ha scritto (`ob_clean()`) lo toglie anche dalla copia
			$html = $phase & PHP_OUTPUT_HANDLER_CLEAN ? '' : $html . $chunk;
			if ( ( $phase & PHP_OUTPUT_HANDLER_FINAL ) && ! ( $phase & PHP_OUTPUT_HANDLER_CLEAN ) ) {
				try {
					$refused = wmwp_page_cache_store( $request, $start, $html );
					if ( ! headers_sent() ) {
						header( 'X-WMWP-Cache-Saved: ' . ( '' === $refused ? 'yes' : 'no; ' . $refused ) );
					}
				} catch ( Throwable $e ) {
					error_log( 'WP Package, cache delle pagine: ' . $e->getMessage() );
				}
			}
			return $chunk;
		}
	);
}

/** Segno che cambia quando si scrive un'impostazione che nessuna pagina aveva ancora letto. */
function wmwp_page_cache_unread_mark(): string {
	return (string) @file_get_contents( wmwp_page_cache_dir() . '/unread' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
}

/**
 * Salva la pagina appena calcolata, o il motivo per cui non si può.
 *
 * @param array<string, mixed> $request
 * @param array<string, mixed> $start   Stato all'inizio del calcolo.
 * @return string '' se la pagina è salvata, altrimenti il motivo.
 */
function wmwp_page_cache_store( array $request, array $start, string $html ): string {
	if ( ! isset( $GLOBALS['wmwp_page_cache'] ) ) {
		return 'off'; // Spenta mentre la pagina si calcolava
	}
	$headers = headers_list();
	$status  = http_response_code();
	$state   = $GLOBALS['wmwp_page_cache'];
	$refused = wmwp_page_cache_refusal( $html, $headers, is_int( $status ) ? $status : 200, $state + $start );
	// Prima si dichiara quali impostazioni si sono lette, poi si guarda se nel frattempo ne è cambiata una che nessuno seguiva
	$read = array_filter( array_map( 'strval', array_keys( $state['options_read'] ) ), fn( string $name ): bool => ! wmwp_page_cache_ignores_option( $name ) );
	if ( array_diff_key( array_flip( $read ), wmwp_page_cache_read_options() ) ) {
		wmwp_page_cache_read_options( $read );
		// Il valore letto adesso entra subito nell'impronta: una modifica fatta da fuori prima del prossimo controllo si vede
		wmwp_page_cache_db_state( true );
		if ( '' === $refused && wmwp_page_cache_unread_mark() !== $start['unread'] ) {
			$refused = 'option-changed';
		}
	}
	$strip = (array) ( wmwp_page_cache_conf()['strip'] ?? [] );
	$kept  = $strip && '' === $refused ? (string) preg_replace( $strip, '', $html ) : $html;
	$saved = wmwp_page_cache_save(
		$request['key'],
		[
			'gen'        => $start['gen'],
			'hide'       => $start['hide'],
			'db'         => $start['db'],
			'code'       => $start['code'],
			'saved_at'   => time(),
			'day'        => $start['day'],
			'expires_at' => '' === $refused ? wmwp_page_cache_expiry( array_keys( $state['transients'] ) ) : time() + WMWP_PAGE_CACHE_REFUSED_AGE,
			'sources'    => $state['sources'],
			'uri'        => $request['uri'],
			'headers'    => array_values( array_filter( $headers, fn( string $header ): bool => ! preg_match( '/^(x-wmwp-cache|x-powered-by|content-length|content-encoding|date)/i', $header ) ) ),
			'refused'    => $refused,
		],
		'' !== $kept ? $kept : $html
	);
	if ( $saved && is_resource( $state['lock'] ?? null ) ) {
		ftruncate( $state['lock'], 0 ); // Il calcolo è arrivato in fondo e il risultato è scritto: il prossimo ricomincia a contare
	}
	return '' !== $refused || $saved ? $refused : 'disk';
}

/**
 * Perché una pagina non si può salvare; '' se si può.
 *
 * @param list<string>         $headers Intestazioni della risposta.
 * @param array<string, mixed> $state   Ciò che hanno visto le reti (`skip`, `nonces`, `sources`) e lo stato all'inizio del calcolo
 *                                      (`db`, `code`, `is_new`, `visitor`).
 */
function wmwp_page_cache_refusal( string $html, array $headers, int $status, array $state ): string {
	$sent = strtolower( implode( "\n", $headers ) );
	if ( 200 !== $status ) {
		return 'status-' . $status;
	}
	if ( preg_match( '/^set-cookie:/m', $sent ) ) {
		return 'cookie';
	}
	// La costante è il modo in cui gli altri plugin chiedono di non conservare una pagina
	if ( preg_match( '/^cache-control:.*\b(no-store|no-cache|private)\b/m', $sent ) || ( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE ) ) {
		return 'no-store';
	}
	if ( preg_match( '/^x-wmwp-stale:/m', $sent ) ) {
		return 'stale-copy';
	}
	if ( '' !== $state['skip'] ) {
		return $state['skip'];
	}
	if ( ! function_exists( 'did_action' ) || ! did_action( 'wp_footer' ) || false === strripos( $html, '</html>' ) ) {
		return 'incomplete';
	}
	if ( is_user_logged_in() ) {
		return 'logged-in';
	}
	if ( in_array( '?', [ $state['db'], $state['code'] ], true ) ) {
		return 'check-failed';
	}
	if ( $state['is_new'] ) {
		return 'new-code';
	}
	if ( ! wmwp_page_cache_sources_match( $state['sources'] ) ) {
		return 'source-changed';
	}
	if ( strlen( $html ) < WMWP_PAGE_CACHE_MIN_LENGTH ) {
		return 'too-short';
	}
	foreach ( $state['visitor'] as $address ) {
		// Un indirizzo più corto non può essere di chi visita, e si trova per caso nel CSS: `a::b` è un IPv6 valido
		if ( strlen( $address ) >= 7 && preg_match( '/(?<!\d|\d\.)' . preg_quote( $address, '/' ) . '(?!\d|\.\d)/', $html ) ) {
			return 'visitor-address';
		}
	}
	// Un nonce scade per conto suo e può essere legato a chi visita: la pagina che lo contiene non si salva
	foreach ( array_keys( $state['nonces'] ) as $action ) {
		if ( false !== strpos( $html, wp_create_nonce( $action ) ) ) {
			return 'nonce';
		}
	}
	return '';
}

/**
 * Quando scade la copia: con il primo dei dati temporanei letti dalla pagina di cui non si conosce la fonte. 0 se non ce ne sono.
 *
 * @param list<int|string> $transients
 */
function wmwp_page_cache_expiry( array $transients ): int {
	$conf   = wmwp_page_cache_conf();
	$known  = array_merge( (array) ( $conf['tracked_transients'] ?? [] ), (array) ( $conf['known_transients'] ?? [] ) );
	$expiry = 0;
	foreach ( $transients as $name ) {
		$time = in_array( (string) $name, $known, true ) ? 0 : (int) get_option( '_transient_timeout_' . $name );
		if ( $time > 0 ) {
			$expiry = $expiry > 0 ? min( $expiry, $time ) : $time;
		}
	}
	return $expiry;
}
