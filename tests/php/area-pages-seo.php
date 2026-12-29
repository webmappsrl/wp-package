<?php
/**
 * Test (oc:9120): SEO, lingue e sitemap delle pagine delle aree. Titolo del documento dal nome dell'area, meta
 * (descrizione tagliata, foto, URL) anche per Impreza, canonical, hreflang, selettore di lingua di WPML prima che la
 * pagina sia caricata, sitemap senza le aree con 0 percorsi e senza sottotipo quando non ci sono righe.
 * Si lancia con: wp eval-file tests/php/area-pages-seo.php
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

$fx = require __DIR__ . '/area-pages-fixture.php';
set_exception_handler(
	function ( Throwable $e ) use ( $fx ) {
		$fx['restore']();
		echo 'FAIL: errore nel test: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);
$langs = wmwp_detail_languages();
$long  = str_repeat( 'Altopiano calcareo con boschi di leccio ', 8 );
$fx['config']['config']['MAP']['layers'][0]['description'] = [ 'it' => '<p>' . $long . '</p>' ];
update_option( WMWP_APP_CONFIG_OPTION, $fx['config'], false );

// oc:9257: spazio fra un paragrafo e l'altro, e un `<` scritto nel testo non taglia la frase
$fx['config']['config']['MAP']['layers'][0]['description'] = [ 'it' => '<p>Quota &lt;500 m</p><p>poi si sale</p>' ];
update_option( WMWP_APP_CONFIG_OPTION, $fx['config'], false );
$short_meta = wmwp_area_meta( wmwp_area_build( $fx['row'], 11, 'it' ) );
$check( 'Quota <500 m poi si sale' === $short_meta['description'], 'meta description: ' . $short_meta['description'] );
$fx['config']['config']['MAP']['layers'][0]['description'] = [ 'it' => '<p>' . $long . '</p>' ];
update_option( WMWP_APP_CONFIG_OPTION, $fx['config'], false );

// Meta della pagina dell'area
$GLOBALS['wmwp_area'] = wmwp_area_build( $fx['row'], 11, 'it' );
$area                 = wmwp_area_current();
$meta                 = wmwp_page_meta();
$check( is_array( $meta ) && 'Sarcidano' === $meta['title'] && $area['url'] === $meta['url'], 'titolo e URL dei meta: ' . wp_json_encode( $meta ) );
$check( is_array( $meta ) && mb_strlen( $meta['description'] ) <= 161 && 0 === strpos( $long, rtrim( $meta['description'], '…' ) ), 'descrizione tagliata sulla parola' );
$check( is_array( $meta ) && $area['photo']['url'] === $meta['image'], 'immagine dalla foto dell\'area' );
$check( 0 === strpos( wp_get_document_title(), 'Sarcidano – ' ), 'titolo del documento: ' . wp_get_document_title() );
$tags = apply_filters( 'us_meta_tags', [ 'og:url' => 'x', 'description' => 'x' ] );
$check( $area['url'] === ( $tags['og:url'] ?? '' ) && $meta['description'] === ( $tags['description'] ?? '' ), 'meta di Impreza dall\'area' );
$check( false !== strpos( (string) apply_filters( 'us_rel_canonical', '' ), $area['url'] ), 'canonical di Impreza dall\'area' );
add_filter(
	'wmwp_area_meta',
	function ( array $meta ): array {
		$meta['title'] = 'Altro';
		return $meta;
	}
);
$check( 'Altro' === ( wmwp_page_meta()['title'] ?? '' ), 'filtro wmwp_area_meta' );

// hreflang e selettore di lingua
if ( count( $langs ) > 1 ) {
	ob_start();
	do_action( 'wp_head' );
	$head = (string) ob_get_clean();
	$check( 1 === preg_match( '#<link rel="alternate" hreflang="x-default" href="' . preg_quote( esc_url( $area['url'] ), '#' ) . '">#', $head ), 'hreflang x-default sull\'area' );
	$check( substr_count( $head, 'rel="alternate" hreflang=' ) >= count( $langs ) + 1, 'un hreflang per lingua più x-default' );
	unset( $GLOBALS['wmwp_area'] );
	set_query_var( 'wmwp_area_path', $fx['base'] . '/sarcidano' );
	$languages = [];
	foreach ( $langs as $code ) {
		$languages[ $code ] = [ 'code' => $code, 'url' => home_url( '/' ) ];
	}
	$out = apply_filters( 'icl_ls_languages', $languages );
	$check( wmwp_area_url( $fx['row'], 11, $langs[1] ) === ( $out[ $langs[1] ]['url'] ?? '' ), 'selettore di lingua prima del caricamento: ' . ( $out[ $langs[1] ]['url'] ?? '' ) );
	set_query_var( 'wmwp_area_path', '' );
}
unset( $GLOBALS['wmwp_area'] );
$check( null === wmwp_page_meta(), 'nessun meta fuori dalle pagine delle aree e dai dettagli' );

// Sitemap: ogni area in ogni lingua, tranne quelle con 0 percorsi; senza righe niente sottotipo
$urls = wmwp_area_sitemap_urls();
$check( in_array( wmwp_area_url( $fx['row'], 11, $langs[0] ), $urls, true ) && count( $urls ) === count( $langs ), 'la sola area con percorsi (Sarcidano) in ogni lingua (' . count( $urls ) . ')' );
$check( ! in_array( wmwp_area_url( $fx['row'], 12, $langs[0] ), $urls, true ), 'Coros, con 0 percorsi, fuori dalla sitemap' );
$provider = new WMWP_Detail_Sitemap_Provider();
$check( array_key_exists( 'area', $provider->get_object_subtypes() ), 'sottotipo area' );
$check( count( $provider->get_url_list( 1, 'area' ) ) === count( $urls ), 'URL del sottotipo area' );
delete_option( WMWP_TRACKS_COUNTS_OPTION );
delete_option( WMWP_TRACKS_COPY_OPTION );
$check( count( wmwp_area_sitemap_urls() ) === 5 * count( $langs ), 'senza copia delle tracce il numero manca e le aree restano' );
$fx['set_rows']( [] );
$check( ! array_key_exists( 'area', $provider->get_object_subtypes() ) && [] === wmwp_area_sitemap_urls(), 'senza righe niente sottotipo' );
$check( [ 'track', 'poi' ] === array_keys( $provider->get_object_subtypes() ), 'sottotipi dei dettagli invariati' );

$fx['restore']();
restore_exception_handler();
if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
