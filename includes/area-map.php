<?php
/**
 * Mappa delle aree di un overlay (oc:9005).
 *
 * Un SVG con le aree di un overlay del config.json, per scegliere un'area: non una mappa da navigare (quella è
 * wmwp_map()). Le geometrie (MB) le legge solo il cron degli overlay, come per i filtri (app-overlays.php): quando un
 * geojson cambia, wmwp_area_map_paths_update() proietta le aree e scrive i path in un'option piccola; la pagina legge
 * solo quella e calcola al volo colori, numeri ed etichette, che cambiano con la copia delle tracce e con la lingua.
 *
 * Proiezione: longitudine per il coseno della latitudine media (a 40° un grado di longitudine è lungo 0,77 gradi di
 * latitudine: senza correzione l'isola esce larga 1,3 volte), asse y rovesciato (nord in alto). Le coordinate si
 * arrotondano all'intero e non si semplifica un'area per conto suo: lo stesso vertice dà lo stesso punto in tutte le
 * aree che lo condividono, quindi fra due aree vicine non si aprono fessure né sovrapposizioni.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Path delle aree per url dell'overlay, scritti dal cron: [ url => [ 'view_box', 'areas' ] ]. */
const WMWP_AREA_MAP_PATHS_OPTION = 'wmwp_area_map_paths_v1';

/** Larghezza dell'SVG in unità del view box; l'altezza segue le proporzioni delle aree. */
const WMWP_AREA_MAP_WIDTH = 800;

/** Numero di fasce orizzontali per l'ordine geografico: dentro una fascia, da ovest a est. */
const WMWP_AREA_MAP_ROWS = 20;

/**
 * Path di un anello di punti interi: «M» assoluto sul primo, poi «l» con gli spostamenti relativi, «z» chiude. Gli
 * spostamenti partono da coordinate già arrotondate, quindi un vertice condiviso resta identico in tutte le aree; e
 * pesano un terzo delle coordinate assolute (39 aree del dev: 172 kB con un decimale assoluto).
 *
 * @param list<array{0: int, 1: int}> $points Punti interi, senza doppi consecutivi.
 */
function wmwp_area_map_ring_path( array $points ): string {
	$first = array_shift( $points );
	$path  = 'M' . $first[0] . ',' . $first[1] . 'l';
	$prev  = $first;
	$steps = [];
	foreach ( $points as $p ) {
		$steps[] = ( $p[0] - $prev[0] ) . ',' . ( $p[1] - $prev[1] );
		$prev    = $p;
	}
	return $path . implode( ' ', $steps ) . 'z';
}

/**
 * Proietta le aree di un overlay (forma di wmwp_app_overlay_areas_from()) in path SVG.
 *
 * @param list<array{layer_id: int, geometry: array, bbox: array}> $areas Aree con geometria e riquadro.
 * @return array{view_box: string, areas: list<array{layer_id: int, d: string, cx: float, cy: float}>}
 */
function wmwp_area_map_project( array $areas, int $width = WMWP_AREA_MAP_WIDTH ): array {
	$min_lon = INF;
	$max_lon = -INF;
	$min_lat = INF;
	$max_lat = -INF;
	foreach ( $areas as $area ) {
		[ $a, $b, $c, $d ] = array_map( 'floatval', (array) ( $area['bbox'] ?? [ INF, INF, -INF, -INF ] ) );
		$min_lon           = min( $min_lon, $a );
		$min_lat           = min( $min_lat, $b );
		$max_lon           = max( $max_lon, $c );
		$max_lat           = max( $max_lat, $d );
	}
	if ( ! $areas || ! is_finite( $min_lon ) || $max_lon <= $min_lon || $max_lat <= $min_lat ) {
		return [
			'view_box' => '0 0 ' . $width . ' 0',
			'areas'    => [],
		];
	}
	$k      = cos( deg2rad( ( $min_lat + $max_lat ) / 2 ) );
	$scale  = $width / ( ( $max_lon - $min_lon ) * $k );
	$height = ( $max_lat - $min_lat ) * $scale;
	// Coordinate intere: un pixel su 800 basta a una mappa mostrata a qualche centinaio di pixel
	$point  = fn( array $c ): array => [ (int) round( ( (float) $c[0] - $min_lon ) * $k * $scale ), (int) round( ( $max_lat - (float) $c[1] ) * $scale ) ];
	$out    = [];
	foreach ( $areas as $area ) {
		$geometry = (array) ( $area['geometry'] ?? [] );
		$polygons = 'Polygon' === ( $geometry['type'] ?? '' ) ? [ $geometry['coordinates'] ?? [] ] : (array) ( $geometry['coordinates'] ?? [] );
		$d        = '';
		foreach ( $polygons as $polygon ) {
			foreach ( (array) $polygon as $ring ) {
				$points = [];
				foreach ( (array) $ring as $coordinate ) {
					if ( ! is_array( $coordinate ) || count( $coordinate ) < 2 ) {
						continue;
					}
					$p = $point( $coordinate );
					if ( end( $points ) !== $p ) {
						$points[] = $p;
					}
				}
				// L'ultimo punto ripete il primo: lo chiude «z»
				if ( count( $points ) > 1 && $points[0] === end( $points ) ) {
					array_pop( $points );
				}
				if ( count( $points ) >= 3 ) {
					$d .= wmwp_area_map_ring_path( $points );
				}
			}
		}
		if ( '' === $d ) {
			continue;
		}
		[ $a, $b, $c, $e ] = array_map( 'floatval', (array) $area['bbox'] );
		$out[]             = [
			'layer_id' => (int) $area['layer_id'],
			'd'        => $d,
			'cx'       => round( ( ( $a + $c ) / 2 - $min_lon ) * $k * $scale, 1 ),
			'cy'       => round( ( $max_lat - ( $b + $e ) / 2 ) * $scale, 1 ),
		];
	}
	// Ordine geografico, quello in cui il tasto Tab percorre le aree: fasce da nord a sud, in ogni fascia da ovest a est
	$row = $height / WMWP_AREA_MAP_ROWS;
	usort( $out, fn( array $x, array $y ): int => ( (int) floor( $x['cy'] / $row ) <=> (int) floor( $y['cy'] / $row ) ) ?: $x['cx'] <=> $y['cx'] );
	return [
		// Altezza arrotondata come i punti: il bordo sud cade esattamente sul bordo del view box
		'view_box' => '0 0 ' . $width . ' ' . (int) round( $height ),
		'areas'    => $out,
	];
}

