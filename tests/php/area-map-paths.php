<?php
/**
 * Test (oc:9005): path SVG delle aree di un overlay, preparati dal cron. La proiezione corregge la longitudine con il
 * coseno della latitudine media e rovescia l'asse y; le coordinate sono intere, i path usano spostamenti relativi e non
 * si semplifica un'area per conto suo, così lo stesso vertice dà lo stesso punto nelle due aree che lo condividono. Le aree escono in
 * ordine geografico (nord in alto, poi da ovest a est). wmwp_area_map_paths_update() scrive l'option per ogni overlay
 * con aree; wmwp_app_overlays() dà anche l'`url` dell'overlay.
 * Fixture: tests/fixtures/overlay-shared-border.geojson (coordinate finte: due quadrati con un lato in comune e un
 * MultiPolygon).
 * Si lancia con: wp eval-file tests/php/area-map-paths.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Rimette le opzioni com'erano.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$failures = [];
$check    = function ( bool $ok, string $what ) use ( &$failures ) {
	if ( ! $ok ) {
		$failures[] = $what;
	}
};

$saved = [];
foreach ( [ WMWP_OPTION_SHARD, WMWP_OPTION_APP_ID, WMWP_APP_CONFIG_OPTION, WMWP_APP_OVERLAY_LAYERS_OPTION, WMWP_AREA_MAP_PATHS_OPTION ] as $name ) {
	$saved[ $name ] = get_option( $name, null );
}
$restore = function () use ( $saved ) {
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

$collection = json_decode( (string) file_get_contents( WMWP_PATH . 'tests/fixtures/overlay-shared-border.geojson' ), true );
$areas      = wmwp_app_overlay_areas_from( $collection );
$map        = wmwp_area_map_project( $areas );

// Ordine geografico: Nord (layer 1) prima di Sud (2); l'area più a est (3) è nella fascia di Sud, dopo di lei
$check( [ 1, 2, 3 ] === array_column( $map['areas'] ?? [], 'layer_id' ), 'ordine geografico: ' . wp_json_encode( array_column( $map['areas'] ?? [], 'layer_id' ) ) );

// Confine condiviso: i punti del lato in comune (lat 40.1) sono gli stessi nei due path
// Punti assoluti di un path con coordinate intere: «M x,y» assoluto, poi «l» con spostamenti relativi, «z» chiude
$points = function ( string $d ): array {
	$out = [];
	foreach ( array_filter( explode( 'M', $d ) ) as $sub ) {
		$parts = preg_split( '/[lz]/', $sub, -1, PREG_SPLIT_NO_EMPTY );
		$first = array_map( 'intval', explode( ',', (string) array_shift( $parts ) ) );
		[ $x, $y ] = $first;
		$out[]     = $x . ',' . $y;
		foreach ( preg_split( '/\s+/', trim( implode( ' ', $parts ) ), -1, PREG_SPLIT_NO_EMPTY ) as $delta ) {
			[ $dx, $dy ] = array_map( 'intval', explode( ',', $delta ) );
			$x          += $dx;
			$y          += $dy;
			$out[]       = $x . ',' . $y;
		}
	}
	return $out;
};
$check( 1 === preg_match( '/^(M-?\d+,-?\d+l(-?\d+,-?\d+ ?)+z)+$/', (string) ( array_column( $map['areas'] ?? [], 'd', 'layer_id' )[1] ?? '' ) ), 'path con coordinate intere e spostamenti relativi: ' . ( array_column( $map['areas'] ?? [], 'd', 'layer_id' )[1] ?? '' ) );
$by_layer = array_column( $map['areas'] ?? [], 'd', 'layer_id' );
$shared   = array_values( array_intersect( $points( (string) ( $by_layer[1] ?? '' ) ), $points( (string) ( $by_layer[2] ?? '' ) ) ) );
$check( 3 === count( array_unique( $shared ) ), 'i tre vertici del lato in comune coincidono: ' . wp_json_encode( $shared ) );

// Proiezione: larghezza 800, altezza con la correzione per la latitudine media (40,1°):
// 0,2° di latitudine / (0,35° di longitudine · cos 40,1°) · 800 = 597,6 → 598
[ , , $width, $height ] = array_map( 'floatval', explode( ' ', (string) ( $map['view_box'] ?? '' ) ) );
$expected               = (float) round( 0.2 / ( 0.35 * cos( deg2rad( 40.1 ) ) ) * 800 );
$check( 800.0 === $width && $expected === $height, 'view_box con la correzione per la latitudine: ' . ( $map['view_box'] ?? '' ) . ' invece di 0 0 800 ' . $expected );
$all = [];
foreach ( $by_layer as $d ) {
	foreach ( $points( (string) $d ) as $p ) {
		[ $x, $y ] = array_map( 'floatval', explode( ',', $p ) );
		$all[]     = $x >= 0 && $x <= $width && $y >= 0 && $y <= $height;
	}
}
$check( $all && ! in_array( false, $all, true ), 'tutti i punti dentro il view_box' );
$check( 0.0 === (float) explode( ',', $points( (string) ( $by_layer[1] ?? '' ) )[3] ?? '0,1' )[1], 'nord in alto (y = 0 al bordo nord)' );

// MultiPolygon: un sottopercorso per poligono
$check( 2 === substr_count( (string) ( $by_layer[3] ?? '' ), 'M' ), 'MultiPolygon con due sottopercorsi: ' . ( $by_layer[3] ?? '' ) );

// Aggiornamento dal cron: un'option per url, solo per gli overlay con aree
wmwp_area_map_paths_update(
	[
		'http://shard.test/fc/2.geojson' => [ 'areas' => $areas ],
		'http://shard.test/fc/9.geojson' => [ 'areas' => [] ],
	]
);
$stored = get_option( WMWP_AREA_MAP_PATHS_OPTION, null );
$check( is_array( $stored ) && [ 'http://shard.test/fc/2.geojson' ] === array_keys( $stored ), 'option dei path per url: ' . wp_json_encode( is_array( $stored ) ? array_keys( $stored ) : $stored ) );

// wmwp_app_overlays() dà l'url dell'overlay
update_option( WMWP_OPTION_SHARD, 'forestasdev' );
update_option( WMWP_OPTION_APP_ID, 1 );
update_option(
	WMWP_APP_CONFIG_OPTION,
	[
		'url'    => wmwp_app_config_url(),
		'config' => [
			'MAP' => [
				'layers'   => [ [ 'id' => 1, 'name' => [ 'it' => 'Nord' ] ], [ 'id' => 2, 'name' => [ 'it' => 'Sud' ] ] ],
				'controls' => [ 'overlays' => [ [ 'label' => [ 'it' => 'Aree geografiche' ], 'type' => 'button', 'url' => 'http://shard.test/fc/2.geojson' ] ] ],
			],
		],
	],
	false
);
update_option( WMWP_APP_OVERLAY_LAYERS_OPTION, [ 'http://shard.test/fc/2.geojson' => [ 1, 2 ] ], false );
$overlays = wmwp_app_overlays( 'it' );
$check( 'http://shard.test/fc/2.geojson' === ( $overlays[0]['url'] ?? null ), 'url nell\'overlay: ' . wp_json_encode( $overlays[0] ?? null ) );

$restore();
if ( $failures ) {
	echo 'FAIL: ' . implode( "\nFAIL: ", $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
