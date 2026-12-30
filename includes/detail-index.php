<?php
/**
 * Pagine di dettaglio di tracce e POI (oc:8969): slug e indice.
 *
 * Le pagine non sono post: un indirizzo `/<base>/<slug>/` si risolve con un indice `percorso → elemento` per lingua,
 * costruito dalla lista delle tracce dell'API Elasticsearch e da `pois.geojson` dello shard. Lo slug viene dal nome
 * (`sanitize_title`), così al backend non serve niente; fra i doppioni nella stessa base e lingua chi ha già il percorso
 * lo tiene e gli altri prendono `-2`, `-3`… in ordine di chiave (`includes/detail-history.php`, oc:8983).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Nome nella lingua richiesta, con ripiego sull'italiano e poi sulla prima lingua non vuota (wmwp_text(), oc:9000).
 * Spazi e tabulazioni ai lati non contano: nell'API ci sono nomi con il tab in coda e traduzioni fatte solo di spazi.
 *
 * @param array<string, mixed>|string|null $names Nomi per lingua, o un nome solo.
 */
function wmwp_detail_text( $names, string $lang ): string {
	// Il nome fa lo slug e l'indirizzo stabile (oc:8983): una lingua con una lista si salta, come prima di oc:9000,
	// invece di unirla come fa wmwp_text()
	return wmwp_text( is_array( $names ) ? array_filter( $names, 'is_scalar' ) : $names, $lang )['text'];
}

/**
 * Percorso `<base>/<slug>` della richiesta in forma canonica: minuscolo, senza barre ai lati, con i caratteri non ASCII
 * codificati come li codificano il browser e sanitize_title() (`’` → `%e2%80%99`, oc:9018): un indirizzo vecchio con il
 * carattere vero e lo stesso indirizzo codificato sono lo stesso percorso.
 */
function wmwp_detail_normalize_path( string $path ): string {
	$path = (string) preg_replace_callback( '/[^\x00-\x7F]+/', fn( array $match ): string => rawurlencode( $match[0] ), $path );
	return trim( strtolower( $path ), '/' );
}

/**
 * Base e slug di un percorso `<base>/<slug>` (la base può avere più segmenti, lo slug è l'ultimo).
 *
 * @return array{0: string, 1: string}
 */
function wmwp_detail_split_path( string $path ): array {
	$cut = strrpos( $path, '/' );
	return false === $cut ? [ '', $path ] : [ substr( $path, 0, $cut ), substr( $path, $cut + 1 ) ];
}

/** Slug dal nome; se il nome non ha niente da tenere (solo punteggiatura o simboli) lo slug è l'id. */
function wmwp_detail_slug( string $name, int $id ): string {
	$slug = sanitize_title( $name );
	return '' !== $slug ? $slug : (string) $id;
}

/**
 * Chiave stabile di un elemento, che non cambia quando lo shard rinumera gli id (reset, reimport): di base
 * `out_source_feature_id`, l'id della fonte da cui lo shard ha importato l'elemento; '' se non c'è. Un tema la cambia
 * con il filtro `wmwp_detail_source` (`$source`, `$type`, `$props`), chiamato su tre forme dei dati: le proprietà del
 * dettaglio, quelle di `pois.geojson` e il `_source` dell'indice Elasticsearch delle tracce.
 *
 * @param string               $type  `track` o `poi`.
 * @param array<string, mixed> $props Proprietà dell'elemento.
 */
function wmwp_detail_source( string $type, array $props ): string {
	$source = isset( $props['out_source_feature_id'] ) && is_scalar( $props['out_source_feature_id'] ) ? trim( (string) $props['out_source_feature_id'] ) : '';
	$source = apply_filters( 'wmwp_detail_source', $source, $type, $props );
	return is_scalar( $source ) ? trim( (string) $source ) : '';
}

/**
 * Lingue dei dettagli: quelle attive di WPML, o la lingua del sito.
 *
 * @return list<string>
 */
function wmwp_detail_languages(): array {
	$active = apply_filters( 'wpml_active_languages', null, [ 'skip_missing' => 0 ] );
	if ( is_array( $active ) && $active ) {
		return array_values( array_map( 'strval', array_keys( $active ) ) );
	}
	return [ substr( (string) get_locale(), 0, 2 ) ];
}

/**
 * Codice di una lingua dei dettagli, anche da due lettere: «en» → «en-us» quando WPML ha l'inglese con la regione. Le
 * pagine passano spesso la lingua in due lettere (wmwp_current_lang()), WPML vuole il suo codice per trovare la pagina
 * tradotta e il suo prefisso (oc:9120). `$lang` com'è se nessuna lingua corrisponde.
 */
function wmwp_detail_language_code( string $lang ): string {
	$languages = wmwp_detail_languages();
	if ( in_array( $lang, $languages, true ) ) {
		return $lang;
	}
	foreach ( $languages as $code ) {
		if ( strtolower( substr( $code, 0, 2 ) ) === strtolower( substr( $lang, 0, 2 ) ) ) {
			return $code;
		}
	}
	return $lang;
}

/**
 * Indice dei dettagli.
 *
 * I percorsi si assegnano per lingua in tre passate, con gli elementi in ordine di chiave (wmwp_detail_key_compare(),
 * poi tipo e id), così il risultato non dipende dall'ordine in cui arrivano dall'API (oc:8983):
 * 1. ogni elemento tiene il percorso che lo storico segna come suo attuale, se la base e lo slug del nome sono ancora
 *    quelli da cui è nato;
 * 2. gli altri prendono `<base>/<slug>`, se è libero;
 * 3. i rimasti prendono il primo `<base>/<slug>-<n>` libero, con `n` da 2.
 * «Libero» vuol dire non assegnato in questo giro e non dato nello storico a un altro elemento che c'è ancora: un
 * percorso resta dell'elemento a cui è stato dato finché quell'elemento esiste.
 *
 * @param list<array{type: string, id: int, names: mixed, kind: ?array, source?: ?string}> $items Elementi: tipo
 *        (`track` o `poi`), id, nomi per lingua, nomi per lingua del loro tipo (per le tracce la famiglia di
 *        `wmwp_track_kind_taxonomy()`, per i POI `poi-type`; null se non ce l'hanno) e chiave stabile
 *        (`wmwp_detail_source()`, se c'è).
 * @param callable                                                     $base  function( string $type, ?array $kind, string $lang ): string
 * @param list<string>|null                                            $langs Lingue; null = wmwp_detail_languages().
 * @param array<string, array<string, array{type: string, key: string, base: string, root: string, suffix: int, current: bool}>> $history
 *        Storico dei percorsi, lingua → percorso → riga (wmwp_detail_history_load()); vuoto = nessuno storico.
 * @param list<array{lang: string, path: string, type: string, id: int, key: string, base: string, root: string, suffix: int}>|null $assignments
 *        In uscita, un elemento per percorso assegnato (`suffix` 0 = senza suffisso): serve ad aggiornare lo storico.
 * @return array{langs: list<string>, paths: array<string, array<string, array{0: string, 1: int}>>, urls: array<string, array<int, array<string, string>>>, items: array<string, array<int, array{names: mixed, source: ?string}>>, suffixes?: array<string, array<int, array<string, int>>>, counts: array<string, int>, count: int}
 */
