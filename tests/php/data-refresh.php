<?php
/**
 * Test (oc:9076): aggiornamento dei dati dello shard dalla dashboard. Elenco dei dati con i predefiniti e quelli
 * aggiunti dal tema, intervalli ammessi (il più vicino se il valore non è ammesso), pianificazione WP-Cron che
 * riallinea solo l'evento ricorrente, un aggiornamento per dato alla volta, esiti dei quattro dati del plugin (shard
 * finto con pre_http_request), sezione delle impostazioni e azione «Aggiorna ora».
 * Si lancia con: wp eval-file tests/php/data-refresh.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Rimette opzioni, transient ed eventi WP-Cron com'erano, anche dopo un
 * errore.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$failures = [];
$check    = function ( bool $ok, string $what ) use ( &$failures ) {
	if ( ! $ok ) {
		$failures[] = $what;
	}
};

foreach ( [ 'wmwp_data_sources', 'wmwp_data_interval', 'wmwp_data_schedule_name', 'wmwp_data_schedule', 'wmwp_data_run' ] as $function ) {
	if ( ! function_exists( $function ) ) {
		echo "FAIL: {$function} non esiste\n";
		exit( 1 );
	}
}

// Opzioni, transient ed eventi rimessi com'erano alla fine, anche se il test si interrompe
$saved_options = [];
foreach ( [ WMWP_DATA_INTERVALS_OPTION, WMWP_DETAIL_CHECK_GENERATION_OPTION, WMWP_DATA_TRACKS_RESULT_OPTION, WMWP_DATA_TRACKS_AT_OPTION, WMWP_APP_CONFIG_OPTION, WMWP_APP_CONFIG_FAILED_OPTION, WMWP_APP_OVERLAYS_OPTION, WMWP_APP_OVERLAY_LAYERS_OPTION, WMWP_POI_LAYERS_OPTION, WMWP_AREA_MAP_PATHS_OPTION, WMWP_DETAIL_REJECTS_OPTION, WMWP_DETAIL_REBUILT_AT ] as $option ) {
	$saved_options[ $option ] = get_option( $option, null );
}
$saved_transients = [];
foreach ( [ 'wmwp_data_lock_tracks', 'wmwp_data_lock_config', WMWP_ICONS_CACHE_KEY, WMWP_DETAIL_INDEX_LOCK ] as $transient ) {
	$saved_transients[ $transient ] = get_transient( $transient );
}
$saved_cron = _get_cron_array();
$saved_user = get_current_user_id();
$restore    = function () use ( $saved_options, $saved_transients, $saved_cron, $saved_user ) {
	wp_set_current_user( $saved_user );
	foreach ( $saved_options as $option => $value ) {
		null === $value ? delete_option( $option ) : update_option( $option, $value, false );
	}
	foreach ( $saved_transients as $transient => $value ) {
		false === $value ? delete_transient( $transient ) : set_transient( $transient, $value, DAY_IN_SECONDS );
	}
	_set_cron_array( is_array( $saved_cron ) ? $saved_cron : [] );
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore ) {
		$restore();
		echo 'FAIL: errore nel test: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);

// 1. Elenco dei dati, predefiniti uguali ai tempi di prima, voce aggiunta dal tema
delete_option( WMWP_DATA_INTERVALS_OPTION );
$sources = wmwp_data_sources();
foreach ( [ 'tracks' => 3600, 'config' => 3600, 'details' => 60, 'icons' => 86400 ] as $id => $default ) {
	$check( isset( $sources[ $id ] ) && $default === (int) $sources[ $id ]['default'] && $default === wmwp_data_interval( $id ), "{$id}: predefinito {$default}" );
	$check( isset( $sources[ $id ] ) && is_callable( $sources[ $id ]['refresh'] ) && is_callable( $sources[ $id ]['last'] ) && in_array( $default, $sources[ $id ]['intervals'], true ), "{$id}: refresh, last e predefinito fra gli ammessi" );
}
$check( WMWP_DETAIL_CRON_HOOK === $sources['tracks']['hook'] && WMWP_APP_CONFIG_CRON_HOOK === $sources['config']['hook'] && null === $sources['details']['hook'] && null === $sources['icons']['hook'], 'eventi dei dati del plugin' );
$check( [ 900, 1800, 3600, 7200, 21600, 43200, 86400 ] === $sources['tracks']['intervals'] && [ 60, 300, 900 ] === $sources['details']['intervals'], 'intervalli ammessi di percorsi e dettagli' );
$theme_source = function ( array $list ): array {
	$list['test-theme'] = [
		'label'       => 'Test',
		'description' => '',
		'hook'        => 'wmwp_test_theme_refresh',
		'default'     => 1000,
		'intervals'   => [ 900, 1800 ],
		'refresh'     => fn() => [ 'status' => 'ok', 'message' => '' ],
		'last'        => fn() => null,
	];
	return $list;
};
add_filter( 'wmwp_data_sources', $theme_source );
$check( isset( wmwp_data_sources()['test-theme'] ), 'voce aggiunta dal tema' );
$check( 900 === wmwp_data_interval( 'test-theme' ), 'predefinito del tema fuori elenco: il più vicino ammesso' );
remove_filter( 'wmwp_data_sources', $theme_source );

// 2. Intervalli salvati: ammesso, fuori elenco (il più vicino), mancante
update_option( WMWP_DATA_INTERVALS_OPTION, [ 'tracks' => 900, 'config' => 1000, 'details' => 86400 ], false );
$check( 900 === wmwp_data_interval( 'tracks' ), 'intervallo ammesso salvato' );
$check( 900 === wmwp_data_interval( 'config' ), 'fuori elenco: il più vicino ammesso' );
$check( 900 === wmwp_data_interval( 'details' ), 'dettagli: mai oltre 15 minuti' );
$check( 86400 === wmwp_data_interval( 'icons' ), 'mancante: predefinito' );
$check( 0 === wmwp_data_interval( 'nessun-dato' ), 'dato sconosciuto: 0' );
$check( 'wmwp_every_900' === wmwp_data_schedule_name( 900 ) && isset( wp_get_schedules()['wmwp_every_900'] ) && 900 === (int) wp_get_schedules()['wmwp_every_900']['interval'], 'ricorrenza registrata' );

// 3. Pianificazione: l'evento orario di prima passa al nuovo intervallo, un evento singolo dello stesso hook resta
wp_clear_scheduled_hook( WMWP_DETAIL_CRON_HOOK );
wp_schedule_event( time() + 600, 'hourly', WMWP_DETAIL_CRON_HOOK );
// Fuori dalla finestra di 10 minuti in cui WordPress rifiuta un evento singolo uguale a uno esistente
wp_schedule_single_event( time() + 2 * HOUR_IN_SECONDS, WMWP_DETAIL_CRON_HOOK );
$events = function ( string $hook ): array {
	$found = [];
	foreach ( (array) _get_cron_array() as $time => $hooks ) {
		foreach ( (array) ( $hooks[ $hook ] ?? [] ) as $event ) {
			$found[] = [ 'time' => (int) $time, 'schedule' => $event['schedule'] ];
		}
	}
	return $found;
};
wmwp_data_schedule();
$after     = $events( WMWP_DETAIL_CRON_HOOK );
$recurring = array_values( array_filter( $after, fn( $e ) => false !== $e['schedule'] ) );
$single    = array_values( array_filter( $after, fn( $e ) => false === $e['schedule'] ) );
$check( 1 === count( $recurring ) && 'wmwp_every_900' === $recurring[0]['schedule'], 'evento ricorrente riallineato: ' . wp_json_encode( $after ) );
$check( 1 === count( $single ), 'evento singolo lasciato' );
wmwp_data_schedule();
$check( $after === $events( WMWP_DETAIL_CRON_HOOK ), 'secondo giro: nessuna modifica' );
$check( 1 === count( $events( WMWP_APP_CONFIG_CRON_HOOK ) ) && 'wmwp_every_900' === $events( WMWP_APP_CONFIG_CRON_HOOK )[0]['schedule'], 'configurazione pianificata con il suo intervallo' );

// 4. Un aggiornamento per dato alla volta
set_transient( 'wmwp_data_lock_tracks', 1, 60 );
$check( 'busy' === wmwp_data_run( 'tracks' )['status'], 'blocco preso: già in corso' );
delete_transient( 'wmwp_data_lock_tracks' );
$check( 'error' === wmwp_data_run( 'nessun-dato' )['status'], 'dato sconosciuto: errore' );

// 5. Esiti dei dati del plugin. Configurazione con lo shard finto: riuscita (config senza overlay) e shard giù. Il
// rinnovo degli overlay riscrive anche i percorsi della mappa delle aree e i POI per layer: rimessi alla fine con le altre
// opzioni (un giro con il config finto li svuotava nel WordPress locale)
$config_body = wp_json_encode( [ 'MAP' => [ 'controls' => [ 'overlays' => [] ] ] ] );
$fake_ok     = fn( $pre, $args, $url ) => false !== strpos( (string) $url, 'config.json' ) ? [ 'headers' => [], 'body' => $config_body, 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [], 'filename' => null ] : $pre;
$fake_down   = fn() => new WP_Error( 'test', 'shard giù nel test' );
if ( '' !== wmwp_app_config_url() ) {
	add_filter( 'pre_http_request', $fake_ok, 10, 3 );
	$before_at = time();
	$result    = wmwp_data_run( 'config' );
	remove_filter( 'pre_http_request', $fake_ok, 10 );
	$check( 'ok' === $result['status'] && (int) call_user_func( wmwp_data_sources()['config']['last'] ) >= $before_at, 'configurazione: riuscita, ultima copia aggiornata: ' . wp_json_encode( $result ) );
	$copy = get_option( WMWP_APP_CONFIG_OPTION );
	add_filter( 'pre_http_request', $fake_down, 10, 3 );
	$result = wmwp_data_run( 'config' );
	remove_filter( 'pre_http_request', $fake_down, 10 );
	$check( 'error' === $result['status'] && $copy === get_option( WMWP_APP_CONFIG_OPTION ), 'configurazione con lo shard giù: errore, copia di prima' );
} else {
	$check( false, 'configurazione: shard e app non impostati nel WordPress locale' );
}

// Percorsi: un'altra ricostruzione in corso dà «già in corso», lo shard giù dà errore senza toccare l'indice
set_transient( WMWP_DETAIL_INDEX_LOCK, 1, 60 );
$old_result = [ 'status' => 'ok', 'message' => 'giro di prima', 'at' => time() - 100 ];
update_option( WMWP_DATA_TRACKS_RESULT_OPTION, $old_result, false );
$check( 'busy' === wmwp_data_run( 'tracks' )['status'], 'percorsi: ricostruzione in corso, l\'esito del giro di prima non vale per il clic' );
$check( $old_result === get_option( WMWP_DATA_TRACKS_RESULT_OPTION ), 'percorsi: l\'esito del giro di prima resta' );
delete_transient( WMWP_DETAIL_INDEX_LOCK );
// Il giro di WP-Cron della configurazione finisce con la stessa azione di «Aggiorna ora»: un tema si aggancia a quella sola
$check( false !== has_action( WMWP_APP_CONFIG_CRON_HOOK, 'wmwp_data_config_cron_done' ) && has_action( WMWP_APP_CONFIG_CRON_HOOK, 'wmwp_data_config_cron_done' ) > has_action( WMWP_APP_CONFIG_CRON_HOOK, 'wmwp_app_overlays_refresh' ), 'giro della configurazione: azione dopo gli overlay' );
$index_before = get_transient( WMWP_DETAIL_INDEX_KEY );
add_filter( 'pre_http_request', $fake_down, 10, 3 );
$result = wmwp_data_run( 'tracks' );
remove_filter( 'pre_http_request', $fake_down, 10 );
$check( 'error' === $result['status'] && $index_before === get_transient( WMWP_DETAIL_INDEX_KEY ), 'percorsi con lo shard giù: errore, indice di prima' );
// Lista a metà con «Aggiorna ora»: scartata sempre, e il conteggio degli scarti non cambia (solo con un indice vero)
$guard = get_option( WMWP_DETAIL_INDEX_LAST, null );
if ( is_array( $guard ) && (int) ( $guard['counts']['track'] ?? 0 ) > 10 ) {
	update_option( WMWP_DETAIL_REJECTS_OPTION, WMWP_DETAIL_MAX_REJECTS, false );
	$half = function ( $pre, $args, $url ) {
		$body = false !== strpos( (string) $url, 'pois.geojson' ) ? [ 'type' => 'FeatureCollection', 'features' => [] ] : [ 'hits' => [ 'hits' => [ [ '_source' => [ 'id' => 999999990, 'name' => [ 'it' => 'Mezza lista' ] ] ] ] ] ];
		return [ 'headers' => [], 'body' => wp_json_encode( $body ), 'response' => [ 'code' => 200, 'message' => 'OK' ], 'cookies' => [], 'filename' => null ];
	};
	add_filter( 'pre_http_request', $half, 10, 3 );
	$result = wmwp_data_run( 'tracks' );
	remove_filter( 'pre_http_request', $half, 10 );
	$check( 'error' === $result['status'] && $index_before === get_transient( WMWP_DETAIL_INDEX_KEY ), 'lista a metà con «Aggiorna ora»: scartata anche dopo il massimo degli scarti: ' . wp_json_encode( $result ) );
	$check( WMWP_DETAIL_MAX_REJECTS === (int) get_option( WMWP_DETAIL_REJECTS_OPTION, 0 ), 'scarti non contati per un clic' );
}

// Dettagli: la generazione dei controlli cresce; icone: cache vuota
$generation = (int) get_option( WMWP_DETAIL_CHECK_GENERATION_OPTION, 0 );
$check( 'ok' === wmwp_data_run( 'details' )['status'] && $generation + 1 === (int) get_option( WMWP_DETAIL_CHECK_GENERATION_OPTION, 0 ), 'dettagli: generazione nuova' );
set_transient( WMWP_ICONS_CACHE_KEY, [ 'x' => [ 'svg' => '', 'until' => time() + 60 ] ], 60 );
$check( 'ok' === wmwp_data_run( 'icons' )['status'] && false === get_transient( WMWP_ICONS_CACHE_KEY ), 'icone: cache svuotata' );
// Durate delle cache dagli intervalli: l'indice resta almeno due giri
update_option( WMWP_DATA_INTERVALS_OPTION, [ 'tracks' => 86400 ], false );
$check( 2 * DAY_IN_SECONDS === wmwp_detail_index_ttl(), 'indice in cache per due giri da 24 ore' );
update_option( WMWP_DATA_INTERVALS_OPTION, [ 'tracks' => 900 ], false );
$check( WMWP_DETAIL_INDEX_TTL === wmwp_detail_index_ttl(), 'indice in cache almeno 2 ore' );

// 6. Sezione delle impostazioni e azione «Aggiorna ora»
$admins = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] );
wp_set_current_user( 0 );
$check( '' === wmwp_data_settings_html() && '' === wmwp_data_refresh_forms_html(), 'senza manage_options: niente sezione' );
$check( null === wmwp_data_refresh_request( 'details', wp_create_nonce( 'wmwp_data_refresh_details' ) ), 'senza manage_options: nessun aggiornamento' );
if ( $admins ) {
	wp_set_current_user( (int) $admins[0] );
	$section = wmwp_data_settings_html();
	$forms   = wmwp_data_refresh_forms_html();
	foreach ( array_keys( wmwp_data_sources() ) as $id ) {
		$check( false !== strpos( $section, '<label for="wmwp_data_interval_' . $id . '">' ) && false !== strpos( $section, 'id="wmwp_data_interval_' . $id . '"' ), "{$id}: select con l'etichetta" );
		$check( false !== strpos( $section, 'form="wmwp-data-refresh-' . $id . '"' ) && false !== strpos( $forms, 'id="wmwp-data-refresh-' . $id . '"' ), "{$id}: pulsante nel suo form" );
	}
	preg_match( '#<select name="wmwp_data_intervals\[details\]".*?</select>#s', $section, $select );
	$check( 3 === substr_count( $select[0] ?? '', '<option' ), 'dettagli: solo i tre intervalli ammessi' );
	$check( false === strpos( $forms, 'options.php' ) && 4 <= substr_count( $forms, 'name="_wpnonce"' ), 'pulsanti fuori dal form delle impostazioni, con nonce' );
	$generation = (int) get_option( WMWP_DETAIL_CHECK_GENERATION_OPTION, 0 );
	$check( null === wmwp_data_refresh_request( 'details', 'nonce-sbagliato' ) && $generation === (int) get_option( WMWP_DETAIL_CHECK_GENERATION_OPTION, 0 ), 'nonce sbagliato: nessun aggiornamento' );
	$check( 'ok' === ( wmwp_data_refresh_request( 'details', wp_create_nonce( 'wmwp_data_refresh_details' ) )['status'] ?? '' ), 'nonce giusto: aggiornato' );
	$check( [ 'tracks' => 900, 'details' => 60 ] === wmwp_data_sanitize_intervals( [ 'tracks' => 1, 'details' => 60, 'altro' => 5 ] ), 'salvataggio: solo dati conosciuti, al più vicino ammesso' );
	$notice = wmwp_data_notice_html( [ 'id' => 'tracks', 'status' => 'error', 'message' => 'Motivo.', 'at' => time() ] );
	$check( false !== strpos( $notice, 'notice-error' ) && false !== strpos( $notice, 'role="alert"' ) && false !== strpos( $notice, 'Motivo.' ), 'avviso di errore annunciato' );
} else {
	$check( false, 'nessun amministratore nel WordPress locale' );
}

$restore();

if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
