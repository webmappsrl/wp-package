<?php
/**
 * Form e recensioni dello shard: tutto ciò che dipende dal backend sta qui (oc:9179). Chiavi del config.json, indirizzi
 * delle API e nomi dei campi: se il backend ne cambia uno si cambia solo questo file.
 *
 * Lo schema dei form è in `APP.report_form` e si accende con `OPTIONS.reports_enabled` (oc:9129). Il resto del plugin
 * parla solo di «form» e prende i valori da queste funzioni.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Testi di un form nello schema, per lingua: pulsante di invio e conferma. */
const WMWP_SHARD_FORM_TEXT_KEYS = [
	'submit' => 'submit_label',
	'sent'   => 'success_message',
];

/** Nome del voto principale di una recensione. */
const WMWP_SHARD_REVIEW_MAIN = 'overall';

/** Nomi dei dati di una recensione nella risposta dello shard: quelli in `fields` sono i campi del form. */
const WMWP_SHARD_REVIEW_KEYS = [
	'date'    => 'created_at',
	'ratings' => 'ratings',
	'fields'  => 'fields',
	'lang'    => 'lang',
];
const WMWP_SHARD_REVIEW_FIELDS = [
	'author' => 'author_name',
	'text'   => 'text',
];

/** Form pubblicati dallo shard nel config.json dell'app; elenco vuoto se sono spenti o se lo schema manca. */
function wmwp_shard_forms(): array {
	$config = wmwp_app_config();
	if ( ! is_array( $config ) || true !== ( $config['OPTIONS']['reports_enabled'] ?? false ) ) {
		return [];
	}
	$forms = $config['APP']['report_form'] ?? null;
	return is_array( $forms ) ? $forms : [];
}

/** Indirizzo a cui il server WordPress manda i dati di un form; '' senza shard o senza app. */
function wmwp_shard_form_submit_url( int $app_id ): string {
	$origin = wmwp_server_origin();
	return '' !== $origin && $app_id > 0 ? $origin . '/api/app/' . $app_id . '/reports' : '';
}

/** Indirizzo da cui il server WordPress legge le recensioni pubblicate di un percorso; '' senza shard o senza app. */
function wmwp_shard_reviews_url( int $app_id, int $track_id ): string {
	$origin = wmwp_server_origin();
	return '' !== $origin && $app_id > 0 && $track_id > 0 ? $origin . '/api/app/' . $app_id . '/reviews?track=' . $track_id . '&per_page=' . WMWP_REVIEWS_LIMIT : '';
}

/**
 * Risposta delle recensioni (`summary.count`, `summary.ratings`, `data`) con i nomi che usa il plugin; null se non ha la
 * forma attesa. I valori restano quelli dello shard, da controllare: lo fa wmwp_reviews_from_answer(). Di ogni recensione
 * passano solo data, autore, voti, testo e lingua.
 *
 * @param mixed $answer Risposta decodificata.
 * @return array{count: int, ratings: array<string, array{average: mixed, count: mixed}>, items: list<array{date: mixed, author: mixed, ratings: mixed, text: mixed, lang: mixed}>}|null
 */
function wmwp_shard_reviews_parse( $answer ): ?array {
	$summary = is_array( $answer ) ? ( $answer['summary'] ?? null ) : null;
	$list    = is_array( $answer ) ? ( $answer['data'] ?? null ) : null;
	if ( ! is_array( $summary ) || ! is_numeric( $summary['count'] ?? null ) || ! is_array( $list ) ) {
		return null;
	}
	$count = max( 0, (int) $summary['count'] );
	if ( $count > 0 && ! is_array( $summary['ratings'] ?? null ) ) {
		return null;
	}
	$ratings = [];
	foreach ( is_array( $summary['ratings'] ?? null ) ? $summary['ratings'] : [] as $name => $rating ) {
		$ratings[ $name ] = [
			'average' => is_array( $rating ) ? ( $rating['average'] ?? null ) : null,
			'count'   => is_array( $rating ) ? ( $rating['count'] ?? null ) : null,
		];
	}
	$keys    = WMWP_SHARD_REVIEW_KEYS;
	$names   = WMWP_SHARD_REVIEW_FIELDS;
	$reviews = array_values( array_filter( $list, 'is_array' ) );
	$items   = [];
	$seen    = [];
	$written = [];
	foreach ( $reviews as $review ) {
		$fields   = is_array( $review[ $keys['fields'] ] ?? null ) ? $review[ $keys['fields'] ] : [];
		$seen    += $review;
		$written += $fields;
		$items[]  = [
			'date'    => $review[ $keys['date'] ] ?? null,
			'author'  => $fields[ $names['author'] ] ?? null,
			'ratings' => $review[ $keys['ratings'] ] ?? null,
			'text'    => $fields[ $names['text'] ] ?? null,
			'lang'    => $review[ $keys['lang'] ] ?? null,
		];
	}
	// Un nome cambiato sullo shard farebbe sparire voti, date o testi senza nessun errore: lo dice il log. Una recensione
	// con `fields` vuoto invece è lecita: ha solo il voto
	$missing = array_merge(
		$reviews ? array_diff( [ $keys['date'], $keys['fields'] ], array_keys( $seen ) ) : [],
		$written ? array_diff( $names, array_keys( $written ) ) : [],
		$count > 0 && ! isset( $ratings[ WMWP_SHARD_REVIEW_MAIN ] ) ? [ WMWP_SHARD_REVIEW_MAIN ] : []
	);
	foreach ( $missing as $name ) {
		wmwp_form_log_once( sprintf( 'wp-package: reviews: the shard answer has no "%s"', $name ) );
	}
	return [
		'count'   => $count,
		'ratings' => $ratings,
		'items'   => $items,
	];
}
