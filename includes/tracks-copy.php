<?php
/**
 * Copia delle tracce per le griglie (oc:9003).
 *
 * Le pagine d'elenco di un sito non scaricano l'indice nel browser (2,7 MB senza compressione né cache, a ogni visita):
 * le griglie lavorano su una copia sul server. La copia nasce dallo stesso download della lista Elasticsearch che fa il
 * rebuild dell'indice dei dettagli (wmwp_detail_fetch_items()) e si scrive solo quando quel rebuild è accettato, come la
 * copia dei POI: eredita il cron orario e lo scarto delle liste a metà (WMWP_DETAIL_REJECT_RATIO), quindi con lo shard
 * giù o a metà di un import resta l'ultima copia buona.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WMWP_TRACKS_COPY_OPTION = 'wmwp_tracks_copy';

/** Conteggi della copia (oc:9005), scritti con la copia: option piccola, letta dalle pagine al posto della copia. */
const WMWP_TRACKS_COUNTS_OPTION = 'wmwp_tracks_counts_v1';

/** Campi della copia: quelli della card (source-tracks.js), delle faccette (taxonomyIcons dà il nome di un valore di una
 * lista senza `labels`, come facetValues()) e degli slider. */
const WMWP_TRACKS_COPY_FIELDS = [ 'id', 'name', 'ref', 'feature_image', 'distance', 'duration_forward', 'ascent', 'layers', 'terms', 'taxonomyActivities', 'taxonomyWheres', 'taxonomyIcons' ];

/**
 * Copia dalla lista dell'API: ordinata per nome italiano senza spazi ai lati (come la ricerca unica), con i soli campi
 * usati, numeri come numeri. Una traccia senza id non entra.
 *
 * @param array<int, mixed> $hits Hit della lista (`_source` o già il documento).
 * @return list<array<string, mixed>>
 */
function wmwp_tracks_copy_build( array $hits ): array {
	$copy = [];
	foreach ( $hits as $hit ) {
		$hit = is_array( $hit ) && isset( $hit['_source'] ) && is_array( $hit['_source'] ) ? $hit['_source'] : $hit;
		$id  = is_array( $hit ) ? (int) ( $hit['id'] ?? 0 ) : 0;
		if ( $id <= 0 ) {
			continue;
		}
		$track = array_intersect_key( $hit, array_flip( WMWP_TRACKS_COPY_FIELDS ) );
		$track['id'] = $id;
		foreach ( [ 'distance', 'duration_forward', 'ascent' ] as $number ) {
			$track[ $number ] = is_numeric( $track[ $number ] ?? null ) ? (float) $track[ $number ] : 0.0;
		}
		$track['layers'] = array_values( array_map( 'intval', (array) ( $track['layers'] ?? [] ) ) );
		$copy[]          = $track;
	}
	// Per nome italiano senza spazi e tab ai lati, come sortName() di search-logic.js nella ricerca unica: l'API ordina per
	// `name.keyword` grezzo, e i nomi con un tab o uno spazio in testa finirebbero prima della A. A pari nome, ordine dell'API
	$order = array_flip( array_keys( $copy ) );
	$name  = fn( array $track ): string => trim( (string) ( is_array( $track['name'] ?? null ) ? ( $track['name']['it'] ?? '' ) : ( $track['name'] ?? '' ) ) );
	$keyed = array_map( null, array_keys( $copy ), $copy );
	usort( $keyed, fn( array $a, array $b ): int => strcmp( $name( $a[1] ), $name( $b[1] ) ) ?: $order[ $a[0] ] <=> $order[ $b[0] ] );
	return array_column( $keyed, 1 );
}

/**
 * Copia in attesa del rebuild dell'indice dei dettagli (stesso schema di wmwp_poi_search_pending()).
 *
 * @param array<int, mixed>|null $hits  Hit da preparare.
 * @param bool                   $reset Vero per azzerare la copia in attesa.
 * @return list<array<string, mixed>>|null
 */
function wmwp_tracks_copy_pending( ?array $hits = null, bool $reset = false ): ?array {
	static $pending = null;
	if ( $reset ) {
		$pending = null;
	} elseif ( null !== $hits ) {
		$pending = wmwp_tracks_copy_build( $hits );
	}
	return $pending;
}

/**
 * Scrive la copia in attesa: la chiama il rebuild dell'indice solo quando lo accetta. I conteggi li riscrive l'hook
 * dell'option (sotto) se la copia è cambiata; la data di accettazione la scrive solo qui, anche con una copia uguale a
 * quella di prima, che è comunque un dato verificato adesso.
 */
