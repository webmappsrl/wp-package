<?php
/**
 * Test (oc:9018, oc:9128): il config.json dell'app si legge dalla copia su AWS (`<aws_api>/<app>/config.json`) con una
 * richiesta condizionale (If-None-Match, If-Modified-Since) dalla prima pagina del front-end che lo usa, una volta per
 * richiesta; in WP-CLI (come in wp-admin, REST e WP-Cron) wmwp_app_config() dà la copia senza chiamare. Un 304 non
 * scrive niente; un 200 lancia `wmwp_data_config_refreshed`; con il lucchetto preso la pagina usa la copia; la copia
 * della 0.11.0 (indirizzo dello shard) vale finché una pagina non la rinnova; l'evento WP-Cron di prima si toglie. Le
 * risposte dello shard sono finte (pre_http_request).
 * Si lancia con: wp eval-file tests/php/app-config.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Rimette opzioni e transient com'erano.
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

$saved_shard   = get_option( WMWP_OPTION_SHARD );
$saved_app     = get_option( WMWP_OPTION_APP_ID );
$saved_options = [];
// Un config nuovo rinnova anche overlay, aree e path della mappa delle aree: rimessi com'erano alla fine
foreach ( [ WMWP_APP_CONFIG_OPTION, WMWP_APP_OVERLAYS_OPTION, WMWP_APP_OVERLAY_LAYERS_OPTION, WMWP_APP_OVERLAY_STATE_OPTION, WMWP_POI_LAYERS_OPTION, WMWP_AREA_MAP_PATHS_OPTION, 'wmwp_app_config_failed_at' ] as $option ) {
	$saved_options[ $option ] = get_option( $option, null );
}
$saved_cron = _get_cron_array();
// Rimesse com'erano alla fine, anche se il test si interrompe con un errore (il gestore degli errori fatali di WordPress
// chiude il processo prima delle funzioni di shutdown)
$restore = function () use ( $saved_shard, $saved_app, $saved_options, $saved_cron ) {
	global $wpdb;
	update_option( WMWP_OPTION_SHARD, $saved_shard );
	update_option( WMWP_OPTION_APP_ID, $saved_app );
	foreach ( $saved_options as $option => $value ) {
		null === $value ? delete_option( $option ) : update_option( $option, $value, false );
	}
	_set_cron_array( is_array( $saved_cron ) ? $saved_cron : [] );
	$wpdb->delete( $wpdb->options, [ 'option_name' => WMWP_LIVE_LOCK_OPTION ] );
	remove_all_filters( 'wmwp_live_requests' );
	wmwp_live_reset();
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore ) {
		$restore();
		echo 'FAIL: errore nel test: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);
update_option( WMWP_OPTION_SHARD, 'forestasdev' );
update_option( WMWP_OPTION_APP_ID, 1 );
delete_option( WMWP_APP_CONFIG_OPTION );
// Review interna (C7): il lucchetto delle letture dal vivo sta nel database del sito, e una visita al sito locale che
// lo tiene farebbe saltare il rinnovo del test. Ogni pagina simulata parte da una richiesta nuova senza lucchetto
$page = function () {
	global $wpdb;
	wmwp_live_reset();
	$wpdb->delete( $wpdb->options, [ 'option_name' => WMWP_LIVE_LOCK_OPTION ] );
};
$page();
// Chi ascolta la fine del rinnovo (il tema) richiamerebbe lo shard vero: qui si conta solo quante volte parte
remove_all_actions( 'wmwp_data_config_refreshed' );
$refreshed = 0;
add_action(
	'wmwp_data_config_refreshed',
	function () use ( &$refreshed ) {
		++$refreshed;
	}
);
$writes = 0;
add_action(
	'update_option_' . WMWP_APP_CONFIG_OPTION,
	function () use ( &$writes ) {
		++$writes;
	}
);

$fixture   = [
	'MAP' => [
		'filters' => [ 'activities' => [ 'type' => 'select', 'options' => [ [ 'identifier' => 'hiking' ] ] ] ],
		'layers'  => [ [ 'id' => 11, 'style' => [ 'color' => '#de1b0d' ] ] ],
	],
];
$calls     = 0;
$answer    = 200;
$sent      = [];
$last_url  = '';
$timeout   = 0;
$fake      = function ( $pre, $args, $url ) use ( &$calls, &$answer, &$sent, &$last_url, &$timeout, $fixture ) {
	if ( false === strpos( $url, '/1/config.json' ) ) {
		return $pre;
	}
	++$calls;
	$sent     = (array) ( $args['headers'] ?? [] );
	$last_url = (string) $url;
	$timeout  = (int) ( $args['timeout'] ?? 0 );
	if ( 500 === $answer ) {
		return [ 'headers' => [], 'body' => 'errore', 'response' => [ 'code' => 500, 'message' => 'Error' ], 'cookies' => [] ];
	}
	if ( 'nomap' === $answer ) {
		return [ 'headers' => [], 'body' => wp_json_encode( [ 'error' => 'Server Error' ] ), 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [] ];
	}
	if ( 304 === $answer ) {
		return [ 'headers' => [], 'body' => '', 'response' => [ 'code' => 304, 'message' => 'Not Modified' ], 'cookies' => [] ];
	}
	$new = 'new' === $answer;
	return [
		'headers'  => [
			'etag'          => $new ? '"b"' : '"a"',
			'last-modified' => $new ? 'Wed, 25 Nov 2026 06:00:00 GMT' : 'Tue, 24 Nov 2026 05:00:32 GMT',
		],
		'body'     => wp_json_encode( $new ? array_merge( $fixture, [ 'APP' => [ 'name' => 'nuovo' ] ] ) : $fixture ),
		'response' => [ 'code' => 200, 'message' => 'OK' ],
		'cookies'  => [],
	];
};
add_filter( 'pre_http_request', $fake, 10, 3 );
$aws = wmwp_configured_api_urls()['aws_api'];
$check( '' !== $aws && $aws . '/1/config.json' === wmwp_app_config_url(), 'indirizzo del config.json su AWS: ' . wmwp_app_config_url() );
$check( wmwp_configured_api_urls()['origin'] . '/api/app/webmapp/1/config.json' === wmwp_app_config_legacy_url(), 'indirizzo della copia di prima' );

// 1. In WP-CLI (come in wp-admin, REST e WP-Cron): nessuna richiesta, nessun evento WP-Cron
$check( null === wmwp_app_config(), 'senza copia wmwp_app_config() dà null' );
$check( 0 === $calls, "senza pagina del front-end nessuna richiesta, invece {$calls}" );
$check( false === wp_next_scheduled( WMWP_APP_CONFIG_CRON_HOOK ), 'nessun evento WP-Cron per il config' );

// 2. Una copia della cache di prima (solo tiles e layer_colors) non vale come copia nuova
set_transient( 'wmwp_map_config_' . md5( wmwp_app_config_url() ), [ 'tiles' => [], 'layer_colors' => [] ], DAY_IN_SECONDS );
$check( null === wmwp_app_config(), 'la transient di prima non vale come config.json' );

// 3. Pagina del front-end: una richiesta ad AWS, una volta per richiesta
$page();
add_filter( 'wmwp_live_requests', '__return_true' );
$check( 'hiking' === ( wmwp_app_config()['MAP']['filters']['activities']['options'][0]['identifier'] ?? '' ), 'MAP.filters dalla copia scaricata' );
$check( 1 === $calls && wmwp_server_url( wmwp_app_config_url() ) === $last_url, "una richiesta ad AWS, invece di {$calls} a {$last_url}" );
$check( 3 === $timeout, "timeout di 3 secondi, invece di {$timeout}" );
$check( ! isset( $sent['If-None-Match'] ), 'la prima richiesta non è condizionale' );
$check( '"a"' === ( get_option( WMWP_APP_CONFIG_OPTION )['etag'] ?? '' ) && wmwp_app_config_url() === ( get_option( WMWP_APP_CONFIG_OPTION )['url'] ?? '' ), 'copia con etag e indirizzo AWS' );
$check( 1 === $refreshed, "config nuovo: wmwp_data_config_refreshed una volta, invece di {$refreshed}" );
wmwp_app_config();
$check( 1 === $calls, "seconda lettura nella stessa richiesta: nessuna richiesta in più, invece {$calls}" );

// 4. 304: richiesta condizionale, nessuna scrittura, nessuna azione
$page();
$answer = 304;
$writes = 0;
$check( 'hiking' === ( wmwp_app_config()['MAP']['filters']['activities']['options'][0]['identifier'] ?? '' ), 'dopo 304 la copia resta' );
$check( '"a"' === ( $sent['If-None-Match'] ?? '' ), 'la richiesta porta If-None-Match' );
$check( 'Tue, 24 Nov 2026 05:00:32 GMT' === ( $sent['If-Modified-Since'] ?? '' ), 'la richiesta porta If-Modified-Since' );
$check( 0 === $writes, "304: nessuna scrittura della copia, invece {$writes}" );
$check( 1 === $refreshed, '304: nessuna azione di rinnovo' );
$page();
$answer = 'new';
wmwp_app_config();
$check( 2 === $refreshed && '"b"' === ( get_option( WMWP_APP_CONFIG_OPTION )['etag'] ?? '' ), 'config cambiato: copia nuova e azione di rinnovo' );

// 5. Errore e JSON senza MAP: la copia resta
$page();
$answer = 500;
$check( 'error' === wmwp_app_config_fetch(), 'errore: fetch dà error' );
$check( '"b"' === ( get_option( WMWP_APP_CONFIG_OPTION )['etag'] ?? '' ), "dopo un errore resta l'ultima copia buona" );
$answer = 'nomap';
$check( 'error' === wmwp_app_config_fetch(), 'JSON senza MAP: fetch dà error' );
$check( '"b"' === ( get_option( WMWP_APP_CONFIG_OPTION )['etag'] ?? '' ), "JSON senza MAP: resta l'ultima copia buona" );
$answer = 304;
$check( 'same' === wmwp_app_config_fetch(), '304: fetch dà same' );

// 6. Lucchetto preso da un'altra richiesta: la pagina usa la copia senza chiamare
global $wpdb;
$wpdb->insert( $wpdb->options, [ 'option_name' => WMWP_LIVE_LOCK_OPTION, 'option_value' => (string) time(), 'autoload' => 'off' ] );
wmwp_live_reset();
$calls = 0;
$check( null !== wmwp_app_config() && 0 === $calls, "lucchetto preso: copia senza richieste, invece {$calls}" );
$wpdb->delete( $wpdb->options, [ 'option_name' => WMWP_LIVE_LOCK_OPTION ] );

// 7. Copia della 0.11.0 (indirizzo dello shard): vale senza pagina; la pagina la rinnova da AWS senza validatori
update_option( WMWP_APP_CONFIG_OPTION, [ 'url' => wmwp_app_config_legacy_url(), 'config' => $fixture, 'etag' => '"vecchio"', 'last_modified' => 'Mon, 23 Nov 2026 05:00:00 GMT' ], false );
remove_all_filters( 'wmwp_live_requests' );
$page();
$calls = 0;
$check( 'hiking' === ( wmwp_app_config()['MAP']['filters']['activities']['options'][0]['identifier'] ?? '' ) && 0 === $calls, 'la copia della 0.11.0 vale fuori dalle pagine' );
add_filter( 'wmwp_live_requests', '__return_true' );
$answer = 200;
wmwp_app_config();
$check( 1 === $calls && ! isset( $sent['If-None-Match'] ) && ! isset( $sent['If-Modified-Since'] ), 'copia della 0.11.0: richiesta senza validatori' );
$check( wmwp_app_config_url() === ( get_option( WMWP_APP_CONFIG_OPTION )['url'] ?? '' ), 'copia della 0.11.0 rinnovata con l\'indirizzo AWS' );

// 8. La copia di un altro shard o di un'altra app non vale
remove_all_filters( 'wmwp_live_requests' );
update_option( WMWP_APP_CONFIG_OPTION, [ 'url' => 'https://altro.test/wmfe/altro/1/config.json', 'config' => $fixture ], false );
$check( null === wmwp_app_config(), 'la copia di un altro shard non vale' );
update_option( WMWP_OPTION_APP_ID, 2 );
update_option( WMWP_APP_CONFIG_OPTION, [ 'url' => $aws . '/1/config.json', 'config' => $fixture ], false );
$check( null === wmwp_app_config(), "la copia di un'altra app non vale" );
update_option( WMWP_OPTION_APP_ID, 1 );

// 9. Dopo l'aggiornamento l'evento WP-Cron di prima e l'ora dell'ultimo fallimento si tolgono
wp_schedule_event( time(), 'hourly', WMWP_APP_CONFIG_CRON_HOOK );
wp_schedule_single_event( time() + HOUR_IN_SECONDS, WMWP_APP_CONFIG_CRON_HOOK );
update_option( 'wmwp_app_config_failed_at', time(), false );
wmwp_data_legacy_cleanup();
$check( false === wp_next_scheduled( WMWP_APP_CONFIG_CRON_HOOK ), 'evento WP-Cron del config tolto' );
$check( false === get_option( 'wmwp_app_config_failed_at' ), 'ora dell\'ultimo fallimento tolta' );
update_option( WMWP_APP_CONFIG_OPTION, [ 'url' => wmwp_app_config_url(), 'config' => $fixture ], false );

// 7. La mappa usa la stessa copia, senza richieste
$calls = 0;
$check( [ [ 'id' => 11, 'color' => '#de1b0d' ] ] === wmwp_map_layer_colors(), 'i colori della mappa vengono dalla copia condivisa' );
$check( 0 === $calls, "la mappa non chiama lo shard, invece {$calls} richieste" );

// 8. Box horizontal_scroll della HOME (oc:9091): quelli della HOME nell'ordine, solo horizontal_scroll, elementi senza
// res scartati; il primo con un item_type qualsiasi; senza HOME o senza copia nessun box, senza richieste
$home_fixture = $fixture + [
	'HOME' => [
		[ 'box_type' => 'title', 'title' => 'Titolo' ],
		[
			'box_type'  => 'horizontal_scroll',
			'item_type' => 'activities',
			'title'     => [ 'it' => 'Attività' ],
			'items'     => [
				[ 'res' => 'hiking', 'title' => [ 'it' => 'Escursionismo', 'en' => 'Hiking' ], 'image_url' => 'https://x.test/h.jpg' ],
				'non un elemento',
				[ 'title' => [ 'it' => 'senza res' ] ],
				[ 'res' => 'mtb', 'title' => 'Mountain Bike' ],
			],
		],
		[ 'box_type' => 'horizontal_scroll', 'item_type' => 'family-new', 'items' => 'non una lista' ],
		'non un box',
		[ 'box_type' => 'horizontal_scroll', 'item_type' => 'activities', 'items' => [ [ 'res' => 'horse' ] ] ],
	],
];
update_option( WMWP_APP_CONFIG_OPTION, [ 'url' => wmwp_app_config_url(), 'config' => $home_fixture ], false );
$calls   = 0;
$scrolls = wmwp_app_home_scrolls();
$check( [ 'activities', 'family-new', 'activities' ] === array_column( $scrolls, 'item_type' ), 'box nell\'ordine della HOME, solo horizontal_scroll: ' . wp_json_encode( array_column( $scrolls, 'item_type' ) ) );
$check(
	[
		[ 'res' => 'hiking', 'title' => [ 'it' => 'Escursionismo', 'en' => 'Hiking' ], 'image_url' => 'https://x.test/h.jpg' ],
		[ 'res' => 'mtb', 'title' => 'Mountain Bike', 'image_url' => '' ],
	] === ( $scrolls[0]['items'] ?? null ),
	'elementi senza res scartati, image_url sempre stringa: ' . wp_json_encode( $scrolls[0]['items'] ?? null )
);
$check( [] === ( $scrolls[1]['items'] ?? null ), 'items non lista: box vuoto' );
$check( 'hiking' === ( wmwp_app_home_scroll( 'activities' )['items'][0]['res'] ?? '' ), 'il primo box con l\'item_type' );
$check( [] === ( wmwp_app_home_scroll( 'family-new' )['items'] ?? null ), 'un item_type qualsiasi' );
$check( null === wmwp_app_home_scroll( 'itinerary-type' ), 'nessun box: null' );
$check( [ 'it' => 'Attività' ] === ( $scrolls[0]['title'] ?? null ) && '' === ( $scrolls[2]['title'] ?? null ), 'titolo del box com\'è, vuoto se manca' );
// Forme sbagliate: HOME non lista, res non stringa o vuoto, image_url e title di tipo sbagliato
update_option( WMWP_APP_CONFIG_OPTION, [ 'url' => wmwp_app_config_url(), 'config' => $fixture + [ 'HOME' => 'non una lista' ] ], false );
$check( [] === wmwp_app_home_scrolls(), 'HOME non lista: nessun box' );
$odd_home = [
	[
		'box_type'  => 'horizontal_scroll',
		'item_type' => 'activities',
		'title'     => 7,
		'items'     => [
			[ 'res' => 42 ],
			[ 'res' => '' ],
			[ 'res' => 'horse', 'title' => 7, 'image_url' => null ],
		],
	],
];
update_option( WMWP_APP_CONFIG_OPTION, [ 'url' => wmwp_app_config_url(), 'config' => $fixture + [ 'HOME' => $odd_home ] ], false );
$odd = wmwp_app_home_scrolls();
$check( [ [ 'item_type' => 'activities', 'title' => '', 'items' => [ [ 'res' => 'horse', 'title' => '', 'image_url' => '' ] ] ] ] === $odd, 'res non stringa o vuoto scartati, title e image_url di tipo sbagliato vuoti: ' . wp_json_encode( $odd ) );
update_option( WMWP_APP_CONFIG_OPTION, [ 'url' => wmwp_app_config_url(), 'config' => $fixture ], false );
$check( [] === wmwp_app_home_scrolls() && null === wmwp_app_home_scroll( 'activities' ), 'copia senza HOME: nessun box' );
delete_option( WMWP_APP_CONFIG_OPTION );
$check( [] === wmwp_app_home_scrolls(), 'senza copia: nessun box' );
$check( 0 === $calls, "la lettura dei box non chiama lo shard, invece {$calls} richieste" );
$check( version_compare( WMWP_VERSION, '0.10.0', '>=' ), 'versione del plugin con i box della home: ' . WMWP_VERSION );

remove_filter( 'pre_http_request', $fake, 10 );
delete_transient( 'wmwp_map_config_' . md5( wmwp_app_config_url() ) );
$restore();

if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
