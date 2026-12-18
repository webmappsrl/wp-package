<?php
/**
 * Dati di prova delle pagine delle aree (oc:9120), per i test `area-pages-*.php` e `grid-render.php`: una pagina base
 * pubblicata, la riga «pagina ↔ overlay» dal filter `wmwp_area_page_rows`, un config.json con due overlay (aree
 * geografiche 11 Sarcidano con foto, 12 Coros, 13 e 14 Gallura, 15 Ogliastra; aree catastali 21 Area F) e una copia
 * delle tracce con 13 percorsi in Sarcidano (uno anche in Area F) e nessuno in Coros.
 *
 * Uso: `$fx = require __DIR__ . '/area-pages-fixture.php';` — chiavi `base` (percorso della pagina base), `page`,
 * `url` e `other` (overlay), `row`, `config`, `tracks`, `set_rows( array $rows )` per cambiare le righe del tema,
 * `restore( list<int> $extra_pages = [] )` che rimette tutto com'era.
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

// Non è un test: lanciato da solo con `wp eval-file` scriverebbe i dati di prova senza rimetterli (oc:9128)
$wmwp_included_by = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 1 )[0]['function'] ?? '';
if ( ! in_array( $wmwp_included_by, [ 'require', 'require_once', 'include', 'include_once' ], true ) ) {
	echo "FAIL: file di supporto, si include da un test\n";
	exit( 1 );
}
unset( $wmwp_included_by );

return ( function (): array {
	$names = [ WMWP_AREA_PAGES_OPTION, WMWP_OPTION_SHARD, WMWP_OPTION_APP_ID, WMWP_APP_CONFIG_OPTION, WMWP_APP_OVERLAY_LAYERS_OPTION, WMWP_TRACKS_COPY_OPTION, WMWP_TRACKS_COUNTS_OPTION ];
	$saved = [];
	foreach ( $names as $name ) {
		$saved[ $name ] = get_option( $name, null );
	}
	$state  = (object) [ 'rows' => [] ];
	$filter = function ( array $list ) use ( $state ): array {
		return array_merge( $list, $state->rows );
	};
	$page   = (int) wp_insert_post(
		[
			'post_type'   => 'page',
			'post_status' => 'publish',
			'post_title'  => 'Carte di prova',
			'post_name'   => 'test-carte-' . strtolower( wp_generate_password( 6, false ) ),
		]
	);
	// Le righe del tema attivo (sul sito di Forestas la pagina «Carte», con il primo overlay con aree) restano fuori dal
	// test: prenderebbero l'overlay di prova, e righe e link attesi cambierebbero. Si rimettono nel ripristino
	// Una copia: remove_all_filters() svuota l'oggetto WP_Hook che resta in $wp_filter
	$theme_rows_hook = isset( $GLOBALS['wp_filter']['wmwp_area_page_rows'] ) ? clone $GLOBALS['wp_filter']['wmwp_area_page_rows'] : null;
	remove_all_filters( 'wmwp_area_page_rows' );
	$restore = function ( array $extra_pages = [] ) use ( $saved, $filter, $page, $theme_rows_hook ) {
		remove_filter( 'wmwp_area_page_rows', $filter );
		if ( null !== $theme_rows_hook ) {
			$GLOBALS['wp_filter']['wmwp_area_page_rows'] = $theme_rows_hook;
		}
		unset( $GLOBALS['wmwp_area'], $GLOBALS['wmwp_detail_unavailable'] );
		set_query_var( 'wmwp_area_path', '' );
		foreach ( array_merge( array_reverse( $extra_pages ), [ $page ] ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
		foreach ( $saved as $name => $value ) {
			null === $value ? delete_option( $name ) : update_option( $name, $value, false );
		}
	};

	$url   = 'https://shard.test/fc/2.geojson';
	$other = 'https://shard.test/fc/3.geojson';
	delete_option( WMWP_AREA_PAGES_OPTION );
	add_filter( 'wmwp_area_page_rows', $filter );
	$state->rows = [ [ 'page' => $page, 'overlay' => $url ] ];

	$media  = [
		'original_url'          => 'https://shard.test/media/9/feature-image-11-ab.jpg',
		'file_name'             => 'feature-image-11-ab.jpg',
		'generated_conversions' => [ 'thumbnail_400_200' => true, 'thumbnail_1440_500' => true ],
		// oc:9190: didascalia per lingua e crediti scritti in Nova
		'custom_properties'     => [ 'caption' => [ 'it' => 'Altopiano del Sarcidano', 'en' => '' ], 'author' => 'Autore', 'credits' => ' ' ],
	];
	$config = [
		'url'    => wmwp_app_config_url(),
		'config' => [
			'MAP' => [
				'layers'   => [
					[ 'id' => 11, 'name' => [ 'it' => 'Sarcidano', 'en' => 'Sarcidano' ], 'title' => [ 'it' => 'Sarcidano' ], 'description' => [ 'it' => 'Altopiani <b>calcarei</b>...' ], 'feature_image' => 'https://shard.test/media/9/conversions/feature-image-11-ab-thumbnail_400_200.jpg', 'media' => [ $media ] ],
					[ 'id' => 12, 'name' => [ 'it' => 'Coros' ] ],
					[ 'id' => 13, 'name' => [ 'it' => 'Gallura' ] ],
					[ 'id' => 14, 'name' => [ 'it' => 'Gallura' ] ],
					[ 'id' => 15, 'title' => [ 'it' => 'Ogliastra' ] ],
					[ 'id' => 21, 'name' => [ 'it' => 'Area F' ] ],
				],
				'controls' => [
					'overlays' => [
						[ 'label' => [ 'it' => 'Aree geografiche' ], 'type' => 'button', 'url' => $url ],
						[ 'label' => [ 'it' => 'Aree catastali' ], 'type' => 'button', 'url' => $other ],
					],
				],
			],
		],
	];
	update_option( WMWP_OPTION_SHARD, 'forestasdev' );
	update_option( WMWP_OPTION_APP_ID, 1 );
	update_option( WMWP_APP_CONFIG_OPTION, $config, false );
	update_option( WMWP_APP_OVERLAY_LAYERS_OPTION, [ $url => [ 15, 14, 13, 12, 11 ], $other => [ 21 ] ], false );
	$tracks = [];
	for ( $i = 1; $i <= 13; $i++ ) {
		$tracks[] = [ 'id' => $i, 'layers' => 1 === $i ? [ 11, 21 ] : [ 11 ] ];
	}
	update_option( WMWP_TRACKS_COPY_OPTION, $tracks, false );
	update_option( WMWP_TRACKS_COUNTS_OPTION, wmwp_tracks_counts_build( $tracks, (array) apply_filters( 'wmwp_tracks_count_rules', [] ) ), false );

	return [
		'base'       => get_page_uri( $page ),
		'page'       => $page,
		'url'        => $url,
		'other'      => $other,
		'row'        => wmwp_area_page_rows()[0] ?? [],
		'config'     => $config,
		'tracks'     => $tracks,
		'set_rows'   => function ( array $rows ) use ( $state ) {
			$state->rows = $rows;
		},
		// Per i test del tema, che provano proprio le sue righe: rimette i suoi filter accanto a quello della fixture
		'theme_rows' => function () use ( $theme_rows_hook ) {
			foreach ( null !== $theme_rows_hook ? $theme_rows_hook->callbacks : [] as $priority => $callbacks ) {
				foreach ( $callbacks as $callback ) {
					add_filter( 'wmwp_area_page_rows', $callback['function'], (int) $priority, (int) $callback['accepted_args'] );
				}
			}
		},
		'restore'    => $restore,
	];
} )();
