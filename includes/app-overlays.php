<?php
/**
 * Aree degli overlay del config.json e appartenenza dei POI (oc:9018), come i filtri delle aree della webapp.
 *
 * Ogni voce di `MAP.controls.overlays` (tranne i titoli) ha l'indirizzo di un geojson: le sue aree con `layer_id` sono
 * le opzioni di un filtro di luogo, con il nome del layer da `MAP.layers`. Un percorso sta in un'area se il suo
 * `layers` contiene il `layer_id`; un POI se il suo punto cade nel poligono (Giuseppe, scrum del 23/11: «le geometrie
 * per fare il filtro le devi avere a priori»).
 *
 * I geojson si controllano con una richiesta condizionale dalla prima pagina del front-end che usa gli overlay, una
 * volta per richiesta (oc:9128, includes/live.php), e dopo ogni config.json nuovo: l'indirizzo non cambia quando il
 * file si rigenera, e un file non cambiato non si riscarica (sul dev «Aree no caccia» pesa 5,3 MB). Si tengono solo le
 * aree con un `layer_id` di `MAP.layers` (su UAT le 39 aree di Geohub non lo sono), con il loro riquadro; un overlay
 * senza aree utili si ricorda come tale finché il suo file o `MAP.layers` non cambiano. Le geometrie (MB) si leggono
 * solo quando un file cambia: i validatori stanno in un'option piccola (`WMWP_APP_OVERLAY_STATE_OPTION`) e i filtri
 * delle pagine leggono quella con gli id delle aree (`WMWP_APP_OVERLAY_LAYERS_OPTION`). L'appartenenza dei POI si ricalcola quando cambiano le aree o la copia dei
 * POI (gli id cambiano: su UAT il reset notturno li fa ripartire).
 *
 * @package wp-package
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WMWP_APP_OVERLAYS_OPTION       = 'wmwp_app_overlays_v1';
const WMWP_APP_OVERLAY_LAYERS_OPTION = 'wmwp_app_overlay_layers_v1';
const WMWP_POI_LAYERS_OPTION         = 'wmwp_poi_layers_v1';
// Validatori di ogni geojson (`etag`, `last_modified`, impronta di `MAP.layers`): con tutti 304 la pagina non legge le geometrie
const WMWP_APP_OVERLAY_STATE_OPTION = 'wmwp_app_overlay_state_v1';

/**
 * Indirizzi dei geojson degli overlay del config.json, per posizione nell'elenco (i titoli non hanno indirizzo).
 *
 * @return array<int, string>
 */
function wmwp_app_overlay_urls( array $config ): array {
	$urls = [];
	foreach ( (array) ( $config['MAP']['controls']['overlays'] ?? [] ) as $index => $overlay ) {
		$url = is_array( $overlay ) ? (string) ( $overlay['url'] ?? '' ) : '';
		if ( 'title' !== ( $overlay['type'] ?? '' ) && 1 === preg_match( '#^https?://#i', $url ) ) {
			$urls[ (int) $index ] = $url;
		}
	}
	return $urls;
}

/**
 * Riquadro di una geometria: [ minLon, minLat, maxLon, maxLat ], null se non ha coordinate.
 *
 * @return array{0: float, 1: float, 2: float, 3: float}|null
 */
function wmwp_geometry_bbox( array $geometry ): ?array {
	$box   = null;
	$walk  = function ( $coords ) use ( &$walk, &$box ) {
		if ( is_array( $coords ) && isset( $coords[0], $coords[1] ) && is_numeric( $coords[0] ) && is_numeric( $coords[1] ) ) {
			$x   = (float) $coords[0];
			$y   = (float) $coords[1];
			$box = null === $box ? [ $x, $y, $x, $y ] : [ min( $box[0], $x ), min( $box[1], $y ), max( $box[2], $x ), max( $box[3], $y ) ];
			return;
		}
		foreach ( is_array( $coords ) ? $coords : [] as $item ) {
			$walk( $item );
		}
	};
	$walk( $geometry['coordinates'] ?? [] );
	return $box;
}

