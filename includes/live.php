<?php
/**
 * Letture dal vivo dello shard (oc:9128): config.json, overlay, icone e dettagli si leggono dalla pagina che li usa,
 * con una richiesta condizionale, come fanno le app, invece che da un giro di WP-Cron.
 *
 * Le richieste partono solo nelle pagine del front-end, da `template_redirect` in poi: wp-admin, admin-ajax, REST,
 * WP-Cron e WP-CLI leggono la copia salvata (il config.json passa da `init` in ogni richiesta PHP, con le basi delle
 * pagine delle aree). Ogni file si chiede una volta per richiesta, con timeout di 3 secondi; un host che non risponde
 * non si richiama nella stessa richiesta, così con AWS giù una pagina aspetta al più un timeout, non uno per file. Nelle
 * pagine ogni host ha 3 secondi in tutto: una richiesta ha il tempo che gli resta, e finito quello le altre usano la
 * copia, così anche un host lento, che risponde in 2 secondi a ogni file, non somma i suoi tempi. Più file insieme
 * (i geojson degli overlay) partono in parallelo con wmwp_live_get_many(). Il lavoro che segue un file nuovo lo fa una
 * richiesta alla volta (wmwp_live_lock()); le altre usano la copia.
 *
 * @package wp-package
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WMWP_LIVE_TIMEOUT     = 3;
const WMWP_LIVE_LOCK_OPTION = 'wmwp_live_lock';
// Un lucchetto più vecchio è di una richiesta finita male (errore fatale, timeout di PHP): si riprende
const WMWP_LIVE_LOCK_TTL = MINUTE_IN_SECONDS;

/**
 * Vero se questa richiesta può chiedere i file allo shard: pagina del front-end, da `template_redirect` in poi. Il
 * filter `wmwp_live_requests` cambia l'esito (i test lo forzano a vero in WP-CLI).
 */
function wmwp_live_allowed(): bool {
	$allowed = did_action( 'template_redirect' ) > 0
		&& ! is_admin()
		&& ! wp_doing_ajax()
		&& ! wp_doing_cron()
		&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST )
		&& ! ( defined( 'WP_CLI' ) && WP_CLI );
	/**
	 * Richieste dal vivo allo shard in questa richiesta.
	 *
	 * @param bool $allowed Vero nelle pagine del front-end, da `template_redirect` in poi.
	 */
	return (bool) apply_filters( 'wmwp_live_requests', $allowed );
}

/** Vero la prima volta che una chiave (`config`, `overlays`, `icons`) si usa in questa richiesta. */
function wmwp_live_once( string $key ): bool {
	if ( ! empty( $GLOBALS['wmwp_live']['once'][ $key ] ) ) {
		return false;
	}
	$GLOBALS['wmwp_live']['once'][ $key ] = true;
	return true;
}

/**
 * Azzera lo stato della richiesta, tutto in `$GLOBALS['wmwp_live']`: chiavi già usate, host caduti, tempo per host,
 * dettagli già letti e usciti dalla copia, set delle icone (per i test e per WP-CLI).
 */
function wmwp_live_reset(): void {
	unset( $GLOBALS['wmwp_live'] );
}

/**
 * GET di un file dello shard con richiesta condizionale: `If-None-Match` e `If-Modified-Since` dalla copia, se ci
 * sono. `code` 0 se la richiesta non è riuscita (rete, timeout) o se l'host è già caduto in questa richiesta. Nelle
 * pagine del front-end il timeout è il più piccolo fra `$timeout` e il tempo che resta all'host (WMWP_LIVE_TIMEOUT in
 * tutto); finito quello l'host conta come caduto.
 *
 * @param array<string, mixed>|null $copy Copia salvata, con `etag` e `last_modified`.
 * @return array{code: int, body: string, etag: string, last_modified: string, error: string}
 */