function wmwp_detail_build_index( array $items, callable $base, ?array $langs = null, array $history = [], ?array &$assignments = null ): array {
	$langs       = null === $langs ? wmwp_detail_languages() : array_values( $langs );
	$assignments = [];
	// `suffixes` c'è sempre, anche vuoto: dice che l'indice è della 0.3.0 (wmwp_detail_slug_matches())
	$index = [
		'langs'    => $langs,
		'paths'    => [],
		'urls'     => [],
		'items'    => [],
		'suffixes' => [],
		'count'    => 0,
	];
	// Una chiave della fonte ripetuta (due elementi con lo stesso nid) resta all'id più basso: gli altri elementi sono
	// riconosciuti dall'id, altrimenti i due si contenderebbero lo stesso proprietario e i percorsi si scambierebbero
	$owners = [];
	foreach ( $items as $item ) {
		$source = trim( (string) ( $item['source'] ?? '' ) );
		$slot   = (string) $item['type'] . '|' . $source;
		if ( '' !== $source && ( ! isset( $owners[ $slot ] ) || (int) $item['id'] < $owners[ $slot ] ) ) {
			$owners[ $slot ] = (int) $item['id'];
		}
	}
	$source_of = function ( array $item ) use ( $owners ): ?string {
		$source = trim( (string) ( $item['source'] ?? '' ) );
		return '' !== $source && ( $owners[ (string) $item['type'] . '|' . $source ] ?? null ) === (int) $item['id'] ? $source : null;
	};
	// Nomi e chiave stabile: il dettaglio di un POI non ha il nome, e per controllare che l'id porti ancora allo stesso
	// elemento serve un dato che non cambia con il reset degli id
	foreach ( $items as $item ) {
		$index['items'][ (string) $item['type'] ][ (int) $item['id'] ] = [
			'names'  => $item['names'] ?? null,
			'source' => $source_of( $item ),
		];
	}

	// Elementi in ordine di chiave, poi tipo e id: l'ordine totale rende le passate uguali a ogni giro
	$entries = [];
	$present = [];
	foreach ( $items as $item ) {
		$type      = (string) $item['type'];
		$id        = (int) $item['id'];
		$key       = wmwp_detail_item_key( $source_of( $item ), $id );
		$entries[] = [
			'type'  => $type,
			'id'    => $id,
			'key'   => $key,
			'owner' => $type . '|' . $key,
			'names' => $item['names'] ?? null,
			'kind'  => isset( $item['kind'] ) && is_array( $item['kind'] ) ? $item['kind'] : null,
		];
		$present[ $type . '|' . $key ] = true;
	}
	usort(
		$entries,
		function ( array $a, array $b ): int {
			return wmwp_detail_key_compare( $a['key'], $b['key'] ) ?: strcmp( $a['type'], $b['type'] ) ?: $a['id'] <=> $b['id'];
		}
	);

	foreach ( $langs as $lang ) {
		$rows = (array) ( $history[ $lang ] ?? [] );
		// Percorso attuale di ogni elemento secondo lo storico
		$current = [];
		foreach ( $rows as $path => $row ) {
			if ( ! empty( $row['current'] ) ) {
				$current[ $row['type'] . '|' . $row['key'] ] = [ (string) $path, $row ];
			}
		}
		// Un percorso dato nello storico a un altro elemento che c'è ancora non si può prendere
		$taken = function ( string $path, string $owner ) use ( $rows, $present ): bool {
			$row = $rows[ $path ] ?? null;
			if ( null === $row ) {
				return false;
			}
			$holder = $row['type'] . '|' . $row['key'];
			return $holder !== $owner && isset( $present[ $holder ] );
		};

		$planned  = [];
		$assigned = [];
		$result   = [];
		foreach ( $entries as $n => $entry ) {
			$planned[ $n ] = [
				$base( $entry['type'], $entry['kind'], $lang ),
				wmwp_detail_slug( wmwp_detail_text( $entry['names'], $lang ), $entry['id'] ),
			];
		}
		// 1. Il percorso attuale dello storico, se nasce ancora dalla stessa base e dallo stesso slug
		foreach ( $entries as $n => $entry ) {
			if ( ! isset( $current[ $entry['owner'] ] ) ) {
				continue;
			}
			[ $path, $row ] = $current[ $entry['owner'] ];
			[ $b, $r ]      = $planned[ $n ];
			$suffix         = (int) $row['suffix'];
			if ( (string) $row['base'] === $b && (string) $row['root'] === $r && $path === $b . '/' . $r . ( $suffix > 0 ? '-' . $suffix : '' ) && ! isset( $assigned[ $path ] ) ) {
				$assigned[ $path ] = true;
				$result[ $n ]      = [ $path, $suffix ];
			}
		}
		// 2. Lo slug senza suffisso, se è libero
		foreach ( $entries as $n => $entry ) {
			[ $b, $r ] = $planned[ $n ];
			$path      = $b . '/' . $r;
			if ( ! isset( $result[ $n ] ) && ! isset( $assigned[ $path ] ) && ! $taken( $path, $entry['owner'] ) ) {
				$assigned[ $path ] = true;
				$result[ $n ]      = [ $path, 0 ];
			}
		}
		// 3. Il primo suffisso libero da 2: un percorso porta sempre a un elemento solo, anche se un altro elemento si
		// chiama «Foo 2»
		foreach ( $entries as $n => $entry ) {
			if ( isset( $result[ $n ] ) ) {
				continue;
			}
			[ $b, $r ] = $planned[ $n ];
			$suffix    = 2;
			while ( isset( $assigned[ $b . '/' . $r . '-' . $suffix ] ) || $taken( $b . '/' . $r . '-' . $suffix, $entry['owner'] ) ) {
				++$suffix;
			}
			$path              = $b . '/' . $r . '-' . $suffix;
			$assigned[ $path ] = true;
			$result[ $n ]      = [ $path, $suffix ];
		}

		ksort( $result );
		foreach ( $result as $n => [ $path, $suffix ] ) {
			$entry = $entries[ $n ];
			$index['paths'][ $lang ][ $path ]                         = [ $entry['type'], $entry['id'] ];
			$index['urls'][ $entry['type'] ][ $entry['id'] ][ $lang ] = $path;
			// Il suffisso dato all'elemento, solo se c'è: wmwp_detail_slug_matches() accetta quello e nessun altro
			if ( $suffix > 0 ) {
				$index['suffixes'][ $entry['type'] ][ $entry['id'] ][ $lang ] = $suffix;
			}
			$assignments[] = [
				'lang'   => $lang,
				'path'   => $path,
				'type'   => $entry['type'],
				'id'     => $entry['id'],
				'key'    => $entry['key'],
				'base'   => $planned[ $n ][0],
				'root'   => $planned[ $n ][1],
				'suffix' => $suffix,
			];
		}
	}

	$index['counts'] = [
		'track' => count( $index['urls']['track'] ?? [] ),
		'poi'   => count( $index['urls']['poi'] ?? [] ),
	];
	$index['count']  = array_sum( $index['counts'] );

	return $index;
}