/** Vero se il punto (lon, lat) sta nel Polygon o MultiPolygon, fuori dai suoi buchi. */
function wmwp_point_in_geometry( float $lon, float $lat, array $geometry ): bool {
	$type     = (string) ( $geometry['type'] ?? '' );
	$polygons = 'Polygon' === $type ? [ $geometry['coordinates'] ?? [] ] : ( 'MultiPolygon' === $type ? (array) ( $geometry['coordinates'] ?? [] ) : [] );
	foreach ( $polygons as $rings ) {
		$inside = false;
		foreach ( array_values( (array) $rings ) as $i => $ring ) {
			$in = wmwp_point_in_ring( $lon, $lat, (array) $ring );
			if ( 0 === $i ) {
				$inside = $in;
				if ( ! $in ) {
					break;
				}
			} elseif ( $in ) {
				$inside = false;
				break;
			}
		}
		if ( $inside ) {
			return true;
		}
	}
	return false;
}

/** Ray casting su un anello: vero se il punto è dentro. */
function wmwp_point_in_ring( float $lon, float $lat, array $ring ): bool {
	$inside = false;
	$count  = count( $ring );
	for ( $i = 0, $j = $count - 1; $i < $count; $j = $i++ ) {
		$xi = (float) ( $ring[ $i ][0] ?? 0 );
		$yi = (float) ( $ring[ $i ][1] ?? 0 );
		$xj = (float) ( $ring[ $j ][0] ?? 0 );
		$yj = (float) ( $ring[ $j ][1] ?? 0 );
		if ( ( $yi > $lat ) !== ( $yj > $lat ) && $lon < ( $xj - $xi ) * ( $lat - $yi ) / ( $yj - $yi ) + $xi ) {
			$inside = ! $inside;
		}
	}
	return $inside;
}

/**
 * Aree con `layer_id` di un geojson decodificato, con il riquadro.
 *
 * @return list<array{layer_id: int, geometry: array, bbox: array}>
 */
function wmwp_app_overlay_areas_from( array $collection ): array {
	$areas = [];
	foreach ( (array) ( $collection['features'] ?? [] ) as $feature ) {
		$layer    = is_array( $feature ) ? ( $feature['properties']['layer_id'] ?? null ) : null;
		$geometry = is_array( $feature ) && is_array( $feature['geometry'] ?? null ) ? $feature['geometry'] : null;
		if ( ! is_numeric( $layer ) || null === $geometry || ! in_array( $geometry['type'] ?? '', [ 'Polygon', 'MultiPolygon' ], true ) ) {
			continue;
		}
		$bbox = wmwp_geometry_bbox( $geometry );
		if ( null !== $bbox ) {
			$areas[] = [
				'layer_id' => (int) $layer,
				'geometry' => $geometry,
				'bbox'     => $bbox,
			];
		}
	}
	return $areas;
}

/**
 * Controlla i geojson degli overlay con richieste condizionali, tutte insieme (wmwp_live_get_many()). Vero se tutti sono
 * aggiornati; un errore lascia le aree di prima di quell'overlay e lo scrive nel log. Con tutti 304 (o errori) non legge
 * né scrive le geometrie.
 */
