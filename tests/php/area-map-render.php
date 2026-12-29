<?php
/**
 * Test (oc:9005): mappa delle aree di un overlay. wmwp_area_map() disegna le aree dai path preparati al rinnovo, in
 * ordine geografico, come pulsanti con lo stato «premuto» (la prima premuta), con la card dell'area scelta, la legenda
 * delle fasce del tema (filter `wmwp_area_map_config`) e l'elenco in un <details>; un'area con 0 percorsi non ha link;
 * i testi del layer escono come testo, tranne la descrizione, che tiene la formattazione dell'editor (oc:9257), con
 * `lang` quando sono nella lingua di ripiego; senza copia delle tracce niente
 * numeri; un overlay chiesto che non c'è più lascia il posto al primo con aree, con una riga di log.
 * Fixture: tests/fixtures/overlay-shared-border.geojson.
 * Si lancia con: wp eval-file tests/php/area-map-render.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Rimette le opzioni com'erano.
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

$saved = [];
foreach ( [ WMWP_OPTION_SHARD, WMWP_OPTION_APP_ID, WMWP_APP_CONFIG_OPTION, WMWP_APP_OVERLAY_LAYERS_OPTION, WMWP_AREA_MAP_PATHS_OPTION, WMWP_TRACKS_COPY_OPTION, WMWP_TRACKS_COUNTS_OPTION ] as $name ) {
	$saved[ $name ] = get_option( $name, null );
}
$config_filter = fn( array $config ): array => [
	'bands' => [
		[ 'min' => 0, 'max' => 0, 'class' => 'band-0', 'label' => 'none' ],
		[ 'min' => 1, 'max' => null, 'class' => 'band-1', 'label' => '1 or more' ],
	],
	'link'         => fn( int $layer, string $lang ): ?string => 'https://site.test/search/?layer=' . $layer,
	'card_tag'     => 'Territorial area',
	'count_detail' => fn( int $layer, ?int $count, string $lang ): string => 1 === $layer ? ' · of which 1 trail' : '',
	'list_help'    => 'Routes per area.',
];
// Le righe del tema attivo (sul sito di Forestas la pagina «Carte», con il primo overlay con aree) restano fuori dal
// test: prenderebbero l'overlay di prova, e righe e link attesi cambierebbero. Si rimettono nel ripristino
// Una copia: remove_all_filters() svuota l'oggetto WP_Hook che resta in $wp_filter
$theme_rows_hook = isset( $GLOBALS['wp_filter']['wmwp_area_page_rows'] ) ? clone $GLOBALS['wp_filter']['wmwp_area_page_rows'] : null;
remove_all_filters( 'wmwp_area_page_rows' );
$log_file = wp_tempnam( 'area-map-log' );
$old_log  = ini_get( 'error_log' );
$restore  = function () use ( $saved, $config_filter, $old_log, $log_file, $theme_rows_hook ) {
	restore_previous_locale();
	if ( null !== $theme_rows_hook ) {
		$GLOBALS['wp_filter']['wmwp_area_page_rows'] = $theme_rows_hook;
	}
	remove_filter( 'wmwp_area_map_config', $config_filter );
	ini_set( 'error_log', (string) $old_log );
	@unlink( $log_file );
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
add_filter( 'wmwp_area_map_config', $config_filter );
// I testi del plugin si controllano in inglese, la lingua di base, qualunque sia la lingua del sito
switch_to_locale( 'en_US' );

$url = 'http://shard.test/fc/2.geojson';
update_option( WMWP_OPTION_SHARD, 'forestasdev' );
update_option( WMWP_OPTION_APP_ID, 1 );
update_option(
	WMWP_APP_CONFIG_OPTION,
	[
		'url'    => wmwp_app_config_url(),
		'config' => [
			'MAP' => [
				'layers'   => [
					// oc:9190: la foto dell'area 49 di produzione, con la virgola nel nome del file, e i crediti da Nova
					[
						'id'            => 1,
						'title'         => [ 'it' => 'Nord', 'en' => 'North' ],
						// oc:9257: il testo inglese cancellato in Nova resta `<p></p>`: vale come mancante
						'description'   => [ 'it' => '<p><span style="color: #fff">Monti <b>alti</b> &amp; <a href="https://site.test">laghi</a></span></p>', 'en' => '<p></p>' ],
						'feature_image' => 'https://img.test/media/305741/conversions/Fiume-presso-località-Esempio,-Area_Autore-thumbnail_400_200.jpg',
						'media'         => [
							[
								'original_url'          => 'https://img.test/media/305741/Fiume-presso-località-Esempio,-Area_Autore.jpeg',
								'file_name'             => 'Fiume-presso-località-Esempio,-Area_Autore.jpeg',
								'generated_conversions' => [ 'thumbnail_400_200' => true, 'thumbnail_1920_1080' => true ],
								'custom_properties'     => [ 'caption' => [ 'it' => 'Il Flumendosa', 'en' => 'The <b>Flumendosa</b>' ], 'author' => 'Autore <i>prova</i>', 'credits' => '' ],
							],
						],
					],
					[ 'id' => 2, 'title' => [ 'it' => 'Sud' ], 'description' => [ 'it' => 'Pianura' ] ],
				],
				'controls' => [ 'overlays' => [ [ 'label' => [ 'it' => 'Aree geografiche' ], 'type' => 'button', 'url' => $url ] ] ],
			],
		],
	],
	false
);
update_option( WMWP_APP_OVERLAY_LAYERS_OPTION, [ $url => [ 2, 1 ] ], false );
$collection = json_decode( (string) file_get_contents( WMWP_PATH . 'tests/fixtures/overlay-shared-border.geojson' ), true );
$areas      = array_values( array_filter( wmwp_app_overlay_areas_from( $collection ), fn( array $a ): bool => in_array( (int) $a['layer_id'], [ 1, 2 ], true ) ) );
wmwp_area_map_paths_update( [ $url => [ 'areas' => $areas ] ] );
update_option( WMWP_TRACKS_COPY_OPTION, [ [ 'id' => 1 ] ], false );
// Con le regole del tema attivo, come un commit vero: senza, wmwp_tracks_counts() li ricalcolerebbe dalla copia di prova
update_option( WMWP_TRACKS_COUNTS_OPTION, wmwp_tracks_counts_build( [ [ 'id' => 1, 'layers' => [ 1 ] ], [ 'id' => 2, 'layers' => [ 1 ] ] ], (array) apply_filters( 'wmwp_tracks_count_rules', [] ) ), false );

$html = wmwp_area_map(
	[
		'overlay' => $url,
		'lang'    => 'en',
	]
);

// oc:9190: la card mostra l'originale, con la miniatura di riserva; alt dalla didascalia nella lingua, «Credits foto»
$thumb    = 'https://img.test/media/305741/conversions/Fiume-presso-località-Esempio,-Area_Autore-thumbnail_400_200.jpg';
$original = 'https://img.test/media/305741/Fiume-presso-località-Esempio,-Area_Autore.jpeg';
$check( false !== strpos( $html, 'src="' . esc_url( $original ) . '" data-wmwp-fallback="' . esc_url( $thumb ) . '"' ), 'originale in src, miniatura di riserva' );
$check( false === strpos( $html, 'srcset=' ) && false === strpos( $html, 'thumbnail_1920_1080' ), 'niente srcset né conversione 1920×1080' );
$check( 1 === preg_match( '#alt="The &lt;b&gt;Flumendosa&lt;/b&gt;" loading#', $html ), 'alt dalla didascalia inglese, come testo, senza lang' );
$check( 1 === preg_match( '#<div class="wmwp-area-map__card-media">.*<div class="wmwp-credits is-hidden">.*Autore &lt;i&gt;prova&lt;/i&gt;.*</div>\s*</div>#s', $html ), '«Credits foto» nella foto della card, con l\'autore come testo' );
$check( 1 === preg_match( '#data-wmwp-credits="credits" hidden>#', $html ), 'crediti vuoti nascosti nella card' );
$data_json = preg_match( '#<script type="application/json" class="wmwp-area-map__data">(.*?)</script>#s', $html, $m ) ? json_decode( $m[1], true ) : [];
$check( ( $data_json[1]['image'] ?? '' ) === $original && ( $data_json[1]['fallback'] ?? '' ) === $thumb && ! array_key_exists( 'srcset', $data_json[1] ?? [] ) && 'The <b>Flumendosa</b>' === ( $data_json[1]['alt'] ?? '' ) && 'Autore <i>prova</i>' === ( $data_json[1]['author'] ?? '' ) && array_key_exists( 'credits', $data_json[1] ?? [] ) && null === $data_json[1]['credits'], 'foto e crediti nei dati del JS: ' . wp_json_encode( $data_json[1] ?? [] ) );
$check( array_key_exists( 'alt_lang', $data_json[1] ?? [] ) && null === $data_json[1]['alt_lang'], 'lingua dell\'alt nei dati del JS (null: è quella della pagina)' );
// Didascalia scritta come testo semplice (il campo unico di Nova, in italiano) su una pagina inglese: alt con lang="it"
$plain_config = get_option( WMWP_APP_CONFIG_OPTION );
$plain_config['config']['MAP']['layers'][0]['media'][0]['custom_properties']['caption'] = 'Il Flumendosa';
update_option( WMWP_APP_CONFIG_OPTION, $plain_config, false );
$plain_html = wmwp_area_map( [ 'overlay' => $url, 'lang' => 'en' ] );
$plain_data = preg_match( '#<script type="application/json" class="wmwp-area-map__data">(.*?)</script>#s', $plain_html, $plain_match ) ? json_decode( $plain_match[1], true ) : [];
$check( 1 === preg_match( '#alt="Il Flumendosa" lang="it" loading#', $plain_html ) && 'it' === ( $plain_data[1]['alt_lang'] ?? '' ), 'didascalia italiana su pagina inglese: lang="it" nella card e nei dati del JS' );
// Layer con la sola miniatura e senza media (originale sconosciuto): la card resta sulla miniatura, senza riserva
$thumb_config = get_option( WMWP_APP_CONFIG_OPTION );
$thumb_config['config']['MAP']['layers'][0]['media'] = [];
update_option( WMWP_APP_CONFIG_OPTION, $thumb_config, false );
$thumb_html = wmwp_area_map( [ 'overlay' => $url, 'lang' => 'en' ] );
$thumb_data = preg_match( '#<script type="application/json" class="wmwp-area-map__data">(.*?)</script>#s', $thumb_html, $thumb_match ) ? json_decode( $thumb_match[1], true ) : [];
$check( false !== strpos( $thumb_html, 'src="' . esc_url( $thumb ) . '" alt=' ) && $thumb === ( $thumb_data[1]['image'] ?? '' ) && array_key_exists( 'fallback', $thumb_data[1] ?? [] ) && null === $thumb_data[1]['fallback'], 'senza media: miniatura in src, nessuna riserva' );
update_option( WMWP_APP_CONFIG_OPTION, $plain_config, false );
$check( array_key_exists( 'fallback', $data_json[2] ?? [] ) && null === $data_json[2]['fallback'] && '' === $data_json[2]['alt'] && null === $data_json[2]['author'], 'area senza foto: niente riserva né crediti' );

// Aree: pulsanti in ordine geografico, la prima premuta
preg_match_all( '/<a [^>]*role="button"[^>]*>/', $html, $buttons );
$check( 2 === count( $buttons[0] ), 'due aree come pulsanti: ' . count( $buttons[0] ) );
$check( false !== strpos( $buttons[0][0] ?? '', 'aria-pressed="true"' ) && false !== strpos( $buttons[0][1] ?? '', 'aria-pressed="false"' ), 'la prima area premuta, la seconda no' );
$check( false !== strpos( $buttons[0][0] ?? '', 'data-wmwp-area="1"' ), 'Nord (più a nord) per prima: ' . ( $buttons[0][0] ?? '' ) );
$check( false !== strpos( $buttons[0][0] ?? '', 'aria-label="North, 2 routes"' ), 'nome e numero per lo screen reader: ' . ( $buttons[0][0] ?? '' ) );
$check( false !== strpos( $buttons[0][0] ?? '', 'band-1' ) && false !== strpos( $buttons[0][1] ?? '', 'band-0' ), 'fasce del tema' );

// Card, legenda, link di salto, messaggio di stato
$check( false !== strpos( $html, 'Skip the areas map' ), 'link per saltare la mappa' );
$check( false !== strpos( $html, 'role="status"' ), 'messaggio di stato' );
$check( false !== strpos( $html, '1 or more' ), 'legenda delle fasce' );
$check( false !== strpos( $html, 'https://site.test/search/?layer=1' ), 'link ai percorsi della prima area' );
// oc:9257: descrizione con la formattazione dell'editor, senza colori né link, all'apertura e nei dati del JS
$check( 1 === preg_match( '#<div class="wmwp-area-map__card-description"><div data-wmwp-area-card="description" lang="it"><p>Monti <b>alti</b> &amp; laghi</p></div></div>#', $html ), 'descrizione formattata, italiana su pagina inglese con lang="it"' );
$check( '<p>Monti <b>alti</b> &amp; laghi</p>' === ( $data_json[1]['description_html'] ?? '' ) && 'it' === ( $data_json[1]['description_lang'] ?? '' ) && ! array_key_exists( 'description', $data_json[1] ?? [] ), 'descrizione formattata nei dati del JS: ' . wp_json_encode( $data_json[1]['description_html'] ?? null ) );
$check( '<p>Pianura</p>' === ( $data_json[2]['description_html'] ?? '' ), 'descrizione senza tag: un paragrafo' );

// Numeri dentro le aree (decorativi: nome e numero sono nel pulsante), legenda con l'area scelta
$check( false !== strpos( $html, '<g class="wmwp-area-map__numbers" aria-hidden="true">' ) && 1 === preg_match( '#<text x="-?\d+" y="-?\d+">2</text>#', $html ) && 1 === preg_match( '#<text x="-?\d+" y="-?\d+">0</text>#', $html ), 'numero di percorsi dentro ogni area' );
$check( false !== strpos( $html, 'wmwp-area-map__swatch--selected' ) && false !== strpos( $html, 'selected area' ), 'legenda con l\'area scelta' );
// Card: etichetta e riga in più del tema, numero e parola separati
$check( false !== strpos( $html, '<span class="wmwp-area-map__card-tag">Territorial area</span>' ), 'etichetta della card dal tema' );
$check( 1 === preg_match( '#<b class="wmwp-area-map__card-number" data-wmwp-area-card="number">2</b> <span data-wmwp-area-card="word">routes</span><span data-wmwp-area-card="detail"> · of which 1 trail</span>#', $html ), 'numero, parola e riga del tema nella card' );
$check( false !== strpos( $html, '"number":"2"' ) && false !== strpos( $html, '"word":"routes"' ) && false !== strpos( $html, '"detail":" · of which 1 trail"' ), 'numero, parola e riga nei dati del JS' );
$check( false !== strpos( $html, '<p class="wmwp-area-map__list-help">Routes per area.</p>' ), 'aiuto dell\'elenco dal tema' );
// Area scelta all'inizio: quella con più percorsi, anche se non è la prima in ordine geografico
update_option( WMWP_TRACKS_COUNTS_OPTION, wmwp_tracks_counts_build( [ [ 'id' => 1, 'layers' => [ 1 ] ], [ 'id' => 2, 'layers' => [ 2 ] ], [ 'id' => 3, 'layers' => [ 2 ] ] ], (array) apply_filters( 'wmwp_tracks_count_rules', [] ) ), false );
$most = wmwp_area_map( [ 'overlay' => $url, 'lang' => 'en' ] );
preg_match_all( '/<a [^>]*role="button"[^>]*>/', $most, $most_buttons );
$check( false !== strpos( $most_buttons[0][1] ?? '', 'aria-pressed="true"' ) && false !== strpos( $most_buttons[0][0] ?? '', 'aria-pressed="false"' ), 'scelta all\'inizio l\'area con più percorsi' );
update_option( WMWP_TRACKS_COUNTS_OPTION, wmwp_tracks_counts_build( [ [ 'id' => 1, 'layers' => [ 1 ] ], [ 'id' => 2, 'layers' => [ 1 ] ] ], (array) apply_filters( 'wmwp_tracks_count_rules', [] ) ), false );

// Elenco: in <details>, l'area a 0 percorsi senza link
$check( false !== strpos( $html, '<details' ), 'elenco in un details' );
$check( false === strpos( $html, 'https://site.test/search/?layer=2' ), 'nessun link per l\'area con 0 percorsi' );

// Dati per il JS: stato già tradotto per ogni area
$check( false !== strpos( $html, 'Selected area: North, 2 routes' ), 'messaggio di stato tradotto nei dati del JS' );

// Pagine delle aree (oc:9120): con una riga sull'overlay della mappa, card ed elenco portano alla pagina dell'area
$base_page = (int) wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Carte mappa', 'post_name' => 'test-carte-mappa-' . strtolower( wp_generate_password( 6, false ) ) ] );
$area_rows = [ [ 'page' => $base_page, 'overlay' => $url ] ];
$rows_hook = function ( array $rows ) use ( &$area_rows ): array {
	return array_merge( $rows, $area_rows );
};
add_filter( 'wmwp_area_page_rows', $rows_hook );
$area_link = wmwp_area_url_for( $url, 1, 'en' );
$with_row  = wmwp_area_map( [ 'overlay' => $url, 'lang' => 'en' ] );
$check( '' !== $area_link && substr_count( $with_row, esc_url( $area_link ) ) >= 2 && false === strpos( $with_row, 'https://site.test/search/?layer=1' ), 'card ed elenco verso la pagina dell\'area: ' . $area_link );
$check( '' === wmwp_area_url_for( $url, 2, 'en' ) ? true : false === strpos( $with_row, esc_url( wmwp_area_url_for( $url, 2, 'en' ) ) ), 'area con 0 percorsi senza link' );
// Pagina inglese con la base tradotta (review finale di oc:9120): la mappa ha la lingua in due lettere («en»), WPML il
// codice con la regione («en-us»), con cui trova la pagina tradotta; il link porta alla base inglese, non all'italiana
$force_langs = fn() => [ 'it' => [ 'code' => 'it' ], 'en-us' => [ 'code' => 'en-us' ] ];
$base_en     = (int) wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Maps', 'post_name' => 'test-maps-' . strtolower( wp_generate_password( 6, false ) ) ] );
$translate   = fn( $id, $type = '', $original = false, $code = null ) => ( (int) $id === $base_page && 'en-us' === $code ) ? $base_en : $id;
add_filter( 'wpml_active_languages', $force_langs, 99 );
add_filter( 'wpml_object_id', $translate, 99, 4 );
$en_map = wmwp_area_map( [ 'overlay' => $url, 'lang' => 'en' ] );
remove_filter( 'wpml_object_id', $translate, 99 );
remove_filter( 'wpml_active_languages', $force_langs, 99 );
$check( false !== strpos( $en_map, '/' . get_post_field( 'post_name', $base_en ) . '/north/' ), 'pagina inglese: card verso la base tradotta, col codice WPML della lingua' );
wp_delete_post( $base_en, true );
// Slug delle aree calcolati una volta per overlay e lingua nella stessa richiesta, non per ogni card (review finale di
// oc:9120: circa 28 ms in più sulla home con 39 aree), e ricalcolati quando cambia il config.json
$reads       = 0;
$count_reads = function ( $value ) use ( &$reads ) {
	++$reads;
	return $value;
};
add_filter( 'option_' . WMWP_APP_OVERLAY_LAYERS_OPTION, $count_reads );
for ( $i = 0; $i < 5; $i++ ) {
	wmwp_area_url_for( $url, 1, 'en' );
}
remove_filter( 'option_' . WMWP_APP_OVERLAY_LAYERS_OPTION, $count_reads );
$check( $reads <= 1, 'slug delle aree calcolati una volta per overlay e lingua: ' . $reads . ' letture degli overlay in 5 indirizzi' );
$renamed = get_option( WMWP_APP_CONFIG_OPTION );
$saved   = $renamed;
$renamed['config']['MAP']['layers'][0]['title'] = [ 'it' => 'Nord Est', 'en' => 'North East' ];
update_option( WMWP_APP_CONFIG_OPTION, $renamed, false );
$renamed_url = wmwp_area_url_for( $url, 1, 'en' );
update_option( WMWP_APP_CONFIG_OPTION, $saved, false );
$check( false !== strpos( $renamed_url, '/north-east/' ) && false !== strpos( wmwp_area_url_for( $url, 1, 'en' ), '/north/' ), 'slug ricalcolati quando cambia il config.json: ' . $renamed_url );
$area_rows = [ [ 'page' => $base_page, 'overlay' => 'http://shard.test/fc/altro.geojson' ] ];
$check( false !== strpos( wmwp_area_map( [ 'overlay' => $url, 'lang' => 'en' ] ), 'https://site.test/search/?layer=1' ), 'riga su un altro overlay: link del tema' );
// Senza `overlay`, nella pagina base: l'overlay della sua riga, non il primo con aree
$second_url = 'http://shard.test/fc/3.geojson';
$two_config = get_option( WMWP_APP_CONFIG_OPTION );
$one_config = $two_config;
$two_config['config']['MAP']['controls']['overlays'][] = [ 'label' => [ 'it' => 'Sud soltanto' ], 'type' => 'button', 'url' => $second_url ];
update_option( WMWP_APP_CONFIG_OPTION, $two_config, false );
$one_layers = get_option( WMWP_APP_OVERLAY_LAYERS_OPTION );
$one_paths  = get_option( WMWP_AREA_MAP_PATHS_OPTION );
update_option( WMWP_APP_OVERLAY_LAYERS_OPTION, [ $url => [ 2, 1 ], $second_url => [ 2 ] ], false );
wmwp_area_map_paths_update( [ $url => [ 'areas' => $areas ], $second_url => [ 'areas' => array_values( array_filter( $areas, fn( array $a ): bool => 2 === (int) $a['layer_id'] ) ) ] ] );
$area_rows   = [ [ 'page' => $base_page, 'overlay' => $second_url ] ];
$saved_query = [ $GLOBALS['wp_query']->queried_object ?? null, $GLOBALS['wp_query']->queried_object_id ?? null ];
$GLOBALS['wp_query']->queried_object    = get_post( $base_page );
$GLOBALS['wp_query']->queried_object_id = $base_page;
$on_base = wmwp_area_map( [ 'lang' => 'en' ] );
[ $GLOBALS['wp_query']->queried_object, $GLOBALS['wp_query']->queried_object_id ] = $saved_query;
$off_base = wmwp_area_map( [ 'lang' => 'en' ] );
$check( false !== strpos( $on_base, 'data-wmwp-area="2"' ) && false === strpos( $on_base, 'data-wmwp-area="1"' ), 'nella pagina base la mappa del suo overlay' );
$check( false !== strpos( $off_base, 'data-wmwp-area="1"' ), 'fuori dalla pagina base il primo overlay con aree' );
update_option( WMWP_APP_CONFIG_OPTION, $one_config, false );
update_option( WMWP_APP_OVERLAY_LAYERS_OPTION, $one_layers, false );
update_option( WMWP_AREA_MAP_PATHS_OPTION, $one_paths, false );
remove_filter( 'wmwp_area_page_rows', $rows_hook );
wp_delete_post( $base_page, true );
$check( false !== strpos( wmwp_area_map( [ 'overlay' => $url, 'lang' => 'en' ] ), 'https://site.test/search/?layer=1' ), 'senza righe il link del tema, come prima' );

// Due mappe nella stessa pagina senza id: prefissi diversi, così skip link e aria non puntano alla prima (review
// oc:9005, C3); un id fatto solo di caratteri non validi non lascia il prefisso vuoto
$second = wmwp_area_map( [ 'overlay' => $url, 'lang' => 'en' ] );
preg_match( '/class="wmwp-area-map" id="([^"]+)"/', $html, $first_root );
preg_match( '/class="wmwp-area-map" id="([^"]+)"/', $second, $second_root );
$check( isset( $first_root[1], $second_root[1] ) && $first_root[1] !== $second_root[1] && false !== strpos( $second, 'href="#' . $second_root[1] . '-end"' ), 'due mappe senza id: prefissi diversi: ' . wp_json_encode( [ $first_root[1] ?? null, $second_root[1] ?? null ] ) );
$invalid = wmwp_area_map( [ 'overlay' => $url, 'lang' => 'en', 'id' => '!!' ] );
$check( 1 === preg_match( '/class="wmwp-area-map" id="wmwp-area-map[^"]*"/', $invalid ), 'id non valido: prefisso predefinito' );

// Link e immagine nei dati del JS ripuliti come nel template: un link «javascript:» non arriva (review oc:9005, C4)
$bad_link = fn( array $config ): array => [ 'link' => fn( int $layer, string $lang ): ?string => 'javascript:alert(1)' ] + $config;
add_filter( 'wmwp_area_map_config', $bad_link, 20 );
$bad = wmwp_area_map( [ 'overlay' => $url, 'lang' => 'en' ] );
remove_filter( 'wmwp_area_map_config', $bad_link, 20 );
$check( false === stripos( $bad, 'javascript:' ), 'link «javascript:» né nel markup né nei dati del JS' );

// Elenco in ordine alfabetico senza badare a maiuscole e accenti: «alto» prima di «Sud» (review oc:9005, C5)
$lower = get_option( WMWP_APP_CONFIG_OPTION );
$plain = $lower;
$lower['config']['MAP']['layers'][0]['title'] = [ 'en' => 'alto' ];
update_option( WMWP_APP_CONFIG_OPTION, $lower, false );
$sorted_html = wmwp_area_map( [ 'overlay' => $url, 'lang' => 'en' ] );
update_option( WMWP_APP_CONFIG_OPTION, $plain, false );
$list_part = (string) strstr( $sorted_html, '<details' );
$check( false !== strpos( $list_part, '>alto<' ) && strpos( $list_part, '>alto<' ) < strpos( $list_part, '>Sud<' ), 'elenco: «alto» prima di «Sud»' );

// Primo overlay del config.json senza aree: il ripiego salta a quello con aree (review oc:9005, C11)
$with_empty = get_option( WMWP_APP_CONFIG_OPTION );
$plain      = $with_empty;
array_unshift( $with_empty['config']['MAP']['controls']['overlays'], [ 'label' => [ 'it' => 'Vuoto' ], 'type' => 'button', 'url' => 'http://shard.test/fc/empty.geojson' ] );
update_option( WMWP_APP_CONFIG_OPTION, $with_empty, false );
$skip_empty = wmwp_area_map( [ 'lang' => 'it' ] );
update_option( WMWP_APP_CONFIG_OPTION, $plain, false );
$check( false !== strpos( $skip_empty, 'data-wmwp-area="1"' ), 'primo overlay senza aree: mappa del primo con aree' );

// Overlay chiesto che non c'è più: il primo con aree, e una riga di log
ini_set( 'error_log', $log_file );
$fallback = wmwp_area_map(
	[
		'overlay' => 'http://shard.test/fc/missing.geojson',
		'lang'    => 'it',
	]
);
wmwp_area_map( [ 'overlay' => 'http://shard.test/fc/missing.geojson', 'lang' => 'it' ] );
ini_set( 'error_log', (string) $old_log );
$check( false !== strpos( $fallback, 'data-wmwp-area="1"' ), 'ripiego sul primo overlay con aree' );
$check( 1 === substr_count( (string) file_get_contents( $log_file ), 'missing.geojson' ), 'una sola riga di log per l\'overlay sparito, non una a ogni visita' );
delete_transient( 'wmwp_area_map_missing_' . md5( 'http://shard.test/fc/missing.geojson' ) );

// Senza copia delle tracce: niente numeri, aree senza fascia
delete_option( WMWP_TRACKS_COPY_OPTION );
$nodata = wmwp_area_map( [ 'lang' => 'it' ] );
$check( false !== strpos( $nodata, 'wmwp-area-map__area--nodata' ) && false === strpos( $nodata, 'percorsi"' ) && false === strpos( $nodata, 'routes"' ), 'senza copia niente numeri' );
// R6: «nessun dato» al posto del numero, e niente legenda delle fasce (review oc:9005, C2 e C11)
$nodata_en = wmwp_area_map( [ 'lang' => 'en' ] );
$check( false !== strpos( $nodata_en, '<span data-wmwp-area-card="word">no data</span>' ) && false !== strpos( $nodata_en, '"word":"no data"' ), 'senza copia «no data» nella card e nei dati del JS' );
$check( false === strpos( $nodata_en, 'wmwp-area-map__legend' ), 'senza copia niente legenda' );
$check( 1 === preg_match( '#<details.*>North</span><span class="wmwp-area-map__list-count">no data</span>#s', $nodata_en ), 'senza copia «no data» anche nell\'elenco' );

// Senza path (cron non ancora passato): niente mappa
delete_option( WMWP_AREA_MAP_PATHS_OPTION );
$check( '' === wmwp_area_map( [ 'lang' => 'it' ] ), 'senza path nessun markup' );

$restore();
if ( $failures ) {
	echo 'FAIL: ' . implode( "\nFAIL: ", $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
