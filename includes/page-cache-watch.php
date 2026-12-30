<?php
/**
 * Reti della cache delle pagine (oc:9252): agganciate agli hook prima che WordPress parta, guardano cosa succede in una richiesta.
 * Le scritture nel database svuotano la cache, da qualunque codice arrivino; impostazioni, dati temporanei e nonce usati da una
 * pagina si annotano, per decidere se e fino a quando la sua copia vale (page-cache-serve.php). WP-CLI non carica
 * advanced-cache.php: lì le registra il plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/page-cache-api.php';

/** Registra le reti, una volta sola per richiesta. */
function wmwp_page_cache_watch(): void {
	if ( isset( $GLOBALS['wmwp_page_cache'] ) ) {
		return;
	}
	$GLOBALS['wmwp_page_cache'] = [
		'page'         => false, // Si sta calcolando una pagina che può diventare una copia
		'sources'      => [], // Dati dello shard da cui nasce la pagina: indirizzo → ETag e impronta
		'answers'      => [], // Dati che la pagina ha chiesto allo shard, con una risposta
		'skip'         => '', // Perché la pagina non si può salvare
		'nonces'       => [], // Azioni per cui è stato creato un nonce
		'transients'   => [], // Dati temporanei letti
		'options_read' => [], // Impostazioni lette
		'meta_key'     => '', // Chiave del dato che WordPress sta per togliere: la query ha solo il suo id
		'removed'      => [], // Revisioni e bozze vuote che WordPress sta cancellando
		'dirty'        => false, // La richiesta ha scritto qualcosa da cui nascono le pagine
		'hides'        => false, // Una di quelle scritture ha tolto un contenuto dal sito
		'cleared'      => false, // La richiesta ha svuotato la cache
	];
	add_filter( 'query', 'wmwp_page_cache_watch_query', 9999 );
	add_filter( 'pre_option', 'wmwp_page_cache_watch_option', 1, 2 );
	add_filter( 'nonce_life', 'wmwp_page_cache_watch_nonce', 1, 2 );
	add_action( 'delete_post_meta', 'wmwp_page_cache_watch_meta', 1, 3 );
	add_action( 'before_delete_post', 'wmwp_page_cache_watch_delete', 1, 2 );
	add_action( 'deleted_post', 'wmwp_page_cache_watch_deleted', 1 );
	add_action( 'http_api_debug', 'wmwp_page_cache_watch_http', 1, 5 );
	foreach ( (array) ( wmwp_page_cache_conf()['known_transients'] ?? [] ) as $name ) {
		add_action( 'set_transient_' . $name, 'wmwp_page_cache_watch_known_transient', 1, 3 );
	}
	// Dopo le funzioni di chiusura di WordPress e degli altri plugin, che possono ancora scrivere: ognuna di queste si mette in
	// fondo alla coda
	register_shutdown_function(
		function () {
			register_shutdown_function(
				function () {
					register_shutdown_function( 'wmwp_page_cache_settle' );
				}
			);
		}
	);
}

/** Toglie le reti, quando la cache si spegne: da qui in poi la richiesta non scrive più niente. */
function wmwp_page_cache_unwatch(): void {
	remove_filter( 'query', 'wmwp_page_cache_watch_query', 9999 );
	remove_filter( 'pre_option', 'wmwp_page_cache_watch_option', 1 );
	remove_filter( 'nonce_life', 'wmwp_page_cache_watch_nonce', 1 );
	remove_action( 'delete_post_meta', 'wmwp_page_cache_watch_meta', 1 );
	remove_action( 'before_delete_post', 'wmwp_page_cache_watch_delete', 1 );
	remove_action( 'deleted_post', 'wmwp_page_cache_watch_deleted', 1 );
	remove_action( 'http_api_debug', 'wmwp_page_cache_watch_http', 1 );
	foreach ( (array) ( wmwp_page_cache_conf()['known_transients'] ?? [] ) as $name ) {
		remove_action( 'set_transient_' . $name, 'wmwp_page_cache_watch_known_transient', 1 );
	}
	unset( $GLOBALS['wmwp_page_cache'] );
}

