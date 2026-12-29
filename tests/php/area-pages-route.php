<?php
/**
 * Test (oc:9120): indirizzi delle pagine delle aree. Slug dal nome dell'area nella lingua, cercato solo fra le aree
 * dell'overlay della riga, con `<slug>-<layer id>` per i doppioni; 200 anche per un'area con 0 percorsi, 404 per un
 * indirizzo senza area o con l'overlay sparito, 503 senza copia del config.json. Dati dell'area per il template,
 * basi delle regole, pagina vera che vince, template `area.php`.
 * Si lancia con: wp eval-file tests/php/area-pages-route.php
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

$fx    = require __DIR__ . '/area-pages-fixture.php';
$extra  = [];
$base   = $fx['base'];
$url    = $fx['url'];
$other  = $fx['other'];
$row    = $fx['row'];
$config = $fx['config'];
$tracks = $fx['tracks'];
$pages  = [ 'base' => $fx['page'] ];
$media  = $config['config']['MAP']['layers'][0]['media'][0];
set_exception_handler(
	function ( Throwable $e ) use ( $fx, &$extra ) {
		$fx['restore']( $extra );
		echo 'FAIL: errore nel test: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);

// Slug dal nome, solo fra le aree dell'overlay della riga; il doppione prende il layer id
$check(
	[ 'sarcidano' => 11, 'coros' => 12, 'gallura' => 13, 'gallura-14' => 14, 'ogliastra' => 15 ] === wmwp_area_slugs( $row, 'it' ),
	'slug delle aree: ' . wp_json_encode( wmwp_area_slugs( $row, 'it' ) )
);

// Risoluzione
$found = wmwp_area_resolve( 'it', $base . '/sarcidano' );
$check( 200 === $found['status'] && 11 === ( $found['id'] ?? 0 ) && $row === ( $found['row'] ?? null ), 'area trovata: ' . wp_json_encode( $found ) );
$check( 200 === wmwp_area_resolve( 'it', '/' . $base . '/Coros/' )['status'], 'area con 0 percorsi trovata, percorso normalizzato' );
$check( 404 === wmwp_area_resolve( 'it', $base . '/nessuna' )['status'], 'slug sconosciuto: 404' );
$check( 404 === wmwp_area_resolve( 'it', $base . '/area-f' )['status'], 'area di un altro overlay: 404' );
$check( 404 === wmwp_area_resolve( 'it', 'altra/sarcidano' )['status'], 'base sconosciuta: 404' );

// URL e dati dell'area
$area_url = wmwp_area_url( $row, 11, 'it' );
$check( '/' . $base . '/sarcidano/' === substr( $area_url, - strlen( '/' . $base . '/sarcidano/' ) ), 'URL dell\'area: ' . $area_url );
$check( '' === wmwp_area_url( $row, 21, 'it' ), 'nessun URL per un\'area di un altro overlay' );
$check( $area_url === wmwp_area_url_for( $url, 11, 'it' ) && '' === wmwp_area_url_for( $other, 21, 'it' ), 'URL dall\'overlay, vuoto senza riga' );
$area = wmwp_area_build( $row, 11, 'it' );
$check( 'area' === $area['type'] && 11 === $area['id'] && 'Sarcidano' === $area['name'] && 13 === $area['count'], 'dati dell\'area: ' . wp_json_encode( $area ) );
$check( 'Altopiani calcarei...' === $area['description'] && null === $area['description_lang'], 'descrizione senza tag' );
$check( '<p>Altopiani <b>calcarei</b>...</p>' === ( $area['description_html'] ?? null ), 'descrizione formattata (oc:9257): ' . wp_json_encode( $area['description_html'] ?? null ) );
// oc:9257: testo inglese cancellato in Nova (`<p></p>`) → italiano con la sua lingua; colori incollati via, titoli e link restano
$rich_config = $config_before = get_option( WMWP_APP_CONFIG_OPTION );
$rich_config['config']['MAP']['layers'][0]['description'] = [ 'en' => '<p></p>', 'it' => '<h2>Storia</h2><p><span style="color: #fff">Vai <a href="https://x.test">qui</a></span></p>' ];
update_option( WMWP_APP_CONFIG_OPTION, $rich_config, false );
$rich_area = wmwp_area_build( $row, 11, 'en' );
$rich_config['config']['MAP']['layers'][0]['description'] = [ 'it' => '<p></p>' ];
update_option( WMWP_APP_CONFIG_OPTION, $rich_config, false );
$none_area = wmwp_area_build( $row, 11, 'it' );
update_option( WMWP_APP_CONFIG_OPTION, $config_before, false );
$check( 'it' === $rich_area['description_lang'] && 'Storia Vai qui' === $rich_area['description'], 'inglese vuoto: testo italiano semplice, con gli spazi fra i blocchi: ' . $rich_area['description'] );
$check( '<h2>Storia</h2><p><span>Vai <a href="https://x.test">qui</a></span></p>' === ( $rich_area['description_html'] ?? null ), 'descrizione completa senza colori: ' . wp_json_encode( $rich_area['description_html'] ?? null ) );
$check( '' === $none_area['description'] && '' === ( $none_area['description_html'] ?? null ) && null === $none_area['description_lang'], 'nessuna descrizione: vuota nelle due forme' );
$check( 'https://shard.test/media/9/conversions/feature-image-11-ab-thumbnail_1440_500.jpg' === ( $area['photo']['large'] ?? '' ), 'foto per la testata: ' . wp_json_encode( $area['photo'] ) );
$check( $media['original_url'] === ( $area['photo']['url'] ?? '' ) && str_ends_with( (string) ( $area['photo']['thumbnail'] ?? '' ), 'thumbnail_400_200.jpg' ), 'foto intera e miniatura' );
$check( get_permalink( $pages['base'] ) === $area['page_url'] && $pages['base'] === $area['page'] && $url === $area['overlay'] && 'Aree geografiche' === $area['overlay_label'], 'pagina base e overlay' );
$check( isset( $area['urls']['it'] ) && $area_url === $area['urls']['it'], 'URL per lingua' );
// oc:9190: didascalia nella lingua, poi in italiano; crediti vuoti come null; senza custom properties tutto null
$check( 'Altopiano del Sarcidano' === ( $area['photo']['caption'] ?? '' ) && 'Autore' === ( $area['photo']['author'] ?? '' ) && array_key_exists( 'credits', (array) $area['photo'] ) && null === $area['photo']['credits'], 'didascalia, autore e crediti della foto: ' . wp_json_encode( $area['photo'] ) );
$check( 'Altopiano del Sarcidano' === ( wmwp_area_build( $row, 11, 'en' )['photo']['caption'] ?? '' ), 'didascalia inglese vuota: quella italiana' );
$check( [ 'caption' => null, 'caption_lang' => null, 'author' => null, 'credits' => null ] === wmwp_media_credits( [ 'custom_properties' => [] ], 'it' ), 'custom properties come lista vuota: tutto null' );
$check( 'Testo' === wmwp_media_credits( [ 'custom_properties' => [ 'caption' => 'Testo' ] ], 'en' )['caption'], 'didascalia testo' );
// Lingua della didascalia per lo screen reader: il testo semplice è il campo unico di Nova, in italiano
$check( 'it' === wmwp_media_credits( [ 'custom_properties' => [ 'caption' => 'Testo' ] ], 'en_US' )['caption_lang'] && null === wmwp_media_credits( [ 'custom_properties' => [ 'caption' => 'Testo' ] ], 'it' )['caption_lang'], 'testo semplice: italiano, segnato solo sulla pagina inglese' );
$check( null === wmwp_media_credits( [ 'custom_properties' => [ 'caption' => [ 'it' => 'A', 'en' => 'B' ] ] ], 'en' )['caption_lang'] && 'it' === wmwp_media_credits( [ 'custom_properties' => [ 'caption' => [ 'it' => 'A' ] ] ], 'en' )['caption_lang'], 'oggetto per lingua: segnata solo la lingua di ripiego' );
$check( null === wmwp_media_credits( [ 'custom_properties' => [ 'author' => 'X' ] ], 'en' )['caption_lang'], 'senza didascalia: nessuna lingua' );
$check( null === wmwp_media_conversion_url( $media, 'thumbnail_1920_1080' ), 'conversione non generata: nessun indirizzo' );
// Più foto in un layer: quella della miniatura, non la prima di `media` (layer 1 di forestas)
$other_media = [ 'id' => 4347, 'original_url' => 'https://shard.test/media/4347/altra.jpg', 'file_name' => 'altra.jpg', 'custom_properties' => [ 'author' => 'Altro' ] ];
$shown_media = [ 'id' => 1676, 'original_url' => 'https://shard.test/media/1676/vista.jpg', 'file_name' => 'vista.jpg', 'custom_properties' => [ 'author' => 'Giusto' ] ];
$two_photos  = [ 'feature_image' => 'https://shard.test/media/1676/conversions/vista-thumbnail_400_200.jpg', 'media' => [ $other_media, $shown_media ] ];
$check( 1676 === ( wmwp_layer_media( $two_photos )['id'] ?? 0 ) && 'Giusto' === ( wmwp_area_photo( $two_photos, 'it' )['author'] ?? '' ) && $shown_media['original_url'] === ( wmwp_area_photo( $two_photos, 'it' )['url'] ?? '' ), 'più foto: quella della miniatura' );
$check( 4347 === ( wmwp_layer_media( [ 'feature_image' => 'https://shard.test/x.jpg', 'media' => [ $other_media, $shown_media ] ] )['id'] ?? 0 ) && [] === wmwp_layer_media( [ 'media' => [] ] ), 'senza corrispondenza la prima, senza media nessuna' );
$check( null === wmwp_area_build( $row, 12, 'it' )['photo'] && 0 === wmwp_area_build( $row, 12, 'it' )['count'], 'area senza foto e con 0 percorsi' );
$check( 'Ogliastra' === wmwp_area_build( $row, 15, 'it' )['name'], 'nome dal titolo del layer' );
$counts = get_option( WMWP_TRACKS_COUNTS_OPTION );
delete_option( WMWP_TRACKS_COUNTS_OPTION );
delete_option( WMWP_TRACKS_COPY_OPTION );
$check( null === wmwp_area_build( $row, 11, 'it' )['count'], 'senza copia delle tracce il numero manca' );
update_option( WMWP_TRACKS_COPY_OPTION, $tracks, false );
update_option( WMWP_TRACKS_COUNTS_OPTION, $counts, false );

// Basi delle regole di rewrite
$check( in_array( $base, wmwp_area_bases(), true ), 'base nelle regole: ' . wp_json_encode( wmwp_area_bases() ) );

// Overlay della riga sparito dal config.json: 404; senza copia del config.json: 503
update_option( WMWP_APP_OVERLAY_LAYERS_OPTION, [ $other => [ 21 ] ], false );
$check( 404 === wmwp_area_resolve( 'it', $base . '/sarcidano' )['status'], 'overlay sparito: 404' );
update_option( WMWP_APP_OVERLAY_LAYERS_OPTION, [ $url => [ 15, 14, 13, 12, 11 ], $other => [ 21 ] ], false );
delete_option( WMWP_APP_CONFIG_OPTION );
$check( 503 === wmwp_area_resolve( 'it', $base . '/sarcidano' )['status'], 'senza config.json: 503' );

// Richiesta: risposta e template
set_query_var( 'wmwp_area_path', $base . '/sarcidano' );
wmwp_area_template_redirect();
$check( wmwp_detail_unavailable() && null === wmwp_area_current(), 'senza config.json la pagina non è disponibile' );
unset( $GLOBALS['wmwp_detail_unavailable'] );
update_option( WMWP_APP_CONFIG_OPTION, $config, false );
wmwp_area_template_redirect();
$check( 11 === ( wmwp_area_current()['id'] ?? 0 ) && ! is_404(), 'area della richiesta' );
$check( str_ends_with( wmwp_area_template_include( 'x.php' ), '/area.php' ), 'template area.php' );
$check( in_array( 'wmwp-area', apply_filters( 'body_class', [] ), true ), 'classe del body' );
unset( $GLOBALS['wmwp_area'] );
set_query_var( 'wmwp_area_path', $base . '/nessuna' );
wmwp_area_template_redirect();
$check( is_404() && null === wmwp_area_current() && 'x.php' === wmwp_area_template_include( 'x.php' ), 'indirizzo senza area: 404' );
$GLOBALS['wp_query']->is_404 = false;

// Una pagina vera con lo stesso percorso la serve WordPress
$check( [ 'wmwp_area_path' => $base . '/sarcidano' ] === wmwp_area_request_vars( [ 'wmwp_area_path' => $base . '/sarcidano' ] ), 'senza pagina vera resta l\'area' );
$extra[] = $pages['child'] = (int) wp_insert_post( [ 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Sarcidano vera', 'post_name' => 'sarcidano', 'post_parent' => $pages['base'] ] );
$check( [ 'pagename' => $base . '/sarcidano' ] === wmwp_area_request_vars( [ 'wmwp_area_path' => $base . '/sarcidano' ] ), 'la pagina vera vince' );

$fx['restore']( $extra );
restore_exception_handler();
if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
