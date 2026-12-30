<?php
/*
Plugin Name: WP Package
Plugin URI: https://github.com/webmappsrl/wp-package
Description: Unified site search and detail pages for Webmapp shards: tracks and POIs from the shard APIs, sources added by the theme.
Version: 0.17.0
Author: Webmapp
Author URI: https://webmapp.it
License: GPL2
Text Domain: wp-package
Domain Path: /languages
Requires at least: 6.3
Requires PHP: 7.4
*/

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WMWP_VERSION', '0.17.0' );
define( 'WMWP_PATH', plugin_dir_path( __FILE__ ) );
define( 'WMWP_URL', plugin_dir_url( __FILE__ ) );

require_once WMWP_PATH . 'includes/i18n.php';
require_once WMWP_PATH . 'includes/settings.php';
require_once WMWP_PATH . 'includes/http.php';
require_once WMWP_PATH . 'includes/live.php';
require_once WMWP_PATH . 'includes/detail-history.php';
require_once WMWP_PATH . 'includes/detail-index.php';
require_once WMWP_PATH . 'includes/detail-base.php';
require_once WMWP_PATH . 'includes/detail-route.php';
require_once WMWP_PATH . 'includes/detail-render.php';
require_once WMWP_PATH . 'includes/detail-data.php';
require_once WMWP_PATH . 'includes/app-config.php';
require_once WMWP_PATH . 'includes/app-filters.php';
require_once WMWP_PATH . 'includes/app-overlays.php';
require_once WMWP_PATH . 'includes/data-refresh.php';
require_once WMWP_PATH . 'includes/page-cache-api.php';
// Un errore nel codice della cache, o un suo file che manca, non ferma il sito (oc:9252)
$wmwp_page_cache_files = [ WMWP_PATH . 'includes/page-cache-engine.php', WMWP_PATH . 'includes/page-cache-watch.php', WMWP_PATH . 'includes/page-cache-prepare.php', WMWP_PATH . 'includes/page-cache.php' ];
if ( ! defined( 'WMWP_PAGE_CACHE_BROKEN' ) && $wmwp_page_cache_files === array_filter( $wmwp_page_cache_files, 'is_file' ) ) {
	try {
		foreach ( $wmwp_page_cache_files as $wmwp_page_cache_file ) {
			require_once $wmwp_page_cache_file;
		}
	} catch ( Throwable $e ) {
		error_log( 'WP Package, cache delle pagine: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
	}
}
require_once WMWP_PATH . 'includes/photo-credits.php';
require_once WMWP_PATH . 'includes/image-framing.php';
require_once WMWP_PATH . 'includes/rich-text.php';
require_once WMWP_PATH . 'includes/area-map.php';
require_once WMWP_PATH . 'includes/area-pages.php';
require_once WMWP_PATH . 'includes/status.php';
require_once WMWP_PATH . 'includes/detail-status.php';
require_once WMWP_PATH . 'includes/detail-seo.php';
require_once WMWP_PATH . 'includes/detail-wpml.php';
require_once WMWP_PATH . 'includes/icons.php';
require_once WMWP_PATH . 'includes/term-list.php';
require_once WMWP_PATH . 'includes/class-wmwp-detail-sitemap-provider.php';
require_once WMWP_PATH . 'includes/search.php';
require_once WMWP_PATH . 'includes/search-pois.php';
require_once WMWP_PATH . 'includes/tracks-copy.php';
require_once WMWP_PATH . 'includes/grid.php';
require_once WMWP_PATH . 'includes/map.php';

// Comando dello storico dei percorsi dei dettagli: `wp wmwp detail-paths list|forget` (oc:8983)
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once WMWP_PATH . 'includes/class-wmwp-detail-paths-command.php';
	WP_CLI::add_command( 'wmwp detail-paths', 'WMWP_Detail_Paths_Command' );
	// Copia delle tracce delle griglie, per le prove: `wp wmwp tracks-copy load|refresh` (oc:9003)
	require_once WMWP_PATH . 'includes/class-wmwp-tracks-copy-command.php';
	WP_CLI::add_command( 'wmwp tracks-copy', 'WMWP_Tracks_Copy_Command' );
	// Cache delle pagine: `wp wmwp page-cache on|off|clear|status` (oc:9252)
	if ( function_exists( 'wmwp_page_cache_sync' ) ) {
		require_once WMWP_PATH . 'includes/class-wmwp-page-cache-command.php';
		WP_CLI::add_command( 'wmwp page-cache', 'WMWP_Page_Cache_Command' );
	}
}

// Alla disattivazione il plugin toglie gli eventi cron dei dati che pianifica (indice dei dettagli e quelli del tema nel
// pannello di aggiornamento, oc:9076): con le ricorrenze `wmwp_every_*` che a plugin spento WordPress non conosce più;
// il tema, senza il pannello, ripianifica i suoi. Toglie anche l'evento del config.json della 0.11.0, che la pulizia di
// data-refresh.php toglie già al primo caricamento dopo l'aggiornamento (oc:9128)
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( WMWP_DETAIL_CRON_HOOK );
		wp_clear_scheduled_hook( WMWP_APP_CONFIG_CRON_HOOK ); // Evento della 0.11.0
		foreach ( wmwp_data_sources() as $source ) {
			if ( null !== $source['hook'] ) {
				wp_clear_scheduled_hook( $source['hook'] );
			}
		}
		// La copia dei POI per la ricerca, e le aree dei POI che ne derivano, si rifanno al primo rinnovo dell'indice
		// (oc:9000, oc:9018)
		delete_option( WMWP_POI_SEARCH_OPTION );
		delete_option( WMWP_TRACKS_COPY_OPTION );
		delete_option( WMWP_POI_LAYERS_OPTION );
		// Copie delle pagine e advanced-cache.php (oc:9252); l'interruttore resta com'è, per quando il plugin torna
		if ( function_exists( 'wmwp_page_cache_deactivate' ) ) {
			wmwp_page_cache_deactivate();
		}
	}
);