/** Alla fine di una richiesta che ha scritto: impronta nuova del database, un'altra generazione, e le pagine principali da rifare. */
function wmwp_page_cache_settle(): void {
	if ( ! isset( $GLOBALS['wmwp_page_cache'] ) ) {
		return; // Spenta durante questa richiesta
	}
	if ( $GLOBALS['wmwp_page_cache']['dirty'] ) {
		$GLOBALS['wmwp_page_cache']['dirty'] = false;
		if ( $GLOBALS['wmwp_page_cache']['hides'] ) {
			$GLOBALS['wmwp_page_cache']['hides'] = false;
			wmwp_page_cache_hide(); // Una pagina calcolata fra il segno e la scrittura ha ancora il contenuto tolto
		}
		wmwp_page_cache_db_state( true );
		wmwp_page_cache_renew();
	}
	if ( $GLOBALS['wmwp_page_cache']['cleared'] && function_exists( 'wmwp_page_cache_plan_prepare' ) ) {
		$GLOBALS['wmwp_page_cache']['cleared'] = false;
		wmwp_page_cache_plan_prepare();
	}
	wmwp_page_cache_note_cron();
}

/** Scrive quando è il prossimo lavoro di WP-Cron: con le pagine pronte lo fa partire chi le serve. */
function wmwp_page_cache_note_cron(): void {
	if ( ! function_exists( '_get_cron_array' ) || ! did_action( 'init' ) ) {
		return; // WordPress non è partito: la pagina veniva dalla copia
	}
	$next = (string) ( array_key_first( (array) _get_cron_array() ) ?? 0 );
	$file = wmwp_page_cache_dir() . '/cron-next';
	if ( @file_get_contents( $file ) !== $next ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		wmwp_page_cache_write( $file, $next );
	}
}

/**
 * @param mixed $value
 * @return mixed
 */
function wmwp_page_cache_watch_option( $value, $name = '' ) {
	wmwp_page_cache_note_read( (string) $name );
	return $value;
}

/** Annota un'impostazione o un dato temporaneo letto dalla pagina. */
function wmwp_page_cache_note_read( string $name ): void {
	if ( preg_match( '/^_transient_(?:timeout_)?(.+)$/', $name, $match ) ) {
		$GLOBALS['wmwp_page_cache']['transients'][ $match[1] ] = 1;
	} else {
		$GLOBALS['wmwp_page_cache']['options_read'][ $name ] = 1;
	}
}

/**
 * @param mixed $life
 * @return mixed
 */
function wmwp_page_cache_watch_nonce( $life, $action = '' ) {
	$GLOBALS['wmwp_page_cache']['nonces'][ (string) $action ] = 1;
	return $life;
}

/** @param mixed $ids */
function wmwp_page_cache_watch_meta( $ids, $object_id = 0, $key = '' ): void {
	$GLOBALS['wmwp_page_cache']['meta_key']  = (string) $key;
	$GLOBALS['wmwp_page_cache']['meta_post'] = is_numeric( $object_id ) ? (int) $object_id : 0;
}

/**
 * Annota una revisione o una bozza vuota prima che WordPress la cancelli: le query dopo hanno solo il suo id. Lo fa da solo, quando si
 * riapre la schermata di un contenuto e una volta al giorno. Se ha dei file conta come le altre: passano al contenuto sopra, e il
 * loro indirizzo cambia.
 *
 * @param mixed $id
 * @param mixed $post
 */
function wmwp_page_cache_watch_delete( $id, $post = null ): void {
	global $wpdb;
	if ( 'revision' !== ( $post->post_type ?? '' ) && 'auto-draft' !== ( $post->post_status ?? '' ) ) {
		return;
	}
	if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_parent = %d AND post_type = 'attachment' LIMIT 1", $id ) ) ) {
		$GLOBALS['wmwp_page_cache']['removed'][ (int) $id ] = 1;
	}
}

