<?php
/**
 * Test (oc:9135, oc:9179): form dallo schema del config.json. Disponibilità (OPTIONS.reports_enabled,
 * APP.report_form, token e chiavi), etichette con il ripiego di lingua, schema rovinato senza avvisi PHP; markup dello
 * shortcode (un controllo per tipo, select dei percorsi filtrata, ordinata e precompilata, limiti dei file, privacy,
 * testo senza JavaScript, nessun segreto) e indirizzo di precompilazione per il tema.
 * Si lancia con: wp eval-file tests/php/forms-form.php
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

foreach ( [ 'wmwp_form', 'wmwp_form_available', 'wmwp_form_label', 'wmwp_form_html', 'wmwp_form_tracks_options', 'wmwp_form_prefill_url' ] as $function ) {
	if ( ! function_exists( $function ) ) {
		echo "FAIL: {$function} non esiste\n";
		exit( 1 );
	}
}

$saved = [];
foreach ( [ WMWP_OPTION_SHARD, WMWP_OPTION_APP_ID, WMWP_APP_CONFIG_OPTION, WMWP_OPTION_RECAPTCHA_SITE_KEY, WMWP_OPTION_RECAPTCHA_SECRET, WMWP_OPTION_FORMS_TOKEN, WMWP_TRACKS_COPY_OPTION, WMWP_TRACKS_COUNTS_OPTION ] as $name ) {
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
		if ( 0 === strpos( $file, dirname( __DIR__, 2 ) . '/includes/' ) ) {
			$notices[] = basename( $file ) . ':' . $line . ' ' . $message;
		}
		return false;
	}
);
putenv( 'WMWP_LOCAL_SKIP_RECAPTCHA' );
update_option( WMWP_OPTION_SHARD, 'forestasdev' );
update_option( WMWP_OPTION_APP_ID, 1 );

require_once __DIR__ . '/forms-fixture.php';
$use_config = function ( bool $enabled, $forms ) {
	$config = [ 'APP' => [ 'name' => 'Test' ], 'OPTIONS' => [ 'reports_enabled' => $enabled ] ];
	if ( null !== $forms ) {
		$config['APP']['report_form'] = $forms;
	}
	update_option( WMWP_APP_CONFIG_OPTION, [ 'url' => wmwp_app_config_url(), 'config' => $config ], false );
};

// 1. Schema e disponibilità
$use_config( false, [ wmwp_test_form() ] );
$check( null === wmwp_form( 'segnalazione' ), 'segnalazioni spente: nessun form' );
$use_config( true, null );
$check( null === wmwp_form( 'segnalazione' ), 'senza APP.report_form: nessun form' );
$use_config( true, [ wmwp_test_form() ] );
$form = wmwp_form( 'segnalazione' );
$check( is_array( $form ) && 7 === count( $form['fields'] ?? [] ), 'form con i suoi campi' );
$check( null === wmwp_form( 'altro' ), 'id che non c\'è: nessun form' );

delete_option( WMWP_OPTION_FORMS_TOKEN );
delete_option( WMWP_OPTION_RECAPTCHA_SITE_KEY );
delete_option( WMWP_OPTION_RECAPTCHA_SECRET );
$check( false === wmwp_form_available( 'segnalazione' ), 'senza token: non disponibile' );
update_option( WMWP_OPTION_FORMS_TOKEN, 'tok', false );
update_option( WMWP_OPTION_RECAPTCHA_SITE_KEY, 'chiave-del-sito', false );
update_option( WMWP_OPTION_RECAPTCHA_SECRET, 'segreto', false );
$check( true === wmwp_form_available( 'segnalazione' ), 'token e chiavi: disponibile' );
$check( 'tok' === get_option( 'wmwp_reports_token' ), 'il token resta nella option di prima: chi ha già configurato il sito non rifà niente' );
$check( false === wmwp_form_available( 'altro' ), 'id che non c\'è: non disponibile' );

// 2. Etichette: lingua chiesta, poi italiano, poi la prima disponibile
$check( 'Sentiero' === wmwp_form_label( [ 'it' => 'Sentiero' ], 'en' ), 'etichetta: ripiego sull\'italiano' );
$check( 'Trail' === wmwp_form_label( [ 'it' => 'Sentiero', 'en' => 'Trail' ], 'en' ), 'etichetta: lingua chiesta' );
$check( 'Sentier' === wmwp_form_label( [ 'fr' => 'Sentier' ], 'en' ), 'etichetta: prima disponibile' );
$check( 'Testo' === wmwp_form_label( 'Testo', 'en' ), 'etichetta: stringa com\'è' );
$check( '' === wmwp_form_label( null, 'it' ), 'etichetta assente: stringa vuota' );

// 3. Schema rovinato: nessun form e nessun avviso PHP
foreach ( [ [ [ 'id' => 'segnalazione' ] ], [ [ 'id' => 'segnalazione', 'fields' => 'testo' ] ], [ 'non-un-form' ], 'non-una-lista' ] as $i => $broken ) {
	$use_config( true, $broken );
	$check( null === wmwp_form( 'segnalazione' ), 'schema rovinato ' . $i . ': nessun form' );
}
// 4. Markup dello shortcode
$use_config( true, [ wmwp_test_form() ] );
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
$field  = wmwp_test_form()['fields'][0];
$check( [ 40, 90, 376, 12 ] === $values( wmwp_form_tracks_options( $field, 'it' ) ), 'select: solo i sentieri, in ordine di nome senza accenti né apostrofi iniziali' );
$check( 'Sa Conca trail (T 101)' === ( wmwp_form_tracks_options( $field, 'en' )[2]['label'] ?? '' ) && in_array( 'Bidda (B 2)', $labels( wmwp_form_tracks_options( $field, 'en' ) ), true ), 'select inglese: nome inglese, italiano quando manca' );
unset( $field['filter'] );
$check( 5 === count( wmwp_form_tracks_options( $field, 'it' ) ), 'senza filter: tutti i percorsi' );
$field['filter'] = [ 'taxonomy' => 'activities', 'terms' => [ 'hiking' ] ];
$check( [ 77, 376 ] === $values( wmwp_form_tracks_options( $field, 'it' ) ), 'filter sulle attività: taxonomyActivities' );
// Un filter che non lascia nessun percorso è uno schema sbagliato: la select li elenca tutti e lo scrive nel log, una
// volta sola e non a ogni visita della pagina
$forget_logs = function () {
	global $wpdb;
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%wmwp\\_form\\_logged\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	wp_cache_flush();
};
$forget_logs();
$log_file = wp_tempnam( 'wmwp-form-log' );
$log_was  = ini_set( 'error_log', $log_file );
$field['filter'] = [ 'taxonomy' => 'theme', 'terms' => [ 'theme-nature' ] ];
$check( 5 === count( wmwp_form_tracks_options( $field, 'it' ) ), 'filter con una tassonomia sconosciuta: tutti i percorsi' );
$field['filter'] = [ 'taxonomy' => 'route-type', 'terms' => [ 'route-type-trial' ] ];
$check( 5 === count( wmwp_form_tracks_options( $field, 'it' ) ), 'filter con un termine che nessun percorso ha: tutti i percorsi' );
wmwp_form_tracks_options( $field, 'it' );
ini_set( 'error_log', (string) $log_was );
$check( 1 === substr_count( (string) file_get_contents( $log_file ), 'route-type-trial' ), 'filter che non lascia percorsi: scritto nel log una volta sola (' . substr_count( (string) file_get_contents( $log_file ), 'route-type-trial' ) . ')' );
unlink( $log_file );
// Attività come termini con identifier, come le altre tassonomie
update_option( WMWP_TRACKS_COPY_OPTION, [ $track( 376, [ 'it' => 'Sa Conca (T 101)' ], 'route-type-trail', [ [ 'identifier' => 'hiking' ] ] ), $track( 12, [ 'it' => 'Bidda (B 2)' ], 'route-type-trail', [ [ 'identifier' => 'cycling' ] ] ) ], false );
$field['filter'] = [ 'taxonomy' => 'activities', 'terms' => [ 'hiking' ] ];
$check( [ 376 ] === $values( wmwp_form_tracks_options( $field, 'it' ) ), 'filter sulle attività scritte come termini con identifier' );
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

$html = wmwp_form_html( 'segnalazione' );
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
$check( false !== strpos( $html, '<noscript>' ) && false !== strpos( $html, esc_html__( 'JavaScript is required to send this form.', 'wp-package' ) ), 'testo senza JavaScript' );
$check( 1 === preg_match( '/<button[^>]*type="submit"/', $html ) && strpos( $html, 'type="submit"' ) < strpos( $html, '</form>' ), 'pulsante di invio dentro il form' );
$check( false !== strpos( $html, ' data-recaptcha-action="form_segnalazione"' ), 'azione di reCAPTCHA sul form' );
$check( false === strpos( $html, 'segreto' ) && false === strpos( $html, '"tok"' ) && false !== strpos( $html, 'data-site-key="chiave-del-sito"' ), 'nessun segreto, chiave del sito presente' );

// Pulsante e conferma (oc:9179): i testi dello schema nella lingua della pagina; senza, quelli neutri del plugin nella
// lingua della pagina, mai quelli dell'altra lingua
$texts = wmwp_test_form();
$check( __( 'Send', 'wp-package' ) === wmwp_form_text( $texts, 'submit', 'en' ), 'pulsante neutro senza submit_label' );
$check( __( 'Thank you, the form has been sent.', 'wp-package' ) === wmwp_form_text( $texts, 'sent', 'it' ), 'conferma neutra senza success_message' );
$texts['submit_label']    = [ 'it' => 'Invia la segnalazione' ];
$texts['success_message'] = [ 'it' => 'Grazie, la segnalazione è stata inviata.', 'en' => 'Thank you, your report has been sent.' ];
$check( 'Invia la segnalazione' === wmwp_form_text( $texts, 'submit', 'it' ) && 'Thank you, your report has been sent.' === wmwp_form_text( $texts, 'sent', 'en' ), 'testi dello schema nella lingua chiesta' );
$check( __( 'Send', 'wp-package' ) === wmwp_form_text( $texts, 'submit', 'en' ), 'solo il testo italiano, pagina inglese: pulsante neutro, non quello italiano' );
$use_config( true, [ $texts ] );
$html = wmwp_form_html( 'segnalazione' );
$lang = wmwp_current_lang();
$check( false !== strpos( $html, '>' . esc_html( wmwp_form_text( $texts, 'submit', $lang ) ) . '</button>' ) && false !== strpos( $html, ' data-sent-text="' . esc_attr( wmwp_form_text( $texts, 'sent', $lang ) ) . '"' ), 'pulsante e conferma dello schema nel markup' );
$use_config( true, [ wmwp_test_form() ] );

// Due form nella stessa pagina (oc:9179): nessun id ripetuto e ogni label con il suo campo
$other = array_merge( wmwp_test_form(), [ 'id' => 'recensione' ] );
$use_config( true, [ wmwp_test_form(), $other ] );
$html = wmwp_form_html( 'segnalazione' ) . wmwp_form_html( 'recensione' );
preg_match_all( '/ id="([^"]+)"/', $html, $ids );
preg_match_all( '/ for="([^"]+)"/', $html, $fors );
preg_match_all( '/ aria-describedby="([^"]+)"/', $html, $described );
$check( count( $ids[1] ) > 20 && count( $ids[1] ) === count( array_unique( $ids[1] ) ), 'due form: nessun id ripetuto' );
$check( [] === array_diff( array_merge( $fors[1], $described[1] ), $ids[1] ), 'due form: label e aiuti puntano a un id che c\'è' );
// … e nemmeno con lo stesso form due volte, o con nomi di campo che sembrano l'id di un altro elemento
$tricky           = wmwp_test_review_form();
$tricky['fields'] = array_merge( $tricky['fields'], [ [ 'name' => 'overall-1', 'type' => 'text', 'label' => 'A' ], [ 'name' => 'overall-legend', 'type' => 'text', 'label' => 'B' ], [ 'name' => 'overall-error', 'type' => 'email', 'label' => 'C' ] ] );
$use_config( true, [ $tricky ] );
$html = wmwp_form_html( 'recensione' ) . wmwp_form_html( 'recensione' );
preg_match_all( '/ id="([^"]+)"/', $html, $ids );
preg_match_all( '/ (?:for|aria-labelledby)="([^"]+)"/', $html, $fors );
$check( count( $ids[1] ) > 40 && count( $ids[1] ) === count( array_unique( $ids[1] ) ), 'stesso form due volte: nessun id ripetuto (' . implode( ' ', array_keys( array_filter( array_count_values( $ids[1] ), fn( $n ) => $n > 1 ) ) ) . ')' );
$check( [] === array_diff( $fors[1], $ids[1] ) && count( $fors[1] ) === count( array_unique( $fors[1] ) ), 'stesso form due volte: ogni label con il suo campo' );
$use_config( true, [ wmwp_test_form() ] );
// Obbligatorio come lo intende lo shard (`! empty()`): true, 1 e "true"
foreach ( [ true, 1, 'true' ] as $yes ) {
	$check( false !== strpos( (string) wmwp_form_field_html( [ 'name' => 'a', 'type' => 'text', 'label' => 'A', 'required' => $yes ], 'a', 'text', 'it', 'f' ), ' required aria-required="true"' ), 'obbligatorio con ' . wp_json_encode( $yes ) );
}
foreach ( [ false, 0, null, '' ] as $no ) {
	$check( false === strpos( (string) wmwp_form_field_html( [ 'name' => 'a', 'type' => 'text', 'label' => 'A', 'required' => $no ], 'a', 'text', 'it', 'f' ), 'aria-required' ), 'facoltativo con ' . wp_json_encode( $no ) );
}
// Link della casella: basta un indirizzo http o https, senza cercare l'host nel DNS a ogni visita
$box = fn( $url ) => (string) wmwp_form_field_html( [ 'name' => 'p', 'type' => 'checkbox', 'label' => 'P', 'url' => $url ], 'p', 'checkbox', 'it', 'f' );
$check( false !== strpos( $box( 'https://sito.invalid/privacy' ), 'href="https://sito.invalid/privacy"' ), 'link della casella con un host che il server non risolve' );
$check( false === strpos( $box( 'javascript:alert(1)' ), '<a ' ) && false === strpos( $box( 'ftp://sito.test/x' ), '<a ' ) && false === strpos( $box( '' ), '<a ' ), 'link della casella: solo http e https' );
// Testo che ripiega su un'altra lingua: lo screen reader deve leggerlo in quella (WCAG 3.1.2)
$only_it = wmwp_form_field_html( [ 'name' => 'c', 'type' => 'select', 'label' => [ 'it' => 'Categoria' ], 'values' => [ [ 'value' => 'a', 'label' => [ 'it' => 'Frana' ] ], [ 'value' => 'b', 'label' => [ 'it' => 'Altro', 'en' => 'Other' ] ] ] ], 'c', 'select', 'en', 'f' );
$check( false !== strpos( (string) $only_it, '<span lang="it">Categoria</span>' ) && false !== strpos( (string) $only_it, '<option value="a" lang="it">Frana</option>' ) && false !== strpos( (string) $only_it, '<option value="b">Other</option>' ), 'testo solo italiano nella pagina inglese: lang="it"' );
$check( false === strpos( $box( '' ), ' lang=' ), 'testo senza lingue: nessun lang' );
// Segno dei campi obbligatori: un elemento vuoto, nascosto agli screen reader (c'è già aria-required), che il tema riempie
$html   = wmwp_form_html( 'segnalazione' );
$marker = '<span class="wmwp-form-required" aria-hidden="true"></span>';
$check( 3 === substr_count( $html, $marker ) && false !== strpos( $html, 'Descrizione' . $marker . '</label>' ) && false === strpos( $html, 'Comune' . $marker ), 'segno di obbligatorio solo sui tre campi obbligatori (' . substr_count( $html, $marker ) . ')' );
$before = function ( $text, $form_id ) {
	return $text . '<p class="prova">' . esc_html( $form_id ) . '</p>';
};
add_filter( 'wmwp_form_before_submit', $before, 10, 2 );
$check( false !== strpos( wmwp_form_html( 'segnalazione' ), '<p class="prova">segnalazione</p><p class="wmwp-form-actions">' ), 'testo del tema subito prima del pulsante' );
remove_filter( 'wmwp_form_before_submit', $before, 10 );

// Contenuto già scelto nell'indirizzo (oc:9179): il nome come testo fisso e l'id in un campo nascosto, niente select
$_GET['sentiero'] = '376';
$html             = wmwp_form_html( 'segnalazione' );
$check( 1 === preg_match( '/<span class="wmwp-form-fixed-value"[^>]*>(Sa Conca[^<]*)<\/span>/', $html, $m ) && false !== strpos( $html, ' type="hidden" name="data[sentiero]" value="376">' ), 'sentiero dell\'indirizzo: testo fisso e id nascosto' );
$check( 0 === preg_match( '/<select[^>]*name="data\[sentiero\]"/', $html ) && 1 === preg_match( '/wmwp-form-field--fixed">.*?<p class="wmwp-form-error" id="[^"]+" hidden><\/p><\/div>/', $html ), 'sentiero fisso: nessuna select, e un posto per l\'errore' );
$check( 1 === preg_match( '/<span class="wmwp-form-fixed-label"[^>]*>(Sentiero|Trail)<\/span>/', $html ), 'sentiero fisso: etichetta dello schema' );
foreach ( [ '', [ 'it' => '' ] ] as $blank ) {
	$check( false !== strpos( (string) wmwp_form_field_html( [ 'label' => $blank ] + wmwp_test_form()['fields'][0], 'sentiero', 'reportable', 'it', 'p' ), '<span class="wmwp-form-fixed-label">sentiero</span>' ), 'sentiero fisso con l\'etichetta vuota nello schema: il nome del campo' );
}
$fixed = wmwp_form_field_html( wmwp_test_form()['fields'][0], 'sentiero', 'reportable', 'en', 'segnalazione' );
$check( false !== strpos( (string) $fixed, '>Sa Conca trail (T 101)</span>' ) && false !== strpos( (string) $fixed, '>Trail</span>' ), 'sentiero fisso in inglese: nome ed etichetta inglesi' );
$_GET['sentiero'] = '90';
$check( false !== strpos( (string) wmwp_form_field_html( wmwp_test_form()['fields'][0], 'sentiero', 'reportable', 'en', 'segnalazione' ), '>Bidda (B 2)</span>' ), 'sentiero fisso senza nome inglese: nome italiano' );
// Un id che la select non avrebbe non si fissa: 77 è un cammino, escluso dal filter del form
foreach ( [ '99999', 'abc', '77', '', [ '376' ], '376 OR 1=1' ] as $wrong ) {
	$_GET['sentiero'] = $wrong;
	$html             = wmwp_form_html( 'segnalazione' );
	$check( 1 === preg_match( '/<select[^>]*name="data\[sentiero\]"/', $html ) && false === strpos( $html, 'type="hidden"' ) && false === strpos( $html, ' selected>' ), 'indirizzo con «' . wp_json_encode( $wrong ) . '»: select senza voci scelte' );
}
unset( $_GET['sentiero'] );
$check( 'https://site.test/segnalazioni/?sentiero=376' === wmwp_form_prefill_url( 'https://site.test/segnalazioni/', 'segnalazione', 376 ), 'indirizzo di precompilazione' );
$check( 'https://site.test/x/?a=1&sentiero=376' === wmwp_form_prefill_url( 'https://site.test/x/?a=1', 'segnalazione', 376 ), 'indirizzo con altri parametri' );

// Voto a stelle (oc:9179): un gruppo di radio native, con il numero di stelle come nome di ognuna
$use_config( true, [ wmwp_test_review_form() ] );
$html   = wmwp_form_html( 'recensione' );
$fields = wmwp_test_review_form()['fields'];
$rating = fn( int $i, string $lang ) => (string) wmwp_form_field_html( $fields[ $i ], $fields[ $i ]['name'], 'rating', $lang, 'recensione' );
$check( 3 === substr_count( $html, 'role="radiogroup"' ) && 13 === substr_count( $html, 'type="radio"' ), 'tre gruppi di stelle: 5 + 5 + 3 (' . substr_count( $html, 'type="radio"' ) . ')' );
preg_match_all( '/<input type="radio"[^>]*name="data\[overall\]"[^>]*value="(\d)"/', $html, $values_of );
$check( [ '1', '2', '3', '4', '5' ] === $values_of[1], 'valori da 1 a 5, mai 0' );
$overall = $rating( 1, 'it' );
$check( 1 === preg_match( '/<fieldset[^>]*id="recensione-overall"[^>]*aria-labelledby="recensione-overall\.legend"[^>]*aria-invalid="false"[^>]*aria-required="true"/', $overall ) && 1 === substr_count( $overall, 'wmwp-form-required' ) && false === strpos( $overall, 'wmwp-form-rating-clear' ), 'voto obbligatorio: aria-required sul gruppo, un segno solo, niente «togli il voto»' );
$check( false !== strpos( $overall, '<legend id="recensione-overall.legend">Valutazione generale<' ) && false !== strpos( $rating( 1, 'en' ), '>General rating<' ), 'legenda nella lingua chiesta' );
$stars = function ( int $n ): string {
	/* translators: %d: number of stars */
	return '<span class="screen-reader-text">' . esc_html( sprintf( _n( '%d star', '%d stars', $n, 'wp-package' ), $n ) ) . '</span>';
};
$check( false !== strpos( $overall, $stars( 1 ) ) && false !== strpos( $overall, $stars( 5 ) ) && false !== strpos( $overall, '<span class="wmwp-form-star" aria-hidden="true">★</span>' ), 'ogni stella ha il suo numero in parole, il simbolo è nascosto' );
$easy = $rating( 2, 'it' );
$check( false !== strpos( $easy, esc_html__( '(optional)', 'wp-package' ) ), 'voto facoltativo: segnato nella legenda' );
$check( 1 === preg_match( '/<button type="button" class="wmwp-form-rating-clear" aria-label="([^"]+)" hidden>([^<]+)<\/button>/', $easy, $m ) && 0 === strpos( html_entity_decode( $m[1] ), html_entity_decode( $m[2] ) ) && false !== strpos( $m[1], 'Facile da seguire' ), 'voto facoltativo: «togli il voto» nascosto, con il nome del voto' );
$check( 5 === wmwp_form_rating_max( [] ) && 3 === wmwp_form_rating_max( [ 'max' => 3 ] ) && 5 === wmwp_form_rating_max( [ 'max' => 1 ] ) && 5 === wmwp_form_rating_max( [ 'max' => 50 ] ) && 5 === wmwp_form_rating_max( [ 'max' => 'x' ] ), 'scala dallo schema, 5 se manca o è fuori da 2-10' );
$use_config( true, [ wmwp_test_form() ] );

