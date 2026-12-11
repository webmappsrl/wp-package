<?php
/**
 * Test (oc:8969, oc:9128): l'SVG di un'icona dal set IcoMoon dello shard (`<awsApi>/json/icons.json`, quello caricato
 * da `/icons-upload`), dato il nome. Il set (1 MB) si scarica solo per un nome mai chiesto, una volta per richiesta; la
 * copia tiene gli SVG dei nomi chiesti, con i validatori e la versione del plugin. Nella prima icona di una pagina del
 * front-end la copia si controlla con una richiesta condizionale: con 304 resta, con 200 gli SVG si ricalcolano. Una
 * copia di un'altra versione del plugin vale come mancante. Formati del set: IcoMoon «set» (`icons[].paths` +
 * `selection[].name`) e quello vecchio (`icons[].properties.name` + `icons[].icon.paths`). Il set è finto
 * (`pre_http_request`).
 * Si lancia con: wp eval-file tests/php/icons.php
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

if ( ! function_exists( 'wmwp_icon_svg' ) || ! function_exists( 'wmwp_icons_parse' ) ) {
	echo "FAIL: wmwp_icon_svg o wmwp_icons_parse non esiste\n";
	exit( 1 );
}

$aws      = 'http://aws.test/wmfe/prova';
$with_aws = function ( $urls ) use ( &$aws ) {
	$urls['aws_api'] = $aws;
	return $urls;
};
add_filter( 'wmwp_api_urls', $with_aws, 99 );

$set   = [
	'height'    => 1024,
	'icons'     => [
		[ 'paths' => [ 'M0 0L10 0L10 10Z', 'M20 20L30 20Z' ], 'tags' => [ 'txn-uno' ] ],
		[ 'paths' => [ 'M5 5L6 6Z' ], 'tags' => [ 'txn-due' ] ],
	],
	'selection' => [ [ 'name' => 'txn-uno' ], [ 'name' => 'txn-due' ] ],
];
$calls = 0;
$sent  = [];
$down  = false;
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$set, &$calls, &$aws, &$sent, &$down ) {
		if ( '' === $aws || 0 !== strpos( $url, $aws . '/' ) ) {
			return $pre;
		}
		++$calls;
		$sent = (array) ( $args['headers'] ?? [] );
		if ( $down ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		}
		$ok   = $aws . '/json/icons.json' === $url && null !== $set;
		$etag = $ok ? '"' . md5( wp_json_encode( $set ) ) . '"' : '';
		if ( $ok && $etag === ( $sent['If-None-Match'] ?? '' ) ) {
			return [ 'headers' => [], 'body' => '', 'response' => [ 'code' => 304, 'message' => 'Not Modified' ], 'cookies' => [] ];
		}
		return [
			'headers'  => [ 'etag' => $etag ],
			'body'     => $ok ? wp_json_encode( $set ) : '',
			'response' => [ 'code' => $ok ? 200 : 404, 'message' => '' ],
			'cookies'  => [],
		];
	},
	10,
	3
);

$saved = get_transient( WMWP_ICONS_CACHE_KEY );
$copy  = fn() => get_transient( WMWP_ICONS_CACHE_KEY );
delete_transient( WMWP_ICONS_CACHE_KEY );
wmwp_live_reset();

// 1. Formato IcoMoon «set»: tutti i path dell'icona, viewBox dall'altezza del set; copia con versione e validatori
$svg = wmwp_icon_svg( 'txn-uno' );
$check( false !== strpos( $svg, 'viewBox="0 0 1024 1024"' ) && false !== strpos( $svg, '<path d="M0 0L10 0L10 10Z"' ) && false !== strpos( $svg, '<path d="M20 20L30 20Z"' ), 'icona del set con i suoi path' );
$check( false !== strpos( $svg, 'aria-hidden="true"' ) && false !== strpos( $svg, 'focusable="false"' ), 'icona decorativa per lo screen reader' );
$check( 1 === $calls && ! isset( $sent['If-None-Match'] ), 'una sola richiesta al set, senza validatori (' . $calls . ')' );
$check( WMWP_VERSION === ( $copy()['version'] ?? '' ) && '' !== ( $copy()['etag'] ?? '' ), 'copia con la versione del plugin e l\'etag' );

// 2. Un altro nome nella stessa richiesta: dal set già scaricato. Nella richiesta dopo, fuori dalle pagine: dalla copia
$calls = 0;
$check( false !== strpos( wmwp_icon_svg( 'txn-due' ), 'M5 5L6 6Z' ), 'secondo nome dal set in memoria' );
$check( 0 === $calls, 'secondo nome nella stessa richiesta → nessuna richiesta' );
wmwp_live_reset();
wmwp_icon_svg( 'txn-uno' );
$check( 0 === $calls, 'nome già chiesto, fuori dalle pagine → nessuna richiesta' );

// 3. Nome assente dal set → stringa vuota, ricordata nella copia
$check( '' === wmwp_icon_svg( 'txn-manca' ), 'nome assente → stringa vuota' );
wmwp_live_reset();
$calls = 0;
wmwp_icon_svg( 'txn-manca' );
$check( 0 === $calls, 'nome assente già cercato → nessuna richiesta' );

// 4. Pagina del front-end: la prima icona controlla la copia con una richiesta condizionale; 304 → copia
add_filter( 'wmwp_live_requests', '__return_true' );
wmwp_live_reset();
$calls = 0;
$check( false !== strpos( wmwp_icon_svg( 'txn-uno' ), 'M0 0L10 0L10 10Z' ), '304 → SVG dalla copia' );
$check( 1 === $calls && '' !== ( $sent['If-None-Match'] ?? '' ), 'una richiesta condizionale (' . $calls . ')' );
wmwp_icon_svg( 'txn-due' );
$check( 1 === $calls, 'le altre icone della pagina non richiedono' );

// 5. Set cambiato: 200 → gli SVG di tutti i nomi della copia si ricalcolano
$set = [
	'height'    => 1024,
	'icons'     => [
		[ 'paths' => [ 'M9 9L8 8Z' ], 'tags' => [ 'txn-uno' ] ],
		[ 'paths' => [ 'M7 7Z' ], 'tags' => [ 'txn-due' ] ],
		[ 'paths' => [ 'M3 3Z' ], 'tags' => [ 'txn-tre' ] ],
	],
	'selection' => [ [ 'name' => 'txn-uno' ], [ 'name' => 'txn-due' ], [ 'name' => 'txn-tre' ] ],
];
wmwp_live_reset();
$calls = 0;
$check( false !== strpos( wmwp_icon_svg( 'txn-uno' ), 'M9 9L8 8Z' ), 'set cambiato → SVG nuovo' );
$check( false !== strpos( wmwp_icon_svg( 'txn-due' ), 'M7 7Z' ) && 1 === $calls, 'set cambiato → anche gli altri nomi della copia, senza richieste' );

// 6. Copia di un'altra versione del plugin: vale come mancante, si riscarica senza validatori
$old            = $copy();
$old['version'] = '0.0.1';
set_transient( WMWP_ICONS_CACHE_KEY, $old, DAY_IN_SECONDS );
remove_all_filters( 'wmwp_live_requests' );
wmwp_live_reset();
$calls = 0;
$check( false !== strpos( wmwp_icon_svg( 'txn-uno' ), 'M9 9L8 8Z' ) && 1 === $calls && ! isset( $sent['If-None-Match'] ), 'altra versione → set riscaricato senza validatori' );
$check( WMWP_VERSION === ( $copy()['version'] ?? '' ), 'copia riscritta con la versione del plugin' );

// 6b. Pagina del front-end senza copia (sito nuovo, rilascio, copia scaduta): il set intero vale anche come controllo
// della richiesta, e i nomi dopo non fanno la richiesta condizionale (R9, review interna di oc:9128)
delete_transient( WMWP_ICONS_CACHE_KEY );
add_filter( 'wmwp_live_requests', '__return_true' );
wmwp_live_reset();
$calls = 0;
wmwp_icon_svg( 'txn-uno' );
wmwp_icon_svg( 'txn-due' );
wmwp_icon_svg( 'txn-uno' );
$check( 1 === $calls, 'pagina senza copia: una sola richiesta al set per più nomi (' . $calls . ')' );
remove_all_filters( 'wmwp_live_requests' );

// 7. 304 e un nome nuovo: due richieste (condizionale e set intero), non una per nome
add_filter( 'wmwp_live_requests', '__return_true' );
wmwp_live_reset();
$calls = 0;
$check( false !== strpos( wmwp_icon_svg( 'txn-tre' ), 'M3 3Z' ), 'nome nuovo dopo il 304 → dal set intero' );
$check( 2 === $calls, '304 e nome nuovo: due richieste (' . $calls . ')' );
wmwp_icon_svg( 'txn-quattro' );
$check( 2 === $calls, 'un altro nome nuovo nella stessa richiesta: nessuna richiesta in più' );
remove_all_filters( 'wmwp_live_requests' );

// 8. Formato vecchio: icons[].properties.name e icons[].icon.paths
delete_transient( WMWP_ICONS_CACHE_KEY );
wmwp_live_reset();
$set = [
	'height' => 512,
	'icons'  => [ [ 'properties' => [ 'name' => 'txn-vecchia' ], 'icon' => [ 'paths' => [ 'M1 1L2 2Z' ] ] ] ],
];
$svg = wmwp_icon_svg( 'txn-vecchia' );
$check( false !== strpos( $svg, 'viewBox="0 0 512 512"' ) && false !== strpos( $svg, '<path d="M1 1L2 2Z"' ), 'formato vecchio del set' );

// 9. AWS che non risponde, senza copia: stringa vuota, il nome non entra nella copia, un solo tentativo per richiesta
delete_transient( WMWP_ICONS_CACHE_KEY );
wmwp_live_reset();
$down  = true;
$calls = 0;
$check( '' === wmwp_icon_svg( 'txn-uno' ), 'AWS giù → stringa vuota' );
wmwp_icon_svg( 'txn-due' );
$check( 1 === $calls, 'AWS giù: una sola richiesta per più nomi (' . $calls . ')' );
$check( false === $copy(), 'AWS giù: niente nella copia' );
$down = false;

// 10. Set che non c'è (404) o shard senza awsApi → stringa vuota
wmwp_live_reset();
$set   = null;
$calls = 0;
$check( '' === wmwp_icon_svg( 'txn-uno' ), 'set che non risponde → stringa vuota' );
wmwp_icon_svg( 'txn-due' );
$check( 1 === $calls, 'set che non risponde: una sola richiesta per più nomi (' . $calls . ')' );
$aws = '';
wmwp_live_reset();
$check( '' === wmwp_icon_svg( 'txn-uno' ), 'senza awsApi → stringa vuota' );

remove_filter( 'wmwp_api_urls', $with_aws, 99 );
wmwp_live_reset();
delete_transient( WMWP_ICONS_CACHE_KEY );
if ( false !== $saved ) {
	set_transient( WMWP_ICONS_CACHE_KEY, $saved, DAY_IN_SECONDS );
}

if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