/**
 * Scrive i path di ogni overlay con aree (dal cron, quando un geojson è cambiato o i path non ci sono ancora).
 *
 * @param array<string, array> $overlays Copia degli overlay (WMWP_APP_OVERLAYS_OPTION), per url.
 */
function wmwp_area_map_paths_update( array $overlays ): void {
	$paths = [];
	foreach ( $overlays as $url => $overlay ) {
		$areas = (array) ( is_array( $overlay ) ? ( $overlay['areas'] ?? [] ) : [] );
		if ( $areas ) {
			$paths[ (string) $url ] = wmwp_area_map_project( $areas );
		}
	}
	update_option( WMWP_AREA_MAP_PATHS_OPTION, $paths, false );
}

/**
 * Configurazione del tema (filter `wmwp_area_map_config`): fasce di numero di percorsi (`min`, `max` o null, `class`,
 * `label`) e indirizzo dei percorsi di un'area (`link`, callable( int $layer_id, string $lang ): ?string). Senza
 * filter: una fascia sola e nessun link.
 *
 * @return array{bands: list<array{min: int, max: ?int, class: string, label: string}>, link: ?callable}
 */
function wmwp_area_map_config(): array {
	$config = (array) apply_filters(
		'wmwp_area_map_config',
		[
			'bands' => [
				[
					'min'   => 0,
					'max'   => null,
					'class' => 'wmwp-area-map__band',
					'label' => __( 'Routes', 'wp-package' ),
				],
			],
			'link'  => null,
		]
	);
	return [
		'bands' => array_values( array_filter( (array) ( $config['bands'] ?? [] ), 'is_array' ) ),
		'link'  => is_callable( $config['link'] ?? null ) ? $config['link'] : null,
	];
}

/** Fascia di un numero di percorsi, null se nessuna lo contiene. */
function wmwp_area_map_band( int $count, array $bands ): ?array {
	foreach ( $bands as $band ) {
		if ( $count >= (int) ( $band['min'] ?? 0 ) && ( null === ( $band['max'] ?? null ) || $count <= (int) $band['max'] ) ) {
			return $band;
		}
	}
	return null;
}

/** «N percorsi» nella lingua del sito. */
function wmwp_area_map_count_text( int $count ): string {
	/* translators: %s: number of routes in an area */
	return sprintf( _n( '%s route', '%s routes', $count, 'wp-package' ), number_format_i18n( $count ) );
}

/**
 * Mappa delle aree di un overlay (oc:9005): SVG dai path preparati dal cron, card dell'area scelta, legenda ed elenco.
 * Stringa vuota se l'app non ha overlay con aree o il cron non ha ancora preparato i path.
 *
 * @param array{overlay?: string, id?: string, lang?: string, heading?: int} $args Url dell'overlay (senza, il primo con
 *        aree), prefisso degli id, lingua (senza, quella della pagina), livello del titolo della card.
 */
