<?php
/**
 * Eliminazione del plugin (oc:8983): cancella la tabella dello storico dei percorsi dei dettagli e le sue option, in
 * ogni sito della rete, la copia dei POI per la ricerca (oc:9000), la copia del config.json, gli overlay con le aree, le
 * aree dei POI e lo stato degli indirizzi vecchi (oc:9018), i path della mappa delle aree, i conteggi della copia delle
 * tracce, le selezioni di POI e i transient della mappa (oc:9005), chiavi segrete, stato e lasciapassare dei form
 * (oc:9135) e le copie delle recensioni (oc:9179). L'elenco sta in `uninstall-cleanup.php`. La
 * disattivazione lascia lo storico, così riattivando il plugin c'è ancora; cancella solo la copia dei POI e le sue aree,
 * che si rifanno al primo rinnovo dell'indice.
 *
 * All'eliminazione il plugin non è caricato: nomi della tabella e delle option scritti per esteso, come in
 * `includes/detail-history.php`.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/uninstall-cleanup.php';

$wmwp_uninstall = function () {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS `{$wpdb->prefix}wmwp_detail_paths`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( wmwp_uninstall_options() as $option ) {
		delete_option( $option );
	}
	foreach ( wmwp_uninstall_option_prefixes() as $prefix ) {
		wmwp_uninstall_delete_options( $prefix );
	}
	foreach ( wmwp_uninstall_transient_prefixes() as $prefix ) {
		wmwp_uninstall_delete_transients( $prefix );
	}
};

if ( is_multisite() ) {
	foreach ( get_sites( [ 'fields' => 'ids', 'number' => 0 ] ) as $wmwp_site ) {
		switch_to_blog( (int) $wmwp_site );
		$wmwp_uninstall();
		restore_current_blog();
	}
} else {
	$wmwp_uninstall();
}