/**
 * La cancellazione è finita: un'importazione può ridare lo stesso id a un contenuto vero.
 *
 * @param mixed $id
 */
function wmwp_page_cache_watch_deleted( $id ): void {
	unset( $GLOBALS['wmwp_page_cache']['removed'][ (int) $id ] );
}

/**
 * Ogni richiesta allo shard fatta mentre si calcola una pagina è una sua fonte. Le richieste che non aspettano la risposta (come
 * la partenza di WP-Cron) e quelle ad altri siti non lo sono.
 *
 * @param mixed $response
 * @param mixed $context
 * @param mixed $transport
 * @param mixed $args
 */
function wmwp_page_cache_watch_http( $response, $context = '', $transport = '', $args = [], $url = '' ): void {
	$url = (string) $url;
	if ( ! wmwp_page_cache_is_computing() || empty( $args['blocking'] ) || ! in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ), (array) ( wmwp_page_cache_conf()['shard_hosts'] ?? [] ), true ) ) {
		return;
	}
	if ( 'GET' !== strtoupper( (string) ( $args['method'] ?? 'GET' ) ) ) {
		wmwp_page_cache_skip( 'shard-write' );
		return;
	}
	$headers = is_array( $args['headers'] ?? null ) ? array_change_key_case( $args['headers'] ) : [];
	if ( isset( $headers['authorization'] ) ) {
		// Il controllo non ha la chiave, e non saprebbe quando il dato cambia
		wmwp_page_cache_skip( 'credentials' );
		return;
	}
	$asked  = (string) ( $headers['if-none-match'] ?? '' );
	$status = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	$etag   = $status ? (string) wp_remote_retrieve_header( $response, 'etag' ) : '';
	$etag   = 304 === $status && '' === $etag ? $asked : $etag;
	$print  = $status ? wmwp_page_cache_answer_print( $status, $etag, (string) wp_remote_retrieve_body( $response ) ) : '';
	if ( '' === $print ) {
		wmwp_page_cache_add_unread( $url, $asked );
		return;
	}
	wmwp_page_cache_add_source( $url, $print, $etag );
	$GLOBALS['wmwp_page_cache']['answers'][ $url ] = 1;
	// Appena letto: il controllo dopo non lo richiede prima di un minuto
	$now = time();
	wmwp_page_cache_state(
		$url,
		[
			'tried' => $now,
			'ok'    => $now,
			'print' => $print,
		] + wmwp_page_cache_state( $url )
	);
}

/** Dato che lo shard non ha dato: la fonte è la copia usata al suo posto; senza copia la pagina non si salva. */
function wmwp_page_cache_add_unread( string $url, string $etag ): void {
	if ( '' === $etag ) {
		wmwp_page_cache_skip( 'missing-data' );
		return;
	}
	$GLOBALS['wmwp_page_cache']['sources'][ $url ] = [
		'etag'  => $etag,
		'print' => wmwp_page_cache_copy_print( $url, wmwp_page_cache_etag_print( $etag ) ),
	];
}

/** Aggiunge un dato alle fonti della pagina. Se nessuno l'ha mai controllato, questa è la prima impronta. */
function wmwp_page_cache_add_source( string $url, string $print, string $etag ): void {
	$source = [
		'etag'  => $etag,
		'print' => $print,
	];
	if ( ( $GLOBALS['wmwp_page_cache']['sources'][ $url ] ?? null ) === $source ) {
		return;
	}
	$GLOBALS['wmwp_page_cache']['sources'][ $url ] = $source;
	if ( '' === (string) ( wmwp_page_cache_state( $url )['print'] ?? '' ) ) {
		wmwp_page_cache_state(
			$url,
			[
				'tried' => time(),
				'print' => $print,
			]
		);
	}
}