function wmwp_area_map( array $args = [] ): string {
	$lang     = (string) ( $args['lang'] ?? '' ) ?: wmwp_current_lang();
	$overlays = wmwp_app_overlays( $lang );
	if ( ! $overlays ) {
		return '';
	}
	$wanted  = (string) ( $args['overlay'] ?? '' );
	$overlay = $overlays[0];
	if ( '' !== $wanted ) {
		$found = array_values( array_filter( $overlays, fn( array $o ): bool => $wanted === $o['url'] ) );
		if ( $found ) {
			$overlay = $found[0];
		} elseif ( false === get_transient( 'wmwp_area_map_missing_' . md5( $wanted ) ) ) {
			// Una riga al giorno, non una a ogni visita della pagina
			error_log( 'WP Package: overlay ' . $wanted . ' non trovato nel config.json, uso ' . $overlay['url'] );
			set_transient( 'wmwp_area_map_missing_' . md5( $wanted ), 1, DAY_IN_SECONDS );
		}
	}
	$paths = (array) get_option( WMWP_AREA_MAP_PATHS_OPTION, [] );
	$map   = $paths[ $overlay['url'] ] ?? null;
	if ( ! is_array( $map ) || ! $map['areas'] ) {
		return '';
	}
	$config = wmwp_area_map_config();
	$counts = wmwp_tracks_counts();
	$app    = wmwp_app_config();
	$layers = [];
	foreach ( (array) ( $app['MAP']['layers'] ?? [] ) as $layer ) {
		if ( is_array( $layer ) && is_numeric( $layer['id'] ?? null ) ) {
			$layers[ (int) $layer['id'] ] = $layer;
		}
	}
	$names = array_column( $overlay['areas'], null, 'layer_id' );
	$areas = [];
	foreach ( $map['areas'] as $path ) {
		$id = (int) $path['layer_id'];
		if ( ! isset( $names[ $id ] ) ) {
			continue;
		}
		$layer       = $layers[ $id ] ?? [];
		$title       = wmwp_app_label( $layer['title'] ?? $layer['name'] ?? [], $lang );
		$description = wmwp_app_label( $layer['description'] ?? [], $lang );
		$count       = null === $counts ? null : (int) ( $counts['layers'][ $id ] ?? 0 );
		$band        = null === $count ? null : wmwp_area_map_band( $count, $config['bands'] );
		$link        = null !== $count && $count > 0 && $config['link'] ? ( $config['link'] )( $id, $lang ) : null;
		$name        = '' !== $title['text'] ? $title['text'] : (string) $names[ $id ]['label'];
		$image       = $layer['feature_image'] ?? null;
		$image       = is_array( $image ) ? ( $image['thumbnail'] ?? ( $image['url'] ?? null ) ) : $image;
		$areas[]     = [
			'layer_id'         => $id,
			'd'                => (string) $path['d'],
			'count'            => $count,
			'count_text'       => null === $count ? '' : wmwp_area_map_count_text( $count ),
			'band_class'       => null === $count ? 'wmwp-area-map__area--nodata' : (string) ( $band['class'] ?? '' ),
			'title'            => $name,
			'title_lang'       => '' !== $title['text'] ? $title['lang'] : $names[ $id ]['label_lang'],
			'description'      => $description['text'],
			'description_lang' => $description['lang'],
			'image'            => is_string( $image ) && '' !== $image ? $image : null,
			'link'             => is_string( $link ) && '' !== $link ? $link : null,
		];
	}
	if ( ! $areas ) {
		return '';
	}
	foreach ( $areas as $i => $area ) {
		$areas[ $i ]['label']  = '' === $area['count_text'] ? $area['title'] : $area['title'] . ', ' . $area['count_text'];
		/* translators: %s: area name followed by its number of routes */
		$areas[ $i ]['status'] = sprintf( __( 'Selected area: %s', 'wp-package' ), $areas[ $i ]['label'] );
	}
	$prefix = sanitize_html_class( (string) ( $args['id'] ?? '' ) ?: 'wmwp-area-map' );
	wp_enqueue_style( 'wmwp-area-map' );
	wp_enqueue_script( 'wmwp-area-map' );
	$vars = [
		'areas'    => $areas,
		'selected' => $areas[0],
		'bands'    => null === $counts ? [] : $config['bands'],
		'view_box' => (string) $map['view_box'],
		'ids'      => [
			'root'   => $prefix,
			'card'   => $prefix . '-card',
			'status' => $prefix . '-status',
			'end'    => $prefix . '-end',
		],
		'heading'  => max( 2, min( 6, (int) ( $args['heading'] ?? 3 ) ) ),
		'lang'     => $lang,
	];
	ob_start();
	wmwp_area_map_template( 'area-map.php', $vars );
	return (string) ob_get_clean();
}

/** Include un template della mappa (del tema se c'è) con le sue variabili. */
function wmwp_area_map_template( string $name, array $vars ): void {
	extract( $vars ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- variabili dichiarate nel docblock del template
	include wmwp_locate_template( $name );
}

/** Script e stile della mappa delle aree, accodati solo dalle pagine che la mostrano. */
function wmwp_register_area_map_assets(): void {
	wp_register_style( 'wmwp-area-map', WMWP_URL . 'assets/css/area-map.css', [], wmwp_asset_version( 'assets/css/area-map.css' ) );
	wp_register_script( 'wmwp-area-map', WMWP_URL . 'assets/js/area-map.js', [], wmwp_asset_version( 'assets/js/area-map.js' ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
}
add_action( 'init', 'wmwp_register_area_map_assets' );

add_shortcode(
	'wmwp_area_map',
	fn( $atts ): string => wmwp_area_map(
		array_filter(
			shortcode_atts(
				[
					'overlay' => '',
					'id'      => '',
				],
				(array) $atts,
				'wmwp_area_map'
			),
			'strlen'
		)
	)
);