function wmwp_live_get( string $url, ?array $copy, int $timeout = WMWP_LIVE_TIMEOUT ): array {
	$host  = wmwp_live_host( $url );
	$error = '';
	$wait  = wmwp_live_wait( $host, $timeout, $error );
	if ( null === $wait ) {
		wmwp_page_cache_unread( $url, (string) ( $copy['etag'] ?? '' ) );
		return wmwp_live_response( null, $host, $error );
	}
	$start    = microtime( true );
	$response = wp_remote_get(
		wmwp_server_url( $url ),
		[
			'timeout' => $wait,
			'headers' => wmwp_live_headers( $copy ),
		]
	);
	wmwp_live_spend( [ $host ], microtime( true ) - $start );
	return wmwp_live_response( $response, $host );
}

/**
 * GET condizionale fuori dalle regole delle letture dalla pagina: non guarda gli host caduti né il tempo per host, non
 * lo consuma, e un errore non segna l'host giù (review interna di oc:9128). Per `pois.geojson` del giro delle tracce,
 * che ha il suo timeout come la lista di Elasticsearch anche quando lo fa una pagina.
 *
 * @param array<string, mixed>|null $copy Copia salvata, con `etag` e `last_modified`.
 * @return array{code: int, body: string, etag: string, last_modified: string, error: string}
 */
function wmwp_conditional_get( string $url, ?array $copy, int $timeout ): array {
	$response = wp_remote_get(
		wmwp_server_url( $url ),
		[
			'timeout' => $timeout,
			'headers' => wmwp_live_headers( $copy ),
		]
	);
	return wmwp_live_result( $response );
}

/**
 * Motivo di una lettura non riuscita, per il log: l'errore di rete, o il codice HTTP.
 *
 * @param array{code: int, error: string} $result Risultato di wmwp_live_get() o di wmwp_conditional_get().
 */
function wmwp_live_error_text( array $result ): string {
	return 0 === (int) $result['code'] ? (string) $result['error'] : 'HTTP ' . (int) $result['code'];
}

/**
 * Più GET condizionali allo shard insieme, in parallelo (review finale di oc:9128): per ogni indirizzo vale quello che
 * fa wmwp_live_get() (validatori dalla copia, host caduti, tempo in tutto per host nelle pagine), ma la pagina aspetta
 * la risposta più lenta invece della somma. WordPress non ha una richiesta in parallelo: si usa
 * WpOrg\Requests\Requests::request_multiple(), con gli argomenti e i filtri di wp_remote_get() (`http_request_args`,
 * `pre_http_request`, che può dare la risposta come nei test, il blocco di WP_HTTP_BLOCK_EXTERNAL, `https_ssl_verify`, il
 * proxy di WordPress, `http_api_debug`, `http_response`).
 *
 * @param array<string, array<string, mixed>|null> $copies Copia salvata per indirizzo, con `etag` e `last_modified`.
 * @return array<string, array{code: int, body: string, etag: string, last_modified: string, error: string}>
 */