function wmwp_tracks_copy_commit(): void {
	$pending = wmwp_tracks_copy_pending();
	if ( null !== $pending ) {
		update_option( WMWP_TRACKS_COPY_OPTION, $pending, false );
		$counts = get_option( WMWP_TRACKS_COUNTS_OPTION, null );
		$counts = is_array( $counts ) ? $counts : wmwp_tracks_counts_build( $pending, (array) apply_filters( 'wmwp_tracks_count_rules', [] ) );
		update_option( WMWP_TRACKS_COUNTS_OPTION, [ 'accepted_at' => time() ] + $counts, false );
	}
}

/**
 * Conteggi di una copia con la data di accettazione dei conteggi salvati, se c'è: un ricalcolo (copia scritta dal
 * comando `load`, regole del tema cambiate) non è un'accettazione.
 *
 * @param list<array<string, mixed>> $copy Copia delle tracce.
 * @return array<string, mixed>
 */
function wmwp_tracks_counts_keep_date( array $copy ): array {
	$saved  = get_option( WMWP_TRACKS_COUNTS_OPTION, null );
	$counts = wmwp_tracks_counts_build( $copy, (array) apply_filters( 'wmwp_tracks_count_rules', [] ) );
	return is_array( $saved ) && isset( $saved['accepted_at'] ) ? [ 'accepted_at' => (int) $saved['accepted_at'] ] + $counts : $counts;
}

/**
 * Conteggi riscritti a ogni scrittura della copia (oc:9005), da qualunque parte arrivi: il rebuild, il comando
 * `wp wmwp tracks-copy load`, un test. Così i numeri delle pagine non restano indietro rispetto alla copia.
 *
 * @param mixed $copy Copia appena scritta.
 */
function wmwp_tracks_counts_store( $copy ): void {
	if ( is_array( $copy ) ) {
		update_option( WMWP_TRACKS_COUNTS_OPTION, wmwp_tracks_counts_keep_date( $copy ), false );
	}
}

/**
 * Conteggi ricalcolati dalla copia salvata, con la stessa data di accettazione: per un tema che cambia le sue regole
 * (filter `wmwp_tracks_count_rules`) senza aspettare la copia successiva. Senza copia non fa niente.
 */
function wmwp_tracks_counts_refresh(): void {
	$copy = wmwp_tracks_copy();
	if ( null !== $copy ) {
		update_option( WMWP_TRACKS_COUNTS_OPTION, wmwp_tracks_counts_keep_date( $copy ), false );
	}
}
add_action( 'add_option_' . WMWP_TRACKS_COPY_OPTION, fn( $option, $value ) => wmwp_tracks_counts_store( $value ), 10, 2 );
add_action( 'update_option_' . WMWP_TRACKS_COPY_OPTION, fn( $old, $value ) => wmwp_tracks_counts_store( $value ), 10, 2 );

/**
 * Conteggi di una copia (oc:9005): tracce in tutto, per termine di ogni famiglia di `terms`, per attività
 * (`taxonomyActivities`, identifier o termini con `identifier`), per layer e per gruppo di ogni regola del tema, con i
 * nomi dei termini per lingua (`names`), le icone del set dello shard (`icons`, da `taxonomyIcons`) e i km per termine
 * e per attività (`distances`, somma di `distance`: una traccia senza lunghezza non aggiunge niente, e un termine senza
 * km non ha la voce), le tracce di ogni layer per termine (`layer_terms`, per esempio i sentieri di un'area) e gli stessi
 * conteggi di termini, attività e km per tipo di percorso (`by_kind`, dalla famiglia di wmwp_track_kind_taxonomy()):
 * la pagina d'elenco di un tipo mostra solo i suoi percorsi, e un numero che porta lì conta solo quelli. Una
 * regola mette una traccia in un gruppo solo (o in nessuno, con null): così un semaforo che guarda due famiglie non
 * conta due volte la stessa traccia.
 *
 * @param list<array<string, mixed>>             $copy  Copia delle tracce.
 * @param array<string, callable(array): ?string> $rules Regole del tema (filter `wmwp_tracks_count_rules`).
 * @return array{total: int, terms: array<string, array<string, int>>, activities: array<string, int>, layers: array<int, int>, groups: array<string, array<string, int>>, names: array<string, array<string, array<string, string>>>, icons: array<string, string>, distances: array{terms: array<string, array<string, float>>, activities: array<string, float>}, layer_terms: array<int, array<string, array<string, int>>>, by_kind: array<string, array{terms: array, activities: array, distances: array}>}
 */