function wmwp_app_overlays_refresh(): bool {
	$config = wmwp_app_config();
	if ( null === $config ) {
		return false;
	}
	// Si tengono solo le aree dei layer dell'app: se `MAP.layers` cambia, i file si riscaricano per intero
	$allowed = array_keys( wmwp_app_layer_names( $config ) );
	$layers  = md5( implode( ',', $allowed ) );
	// Due overlay con lo stesso file sono un file solo: la copia e i validatori stanno per indirizzo
	$urls    = array_values( array_unique( wmwp_app_overlay_urls( $config ) ) );
	$stored  = null;
	$state   = get_option( WMWP_APP_OVERLAY_STATE_OPTION, null );
	if ( ! is_array( $state ) ) {
		// Prima volta dopo l'aggiornamento: i validatori dalla copia con le geometrie
		$stored = (array) get_option( WMWP_APP_OVERLAYS_OPTION, [] );
		$state  = wmwp_app_overlay_state( $stored );
	}
	$prevs = [];
	foreach ( $urls as $url ) {
		$prevs[ $url ] = is_array( $state[ $url ] ?? null ) && $layers === ( $state[ $url ]['layers'] ?? '' ) ? $state[ $url ] : null;
	}
	// Tutti i geojson insieme (review finale): la pagina aspetta il più lento, non la somma
	$responses = wmwp_live_get_many( $prevs );
	$failed    = [];
	$quiet     = array_keys( $state ) === $urls;
	foreach ( $urls as $url ) {
		$prev = $prevs[ $url ];
		$code = $responses[ $url ]['code'];
		if ( 200 !== $code && 304 !== $code ) {
			$failed[] = $url . ' (' . wmwp_live_error_text( $responses[ $url ] ) . ')';
		}
		// Con la copia, tutto quello che non è un 200 (304, errore di rete, file tolto dal bucket) lascia le aree di
		// prima: le geometrie non servono
		$quiet = $quiet && null !== $prev && 200 !== $code;
	}
	if ( $quiet ) {
		if ( null !== $stored ) {
			// Validatori presi dalla copia con le geometrie: da qui in poi bastano quelli dell'option piccola
			update_option( WMWP_APP_OVERLAY_STATE_OPTION, $state, false );
		}
		if ( $failed ) {
			error_log( 'WP Package: geojson degli overlay non disponibili: ' . implode( ', ', $failed ) . '; restano le aree di prima' );
			return false;
		}
		return true;
	}
	$stored  = $stored ?? (array) get_option( WMWP_APP_OVERLAYS_OPTION, [] );
	$out     = [];
	$ok      = true;
	$changed = false;
	foreach ( $urls as $url ) {
		$prev     = is_array( $stored[ $url ] ?? null ) && $layers === ( $stored[ $url ]['layers'] ?? '' ) ? $stored[ $url ] : null;
		$response = $responses[ $url ];
		$code     = $response['code'];
		if ( 304 === $code && null !== $prev ) {
			$out[ $url ] = $prev;
			continue;
		}
		$body = 200 === $code ? $response['body'] : '';
		// Un file senza `layer_id` (sul dev «Aree no caccia», 5,3 MB) non si decodifica: non ha aree utili, e decodificarlo
		// costa decine di MB di memoria
		$collection = 200 === $code ? ( false === strpos( $body, '"layer_id"' ) ? [ 'features' => [] ] : json_decode( $body, true ) ) : null;
		$body       = '';
		if ( ! is_array( $collection ) ) {
			error_log( 'WP Package: geojson dell\'overlay non disponibile da ' . $url . ' (' . wmwp_live_error_text( $response ) . '), restano le aree di prima' );
			$ok = false;
			// Restano le aree di prima, anche se MAP.layers è cambiato: i filtri mostrano solo quelle dei layer dell'app
			if ( is_array( $stored[ $url ] ?? null ) ) {
				$out[ $url ] = $stored[ $url ];
			}
			continue;
		}
		// Il file grande non resta in memoria: si tengono solo le aree con un layer_id di MAP.layers
		$areas       = array_values( array_filter( wmwp_app_overlay_areas_from( $collection ), fn( array $area ): bool => in_array( (int) $area['layer_id'], $allowed, true ) ) );
		$collection  = null;
		$changed     = $changed || ( $stored[ $url ]['areas'] ?? null ) !== $areas;
		$out[ $url ] = [
			'etag'          => $response['etag'],
			'last_modified' => $response['last_modified'],
			'layers'        => $layers,
			'areas'         => $areas,
		];
	}
	$changed = $changed || array_keys( $stored ) !== array_keys( $out );
	update_option( WMWP_APP_OVERLAYS_OPTION, $out, false );
	update_option( WMWP_APP_OVERLAY_LAYERS_OPTION, wmwp_app_overlay_layer_ids( $out ), false );
	// Un overlay mai letto che non risponde entra nello stato senza validatori: se alla pagina dopo non risponde ancora,
	// la pagina non legge le geometrie (review interna di oc:9128). Lo stato segue l'ordine del config.json
	$state = [];
	$known = wmwp_app_overlay_state( $out );
	foreach ( $urls as $url ) {
		$state[ $url ] = $known[ $url ] ?? [
			'etag'          => '',
			'last_modified' => '',
			'layers'        => $layers,
		];
	}
	update_option( WMWP_APP_OVERLAY_STATE_OPTION, $state, false );
	if ( $changed ) {
		wmwp_poi_layers_compute();
	}
	// Overlay salvati: chi usa le geometrie (la mappa delle aree, oc:9005) le prepara qui, dove si sono appena lette
	do_action( 'wmwp_app_overlays_saved', $out, $changed );
	return $ok;
}

