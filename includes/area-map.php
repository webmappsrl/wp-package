<?php
/**
 * Mappa delle aree di un overlay (oc:9005).
 *
 * Un SVG con le aree di un overlay del config.json, per scegliere un'area: non una mappa da navigare (quella è
 * wmwp_map()). Le geometrie (MB) le legge solo il rinnovo degli overlay, come per i filtri (app-overlays.php): quando un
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

/** Path delle aree per url dell'overlay, scritti dal rinnovo degli overlay: [ url => [ 'view_box', 'areas' ] ]. */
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
 * @return array{view_box: string, areas: list<array{layer_id: int, d: string, cx: float, cy: float, lx: int, ly: int}>}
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
		$largest  = [ 0.0, [] ];
		foreach ( $polygons as $polygon ) {
			$rings = [];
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
					$d      .= wmwp_area_map_ring_path( $points );
					$rings[] = $points;
				}
			}
			// Il numero va nel poligono più grande (l'isola maggiore di un'area con isole)
			$size = $rings ? abs( wmwp_area_map_ring_area( $rings[0] ) ) : 0.0;
			if ( $size > $largest[0] ) {
				$largest = [ $size, $rings ];
			}
		}
		if ( '' === $d ) {
			continue;
		}
		[ $a, $b, $c, $e ] = array_map( 'floatval', (array) ( $area['bbox'] ?? [ INF, INF, -INF, -INF ] ) );
		[ $lx, $ly ]       = $largest[1] ? wmwp_area_map_pole( $largest[1] ) : [ 0.0, 0.0 ];
		$out[]             = [
			'layer_id' => (int) $area['layer_id'],
			'd'        => $d,
			'cx'       => round( ( ( $a + $c ) / 2 - $min_lon ) * $k * $scale, 1 ),
			'cy'       => round( ( $max_lat - ( $b + $e ) / 2 ) * $scale, 1 ),
			'lx'       => (int) round( $lx ),
			'ly'       => (int) round( $ly ),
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

/** Area con segno di un anello (formula del laccio): il segno dice il verso, il valore assoluto l'estensione. */
function wmwp_area_map_ring_area( array $ring ): float {
	$sum = 0.0;
	$n   = count( $ring );
	for ( $i = 0, $j = $n - 1; $i < $n; $j = $i++ ) {
		$sum += ( $ring[ $j ][0] - $ring[ $i ][0] ) * ( $ring[ $j ][1] + $ring[ $i ][1] );
	}
	return $sum / 2;
}

/** Distanza di un punto dal bordo di un poligono (anelli proiettati): positiva dentro, negativa fuori. */
function wmwp_area_map_distance( float $x, float $y, array $rings ): float {
	$inside = false;
	$min    = INF;
	foreach ( $rings as $ring ) {
		$n = count( $ring );
		for ( $i = 0, $j = $n - 1; $i < $n; $j = $i++ ) {
			[ $ax, $ay ] = $ring[ $i ];
			[ $bx, $by ] = $ring[ $j ];
			if ( ( $ay > $y ) !== ( $by > $y ) && $x < ( $bx - $ax ) * ( $y - $ay ) / ( $by - $ay ) + $ax ) {
				$inside = ! $inside;
			}
			// Distanza al quadrato dal segmento
			$dx = $bx - $ax;
			$dy = $by - $ay;
			$t  = ( 0 !== $dx || 0 !== $dy ) ? max( 0.0, min( 1.0, ( ( $x - $ax ) * $dx + ( $y - $ay ) * $dy ) / ( $dx * $dx + $dy * $dy ) ) ) : 0.0;
			$px  = $ax + $t * $dx - $x;
			$py  = $ay + $t * $dy - $y;
			$min = min( $min, $px * $px + $py * $py );
		}
	}
	return ( $inside ? 1 : -1 ) * sqrt( $min );
}

/**
 * Punto di un poligono più lontano dal bordo (polo di inaccessibilità, l'algoritmo «polylabel» di Mapbox): dove va il
 * numero di un'area, dentro anche quando l'area è concava e il centro del suo riquadro cade fuori. Celle quadrate che
 * si dividono in quattro finché una cella può ancora migliorare il punto migliore di più della precisione.
 *
 * @param list<list<array{0: int, 1: int}>> $rings Anelli del poligono (il primo è il bordo esterno), coordinate proiettate.
 * @return array{0: float, 1: float}
 */
function wmwp_area_map_pole( array $rings, float $precision = 1.0 ): array {
	$xs     = array_column( $rings[0], 0 );
	$ys     = array_column( $rings[0], 1 );
	$min_x  = (float) min( $xs );
	$min_y  = (float) min( $ys );
	$width  = (float) max( $xs ) - $min_x;
	$height = (float) max( $ys ) - $min_y;
	$size   = min( $width, $height );
	if ( $size <= 0 ) {
		return [ $min_x, $min_y ];
	}
	$cell  = function ( float $x, float $y, float $h ) use ( $rings ): array {
		$d = wmwp_area_map_distance( $x, $y, $rings );
		return [ $x, $y, $h, $d, $d + $h * M_SQRT2 ];
	};
	$queue = new SplPriorityQueue();
	$h     = $size / 2;
	for ( $x = $min_x; $x < $min_x + $width; $x += $size ) {
		for ( $y = $min_y; $y < $min_y + $height; $y += $size ) {
			$c = $cell( $x + $h, $y + $h, $h );
			$queue->insert( $c, $c[4] );
		}
	}
	// Primo candidato: il baricentro, poi il centro del riquadro se è meglio
	$area  = wmwp_area_map_ring_area( $rings[0] );
	$best  = $cell( $min_x + $width / 2, $min_y + $height / 2, 0.0 );
	if ( 0.0 !== $area ) {
		$cx = 0.0;
		$cy = 0.0;
		$n  = count( $rings[0] );
		for ( $i = 0, $j = $n - 1; $i < $n; $j = $i++ ) {
			[ $ax, $ay ] = $rings[0][ $i ];
			[ $bx, $by ] = $rings[0][ $j ];
			$f   = $ax * $by - $bx * $ay;
			$cx += ( $ax + $bx ) * $f;
			$cy += ( $ay + $by ) * $f;
		}
		$centroid = $cell( $cx / ( 6 * -$area ), $cy / ( 6 * -$area ), 0.0 );
		$best     = $centroid[3] > $best[3] ? $centroid : $best;
	}
	while ( ! $queue->isEmpty() ) {
		$c = $queue->extract();
		if ( $c[3] > $best[3] ) {
			$best = $c;
		}
		if ( $c[4] - $best[3] <= $precision ) {
			continue;
		}
		$h = $c[2] / 2;
		foreach ( [ [ -1, -1 ], [ 1, -1 ], [ -1, 1 ], [ 1, 1 ] ] as [ $dx, $dy ] ) {
			$n = $cell( $c[0] + $dx * $h, $c[1] + $dy * $h, $h );
			$queue->insert( $n, $n[4] );
		}
	}
	return [ $best[0], $best[1] ];
}

/**
 * Scrive i path di ogni overlay con aree (al rinnovo, quando un geojson è cambiato o i path non ci sono ancora).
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
 * `label`), indirizzo dei percorsi di un'area (`link`, callable( int $layer_id, string $lang ): ?string), etichetta
 * sopra il nome nella card (`card_tag`), riga dopo il numero di percorsi della card (`count_detail`, callable( int
 * $layer_id, ?int $count, string $lang ): string, per esempio « · di cui 87 sentieri del catasto») e testo d'aiuto
 * dell'elenco (`list_help`). Senza filter: una fascia sola, nessun link, nessuna etichetta né riga né aiuto.
 *
 * @return array{bands: list<array{min: int, max: ?int, class: string, label: string}>, link: ?callable, card_tag: string, count_detail: ?callable, list_help: string}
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
		'bands'        => array_values( array_filter( (array) ( $config['bands'] ?? [] ), 'is_array' ) ),
		'link'         => is_callable( $config['link'] ?? null ) ? $config['link'] : null,
		'card_tag'     => is_string( $config['card_tag'] ?? null ) ? $config['card_tag'] : '',
		'count_detail' => is_callable( $config['count_detail'] ?? null ) ? $config['count_detail'] : null,
		'list_help'    => is_string( $config['list_help'] ?? null ) ? $config['list_help'] : '',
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

// Path della mappa ricalcolati quando gli overlay cambiano, o se mancano (plugin appena aggiornato): solo al salvataggio
// degli overlay si leggono le geometrie (wmwp_app_overlays_refresh())
add_action(
	'wmwp_app_overlays_saved',
	function ( array $overlays, bool $changed ): void {
		if ( $changed || ! is_array( get_option( WMWP_AREA_MAP_PATHS_OPTION, null ) ) ) {
			wmwp_area_map_paths_update( $overlays );
		}
	},
	10,
	2
);

/**
 * Mappa delle aree di un overlay (oc:9005): SVG dai path preparati al rinnovo, card dell'area scelta, legenda ed elenco.
 * Stringa vuota se l'app non ha overlay con aree o il rinnovo non ha ancora preparato i path.
 *
 * @param array{overlay?: string, id?: string, lang?: string, heading?: int} $args Url dell'overlay (senza, quello della
 *        riga se la pagina è una pagina base delle aree, se no il primo con aree), prefisso degli id, lingua (senza,
 *        quella della pagina), livello del titolo della card.
 */
function wmwp_area_map( array $args = [] ): string {
	$lang     = (string) ( $args['lang'] ?? '' ) ?: wmwp_current_lang();
	$overlays = wmwp_app_overlays( $lang );
	if ( ! $overlays ) {
		return '';
	}
	$wanted = (string) ( $args['overlay'] ?? '' );
	if ( '' === $wanted ) {
		// Nella pagina base di una riga delle pagine delle aree, l'overlay della riga (oc:9120)
		$wanted = wmwp_area_page_overlay( (int) get_queried_object_id() );
	}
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
	$layers = wmwp_app_layers_by_id( (array) wmwp_app_config() );
	$names = array_column( $overlay['areas'], null, 'layer_id' );
	// Overlay con una pagina base: card ed elenco portano alla pagina dell'area invece che al link del tema (oc:9120)
	$area_row = wmwp_area_row_for_overlay( (string) $overlay['url'] );
	$areas = [];
	foreach ( $map['areas'] as $path ) {
		$id = (int) $path['layer_id'];
		if ( ! isset( $names[ $id ] ) ) {
			continue;
		}
		$layer       = $layers[ $id ] ?? [];
		$title       = wmwp_app_label( $layer['title'] ?? $layer['name'] ?? [], $lang );
		$description = wmwp_rich_text_pick( $layer['description'] ?? [], $lang );
		$count       = null === $counts ? null : (int) ( $counts['layers'][ $id ] ?? 0 );
		$band        = null === $count ? null : wmwp_area_map_band( $count, $config['bands'] );
		$link        = null;
		if ( null !== $count && $count > 0 ) {
			$link = null !== $area_row ? wmwp_area_url( $area_row, $id, $lang ) : ( $config['link'] ? ( $config['link'] )( $id, $lang ) : null );
		}
		$name        = '' !== $title['text'] ? $title['text'] : (string) $names[ $id ]['label'];
		$image       = $layer['feature_image'] ?? null;
		$image       = is_array( $image ) ? ( $image['thumbnail'] ?? ( $image['url'] ?? null ) ) : $image;
		// Link e immagine ripuliti qui, una volta: arrivano anche ai dati del JS, non solo al template (che usa esc_url)
		$link        = is_string( $link ) ? esc_url_raw( $link ) : '';
		$image       = is_string( $image ) ? esc_url_raw( $image ) : '';
		// oc:9190: la miniatura 400×200 è sfocata nella card larga, e le conversioni ricomprimono la foto: la card mostra
		// l'originale caricato in Nova (scelta del dev, 18/12), e torna alla miniatura se l'originale non si carica.
		// Didascalia (alt), autore e crediti dalla stessa foto
		$media       = wmwp_layer_media( $layer );
		$original    = '' !== $image ? esc_url_raw( (string) ( $media['original_url'] ?? '' ) ) : '';
		$credits     = wmwp_media_credits( $media, $lang );
		$number      = null === $count ? '' : number_format_i18n( $count );
		// R6: senza copia delle tracce la card dice «nessun dato» al posto del numero
		$word        = null === $count ? __( 'no data', 'wp-package' ) : _n( 'route', 'routes', $count, 'wp-package' );
		$areas[]     = [
			'layer_id'         => $id,
			'd'                => (string) $path['d'],
			// Punto del numero: il polo dell'area, calcolato dal rinnovo degli overlay
			'lx'               => (int) ( $path['lx'] ?? 0 ),
			'ly'               => (int) ( $path['ly'] ?? 0 ),
			'count'            => $count,
			'count_text'       => null === $count ? '' : $number . ' ' . $word,
			'number'           => $number,
			'word'             => $word,
			'detail'           => null !== $count && $config['count_detail'] ? (string) ( $config['count_detail'] )( $id, $count, $lang ) : '',
			'band_class'       => null === $count ? 'wmwp-area-map__area--nodata' : (string) ( $band['class'] ?? '' ),
			'title'            => $name,
			'title_lang'       => '' !== $title['text'] ? $title['lang'] : $names[ $id ]['label_lang'],
			// Testo semplice, e anteprima con la formattazione dell'editor già pulita (oc:9257)
			'description'      => wmwp_rich_text_plain( $description['text'] ),
			'description_html' => wmwp_rich_text_preview( $description['text'] ),
			'description_lang' => $description['lang'],
			'image'            => '' !== $original ? $original : ( '' !== $image ? $image : null ),
			'fallback'         => '' !== $original ? $image : null,
			'alt'              => (string) $credits['caption'],
			'alt_lang'         => $credits['caption_lang'],
			'author'           => $credits['author'],
			'credits'          => $credits['credits'],
			'link'             => '' !== $link ? $link : null,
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
	// Area scelta all'inizio: quella con più percorsi (a parità, la prima in ordine geografico)
	$selected = $areas[0];
	foreach ( $areas as $area ) {
		if ( (int) $area['count'] > (int) $selected['count'] ) {
			$selected = $area;
		}
	}
	// Prefisso degli id: quello dato, ripulito; senza, uno per mappa della pagina, così skip link e aria della seconda
	// mappa non puntano alla prima
	static $maps = 0;
	++$maps;
	$prefix = sanitize_html_class( (string) ( $args['id'] ?? '' ) );
	$prefix = '' !== $prefix ? $prefix : 'wmwp-area-map' . ( $maps > 1 ? '-' . $maps : '' );
	wp_enqueue_style( 'wmwp-area-map' );
	wp_enqueue_script( 'wmwp-area-map' );
	$vars = [
		'areas'    => $areas,
		'selected' => $selected,
		'tag'      => $config['card_tag'],
		'help'     => $config['list_help'],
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
	wp_register_script( 'wmwp-area-map', WMWP_URL . 'assets/js/area-map.js', [ 'wmwp-photo-credits' ], wmwp_asset_version( 'assets/js/area-map.js' ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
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