// Tipo sconosciuto: saltato e scritto nel log
$form             = wmwp_test_form();
$form['fields'][] = [ 'name' => 'voto', 'type' => 'slider', 'label' => [ 'it' => 'Voto' ] ];
$use_config( true, [ $form ] );
$log = tempnam( sys_get_temp_dir(), 'wmwp' );
$old = ini_set( 'error_log', $log );
$html = wmwp_form_html( 'segnalazione' );
wmwp_form_html( 'segnalazione' );
ini_set( 'error_log', (string) $old );
$check( false === strpos( $html, 'data[voto]' ) && 1 === substr_count( (string) file_get_contents( $log ), 'voto' ), 'tipo sconosciuto saltato e scritto nel log una volta sola (' . substr_count( (string) file_get_contents( $log ), 'voto' ) . ')' );
unlink( $log );
$forget_logs();
$no_prefill = wmwp_test_form();
array_shift( $no_prefill['fields'] );
$use_config( true, [ $no_prefill ] );
$check( 'https://site.test/segnalazioni/' === wmwp_form_prefill_url( 'https://site.test/segnalazioni/', 'segnalazione', 376 ), 'form senza reportable: indirizzo invariato' );

// Form non disponibile
delete_option( WMWP_OPTION_FORMS_TOKEN );
$html = wmwp_form_html( 'segnalazione' );
$check( false === strpos( $html, '<form' ) && false !== strpos( $html, 'wmwp-form-unavailable' ) && false !== strpos( $html, esc_html__( 'This form is not available at the moment.', 'wp-package' ) ), 'non disponibile: testo e nessun form' );