function wmwp_tracks_counts_build( array $copy, array $rules ): array {
	$counts     = [
		'total'       => 0,
		'terms'       => [],
		'activities'  => [],
		'layers'      => [],
		'groups'      => array_fill_keys( array_map( 'strval', array_keys( $rules ) ), [] ),
		'names'       => [],
		'icons'       => [],
		'distances'   => [ 'terms' => [], 'activities' => [] ],
		'layer_terms' => [],
		'by_kind'     => [],
	];
	$identifier = fn( $term ): string => is_array( $term ) ? (string) ( $term['identifier'] ?? '' ) : ( is_scalar( $term ) ? (string) $term : '' );
	$kind_family = wmwp_track_kind_taxonomy();
	foreach ( $copy as $track ) {
		if ( ! is_array( $track ) ) {
			continue;
		}
		++$counts['total'];
		$km = is_numeric( $track['distance'] ?? null ) ? max( 0.0, (float) $track['distance'] ) : 0.0;
		// Tipo di percorso della traccia (il primo termine della famiglia del tipo), '' se il tema non la dichiara
		$kind = '' !== $kind_family ? $identifier( ( (array) ( $track['terms'][ $kind_family ] ?? [] ) )[0] ?? '' ) : '';
		foreach ( (array) ( $track['terms'] ?? [] ) as $family => $terms ) {
			foreach ( array_unique( array_filter( array_map( $identifier, (array) $terms ), 'strlen' ) ) as $id ) {
				$counts['terms'][ (string) $family ][ $id ] = ( $counts['terms'][ (string) $family ][ $id ] ?? 0 ) + 1;
				if ( $km > 0 ) {
					$counts['distances']['terms'][ (string) $family ][ $id ] = ( $counts['distances']['terms'][ (string) $family ][ $id ] ?? 0.0 ) + $km;
				}
				if ( '' !== $kind ) {
					$counts['by_kind'][ $kind ]['terms'][ (string) $family ][ $id ] = ( $counts['by_kind'][ $kind ]['terms'][ (string) $family ][ $id ] ?? 0 ) + 1;
					if ( $km > 0 ) {
						$counts['by_kind'][ $kind ]['distances']['terms'][ (string) $family ][ $id ] = ( $counts['by_kind'][ $kind ]['distances']['terms'][ (string) $family ][ $id ] ?? 0.0 ) + $km;
					}
				}
			}
			// Nomi dei termini per lingua: una pagina che mostra i conteggi non legge la copia per sapere come si chiamano
			foreach ( (array) $terms as $term ) {
				if ( is_array( $term ) && '' !== $identifier( $term ) && is_array( $term['name'] ?? null ) ) {
					$counts['names'][ (string) $family ][ $identifier( $term ) ] ??= $term['name'];
				}
			}
		}
		// Icone del set dello shard per identifier (taxonomyIcons: attività e altri termini)
		foreach ( (array) ( $track['taxonomyIcons'] ?? [] ) as $id => $icon ) {
			if ( is_array( $icon ) && '' !== (string) ( $icon['icon_name'] ?? '' ) ) {
				$counts['icons'][ (string) $id ] ??= (string) $icon['icon_name'];
			}
		}
		foreach ( array_unique( array_filter( array_map( $identifier, (array) ( $track['taxonomyActivities'] ?? [] ) ), 'strlen' ) ) as $id ) {
			$counts['activities'][ $id ] = ( $counts['activities'][ $id ] ?? 0 ) + 1;
			if ( $km > 0 ) {
				$counts['distances']['activities'][ $id ] = ( $counts['distances']['activities'][ $id ] ?? 0.0 ) + $km;
			}
			if ( '' !== $kind ) {
				$counts['by_kind'][ $kind ]['activities'][ $id ] = ( $counts['by_kind'][ $kind ]['activities'][ $id ] ?? 0 ) + 1;
				if ( $km > 0 ) {
					$counts['by_kind'][ $kind ]['distances']['activities'][ $id ] = ( $counts['by_kind'][ $kind ]['distances']['activities'][ $id ] ?? 0.0 ) + $km;
				}
			}
		}
		$track_layers = array_unique( array_map( 'intval', (array) ( $track['layers'] ?? [] ) ) );
		foreach ( $track_layers as $layer ) {
			$counts['layers'][ $layer ] = ( $counts['layers'][ $layer ] ?? 0 ) + 1;
			foreach ( (array) ( $track['terms'] ?? [] ) as $family => $terms ) {
				foreach ( array_unique( array_filter( array_map( $identifier, (array) $terms ), 'strlen' ) ) as $id ) {
					$counts['layer_terms'][ $layer ][ (string) $family ][ $id ] = ( $counts['layer_terms'][ $layer ][ (string) $family ][ $id ] ?? 0 ) + 1;
				}
			}
		}
		foreach ( $rules as $rule_id => $rule ) {
			$group = is_callable( $rule ) ? $rule( $track ) : null;
			if ( is_string( $group ) && '' !== $group ) {
				$counts['groups'][ (string) $rule_id ][ $group ] = ( $counts['groups'][ (string) $rule_id ][ $group ] ?? 0 ) + 1;
			}
		}
	}
	return $counts;
}

