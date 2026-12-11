<?php
/**
 * Test (oc:9005): conteggi della copia delle tracce. Al commit della copia il plugin conta le tracce per termine, per
 * attività (`taxonomyActivities`), per layer e per gruppo delle regole del tema (filter `wmwp_tracks_count_rules`, una
 * traccia in un gruppo solo), e registra quando la copia è stata accettata; senza copia wmwp_tracks_counts() è null.
 * Si lancia con: wp eval-file tests/php/tracks-counts.php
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
foreach ( [ WMWP_TRACKS_COPY_OPTION, WMWP_TRACKS_COUNTS_OPTION ] as $name ) {
	$saved[ $name ] = get_option( $name, null );
}
$restore = function () use ( $saved ) {
	foreach ( $saved as $name => $value ) {
		null === $value ? delete_option( $name ) : update_option( $name, $value, false );
	}
	wmwp_tracks_copy_pending( null, true );
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore ) {
		$restore();
		echo 'FAIL: errore nel test: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);

$term  = fn( string $identifier ): array => [ 'identifier' => $identifier, 'name' => [ 'it' => $identifier ] ];
$copy  = [
	[
		'id'                 => 1,
		'name'               => [ 'it' => 'A' ],
		'layers'             => [ 12, 7 ],
		'terms'              => [
			'walkability-status' => [ $term( 'walkability-status-walkable' ) ],
			'validation-status'  => [ $term( 'validation-status-validated' ) ],
		],
		'taxonomyActivities' => [ 'mtb', 'hiking' ],
	],
	[
		'id'                 => 2,
		'name'               => [ 'it' => 'B' ],
		'layers'             => [ 12 ],
		'terms'              => [ 'walkability-status' => [ $term( 'walkability-status-walkable' ) ] ],
		'taxonomyActivities' => [ 'hiking' ],
	],
	[
		'id'     => 3,
		'name'   => [ 'it' => 'C' ],
		'layers' => [],
		'terms'  => [ 'validation-status' => [ $term( 'validation-status-under-review' ) ] ],
	],
];
// Regola di prova: «green» se percorribile o validata (la traccia 1 ha tutte e due), «yellow» se in revisione
$rule = function ( array $track ): ?string {
	$ids = [];
	foreach ( (array) ( $track['terms'] ?? [] ) as $terms ) {
		$ids = array_merge( $ids, array_column( (array) $terms, 'identifier' ) );
	}
	if ( array_intersect( [ 'walkability-status-walkable', 'validation-status-validated' ], $ids ) ) {
		return 'green';
	}
	return in_array( 'validation-status-under-review', $ids, true ) ? 'yellow' : null;
};

// Conteggi da una copia data
$counts = wmwp_tracks_counts_build( $copy, [ 'test' => $rule ] );
$check( 3 === ( $counts['total'] ?? null ), 'total: ' . wp_json_encode( $counts['total'] ?? null ) );
$check( 2 === ( $counts['terms']['walkability-status']['walkability-status-walkable'] ?? null ), 'termine walkable: ' . wp_json_encode( $counts['terms'] ?? null ) );
$check( 1 === ( $counts['activities']['mtb'] ?? null ) && 2 === ( $counts['activities']['hiking'] ?? null ), 'attività: ' . wp_json_encode( $counts['activities'] ?? null ) );
$check( 2 === ( $counts['layers'][12] ?? null ) && 1 === ( $counts['layers'][7] ?? null ), 'layer: ' . wp_json_encode( $counts['layers'] ?? null ) );
$check( [ 'green' => 2, 'yellow' => 1 ] === ( $counts['groups']['test'] ?? null ), 'gruppi della regola (una traccia una volta): ' . wp_json_encode( $counts['groups'] ?? null ) );

// Nomi dei termini e icone delle attività, dalla copia: la pagina non la legge
$named = wmwp_tracks_counts_build(
	[
		[
			'id'                 => 4,
			'terms'              => [ 'itinerary-type' => [ [ 'identifier' => 'itinerary-type-urban', 'name' => [ 'it' => 'Vicino alle Città', 'en' => 'Near towns' ] ] ] ],
			'taxonomyActivities' => [ 'mtb' ],
			'taxonomyIcons'      => [ 'mtb' => [ 'label' => [ 'it' => 'Mountain Bike' ], 'icon_name' => 'txn-mtb' ] ],
		],
	],
	[]
);
$check( [ 'it' => 'Vicino alle Città', 'en' => 'Near towns' ] === ( $named['names']['itinerary-type']['itinerary-type-urban'] ?? null ), 'nomi dei termini: ' . wp_json_encode( $named['names'] ?? null ) );
$check( 'txn-mtb' === ( $named['icons']['mtb'] ?? null ), 'icone dei termini: ' . wp_json_encode( $named['icons'] ?? null ) );

// Km per termine e per attività: somma di `distance` delle tracce (0 o assente non conta)
$km = wmwp_tracks_counts_build(
	[
		[ 'id' => 5, 'distance' => 6.59, 'taxonomyActivities' => [ 'mtb' ], 'terms' => [ 'itinerary-type' => [ $term( 'itinerary-type-urban' ) ] ] ],
		[ 'id' => 6, 'distance' => '1.2', 'taxonomyActivities' => [ 'mtb', 'hiking' ], 'terms' => [ 'itinerary-type' => [ $term( 'itinerary-type-urban' ) ] ] ],
		[ 'id' => 7, 'distance' => 0, 'taxonomyActivities' => [ 'hiking' ] ],
		[ 'id' => 8, 'taxonomyActivities' => [ 'horse' ] ],
	],
	[]
);
$check( abs( 7.79 - ( $km['distances']['activities']['mtb'] ?? 0 ) ) < 1e-9 && abs( 1.2 - ( $km['distances']['activities']['hiking'] ?? 0 ) ) < 1e-9, 'km per attività: ' . wp_json_encode( $km['distances'] ?? null ) );
$check( ! isset( $km['distances']['activities']['horse'] ), 'attività senza km: nessuna voce' );
$check( abs( 7.79 - ( $km['distances']['terms']['itinerary-type']['itinerary-type-urban'] ?? 0 ) ) < 1e-9, 'km per termine: ' . wp_json_encode( $km['distances']['terms'] ?? null ) );

// Tracce per layer e termine (la card delle aree dice «di cui N sentieri»)
$by_layer = wmwp_tracks_counts_build(
	[
		[ 'id' => 1, 'layers' => [ 7, 8 ], 'terms' => [ 'route-type' => [ $term( 'route-type-trail' ) ] ] ],
		[ 'id' => 2, 'layers' => [ 7 ], 'terms' => [ 'route-type' => [ $term( 'route-type-itinerary' ) ] ] ],
		[ 'id' => 3, 'layers' => [ 7, 7 ], 'terms' => [ 'route-type' => [ $term( 'route-type-trail' ) ] ] ],
	],
	[]
);
$check( 2 === ( $by_layer['layer_terms'][7]['route-type']['route-type-trail'] ?? null ) && 1 === ( $by_layer['layer_terms'][7]['route-type']['route-type-itinerary'] ?? null ) && 1 === ( $by_layer['layer_terms'][8]['route-type']['route-type-trail'] ?? null ), 'tracce per layer e termine: ' . wp_json_encode( $by_layer['layer_terms'] ?? null ) );

// Conteggi per tipo di percorso (la famiglia di wmwp_track_kind_taxonomy()): una pagina d'elenco di un tipo mostra solo
// i suoi percorsi, e una card che porta lì conta solo quelli
$kind     = wmwp_track_kind_taxonomy();
$by_kind  = wmwp_tracks_counts_build(
	[
		[ 'id' => 1, 'distance' => 10, 'taxonomyActivities' => [ 'mtb' ], 'terms' => [ $kind => [ $term( 'route-type-itinerary' ) ], 'itinerary-type' => [ $term( 'itinerary-type-long' ) ] ] ],
		[ 'id' => 2, 'distance' => 5, 'terms' => [ $kind => [ $term( 'route-type-walk' ) ], 'itinerary-type' => [ $term( 'itinerary-type-long' ) ] ] ],
		[ 'id' => 3, 'distance' => 2, 'taxonomyActivities' => [ 'mtb' ], 'terms' => [ $kind => [ $term( 'route-type-trail' ) ] ] ],
	],
	[]
);
$check( 1 === ( $by_kind['by_kind']['route-type-itinerary']['terms']['itinerary-type']['itinerary-type-long'] ?? null ) && 1 === ( $by_kind['by_kind']['route-type-walk']['terms']['itinerary-type']['itinerary-type-long'] ?? null ) && 2 === ( $by_kind['terms']['itinerary-type']['itinerary-type-long'] ?? null ), 'termini per tipo di percorso: ' . wp_json_encode( $by_kind['by_kind'] ?? null ) );
$check( 1 === ( $by_kind['by_kind']['route-type-trail']['activities']['mtb'] ?? null ) && abs( 2.0 - ( $by_kind['by_kind']['route-type-trail']['distances']['activities']['mtb'] ?? 0 ) ) < 1e-9 && abs( 10.0 - ( $by_kind['by_kind']['route-type-itinerary']['distances']['terms']['itinerary-type']['itinerary-type-long'] ?? 0 ) ) < 1e-9, 'attività e km per tipo di percorso' );

// Attività come termini con identifier (forma degli altri campi dell'API)
$as_terms = wmwp_tracks_counts_build( [ [ 'id' => 9, 'taxonomyActivities' => [ $term( 'horse' ) ] ] ], [] );
$check( 1 === ( $as_terms['activities']['horse'] ?? null ), 'attività con identifier: ' . wp_json_encode( $as_terms['activities'] ?? null ) );

// La data di accettazione non la mette il calcolo: la scrive solo il commit (review oc:9005, C1)
$check( ! array_key_exists( 'accepted_at', wmwp_tracks_counts_build( $copy, [] ) ), 'il calcolo dei conteggi non mette la data di accettazione' );

// Senza copia: nessun dato. La copia cancellata si porta via i conteggi (hook di delete_option)
update_option( WMWP_TRACKS_COPY_OPTION, $copy, false );
$check( is_array( get_option( WMWP_TRACKS_COUNTS_OPTION, null ) ), 'conteggi scritti con la copia' );
delete_option( WMWP_TRACKS_COPY_OPTION );
$check( null === get_option( WMWP_TRACKS_COUNTS_OPTION, null ), 'copia cancellata: conteggi cancellati dall\'hook' );
$check( null === wmwp_tracks_counts(), 'senza copia i conteggi devono essere null' );

// Commit di una copia: conteggi con le regole del tema e data di accettazione
$filter = fn( array $rules ): array => $rules + [ 'test' => $rule ];
add_filter( 'wmwp_tracks_count_rules', $filter );
wmwp_tracks_copy_pending( $copy );
$before = time();
wmwp_tracks_copy_commit();
remove_filter( 'wmwp_tracks_count_rules', $filter );
$saved_counts = wmwp_tracks_counts();
$check( is_array( $saved_counts ) && 3 === ( $saved_counts['total'] ?? null ), 'conteggi dopo il commit: ' . wp_json_encode( $saved_counts ) );
$check( [ 'green' => 2, 'yellow' => 1 ] === ( $saved_counts['groups']['test'] ?? null ), 'regola del tema al commit: ' . wp_json_encode( $saved_counts['groups'] ?? null ) );
$at = (int) ( $saved_counts['accepted_at'] ?? 0 );
$check( $at >= $before && $at <= time(), 'data di accettazione: ' . $at );
$autoload = $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT autoload FROM {$GLOBALS['wpdb']->options} WHERE option_name = %s", WMWP_TRACKS_COUNTS_OPTION ) );
$check( in_array( $autoload, [ 'no', 'off' ], true ), 'option dei conteggi senza autoload: ' . $autoload );

// Copia scritta senza commit (comando `wp wmwp tracks-copy load`): i conteggi la seguono, la data resta quella
// dell'ultima accettazione
update_option( WMWP_TRACKS_COUNTS_OPTION, [ 'accepted_at' => 1000 ] + (array) get_option( WMWP_TRACKS_COUNTS_OPTION ), false );
update_option( WMWP_TRACKS_COPY_OPTION, [ [ 'id' => 7, 'layers' => [ 40 ] ] ], false );
$check( 1 === ( wmwp_tracks_counts()['total'] ?? null ) && 1 === ( wmwp_tracks_counts()['layers'][40] ?? null ), 'conteggi aggiornati con la copia scritta dal comando: ' . wp_json_encode( wmwp_tracks_counts() ) );
$check( 1000 === ( wmwp_tracks_counts()['accepted_at'] ?? null ), 'copia scritta senza commit: data dell\'ultima accettazione: ' . wp_json_encode( wmwp_tracks_counts()['accepted_at'] ?? null ) );

// Regola nuova del tema (aggiornamento del tema): i conteggi si ricalcolano alla prima lettura, con la stessa data
$late = fn( array $rules ): array => $rules + [ 'late' => fn( array $track ): string => 'all' ];
add_filter( 'wmwp_tracks_count_rules', $late );
$with_rule = wmwp_tracks_counts();
remove_filter( 'wmwp_tracks_count_rules', $late );
$check( [ 'all' => 1 ] === ( $with_rule['groups']['late'] ?? null ) && 1000 === ( $with_rule['accepted_at'] ?? null ), 'regola nuova del tema: conteggi ricalcolati, data conservata: ' . wp_json_encode( $with_rule ) );

// Ricalcolo chiesto dal tema: stessa data
wmwp_tracks_counts_refresh();
$check( 1000 === ( get_option( WMWP_TRACKS_COUNTS_OPTION )['accepted_at'] ?? null ) && ! isset( get_option( WMWP_TRACKS_COUNTS_OPTION )['groups']['late'] ), 'wmwp_tracks_counts_refresh(): regole di adesso, data conservata' );

// Copia già salvata da una versione precedente, senza conteggi: si calcolano alla prima lettura e si salvano, senza
// data (la copia non è stata accettata adesso)
delete_option( WMWP_TRACKS_COUNTS_OPTION );
$lazy = wmwp_tracks_counts();
$check( 1 === ( $lazy['total'] ?? null ) && is_array( get_option( WMWP_TRACKS_COUNTS_OPTION, null ) ) && ! array_key_exists( 'accepted_at', (array) $lazy ), 'conteggi calcolati alla prima lettura dopo un aggiornamento, senza data: ' . wp_json_encode( $lazy ) );

$restore();
if ( $failures ) {
	echo 'FAIL: ' . implode( "\nFAIL: ", $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