// Shortcode: script e stile accodati solo con il form; lo script di Google solo fuori dal locale
wp_dequeue_script( 'wmwp-forms' );
wp_dequeue_script( 'wmwp-recaptcha' );
$use_config( true, [ wmwp_test_form() ] );
update_option( WMWP_OPTION_FORMS_TOKEN, 'tok', false );
$html = do_shortcode( '[wmwp_form id="segnalazione"]' );
$check( false !== strpos( $html, '<form' ) && wp_script_is( 'wmwp-forms', 'enqueued' ) && wp_style_is( 'wmwp-forms', 'enqueued' ) && wp_script_is( 'wmwp-recaptcha', 'enqueued' ), 'shortcode: form, script, stile e reCAPTCHA accodati' );
$check( false !== strpos( (string) wp_scripts()->registered['wmwp-recaptcha']->src, 'render=chiave-del-sito' ), 'reCAPTCHA con la chiave del sito' );
wp_dequeue_script( 'wmwp-recaptcha' );
putenv( 'WMWP_LOCAL_SKIP_RECAPTCHA=1' );
do_shortcode( '[wmwp_form id="segnalazione"]' );
$check( ! wp_script_is( 'wmwp-recaptcha', 'enqueued' ), 'in locale: niente script di Google' );
putenv( 'WMWP_LOCAL_SKIP_RECAPTCHA' );
wp_dequeue_script( 'wmwp-forms' );
delete_option( WMWP_OPTION_FORMS_TOKEN );
do_shortcode( '[wmwp_form id="segnalazione"]' );
$check( ! wp_script_is( 'wmwp-forms', 'enqueued' ), 'form non disponibile: niente script' );

$check( [] === $notices, 'nessun avviso PHP: ' . implode( ' | ', $notices ) );

restore_error_handler();
$restore();

if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
