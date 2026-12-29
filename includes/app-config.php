<?php
/**
 * Il config.json dell'app (oc:9018), lo stesso che legge la webapp: una copia sola per mappa e ricerca.
 *
 * Si legge dalla copia su AWS (`<aws_api>/<app>/config.json`) con una richiesta condizionale (`If-None-Match`,
 * `If-Modified-Since`) dalla prima pagina del front-end che lo usa, una volta per richiesta, come fanno le app
 * (oc:9128): se il file non è cambiato AWS risponde 304, e non si scrive niente. wp-admin, REST, WP-Cron e WP-CLI
 * leggono la copia senza chiamare (includes/live.php). Un file nuovo lo lavora una richiesta alla volta, con il
 * lucchetto: copia, overlay e aree, poi l'azione `wmwp_data_config_refreshed`. Un errore lascia l'ultima copia buona e
 * lo scrive nel log. La copia sta in un'option (`WMWP_APP_CONFIG_OPTION`) con l'indirizzo da cui viene: cambiando shard
 * o app la copia vecchia non vale più; quella della 0.11.0, scaricata dallo shard, vale finché una pagina non la
 * rinnova.
 *
 * @package wp-package
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WMWP_APP_CONFIG_OPTION = 'wmwp_app_config_v2';
// Evento WP-Cron delle versioni fino alla 0.11.0: resta solo per toglierlo dai siti aggiornati (wmwp_data_legacy_cleanup())
const WMWP_APP_CONFIG_CRON_HOOK = 'wmwp_app_config_refresh';

/** Indirizzo del config.json dell'app configurata su AWS, la stessa copia che legge la webapp ('' senza AWS o app). */
function wmwp_app_config_url(): string {
	$aws    = wmwp_configured_api_urls()['aws_api'];
	$app_id = (int) get_option( WMWP_OPTION_APP_ID, 0 );
	return ( '' !== $aws && $app_id > 0 ) ? $aws . '/' . $app_id . '/config.json' : '';
}

/** Indirizzo da cui scaricava il config.json la 0.11.0 (API dello shard): la sua copia vale finché non si rinnova. */
function wmwp_app_config_legacy_url(): string {
	$origin = wmwp_configured_api_urls()['origin'];
	$app_id = (int) get_option( WMWP_OPTION_APP_ID, 0 );
	return ( '' !== $origin && $app_id > 0 ) ? $origin . '/api/app/webmapp/' . $app_id . '/config.json' : '';
}

/**
 * Ultima copia buona del config.json dell'app configurata; null se non c'è. Nella prima lettura di una pagina del
 * front-end la rinnova prima con una richiesta condizionale (wmwp_app_config_sync()).
 */
function wmwp_app_config(): ?array {
	$url = wmwp_app_config_url();
	if ( '' === $url ) {
		return null;
	}
	if ( wmwp_live_allowed() && wmwp_live_once( 'config' ) ) {
		wmwp_app_config_sync();
	}
	$stored = get_option( WMWP_APP_CONFIG_OPTION, null );
	$known  = [ $url, wmwp_app_config_legacy_url() ];
	if ( is_array( $stored ) && in_array( (string) ( $stored['url'] ?? '' ), $known, true ) && is_array( $stored['config'] ?? null ) ) {
		// La pagina nasce dalla copia, anche quando in questo momento la sta rinnovando un'altra richiesta (oc:9252)
		wmwp_page_cache_source( wmwp_server_url( (string) $stored['url'] ), $stored['config'], (string) ( $stored['etag'] ?? '' ) );
		return $stored['config'];
	}
	return null;
}

/**
 * Ogni pagina legge il config.json all'avvio, per le basi degli indirizzi, ma lo rinnova solo se poi lo usa. Se il controllo della
 * cache delle pagine ne ha visto uno nuovo lo rinnova anche una pagina che non lo mostra (oc:9252).
 */
function wmwp_app_config_follow(): void {
	if ( ! wmwp_page_cache_is_computing() ) {
		return;
	}
	$stored = get_option( WMWP_APP_CONFIG_OPTION, null );
	if ( is_array( $stored ) && wmwp_page_cache_is_outdated( wmwp_server_url( (string) ( $stored['url'] ?? '' ) ) ) ) {
		wmwp_app_config();
	}
}
add_action( 'template_redirect', 'wmwp_app_config_follow', 0 );

/**
 * Rinnovo dalla pagina, una richiesta alla volta: con un config.json nuovo si aggiornano overlay e aree e parte
 * `wmwp_data_config_refreshed`. Con il lucchetto di un'altra richiesta non fa niente: la pagina usa la copia.
 */