const WMWP_DETAIL_INDEX_KEY  = 'wmwp_detail_index';
const WMWP_DETAIL_INDEX_LAST = 'wmwp_detail_index_last';
const WMWP_DETAIL_INDEX_LOCK = 'wmwp_detail_index_lock';
const WMWP_DETAIL_REBUILT_AT = 'wmwp_detail_index_rebuilt_at';
// Una ricostruzione forzata (indirizzo non trovato, nome che non torna) al massimo ogni 5 minuti: i bot che
// chiedono slug inventati non devono scaricare la lista ogni volta
const WMWP_DETAIL_REBUILD_INTERVAL = 300;
// Altre opzioni dell'indice: le basi in uso (piccola, caricata sempre, per le regole di rewrite) e gli scarti di fila
const WMWP_DETAIL_BASES_OPTION   = 'wmwp_detail_bases';
const WMWP_DETAIL_REJECTS_OPTION = 'wmwp_detail_index_rejects';
// Durata dell'indice in cache e del blocco di una ricostruzione in corso, in secondi. L'indice lo rifà ogni ora un
// evento cron (WMWP_DETAIL_CRON_HOOK), prima che scada: di solito la ricostruzione non la paga un visitatore
const WMWP_DETAIL_INDEX_TTL = 2 * HOUR_IN_SECONDS;
const WMWP_DETAIL_CRON_HOOK = 'wmwp_detail_refresh_index';
const WMWP_DETAIL_LOCK_TTL  = 60;
// Un tipo che cala sotto questa frazione dell'indice precedente è una lista a metà: si scarta, al massimo per
// WMWP_DETAIL_MAX_REJECTS volte di fila; alla volta dopo il calo si accetta
const WMWP_DETAIL_REJECT_RATIO = 0.5;
const WMWP_DETAIL_MAX_REJECTS  = 2;
// Durata del JSON di un dettaglio in cache (serve alla richiesta condizionale e al ripiego con la fonte giù, oc:8990):
// ogni JSON con la geometria pesa decine di KB in wp_options
const WMWP_DETAIL_JSON_TTL = 6 * HOUR_IN_SECONDS;
// Pagina «non disponibile» (503): fra quanti secondi riprovare
const WMWP_DETAIL_RETRY_AFTER = 120;
// Timeout delle richieste: il dettaglio di un elemento e le due liste dell'indice
const WMWP_DETAIL_TIMEOUT      = 5;
const WMWP_DETAIL_LIST_TIMEOUT = 10;
// Indirizzi vecchi (oc:9018): elementi già passati (`<tipo>:<chiave>`), e quanti dettagli dei percorsi si leggono al più
// in un giro per prenderne l'indirizzo vecchio
const WMWP_DETAIL_LEGACY_OPTION  = 'wmwp_detail_legacy_done';
const WMWP_DETAIL_LEGACY_BATCH   = 100;
const WMWP_DETAIL_LEGACY_SECONDS = 60;
// Un dettaglio che non si legge (shard che non risponde), o senza indirizzo vecchio, si riprova dopo questo tempo:
// intanto il giro passa agli altri
const WMWP_DETAIL_LEGACY_FAILED_OPTION = 'wmwp_detail_legacy_failed';
const WMWP_DETAIL_LEGACY_RETRY         = 6 * HOUR_IN_SECONDS;
// Un percorso letto senza errori ma senza indirizzo vecchio si riprova al più queste volte (la prima lettura può venire
// da una copia di prima che lo shard lo scrivesse), poi è passato: è un percorso nuovo, senza indirizzo su Drupal
const WMWP_DETAIL_LEGACY_EMPTY_TRIES = 3;

/**
 * Programma la ricostruzione dell'indice (che riscrive anche la copia dei POI) il prima possibile: subito, o alla fine
 * dell'attesa fra due ricostruzioni (WMWP_DETAIL_REBUILD_INTERVAL), perché un evento girato prima la salterebbe. Una
 * volta sola, anche con molte richieste.
 */
function wmwp_detail_schedule_rebuild(): void {
	$when = max( time(), (int) get_option( WMWP_DETAIL_REBUILT_AT, 0 ) + WMWP_DETAIL_REBUILD_INTERVAL );
	$next = wp_next_scheduled( WMWP_DETAIL_CRON_HOOK );
	if ( false === $next || $next > $when + MINUTE_IN_SECONDS ) {
		wp_schedule_single_event( $when, WMWP_DETAIL_CRON_HOOK );
	}
}

/**
 * JSON di una risposta dello shard (all'indirizzo del server, wmwp_server_url()), o null.
 *
 * @return array<mixed>|null
 */