/**
 * Validatori di ogni overlay della copia con le geometrie, per indirizzo.
 *
 * @param array<string, mixed> $overlays Copia degli overlay (WMWP_APP_OVERLAYS_OPTION).
 * @return array<string, array{etag: string, last_modified: string, layers: string}>
 */
function wmwp_app_overlay_state( array $overlays ): array {
	$state = [];
	foreach ( $overlays as $url => $overlay ) {
		$state[ (string) $url ] = [
			'etag'          => (string) ( $overlay['etag'] ?? '' ),
			'last_modified' => (string) ( $overlay['last_modified'] ?? '' ),
			'layers'        => (string) ( $overlay['layers'] ?? '' ),
		];
	}
	return $state;
}

/**
 * Nella prima lettura degli overlay di una pagina del front-end, il controllo dei geojson (oc:9128): prima il
 * config.json, che con un file nuovo li ha già controllati; poi, se nella richiesta non è ancora successo, una
 * richiesta alla volta (lucchetto), wmwp_app_overlays_refresh(). Altrove non fa niente.
 */
function wmwp_app_overlays_sync(): void {
	$config = wmwp_app_config();
	if ( null === $config || ! wmwp_live_allowed() ) {
		return;
	}
	if ( wmwp_live_once( 'overlays' ) ) {
		wmwp_live_lock( 'wmwp_app_overlays_refresh' );
	}
	if ( wmwp_page_cache_is_computing() && wmwp_live_once( 'overlays_sources' ) ) {
		// La pagina nasce dalle aree salvate, anche quando in questo momento le sta rinnovando un'altra richiesta (oc:9252)
		$state = (array) get_option( WMWP_APP_OVERLAY_STATE_OPTION, [] );
		foreach ( array_unique( wmwp_app_overlay_urls( $config ) ) as $url ) {
			$etag = (string) ( $state[ $url ]['etag'] ?? '' );
			if ( '' !== $etag ) {
				wmwp_page_cache_source( wmwp_server_url( $url ), null, $etag );
			} elseif ( ! isset( $GLOBALS['wmwp_page_cache']['sources'][ wmwp_server_url( $url ) ] ) ) {
				wmwp_page_cache_unread( $url, '' );
			}
		}
	}
}

/**
 * Layer di `MAP.layers` del config.json per id (oc:9005).
 *
 * @return array<int, array<string, mixed>>
 */
function wmwp_app_layers_by_id( array $config ): array {
	$layers = [];
	foreach ( (array) ( $config['MAP']['layers'] ?? [] ) as $layer ) {
		if ( is_array( $layer ) && is_numeric( $layer['id'] ?? null ) ) {
			$layers[ (int) $layer['id'] ] = $layer;
		}
	}
	return $layers;
}

/**
 * Nomi dei layer del config.json per id.
 *
 * @return array<int, mixed>
 */
function wmwp_app_layer_names( array $config ): array {
	return array_map( fn( array $layer ) => $layer['name'] ?? $layer['title'] ?? [], wmwp_app_layers_by_id( $config ) );
}

/**
 * Id delle aree di ogni overlay (indirizzo → `layer_id`, senza doppioni), dalla copia con le geometrie.
 *
 * @param array<string, mixed> $overlays Copia degli overlay (WMWP_APP_OVERLAYS_OPTION).
 * @return array<string, list<int>>
 */
function wmwp_app_overlay_layer_ids( array $overlays ): array {
	$ids = [];
	foreach ( $overlays as $url => $overlay ) {
		$ids[ (string) $url ] = array_values( array_unique( array_map( 'intval', array_column( (array) ( $overlay['areas'] ?? [] ), 'layer_id' ) ) ) );
	}
	return $ids;
}

