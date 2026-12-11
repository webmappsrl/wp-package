<?php
/**
 * Test (oc:9005): POI scelti dal tema. La copia dei POI conserva i campi che il tema chiede
 * (`wmwp_poi_copy_extra_fields`, percorsi a punti dentro `properties`); al commit il plugin calcola, per lingua, le
 * selezioni del tema (`wmwp_poi_selections`): filtro su un campo vero (anche per lingua), ordine decrescente su un
 * altro campo con i POI senza valore in testa, numero massimo, immagine obbligatoria sempre o solo quando il filtro
 * si ignora perché nessun POI ha quel campo. wmwp_poi_selection() le legge; senza copia è null.
 * Si lancia con: wp eval-file tests/php/poi-selections.php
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
foreach ( [ WMWP_POI_SEARCH_OPTION, WMWP_POI_SELECTIONS_OPTION, WMWP_POI_LAYERS_OPTION ] as $name ) {
	$saved[ $name ] = get_option( $name, null );
}
$extra      = fn( array $fields ): array => array_merge( $fields, [ 'forestas.created_at', 'forestas.promote' ] );
$selections = fn( array $list ): array => $list + [
	'home' => [ 'filter' => 'forestas.promote', 'order' => 'forestas.created_at', 'limit' => 5, 'image' => 'fallback' ],
];
$restore = function () use ( $saved, $extra, $selections ) {
	remove_filter( 'wmwp_poi_copy_extra_fields', $extra );
	remove_filter( 'wmwp_poi_selections', $selections );
	foreach ( $saved as $name => $value ) {
		null === $value ? delete_option( $name ) : update_option( $name, $value, false );
	}
	wmwp_poi_search_pending( null, true );
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore ) {
		$restore();
		echo 'FAIL: errore nel test: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);
add_filter( 'wmwp_poi_copy_extra_fields', $extra );
add_filter( 'wmwp_poi_selections', $selections );

// Feature di pois.geojson finte: `created` è la data di creazione su Drupal, `promote` la spunta (per lingua o no)
$feature = function ( int $id, ?string $created, $promote = null, bool $image = true ): array {
	$forestas = array_filter( [ 'created_at' => $created, 'promote' => $promote ], fn( $v ) => null !== $v );
	return [
		'type'       => 'Feature',
		'geometry'   => [ 'type' => 'Point', 'coordinates' => [ 9.0, 40.0 ] ],
		'properties' => [
			'id'            => $id,
			'name'          => [ 'it' => "POI {$id}", 'en' => "POI {$id} en" ],
			'feature_image' => $image ? [ 'thumbnail' => "https://img.test/{$id}.jpg" ] : [],
			'forestas'      => $forestas,
		],
	];
};
$ids = fn( ?array $list ): array => array_map( fn( array $poi ): int => (int) $poi['id'], (array) $list );

// La copia conserva i campi chiesti dal tema
$copy = wmwp_poi_search_build( [ $feature( 1, '2025-04-02 07:30:06', true ) ] );
$check( '2025-04-02 07:30:06' === ( $copy[0]['extra']['forestas.created_at'] ?? null ) && true === ( $copy[0]['extra']['forestas.promote'] ?? null ), 'campi in più nella copia: ' . wp_json_encode( $copy[0]['extra'] ?? null ) );

// Con la spunta: solo i promossi, dal più recente
wmwp_poi_search_pending(
	[
		$feature( 1, '2023-07-17 15:21:13', true ),
		$feature( 2, '2025-04-02 07:30:06', true ),
		$feature( 3, '2026-11-23 12:26:34', false ),
		$feature( 4, '2026-11-23 09:08:46' ),
	]
);
wmwp_poi_search_commit();
$check( [ 2, 1 ] === $ids( wmwp_poi_selection( 'home', 'it' ) ), 'promossi dal più recente: ' . wp_json_encode( $ids( wmwp_poi_selection( 'home', 'it' ) ) ) );
$first = wmwp_poi_selection( 'home', 'it' )[0] ?? [];
$check( 'POI 2' === ( $first['name'] ?? null ) && 'https://img.test/2.jpg' === ( $first['image'] ?? null ) && array_key_exists( 'url', $first ), 'campi della voce: ' . wp_json_encode( $first ) );
$check( 'POI 2 en' === ( wmwp_poi_selection( 'home', 'en' )[0]['name'] ?? null ), 'nome nella lingua chiesta' );

// Spunta per lingua: c'è in italiano, non in inglese
wmwp_poi_search_pending( [ $feature( 5, '2024-01-01 00:00:00', [ 'it' => true, 'en' => false ] ), $feature( 6, '2023-01-01 00:00:00', [ 'it' => true, 'en' => true ] ) ] );
wmwp_poi_search_commit();
$check( [ 5, 6 ] === $ids( wmwp_poi_selection( 'home', 'it' ) ) && [ 6 ] === $ids( wmwp_poi_selection( 'home', 'en' ) ), 'spunta per lingua: ' . wp_json_encode( [ $ids( wmwp_poi_selection( 'home', 'it' ) ), $ids( wmwp_poi_selection( 'home', 'en' ) ) ] ) );

// Nessun POI con la spunta: filtro ignorato, i più recenti con immagine; uno senza data (nato in Nova) va in testa
wmwp_poi_search_pending(
	[
		$feature( 10, '2026-11-23 12:26:34' ),
		$feature( 11, '2026-10-12 09:34:59', null, false ),
		$feature( 12, null ),
		$feature( 13, '2026-10-12 09:21:41' ),
		$feature( 14, '2026-10-01 00:00:00' ),
		$feature( 15, '2026-09-01 00:00:00' ),
		$feature( 16, '2026-08-01 00:00:00' ),
	]
);
wmwp_poi_search_commit();
$check( [ 12, 10, 13, 14, 15 ] === $ids( wmwp_poi_selection( 'home', 'it' ) ), 'ripiego sui più recenti con immagine: ' . wp_json_encode( $ids( wmwp_poi_selection( 'home', 'it' ) ) ) );

// Codice WPML con la regione («en-us»): la selezione è quella inglese e l'indirizzo è quello del dettaglio inglese
// (POI 248, nell'indice dei dettagli del sito di prova con «it» ed «en-us»)
wmwp_poi_search_pending( [ $feature( 248, '2026-01-01 00:00:00', true ) ] );
wmwp_poi_search_commit();
$en = wmwp_poi_selection( 'home', 'en-us' );
$check( 'POI 248 en' === ( $en[0]['name'] ?? null ), 'selezione inglese con il codice en-us: ' . wp_json_encode( $en ) );
$check( '' !== ( $en[0]['url'] ?? '' ) && '' !== ( wmwp_poi_selection( 'home', 'it' )[0]['url'] ?? '' ), 'indirizzo del dettaglio in inglese e in italiano: ' . wp_json_encode( [ $en[0]['url'] ?? null, wmwp_poi_selection( 'home', 'it' )[0]['url'] ?? null ] ) );

// Categoria del POI (il primo tipo) nella lingua chiesta, con la lingua di ripiego quando manca
$typed = $feature( 30, '2026-02-01 00:00:00', true );
$typed['properties']['taxonomies'] = [ 'poi-type' => [ [ 'identifier' => 'natural-wood', 'name' => [ 'it' => 'Boschi', 'en' => 'Woods' ] ], [ 'identifier' => 'x', 'name' => [ 'it' => 'Altro' ] ] ] ];
$only_it = $feature( 31, '2026-01-01 00:00:00', true );
$only_it['properties']['taxonomies'] = [ 'poi-type' => [ [ 'identifier' => 'peak', 'name' => [ 'it' => 'Cime' ] ] ] ];
wmwp_poi_search_pending( [ $typed, $only_it ] );
wmwp_poi_search_commit();
$it_sel = wmwp_poi_selection( 'home', 'it' );
$en_sel = wmwp_poi_selection( 'home', 'en' );
$check( 'Boschi' === ( $it_sel[0]['type'] ?? null ) && array_key_exists( 'type_lang', (array) ( $it_sel[0] ?? [] ) ) && null === $it_sel[0]['type_lang'] && 'Woods' === ( $en_sel[0]['type'] ?? null ), 'categoria del POI nella lingua: ' . wp_json_encode( [ $it_sel[0] ?? null, $en_sel[0] ?? null ] ) );
$check( 'Cime' === ( $en_sel[1]['type'] ?? null ) && 'it' === ( $en_sel[1]['type_lang'] ?? null ), 'categoria solo italiana con lang="it": ' . wp_json_encode( $en_sel[1] ?? null ) );

// Copia scritta senza commit: le selezioni la seguono
update_option( WMWP_POI_SEARCH_OPTION, wmwp_poi_search_build( [ $feature( 20, '2026-01-01 00:00:00' ) ] ), false );
$check( [ 20 ] === $ids( wmwp_poi_selection( 'home', 'it' ) ), 'selezioni aggiornate con la copia scritta senza commit: ' . wp_json_encode( $ids( wmwp_poi_selection( 'home', 'it' ) ) ) );

// POI scelti dal tema (`pinned`): in testa, nell'ordine dato, senza filtro né obbligo di immagine; poi la regola fino a
// `limit`, senza doppioni; un id che non è nella copia si salta; un POI scelto senza nome nella lingua ha il nome
// italiano con `name_lang` (anche l'estratto è in quella lingua). Le scelte cambiano: wmwp_poi_selections_refresh()
// ricalcola le selezioni dalla copia salvata
$pinned   = [];
$pin_sel  = function ( array $list ) use ( &$pinned ): array {
	$list['home']['pinned'] = $pinned;
	return $list;
};
add_filter( 'wmwp_poi_selections', $pin_sel, 20 );
$no_image = $feature( 41, '2020-01-01 00:00:00', false, false );
$it_only  = $feature( 42, '2019-01-01 00:00:00', false );
$it_only['properties']['name']        = [ 'it' => 'Solo italiano' ];
$it_only['properties']['description'] = [ 'it' => '<p>Descrizione italiana</p>' ];
wmwp_poi_search_pending(
	[
		$feature( 40, '2026-03-01 00:00:00', true ),
		$no_image,
		$it_only,
		$feature( 43, '2026-02-01 00:00:00', true ),
		$feature( 44, '2026-01-01 00:00:00', true ),
	]
);
wmwp_poi_search_commit();
$check( [ 40, 43, 44 ] === $ids( wmwp_poi_selection( 'home', 'it' ) ), 'senza scelte: solo la regola: ' . wp_json_encode( $ids( wmwp_poi_selection( 'home', 'it' ) ) ) );
$pinned = [ 42, 999, 41, 43 ];
wmwp_poi_selections_refresh();
$check( [ 42, 41, 43, 40, 44 ] === $ids( wmwp_poi_selection( 'home', 'it' ) ), 'scelti in testa nell\'ordine, id assente saltato, poi la regola senza doppioni: ' . wp_json_encode( $ids( wmwp_poi_selection( 'home', 'it' ) ) ) );
$en_pin = wmwp_poi_selection( 'home', 'en' );
$check( [ 42, 41, 43, 40, 44 ] === $ids( $en_pin ) && 'Solo italiano' === ( $en_pin[0]['name'] ?? null ) && 'it' === ( $en_pin[0]['name_lang'] ?? null ) && 'Descrizione italiana' === ( $en_pin[0]['excerpt'] ?? null ), 'scelto senza inglese: nome ed estratto italiani con name_lang: ' . wp_json_encode( $en_pin[0] ?? null ) );
$it_pin = wmwp_poi_selection( 'home', 'it' );
$check( array_key_exists( 'name_lang', (array) ( $en_pin[1] ?? [] ) ) && null === $en_pin[1]['name_lang'] && array_key_exists( 'name_lang', (array) ( $it_pin[0] ?? [] ) ) && null === $it_pin[0]['name_lang'], 'name_lang null quando il nome è nella lingua' );
$pinned = [ 44, 43, 42, 41, 40, 1 ];
wmwp_poi_selections_refresh();
$check( [ 44, 43, 42, 41, 40 ] === $ids( wmwp_poi_selection( 'home', 'it' ) ), 'più scelti del limite: i primi fino al limite: ' . wp_json_encode( $ids( wmwp_poi_selection( 'home', 'it' ) ) ) );
remove_filter( 'wmwp_poi_selections', $pin_sel, 20 );
wmwp_poi_selections_refresh();
$check( [ 40, 43, 44 ] === $ids( wmwp_poi_selection( 'home', 'it' ) ), 'scelte tolte: di nuovo la regola' );

// Nomi dei POI per id, per il tema (campo dei POI scelti dalla redazione): solo gli id della copia, nella lingua o in
// italiano; null senza copia (review oc:9005, C3 di wp-forestas)
$names = wmwp_poi_names( [ 42, 999, 40 ], 'en' );
$check( [ 42 => 'Solo italiano', 40 => 'POI 40 en' ] === $names, 'nomi dei POI per id, con il ripiego italiano: ' . wp_json_encode( $names ) );

// Selezione dichiarata dal tema dopo l'ultima scrittura della copia (tema aggiornato): si ricalcola alla prima
// lettura, senza che il tema cancelli l'option del plugin (review oc:9005, C1)
$late_sel = fn( array $list ): array => $list + [ 'late' => [ 'order' => 'forestas.created_at', 'limit' => 1, 'image' => 'never' ] ];
add_filter( 'wmwp_poi_selections', $late_sel );
$late = wmwp_poi_selection( 'late', 'it' );
remove_filter( 'wmwp_poi_selections', $late_sel );
$check( is_array( $late ) && 1 === count( $late ), 'selezione dichiarata dopo la copia: calcolata alla prima lettura: ' . wp_json_encode( $late ) );
wmwp_poi_selections_refresh();

// Selezione che il tema non ha dichiarato, e copia assente
$check( null === wmwp_poi_selection( 'missing', 'it' ), 'selezione non dichiarata: null' );
delete_option( WMWP_POI_SEARCH_OPTION );
$check( null === wmwp_poi_selection( 'home', 'it' ), 'senza copia: null' );
$check( null === wmwp_poi_names( [ 20 ], 'it' ), 'nomi dei POI senza copia: null' );

$restore();
if ( $failures ) {
	echo 'FAIL: ' . implode( "\nFAIL: ", $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