function wmwp_detail_get_json( string $url, int $timeout ) {
	return wmwp_http_json( wmwp_server_url( $url ), $timeout )['data'];
}

// Copia di `pois.geojson` (oc:9128): indirizzo, validatori e il file compresso (sul dev 5,3 MB), per la richiesta
// condizionale del giro dopo. Non in autoload: la legge solo il giro delle tracce
const WMWP_DETAIL_POIS_COPY_OPTION = 'wmwp_detail_pois_copy_v1';

/**
 * Indirizzo di `pois.geojson`: sul bucket dello shard; uno shard senza `aws_api` lo dà dalla sua API, come prima della
 * 0.12.0, così il giro delle tracce non si ferma. '' senza shard o senza app.
 */
function wmwp_detail_pois_url(): string {
	$urls = wmwp_configured_api_urls();
	$app  = (int) get_option( WMWP_OPTION_APP_ID, 0 );
	if ( $app <= 0 ) {
		return '';
	}
	if ( '' !== $urls['aws_api'] ) {
		return $urls['aws_api'] . '/' . $app . '/pois.geojson';
	}
	return '' !== $urls['origin'] ? $urls['origin'] . '/api/v2/app/' . $app . '/pois.geojson' : '';
}

/**
 * `pois.geojson` (wmwp_detail_pois_url()), con la richiesta condizionale (oc:9128): con il 304 la copia, con il 200 il
 * file nuovo, che diventa la copia. Null se il file non risponde, non è una FeatureCollection, o il 304 arriva senza
 * una copia da usare: l'indice allora non si ricostruisce. Regge la doppia codifica, come wmwp_http_json(). Ha il suo
 * timeout, come la lista delle tracce, anche quando la ricostruzione la fa una pagina: non dipende dal tempo dell'host
 * nella pagina e non lo segna giù (wmwp_conditional_get(), review interna di oc:9128).
 *
 * @return array<string, mixed>|null
 */
function wmwp_detail_pois(): ?array {
	$url = wmwp_detail_pois_url();
	if ( '' === $url ) {
		return null;
	}
	$copy   = get_option( WMWP_DETAIL_POIS_COPY_OPTION, null );
	$copy   = is_array( $copy ) && $url === ( $copy['url'] ?? '' ) ? $copy : null;
	$result = wmwp_conditional_get( $url, $copy, WMWP_DETAIL_LIST_TIMEOUT );
	if ( 304 === $result['code'] ) {
		// Una copia rovinata (non base64) vale come assente
		$packed = null !== $copy ? base64_decode( (string) ( $copy['body'] ?? '' ), true ) : false;
		$body   = false !== $packed && '' !== $packed ? gzuncompress( $packed ) : false;
		$pois = false !== $body ? wmwp_detail_pois_decode( $body ) : null;
		if ( null === $pois ) {
			error_log( 'WP Package: pois.geojson non modificato (304) ma senza una copia leggibile, ' . $url );
		}
		return $pois;
	}
	$pois = 200 === $result['code'] ? wmwp_detail_pois_decode( $result['body'] ) : null;
	if ( null === $pois ) {
		error_log( 'WP Package: pois.geojson non disponibile da ' . $url . ' (' . wmwp_live_error_text( $result ) . ')' );
		return null;
	}
	$packed = gzcompress( $result['body'] );
	if ( false !== $packed ) {
		update_option(
			WMWP_DETAIL_POIS_COPY_OPTION,
			[
				'url'           => $url,
				'etag'          => $result['etag'],
				'last_modified' => $result['last_modified'],
				'body'          => base64_encode( $packed ),
			],
			false
		);
	}
	return $pois;
}

/**
 * FeatureCollection da un `pois.geojson`, anche se arriva come stringa JSON dentro un JSON; null altrimenti.
 *
 * @return array<string, mixed>|null
 */
function wmwp_detail_pois_decode( string $body ): ?array {
	$data = json_decode( $body, true );
	if ( is_string( $data ) ) {
		$data = json_decode( $data, true );
	}
	return is_array( $data ) && is_array( $data['features'] ?? null ) ? $data : null;
}

/**
 * Elementi dei dettagli dallo shard: le tracce dalla lista Elasticsearch della ricerca, i POI da `pois.geojson`
 * (wmwp_detail_pois()). Null se una delle due letture fallisce: un elenco a metà non deve diventare
 * l'indice.
 *
 * @return list<array{type: string, id: int, names: mixed, kind: ?array}>|null
 */
function wmwp_detail_fetch_items(): ?array {
	$elastic = wmwp_elastic_url();
	if ( '' === $elastic || '' === wmwp_detail_pois_url() ) {
		return null;
	}

	wmwp_poi_search_pending( null, true );
	wmwp_tracks_copy_pending( null, true );
	$tracks = wmwp_detail_get_json( add_query_arg( 'app', wmwp_app_param(), $elastic ), WMWP_DETAIL_LIST_TIMEOUT );
	$pois   = wmwp_detail_pois();
	// Una risposta di Elasticsearch scaduta o con shard falliti è parziale anche se lo stato è 200
	if ( null === $tracks || null === $pois || ! empty( $tracks['timed_out'] ) || (int) ( $tracks['_shards']['failed'] ?? 0 ) > 0 ) {
		return null;
	}

	// Copia per la ricerca dei POI (oc:9000): dallo stesso download, scritta solo se l'indice viene accettato
	wmwp_poi_search_pending( (array) ( $pois['features'] ?? [] ) );
	$items  = [];
	$family = wmwp_track_kind_taxonomy();
	$hits   = $tracks['hits'] ?? [];
	if ( isset( $hits['hits'] ) && is_array( $hits['hits'] ) ) {
		$hits = $hits['hits'];
	}
	// Copia delle tracce per le griglie (oc:9003): stesso download, stessa regola di scrittura dei POI
	wmwp_tracks_copy_pending( (array) $hits );
	foreach ( (array) $hits as $hit ) {
		$hit  = isset( $hit['_source'] ) && is_array( $hit['_source'] ) ? $hit['_source'] : $hit;
		$id   = (int) ( $hit['id'] ?? 0 );
		$kind = '' !== $family ? ( $hit['terms'][ $family ][0]['name'] ?? null ) : null;
		if ( $id > 0 ) {
			$source  = wmwp_detail_source( 'track', (array) $hit );
			$items[] = [
				'type'   => 'track',
				'id'     => $id,
				'names'  => $hit['name'] ?? null,
				'kind'   => is_array( $kind ) ? $kind : null,
				'source' => '' !== $source ? $source : null,
			];
		}
	}
	foreach ( (array) ( $pois['features'] ?? [] ) as $feature ) {
		$props = (array) ( $feature['properties'] ?? [] );
		$id    = (int) ( $props['id'] ?? 0 );
		$kind  = $props['taxonomies']['poi-type'][0]['name'] ?? null;
		if ( $id > 0 ) {
			$source  = wmwp_detail_source( 'poi', $props );
			$items[] = [
				'type'   => 'poi',
				'id'     => $id,
				'names'  => $props['name'] ?? null,
				'kind'   => is_array( $kind ) ? $kind : null,
				'source' => '' !== $source ? $source : null,
				// Indirizzi vecchi dalle proprietà di pois.geojson (oc:9018); per i percorsi servono quelle del dettaglio
				'legacy' => wmwp_detail_legacy_paths_for( 'poi', $props ),
			];
		}
	}

	/**
	 * Elementi dei dettagli prima della costruzione dell'indice: un tema può toglierne o cambiarne il tipo.
	 *
	 * @param list<array{type: string, id: int, names: mixed, kind: ?array}> $items
	 */
	return (array) apply_filters( 'wmwp_detail_items', $items );
}