function wmwp_app_config_sync(): void {
	wmwp_live_lock(
		function (): void {
			if ( 'new' !== wmwp_app_config_fetch() ) {
				return;
			}
			// Overlay e aree seguono il config nuovo: nella stessa richiesta non si richiedono una seconda volta
			wmwp_live_once( 'overlays' );
			wmwp_app_overlays_refresh();
			/** Configurazione rinnovata: arrivato un config.json nuovo, overlay e aree aggiornati (oc:9076, oc:9128). */
			do_action( 'wmwp_data_config_refreshed' );
		}
	);
}

/**
 * Richiesta condizionale del config.json su AWS: `new` (200 con `MAP`, copia salvata), `same` (304: niente da
 * scrivere) o `error` (AWS non risponde o risponde male: la copia di prima resta, e il motivo va nel log). I
 * validatori valgono solo per una copia dello stesso indirizzo.
 */
function wmwp_app_config_fetch(): string {
	$url = wmwp_app_config_url();
	if ( '' === $url ) {
		return 'error';
	}
	$stored = get_option( WMWP_APP_CONFIG_OPTION, null );
	$same   = is_array( $stored ) && $url === ( $stored['url'] ?? '' ) && is_array( $stored['config'] ?? null );
	$result = wmwp_live_get( $url, $same ? $stored : null );
	if ( 304 === $result['code'] && $same ) {
		return 'same';
	}
	$config = 200 === $result['code'] ? json_decode( $result['body'], true ) : null;
	// Un JSON senza `MAP` (es. un errore con stato 200) non è un config.json: resta la copia di prima
	if ( ! is_array( $config ) || ! is_array( $config['MAP'] ?? null ) ) {
		error_log( 'WP Package: config.json dell\'app non disponibile da ' . $url . ' (' . wmwp_live_error_text( $result ) . '), resta la copia di prima' );
		return 'error';
	}
	update_option(
		WMWP_APP_CONFIG_OPTION,
		[
			'url'           => $url,
			'config'        => $config,
			'etag'          => $result['etag'],
			'last_modified' => $result['last_modified'],
		],
		false
	);
	return 'new';
}

/**
 * Box `horizontal_scroll` della `HOME` del config.json (oc:9091), la stessa fonte dei caroselli della home di
 * webmapp-app e wm-webapp: nell'ordine della `HOME`, ognuno con `item_type` (`activities`, `poi_types`, l'identifier di
 * una famiglia di tassonomia…), `title` e gli elementi. Un elemento resta se ha un `res`; `title` passa così com'è
 * (oggetto per lingua o stringa: si legge con wmwp_text()), `image_url` è sempre una stringa, anche vuota. Il plugin non
 * conosce gli `item_type`: quali box usare e come disegnarli lo decide il tema. Legge la copia (wmwp_app_config()): senza
 * copia o senza `HOME` restituisce un elenco vuoto.
 *
 * @return list<array{item_type: string, title: mixed, items: list<array{res: string, title: mixed, image_url: string}>}>
 */
function wmwp_app_home_scrolls(): array {
	$home    = wmwp_app_config()['HOME'] ?? null;
	$scrolls = [];
	foreach ( is_array( $home ) ? $home : [] as $box ) {
		if ( ! is_array( $box ) || 'horizontal_scroll' !== ( $box['box_type'] ?? null ) ) {
			continue;
		}
		$items = [];
		foreach ( is_array( $box['items'] ?? null ) ? $box['items'] : [] as $item ) {
			if ( ! is_array( $item ) || ! is_string( $item['res'] ?? null ) || '' === $item['res'] ) {
				continue;
			}
			$title   = $item['title'] ?? '';
			$items[] = [
				'res'       => $item['res'],
				'title'     => is_array( $title ) || is_string( $title ) ? $title : '',
				'image_url' => is_string( $item['image_url'] ?? null ) ? $item['image_url'] : '',
			];
		}
		$title     = $box['title'] ?? '';
		$scrolls[] = [
			'item_type' => is_scalar( $box['item_type'] ?? null ) ? (string) $box['item_type'] : '',
			'title'     => is_array( $title ) || is_string( $title ) ? $title : '',
			'items'     => $items,
		];
	}
	return $scrolls;
}

/**
 * Il primo box `horizontal_scroll` della `HOME` con quell'`item_type`, come fa la webapp (oc:9091); null se non c'è.
 *
 * @return array{item_type: string, title: mixed, items: list<array{res: string, title: mixed, image_url: string}>}|null
 */
function wmwp_app_home_scroll( string $item_type ): ?array {
	foreach ( wmwp_app_home_scrolls() as $scroll ) {
		if ( $item_type === $scroll['item_type'] ) {
			return $scroll;
		}
	}
	return null;
}
