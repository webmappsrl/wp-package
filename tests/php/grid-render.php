<?php
/**
 * Test (oc:9003): shortcode delle griglie. La griglia dei percorsi disegna sul server la prima pagina (card, numero
 * dei risultati, link alle pagine) e passa al JS il risultato iniziale e la modalità griglia; senza layer o senza copia
 * mostra un messaggio, mai tutte le tracce; una griglia sola per pagina.
 * Si lancia con: wp eval-file tests/php/grid-render.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Rimette l'option com'era, anche su errore.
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

$saved   = get_option( WMWP_TRACKS_COPY_OPTION, null );
// Anche i conteggi, dopo la copia: rimetterla li ricalcola senza la data di accettazione (oc:9005)
$saved_counts = get_option( WMWP_TRACKS_COUNTS_OPTION, null );
$restore      = function () use ( $saved, $saved_counts ) {
	null === $saved ? delete_option( WMWP_TRACKS_COPY_OPTION ) : update_option( WMWP_TRACKS_COPY_OPTION, $saved, false );
	null === $saved_counts ? delete_option( WMWP_TRACKS_COUNTS_OPTION ) : update_option( WMWP_TRACKS_COUNTS_OPTION, $saved_counts, false );
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore ) {
		$restore();
		echo 'FAIL: errore nel test: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);

$track = fn( int $id, array $layers ) => [
	'id'                 => $id,
	'name'               => [ 'it' => 'Sentiero ' . $id ],
	'ref'                => 'T ' . $id,
	'feature_image'      => '',
	'distance'           => 4.5,
	'duration_forward'   => 90.0,
	'ascent'             => 0.0,
	'layers'             => $layers,
	'terms'              => [],
	'taxonomyActivities' => [ 'mtb' ],
	'taxonomyWheres'     => [ 'Sardegna', 'Oliena' ],
	'taxonomyIcons'      => [],
];
update_option( WMWP_TRACKS_COPY_OPTION, [ $track( 1, [ 11 ] ), $track( 2, [ 11 ] ), $track( 3, [ 11 ] ), $track( 4, [ 10 ] ) ], false );
add_filter(
	'wmwp_grid_config',
	function ( $config, string $id ) {
		$base = [
			'type'     => 'tracks',
			'layer'    => 11,
			'facets'   => [ [ 'key' => 'activity', 'label' => 'Attività', 'type' => 'list', 'field' => 'taxonomyActivities' ] ],
			'per_page' => 2,
			'nouns'    => [ 'one' => '%s sentiero', 'other' => '%s sentieri' ],
			'title'    => 'Sentieri',
			'placeholder' => 'Cerca per prova',
		];
		if ( 'prova' === $id ) {
			return $base;
		}
		if ( 'con-mappa' === $id ) {
			return array_merge( $base, [ 'map' => true ] );
		}
		if ( 'senza-layer' === $id ) {
			return array_merge( $base, [ 'layer' => null ] );
		}
		if ( 'elenco' === $id ) {
			return array_merge( $base, [ 'layer' => null, 'track_ids' => [ 4, 2 ] ] );
		}
		return $config;
	},
	10,
	2
);

// 1. Prima pagina sul server: 2 card su 3, numero dei risultati, link alla pagina 2, modalità griglia per il JS
// Indice dei dettagli vuoto: gli id di prova non sono percorsi veri, la card usa l'indirizzo per id (oc:9263)
$GLOBALS['wmwp_detail_index_memo'] = [ 'config' => wmwp_detail_base_signature(), 'urls' => [] ];
wmwp_grid_rendered( false );
$html = do_shortcode( '[wmwp_tracks_grid id="prova"]' );
// Le card della prima pagina stanno prima dei <template> (card e riga, che il JS clona)
$results = substr( $html, 0, (int) strpos( $html, '<template' ) );
$check( 2 === substr_count( $results, 'data-wmwp="link"' ), 'prima pagina: 2 card' );
$check( false !== strpos( $html, 'Sentiero 1' ) && false !== strpos( $html, 'Sentiero 2' ) && false === strpos( $html, 'Sentiero 4' ), 'prima pagina: le tracce del layer, nell\'ordine' );
// L'indirizzo della card con un solo escape: `&` nell'HTML, non `&amp;#038;` (esc_url più l'escape di DOMDocument)
$check( false !== strpos( $results, 'wmwp_detail=track&amp;wmwp_id=' ) && false === strpos( $results, '#038;' ), 'card: indirizzo con un solo escape' );
$check( false !== strpos( $html, '3 sentieri' ), 'prima pagina: numero dei risultati con il nome della griglia' );
$check( false !== strpos( $html, 'pg=2' ), 'prima pagina: link alla pagina 2' );
$check( false !== strpos( $html, 'data-wmwp="search"' ), 'prima pagina: l\'interfaccia della ricerca in modalità griglia' );
$inline = implode( '', (array) wp_scripts()->get_data( 'wmwp-search', 'before' ) );
$check( false !== strpos( $inline, '"grid":true' ) && false !== strpos( $inline, '"initial"' ), 'config del JS: modalità griglia e risultato iniziale' );

$check( false !== strpos( $inline, '"tracks_url":""' ), 'mappa spenta di base (oc:9211): nessun indirizzo delle tracce' );

// 1a. Mappa accesa dal tema (oc:9211): indirizzo delle tracce per la mappa, mai quello dello scarico, e nell'HTML sempre una
// pagina sola, anche con «?map=1» scritto a mano
wmwp_grid_rendered( false );
$_GET['map'] = '1';
$mapped      = do_shortcode( '[wmwp_tracks_grid id="con-mappa"]' );
unset( $_GET['map'] );
$mapped_inline = (array) wp_scripts()->get_data( 'wmwp-search', 'before' );
$mapped_inline = (string) end( $mapped_inline );
$check( false !== strpos( $mapped_inline, '"tracks_url":' . wp_json_encode( wmwp_tracks_download_url() ) ) && '' !== wmwp_tracks_download_url(), 'mappa accesa: indirizzo delle tracce nella source' );
$check( false === strpos( $mapped_inline, 'download_url' ), 'mappa accesa: nessun indirizzo per lo scarico' );
$check( 2 === substr_count( substr( $mapped, 0, (int) strpos( $mapped, '<template' ) ), 'data-wmwp="link"' ), 'mappa accesa: nell\'HTML una pagina sola' );
// Colore e spessore delle linee che il tema dà alla source `tracks` valgono anche qui: la mappa è la stessa della ricerca
$styled_sources = function ( array $sources ): array {
	$sources['tracks']['map_style'] = [ 'color' => '#123456', 'width' => 7 ];
	return $sources;
};
add_filter( 'wp_package_search_sources', $styled_sources, 99 );
wmwp_grid_rendered( false );
do_shortcode( '[wmwp_tracks_grid id="con-mappa"]' );
remove_filter( 'wp_package_search_sources', $styled_sources, 99 );
$styled = (array) wp_scripts()->get_data( 'wmwp-search', 'before' );
$check( false !== strpos( (string) end( $styled ), '"map_style":{"color":"#123456","width":7}' ), 'mappa accesa: stile delle linee della source tracks' );
$deps = wp_scripts()->registered['wmwp-source-grid-tracks']->deps ?? [];
$check( in_array( 'wmwp-track-map', $deps, true ) && in_array( 'wmwp-track-api', $deps, true ) && ! in_array( 'wmwp-track-export', $deps, true ), 'script della griglia: mappa sì, scarico no' );

// 1a-bis. Elenco di tracce dato dal tema, senza layer (oc:9263): la griglia si disegna, con le sole tracce dell'elenco
wmwp_grid_rendered( false );
$listed         = do_shortcode( '[wmwp_tracks_grid id="elenco"]' );
$listed_results = substr( $listed, 0, (int) strpos( $listed, '<template' ) );
$check( 2 === substr_count( $listed_results, 'data-wmwp="link"' ) && str_contains( $listed_results, 'Sentiero 2' ) && str_contains( $listed_results, 'Sentiero 4' ) && str_contains( $listed, '2 sentieri' ), 'elenco del tema senza layer: la griglia con le sue tracce' );

// 1b. Testo nell'indirizzo (oc:9003): il campo è visibile e la prima pagina ha solo le tracce che l'API trova (finta qui)
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		return false === strpos( $url, 'query=' ) ? $pre : [ 'headers' => [], 'body' => wp_json_encode( [ 'hits' => [ 'hits' => [ [ '_source' => [ 'id' => 3 ] ], [ '_source' => [ 'id' => 4 ] ] ] ] ] ), 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [], 'filename' => null ];
	},
	10,
	3
);
wmwp_grid_rendered( false );
$_GET['q'] = 'prova-testo';
$texted    = do_shortcode( '[wmwp_tracks_grid id="prova"]' );
unset( $_GET['q'] );
$texted_results = substr( $texted, 0, (int) strpos( $texted, '<template' ) );
$check( false !== strpos( $texted_results, '1 sentiero' ) && false !== strpos( $texted_results, 'Sentiero 3' ) && false === strpos( $texted_results, 'Sentiero 1' ), 'testo: prima pagina con le sole tracce trovate nel layer' );
$check( false === strpos( $texted, 'data-wmwp="form" hidden' ) && false !== strpos( $texted, 'value="prova-testo"' ), 'testo: campo visibile con il testo cercato' );
$check( false !== strpos( $texted, 'placeholder="Cerca per prova"' ), 'testo: suggerimento del campo già nell\'HTML (senza JavaScript)' );
// Una griglia è stata disegnata: il blocco 2 prova che la seconda non si disegna
wmwp_grid_rendered( true );

// 2. Una griglia sola per pagina
$check( '' === do_shortcode( '[wmwp_tracks_grid id="prova"]' ), 'seconda griglia nella pagina: niente' );

// 2b. Link alle pagine dal server: la stessa finestra del JS (5 pagine attorno alla corrente, più precedente e successiva)
$pager = wmwp_grid_pager_html( 10, 69, 'pg' );
$check( 7 === substr_count( $pager, 'wmwp-search__page' ) && false !== strpos( $pager, 'pg=11' ) && false !== strpos( $pager, 'pg=9' ) && false === strpos( $pager, 'pg=69"' ), 'pagine: finestra come il JS' );

// 3. Senza layer o senza copia: un messaggio, nessuna griglia
wmwp_grid_rendered( false );
$empty = do_shortcode( '[wmwp_tracks_grid id="senza-layer"]' );
$check( false !== strpos( $empty, 'wmwp-grid__message' ) && false === strpos( $empty, 'data-wmwp="search"' ), 'senza layer: messaggio' );
wmwp_grid_rendered( false );
delete_option( WMWP_TRACKS_COPY_OPTION );
$nocopy = do_shortcode( '[wmwp_tracks_grid id="prova"]' );
$check( false !== strpos( $nocopy, 'wmwp-grid__message' ) && false === strpos( $nocopy, 'data-wmwp="search"' ), 'senza copia: messaggio' );
wmwp_grid_rendered( false );
$check( false !== strpos( do_shortcode( '[wmwp_tracks_grid id="inesistente"]' ), 'wmwp-grid__message' ), 'griglia sconosciuta: messaggio' );

// 4. Griglia dei POI con una pagina oltre l'ultima: l'ultima, come i percorsi
add_filter( 'wmwp_grid_config', fn( $config, string $id ) => 'poi-prova' === $id ? [ 'type' => 'pois', 'per_page' => 12, 'nouns' => [ 'one' => '%s punto', 'other' => '%s punti' ] ] : $config, 10, 2 );
if ( is_array( get_option( WMWP_POI_SEARCH_OPTION, null ) ) ) {
	wmwp_grid_rendered( false );
	$_GET['pg'] = '999';
	$pois       = do_shortcode( '[wmwp_pois_grid id="poi-prova"]' );
	unset( $_GET['pg'] );
	$results = substr( $pois, 0, (int) strpos( $pois, '<template' ) );
	$check( substr_count( $results, 'data-wmwp="link"' ) > 0 && false !== strpos( $results, 'aria-current="page"' ), 'POI: pagina oltre l\'ultima → l\'ultima' );

	// Mappa dei POI (oc:9211): la accende la source `pois`, la stessa della ricerca; nell'HTML sempre una pagina sola
	foreach ( [ false, true ] as $map ) {
		$with_map = function ( array $sources ) use ( $map ): array {
			$sources['pois']['map'] = $map;
			return $sources;
		};
		add_filter( 'wp_package_search_sources', $with_map, 99 );
		wmwp_grid_rendered( false );
		$_GET['map'] = '1';
		$html        = do_shortcode( '[wmwp_pois_grid id="poi-prova"]' );
		unset( $_GET['map'] );
		remove_filter( 'wp_package_search_sources', $with_map, 99 );
		$data = (array) wp_scripts()->get_data( 'wmwp-search', 'before' );
		$check( false !== strpos( (string) end( $data ), '"map":' . ( $map ? 'true' : 'false' ) . ',' ), 'griglia dei POI: mappa ' . ( $map ? 'accesa' : 'spenta' ) . ' come nella source' );
		$cards = substr_count( substr( $html, 0, (int) strpos( $html, '<template' ) ), 'data-wmwp="link"' );
		$check( $cards > 0 && $cards <= 12, "griglia dei POI: una pagina nell'HTML, {$cards} card" );
	}
}

// 5. Griglia fissata su un'area (oc:9120): i percorsi dell'area, 12 per pagina, senza le faccette del suo overlay
$fx          = require __DIR__ . '/area-pages-fixture.php';
$restore_all = function () use ( $fx, $restore ) {
	$fx['restore']();
	$restore();
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore_all ) {
		$restore_all();
		echo 'FAIL: errore nel test: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);
$area_copy = [];
for ( $i = 1; $i <= 13; $i++ ) {
	$area_copy[] = $track( 100 + $i, 1 === $i ? [ 11, 21 ] : [ 11 ] );
}
$area_copy[] = $track( 200, [ 12 ] );
update_option( WMWP_TRACKS_COPY_OPTION, $area_copy, false );
wmwp_grid_rendered( false );
$area_html    = do_shortcode( '[wmwp_tracks_grid id="' . WMWP_AREA_GRID_ID . '" area="11"]' );
$area_results = substr( $area_html, 0, (int) strpos( $area_html, '<template' ) );
$check( 12 === substr_count( $area_results, 'data-wmwp="link"' ) && false === strpos( $area_results, 'Sentiero 200' ), 'area: 12 card della prima pagina, solo percorsi dell\'area' );
$area_inline = (array) wp_scripts()->get_data( 'wmwp-search', 'before' );
$area_inline = (string) end( $area_inline );
$check( false !== strpos( $area_inline, '"area":11' ), 'area: chiave area nella source del JS' );
$check( false === strpos( $area_inline, 'Aree geografiche' ) && false !== strpos( $area_inline, 'Aree catastali' ), 'area: faccetta del suo overlay tolta, l\'altra resta' );
$expanded = wmwp_app_expand_facets( [ [ 'key' => 'activity', 'type' => 'list', 'field' => 'taxonomyActivities' ], [ 'from_overlays' => true ] ], 'it' );
$kept     = wmwp_grid_drop_area_facets( $expanded, 11 );
$check( 3 === count( $expanded ) && [ 'activity', $expanded[2]['key'] ] === array_column( $kept, 'key' ), 'wmwp_grid_drop_area_facets: toglie solo la faccetta con l\'area, nell\'ordine' );
$check( null === wmwp_grid_area_config( [ 'type' => 'tracks' ], 999 ) && 11 === ( wmwp_grid_area_config( [ 'type' => 'tracks' ], 11 )['layer'] ?? null ), 'wmwp_grid_area_config: layer dall\'area, null fuori dagli overlay' );
wmwp_grid_rendered( false );
$check( wmwp_grid_message( 'tracks' ) === do_shortcode( '[wmwp_tracks_grid id="' . WMWP_AREA_GRID_ID . '" area="999"]' ), 'area sconosciuta: messaggio' );
$request = new WP_REST_Request( 'GET', '/wmwp/v1/tracks' );
$request->set_query_params( [ 'grid' => WMWP_AREA_GRID_ID, 'grid_area' => '11', 'lang' => 'it' ] );
$response = rest_do_request( $request );
$check( 200 === $response->get_status() && 13 === (int) ( $response->get_data()['total'] ?? 0 ), 'rotta con grid_area: 13 percorsi dell\'area' );
$request->set_query_params( [ 'grid' => WMWP_AREA_GRID_ID, 'grid_area' => '999', 'lang' => 'it' ] );
$response = rest_do_request( $request );
$check( 404 === $response->get_status() && 'wmwp_grid_unknown' === ( $response->get_data()['code'] ?? '' ), 'rotta con area sconosciuta: 404 wmwp_grid_unknown' );
$restore_all();
restore_exception_handler();

if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