/**
 * Indirizzi vecchi di un elemento (es. quelli del sito di prima), dal tema con il filtro `wmwp_detail_legacy_paths`:
 * `[ [ 'lang' => 'it', 'path' => '/sentieri/…' ], … ]`, in forma canonica (wmwp_detail_normalize_path()), solo quelli
 * `<base>/<slug>`.
 *
 * @param array<string, mixed> $props Proprietà dell'elemento (pois.geojson per i POI, dettaglio per i percorsi).
 * @return list<array{lang: string, path: string}>
 */
function wmwp_detail_legacy_paths_for( string $type, array $props ): array {
	/**
	 * Indirizzi vecchi di un elemento, da portare con un 301 alla sua pagina.
	 *
	 * @param list<array{lang: string, path: string}> $paths
	 * @param string                                  $type  `track` o `poi`.
	 * @param array<string, mixed>                    $props Proprietà dell'elemento.
	 */
	$paths = (array) apply_filters( 'wmwp_detail_legacy_paths', [], $type, $props );
	$langs = wmwp_detail_languages();
	$out   = [];
	foreach ( $paths as $item ) {
		$lang = is_array( $item ) ? strtolower( (string) ( $item['lang'] ?? '' ) ) : '';
		// La lingua del tema (`en`) diventa il codice del sito con lo stesso prefisso (WPML può avere `en-us`)
		if ( '' !== $lang && ! in_array( $lang, $langs, true ) ) {
			$lang = (string) ( array_values( array_filter( $langs, fn( $code ) => 0 === strpos( (string) $code, substr( $lang, 0, 2 ) ) ) )[0] ?? '' );
		}
		$path = is_array( $item ) ? wmwp_detail_normalize_path( (string) ( $item['path'] ?? '' ) ) : '';
		if ( '' !== $lang && 1 === substr_count( $path, '/' ) && '/' !== substr( $path, -1 ) && 0 !== strpos( $path, '/' ) ) {
			$out[] = [
				'lang' => $lang,
				'path' => $path,
			];
		}
	}
	return $out;
}

/**
 * Righe dello storico per gli indirizzi vecchi degli elementi che non sono ancora passati (una volta per elemento):
 * non attuali, con la chiave dell'elemento, solo per i percorsi che né l'indice né lo storico hanno già. Solo elementi
 * con la chiave della fonte: un id cambia con il reset dello shard. Per i percorsi legge il dettaglio, al più
 * WMWP_DETAIL_LEGACY_BATCH per giro (gli altri al giro dopo). Scrive le righe e segna gli elementi passati.
 *
 * @param list<array<string, mixed>>                           $items   Elementi di wmwp_detail_fetch_items().
 * @param array<string, mixed>                                 $index   Indice accettato.
 * @param array<string, array<string, array<string, mixed>>> $history Storico, come wmwp_detail_history_load().
 */
