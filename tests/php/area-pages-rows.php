<?php
/**
 * Test (oc:9120): righe «pagina base ↔ overlay» delle pagine delle aree. Prima le righe del tema (filter
 * `wmwp_area_page_rows`), poi quelle salvate dal pannello; si scartano la pagina non pubblicata, la pagina o l'overlay
 * già usati, la pagina base dei dettagli. Il pannello mostra le righe del tema disattivate, quelle salvate, una vuota
 * per aggiungerne e l'avviso per un overlay che non è nel config.json.
 * Si lancia con: wp eval-file tests/php/area-pages-rows.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Rimette le opzioni com'erano e cancella le pagine create.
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

$options = [ WMWP_AREA_PAGES_OPTION, WMWP_OPTION_SHARD, WMWP_OPTION_APP_ID, WMWP_APP_CONFIG_OPTION, WMWP_APP_OVERLAY_LAYERS_OPTION ];
foreach ( WMWP_DETAIL_TYPES as $type ) {
	$options[] = wmwp_detail_use_page_option( $type );
	$options[] = wmwp_detail_page_option( $type );
}
$saved = [];
foreach ( $options as $name ) {
	$saved[ $name ] = get_option( $name, null );
}
$pages        = [];
$theme_rows   = [];
$theme_filter = function ( array $rows ) use ( &$theme_rows ): array {
	return array_merge( $rows, $theme_rows );
};
// Le righe del tema attivo (sul sito di Forestas la pagina «Carte», con il primo overlay con aree) restano fuori dal
// test: prenderebbero l'overlay di prova, e righe e link attesi cambierebbero. Si rimettono nel ripristino
// Una copia: remove_all_filters() svuota l'oggetto WP_Hook che resta in $wp_filter
$theme_rows_hook = isset( $GLOBALS['wp_filter']['wmwp_area_page_rows'] ) ? clone $GLOBALS['wp_filter']['wmwp_area_page_rows'] : null;
remove_all_filters( 'wmwp_area_page_rows' );
$old_user     = get_current_user_id();
$restore      = function () use ( $saved, &$pages, $theme_filter, $old_user, $theme_rows_hook ) {
	remove_filter( 'wmwp_area_page_rows', $theme_filter );
	if ( null !== $theme_rows_hook ) {
		$GLOBALS['wp_filter']['wmwp_area_page_rows'] = $theme_rows_hook;
	}
	restore_previous_locale();
	wp_set_current_user( $old_user );
	foreach ( $pages as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( $saved as $name => $value ) {
		null === $value ? delete_option( $name ) : update_option( $name, $value, false );
	}
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore ) {
		$restore();
		echo 'FAIL: errore nel test: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);
switch_to_locale( 'en_US' );
foreach ( WMWP_DETAIL_TYPES as $type ) {
	update_option( wmwp_detail_use_page_option( $type ), '0', false );
}

foreach ( [ 'A' => 'publish', 'B' => 'publish', 'C' => 'draft' ] as $name => $status ) {
	$pages[ $name ] = (int) wp_insert_post(
		[
			'post_type'   => 'page',
			'post_status' => $status,
			'post_title'  => 'Test aree ' . $name,
			'post_name'   => 'test-aree-' . strtolower( $name ) . '-' . wp_generate_password( 6, false ),
		]
	);
}
[ 'A' => $a, 'B' => $b, 'C' => $c ] = $pages;
$one = 'https://x.test/fc/1.geojson';
$two = 'https://x.test/fc/2.geojson';

// Nessuna riga: lo shard non cambia
delete_option( WMWP_AREA_PAGES_OPTION );
$check( [] === wmwp_area_page_rows(), 'nessuna riga senza opzione né filter' );

// Righe del tema prima, poi quelle salvate; doppioni, pagine in bozza e overlay già usati scartati
add_filter( 'wmwp_area_page_rows', $theme_filter );
$theme_rows = [ [ 'page' => $a, 'overlay' => $one ] ];
update_option(
	WMWP_AREA_PAGES_OPTION,
	[
		[ 'page' => $b, 'overlay' => $one ],
		[ 'page' => $b, 'overlay' => $two ],
		[ 'page' => $c, 'overlay' => 'https://x.test/fc/3.geojson' ],
	],
	false
);
$rows = wmwp_area_page_rows();
$check(
	[
		[ 'page' => $a, 'overlay' => $one, 'theme' => true ],
		[ 'page' => $b, 'overlay' => $two, 'theme' => false ],
	] === $rows,
	'riga del tema, poi la salvata senza doppioni né bozze: ' . wp_json_encode( $rows )
);
$check( $one === wmwp_area_page_overlay( $a ) && $two === wmwp_area_page_overlay( $b ), 'overlay della pagina base' );
$check( '' === wmwp_area_page_overlay( 999999 ) && '' === wmwp_area_page_overlay( $c ), 'nessun overlay per una pagina che non è una base' );
$check( $a === ( wmwp_area_row_for_overlay( $one )['page'] ?? 0 ) && null === wmwp_area_row_for_overlay( 'https://x.test/fc/9.geojson' ), 'riga di un overlay' );

// La pagina base dei dettagli delle tracce non può essere anche una base delle aree
// (con filter a priorità alta: un tema, come forestas-child, può imporre le opzioni dei dettagli)
$use_page = fn() => '1';
$the_page = fn() => $a;
add_filter( 'pre_option_' . wmwp_detail_use_page_option( 'track' ), $use_page, 99 );
add_filter( 'pre_option_' . wmwp_detail_page_option( 'track' ), $the_page, 99 );
// Tolta la riga di A, l'overlay 1 è libero: vale la prima riga salvata, B ↔ 1, e B ↔ 2 cade perché B è già usata
$check( [ [ 'page' => $b, 'overlay' => $one, 'theme' => false ] ] === wmwp_area_page_rows(), 'pagina dei dettagli scartata: ' . wp_json_encode( wmwp_area_page_rows() ) );
remove_filter( 'pre_option_' . wmwp_detail_use_page_option( 'track' ), $use_page, 99 );
remove_filter( 'pre_option_' . wmwp_detail_page_option( 'track' ), $the_page, 99 );

// Pulizia di quanto arriva dal pannello: righe vuote, url non validi, doppioni e righe già imposte dal tema
$check( [] === wmwp_area_sanitize_rows( [ [ 'page' => '0', 'overlay' => '' ], [ 'page' => (string) $b, 'overlay' => 'javascript:x' ] ] ), 'righe vuote e url non validi tolti' );
$check(
	[ [ 'page' => $b, 'overlay' => $two ] ] === wmwp_area_sanitize_rows(
		[
			[ 'page' => (string) $a, 'overlay' => $two ],
			[ 'page' => (string) $b, 'overlay' => $two ],
			[ 'page' => (string) $b, 'overlay' => $two ],
			[ 'page' => (string) $b, 'overlay' => $one ],
		]
	),
	'tolte le righe con la pagina o l\'overlay del tema e i doppioni: ' . wp_json_encode( wmwp_area_sanitize_rows( [ [ 'page' => (string) $a, 'overlay' => $two ], [ 'page' => (string) $b, 'overlay' => $two ] ] ) )
);
$check( [] === wmwp_area_sanitize_rows( 'x' ), 'valore che non è un elenco' );

// Pannello: righe del tema disattivate, righe salvate, una vuota, avviso per l'overlay che non c'è
update_option( WMWP_OPTION_SHARD, 'forestasdev' );
update_option( WMWP_OPTION_APP_ID, 1 );
update_option(
	WMWP_APP_CONFIG_OPTION,
	[
		'url'    => wmwp_app_config_url(),
		'config' => [
			'MAP' => [
				'layers'   => [ [ 'id' => 1, 'title' => [ 'en' => 'North' ] ] ],
				'controls' => [ 'overlays' => [ [ 'label' => [ 'en' => 'Geographic areas' ], 'type' => 'button', 'url' => $one ] ] ],
			],
		],
	],
	false
);
update_option( WMWP_APP_OVERLAY_LAYERS_OPTION, [ $one => [ 1 ] ], false );
$admins = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] );
wp_set_current_user( (int) ( $admins[0] ?? 0 ) );
ob_start();
wmwp_render_settings_page();
$html = (string) ob_get_clean();
$check( false !== strpos( $html, 'Area pages' ), 'sezione delle pagine delle aree' );
// wp_dropdown_pages() scrive gli attributi fra apici singoli
// Righe: [0] la salvata in uso, [1] quella con la pagina in bozza, [2] la vuota
$check( 1 === preg_match( '#name=[\'"]wmwp_area_pages\[0\]\[page\][\'"]#', $html ) && 1 === preg_match( '#name=[\'"]wmwp_area_pages\[2\]\[page\][\'"]#', $html ) && 0 === preg_match( '#name=[\'"]wmwp_area_pages\[3\]#', $html ), 'una riga salvata e una vuota da aggiungere' );
// Una riga salvata con la pagina non pubblicata resta nel pannello, inattiva, con la sua pagina scelta: al salvataggio
// non si perde, e torna attiva quando la pagina si pubblica
$inactive = preg_match( '#<select[^>]*name=[\'"]wmwp_area_pages\[1\]\[page\][\'"][^>]*>.*?</select>#s', $html, $select ) ? $select[0] : '';
$check(
	1 === preg_match( '#value=[\'"]' . $c . '[\'"][^>]*selected#', $inactive ) && false !== strpos( $html, 'The page is not published: the row is inactive until it is.' ),
	'riga salvata con la pagina in bozza: nel pannello, inattiva, con la sua pagina'
);
$check( [ [ 'page' => $c, 'overlay' => 'https://x.test/fc/3.geojson' ] ] === wmwp_area_sanitize_rows( [ [ 'page' => (string) $c, 'overlay' => 'https://x.test/fc/3.geojson' ] ] ), 'riga con la pagina in bozza: il salvataggio la tiene' );
$check( 1 === preg_match( '#<select[^>]*disabled[^>]*>#', $html ) && false !== strpos( $html, 'Set by the theme: changes here have no effect.' ), 'riga del tema disattivata' );
$check( false !== strpos( $html, 'This overlay is not in the app configuration: its area pages answer 404.' ), 'avviso per l\'overlay che non c\'è' );
$check( false !== strpos( $html, 'Geographic areas' ), 'overlay della copia fra le scelte' );

$restore();
restore_exception_handler();
if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