/**
 * Conteggi dell'ultima copia accettata (forma di wmwp_tracks_counts_build(), con `accepted_at` quando la copia è
 * passata da un commit), null se la copia non c'è ancora: «nessun dato», mai zero.
 *
 * @return array<string, mixed>|null
 */
function wmwp_tracks_counts(): ?array {
	// Per la cache delle pagine conta la copia, non i conteggi: dentro hanno la data dell'ultimo giro (oc:9252)
	wmwp_page_cache_depends_on_option( WMWP_TRACKS_COPY_OPTION );
	// Prima l'option piccola: la copia (più di 1 MB) si legge solo se i conteggi mancano o non hanno una regola che il
	// tema dichiara adesso (tema aggiornato dopo l'ultima copia)
	$counts = get_option( WMWP_TRACKS_COUNTS_OPTION, null );
	$rules  = array_map( 'strval', array_keys( (array) apply_filters( 'wmwp_tracks_count_rules', [] ) ) );
	if ( is_array( $counts ) && ! array_diff( $rules, array_map( 'strval', array_keys( (array) ( $counts['groups'] ?? [] ) ) ) ) ) {
		return $counts;
	}
	$copy = wmwp_tracks_copy();
	if ( null === $copy ) {
		return null;
	}
	// Copia salvata da una versione senza conteggi, o regola nuova: si calcolano una volta, senza aspettare il rebuild
	// orario, con la data dell'ultima accettazione se c'è
	wmwp_tracks_counts_refresh();
	$counts = get_option( WMWP_TRACKS_COUNTS_OPTION, null );
	return is_array( $counts ) ? $counts : null;
}
// Copia cancellata (WordPress azzerato, comando refresh): i conteggi vanno con lei
add_action( 'delete_option_' . WMWP_TRACKS_COPY_OPTION, fn() => delete_option( WMWP_TRACKS_COUNTS_OPTION ) );

/**
 * Copia salvata, null se non c'è ancora (WordPress nuovo, prima del primo rebuild).
 *
 * @return list<array<string, mixed>>|null
 */
function wmwp_tracks_copy( bool $flush = false ): ?array {
	// Una lettura per richiesta (la copia pesa più di 1 MB serializzata): i dettagli dei POI chiedono il layer di ogni
	// percorso vicino. Si rinnova quando l'option cambia (hook sotto)
	static $memo = false;
	if ( $flush ) {
		$memo = false;
		return null;
	}
	if ( false === $memo ) {
		$copy = get_option( WMWP_TRACKS_COPY_OPTION, null );
		$memo = is_array( $copy ) ? $copy : null;
	}
	return $memo;
}
foreach ( [ 'add_option_', 'update_option_', 'delete_option_' ] as $wmwp_tracks_hook ) {
	add_action( $wmwp_tracks_hook . WMWP_TRACKS_COPY_OPTION, fn() => wmwp_tracks_copy( true ) );
}

/**
 * Layer, fra quelli ammessi, con più tracce che hanno il termine `$term` nella famiglia `$family` (es. il layer
 * «Sentieri» per `route-type-trail`): così un tema passa da un termine a un layer senza scrivere id, che cambiano fra
 * ambienti. A pari numero vince il primo degli ammessi. Null senza copia, senza layer ammessi o senza tracce.
 *
 * @param array<int, int|string> $allowed Id dei layer fra cui scegliere (es. le opzioni di `MAP.filters.layers`).
 */
function wmwp_tracks_layer_for_term( string $family, string $term, array $allowed ): ?int {
	$copy    = wmwp_tracks_copy();
	$allowed = array_values( array_map( 'intval', $allowed ) );
	if ( null === $copy || ! $allowed ) {
		return null;
	}
	$counts = array_fill_keys( $allowed, 0 );
	foreach ( $copy as $track ) {
		$identifiers = array_column( (array) ( $track['terms'][ $family ] ?? [] ), 'identifier' );
		if ( ! in_array( $term, $identifiers, true ) ) {
			continue;
		}
		foreach ( (array) ( $track['layers'] ?? [] ) as $layer ) {
			if ( isset( $counts[ (int) $layer ] ) ) {
				++$counts[ (int) $layer ];
			}
		}
	}
	$best = null;
	foreach ( $allowed as $layer ) {
		if ( $counts[ $layer ] > 0 && ( null === $best || $counts[ $layer ] > $counts[ $best ] ) ) {
			$best = $layer;
		}
	}
	return $best;
}