function wmwp_detail_legacy_write( array $items, array $index, array $history ): bool {
	// Senza un tema che dà gli indirizzi vecchi non c'è niente da leggere
	if ( ! has_filter( 'wmwp_detail_legacy_paths' ) ) {
		return true;
	}
	$started = microtime( true );
	/**
	 * Si leggono i dettagli dei percorsi? Solo nel cron e da WP-CLI: una ricostruzione forzata dalla pagina di un
	 * visitatore (un 404, una copia scaduta) non deve aspettare fino a 100 letture; i percorsi restano al cron.
	 *
	 * @param bool $can_read
	 */
	$can_read = (bool) apply_filters( 'wmwp_detail_legacy_can_read', wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) );
	$waiting  = false;
	$done     = (array) get_option( WMWP_DETAIL_LEGACY_OPTION, [] );
	$failed   = (array) get_option( WMWP_DETAIL_LEGACY_FAILED_OPTION, [] );
	$fails    = false;
	$rows     = [];
	$reads    = 0;
	$marked   = [];
	// Le chiavi di elementi che non sono più nell'indice (cancellati, o chiavi di prima di un reset) si tolgono
	$present = [];
	foreach ( $items as $item ) {
		if ( '' !== (string) ( $item['source'] ?? '' ) ) {
			$present[ $item['type'] . ':' . wmwp_detail_item_key( (string) $item['source'], (int) $item['id'] ) ] = true;
		}
	}
	$pruned = count( $done ) !== count( array_intersect_key( $done, $present ) ) || count( $failed ) !== count( array_intersect_key( $failed, $present ) );
	$done   = array_intersect_key( $done, $present );
	$failed = array_intersect_key( $failed, $present );
	foreach ( $items as $item ) {
		$source = (string) ( $item['source'] ?? '' );
		if ( '' === $source ) {
			continue;
		}
		$type = (string) $item['type'];
		$key  = wmwp_detail_item_key( $source, (int) $item['id'] );
		if ( isset( $done[ $type . ':' . $key ] ) ) {
			continue;
		}
		$paths = $item['legacy'] ?? null;
		if ( null === $paths ) {
			if ( 'track' !== $type ) {
				continue;
			}
			// In una pagina niente letture: le fa il cron
			if ( ! $can_read ) {
				$waiting = true;
				continue;
			}
			// Al più WMWP_DETAIL_LEGACY_BATCH letture e WMWP_DETAIL_LEGACY_SECONDS secondi per giro: il resto al giro dopo
			if ( $reads >= WMWP_DETAIL_LEGACY_BATCH || microtime( true ) - $started > WMWP_DETAIL_LEGACY_SECONDS ) {
				continue;
			}
			// Fallito da poco: si riprova più tardi, così non consuma il giro degli altri. Il valore è l'ora del tentativo
			// e quante letture senza indirizzo ci sono state (un intero, l'ora sola, nelle copie di prima)
			$entry = $failed[ $type . ':' . $key ] ?? null;
			$at    = is_array( $entry ) ? (int) ( $entry['at'] ?? 0 ) : (int) $entry;
			$empty = is_array( $entry ) ? (int) ( $entry['empty'] ?? 0 ) : 0;
			if ( $at > time() - WMWP_DETAIL_LEGACY_RETRY ) {
				continue;
			}
			++$reads;
			$feature = wmwp_detail_fetch( $type, (int) $item['id'] );
			// Un errore, o la copia servita perché la fonte non risponde, non dice niente sull'indirizzo: si riprova
			if ( is_wp_error( $feature ) || wmwp_detail_served_stale( $type, (int) $item['id'] ) ) {
				$failed[ $type . ':' . $key ] = [
					'at'    => time(),
					'empty' => $empty,
				];
				$fails                        = true;
				continue;
			}
			$paths = wmwp_detail_legacy_paths_for( $type, (array) ( $feature['properties'] ?? [] ) );
			// Senza indirizzo vecchio (es. una copia del dettaglio di prima che lo shard lo scrivesse) si riprova, perché
			// il dato può arrivare dopo; dopo WMWP_DETAIL_LEGACY_EMPTY_TRIES letture così è passato, senza righe
			if ( ! $paths ) {
				++$empty;
				$fails = true;
				if ( $empty >= WMWP_DETAIL_LEGACY_EMPTY_TRIES ) {
					unset( $failed[ $type . ':' . $key ] );
					$marked[ $type . ':' . $key ] = true;
				} else {
					$failed[ $type . ':' . $key ] = [
						'at'    => time(),
						'empty' => $empty,
					];
				}
				continue;
			}
			unset( $failed[ $type . ':' . $key ] );
		}
		foreach ( (array) $paths as $legacy ) {
			$lang = $legacy['lang'];
			$path = $legacy['path'];
			if ( isset( $history[ $lang ][ $path ] ) || isset( $index['paths'][ $lang ][ $path ] ) ) {
				continue;
			}
			[ $base, $slug ]          = wmwp_detail_split_path( $path );
			$history[ $lang ][ $path ] = true;
			$rows[]                    = [
				'lang'    => $lang,
				'path'    => $path,
				'type'    => $type,
				'key'     => $key,
				'base'    => $base,
				'root'    => $slug,
				'suffix'  => 0,
				'current' => false,
			];
		}
		// Solo i percorsi: i POI hanno gli indirizzi in pois.geojson e si ricalcolano a ogni giro, senza letture (le righe
		// che lo storico ha già non si riscrivono)
		if ( 'track' === $type ) {
			$marked[ $type . ':' . $key ] = true;
		}
	}
	if ( $fails || $marked || $pruned ) {
		update_option( WMWP_DETAIL_LEGACY_FAILED_OPTION, $failed, false );
	}
	if ( $waiting ) {
		wmwp_detail_schedule_rebuild();
	}
	if ( ! wmwp_detail_history_write( $rows ) ) {
		return false;
	}
	if ( $marked || $pruned ) {
		update_option( WMWP_DETAIL_LEGACY_OPTION, $done + $marked, false );
	}
	return true;
}

/** Esito dell'ultima ricostruzione, per il pannello di aggiornamento (oc:9076). */
function wmwp_detail_index_result( string $status, string $message ): void {
	update_option(
		WMWP_DATA_TRACKS_RESULT_OPTION,
		[
			'status'  => $status,
			'message' => $message,
			'at'      => time(),
		],
		false
	);
}

/**
 * Durata dell'indice in cache: almeno due giri dell'intervallo scelto (oc:9076), così con un intervallo lungo l'indice
 * non scade prima del giro e la ricostruzione non la paga un visitatore.
 */
function wmwp_detail_index_ttl(): int {
	$interval = function_exists( 'wmwp_data_interval' ) ? wmwp_data_interval( 'tracks' ) : 0;
	return max( WMWP_DETAIL_INDEX_TTL, 2 * $interval );
}

/** Una ricostruzione forzata è permessa se l'ultima ha più di WMWP_DETAIL_REBUILD_INTERVAL secondi. */
function wmwp_detail_rebuild_allowed(): bool {
	return time() - (int) get_option( WMWP_DETAIL_REBUILT_AT, 0 ) >= WMWP_DETAIL_REBUILD_INTERVAL;
}

/**
 * Indice in cache, letto una volta per richiesta: è grande (circa 800 KB con 1700 elementi) e il tema e la sitemap
 * chiedono un indirizzo per ogni elemento. La copia della richiesta si butta quando il transient si scrive o si
 * cancella.
 *
 * @return array<string, mixed>|null
 */
function wmwp_detail_index_cached(): ?array {
	if ( ! array_key_exists( 'wmwp_detail_index_memo', $GLOBALS ) ) {
		$cached                              = get_transient( WMWP_DETAIL_INDEX_KEY );
		$GLOBALS['wmwp_detail_index_memo'] = is_array( $cached ) ? $cached : null;
	}
	return $GLOBALS['wmwp_detail_index_memo'];
}

/**
 * Indice dei dettagli com'è, senza mai ricostruirlo (oc:9263): quello in cache, altrimenti l'ultimo buono. Se è scaduto, o
 * costruito con altre basi, la ricostruzione si programma. È per chi non deve aspettare lo shard, come le griglie; può
 * avere altre basi, quindi chi ne usa gli indirizzi controlla `config`. Senza cache si legge un'option grande: una volta
 * sola, non per ogni elemento.
 *
 * @return array<string, mixed>|null Null se un indice non c'è mai stato.
 */
