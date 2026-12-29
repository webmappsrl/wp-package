<?php
// WP Package: cache delle pagine (oc:9252). Scritto dal plugin: non si modifica a mano.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$wmwp_page_cache_dir   = defined( 'WMWP_PAGE_CACHE_DIR' ) ? WMWP_PAGE_CACHE_DIR : WP_CONTENT_DIR . '/cache/wp-package-pages';
$wmwp_page_cache_files = ( defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : WP_CONTENT_DIR . '/plugins' ) . '/%SLUG%/includes/page-cache-';
$wmwp_page_cache_on    = false;
try {
	$wmwp_page_cache_missing = array_filter( [ 'api', 'engine', 'watch', 'serve' ], fn( $part ) => ! is_file( $wmwp_page_cache_files . $part . '.php' ) );
	if ( ! $wmwp_page_cache_missing && ! is_file( $wmwp_page_cache_dir . '/off' ) ) {
		require_once $wmwp_page_cache_files . 'serve.php';
		wmwp_page_cache_serve();
		$wmwp_page_cache_on = true;
	}
} catch ( Throwable $e ) {
	error_log( 'WP Package, cache delle pagine: ' . $e->getMessage() );
	define( 'WMWP_PAGE_CACHE_BROKEN', true ); // Il plugin non lo ricarica
	function_exists( 'wmwp_page_cache_unwatch' ) && wmwp_page_cache_unwatch();
}
if ( ! $wmwp_page_cache_on ) {
	// Spenta dal server, plugin tolto o rotto: nessuno segue le modifiche, quindi le copie di prima non valgono più
	@unlink( $wmwp_page_cache_dir . '/gen' );
}