/**
 * Dato temporaneo di cui si conosce la fonte, usato da tutte le pagine: riscritto uguale non conta, cambiato svuota.
 *
 * @param mixed $value
 */
function wmwp_page_cache_watch_known_transient( $value, $expiration = 0, $name = '' ): void {
	$print = md5( serialize( $value ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- solo un'impronta
	$state = 'transient ' . $name;
	$was   = (string) ( wmwp_page_cache_state( $state )['print'] ?? '' );
	wmwp_page_cache_state( $state, [ 'print' => $print ] ); // Anche se è uguale: uno stato non usato da una settimana si toglie
	if ( $was !== $print ) {
		wmwp_page_cache_clear( 'transient ' . $name );
	}
}

/**
 * Guarda ogni query di WordPress: le letture dicono quali impostazioni e dati temporanei usa la pagina, le scritture svuotano.
 *
 * @param mixed $sql
 * @return mixed
 */
function wmwp_page_cache_watch_query( $sql ) {
	$text = ltrim( (string) $sql );
	if ( 0 === stripos( $text, 'select' ) ) {
		if ( false !== strpos( $text, 'option_name' ) ) {
			array_map( 'wmwp_page_cache_note_read', wmwp_page_cache_option_names( $text ) );
		}
		return $sql;
	}
	$why = wmwp_page_cache_query_clears( $text );
	if ( '' !== $why ) {
		if ( wmwp_page_cache_query_hides( $why, $text ) ) {
			wmwp_page_cache_hide();
			$GLOBALS['wmwp_page_cache']['hides'] = true;
		}
		// Prima della scrittura, così una pagina che si sta calcolando adesso non resta come copia valida; il motivo si scrive una
		// volta per richiesta, la generazione cambia a ogni scrittura
		if ( empty( $GLOBALS['wmwp_page_cache']['dirty'] ) ) {
			wmwp_page_cache_clear( $why );
		} else {
			wmwp_page_cache_renew();
		}
		$GLOBALS['wmwp_page_cache']['dirty'] = true;
	}
	return $sql;
}

/** Cosa cambia una query che può cambiare le pagine (tabella e impostazione), '' per tutte le altre. */
function wmwp_page_cache_query_clears( string $sql ): string {
	$conf   = wmwp_page_cache_conf();
	$tables = array_merge( (array) ( $conf['tables'] ?? [] ), [ 'options' ] );
	// Chi inserisce scrive solo nella prima tabella: le altre le legge (INSERT … SELECT). Se dopo il nome non c'è quello che ci dev'essere,
	// si guarda tutta la query
	$head = preg_match( '/^(?:insert|replace)\s+(?:(?:low_priority|delayed|high_priority|ignore)\s+)*(?:into\s+)?[`\w$.-]+(?=\s*(?:\(|(?:select|values?|set)\b))/i', $sql, $match ) ? $match[0] : $sql;
	// Il nome della tabella sta all'inizio: più avanti ci sono i valori, che possono contenere qualunque testo
	if ( ! preg_match( '/^(?:insert|update|delete|replace)\b[^\'"]*?\b' . preg_quote( (string) ( $conf['prefix'] ?? 'wp_' ), '/' ) . '(' . implode( '|', array_map( 'preg_quote', $tables ) ) . ')\b/i', $head, $match ) ) {
		return '';
	}
	$table                                  = strtolower( $match[1] );
	$meta_key                               = $GLOBALS['wmwp_page_cache']['meta_key'];
	$GLOBALS['wmwp_page_cache']['meta_key'] = '';
	$meta_post                              = wmwp_page_cache_meta_post( $sql );
	if ( 'options' === $table ) {
		return wmwp_page_cache_option_clears( $sql );
	}
	if ( 'postmeta' === $table && ( in_array( $meta_key, WMWP_PAGE_CACHE_IGNORED_META, true ) || preg_match( "/'(" . implode( '|', WMWP_PAGE_CACHE_IGNORED_META ) . ")'/", $sql ) || wmwp_page_cache_is_unseen( $meta_post ) ) ) {
		return '';
	}
	// Una query che riscrive nomina la colonna: un titolo o un indirizzo uguale a «revision» non basta
	$is_revision = preg_match( '/^update\b/i', $sql ) ? "/`?post_type`?\s*=\s*'revision'|`?post_status`?\s*=\s*'auto-draft'/" : "/'(revision|auto-draft)'/";
	if ( 'posts' === $table && ( preg_match( $is_revision, $sql ) || preg_match( '/^update\s+\S+\s+set\s+`?guid`?\s*=\s*\'[^\']*\'\s+where\b/i', $sql ) ) ) {
		return '';
	}
	if ( 'posts' === $table && ( wmwp_page_cache_keeps_draft( $sql ) || wmwp_page_cache_removes_unseen( $sql ) ) ) {
		return '';
	}
	// Degli utenti le pagine mostrano solo il nome
	if ( 'users' === $table && preg_match( '/^update\b/i', $sql ) && ! preg_match( '/\b(display_name|user_nicename)\b/', $sql ) ) {
		return '';
	}
	return $table;
}

/**
 * La scrittura toglie qualcosa dal sito: un contenuto cancellato, non più pubblico o protetto da una password. In un testo gli apici
 * hanno la barra davanti: con l'apice subito dopo l'uguale si trovano solo le colonne.
 */
function wmwp_page_cache_query_hides( string $table, string $sql ): bool {
	return 'posts' === $table && preg_match( '/^delete\b|\bpost_status`?\s*=\s*\'(?!publish\'|inherit\')|\bpost_password`?\s*=\s*\'[^\']/i', $sql );
}

/** Contenuto a cui appartiene il dato scritto da una query, 0 se non si capisce. Una cancellazione lo dice solo all'hook di WordPress. */
function wmwp_page_cache_meta_post( string $sql ): int {
	$post = (int) ( $GLOBALS['wmwp_page_cache']['meta_post'] ?? 0 );
	$GLOBALS['wmwp_page_cache']['meta_post'] = 0;
	if ( preg_match( '/^delete\b/i', $sql ) ) {
		return $post;
	}
	if ( preg_match( '/^insert\b[^(]*\(\s*`?post_id`?\s*,[^)]*\)\s*values\s*\(\s*\'?(\d+)/i', $sql, $match ) && ! preg_match( '/\)\s*,\s*\(\s*\'?\d/', $sql ) ) {
		return (int) $match[1];
	}
	return preg_match( '/^update\b.*\bwhere\s+`?post_id`?\s*=\s*\'?(\d+)/is', $sql, $match ) ? (int) $match[1] : 0;
}

/** Il contenuto come lo ha in memoria WordPress; null se non lo ha ancora letto. */
function wmwp_page_cache_loaded_post( int $id ): ?object {
	$post = $id > 0 && function_exists( 'wp_cache_get' ) && isset( $GLOBALS['wp_object_cache'] ) ? wp_cache_get( $id, 'posts' ) : null;
	return is_object( $post ) ? $post : null;
}

/** Il contenuto, se adesso è una bozza; altrimenti null. */
function wmwp_page_cache_draft( int $id ): ?object {
	$post = wmwp_page_cache_loaded_post( $id );
	return in_array( $post->post_status ?? '', [ 'draft', 'auto-draft' ], true ) ? $post : null;
}

/** I dati di questo contenuto non li mostra nessuna pagina: è una bozza o una revisione, anche mentre WordPress la cancella. */
function wmwp_page_cache_is_unseen( int $id ): bool {
	return isset( $GLOBALS['wmwp_page_cache']['removed'][ $id ] ) || null !== wmwp_page_cache_draft( $id ) || 'revision' === ( wmwp_page_cache_loaded_post( $id )->post_type ?? '' );
}

/** Una delle due query con cui WordPress cancella una revisione o una bozza vuota: sposta i suoi file, che non ci sono, e la toglie. */
function wmwp_page_cache_removes_unseen( string $sql ): bool {
	$moves_files = '/^update\s+\S+\s+set\s+`?post_parent`?\s*=\s*\'?\d+\'?\s+where\s+`?post_parent`?\s*=\s*\'?(\d+)\'?\s+and\s+`?post_type`?\s*=\s*\'attachment\'\s*$/i';
	$is_match    = preg_match( '/^delete\s+from\s+\S+\s+where\s+`?ID`?\s*=\s*\'?(\d+)\'?\s*$/i', $sql, $match ) || preg_match( $moves_files, $sql, $match );
	return $is_match && isset( $GLOBALS['wmwp_page_cache']['removed'][ (int) $match[1] ] );
}

/**
 * La query riscrive una bozza che resta bozza: succede a ogni salvataggio automatico di un contenuto nuovo, e nessuna pagina lo
 * mostra. Se la bozza ha già un indirizzo contano anche quello e il titolo, che stanno nel percorso delle pagine figlie e nei menu.
 */
function wmwp_page_cache_keeps_draft( string $sql ): bool {
	if ( ! preg_match( '/^update\b.*\bwhere\s+`?ID`?\s*=\s*\'?(\d+)\'?\s*$/is', $sql, $match ) ) {
		return false;
	}
	$post = wmwp_page_cache_draft( (int) $match[1] );
	if ( null === $post ) {
		return false;
	}
	// Dentro un testo gli apici hanno la barra davanti: con l'apice subito dopo l'uguale si trovano solo le colonne
	$is_same = function ( string $column ) use ( $sql, $post ): bool {
		$count = preg_match_all( '/`' . $column . '`\s*=\s*(?:\'((?:[^\'\\\\]++|\\\\.)*+)\'|(\d+))\s*(?:,|where\b)/is', $sql, $found );
		if ( ! $count ) {
			return 0 === $count; // 0: la query non la scrive; false: non si sa, quindi conta come cambiata
		}
		return stripslashes( end( $found[1] ) ) . end( $found[2] ) === (string) $post->$column;
	};
	$stays = $is_same( 'post_status' ) || preg_match( "/`post_status`\s*=\s*'(?:auto-)?draft'/", $sql );
	return $stays && $is_same( 'post_name' ) && $is_same( 'post_parent' ) && ( '' === $post->post_name || $is_same( 'post_title' ) );
}

/** Una scrittura nelle impostazioni conta se una pagina ha letto quella impostazione, o se WordPress la carica a ogni visita. */
function wmwp_page_cache_option_clears( string $sql ): string {
	$names = wmwp_page_cache_option_names( $sql );
	if ( ! $names ) {
		// Pulizia dei dati temporanei scaduti: `option_name LIKE '\_transient\_%'`
		return preg_match( '/\bLIKE\s*\'[\\\\]*_(?:site[\\\\]*_)?transient/i', $sql ) ? '' : 'options';
	}
	$loaded = function_exists( 'wp_cache_get' ) && isset( $GLOBALS['wp_object_cache'] ) ? wp_cache_get( 'alloptions', 'options' ) : [];
	$loaded = is_array( $loaded ) ? $loaded : [];
	// `autoload` di un'impostazione nuova o che lo cambia: sta in fondo alla query
	$becomes_loaded = (bool) preg_match( '/\'(?:' . implode( '|', WMWP_PAGE_CACHE_AUTOLOAD ) . ')\'\s*(?:\)|,|where\b|$)/i', substr( $sql, -400 ) );
	$unknown        = false;
	foreach ( $names as $name ) {
		if ( wmwp_page_cache_ignores_option( $name ) ) {
			continue;
		}
		if ( $becomes_loaded || isset( $loaded[ $name ] ) || isset( wmwp_page_cache_read_options()[ $name ] ) ) {
			return 'options ' . $name;
		}
		$unknown = true;
	}
	// Nessuna pagina l'ha ancora letta: ma quella che si sta calcolando adesso potrebbe averlo appena fatto
	if ( $unknown ) {
		wmwp_page_cache_write( wmwp_page_cache_dir() . '/unread', bin2hex( random_bytes( 6 ) ) );
	}
	return '';
}

/**
 * Nomi delle impostazioni in una query: `option_name = '…'`, `option_name IN ('…', '…')` o i valori di un inserimento.
 *
 * @return list<string>
 */
function wmwp_page_cache_option_names( string $sql ): array {
	if ( preg_match( '/^(?:insert|replace)\b[^\'"]*\bvalues\s*\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'/i', $sql, $match ) ) {
		return [ stripslashes( $match[1] ) ];
	}
	$names = [];
	if ( preg_match_all( '/\boption_name`?\s*(?:=\s*|IN\s*\(\s*)(\'(?:[^\'\\\\]|\\\\.)*\'(?:\s*,\s*\'(?:[^\'\\\\]|\\\\.)*\')*)/i', $sql, $lists ) ) {
		foreach ( $lists[1] as $list ) {
			preg_match_all( '/\'((?:[^\'\\\\]|\\\\.)*)\'/', $list, $match );
			$names = array_merge( $names, array_map( 'stripslashes', $match[1] ) );
		}
	}
	return $names;
}

/*
 * Rimozione: serve anche quando il plugin non è attivo.
 */

// Evento che toglie le copie vecchie (page-cache.php)
const WMWP_PAGE_CACHE_SWEEP_HOOK = 'wmwp_page_cache_sweep';
// Evento che prepara le pagine principali (page-cache-prepare.php)
const WMWP_PAGE_CACHE_PREPARE_HOOK = 'wmwp_page_cache_prepare';

/** Fermata dal server, con un file `off` nella cartella delle copie: serve quando il pannello non si apre. */
function wmwp_page_cache_is_stopped(): bool {
	clearstatcache();
	return is_file( wmwp_page_cache_dir() . '/off' );
}

/** Toglie tutto ciò che la cache ha aggiunto: advanced-cache.php, copie ed evento. Il file `off` del server resta. */
function wmwp_page_cache_remove(): void {
	wmwp_page_cache_unwatch();
	wp_clear_scheduled_hook( WMWP_PAGE_CACHE_SWEEP_HOOK );
	wp_clear_scheduled_hook( WMWP_PAGE_CACHE_PREPARE_HOOK );
	// phpcs:disable WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	if ( wmwp_page_cache_has_dropin() ) {
		@unlink( wmwp_page_cache_dropin_file() );
		wmwp_page_cache_forget_compiled( wmwp_page_cache_dropin_file() );
	}
	$dir     = wmwp_page_cache_dir();
	$stopped = wmwp_page_cache_is_stopped();
	if ( is_dir( $dir ) ) {
		// Prima si sposta: le richieste ancora in corso non trovano più la cartella e non ci scrivono mentre si cancella
		@rename( $dir, $dir . '-' . bin2hex( random_bytes( 4 ) ) );
	}
	foreach ( array_merge( [ $dir ], glob( $dir . '-*', GLOB_ONLYDIR ) ?: [] ) as $old ) {
		if ( ! is_dir( $old ) ) {
			continue;
		}
		try {
			$tree = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $old, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
			foreach ( $tree as $item ) {
				$item->isDir() && ! $item->isLink() ? @rmdir( $item->getPathname() ) : @unlink( $item->getPathname() );
			}
		} catch ( UnexpectedValueException $e ) {
			continue; // La sta già cancellando un'altra visita
		}
		@rmdir( $old );
	}
	if ( $stopped && wp_mkdir_p( $dir ) ) {
		wmwp_page_cache_give_back( $dir );
		wmwp_page_cache_write( $dir . '/off', '' );
	}
	// phpcs:enable
	wmwp_page_cache_conf( true );
}
