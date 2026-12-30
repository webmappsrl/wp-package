<?php
/**
 * Test (oc:9003): ricerca delle griglie sulla copia delle tracce, con le regole di search-logic.js. Layer fisso; OR
 * dentro un filtro e AND fra filtri; ogni faccetta contata senza il proprio filtro; slider con gli estremi aperti e
 * percorsi senza valore esclusi da un filtro attivo; valori sconosciuti ignorati; pagina oltre l'ultima → ultima; senza
 * copia la rotta risponde 503.
 * Si lancia con: wp eval-file tests/php/tracks-route.php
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

$track = fn( int $id, array $layers, array $activities, ?string $walkability, float $km ) => [
	'id'                 => $id,
	'name'               => [ 'it' => 'Sentiero ' . $id ],
	'ref'                => 'T ' . $id,
	'feature_image'      => '',
	'distance'           => $km,
	'duration_forward'   => 0.0,
	'ascent'             => 0.0,
	'layers'             => $layers,
	'terms'              => $walkability ? [ 'walkability-status' => [ [ 'identifier' => $walkability, 'name' => [ 'it' => $walkability ] ] ] ] : [],
	'taxonomyActivities' => $activities,
	'taxonomyWheres'     => [ 'Sardegna' ],
	'taxonomyIcons'      => [],
];
$copy = [
	$track( 1, [ 11 ], [ 'mtb' ], 'open', 0.6 ),
	$track( 2, [ 11 ], [ 'horse' ], 'open', 0 ),
	$track( 3, [ 11 ], [ 'hiking' ], 'closed', 12 ),
	$track( 4, [ 11, 3 ], [ 'mtb', 'hiking' ], 'closed', 5 ),
	$track( 5, [ 11 ], [ 'hiking' ], null, 3 ),
	$track( 6, [ 10 ], [ 'mtb' ], 'open', 2 ),
];
$facets = [
	[ 'key' => 'activity', 'label' => 'Attività', 'type' => 'list', 'field' => 'taxonomyActivities' ],
	[ 'key' => 'walkability', 'label' => 'Percorribilità', 'type' => 'terms', 'field' => 'terms.walkability-status', 'missing' => 'unknown' ],
	[ 'key' => 'track_distance', 'label' => 'Lunghezza', 'type' => 'slider', 'field' => 'distance', 'min' => 1.0, 'max' => 30.0, 'step' => 3.0, 'units' => 'km' ],
];
$ids   = fn( array $result ) => array_column( $result['items'], 'id' );
$count = function ( array $result, string $key ) {
	foreach ( $result['facets'] as $facet ) {
		if ( $key === $facet['key'] ) {
			return array_column( $facet['values'] ?? [], 'count', 'id' );
		}
	}
	return null;
};

// 1. Layer fisso
$all = wmwp_tracks_query( $copy, 11, $facets, [], 'it', 1, 9 );
$check( [ 1, 2, 3, 4, 5 ] === $ids( $all ) && 5 === $all['total'], 'layer 11: solo le sue tracce, nell\'ordine della copia' );
$check( 0 === wmwp_tracks_query( $copy, 0, $facets, [], 'it', 1, 9 )['total'], 'layer 0: nessuna traccia, mai tutte' );
$check( 0 === wmwp_tracks_query( $copy, 99, $facets, [], 'it', 1, 9 )['total'], 'layer senza tracce: nessuna traccia' );

// 2. OR dentro un filtro, AND fra filtri, conteggi senza il proprio filtro
$or = wmwp_tracks_query( $copy, 11, $facets, [ 'activity' => [ 'mtb', 'horse' ] ], 'it', 1, 9 );
$check( [ 1, 2, 4 ] === $ids( $or ), 'attività: OR' );
$check( [ 'hiking' => 3, 'mtb' => 2, 'horse' => 1 ] === $count( $or, 'activity' ), 'attività: conteggi senza il proprio filtro, per numero' );
$and = wmwp_tracks_query( $copy, 11, $facets, [ 'activity' => [ 'mtb', 'horse' ], 'walkability' => [ 'open' ] ], 'it', 1, 9 );
$check( [ 1, 2 ] === $ids( $and ), 'attività e percorribilità: AND' );
$check( 1 === ( $count( $and, 'walkability' )['closed'] ?? null ), 'percorribilità: contata con il solo filtro delle attività' );
$check( 1 === ( $count( $all, 'walkability' )['unknown'] ?? null ), 'percorribilità: traccia senza termine come «missing»' );

// 3. Slider: «fino a 10 km» tiene 0,6 km, toglie 0 e 12 km; ai due estremi non toglie nulla
$slider = wmwp_tracks_query( $copy, 11, $facets, [ 'track_distance' => [ '-10' ] ], 'it', 1, 9 );
$check( [ 1, 4, 5 ] === $ids( $slider ), 'slider: fino a 10 km' );
$check( 5 === wmwp_tracks_query( $copy, 11, $facets, [ 'track_distance' => [ '1-28' ] ], 'it', 1, 9 )['total'], 'slider ai due estremi: nessun limite' );
$view = null;
foreach ( $all['facets'] as $facet ) {
	if ( 'track_distance' === $facet['key'] ) {
		$view = $facet;
	}
}
$check( 'slider' === ( $view['type'] ?? '' ) && true === ( $view['available'] ?? null ), 'slider: disponibile con dati' );
$zero  = array_map( fn( $t ) => array_merge( $t, [ 'distance' => 0.0 ] ), $copy );
$empty = wmwp_tracks_query( $zero, 11, $facets, [], 'it', 1, 9 );
$check( false === ( array_values( array_filter( $empty['facets'], fn( $f ) => 'track_distance' === $f['key'] ) )[0]['available'] ?? null ), 'slider: non disponibile senza dati' );

// 4. Valori sconosciuti e pagine
$check( 5 === wmwp_tracks_query( $copy, 11, $facets, [ 'track_distance' => [ 'abc' ] ], 'it', 1, 9 )['total'], 'slider malformato: ignorato' );
$unknown = wmwp_tracks_query( $copy, 11, $facets, [ 'activity' => [ 'inesistente' ] ], 'it', 1, 9 );
$check( 0 === $unknown['total'] && 0 === ( $count( $unknown, 'activity' )['inesistente'] ?? null ), 'valore sconosciuto: scelto con 0, come la ricerca' );
$page = wmwp_tracks_query( $copy, 11, $facets, [], 'it', 999, 2 );
$check( 3 === $page['page'] && 3 === $page['pages'] && [ 5 ] === $ids( $page ), 'pagina oltre l\'ultima: l\'ultima' );

// 4b. Tutti i percorsi trovati, per la vista mappa (oc:9211): qualunque pagina e numero per pagina
$wide   = wmwp_tracks_query( $copy, 11, $facets, [], 'it', 1, 9, null, '', true );
$narrow = wmwp_tracks_query( $copy, 11, $facets, [], 'it', 2, 2, null, '', true );
$check( [ 1, 2, 3, 4, 5 ] === $ids( $wide ) && [ 1, 2, 3, 4, 5 ] === $ids( $narrow ) && 5 === $narrow['total'], 'mappa: tutti i percorsi, non solo quelli della pagina' );
$check( [ 1, 4 ] === $ids( wmwp_tracks_query( $copy, 11, $facets, [ 'activity' => [ 'mtb' ] ], 'it', 1, 1, null, '', true ) ), 'mappa: con un filtro, tutti quelli del filtro' );

// 5. Filtri dall'indirizzo: chiavi delle faccette, valori separati da virgola
$filters = wmwp_grid_filters_from_params( [ 'activity' => 'mtb,horse', 'track_distance' => '-10', 'altro' => 'x' ], $facets );
$check( [ 'activity' => [ 'mtb', 'horse' ], 'track_distance' => [ '-10' ] ] === $filters, 'filtri dall\'indirizzo' );

// 5b. Casi condivisi con tests/js/search-logic.test.js (tests/fixtures/grid-parity.json): stessi risultati e conteggi
$parity = json_decode( (string) file_get_contents( WMWP_PATH . 'tests/fixtures/grid-parity.json' ), true );
foreach ( $parity['cases'] as $n => $case ) {
	$result = wmwp_tracks_query( $parity['tracks'], 11, $parity['facets'], $case['filters'], 'it', 1, 48 );
	$check( $case['ids'] === array_column( $result['items'], 'id' ), "caso condiviso {$n}: tracce" );
	foreach ( $case['counts'] as $key => $expected ) {
		$got = $count( $result, $key ) ?? [];
		ksort( $got );
		ksort( $expected );
		$check( $expected === $got, "caso condiviso {$n}: conteggi di {$key}" );
	}
}
// Ordine per pertinenza (oc:9262): casi condivisi con tests/js/search-logic.test.js (tests/fixtures/rank-parity.json)
$rank = json_decode( (string) file_get_contents( WMWP_PATH . 'tests/fixtures/rank-parity.json' ), true );
$check( ! empty( $rank['cases'] ), 'ordine: casi condivisi letti' );
foreach ( $rank['cases'] ?? [] as $case ) {
	$got = array_column( wmwp_grid_rank_by_text( $rank['tracks'], $case['text'], $case['lang'] ?? 'it' ), 'id' );
	$check( $case['ids'] === $got, "ordine per «{$case['text']}»: " . implode( ',', $got ) );
}
// Valore dello slider nella risposta: malformato → '' (nessun filtro attivo), rovesciato → in ordine
$slider_value = function ( array $filters ) use ( $parity ) {
	foreach ( wmwp_tracks_query( $parity['tracks'], 11, $parity['facets'], $filters, 'it', 1, 48 )['facets'] as $facet ) {
		if ( 'track_distance' === $facet['key'] ) {
			return $facet['value'];
		}
	}
	return null;
};
$check( '' === $slider_value( [ 'track_distance' => [ 'abc' ] ] ), 'slider malformato: nessun valore' );
$check( '4-10' === $slider_value( [ 'track_distance' => [ '10-4' ] ] ), 'slider rovesciato: valore in ordine' );
$check( [] === wmwp_grid_filters_from_params( [ 'track_distance' => 'abc' ], $parity['facets'] ), 'slider malformato: non è un filtro' );

// 5c. Testo cercato (oc:9003): ripulito come cleanQuery() di search-logic.js, id dall'API dello shard (finta qui),
// ordine per pertinenza come rankByText()
$check( 'oliena' === wmwp_grid_clean_query( '(oliena' ) && 'a b' === wmwp_grid_clean_query( 'a/b' ) && 'oliena' === wmwp_grid_clean_query( '"oliena:' ), 'testo: caratteri di Lucene tolti' );
$check( 'perda liana' === wmwp_grid_clean_query( '  perda   liana ' ) && '' === wmwp_grid_clean_query( '/' ) && 'B\\-401' === wmwp_grid_clean_query( 'B-401' ), 'testo: spazi e trattino nei codici' );
$check( 'sentiero and' === wmwp_grid_clean_query( 'sentiero AND' ), 'testo: operatori in minuscolo' );
$named = [
	array_merge( $track( 1, [ 11 ], [ 'mtb' ], 'open', 1 ), [ 'name' => [ 'it' => 'Anello del Monte Albo' ] ] ),
	array_merge( $track( 2, [ 11 ], [ 'mtb' ], 'open', 1 ), [ 'name' => [ 'it' => 'Monte Albo' ] ] ),
	array_merge( $track( 3, [ 11 ], [ 'mtb' ], 'open', 1 ), [ 'name' => [ 'it' => 'Albo, cresta del Monte' ] ] ),
	array_merge( $track( 4, [ 11 ], [ 'mtb' ], 'open', 1 ), [ 'name' => [ 'it' => 'Fuori dal testo' ] ] ),
];
$text = wmwp_tracks_query( $named, 11, $facets, [], 'it', 1, 9, [ 3, 1, 2 ], 'monte albo' );
$check( [ 1, 2, 3 ] === $ids( $text ), 'testo: solo gli id dell\'API, prima chi ha la frase nel nome (a pari pertinenza ordine della copia)' );
$check( 3 === ( $count( $text, 'activity' )['mtb'] ?? 0 ), 'testo: conteggi sulle sole tracce trovate (la 4 resta fuori)' );
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) {
		if ( false === strpos( $url, 'query=' ) ) {
			return $pre;
		}
		if ( false !== strpos( $url, 'query=giu' ) ) {
			return new WP_Error( 'http_request_failed', 'shard giù' );
		}
		return [ 'headers' => [], 'body' => wp_json_encode( [ 'hits' => [ 'hits' => [ [ '_source' => [ 'id' => '2' ] ], [ '_source' => [ 'id' => 3 ] ] ] ] ] ), 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [], 'filename' => null ];
	},
	10,
	3
);
$check( [ 2, 3 ] === wmwp_grid_text_ids( 'albo' ), 'testo: id dall\'API dello shard' );
$check( null === wmwp_grid_text_ids( 'giu' ), 'testo: shard giù → null' );
// Rotta pubblica: un testo a caso non deve scrivere righe in wp_options (review interna). Senza object cache esterno la
// cache dura la richiesta.
global $wpdb;
$text_rows = fn() => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\\_transient%wmwp\\_grid\\_text%'" );
$before    = $text_rows();
wmwp_grid_text_ids( 'albo ' . wp_generate_password( 8, false ) );
$check( wp_using_ext_object_cache() || $before === $text_rows(), 'testo: nessuna riga in wp_options per un testo nuovo' );

// 5d. Rotta con `map=1` (oc:9211): tutti i percorsi solo per una griglia che ha la mappa accesa
update_option( WMWP_TRACKS_COPY_OPTION, $copy, false );
add_filter(
	'wmwp_grid_config',
	fn( $config, string $id ) => in_array( $id, [ 'con-mappa', 'senza-mappa' ], true ) ? [ 'type' => 'tracks', 'layer' => 11, 'facets' => $facets, 'per_page' => 2, 'map' => 'con-mappa' === $id ] : $config,
	10,
	2
);
$route = function ( array $params ): array {
	$request = new WP_REST_Request( 'GET', '/wmwp/v1/tracks' );
	$request->set_query_params( $params + [ 'lang' => 'it' ] );
	return (array) rest_do_request( $request )->get_data();
};
$mapped = $route( [ 'grid' => 'con-mappa', 'map' => '1' ] );
$check( 5 === ( $mapped['total'] ?? 0 ) && 5 === count( $mapped['items'] ?? [] ), 'rotta con map=1: tutti i percorsi' );
$check( 2 === count( $route( [ 'grid' => 'con-mappa' ] )['items'] ?? [] ), 'rotta senza map: una pagina' );
$check( 2 === count( $route( [ 'grid' => 'con-mappa', 'map' => '0' ] )['items'] ?? [] ), 'rotta con map=0: una pagina' );
$check( 2 === count( $route( [ 'grid' => 'senza-mappa', 'map' => '1' ] )['items'] ?? [] ), 'rotta con map=1 su una griglia senza mappa: una pagina' );
$check( [ 1, 4 ] === array_column( $route( [ 'grid' => 'con-mappa', 'map' => '1', 'activity' => 'mtb' ] )['items'] ?? [], 'id' ), 'rotta con map=1 e un filtro: tutti quelli del filtro' );
$check( ( $mapped['items'][0] ?? null ) == ( $route( [ 'grid' => 'con-mappa' ] )['items'][0] ?? false ), 'rotta con map=1: la stessa card dell\'elenco' );

// 5e. Elenco di tracce dato dal tema (oc:9263): solo quelle, nell'ordine della copia; vuoto = zero, mai tutte; vince su
// `layer` e su `grid_area`
$overlay_area = 0;
foreach ( wmwp_app_overlays( 'it' ) as $overlay ) {
	$overlay_area = $overlay_area ?: (int) ( $overlay['areas'][0]['layer_id'] ?? 0 );
}
$listed_config = [ 'type' => 'tracks', 'track_ids' => [ 3, '1', 999 ], 'facets' => $facets, 'per_page' => 1, 'map' => true ];
$list_configs  = [
	'elenco'           => $listed_config,
	'elenco-vuoto'     => array_merge( $listed_config, [ 'track_ids' => [] ] ),
	'elenco-con-layer' => array_merge( $listed_config, [ 'layer' => 10 ] ),
	'elenco-null'      => array_merge( $listed_config, [ 'layer' => 10, 'track_ids' => null ] ),
];
add_filter( 'wmwp_grid_config', fn( $config, string $id ) => $list_configs[ $id ] ?? $config, 10, 2 );
$listed = $route( [ 'grid' => 'elenco', 'map' => '1' ] );
$check( [ 1, 3 ] === array_column( $listed['items'] ?? [], 'id' ) && 2 === ( $listed['total'] ?? null ), 'elenco del tema: solo quelle tracce, nell\'ordine della copia, un id sconosciuto si ignora' );
$paged = $route( [ 'grid' => 'elenco', 'pg' => '2' ] );
$check( [ 3 ] === array_column( $paged['items'] ?? [], 'id' ) && 2 === ( $paged['pages'] ?? null ), 'elenco del tema: pagine sul solo elenco' );
$check( [ 'hiking' => 1, 'mtb' => 1 ] == $count( $listed, 'activity' ), 'elenco del tema: conteggi dei filtri sul solo elenco' );
$none = $route( [ 'grid' => 'elenco-vuoto', 'map' => '1' ] );
$check( 0 === ( $none['total'] ?? null ) && [] === ( $none['items'] ?? null ), 'elenco del tema vuoto: nessuna traccia, mai tutte' );
$check( [ 1, 3 ] === array_column( $route( [ 'grid' => 'elenco-con-layer', 'map' => '1' ] )['items'] ?? [], 'id' ), 'elenco del tema: vince su `layer`' );
$check( $overlay_area > 0 && [ 1, 3 ] === array_column( $route( [ 'grid' => 'elenco', 'map' => '1', 'grid_area' => (string) $overlay_area ] )['items'] ?? [], 'id' ), 'elenco del tema: vince su `grid_area` scritto a mano' );
$check( [ 1, 3 ] === array_column( $route( [ 'grid' => 'elenco', 'map' => '1', 'grid_area' => '999999' ] )['items'] ?? [], 'id' ), 'elenco del tema: un\'area sconosciuta scritta a mano non conta' );
$check( $listed_config === wmwp_grid_area_config( $listed_config, $overlay_area ), 'elenco del tema: con un\'area restano anche i suoi filtri' );
$check( 0 === ( $route( [ 'grid' => 'elenco-null', 'map' => '1' ] )['total'] ?? null ), 'elenco del tema non calcolato (null): nessuna traccia, non quelle del layer' );
$check( [ 1, 3 ] === array_column( $route( [ 'grid' => 'elenco', 'map' => '1', 'track_ids' => '2,4' ] )['items'] ?? [], 'id' ), 'elenco del tema: un visitatore non lo cambia dall\'indirizzo' );
$check( [ 3 ] === array_column( $route( [ 'grid' => 'elenco', 'map' => '1', 'q' => 'albo' ] )['items'] ?? [], 'id' ), 'elenco del tema con un testo: solo le sue tracce fra quelle trovate (2 e 3)' );

// 5f. Il tema toglie risultati di una ricerca (oc:9263): filter `wmwp_grid_text_ids`, solo con un testo
$seen     = [];
$narrow_3 = function ( $text_ids, $raw, $config, $tracks ) use ( &$seen ) {
	$seen[] = [ $text_ids, $raw, $config['type'] ?? '', array_column( $tracks, 'id' ) ];
	return array_values( array_diff( $text_ids, [ 3 ] ) );
};
add_filter( 'wmwp_grid_text_ids', $narrow_3, 10, 4 );
$route( [ 'grid' => 'con-mappa', 'map' => '1' ] );
$check( [] === $seen, 'filter dopo la ricerca: senza un testo non parte' );
$narrowed = $route( [ 'grid' => 'con-mappa', 'map' => '1', 'q' => ' albo' ] );
$check( [ [ [ 2, 3 ], 'albo', 'tracks', [ 1, 2, 3, 4, 5 ] ] ] === $seen, 'filter dopo la ricerca: id trovati, testo, configurazione e tracce della griglia' );
$check( [ 2 ] === array_column( $narrowed['items'] ?? [], 'id' ) && 1 === ( $narrowed['total'] ?? null ), 'filter dopo la ricerca: risultati e conteggio senza la traccia tolta' );
remove_filter( 'wmwp_grid_text_ids', $narrow_3, 10 );
add_filter( 'wmwp_grid_text_ids', '__return_null' );
$check( [ 2, 3 ] === array_column( $route( [ 'grid' => 'con-mappa', 'map' => '1', 'q' => 'albo' ] )['items'] ?? [], 'id' ), 'filter dopo la ricerca: un valore che non è un elenco si ignora' );
remove_filter( 'wmwp_grid_text_ids', '__return_null' );
$widen = fn() => [ '3', 1, 4 ];
add_filter( 'wmwp_grid_text_ids', $widen );
$check( [ 3 ] === array_column( $route( [ 'grid' => 'con-mappa', 'map' => '1', 'q' => 'albo' ] )['items'] ?? [], 'id' ), 'filter dopo la ricerca: può solo togliere, non aggiungere' );
remove_filter( 'wmwp_grid_text_ids', $widen );

// 5g. Indirizzo della card (oc:9263): quello della pagina, senza redirect; quello per id se l'indice non ha il percorso;
// quello del tema se il tema ne ha uno suo
$english = wmwp_detail_language_code( 'en' );
$GLOBALS['wmwp_detail_index_memo'] = [ 'config' => wmwp_detail_base_signature(), 'urls' => [ 'track' => [ 1 => [ 'it' => 'sentiero/uno', $english => 'trail/one' ] ] ] ];
$urls = fn( string $lang ) => array_column( $route( [ 'grid' => 'elenco', 'map' => '1', 'lang' => $lang ] )['items'] ?? [], 'url', 'id' );
$check( 'en' !== $english, 'indirizzo della card: il test vale con WPML su en-us (qui «' . $english . '»)' );
$check( wmwp_detail_url( 'track', 1, 'it' ) === ( $urls( 'it' )[1] ?? null ) && str_contains( (string) ( $urls( 'it' )[1] ?? '' ), '/sentiero/uno/' ), 'indirizzo della card: la pagina del percorso' );
$check( str_contains( (string) ( $urls( 'en' )[1] ?? '' ), '/en/trail/one/' ), 'indirizzo della card in inglese: la pagina inglese (' . ( $urls( 'en' )[1] ?? '' ) . ')' );
$check( str_contains( (string) ( $urls( 'it' )[3] ?? '' ), 'wmwp_detail=track&wmwp_id=3' ), 'indirizzo della card: per id se l\'indice non ha il percorso' );
$own_links = function ( array $sources ): array {
	$sources['tracks']['link_template'] = 'https://example.test/t/{id}';
	return $sources;
};
add_filter( 'wp_package_search_sources', $own_links, 99 );
$check( 'https://example.test/t/1' === ( $urls( 'it' )[1] ?? null ), 'indirizzo della card: quello del tema, se il tema ne ha uno suo' );
remove_filter( 'wp_package_search_sources', $own_links, 99 );
$tagged_links = function ( array $sources ): array {
	$sources['tracks']['link_template'] = wmwp_detail_link_template( 'track' ) . '&from=grid';
	return $sources;
};
add_filter( 'wp_package_search_sources', $tagged_links, 99 );
$check( str_ends_with( (string) ( $urls( 'it' )[1] ?? '' ), 'wmwp_id=1&from=grid' ), 'indirizzo della card: quello del tema anche se parte da quello per id' );
remove_filter( 'wp_package_search_sources', $tagged_links, 99 );

// 5h. Indice dei dettagli scaduto (oc:9263): la griglia non lo ricostruisce e non aspetta lo shard. Usa l'ultimo buono, letto
// una volta sola; con le basi cambiate, o senza, l'indirizzo per id. Il giro si programma
$last_index = [ 'config' => wmwp_detail_base_signature(), 'urls' => [ 'track' => [ 1 => [ 'it' => 'sentiero/uno-di-prima' ], 3 => [ 'it' => 'sentiero/tre-di-prima' ] ] ] ];
$last_reads = 0;
$last_value = function () use ( &$last_index, &$last_reads ) {
	++$last_reads;
	return $last_index;
};
$requests   = [];
$no_http    = function ( $pre, $args, $url ) use ( &$requests ) {
	$requests[] = (string) $url;
	return new WP_Error( 'test_grid_index', 'richiesta bloccata dal test' );
};
$scheduled  = 0;
$count_cron = function ( $pre, $event ) use ( &$scheduled ) {
	$scheduled += WMWP_DETAIL_CRON_HOOK === ( $event->hook ?? '' ) ? 1 : 0;
	return true;
};
$GLOBALS['wmwp_detail_index_memo'] = null;
add_filter( 'pre_option_' . WMWP_DETAIL_INDEX_LAST, $last_value );
add_filter( 'pre_option_' . WMWP_DETAIL_REBUILT_AT, '__return_zero' );
add_filter( 'pre_http_request', $no_http, 1, 3 );
add_filter( 'pre_schedule_event', $count_cron, 10, 2 );
add_filter( 'pre_get_scheduled_event', '__return_false' );
$expired = $urls( 'it' );
$check( [] === $requests, 'indice scaduto: nessuna richiesta allo shard dalla griglia (' . implode( ', ', $requests ) . ')' );
$check( str_contains( (string) ( $expired[1] ?? '' ), '/sentiero/uno-di-prima/' ) && str_contains( (string) ( $expired[3] ?? '' ), '/sentiero/tre-di-prima/' ), 'indice scaduto: gli indirizzi dell\'ultimo indice buono' );
$check( 1 === $last_reads, 'indice scaduto: l\'ultimo indice si legge una volta sola, non per ogni card (' . $last_reads . ')' );
$check( $scheduled > 0, 'indice scaduto: la ricostruzione si programma' );
$last_index['config'] = 'altre-basi';
$check( str_contains( (string) ( $urls( 'it' )[1] ?? '' ), 'wmwp_detail=track&wmwp_id=1' ), 'indice con altre basi: l\'indirizzo per id' );
remove_filter( 'pre_option_' . WMWP_DETAIL_INDEX_LAST, $last_value );
remove_filter( 'pre_option_' . WMWP_DETAIL_REBUILT_AT, '__return_zero' );
remove_filter( 'pre_http_request', $no_http, 1 );
remove_filter( 'pre_schedule_event', $count_cron, 10 );
remove_filter( 'pre_get_scheduled_event', '__return_false' );
unset( $GLOBALS['wmwp_detail_index_memo'] );

// 6. Rotta senza copia: 503
delete_option( WMWP_TRACKS_COPY_OPTION );
$request = new WP_REST_Request( 'GET', '/wmwp/v1/tracks' );
$request->set_param( 'grid', 'prova' );
$response = rest_do_request( $request );
$check( 503 === $response->get_status(), 'rotta senza copia: 503' );

$restore();

if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
