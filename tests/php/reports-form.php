<?php
/**
 * Test (oc:9135): form delle segnalazioni dallo schema del config.json. Disponibilità (OPTIONS.reports_enabled,
 * APP.report_form, token e chiavi), etichette con il ripiego di lingua, schema rovinato senza avvisi PHP; markup dello
 * shortcode (un controllo per tipo, select dei percorsi filtrata, ordinata e precompilata, limiti dei file, privacy,
 * testo senza JavaScript, nessun segreto) e indirizzo di precompilazione per il tema.
 * Si lancia con: wp eval-file tests/php/reports-form.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Rimette opzioni e variabile d'ambiente com'erano, anche dopo un errore.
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

foreach ( [ 'wmwp_report_form', 'wmwp_reports_available', 'wmwp_report_label', 'wmwp_report_form_html', 'wmwp_report_tracks_options', 'wmwp_report_prefill_url' ] as $function ) {
	if ( ! function_exists( $function ) ) {
		echo "FAIL: {$function} non esiste\n";
		exit( 1 );
	}
}

$saved = [];
foreach ( [ WMWP_OPTION_SHARD, WMWP_OPTION_APP_ID, WMWP_APP_CONFIG_OPTION, WMWP_OPTION_RECAPTCHA_SITE_KEY, WMWP_OPTION_RECAPTCHA_SECRET, WMWP_OPTION_REPORTS_TOKEN, WMWP_TRACKS_COPY_OPTION, WMWP_TRACKS_COUNTS_OPTION ] as $name ) {
	$saved[ $name ] = get_option( $name, null );
}
$saved_env = getenv( 'WMWP_LOCAL_SKIP_RECAPTCHA' );
$restore   = function () use ( $saved, $saved_env ) {
	foreach ( $saved as $name => $value ) {
		null === $value ? delete_option( $name ) : update_option( $name, $value, false );
	}
	putenv( false === $saved_env ? 'WMWP_LOCAL_SKIP_RECAPTCHA' : 'WMWP_LOCAL_SKIP_RECAPTCHA=' . $saved_env );
	unset( $_GET['sentiero'] );
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore ) {
		$restore();
		echo 'FAIL: errore nel test: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);
// Ogni avviso PHP del codice sotto test è un errore (Review Focus 2: schema rovinato senza avvisi)
$notices = [];
set_error_handler(
	function ( int $errno, string $message, string $file, int $line ) use ( &$notices ) {
		if ( false !== strpos( $file, 'wp-package/includes/' ) ) {
			$notices[] = basename( $file ) . ':' . $line . ' ' . $message;
		}
		return false;
	}
);
putenv( 'WMWP_LOCAL_SKIP_RECAPTCHA' );
update_option( WMWP_OPTION_SHARD, 'forestasdev' );
update_option( WMWP_OPTION_APP_ID, 1 );

require_once __DIR__ . '/reports-fixture.php';
$use_config = function ( bool $enabled, $forms ) {
	$config = [ 'APP' => [ 'name' => 'Test' ], 'OPTIONS' => [ 'reports_enabled' => $enabled ] ];
	if ( null !== $forms ) {
		$config['APP']['report_form'] = $forms;
	}
	update_option( WMWP_APP_CONFIG_OPTION, [ 'url' => wmwp_app_config_url(), 'config' => $config ], false );
};

// 1. Schema e disponibilità
$use_config( false, [ wmwp_test_report_form() ] );
$check( null === wmwp_report_form( 'segnalazione' ), 'segnalazioni spente: nessun form' );
$use_config( true, null );
$check( null === wmwp_report_form( 'segnalazione' ), 'senza APP.report_form: nessun form' );
$use_config( true, [ wmwp_test_report_form() ] );
$form = wmwp_report_form( 'segnalazione' );
$check( is_array( $form ) && 7 === count( $form['fields'] ?? [] ), 'form con i suoi campi' );
$check( null === wmwp_report_form( 'altro' ), 'id che non c\'è: nessun form' );

delete_option( WMWP_OPTION_REPORTS_TOKEN );
delete_option( WMWP_OPTION_RECAPTCHA_SITE_KEY );
delete_option( WMWP_OPTION_RECAPTCHA_SECRET );
$check( false === wmwp_reports_available( 'segnalazione' ), 'senza token: non disponibile' );
update_option( WMWP_OPTION_REPORTS_TOKEN, 'tok', false );
update_option( WMWP_OPTION_RECAPTCHA_SITE_KEY, 'chiave-del-sito', false );
update_option( WMWP_OPTION_RECAPTCHA_SECRET, 'segreto', false );
$check( true === wmwp_reports_available( 'segnalazione' ), 'token e chiavi: disponibile' );
$check( false === wmwp_reports_available( 'altro' ), 'id che non c\'è: non disponibile' );

// 2. Etichette: lingua chiesta, poi italiano, poi la prima disponibile
$check( 'Sentiero' === wmwp_report_label( [ 'it' => 'Sentiero' ], 'en' ), 'etichetta: ripiego sull\'italiano' );
$check( 'Trail' === wmwp_report_label( [ 'it' => 'Sentiero', 'en' => 'Trail' ], 'en' ), 'etichetta: lingua chiesta' );
$check( 'Sentier' === wmwp_report_label( [ 'fr' => 'Sentier' ], 'en' ), 'etichetta: prima disponibile' );
$check( 'Testo' === wmwp_report_label( 'Testo', 'en' ), 'etichetta: stringa com\'è' );
$check( '' === wmwp_report_label( null, 'it' ), 'etichetta assente: stringa vuota' );

// 3. Schema rovinato: nessun form e nessun avviso PHP
foreach ( [ [ [ 'id' => 'segnalazione' ] ], [ [ 'id' => 'segnalazione', 'fields' => 'testo' ] ], [ 'non-un-form' ], 'non-una-lista' ] as $i => $broken ) {
	$use_config( true, $broken );
	$check( null === wmwp_report_form( 'segnalazione' ), 'schema rovinato ' . $i . ': nessun form' );
}
// 4. Markup dello shortcode
$use_config( true, [ wmwp_test_report_form() ] );
$track = function ( int $id, array $name, string $route_type, array $activities = [] ) {
	return [ 'id' => $id, 'name' => $name, 'ref' => '', 'taxonomyActivities' => $activities, 'terms' => [ 'route-type' => [ [ 'identifier' => $route_type, 'name' => [ 'it' => 'x' ] ] ] ] ];
};
update_option(
	WMWP_TRACKS_COPY_OPTION,
	[
		$track( 376, [ 'it' => 'Sa Conca (T 101)', 'en' => 'Sa Conca trail (T 101)' ], 'route-type-trail', [ 'hiking' ] ),
		$track( 12, [ 'it' => '\'Untanas de Su Tassu (G 111B)' ], 'route-type-trail' ),
		$track( 40, [ 'it' => 'Àrcu de Tascusì (A 1)' ], 'route-type-trail' ),
		$track( 77, [ 'it' => 'Cammino di Santu Jacu' ], 'route-type-cammino', [ 'hiking' ] ),
		$track( 90, [ 'it' => 'Bidda (B 2)' ], 'route-type-trail' ),
	],
	false
);
$labels = fn( array $options ) => array_column( $options, 'label' );
$values = fn( array $options ) => array_column( $options, 'value' );
$field  = wmwp_test_report_form()['fields'][0];
$check( [ 40, 90, 376, 12 ] === $values( wmwp_report_tracks_options( $field, 'it' ) ), 'select: solo i sentieri, in ordine di nome senza accenti né apostrofi iniziali' );
$check( 'Sa Conca trail (T 101)' === ( wmwp_report_tracks_options( $field, 'en' )[2]['label'] ?? '' ) && in_array( 'Bidda (B 2)', $labels( wmwp_report_tracks_options( $field, 'en' ) ), true ), 'select inglese: nome inglese, italiano quando manca' );
unset( $field['filter'] );
$check( 5 === count( wmwp_report_tracks_options( $field, 'it' ) ), 'senza filter: tutti i percorsi' );
$field['filter'] = [ 'taxonomy' => 'activities', 'terms' => [ 'hiking' ] ];
$check( [ 77, 376 ] === $values( wmwp_report_tracks_options( $field, 'it' ) ), 'filter sulle attività: taxonomyActivities' );
// Un filter che non lascia nessun percorso è uno schema sbagliato: la select li elenca tutti e lo scrive nel log, una
// volta sola e non a ogni visita della pagina
$forget_logs = function () {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%wmwp\\_report\\_logged\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	wp_cache_flush();
};
$forget_logs();
$log_file = wp_tempnam( 'wmwp-report-log' );
$log_was  = ini_set( 'error_log', $log_file );
$field['filter'] = [ 'taxonomy' => 'theme', 'terms' => [ 'theme-nature' ] ];
$check( 5 === count( wmwp_report_tracks_options( $field, 'it' ) ), 'filter con una tassonomia sconosciuta: tutti i percorsi' );
$field['filter'] = [ 'taxonomy' => 'route-type', 'terms' => [ 'route-type-trial' ] ];
$check( 5 === count( wmwp_report_tracks_options( $field, 'it' ) ), 'filter con un termine che nessun percorso ha: tutti i percorsi' );
wmwp_report_tracks_options( $field, 'it' );
ini_set( 'error_log', (string) $log_was );
$check( 1 === substr_count( (string) file_get_contents( $log_file ), 'route-type-trial' ), 'filter che non lascia percorsi: scritto nel log una volta sola (' . substr_count( (string) file_get_contents( $log_file ), 'route-type-trial' ) . ')' );
unlink( $log_file );
// Attività come termini con identifier, come le altre tassonomie
update_option( WMWP_TRACKS_COPY_OPTION, [ $track( 376, [ 'it' => 'Sa Conca (T 101)' ], 'route-type-trail', [ [ 'identifier' => 'hiking' ] ] ), $track( 12, [ 'it' => 'Bidda (B 2)' ], 'route-type-trail', [ [ 'identifier' => 'cycling' ] ] ) ], false );
$field['filter'] = [ 'taxonomy' => 'activities', 'terms' => [ 'hiking' ] ];
$check( [ 376 ] === $values( wmwp_report_tracks_options( $field, 'it' ) ), 'filter sulle attività scritte come termini con identifier' );
update_option(
	WMWP_TRACKS_COPY_OPTION,
	[
		$track( 376, [ 'it' => 'Sa Conca (T 101)', 'en' => 'Sa Conca trail (T 101)' ], 'route-type-trail', [ 'hiking' ] ),
		$track( 12, [ 'it' => '\'Untanas de Su Tassu (G 111B)' ], 'route-type-trail' ),
		$track( 40, [ 'it' => 'Àrcu de Tascusì (A 1)' ], 'route-type-trail' ),
		$track( 77, [ 'it' => 'Cammino di Santu Jacu' ], 'route-type-cammino', [ 'hiking' ] ),
		$track( 90, [ 'it' => 'Bidda (B 2)' ], 'route-type-trail' ),
	],
	false
);

$html = wmwp_report_form_html( 'segnalazione' );
$check( false !== strpos( $html, '<form' ) && false !== strpos( $html, 'novalidate' ), 'form con novalidate' );
$check( 1 === preg_match( '/<input[^>]*type="text"[^>]*name="data\[comune\]"[^>]*>/', $html, $m ) && false !== strpos( $m[0], 'maxlength="255"' ), 'text con maxlength 255' );
$check( 1 === preg_match( '/<textarea[^>]*name="data\[messaggio\]"[^>]*>/', $html, $m ) && false !== strpos( $m[0], 'maxlength="10000"' ) && false !== strpos( $m[0], 'required' ) && false !== strpos( $m[0], 'aria-required="true"' ), 'textarea obbligatoria con maxlength 10000' );
$check( 1 === preg_match( '/<input[^>]*type="email"[^>]*>/', $html, $m ) && false !== strpos( $m[0], 'autocomplete="email"' ), 'email con autocomplete' );
// Sugli altri campi l'autocomplete viene dalla chiave del campo nello schema, per provenienza e nickname (R4, 1.3.5)
$check( 1 === preg_match( '/<input[^>]*name="data\[comune\]"[^>]*>/', $html, $m ) && false !== strpos( $m[0], 'autocomplete="address-level2"' ), 'autocomplete dalla chiave dello schema' );
$check( 1 === preg_match( '/<textarea[^>]*name="data\[messaggio\]"[^>]*>/', $html, $m ) && false === strpos( $m[0], 'autocomplete=' ), 'senza la chiave nello schema: nessun autocomplete' );
// Ogni campo nasce con aria-invalid="false": senza, Safari annuncia «dati non validi» sui campi obbligatori vuoti già
// all'apertura della pagina, anche con novalidate (VoiceOver, 14/12; 4.1.2, 3.3.1)
preg_match_all( '/<(?:input|select|textarea)\b[^>]*>/', $html, $controls );
$valid = array_filter( $controls[0], fn( $tag ) => false === strpos( $tag, 'type="hidden"' ) );
$check( count( $valid ) >= 7 && [] === array_filter( $valid, fn( $tag ) => false === strpos( $tag, 'aria-invalid="false"' ) ), 'ogni campo con aria-invalid="false" all\'apertura (' . count( $valid ) . ')' );
$check( false !== strpos( $html, '<option value="frana">Frana</option>' ) && false !== strpos( $html, '<option value="segnaletica">Segnaletica</option>' ), 'select con le voci di values' );
$check( 1 === preg_match( '/<input[^>]*type="checkbox"[^>]*name="data\[privacy\]"[^>]*>/', $html ) && false !== strpos( $html, 'href="https://example.org/privacy"' ), 'checkbox con il link della privacy nella lingua' );
$check( 1 === preg_match( '/<input[^>]*type="file"[^>]*>/', $html, $m ) && false !== strpos( $m[0], 'name="files[foto][]"' ) && false !== strpos( $m[0], 'multiple' ) && false !== strpos( $m[0], 'accept=".jpg,.png,.pdf"' ), 'file multiplo con accept' );
$check( 1 === preg_match( '/<input[^>]*type="file"[^>]*aria-describedby="([^"]+)"/', $html, $m ) && false !== strpos( $html, 'id="' . explode( ' ', $m[1] )[0] . '"' ) && false !== strpos( $html, '10 MB' ) && false !== strpos( $html, 'JPG, PNG, PDF' ), 'riga dei limiti dei file collegata' );
$optional = preg_quote( esc_html__( '(optional)', 'wp-package' ), '/' );
$check( 1 === preg_match( '/Comune\s*<span[^>]*>' . $optional . '<\/span>/', $html ) && 1 !== preg_match( '/Descrizione\s*<span[^>]*>' . $optional . '/', $html ), '«(optional)» solo sui campi non obbligatori' );
$check( false !== strpos( $html, '<option value="376">Sa Conca (T 101)</option>' ) && false === strpos( $html, 'value="77"' ), 'select dei sentieri nel markup' );
$check( false !== strpos( $html, '<noscript>' ) && false !== strpos( $html, esc_html__( 'JavaScript is required to send a report.', 'wp-package' ) ), 'testo senza JavaScript' );
$check( 1 === preg_match( '/<button[^>]*type="submit"/', $html ) && strpos( $html, 'type="submit"' ) < strpos( $html, '</form>' ), 'pulsante di invio dentro il form' );
$check( false === strpos( $html, 'segreto' ) && false === strpos( $html, '"tok"' ) && false !== strpos( $html, 'data-site-key="chiave-del-sito"' ), 'nessun segreto, chiave del sito presente' );

// Precompilazione dall'indirizzo
$_GET['sentiero'] = '376';
$check( false !== strpos( wmwp_report_form_html( 'segnalazione' ), '<option value="376" selected>' ), 'sentiero precompilato dall\'indirizzo' );
foreach ( [ '99999', 'abc', '77' ] as $wrong ) {
	$_GET['sentiero'] = $wrong;
	$check( false === strpos( wmwp_report_form_html( 'segnalazione' ), ' selected>' ), 'id «' . $wrong . '» non nella select: nessuna voce scelta' );
}
unset( $_GET['sentiero'] );
$check( 'https://site.test/segnalazioni/?sentiero=376' === wmwp_report_prefill_url( 'https://site.test/segnalazioni/', 'segnalazione', 376 ), 'indirizzo di precompilazione' );
$check( 'https://site.test/x/?a=1&sentiero=376' === wmwp_report_prefill_url( 'https://site.test/x/?a=1', 'segnalazione', 376 ), 'indirizzo con altri parametri' );

// Tipo sconosciuto: saltato e scritto nel log
$form             = wmwp_test_report_form();
$form['fields'][] = [ 'name' => 'voto', 'type' => 'rating', 'label' => [ 'it' => 'Voto' ] ];
$use_config( true, [ $form ] );
$log = tempnam( sys_get_temp_dir(), 'wmwp' );
$old = ini_set( 'error_log', $log );
$html = wmwp_report_form_html( 'segnalazione' );
wmwp_report_form_html( 'segnalazione' );
ini_set( 'error_log', (string) $old );
$check( false === strpos( $html, 'data[voto]' ) && 1 === substr_count( (string) file_get_contents( $log ), 'voto' ), 'tipo sconosciuto saltato e scritto nel log una volta sola (' . substr_count( (string) file_get_contents( $log ), 'voto' ) . ')' );
unlink( $log );
$forget_logs();
$no_prefill = wmwp_test_report_form();
array_shift( $no_prefill['fields'] );
$use_config( true, [ $no_prefill ] );
$check( 'https://site.test/segnalazioni/' === wmwp_report_prefill_url( 'https://site.test/segnalazioni/', 'segnalazione', 376 ), 'form senza reportable: indirizzo invariato' );

// Form non disponibile
delete_option( WMWP_OPTION_REPORTS_TOKEN );
$html = wmwp_report_form_html( 'segnalazione' );
$check( false === strpos( $html, '<form' ) && false !== strpos( $html, 'wmwp-report-unavailable' ) && false !== strpos( $html, esc_html__( 'Reports are not available at the moment.', 'wp-package' ) ), 'non disponibile: testo e nessun form' );

// Shortcode: script e stile accodati solo con il form; lo script di Google solo fuori dal locale
wp_dequeue_script( 'wmwp-reports' );
wp_dequeue_script( 'wmwp-recaptcha' );
$use_config( true, [ wmwp_test_report_form() ] );
update_option( WMWP_OPTION_REPORTS_TOKEN, 'tok', false );
$html = do_shortcode( '[wmwp_report_form id="segnalazione"]' );
$check( false !== strpos( $html, '<form' ) && wp_script_is( 'wmwp-reports', 'enqueued' ) && wp_style_is( 'wmwp-reports', 'enqueued' ) && wp_script_is( 'wmwp-recaptcha', 'enqueued' ), 'shortcode: form, script, stile e reCAPTCHA accodati' );
$check( false !== strpos( (string) wp_scripts()->registered['wmwp-recaptcha']->src, 'render=chiave-del-sito' ), 'reCAPTCHA con la chiave del sito' );
wp_dequeue_script( 'wmwp-recaptcha' );
putenv( 'WMWP_LOCAL_SKIP_RECAPTCHA=1' );
do_shortcode( '[wmwp_report_form id="segnalazione"]' );
$check( ! wp_script_is( 'wmwp-recaptcha', 'enqueued' ), 'in locale: niente script di Google' );
putenv( 'WMWP_LOCAL_SKIP_RECAPTCHA' );
wp_dequeue_script( 'wmwp-reports' );
delete_option( WMWP_OPTION_REPORTS_TOKEN );
do_shortcode( '[wmwp_report_form id="segnalazione"]' );
$check( ! wp_script_is( 'wmwp-reports', 'enqueued' ), 'form non disponibile: niente script' );

$check( [] === $notices, 'nessun avviso PHP: ' . implode( ' | ', $notices ) );

restore_error_handler();
$restore();

if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
