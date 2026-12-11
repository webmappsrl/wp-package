<?php
/**
 * Test (oc:8969, oc:9128): il JSON della traccia si legge dal file pubblicato su AWS (`<awsApi>/tracks/<id>.json`)
 * a ogni visita, con la richiesta condizionale (`If-None-Match`/`If-Modified-Since`): con il 304 si riusa il JSON già
 * letto. Nella stessa richiesta una seconda lettura non richiama niente (wmwp_live_reset() fa da visita nuova); con la
 * fonte giù esce la copia, e la lettura fresca dopo non richiama la fonte. Senza file su AWS, o senza `aws_api`, si legge l'API dello shard; i POI un file non
 * lo hanno e si leggono sempre dallo shard. Con la versione del file scelta dal tema (`wmwp_track_json_version`, oc:9000
 * per oc:8997) si legge `<awsApi>/tracks/<versione>/<id>.json`, e senza quel file il file senza versione; la richiesta
 * condizionale vale solo per lo stesso indirizzo. AWS e shard sono finti (`pre_http_request`).
 * Si lancia con: wp eval-file tests/php/detail-aws.php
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
require __DIR__ . '/history-sandbox.php';

$failures = [];
$check    = function ( bool $ok, string $what ) use ( &$failures ) {
	if ( ! $ok ) {
		$failures[] = $what;
	}
};

$aws_base = 'http://aws.test/wmfe/prova';
$with_aws = function ( $urls ) use ( $aws_base ) {
	$urls['aws_api'] = $aws_base;
	return $urls;
};
add_filter( 'wmwp_api_urls', $with_aws, 20 );
// Versione del file: di base nessuna (il tema attivo può sceglierne una: qui la decide il test)
$versione     = '';
$con_versione = function () use ( &$versione ) {
	return $versione;
};
add_filter( 'wmwp_track_json_version', $con_versione, 99 );

$aws = [
	'status'   => 200,
	'etag'     => '"e1"',
	'modified' => 'Thu, 12 Nov 2026 05:43:03 GMT',
	'name'     => 'Salita',
	// Stato del file della versione (tracks/v1/5.json), e il suo nome
	'v1'       => 200,
];
$log = [];
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$aws, &$log, $aws_base ) {
		$headers = array_change_key_case( (array) ( $args['headers'] ?? [] ), CASE_LOWER );
		if ( 0 === strpos( $url, $aws_base . '/' ) ) {
			$log[] = [ 'aws', $url, $headers, $args['timeout'] ?? null ];
			if ( ! empty( $aws['down'] ) ) {
				return new WP_Error( 'http_request_failed', 'cURL error 28: Connection timed out after 3001 milliseconds' );
			}
			$v1     = false !== strpos( $url, '/tracks/v1/' );
			$status = $v1 ? $aws['v1'] : $aws['status'];
			$same   = ( '' !== $aws['etag'] && ( $headers['if-none-match'] ?? '' ) === $aws['etag'] )
				|| ( '' === $aws['etag'] && ( $headers['if-modified-since'] ?? '' ) === $aws['modified'] );
			$code   = 200 === $status && $same ? 304 : $status;
			$body   = 200 === $code ? wp_json_encode( [ 'type' => 'Feature', 'properties' => [ 'id' => 5, 'name' => [ 'it' => $aws['name'] . ( $v1 ? ' v1' : '' ) ] ], 'geometry' => null ] ) : '';
			return [
				'headers'  => array_filter( [ 'etag' => $aws['etag'], 'last-modified' => $aws['modified'] ] ),
				'body'     => $body,
				'response' => [ 'code' => $code, 'message' => '' ],
				'cookies'  => [],
			];
		}
		if ( false !== strpos( $url, '/api/ec/' ) ) {
			$log[] = [ 'api', $url, $headers, $args['timeout'] ?? null ];
			$code  = (int) ( $aws['api'] ?? 200 );
			return [
				'headers'  => [],
				'body'     => 200 === $code ? wp_json_encode( [ 'type' => 'Feature', 'properties' => [ 'id' => 5, 'name' => [ 'it' => 'Dallo shard' ] ], 'geometry' => null ] ) : '',
				'response' => [ 'code' => $code, 'message' => '' ],
				'cookies'  => [],
			];
		}
		return $pre;
	},
	10,
	3
);

$name = function ( $feature ): string {
	return is_array( $feature ) ? (string) ( $feature['properties']['name']['it'] ?? '' ) : 'errore';
};

$saved = [ get_transient( 'wmwp_detail_json_track_5' ), get_transient( 'wmwp_detail_json_poi_5' ) ];
delete_transient( 'wmwp_detail_json_track_5' );
delete_transient( 'wmwp_detail_json_poi_5' );
// Visita nuova: la memoria della richiesta si azzera
$visit = function () use ( &$log ) {
	wmwp_live_reset();
	$log = [];
};
$visit();

// 1. Prima lettura: il file su AWS, senza intestazioni condizionali
$check( 'Salita' === $name( wmwp_detail_fetch( 'track', 5 ) ), 'traccia letta dal file su AWS' );
$check( 1 === count( $log ) && 'aws' === $log[0][0] && $aws_base . '/tracks/5.json' === $log[0][1], 'una chiamata, a <awsApi>/tracks/5.json' );
$check( ! isset( $log[0][2]['if-none-match'] ), 'la prima lettura non è condizionale' );

// 2. Nella stessa richiesta nessuna chiamata, neanche con la lettura fresca: la fonte ha appena risposto
wmwp_detail_fetch( 'track', 5 );
wmwp_detail_fetch( 'track', 5, true );
$check( 1 === count( $log ), 'seconda lettura nella stessa richiesta → nessuna chiamata (' . count( $log ) . ')' );

// 3. Visita dopo, subito: richiesta condizionale, 304, stesso JSON
$visit();
$scritture = 0;
$conta     = function ( $transient ) use ( &$scritture ) {
	if ( 'wmwp_detail_json_track_5' === $transient ) {
		++$scritture;
	}
};
add_action( 'setted_transient', $conta );
$check( 'Salita' === $name( wmwp_detail_fetch( 'track', 5 ) ), 'con il 304 si riusa il JSON in cache' );
remove_action( 'setted_transient', $conta );
$check( 0 === $scritture, 'con il 304 il JSON in cache non si riscrive (' . $scritture . ')' );
$check( 1 === count( $log ) && '"e1"' === ( $log[0][2]['if-none-match'] ?? '' ), 'la richiesta porta If-None-Match' );

// 4. File cambiato su AWS: 200, JSON nuovo in cache
$aws['etag'] = '"e2"';
$aws['name'] = 'Salita nuova';
$visit();
$check( 'Salita nuova' === $name( wmwp_detail_fetch( 'track', 5 ) ), 'file cambiato → JSON nuovo' );
$check( 'Salita nuova' === $name( wmwp_detail_fetch( 'track', 5 ) ), 'il JSON nuovo resta in cache' );
$check( 1 === count( $log ), 'una sola chiamata per il file cambiato' );

// 5. Solo Last-Modified (niente ETag): richiesta con If-Modified-Since
$aws['etag'] = '';
delete_transient( 'wmwp_detail_json_track_5' );
$visit();
wmwp_detail_fetch( 'track', 5 );
$visit();
wmwp_detail_fetch( 'track', 5 );
$check( 1 === count( $log ) && $aws['modified'] === ( $log[0][2]['if-modified-since'] ?? '' ), 'senza ETag → If-Modified-Since' );

// 6. File non ancora su AWS: si legge l'API dello shard
$aws['status'] = 404;
delete_transient( 'wmwp_detail_json_track_5' );
$visit();
$check( 'Dallo shard' === $name( wmwp_detail_fetch( 'track', 5 ) ), 'file assente su AWS → API dello shard' );
$check( 2 === count( $log ) && 'api' === $log[1][0], 'prima AWS, poi lo shard' );

// 7. I POI si leggono sempre dallo shard, a ogni visita, senza validatori; la copia resta 6 ore
$visit();
wmwp_detail_fetch( 'poi', 5 );
$check( 1 === count( $log ) && 'api' === $log[0][0] && false !== strpos( $log[0][1], '/api/ec/poi/5' ), 'POI → solo API dello shard' );
$visit();
wmwp_detail_fetch( 'poi', 5 );
$check( 1 === count( $log ) && ! isset( $log[0][2]['if-none-match'] ) && ! isset( $log[0][2]['if-modified-since'] ), 'POI: una richiesta a ogni visita, senza validatori' );
$poi_left = (int) get_option( '_transient_timeout_wmwp_detail_json_poi_5' ) - time();
$check( $poi_left > 5 * HOUR_IN_SECONDS && $poi_left <= WMWP_DETAIL_JSON_TTL, 'POI: copia fra 5 e 6 ore (' . $poi_left . ' s)' );

// 7a. Fonte giù con la copia: il POI esce dalla copia con una richiesta; la traccia con due (file e API); la lettura
// fresca dopo, nella stessa richiesta, non richiama la fonte
$aws['api'] = 500;
$visit();
$check( 'Dallo shard' === $name( wmwp_detail_fetch( 'poi', 5 ) ) && wmwp_detail_served_stale( 'poi', 5 ), 'POI con la fonte giù → la copia, segnalata' );
$check( 1 === count( $log ), 'POI con la fonte giù: una richiesta (' . count( $log ) . ')' );
$aws['status'] = 500;
$visit();
$check( 'Dallo shard' === $name( wmwp_detail_fetch( 'track', 5 ) ) && wmwp_detail_served_stale( 'track', 5 ), 'traccia con file e API giù → la copia' );
$check( 2 === count( $log ), 'traccia con file e API giù: due richieste (' . count( $log ) . ')' );
$fresh_down = wmwp_detail_fetch( 'track', 5, true );
$check( is_wp_error( $fresh_down ) && 'wmwp_detail_unavailable' === $fresh_down->get_error_code(), 'lettura fresca dopo la fonte giù → wmwp_detail_unavailable' );
$check( 2 === count( $log ), 'lettura fresca dopo la fonte giù: nessuna richiesta in più (' . count( $log ) . ')' );
// Review interna (C10): una richiesta nuova (wmwp_live_reset()) non ha il segnale della copia della richiesta prima
wmwp_live_reset();
$check( ! wmwp_detail_served_stale(), 'richiesta nuova: nessun segnale della copia della richiesta prima' );
$aws['api'] = 200;

// 7d. Review finale (oc:9128): nelle pagine del front-end file e API hanno il timeout di 3 secondi e un host che non
// risponde non si richiama nella stessa richiesta (con la versione v1 il file senza versione non si chiede); fuori
// dalle pagine (le letture dell'indice nel cron) il timeout resta quello di prima
add_filter( 'wmwp_live_requests', '__return_true' );
$visit();
wmwp_detail_fetch( 'track', 5 );
$page_timeouts = array_map( fn( $entry ) => (float) ( $entry[3] ?? 99 ), $log );
$check( [] !== $page_timeouts && max( $page_timeouts ) <= WMWP_LIVE_TIMEOUT, 'pagina: timeout del dettaglio al più 3 secondi: ' . wp_json_encode( $page_timeouts ) );
$versione    = 'v1';
$aws['down'] = true;
$aws['api']  = 500;
$visit();
$check( 'Dallo shard' === $name( wmwp_detail_fetch( 'track', 5 ) ) || wmwp_detail_served_stale( 'track', 5 ), 'pagina, AWS caduto: la copia' );
$aws_calls = count( array_filter( $log, fn( $entry ) => 'aws' === $entry[0] ) );
$check( 1 === $aws_calls, "pagina, AWS caduto: un solo tentativo su AWS, invece {$aws_calls}" );
$check( 1 === count( array_filter( $log, fn( $entry ) => 'api' === $entry[0] ) ), 'pagina, AWS caduto: l\'API dello shard si chiede comunque' );
$aws['down'] = false;
$aws['api']  = 200;
$versione    = '';
remove_filter( 'wmwp_live_requests', '__return_true' );
$visit();
wmwp_detail_fetch( 'track', 5 );
$check( WMWP_DETAIL_TIMEOUT === (int) ( $log[0][3] ?? 0 ), 'fuori dalle pagine: timeout di ' . WMWP_DETAIL_TIMEOUT . ' secondi, invece ' . wp_json_encode( $log[0][3] ?? null ) );

// 7c. Un giro che legge molti dettagli (le letture dell'indice, fino a 100) non li tiene tutti in memoria: restano gli
// ultimi WMWP_DETAIL_MEMO_MAX, e uno uscito dalla memoria si richiede
$visit();
for ( $many = 100; $many < 100 + WMWP_DETAIL_MEMO_MAX + 4; $many++ ) {
	wmwp_detail_fetch( 'poi', $many );
	delete_transient( 'wmwp_detail_json_poi_' . $many );
}
$check( WMWP_DETAIL_MEMO_MAX === count( (array) ( $GLOBALS['wmwp_live']['detail'] ?? [] ) ), 'memoria della richiesta: al più ' . WMWP_DETAIL_MEMO_MAX . ' dettagli (' . count( (array) ( $GLOBALS['wmwp_live']['detail'] ?? [] ) ) . ')' );
$before = count( $log );
wmwp_detail_fetch( 'poi', 100 + WMWP_DETAIL_MEMO_MAX + 3 );
$check( $before === count( $log ), 'memoria della richiesta: l\'ultimo letto non si richiede' );
wmwp_detail_fetch( 'poi', 100 );
delete_transient( 'wmwp_detail_json_poi_100' );
$check( $before + 1 === count( $log ), 'memoria della richiesta: il primo, uscito, si richiede' );

// 7b. Versione del file scelta dal tema (oc:8997): tracks/v1/5.json, con la richiesta condizionale sullo stesso file
$aws['status'] = 200;
$aws['etag']   = '"e3"';
$versione      = 'v1';
$check( 'v1' === wmwp_track_json_version(), 'versione dal filtro: ' . wmwp_track_json_version() );
delete_transient( 'wmwp_detail_json_track_5' );
$visit();
$check( 'Salita nuova v1' === $name( wmwp_detail_fetch( 'track', 5 ) ), 'versione v1: file della versione' );
$check( 1 === count( $log ) && $aws_base . '/tracks/v1/5.json' === $log[0][1], 'una chiamata, a <awsApi>/tracks/v1/5.json: ' . wp_json_encode( array_column( $log, 1 ) ) );
$visit();
$check( 'Salita nuova v1' === $name( wmwp_detail_fetch( 'track', 5 ) ) && '"e3"' === ( $log[0][2]['if-none-match'] ?? '' ), 'versione v1: 304 sullo stesso file' );
// File della versione non ancora scritto (shard senza la versione): il file senza versione, poi l'API
$aws['v1'] = 404;
delete_transient( 'wmwp_detail_json_track_5' );
$visit();
$check( 'Salita nuova' === $name( wmwp_detail_fetch( 'track', 5 ) ), 'senza il file v1 → file senza versione' );
$check( [ $aws_base . '/tracks/v1/5.json', $aws_base . '/tracks/5.json' ] === array_column( $log, 1 ), 'prima la v1, poi il file senza versione: ' . wp_json_encode( array_column( $log, 1 ) ) );
// La copia viene dal file senza versione: con la v1 tornata, la richiesta alla v1 non porta le sue intestazioni
$aws['v1'] = 200;
$visit();
$check( 'Salita nuova v1' === $name( wmwp_detail_fetch( 'track', 5 ) ) && ! isset( $log[0][2]['if-none-match'] ), 'copia di un altro file: richiesta non condizionale' );
// Una versione che non ha la forma v<numero> vale come nessuna
$versione = '../x';
$check( '' === wmwp_track_json_version(), 'versione non valida → nessuna' );
delete_transient( 'wmwp_detail_json_track_5' );
$visit();
wmwp_detail_fetch( 'track', 5 );
$check( [ $aws_base . '/tracks/5.json' ] === array_column( $log, 1 ), 'versione non valida → file senza versione' );
$versione = '';

// 8. Senza aws_api le tracce si leggono dallo shard
remove_filter( 'wmwp_api_urls', $with_aws, 20 );
add_filter(
	'wmwp_api_urls',
	function ( $urls ) {
		$urls['aws_api'] = '';
		return $urls;
	},
	99
);
$aws['status'] = 200;
delete_transient( 'wmwp_detail_json_track_5' );
$visit();
wmwp_detail_fetch( 'track', 5 );
$check( 1 === count( $log ) && 'api' === $log[0][0], 'senza aws_api → API dello shard' );
wmwp_live_reset();

remove_filter( 'wmwp_track_json_version', $con_versione, 99 );
foreach ( [ 'track', 'poi' ] as $i => $type ) {
	delete_transient( 'wmwp_detail_json_' . $type . '_5' );
	if ( false !== $saved[ $i ] ) {
		set_transient( 'wmwp_detail_json_' . $type . '_5', $saved[ $i ], MINUTE_IN_SECONDS );
	}
}

if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
