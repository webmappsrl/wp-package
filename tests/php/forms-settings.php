<?php
/**
 * Test (oc:9135, oc:9179): impostazioni dei form nella pagina WP Package. Chiavi di reCAPTCHA e token dello shard,
 * con i campi segreti che lasciati vuoti conservano il valore salvato; soglia del punteggio (predefinita 0.5);
 * configurazione completa, anche con la verifica saltata in locale; riga di stato con l'ultimo invio riuscito e
 * l'ultimo errore; markup della sezione senza i valori segreti.
 * Si lancia con: wp eval-file tests/php/forms-settings.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Rimette opzioni, utente e variabile d'ambiente com'erano.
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

foreach ( [ 'wmwp_forms_settings_html', 'wmwp_forms_keep_secret', 'wmwp_recaptcha_threshold', 'wmwp_forms_local_skip', 'wmwp_forms_configured', 'wmwp_forms_status_record', 'wmwp_forms_status' ] as $function ) {
	if ( ! function_exists( $function ) ) {
		echo "FAIL: {$function} non esiste\n";
		exit( 1 );
	}
}

$options = [ WMWP_OPTION_RECAPTCHA_SITE_KEY, WMWP_OPTION_RECAPTCHA_SECRET, WMWP_OPTION_FORMS_TOKEN, WMWP_OPTION_RECAPTCHA_THRESHOLD, WMWP_FORMS_STATUS_OPTION ];
$saved   = [];
foreach ( $options as $option ) {
	$saved[ $option ] = get_option( $option, null );
	delete_option( $option );
}
$saved_env  = getenv( 'WMWP_LOCAL_SKIP_RECAPTCHA' );
$saved_user = get_current_user_id();
$restore    = function () use ( $saved, $saved_env, $saved_user ) {
	foreach ( $saved as $option => $value ) {
		null === $value ? delete_option( $option ) : update_option( $option, $value, false );
	}
	putenv( false === $saved_env ? 'WMWP_LOCAL_SKIP_RECAPTCHA' : 'WMWP_LOCAL_SKIP_RECAPTCHA=' . $saved_env );
	wp_set_current_user( $saved_user );
};
putenv( 'WMWP_LOCAL_SKIP_RECAPTCHA' );

// 1. Campi segreti: vuoto = valore salvato
update_option( WMWP_OPTION_FORMS_TOKEN, 'token-salvato', false );
$keep = wmwp_forms_keep_secret( WMWP_OPTION_FORMS_TOKEN );
$check( 'token-salvato' === $keep( '' ), 'token: vuoto conserva il salvato' );
$check( 'nuovo' === $keep( 'nuovo' ), 'token: un valore nuovo lo sostituisce' );
$check( 'nuovo' === $keep( '  nuovo  ' ), 'token: spazi ai lati tolti' );

// 2. Soglia
$check( 0.5 === wmwp_recaptcha_threshold(), 'soglia predefinita 0.5' );
update_option( WMWP_OPTION_RECAPTCHA_THRESHOLD, '0.3', false );
$check( 0.3 === wmwp_recaptcha_threshold(), 'soglia 0.3' );
foreach ( [ 'abc', '1.7', '-0.1' ] as $wrong ) {
	update_option( WMWP_OPTION_RECAPTCHA_THRESHOLD, $wrong, false );
	$check( 0.5 === wmwp_recaptcha_threshold(), 'soglia non valida «' . $wrong . '» → 0.5' );
}
delete_option( WMWP_OPTION_RECAPTCHA_THRESHOLD );

// 3. Configurazione completa
delete_option( WMWP_OPTION_FORMS_TOKEN );
$check( false === wmwp_forms_configured(), 'senza token: non configurato' );
update_option( WMWP_OPTION_FORMS_TOKEN, 'tok', false );
$check( false === wmwp_forms_configured(), 'token senza chiavi: non configurato' );
update_option( WMWP_OPTION_RECAPTCHA_SITE_KEY, 'site', false );
update_option( WMWP_OPTION_RECAPTCHA_SECRET, 'secret-salvato', false );
$check( true === wmwp_forms_configured(), 'token e chiavi: configurato' );
delete_option( WMWP_OPTION_RECAPTCHA_SITE_KEY );
delete_option( WMWP_OPTION_RECAPTCHA_SECRET );
$check( false === wmwp_forms_local_skip(), 'senza variabile: verifica non saltata' );
putenv( 'WMWP_LOCAL_SKIP_RECAPTCHA=1' );
$check( true === wmwp_forms_local_skip() && true === wmwp_forms_configured(), 'in locale basta il token' );
putenv( 'WMWP_LOCAL_SKIP_RECAPTCHA' );

// 4. Riga di stato
$check( null === ( wmwp_forms_status()['last_success_at'] ?? null ) && null === ( wmwp_forms_status()['last_error'] ?? null ), 'stato vuoto all\'inizio' );
wmwp_forms_status_record( 401, 'token rejected by the shard', 'recensione' );
$error = wmwp_forms_status()['last_error'] ?? [];
$check( 401 === ( $error['code'] ?? null ) && 'token rejected by the shard' === ( $error['reason'] ?? null ) && 'recensione' === ( $error['form'] ?? null ) && abs( time() - (int) ( $error['at'] ?? 0 ) ) < 5, 'errore 401 registrato con ora, motivo e form' );
wmwp_forms_status_record( 201, '', 'recensione' );
$status = wmwp_forms_status();
$check( abs( time() - (int) ( $status['last_success_at'] ?? 0 ) ) < 5 && 401 === ( $status['last_error']['code'] ?? null ), 'invio riuscito registrato, errore precedente conservato' );

// 5. Sezione della pagina WP Package
update_option( WMWP_OPTION_RECAPTCHA_SITE_KEY, 'chiave-del-sito', false );
update_option( WMWP_OPTION_RECAPTCHA_SECRET, 'segreto-da-non-mostrare', false );
update_option( WMWP_OPTION_FORMS_TOKEN, 'token-da-non-mostrare', false );
wp_set_current_user( 0 );
$check( '' === wmwp_forms_settings_html(), 'senza manage_options: niente sezione' );
$admins = get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] );
if ( $admins ) {
	wp_set_current_user( (int) $admins[0] );
	$html = wmwp_forms_settings_html();
	$check( 2 === substr_count( $html, 'type="password"' ), 'due campi segreti come password' );
	$check( false === strpos( $html, 'segreto-da-non-mostrare' ) && false === strpos( $html, 'token-da-non-mostrare' ), 'i valori segreti non escono' );
	$check( false !== strpos( $html, 'chiave-del-sito' ), 'la chiave del sito si vede' );
	$check( false !== strpos( $html, '0.5' ) && false !== strpos( $html, 'By default, you can use a threshold of 0.5' ), 'soglia con la nota di Google' );
	// R9, R11: il motivo nella lingua del pannello (il sito locale è in italiano), nel log resta in inglese
	$check( false !== strpos( $html, 'token rifiutato dallo shard' ) && false !== strpos( $html, '401' ), 'riga di stato con l\'ultimo errore, motivo in italiano' );
	$check( false !== strpos( $html, 'recensione' ), 'riga di stato: di quale form è l\'errore' );
	// Stato scritto da una versione senza il form nell'errore: la riga si legge lo stesso
	update_option( WMWP_FORMS_STATUS_OPTION, [ 'last_error' => [ 'code' => 401, 'at' => time(), 'reason' => 'token rejected by the shard' ] ], false );
	$check( false !== strpos( wmwp_forms_settings_html(), 'token rifiutato dallo shard' ), 'stato senza il form: riga senza avvisi' );
} else {
	$check( false, 'nessun amministratore nel WordPress locale' );
}

// Ogni motivo che il plugin scrive nella riga di stato ha la sua traduzione, con i dettagli conservati
if ( function_exists( 'wmwp_forms_reason_label' ) ) {
	$reasons = [ 'reCAPTCHA did not answer', 'reCAPTCHA secret key rejected by Google', 'attachment lost on this server' ];
	foreach ( [ [ 'code' => 0, 'error' => 'cURL error 28' ], [ 'code' => 401 ], [ 'code' => 404 ], [ 'code' => 413 ], [ 'code' => 422, 'data' => [ 'errors' => [ 'data.messaggio' => [ 'x' ] ] ] ], [ 'code' => 429 ], [ 'code' => 500 ] ] as $result ) {
		$reasons[] = wmwp_form_failure_reason( $result );
	}
	foreach ( $reasons as $reason ) {
		$check( wmwp_forms_reason_label( $reason ) !== $reason, 'motivo tradotto: ' . $reason );
	}
	$check( false !== strpos( wmwp_forms_reason_label( wmwp_form_failure_reason( [ 'code' => 0, 'error' => 'cURL error 28' ] ) ), 'cURL error 28' ), 'motivo tradotto con il dettaglio dell\'errore' );
	$check( 'motivo sconosciuto' === wmwp_forms_reason_label( 'motivo sconosciuto' ), 'motivo sconosciuto mostrato com\'è' );
} else {
	$check( false, 'wmwp_forms_reason_label non esiste' );
}

$restore();

if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
