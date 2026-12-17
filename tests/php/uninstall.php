<?php
/**
 * Test (oc:9005): l'eliminazione del plugin cancella anche le option e i transient nati con la mappa delle aree, i
 * conteggi della copia delle tracce e le selezioni di POI; con oc:9076 anche data ed esito dell'ultimo indice accettato,
 * che il pannello di aggiornamento mostrerebbe senza la copia. Senza, dopo una reinstallazione wmwp_tracks_counts() e
 * wmwp_poi_selection() restituirebbero dati vecchi senza la copia (R4). Non lancia uninstall.php, che cancella anche
 * lo storico dei percorsi: controlla l'elenco di uninstall-cleanup.php e la cancellazione dei transient per prefisso.
 * Si lancia con: wp eval-file tests/php/uninstall.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Solo nel container locale (oc:9128): i test scrivono nelle option vere del sito, quindi su dev e UAT non partono.
// WMWP_LOCAL_TESTS=1 lo imposta solo l'ambiente locale (per Forestas `compose.local.yml` di wp-forestas)
if ( '1' !== getenv( 'WMWP_LOCAL_TESTS' ) ) {
	echo "FAIL: test non lanciato, manca WMWP_LOCAL_TESTS=1: i test girano solo nel container locale\n";
	exit( 1 );
}

$failures = [];
$check    = function ( bool $ok, string $what ) use ( &$failures ) {
	if ( ! $ok ) {
		$failures[] = $what;
	}
};

require_once dirname( __DIR__, 2 ) . '/uninstall-cleanup.php';

$options = wmwp_uninstall_options();
foreach ( [ WMWP_AREA_MAP_PATHS_OPTION, WMWP_TRACKS_COUNTS_OPTION, WMWP_POI_SELECTIONS_OPTION, WMWP_POI_SEARCH_OPTION, WMWP_TRACKS_COPY_OPTION, WMWP_APP_CONFIG_OPTION, WMWP_APP_OVERLAYS_OPTION, WMWP_APP_OVERLAY_LAYERS_OPTION, WMWP_POI_LAYERS_OPTION, WMWP_DATA_TRACKS_AT_OPTION, WMWP_DATA_TRACKS_RESULT_OPTION ] as $option ) {
	$check( in_array( $option, $options, true ), 'option cancellata all\'eliminazione: ' . $option );
}
$check( in_array( 'wmwp_area_map_missing_', wmwp_uninstall_transient_prefixes(), true ), 'transient della mappa senza overlay fra quelli cancellati' );
// oc:9128: copia di pois.geojson, validatori degli overlay, lucchetto delle letture dal front-end, generazione dei
// controlli dei dettagli della 0.11.0; le copie delle icone (`wmwp_icons` della 0.11.0, `wmwp_icons_v2`)
foreach ( [ WMWP_DETAIL_POIS_COPY_OPTION, WMWP_APP_OVERLAY_STATE_OPTION, WMWP_LIVE_LOCK_OPTION, 'wmwp_detail_check_generation' ] as $option ) {
	$check( in_array( $option, $options, true ), 'option cancellata all\'eliminazione: ' . $option );
}
$check( in_array( 'wmwp_icons', wmwp_uninstall_transient_prefixes(), true ), 'transient delle icone fra quelli cancellati' );
// oc:9135: riga di stato delle segnalazioni e i due segreti, chiave segreta di reCAPTCHA e token dello shard; la chiave
// del sito e la soglia sono impostazioni e restano, come le altre
foreach ( [ WMWP_FORMS_STATUS_OPTION, WMWP_OPTION_RECAPTCHA_SECRET, WMWP_OPTION_FORMS_TOKEN ] as $option ) {
	$check( in_array( $option, $options, true ), 'option cancellata all\'eliminazione: ' . $option );
}
$check( ! in_array( WMWP_OPTION_RECAPTCHA_SITE_KEY, $options, true ), 'chiave del sito di reCAPTCHA conservata' );
$check( in_array( 'wmwp_form_ticket_', wmwp_uninstall_transient_prefixes(), true ), 'lasciapassare delle segnalazioni fra i transient cancellati' );
$check( in_array( 'wmwp_form_logged_', wmwp_uninstall_transient_prefixes(), true ), 'avvisi dello schema già scritti nel log fra i transient cancellati' );

// oc:9179: copie delle recensioni, una option per percorso, e la pausa dopo un errore dello shard
$check( in_array( 'wmwp_reviews_', wmwp_uninstall_transient_prefixes(), true ), 'pausa delle recensioni fra i transient cancellati' );
$check( in_array( 'wmwp_reviews_', wmwp_uninstall_option_prefixes(), true ), 'copie delle recensioni fra le option cancellate per prefisso' );
update_option( 'wmwp_testuninstall_1', 1, false );
update_option( 'wmwp_testuninstall_2', 1, false );
update_option( 'wmwp_testkept', 1, false );
wmwp_uninstall_delete_options( 'wmwp_testuninstall_' );
$check( false === get_option( 'wmwp_testuninstall_1' ) && false === get_option( 'wmwp_testuninstall_2' ) && 1 === (int) get_option( 'wmwp_testkept' ), 'option di un prefisso cancellate, le altre intatte' );
delete_option( 'wmwp_testkept' );

// Cancellazione per prefisso: via i transient del prefisso (valore e scadenza), restano gli altri
set_transient( 'wmwp_area_map_missing_testuninstall', 1, 60 );
set_transient( 'wmwp_other_testuninstall', 1, 60 );
wmwp_uninstall_delete_transients( 'wmwp_area_map_missing_' );
wp_cache_delete( '_transient_wmwp_area_map_missing_testuninstall', 'options' );
wp_cache_delete( 'alloptions', 'options' );
global $wpdb;
$left = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '%wmwp\\_area\\_map\\_missing\\_testuninstall'" );
$check( 0 === $left, 'transient del prefisso cancellati, con la scadenza: ' . $left );
$check( 1 === (int) get_transient( 'wmwp_other_testuninstall' ), 'transient di un altro prefisso intatto' );
delete_transient( 'wmwp_other_testuninstall' );

if ( $failures ) {
	echo 'FAIL: ' . implode( "\nFAIL: ", $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
