<?php
/**
 * Dati di prova delle recensioni (oc:9179), per `reviews.php`: la risposta dello shard nella forma concordata con il
 * backend, con i campi che il plugin deve togliere (comune, email).
 *
 * Uso: `require_once __DIR__ . '/reviews-fixture.php';` poi `wmwp_test_reviews_answer( $items )`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Una recensione come la manda lo shard. */
function wmwp_test_review( string $date, array $ratings, array $fields, ?string $lang = 'it' ): array {
	return [ 'id' => crc32( $date ), 'created_at' => $date, 'ratings' => $ratings, 'fields' => $fields, 'lang' => $lang ];
}

/** Risposta dello shard con queste recensioni: conteggi e medie calcolati, il voto senza risposte ha media null. */
function wmwp_test_reviews_answer( array $items, ?int $count = null ): array {
	$ratings = [];
	foreach ( [ 'overall', 'easy_to_follow', 'dangers' ] as $name ) {
		$values           = array_filter( array_map( fn( $item ) => $item['ratings'][ $name ] ?? null, $items ) );
		$ratings[ $name ] = [ 'average' => $values ? round( array_sum( $values ) / count( $values ), 2 ) : null, 'count' => count( $values ) ];
	}
	return [ 'summary' => [ 'count' => $count ?? count( $items ), 'ratings' => $ratings ], 'data' => $items, 'meta' => [ 'current_page' => 1, 'last_page' => 1 ] ];
}