function wmwp_detail_index_stored(): ?array {
	$index = wmwp_detail_index_cached();
	if ( null === $index || ( $index['config'] ?? '' ) !== wmwp_detail_base_signature() ) {
		wmwp_detail_schedule_rebuild();
	}
	$index = $index ?? get_option( WMWP_DETAIL_INDEX_LAST, null );
	return is_array( $index ) ? $index : null;
}

/** Butta la copia dell'indice della richiesta quando il transient cambia. */
function wmwp_detail_index_forget( string $transient ): void {
	if ( WMWP_DETAIL_INDEX_KEY === $transient ) {
		unset( $GLOBALS['wmwp_detail_index_memo'] );
	}
}
add_action( 'setted_transient', 'wmwp_detail_index_forget' );
add_action( 'deleted_transient', 'wmwp_detail_index_forget' );

/**
 * Indice dei dettagli: dalla cache (WMWP_DETAIL_INDEX_TTL), o ricostruito dallo shard. Con `$rebuild` si ricostruisce
 * anche se la cache c'è, ma non più di una volta ogni WMWP_DETAIL_REBUILD_INTERVAL secondi. Un indice nuovo vuoto non
 * si salva; uno in cui un tipo cala sotto WMWP_DETAIL_REJECT_RATIO del precedente (lista a metà durante una
 * reindicizzazione) si scarta per WMWP_DETAIL_MAX_REJECTS volte di fila, e alla volta dopo si accetta; uno in cui la
 * chiave della fonte crolla (API cambiate) si scarta sempre. Lo storico dei percorsi (oc:8983) entra nella costruzione
 * e si scrive solo con un indice accettato: i percorsi nuovi, al primo giro quelli dell'indice esistente, e quando lo
 * shard risulta svuotato e ricaricato si dimenticano le righe registrate con l'id. I controlli usano l'ultimo indice
 * anche se nel frattempo è cambiata la configurazione delle basi. Null solo se non c'è mai stato un indice e lo shard
 * non risponde.
 *
 * @return array{langs: list<string>, paths: array, urls: array, items: array, counts: array<string, int>, count: int, config: string}|null
 */
function wmwp_detail_index( bool $rebuild = false, bool $skip_wait = false, bool $manual = false ): ?array {
	$cached = wmwp_detail_index_cached();
	// Un indice costruito con altre basi (impostazioni, tema o pagina base rinominata) non vale più: si ricostruisce.
	// L'ultimo indice buono resta, perché i controlli sugli elementi non dipendono dalle basi
	$config = wmwp_detail_base_signature();
	if ( null !== $cached && ( $cached['config'] ?? '' ) !== $config ) {
		delete_transient( WMWP_DETAIL_INDEX_KEY );
		delete_option( WMWP_DETAIL_REBUILT_AT );
		$cached = null;
	}
	if ( null !== $cached && ! $rebuild ) {
		return $cached;
	}
	$stored = $cached ?? get_option( WMWP_DETAIL_INDEX_LAST, null );
	$guard  = is_array( $stored ) ? $stored : null;
	$last   = null !== $guard && ( $guard['config'] ?? '' ) === $config ? $guard : null;
	// Un tentativo ogni WMWP_DETAIL_REBUILD_INTERVAL secondi al massimo, riuscito o no: con lo shard giù non si
	// richiama a ogni richiesta del sito
	// Senza un indice con questa configurazione (basi appena cambiate) si risponde con l'ultimo indice buono, come quando
	// la ricostruzione si scarta: le pagine restano raggiungibili con le basi vecchie, ancora nelle regole di rewrite
	// Il giro pianificato e «Aggiorna ora» (oc:9076) non aspettano: l'attesa vale per le ricostruzioni chieste dalle visite
	if ( ( ! $skip_wait && ! wmwp_detail_rebuild_allowed() ) || get_transient( WMWP_DETAIL_INDEX_LOCK ) ) {
		return $last ?? $guard;
	}
	set_transient( WMWP_DETAIL_INDEX_LOCK, 1, WMWP_DETAIL_LOCK_TTL );
	update_option( WMWP_DETAIL_REBUILT_AT, time(), false );
	try {
		$index = wmwp_detail_index_rebuild( $guard, $config, $manual );
	} finally {
		delete_transient( WMWP_DETAIL_INDEX_LOCK );
	}
	return $index ?? $last ?? $guard;
}

/**
 * Una ricostruzione dell'indice, con il lock già preso da wmwp_detail_index(): l'indice nuovo, salvato insieme allo
 * storico, o null se si scarta (shard giù, chiave crollata, storico illeggibile, indice vuoto o a metà).
 *
 * L'esito si scrive in WMWP_DATA_TRACKS_RESULT_OPTION (pannello di aggiornamento, oc:9076). Con `$manual` («Aggiorna
 * ora») una lista a metà si scarta sempre e non conta fra gli scarti: un clic non la fa mai accettare.
 *
 * @param array<string, mixed>|null $guard  Ultimo indice buono, anche con un'altra configurazione delle basi.
 * @param string                    $config Impronta della configurazione delle basi.
 * @param bool                      $manual Ricostruzione chiesta da «Aggiorna ora».
 * @return array<string, mixed>|null
 */
