<?php
/**
 * Recensioni pubblicate di un percorso, lette dallo shard (oc:9179).
 *
 * Le recensioni si scrivono con un form dello schema (forms.php) e si vedono dopo la moderazione sullo shard. Qui si
 * leggono dalla pagina che le mostra, con le regole di live.php, e si tiene una copia per percorso: vale 5 minuti, poi si
 * rilegge, e resta come ultima copia buona se lo shard non risponde. Il markup è del tema.
 *
 * Lo shard può mandare dati che il sito non deve mostrare né conservare (email, comune): nella copia entrano solo data,
 * autore, voti, testo e lingua.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WMWP_REVIEWS_TTL   = 5 * MINUTE_IN_SECONDS;
const WMWP_REVIEWS_LIMIT = 50;
// Dopo una lettura fallita nessuna pagina richiama lo shard per questo tempo: con lo shard giù aspetta solo una visita
const WMWP_REVIEWS_PAUSE           = MINUTE_IN_SECONDS;
const WMWP_REVIEWS_PAUSE_TRANSIENT = 'wmwp_reviews_down';

/**
 * Recensioni pubblicate di un percorso; null = non disponibili (lo shard non risponde e non c'è una copia), che è diverso
 * da nessuna recensione (`count` 0).
 *
 * - `count`: tutte le recensioni del percorso, anche quelle oltre le 50 di `items`.
 * - `main`: nome del voto principale. `ratings`: ogni voto, nell'ordine dello schema, con l'etichetta dello schema (da
 *   leggere con wmwp_form_label()), la scala, la media (null se nessuno l'ha dato) e quante recensioni ce l'hanno.
 * - `items`: dalla più recente. `date` ISO 8601 o '', `lang` null se lo shard non la manda. `author` e `text` sono com'è
 *   scritto nella recensione, e possono contenere HTML: sono testo semplice, il tema li stampa con esc_html().
 *
 * @param string $form_id Form con cui si scrivono le recensioni: ne vengono le etichette dei voti. Se nello schema non c'è,
 *                        si leggono solo i percorsi che hanno già una copia.
 * @return array{count:int, main:string, ratings:array<string, array{label:mixed, max:int, average:float|null, count:int}>, items:list<array{date:string, author:string, ratings:array<string, int>, text:string, lang:string|null}>}|null
 */
function wmwp_reviews( int $track_id, string $form_id ): ?array {
	$url = wmwp_shard_reviews_url( (int) get_option( WMWP_OPTION_APP_ID, 0 ), $track_id );
	if ( '' === $url ) {
		return null;
	}
	$option = 'wmwp_reviews_' . $track_id;
	$copy   = get_option( $option );
	// La copia di un altro shard o di un'altra app non vale
	$copy = is_array( $copy ) && $url === ( $copy['url'] ?? '' ) ? $copy : null;
	$data = is_array( $copy['data'] ?? null ) ? $copy['data'] : null;
	if ( null !== $copy && time() - (int) ( $copy['at'] ?? 0 ) <= WMWP_REVIEWS_TTL ) {
		return $data;
	}
	// Le recensioni si accendono con il form nello schema: senza, si rilegge solo chi ne aveva già
	$form = wmwp_form( $form_id );
	if ( ( null === $form && null === $data ) || ! wmwp_live_allowed() || false !== get_transient( WMWP_REVIEWS_PAUSE_TRANSIENT ) ) {
		return $data;
	}
	$result = wmwp_live_get( $url, null );
	$fresh  = 200 === $result['code'] ? wmwp_reviews_from_answer( json_decode( $result['body'], true ), $form, $data ) : null;
	if ( null === $fresh && 404 !== $result['code'] ) {
		set_transient( WMWP_REVIEWS_PAUSE_TRANSIENT, 1, WMWP_REVIEWS_PAUSE );
		wmwp_form_log_once( 'wp-package: reviews not read: ' . ( 200 === $result['code'] ? 'unexpected answer' : wmwp_live_error_text( $result ) ), 'reviews-not-read-' . $result['code'] );
		return $data;
	}
	// Un 404 riguarda questo percorso: gli altri si leggono, e lui si richiede fra 5 minuti come una copia buona
	$data = $fresh ?? $data;
	update_option( $option, [ 'at' => time(), 'url' => $url, 'data' => $data ], false );
	return $data;
}

/**
 * Dati per il tema dalla risposta dello shard; null se la risposta non ha la forma attesa. I valori sbagliati dentro una
 * risposta buona si scartano uno per uno.
 *
 * @param mixed                     $answer   Risposta decodificata.
 * @param array<string, mixed>|null $form     Form delle recensioni nello schema, per etichette e scala dei voti.
 * @param array<string, mixed>|null $previous Copia di prima: dà le etichette se il form non c'è più.
 */
function wmwp_reviews_from_answer( $answer, ?array $form, ?array $previous ): ?array {
	$sent = wmwp_shard_reviews_parse( $answer );
	if ( null === $sent ) {
		return null;
	}
	$ratings = [];
	foreach ( null !== $form ? $form['fields'] : [] as $field ) {
		if ( is_array( $field ) && 'rating' === ( $field['type'] ?? '' ) && is_string( $field['name'] ?? null ) && '' !== $field['name'] ) {
			$ratings[ $field['name'] ] = [ 'label' => $field['label'] ?? $field['name'], 'max' => wmwp_form_rating_max( $field ) ];
		}
	}
	$ratings = $ratings ?: array_map( fn( $rating ) => [ 'label' => $rating['label'], 'max' => $rating['max'] ], $previous['ratings'] ?? [] );
	foreach ( $ratings as $name => $rating ) {
		$votes            = is_numeric( $sent['ratings'][ $name ]['count'] ?? null ) ? max( 0, (int) $sent['ratings'][ $name ]['count'] ) : 0;
		$average          = $votes > 0 && is_numeric( $sent['ratings'][ $name ]['average'] ?? null ) ? (float) $sent['ratings'][ $name ]['average'] : null;
		$ratings[ $name ] = $rating + [ 'average' => null !== $average && $average >= 1 && $average <= $rating['max'] ? $average : null, 'count' => $votes ];
	}

	$plain = fn( $value ): string => is_scalar( $value ) ? trim( (string) $value ) : '';
	$items = [];
	foreach ( $sent['items'] as $review ) {
		$lang  = $plain( $review['lang'] );
		$votes = [];
		foreach ( is_array( $review['ratings'] ) ? $review['ratings'] : [] as $name => $stars ) {
			if ( isset( $ratings[ $name ] ) && is_numeric( $stars ) && (int) $stars >= 1 && (int) $stars <= $ratings[ $name ]['max'] ) {
				$votes[ $name ] = (int) $stars;
			}
		}
		$items[] = [
			'date'    => is_string( $review['date'] ) && false !== strtotime( $review['date'] ) ? $review['date'] : '',
			'author'  => $plain( $review['author'] ),
			'ratings' => $votes,
			'text'    => $plain( $review['text'] ),
			'lang'    => 1 === preg_match( '/^[a-z]{2,3}(-[A-Za-z0-9]+)*$/', $lang ) ? $lang : null,
		];
	}
	usort( $items, fn( $a, $b ) => (int) strtotime( $b['date'] ) <=> (int) strtotime( $a['date'] ) );
	return [
		'count'   => max( $sent['count'], count( $items ) ),
		'main'    => WMWP_SHARD_REVIEW_MAIN,
		'ratings' => $ratings,
		'items'   => array_slice( $items, 0, WMWP_REVIEWS_LIMIT ),
	];
}
