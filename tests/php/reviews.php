<?php
/**
 * Test (oc:9179): recensioni pubblicate di un percorso. Forma dei dati per il tema, ordine, limite di 50, solo i campi
 * ammessi nella copia; copia di 5 minuti per percorso, ultima copia buona, «non disponibili» diverso da «nessuna», pausa
 * di un minuto dopo un errore, 404 di un percorso solo; etichette dei voti conservate; log se mancano i campi attesi.
 * Lo shard è finto: nessuna richiesta esce.
 *
 * Si lancia con: wp eval-file tests/php/reviews.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Solo nel container locale (oc:9128): i test scrivono nelle option vere del sito, quindi su dev e UAT non partono.
// WMWP_LOCAL_TESTS=1 lo imposta solo l'ambiente locale (per Forestas `compose.local.yml` di wp-forestas)
if ( '1' !== getenv( 'WMWP_LOCAL_TESTS' ) ) {
	echo "FAIL: test non lanciato, manca WMWP_LOCAL_TESTS=1: i test girano solo nel container locale\n";
	exit( 1 );
}

$failures = [];
$check    = function ( bool $ok, string $what ) use ( &$failures ) {
	if ( ! $ok ) {
		$failures[] = $what;
	}
};

if ( ! function_exists( 'wmwp_reviews' ) ) {
	echo "FAIL: wmwp_reviews non esiste\n";
	exit( 1 );
}
require_once __DIR__ . '/forms-fixture.php';
require_once __DIR__ . '/reviews-fixture.php';

// Id che nessun percorso vero ha: le copie di prova si cancellano alla fine
$ids   = [ 990001, 990002, 990003, 990004, 990005, 990006, 990007, 990008 ];
$saved = [];
foreach ( [ WMWP_OPTION_SHARD, WMWP_OPTION_APP_ID, WMWP_APP_CONFIG_OPTION ] as $name ) {
	$saved[ $name ] = get_option( $name, null );
}
$saved_log = (string) ini_get( 'error_log' );
$log       = (string) tempnam( sys_get_temp_dir(), 'wmwp' );
$restore   = function () use ( $saved, $ids, $saved_log, $log ) {
	foreach ( $saved as $name => $value ) {
		null === $value ? delete_option( $name ) : update_option( $name, $value, false );
	}
	foreach ( $ids as $id ) {
		delete_option( 'wmwp_reviews_' . $id );
	}
	delete_transient( 'wmwp_reviews_down' );
	ini_set( 'error_log', $saved_log );
	if ( is_file( $log ) ) {
		unlink( $log );
	}
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore ) {
		$restore();
		echo 'FAIL: errore nel test: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);
$notices = [];
set_error_handler(
	function ( int $errno, string $message, string $file, int $line ) use ( &$notices ) {
		if ( false !== strpos( $file, 'includes/' ) ) {
			$notices[] = basename( $file ) . ':' . $line . ' ' . $message;
		}
		return false;
	}
);
ini_set( 'error_log', $log );
update_option( WMWP_OPTION_SHARD, 'forestasdev' );
update_option( WMWP_OPTION_APP_ID, 1 );
$use_forms = function ( array $forms ) {
	update_option( WMWP_APP_CONFIG_OPTION, [ 'url' => wmwp_app_config_url(), 'config' => [ 'APP' => [ 'report_form' => $forms ], 'OPTIONS' => [ 'reports_enabled' => true ] ] ], false );
};
$use_forms( [ wmwp_test_review_form() ] );
delete_transient( 'wmwp_reviews_down' );
// Gli avvisi già scritti nel log oggi non si riscrivono: qui si dimenticano
$forget_logs = function () {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%wmwp\\_form\\_logged\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	wp_cache_flush();
};
$forget_logs();
global $wpdb;

// Lo shard finto: risponde con `$answer`, ogni chiamata alle recensioni si registra
$calls  = [];
$answer = null;
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$calls, &$answer ) {
		if ( false !== strpos( (string) $url, '/reviews?' ) ) {
			$calls[] = $url;
			return $answer;
		}
		// La pagina rilegge anche il config.json, dallo stesso host: la copia del test è ancora quella buona
		if ( wmwp_app_config_url() === $url ) {
			return [ 'headers' => [], 'body' => '', 'response' => [ 'code' => 304, 'message' => '' ], 'cookies' => [], 'filename' => null ];
		}
		return new WP_Error( 'http_request_failed', 'richiesta non prevista dal test: ' . $url );
	},
	1,
	3
);
$reply = fn( int $code, $body ): array => [ 'headers' => [], 'body' => is_string( $body ) ? $body : (string) wp_json_encode( $body ), 'response' => [ 'code' => $code, 'message' => '' ], 'cookies' => [], 'filename' => null ];
// Una nuova visita: lo stato delle letture dal vivo è per richiesta
$visit = function ( int $id ) use ( &$calls ): ?array {
	$calls = [];
	wmwp_live_reset();
	return wmwp_reviews( $id, 'recensione' );
};
// Copia più vecchia di 5 minuti
$expire = function ( int $id ) {
	$copy       = get_option( 'wmwp_reviews_' . $id );
	$copy['at'] = time() - WMWP_REVIEWS_TTL - 1;
	update_option( 'wmwp_reviews_' . $id, $copy, false );
};

$items = [
	wmwp_test_review( '2026-11-02T10:00:00+01:00', [ 'overall' => 4, 'easy_to_follow' => 5 ], [ 'author_name' => 'Nome di prova', 'municipality' => 'Comune di prova', 'email' => 'prova@example.test', 'text' => "Prima riga\nSeconda riga" ] ),
	wmwp_test_review( '2026-12-10T09:12:00+01:00', [ 'overall' => 5 ], [ 'text' => 'Tom & <script>alert(1)</script>' ], 'en' ),
	wmwp_test_review( '2026-12-01T09:00:00+01:00', [], [ 'author_name' => 'Solo testo', 'text' => 'Senza voti' ], null ),
];

// 1. Fuori dalle pagine del sito (WP-CLI, cron, REST, wp-admin) nessuna richiesta
$answer = $reply( 200, wmwp_test_reviews_answer( $items ) );
$check( null === $visit( 990001 ) && [] === $calls, 'fuori dalle pagine del sito: nessuna richiesta, non disponibili' );
add_filter( 'wmwp_live_requests', '__return_true' );

// 2. Forma dei dati
$reviews = $visit( 990001 );
$check( [ 'https://forestas.dev.maphub.it/api/app/1/reviews?track=990001&per_page=50' ] === $calls, 'indirizzo della lettura (' . implode( ' ', $calls ) . ')' );
$check( 3 === ( $reviews['count'] ?? null ) && 'overall' === ( $reviews['main'] ?? null ), 'numero e voto principale' );
$check( [ 'overall', 'easy_to_follow', 'dangers' ] === array_keys( $reviews['ratings'] ?? [] ), 'voti nell\'ordine dello schema' );
$overall = $reviews['ratings']['overall'] ?? [];
$check( 4.5 === ( $overall['average'] ?? null ) && 2 === ( $overall['count'] ?? null ) && 5 === ( $overall['max'] ?? null ) && 'Valutazione generale' === wmwp_form_label( $overall['label'] ?? null, 'it' ) && 'General rating' === wmwp_form_label( $overall['label'] ?? null, 'en' ), 'voto principale: media, numero, scala, etichetta nelle due lingue' );
$check( array_key_exists( 'average', $reviews['ratings']['dangers'] ?? [] ) && null === $reviews['ratings']['dangers']['average'] && 0 === ( $reviews['ratings']['dangers']['count'] ?? null ) && 3 === ( $reviews['ratings']['dangers']['max'] ?? null ), 'voto che nessuno ha dato: media null, non 0' );
$check( [ '2026-12-10', '2026-12-01', '2026-11-02' ] === array_map( fn( $item ) => substr( $item['date'], 0, 10 ), $reviews['items'] ?? [] ), 'dalla più recente' );
$check( [ 'date' => '2026-11-02T10:00:00+01:00', 'author' => 'Nome di prova', 'ratings' => [ 'overall' => 4, 'easy_to_follow' => 5 ], 'text' => "Prima riga\nSeconda riga", 'lang' => 'it' ] === ( $reviews['items'][2] ?? null ), 'una recensione: solo data, autore, voti, testo e lingua' );
$check( 'Tom & <script>alert(1)</script>' === ( $reviews['items'][0]['text'] ?? null ) && '' === ( $reviews['items'][0]['author'] ?? null ) && 'en' === ( $reviews['items'][0]['lang'] ?? null ), 'testo com\'è scritto (lo mette in sicurezza il tema), autore mancante vuoto' );
$check( array_key_exists( 'lang', $reviews['items'][1] ?? [] ) && null === $reviews['items'][1]['lang'] && [] === ( $reviews['items'][1]['ratings'] ?? null ), 'senza lingua e senza voti' );

// 3. Nel database niente comune né email
$stored = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'wmwp_reviews_990001' ) );
$check( '' !== $stored && false === stripos( $stored, 'municipality' ) && false === strpos( $stored, 'Comune di prova' ) && false === stripos( $stored, 'email' ) && false === strpos( $stored, 'prova@example.test' ), 'copia senza comune né email' );
$check( ! in_array( $wpdb->get_var( "SELECT autoload FROM {$wpdb->options} WHERE option_name = 'wmwp_reviews_990001'" ), [ 'yes', 'on', 'auto-on', 'auto' ], true ), 'copia non caricata in ogni pagina' );

// 4. Copia di 5 minuti
$check( $reviews === $visit( 990001 ) && [] === $calls, 'entro 5 minuti: copia, nessuna richiesta' );
$expire( 990001 );
$answer = $reply( 200, wmwp_test_reviews_answer( [ $items[0] ] ) );
$check( 1 === ( $visit( 990001 )['count'] ?? null ) && 1 === count( $calls ), 'dopo 5 minuti: una richiesta e dati nuovi' );

// 5. Oltre 50: si tengono le 50 più recenti, il numero è quello vero
$many = [];
for ( $i = 1; $i <= 60; $i++ ) {
	$many[] = wmwp_test_review( gmdate( 'c', 1700000000 + $i * DAY_IN_SECONDS ), [ 'overall' => 3 ], [ 'text' => 'Recensione ' . $i ] );
}
$answer  = $reply( 200, wmwp_test_reviews_answer( $many, 73 ) );
$reviews = $visit( 990002 );
$check( 73 === ( $reviews['count'] ?? null ) && 50 === count( $reviews['items'] ?? [] ) && 'Recensione 60' === ( $reviews['items'][0]['text'] ?? null ), '60 recensioni: 50 in elenco dalla più recente, numero dello shard' );

// 6. Nessuna recensione, diverso da «non disponibili»
$answer  = $reply( 200, wmwp_test_reviews_answer( [] ) );
$reviews = $visit( 990003 );
$check( is_array( $reviews ) && 0 === $reviews['count'] && [] === $reviews['items'] && [ 'overall', 'easy_to_follow', 'dangers' ] === array_keys( $reviews['ratings'] ), 'nessuna recensione: dati vuoti, non null' );
$answer = $reply( 200, '{"summary":{"count":0,"ratings":null},"data":[]}' );
$check( 0 === ( $visit( 990008 )['count'] ?? null ), 'nessuna recensione con ratings null: va bene' );

// 7. 404: un percorso solo, senza fermare gli altri e senza richiamarlo a ogni visita
$answer = $reply( 404, [ 'message' => 'Not found' ] );
$check( null === $visit( 990004 ) && 1 === count( $calls ), '404: non disponibili' );
$check( null === $visit( 990004 ) && [] === $calls, '404: la visita dopo non richiama lo shard' );
$answer = $reply( 200, wmwp_test_reviews_answer( $items ) );
$check( 3 === ( $visit( 990005 )['count'] ?? null ), '404 di un percorso: gli altri si leggono' );
$expire( 990005 );
$answer = $reply( 404, [ 'message' => 'Not found' ] );
$check( 3 === ( $visit( 990005 )['count'] ?? null ), '404 con una copia: resta l\'ultima buona' );

// 8. Risposta incompleta: resta l'ultima copia, nessun avviso PHP, e lo shard non si richiama per un minuto
$broken = [ 'niente summary' => '{"data":[]}', 'ratings null con recensioni' => '{"summary":{"count":2,"ratings":null},"data":[{"created_at":"2026-12-01"}]}', 'data non elenco' => '{"summary":{"count":2,"ratings":{}},"data":"x"}', 'non JSON' => '<html>', 'elementi rovinati' => '{"summary":{"count":"x","ratings":{}},"data":[1,"a",null]}' ];
foreach ( $broken as $what => $body ) {
	delete_transient( 'wmwp_reviews_down' );
	$expire( 990005 );
	$answer = $reply( 200, $body );
	$check( 3 === ( $visit( 990005 )['count'] ?? null ), 'risposta incompleta (' . $what . '): ultima copia buona' );
	$check( false !== get_transient( 'wmwp_reviews_down' ), 'risposta incompleta (' . $what . '): pausa' );
}
delete_transient( 'wmwp_reviews_down' );
$answer  = $reply( 200, [ 'summary' => [ 'count' => 2, 'ratings' => [ 'overall' => [ 'average' => 'x', 'count' => 1 ] ] ], 'data' => [ 'x', [ 'created_at' => 'non una data', 'ratings' => [ 'overall' => 9, 'easy_to_follow' => '4', 'x"y' => 2 ], 'fields' => [ 'text' => [ 'a' ], 'author_name' => 7 ], 'lang' => '"><b>' ] ] ] );
$reviews = $visit( 990006 );
$check( array_key_exists( 'average', $reviews['ratings']['overall'] ?? [] ) && null === $reviews['ratings']['overall']['average'] && 1 === count( $reviews['items'] ?? [] ) && [ 'date' => '', 'author' => '7', 'ratings' => [ 'easy_to_follow' => 4 ], 'text' => '', 'lang' => null ] === $reviews['items'][0], 'valori fuori forma scartati uno per uno (' . wp_json_encode( $reviews['items'] ?? null ) . ')' );

// 9. Shard che non risponde: copia se c'è, altrimenti null; per un minuto nessun percorso lo richiama
$answer = new WP_Error( 'http_request_failed', 'cURL error 28: timeout' );
$expire( 990001 );
$check( 1 === ( $visit( 990001 )['count'] ?? null ) && 1 === count( $calls ), 'timeout con la copia scaduta: ultima copia buona' );
$check( null === $visit( 990007 ) && [] === $calls, 'dopo un timeout un altro percorso senza copia: non disponibili, shard non richiamato' );
delete_transient( 'wmwp_reviews_down' );
$answer = $reply( 503, '' );
$check( null === $visit( 990007 ) && 1 === count( $calls ) && null === $visit( 990007 ) && [] === $calls, '503: non disponibili e pausa' );
delete_transient( 'wmwp_reviews_down' );

// 10. Shard cambiato nelle impostazioni: la copia dell'altro non vale
$answer = $reply( 200, wmwp_test_reviews_answer( [] ) );
update_option( WMWP_OPTION_APP_ID, 2 );
$use_forms( [ wmwp_test_review_form() ] );
$check( 0 === ( $visit( 990001 )['count'] ?? null ) && 1 === count( $calls ), 'app cambiata: si rilegge' );
update_option( WMWP_OPTION_APP_ID, 1 );
$use_forms( [ wmwp_test_review_form() ] );

// 11. Form tolto dallo schema: le etichette restano quelle della copia
$answer = $reply( 200, wmwp_test_reviews_answer( $items ) );
$expire( 990002 );
$visit( 990002 );
$use_forms( [ wmwp_test_form() ] );
$expire( 990002 );
$reviews = $visit( 990002 );
$check( 1 === count( $calls ) && 'Facile da seguire' === wmwp_form_label( $reviews['ratings']['easy_to_follow']['label'] ?? null, 'it' ) && 3 === ( $reviews['ratings']['dangers']['max'] ?? null ), 'form tolto: etichette e scala dalla copia' );
// … e per un percorso senza copia nessuna richiesta: un sito che non ha le recensioni non chiama lo shard a ogni scheda
$check( null === $visit( 990007 ) && [] === $calls, 'form assente e nessuna copia: lo shard non si chiama' );
$use_forms( [ wmwp_test_review_form() ] );

// 12. Campi attesi che non arrivano: una riga nel log, non una per visita
file_put_contents( $log, '' );
$forget_logs();
$answer = $reply( 200, wmwp_test_reviews_answer( [ wmwp_test_review( '2026-12-01', [ 'overall' => 4 ], [ 'nickname' => 'x', 'review' => 'y' ] ) ] ) );
$expire( 990002 );
$visit( 990002 );
$expire( 990002 );
$visit( 990002 );
$logged = (string) file_get_contents( $log );
$check( 1 === substr_count( $logged, '"text"' ) && 1 === substr_count( $logged, '"author_name"' ), 'campi attesi mancanti: una riga nel log per campo' );
$check( false === strpos( $logged, 'Nome di prova' ), 'il log non ha dati delle recensioni' );

// 13. Forma cambiata senza un errore: recensioni senza `fields` o senza data, voto principale che manca dal riepilogo
$log_after = function ( $body ) use ( $log, $forget_logs, $expire, $visit, $reply, &$answer ): string {
	file_put_contents( $log, '' );
	$forget_logs();
	$answer = $reply( 200, $body );
	$expire( 990002 );
	$visit( 990002 );
	return (string) file_get_contents( $log );
};
$flat   = wmwp_test_reviews_answer( [ wmwp_test_review( '2026-12-01', [ 'overall' => 4 ], [] ) ] );
$logged = $log_after( array_merge( $flat, [ 'data' => [ [ 'published_at' => '2026-12-01', 'author_name' => 'Nome di prova', 'text' => 'x', 'ratings' => [ 'overall' => 4 ] ] ] ] ) );
$check( 1 === substr_count( $logged, '"fields"' ) && 1 === substr_count( $logged, '"created_at"' ) && false === strpos( $logged, 'Nome di prova' ), 'recensioni senza fields e senza created_at: scritto nel log (' . trim( $logged ) . ')' );
$other = $flat;
unset( $other['summary']['ratings']['overall'] );
$check( 1 === substr_count( $log_after( $other ), '"overall"' ), 'voto principale assente dal riepilogo: scritto nel log' );
$check( '' === $log_after( wmwp_test_reviews_answer( [ wmwp_test_review( '2026-12-01', [ 'overall' => 4 ], [] ) ] ) ), 'recensione con solo il voto: niente nel log' );
$check( '' === $log_after( wmwp_test_reviews_answer( [] ) ), 'nessuna recensione: niente nel log' );

// 14. Shard giù: il messaggio di cURL cambia a ogni tentativo (i millisecondi), la riga nel log resta una
file_put_contents( $log, '' );
$forget_logs();
foreach ( [ 3001, 3002, 3005 ] as $ms ) {
	delete_transient( 'wmwp_reviews_down' );
	$answer = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after ' . $ms . ' milliseconds' );
	$expire( 990002 );
	$visit( 990002 );
}
$check( 1 === substr_count( (string) file_get_contents( $log ), 'reviews not read' ), 'shard giù per più letture: una riga nel log' );
delete_transient( 'wmwp_reviews_down' );

$check( null === wmwp_reviews( 0, 'recensione' ), 'id non valido: non disponibili' );
$check( [] === $notices, 'nessun avviso PHP: ' . implode( ' | ', $notices ) );

restore_error_handler();
$restore();

if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
