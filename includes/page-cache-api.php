<?php
/**
 * Cache delle pagine (oc:9252): le funzioni che usano il resto del plugin e il tema. Senza la cache, spenta o con un errore nel suo
 * codice, non fanno niente.
 *
 * Una pagina che nasce da un dato letto con wp_remote_get() dallo shard non deve dichiarare niente: il plugin lo vede. Servono
 * quando il dato viene da una copia salvata (option o transient) o quando manca.
 *
 * @package wp-package
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Vero mentre si calcola una pagina che può diventare una copia. */
function wmwp_page_cache_is_computing(): bool {
	return ! empty( $GLOBALS['wmwp_page_cache']['page'] );
}

/**
 * La pagina nasce da questo dato dello shard: quando cambia, la copia della pagina non vale più. Senza effetto a cache spenta.
 *
 * @param string $url  Indirizzo a cui lo chiede il server.
 * @param mixed  $data Dato usato dalla pagina, decodificato (con `generated_at` e `data`, solo `data`). Con l'ETag non serve.
 * @param string $etag ETag della risposta, se c'è.
 */
function wmwp_page_cache_source( string $url, $data, string $etag = '' ): void {
	// Se la pagina l'ha appena chiesto allo shard vale la sua risposta, anche quando il sito l'ha scartata e usa la copia: con
	// l'impronta della copia la pagina non sarebbe mai valida
	if ( ! wmwp_page_cache_is_computing() || isset( $GLOBALS['wmwp_page_cache']['answers'][ $url ] ) ) {
		return;
	}
	wmwp_page_cache_add_source( $url, wmwp_page_cache_copy_print( $url, '' !== $etag ? wmwp_page_cache_etag_print( $etag ) : wmwp_page_cache_data_print( $data ) ), $etag );
}

/**
 * Dato che lo shard non ha dato: con l'ETag della copia usata al suo posto la pagina si salva, e si ricalcola appena il dato è
 * diverso; senza copia la pagina non si salva.
 */
function wmwp_page_cache_unread( string $url, string $etag ): void {
	if ( wmwp_page_cache_is_computing() ) {
		wmwp_page_cache_add_unread( wmwp_server_url( $url ), $etag );
	}
}

/**
 * La pagina dipende da questa impostazione anche se non la legge: per esempio legge i conteggi, che nascono dalla copia delle
 * tracce.
 */
function wmwp_page_cache_depends_on_option( string $name ): void {
	if ( isset( $GLOBALS['wmwp_page_cache'] ) ) {
		wmwp_page_cache_note_read( $name );
	}
}

/** La pagina che si sta calcolando non si salva; il motivo compare nell'intestazione `X-WMWP-Cache-Saved`. */
function wmwp_page_cache_skip( string $why ): void {
	if ( wmwp_page_cache_is_computing() && '' === $GLOBALS['wmwp_page_cache']['skip'] ) {
		$GLOBALS['wmwp_page_cache']['skip'] = $why;
	}
}

/**
 * Ultima impronta di un dato vista dal controllo, '' se manca o a cache spenta. Un tema che tiene il dato in memoria la confronta
 * con la sua copia, per rileggerlo quando è cambiato.
 */
function wmwp_page_cache_source_state( string $url ): string {
	return isset( $GLOBALS['wmwp_page_cache'] ) ? (string) ( wmwp_page_cache_state( $url )['print'] ?? '' ) : '';
}

/**
 * La pagina che si sta calcolando usa una copia di questo dato più vecchia di quella vista dal controllo. Chi tiene la copia la
 * rinnova, altrimenti la pagina non sarebbe mai valida e si ricalcolerebbe a ogni visita.
 */
function wmwp_page_cache_is_outdated( string $url ): bool {
	$used = wmwp_page_cache_is_computing() ? (string) ( $GLOBALS['wmwp_page_cache']['sources'][ $url ]['print'] ?? '' ) : '';
	return '' !== $used && ! in_array( wmwp_page_cache_source_state( $url ), [ '', $used ], true );
}

/**
 * Parametri dell'indirizzo che corrispondono a un elenco di filtri: i cursori sono testi («10-20»), gli altri elenchi di valori,
 * per cui l'ordine non conta.
 *
 * @param array<mixed> $facets Filtri come in wmwp_search_sources() e wmwp_grid_config().
 * @return array{list: list<string>, text: list<string>}
 */
function wmwp_page_cache_facet_params( array $facets ): array {
	$params = [
		'list' => [],
		'text' => [],
	];
	foreach ( $facets as $facet ) {
		foreach ( [ 'key', 'param' ] as $field ) {
			if ( is_array( $facet ) && is_scalar( $facet[ $field ] ?? null ) && '' !== (string) $facet[ $field ] ) {
				$params[ 'slider' === ( $facet['type'] ?? '' ) ? 'text' : 'list' ][] = (string) $facet[ $field ];
			}
		}
	}
	return $params;
}

/**
 * Impronta di un dato senza ETag: conta il contenuto, non l'ora in cui lo shard l'ha generato né i millisecondi che
 * Elasticsearch ha impiegato a cercarlo (`took`), diversi a ogni risposta.
 *
 * @param mixed $data Dato già decodificato.
 */
function wmwp_page_cache_data_print( $data ): string {
	if ( is_array( $data ) && isset( $data['generated_at'] ) && array_key_exists( 'data', $data ) ) {
		$data = $data['data'];
	}
	if ( is_array( $data ) && isset( $data['took'], $data['timed_out'] ) ) {
		unset( $data['took'] );
	}
	return md5( is_string( $data ) ? $data : (string) json_encode( $data ) );
}