function wmwp_detail_index_rebuild( ?array $guard, string $config, bool $manual = false ): ?array {
	$items = wmwp_detail_fetch_items();
	if ( null === $items ) {
		wmwp_detail_index_result( 'error', __( 'The shard did not answer: the previous copy is kept.', 'wp-package' ) );
		return null;
	}
	// La chiave della fonte crollata vuol dire API cambiate: l'indice si scarta sempre, non solo per due volte come il
	// calo degli elementi, perché accettarlo riscriverebbe lo storico (oc:8983)
	if ( wmwp_detail_keys_collapsed( $guard, $items ) ) {
		error_log( '[wp-package] indice dei dettagli scartato: la chiave della fonte è crollata (' . wp_json_encode( wmwp_detail_count_sources( $items ) ) . ')' );
		wmwp_detail_index_result( 'error', __( 'The new list was discarded: the keys of the items changed (shard API changed). The previous copy is kept.', 'wp-package' ) );
		return null;
	}
	$history = wmwp_detail_history_load();
	// Storico che c'è ma non si legge: un indice costruito senza riassegnerebbe i percorsi, resta quello di prima
	if ( null === $history ) {
		wmwp_detail_index_result( 'error', __( 'The history of the addresses could not be read: the previous copy is kept.', 'wp-package' ) );
		return null;
	}
	// Primo giro con lo storico: i percorsi dell'indice esistente entrano nello storico prima di ricalcolarli. Qui solo
	// in memoria: si scrivono con l'indice, se viene accettato
	$seed = [];
	if ( get_option( WMWP_DETAIL_PATHS_SEED_OPTION, 0 ) && null !== $guard ) {
		foreach ( wmwp_detail_history_seed_rows( $guard ) as $row ) {
			if ( ! isset( $history[ $row['lang'] ][ $row['path'] ] ) ) {
				$seed[]                                     = $row;
				$history[ $row['lang'] ][ $row['path'] ] = array_diff_key( $row, [ 'lang' => 0, 'path' => 0 ] );
			}
		}
	}
	// Shard svuotato e ricaricato: gli id delle righe registrate con l'id ora sono di altri elementi. Anche questo solo
	// in memoria fino all'accettazione
	$renumbered = wmwp_detail_shard_renumbered( $guard, $items );
	foreach ( $renumbered as $type ) {
		foreach ( $history as $lang => $rows ) {
			foreach ( $rows as $path => $row ) {
				if ( $type === $row['type'] && 0 === strpos( $row['key'], 'i:' ) ) {
					unset( $history[ $lang ][ $path ] );
				}
			}
		}
	}

	$assignments = null;
	$index       = wmwp_detail_build_index( $items, 'wmwp_detail_base', null, $history, $assignments );
	if ( 0 === $index['count'] ) {
		wmwp_detail_index_result( 'error', __( 'The shard returned no items: the previous copy is kept.', 'wp-package' ) );
		return null;
	}
	$rejects = (int) get_option( WMWP_DETAIL_REJECTS_OPTION, 0 );
	foreach ( WMWP_DETAIL_TYPES as $type ) {
		$before = (int) ( $guard['counts'][ $type ] ?? 0 );
		if ( $before > 0 && $index['counts'][ $type ] < WMWP_DETAIL_REJECT_RATIO * $before && ( $manual || $rejects < WMWP_DETAIL_MAX_REJECTS ) ) {
			if ( ! $manual ) {
				update_option( WMWP_DETAIL_REJECTS_OPTION, $rejects + 1, false );
			}
			error_log( sprintf( '[wp-package] indice dei dettagli scartato: %s %d contro %d', $type, $index['counts'][ $type ], $before ) );
			/* translators: 1: type of item, 2: items in the new list, 3: items before */
			wmwp_detail_index_result( 'error', sprintf( __( 'The new list was discarded: %1$s %2$d against %3$d before (half a list, for example while the shard is reloading). The previous copy is kept.', 'wp-package' ), $type, $index['counts'][ $type ], $before ) );
			return null;
		}
	}
	delete_option( WMWP_DETAIL_REJECTS_OPTION );

	$index['config'] = $config;
	set_transient( WMWP_DETAIL_INDEX_KEY, $index, wmwp_detail_index_ttl() );
	update_option( WMWP_DATA_TRACKS_AT_OPTION, time(), false );
	/* translators: %d: number of items */
	wmwp_detail_index_result( 'ok', sprintf( __( '%d items.', 'wp-package' ), (int) $index['count'] ) );
	update_option( WMWP_DETAIL_INDEX_LAST, $index, false );
	wmwp_poi_search_commit();
	wmwp_tracks_copy_commit();
	// Solo con un indice accettato lo storico cambia: righe con l'id dimenticate, primo giro, percorsi nuovi (si
	// scrivono solo le righe che cambiano). L'option del primo giro si toglie solo se la scrittura è riuscita
	foreach ( $renumbered as $type ) {
		wmwp_detail_history_forget_ids( $type );
	}
	$written = wmwp_detail_history_write( $seed ) && wmwp_detail_history_write( wmwp_detail_history_changes( $history, (array) $assignments ) );
	if ( $written && get_option( WMWP_DETAIL_PATHS_SEED_OPTION, 0 ) ) {
		delete_option( WMWP_DETAIL_PATHS_SEED_OPTION );
	}
	// Indirizzi vecchi degli elementi nuovi (oc:9018), dopo le righe dell'indice: non prendono mai un percorso già dato
	if ( $written ) {
		$current = wmwp_detail_history_load();
		if ( null !== $current ) {
			wmwp_detail_legacy_write( $items, $index, $current );
		}
	}
	// Le basi in un'opzione piccola caricata sempre: le regole di rewrite (init) non leggono l'indice intero
	update_option( WMWP_DETAIL_BASES_OPTION, wmwp_detail_rule_bases( $index ), true );
	return $index;
}

/**
 * Basi di un indice, in tutte le lingue.
 *
 * @return list<string>
 */
function wmwp_detail_index_bases( array $index ): array {
	$bases = [];
	foreach ( (array) $index['paths'] as $paths ) {
		foreach ( array_keys( $paths ) as $path ) {
			$bases[ wmwp_detail_split_path( $path )[0] ] = true;
		}
	}
	$bases = array_map( 'strval', array_keys( $bases ) );
	sort( $bases );
	return $bases;
}

/** Impronta della configurazione delle basi (interruttore e pagina per tipo): cambia l'impronta, cambia l'indice. */
function wmwp_detail_base_signature(): string {
	$parts = [];
	foreach ( WMWP_DETAIL_TYPES as $type ) {
		$page = wmwp_detail_base_page( $type );
		// Anche il percorso della pagina in ogni lingua: una pagina base rinominata cambia gli indirizzi
		$parts[] = $page > 0 ? $page . ':' . implode( '|', array_map( fn( $lang ) => wmwp_detail_base( $type, null, $lang ), wmwp_detail_languages() ) ) : '0';
	}
	return implode( ',', $parts );
}

// Ricostruzione in anticipo, con l'intervallo scelto nel pannello di aggiornamento (data-refresh.php, oc:9076, che
// pianifica l'evento): senza l'attesa fra due ricostruzioni, e lo scarto delle liste a metà vale come per le altre
add_action(
	WMWP_DETAIL_CRON_HOOK,
	function () {
		wmwp_detail_index( true, true );
	}
);