function wmwp_live_get_many( array $copies, int $timeout = WMWP_LIVE_TIMEOUT ): array {
	$results  = [];
	$requests = [];
	$hosts    = [];
	$start    = microtime( true );
	foreach ( $copies as $url => $copy ) {
		$url   = (string) $url;
		$host  = wmwp_live_host( $url );
		$error = '';
		$wait  = wmwp_live_wait( $host, $timeout, $error );
		if ( null === $wait ) {
			wmwp_page_cache_unread( $url, (string) ( $copy['etag'] ?? '' ) );
			$results[ $url ] = wmwp_live_response( null, $host, $error );
			continue;
		}
		$hosts[]          = $host;
		$target           = wmwp_server_url( $url );
		$requests[ $url ] = [
			'url'  => $target,
			'args' => wmwp_live_request_args( $target, $wait, wmwp_live_headers( is_array( $copy ) ? $copy : null ) ),
		];
	}
	// Le risposte si leggono solo dopo che sono partite tutte le richieste: un errore di una non ferma le altre, che
	// sono già in viaggio
	$responses = [];
	$send      = [];
	foreach ( $requests as $url => $request ) {
		$pre = apply_filters( 'pre_http_request', false, $request['args'], $request['url'] );
		if ( false !== $pre ) {
			$responses[ $url ] = $pre;
			continue;
		}
		// Richieste bloccate dal sito (WP_HTTP_BLOCK_EXTERNAL, WP_ACCESSIBLE_HOSTS), come in WP_Http::request()
		if ( _wp_http_get_object()->block_request( $request['url'] ) ) {
			/* translators: %s: URL to which the HTTP request was blocked. */
			$responses[ $url ] = new WP_Error( 'http_request_not_executed', sprintf( __( 'User has blocked requests through HTTP to the URL: %s.' ), $request['url'] ) ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- la stessa stringa di WordPress
			do_action( 'http_api_debug', $responses[ $url ], 'response', 'WpOrg\Requests\Requests', $request['args'], $request['url'] );
			continue;
		}
		$send[ $url ] = [
			'url'     => $request['url'],
			'headers' => (array) $request['args']['headers'],
			'data'    => [],
			'type'    => WpOrg\Requests\Requests::GET,
			'options' => wmwp_live_requests_options( $request['url'], $request['args'] ),
		];
	}
	if ( $send ) {
		mbstring_binary_safe_encoding();
		$raw = WpOrg\Requests\Requests::request_multiple( $send );
		reset_mbstring_encoding();
		foreach ( $send as $url => $request ) {
			$item = $raw[ $url ] ?? null;
			if ( $item instanceof WpOrg\Requests\Response ) {
				$http     = new WP_HTTP_Requests_Response( $item );
				$response = $http->to_array();
				$response['http_response'] = $http;
			} else {
				$response = new WP_Error( 'http_request_failed', $item instanceof Exception ? $item->getMessage() : 'nessuna risposta' );
			}
			$args = $requests[ $url ]['args'];
			do_action( 'http_api_debug', $response, 'response', 'WpOrg\Requests\Requests', $args, $request['url'] );
			if ( ! is_wp_error( $response ) ) {
				$response = apply_filters( 'http_response', $response, $args, $request['url'] );
			}
			$responses[ $url ] = $response;
		}
	}
	foreach ( $responses as $url => $response ) {
		$results[ $url ] = wmwp_live_response( $response, wmwp_live_host( (string) $url ) );
	}
	// In parallelo ogni host ha aspettato quanto tutto il giro
	wmwp_live_spend( array_unique( $hosts ), microtime( true ) - $start );
	$ordered = [];
	foreach ( array_keys( $copies ) as $url ) {
		$ordered[ (string) $url ] = $results[ (string) $url ];
	}
	return $ordered;
}

/** Host di un indirizzo in minuscolo, la chiave degli host caduti e del tempo per host. */
function wmwp_live_host( string $url ): string {
	return strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
}

/**
 * Secondi che una richiesta all'host può aspettare: null, con il motivo in `$error`, se l'host è caduto in questa
 * richiesta o se nella pagina ha finito i suoi WMWP_LIVE_TIMEOUT secondi (da qui conta come caduto).
 */
function wmwp_live_wait( string $host, int $timeout, string &$error ): ?float {
	if ( '' !== $host && ! empty( $GLOBALS['wmwp_live']['down'][ $host ] ) ) {
		$error = 'host non raggiungibile in questa richiesta';
		return null;
	}
	$wait = (float) $timeout;
	if ( '' !== $host && wmwp_live_allowed() ) {
		$left = WMWP_LIVE_TIMEOUT - (float) ( $GLOBALS['wmwp_live']['spent'][ $host ] ?? 0 );
		if ( $left <= 0 ) {
			$GLOBALS['wmwp_live']['down'][ $host ] = true;
			$error                                 = 'tempo della pagina per questo host finito';
			return null;
		}
		$wait = min( $wait, $left );
	}
	return $wait;
}

/**
 * Nelle pagine del front-end aggiunge il tempo aspettato a ogni host (fuori dalle pagine non si conta: il cron legge
 * fino a 100 dettagli di fila).
 *
 * @param string[] $hosts Host della richiesta.
 */
function wmwp_live_spend( array $hosts, float $seconds ): void {
	if ( ! wmwp_live_allowed() ) {
		return;
	}
	foreach ( $hosts as $host ) {
		if ( '' !== $host ) {
			$GLOBALS['wmwp_live']['spent'][ $host ] = (float) ( $GLOBALS['wmwp_live']['spent'][ $host ] ?? 0 ) + $seconds;
		}
	}
}

/**
 * Intestazioni condizionali dalla copia: `If-None-Match` con l'ETag e `If-Modified-Since` con la data, se ci sono.
 *
 * @param array<string, mixed>|null $copy Copia salvata, con `etag` e `last_modified`.
 * @return array<string, string>
 */
function wmwp_live_headers( ?array $copy ): array {
	$headers = [];
	if ( '' !== (string) ( $copy['etag'] ?? '' ) ) {
		$headers['If-None-Match'] = (string) $copy['etag'];
	}
	if ( '' !== (string) ( $copy['last_modified'] ?? '' ) ) {
		$headers['If-Modified-Since'] = (string) $copy['last_modified'];
	}
	return $headers;
}

/**
 * Risultato di una lettura dalla risposta di WordPress (array, WP_Error, o null se la richiesta non è partita, con il
 * motivo): con un WP_Error l'host conta come caduto per il resto della richiesta.
 *
 * @param array<string, mixed>|WP_Error|null $response Risposta, come quella di wp_remote_get().
 * @return array{code: int, body: string, etag: string, last_modified: string, error: string}
 */
function wmwp_live_response( $response, string $host, string $error = '' ): array {
	if ( is_wp_error( $response ) && '' !== $host ) {
		$GLOBALS['wmwp_live']['down'][ $host ] = true;
	}
	return wmwp_live_result( $response, $error );
}

/**
 * Risultato di una lettura dalla risposta di WordPress, senza toccare lo stato della richiesta: `code` 0 con il motivo
 * in `error` se la richiesta non è riuscita.
 *
 * @param array<string, mixed>|WP_Error|null $response Risposta, come quella di wp_remote_get().
 * @return array{code: int, body: string, etag: string, last_modified: string, error: string}
 */
function wmwp_live_result( $response, string $error = '' ): array {
	$result = [
		'code'          => 0,
		'body'          => '',
		'etag'          => '',
		'last_modified' => '',
		'error'         => $error,
	];
	if ( is_wp_error( $response ) ) {
		$result['error'] = $response->get_error_message();
		return $result;
	}
	if ( ! is_array( $response ) ) {
		return $result;
	}
	$result['code']          = (int) wp_remote_retrieve_response_code( $response );
	$result['body']          = (string) wp_remote_retrieve_body( $response );
	$result['etag']          = (string) wp_remote_retrieve_header( $response, 'etag' );
	$result['last_modified'] = (string) wp_remote_retrieve_header( $response, 'last-modified' );
	return $result;
}

/**
 * Argomenti di una GET come li prepara wp_remote_get() (gli stessi predefiniti e il filtro `http_request_args`), per
 * le richieste in parallelo.
 *
 * @param array<string, string> $headers Intestazioni della richiesta.
 * @return array<string, mixed>
 */
function wmwp_live_request_args( string $url, float $timeout, array $headers ): array {
	$args = [
		'method'              => 'GET',
		'timeout'             => $timeout,
		'redirection'         => (int) apply_filters( 'http_request_redirection_count', 5, $url ),
		'httpversion'         => (string) apply_filters( 'http_request_version', '1.0', $url ),
		'user-agent'          => (string) apply_filters( 'http_headers_useragent', 'WordPress/' . get_bloginfo( 'version' ) . '; ' . get_bloginfo( 'url' ), $url ),
		'reject_unsafe_urls'  => false,
		'blocking'            => true,
		'headers'             => $headers,
		'cookies'             => [],
		'body'                => null,
		'compress'            => false,
		'decompress'          => true,
		'sslverify'           => true,
		'sslcertificates'     => ABSPATH . WPINC . '/certificates/ca-bundle.crt',
		'stream'              => false,
		'filename'            => null,
		'limit_response_size' => null,
	];
	return (array) apply_filters( 'http_request_args', $args, $url );
}

/**
 * Opzioni di Requests per una richiesta in parallelo, come le prepara WP_Http::request(): timeout (anche quello della
 * connessione), user agent, redirect (con gli hook di WordPress sui redirect), certificati con `https_ssl_verify`, proxy
 * di WordPress, hook di WordPress (`http_api_curl`).
 *
 * @param array<string, mixed> $args Argomenti di wmwp_live_request_args().
 * @return array<string, mixed>
 */
function wmwp_live_requests_options( string $url, array $args ): array {
	$options = [
		'timeout'         => (float) $args['timeout'],
		'connect_timeout' => (float) $args['timeout'],
		'useragent'       => (string) $args['user-agent'],
		'blocking'        => true,
		'hooks'           => new WP_HTTP_Requests_Hooks( $url, $args ),
	];
	// Redirect come in un browser, e controllati se la richiesta lo chiede, come in WP_Http::request()
	$options['hooks']->register( 'requests.before_redirect', [ 'WP_Http', 'browser_redirect_compatibility' ] );
	if ( ! empty( $args['reject_unsafe_urls'] ) ) {
		$options['hooks']->register( 'requests.before_redirect', [ 'WP_Http', 'validate_redirects' ] );
	}
	if ( empty( $args['redirection'] ) ) {
		$options['follow_redirects'] = false;
	} else {
		$options['redirects'] = (int) $args['redirection'];
	}
	if ( empty( $args['sslverify'] ) ) {
		$options['verify']     = false;
		$options['verifyname'] = false;
	} else {
		$options['verify'] = $args['sslcertificates'];
	}
	$options['verify'] = apply_filters( 'https_ssl_verify', $options['verify'], $url );
	$proxy             = new WP_HTTP_Proxy();
	if ( $proxy->is_enabled() && $proxy->send_through_proxy( $url ) ) {
		$options['proxy'] = new WpOrg\Requests\Proxy\Http( $proxy->host() . ':' . $proxy->port() );
		if ( $proxy->use_authentication() ) {
			$options['proxy']->use_authentication = true;
			$options['proxy']->user               = $proxy->username();
			$options['proxy']->pass               = $proxy->password();
		}
	}
	return $options;
}

/**
 * Esegue un lavoro con il lucchetto delle letture dal vivo: falso, senza eseguirlo, se un'altra richiesta lo tiene.
 * Il lucchetto è una riga della tabella delle option inserita con `INSERT IGNORE` (atomica: la prende una richiesta
 * sola) e letta senza la cache delle option; il valore è l'ora più un segno di questa richiesta. Si rilascia anche con
 * un'eccezione, e solo se è ancora suo: un lavoro di più di WMWP_LIVE_LOCK_TTL secondi non cancella il lucchetto che
 * un'altra richiesta ha ripreso (review interna di oc:9128).
 */
function wmwp_live_lock( callable $work ): bool {
	global $wpdb;
	$token = (string) time() . ':' . wp_generate_password( 12, false );
	$take  = function () use ( $wpdb, $token ): bool {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- lucchetto atomico, fuori dalla cache delle option
		return 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", WMWP_LIVE_LOCK_OPTION, $token ) );
	};
	if ( ! $take() ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", WMWP_LIVE_LOCK_OPTION ) );
		if ( null !== $held && (int) $held > time() - WMWP_LIVE_LOCK_TTL ) {
			return false;
		}
		if ( null !== $held ) {
			// Solo il lucchetto vecchio letto qui: se un'altra richiesta l'ha già ripreso, il suo resta
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", WMWP_LIVE_LOCK_OPTION, (string) $held ) );
		}
		if ( ! $take() ) {
			return false;
		}
	}
	try {
		$work();
	} finally {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", WMWP_LIVE_LOCK_OPTION, $token ) );
	}
	return true;
}