/**
 * Overlay con almeno un'area il cui `layer_id` sta in `MAP.layers`, nell'ordine del config.json. `id` è la posizione
 * dell'overlay nell'elenco; le aree hanno il nome del layer.
 *
 * @return list<array{id: string, url: string, label: string, label_lang: ?string, areas: list<array{layer_id: int, label: string, label_lang: ?string}>}>
 */
function wmwp_app_overlays( string $lang ): array {
	wmwp_app_overlays_sync();
	$config = wmwp_app_config();
	if ( null === $config ) {
		return [];
	}
	// L'option piccola degli id; un sito aggiornato da prima della 0.6.0 ha solo la copia con le geometrie, finché una
	// pagina non rinnova gli overlay
	$ids = get_option( WMWP_APP_OVERLAY_LAYERS_OPTION, null );
	if ( ! is_array( $ids ) ) {
		$ids = wmwp_app_overlay_layer_ids( (array) get_option( WMWP_APP_OVERLAYS_OPTION, [] ) );
	}
	$names = wmwp_app_layer_names( $config );
	$list  = (array) ( $config['MAP']['controls']['overlays'] ?? [] );
	$out   = [];
	foreach ( wmwp_app_overlay_urls( $config ) as $index => $url ) {
		$areas = [];
		$seen  = [];
		foreach ( (array) ( $ids[ $url ] ?? [] ) as $layer ) {
			$layer = (int) $layer;
			if ( ! array_key_exists( $layer, $names ) || isset( $seen[ $layer ] ) ) {
				continue;
			}
			$seen[ $layer ] = true;
			$label          = wmwp_app_label( $names[ $layer ], $lang );
			$areas[]        = [
				'layer_id'   => $layer,
				'label'      => '' !== $label['text'] ? $label['text'] : (string) $layer,
				'label_lang' => $label['lang'],
			];
		}
		if ( ! $areas ) {
			continue;
		}
		$title = wmwp_app_label( $list[ $index ]['label'] ?? [], $lang );
		$out[] = [
			'id'         => (string) $index,
			// L'indirizzo del geojson: cambia fra ambienti, ma su un sito è la chiave stabile dell'overlay (oc:9005)
			'url'        => (string) $url,
			'label'      => $title['text'],
			'label_lang' => $title['lang'],
			'areas'      => $areas,
		];
	}
	return $out;
}

/** Ricalcola l'appartenenza dei POI della copia alle aree degli overlay. */
function wmwp_poi_layers_compute(): void {
	$areas = [];
	foreach ( (array) get_option( WMWP_APP_OVERLAYS_OPTION, [] ) as $overlay ) {
		foreach ( (array) ( $overlay['areas'] ?? [] ) as $area ) {
			$areas[] = $area;
		}
	}
	$layers = [];
	foreach ( (array) get_option( WMWP_POI_SEARCH_OPTION, [] ) as $poi ) {
		$point = is_array( $poi ) ? ( $poi['point'] ?? null ) : null;
		if ( ! is_array( $point ) || ! isset( $point[0], $point[1] ) ) {
			continue;
		}
		$lon = (float) $point[0];
		$lat = (float) $point[1];
		$in  = [];
		foreach ( $areas as $area ) {
			$box = $area['bbox'];
			if ( $lon < $box[0] || $lat < $box[1] || $lon > $box[2] || $lat > $box[3] ) {
				continue;
			}
			if ( wmwp_point_in_geometry( $lon, $lat, $area['geometry'] ) ) {
				$in[] = (int) $area['layer_id'];
			}
		}
		if ( $in ) {
			$layers[ (int) $poi['id'] ] = array_values( array_unique( $in ) );
		}
	}
	update_option( WMWP_POI_LAYERS_OPTION, $layers, false );
}

/**
 * Aree di ogni POI: id del POI → `layer_id` delle aree in cui cade.
 *
 * @return array<int, list<int>>
 */
function wmwp_poi_layers(): array {
	wmwp_app_overlays_sync();
	return (array) get_option( WMWP_POI_LAYERS_OPTION, [] );
}

