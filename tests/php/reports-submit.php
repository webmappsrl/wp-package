<?php
/**
 * Test (oc:9135): invio delle segnalazioni in due passi. Verifica di reCAPTCHA (successo, soglia, azione, dominio),
 * lasciapassare monouso, verifica saltata in locale, log dei rifiuti senza dati del visitatore; inoltro allo shard con il
 * token, esiti per ogni risposta (201, 422, 413, 429, 401, rete), richiesta oltre post_max_size, riga di stato. Google e
 * lo shard non
 * si chiamano mai: risposte finte con pre_http_request.
 * Si lancia con: wp eval-file tests/php/reports-submit.php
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

foreach ( [ 'wmwp_recaptcha_check', 'wmwp_report_ticket_issue', 'wmwp_report_ticket_take', 'wmwp_report_shard_url' ] as $function ) {
	if ( ! function_exists( $function ) ) {
		echo "FAIL: {$function} non esiste\n";
		exit( 1 );
	}
}
require_once __DIR__ . '/reports-fixture.php';

$saved = [];
foreach ( [ WMWP_OPTION_SHARD, WMWP_OPTION_APP_ID, WMWP_APP_CONFIG_OPTION, WMWP_OPTION_RECAPTCHA_SITE_KEY, WMWP_OPTION_RECAPTCHA_SECRET, WMWP_OPTION_REPORTS_TOKEN, WMWP_OPTION_RECAPTCHA_THRESHOLD, WMWP_REPORTS_STATUS_OPTION, WMWP_LIVE_LOCK_OPTION ] as $name ) {
	$saved[ $name ] = get_option( $name, null );
}
$saved_env = getenv( 'WMWP_LOCAL_SKIP_RECAPTCHA' );
$saved_log = (string) ini_get( 'error_log' );
$log       = (string) tempnam( sys_get_temp_dir(), 'wmwp' );
$restore   = function () use ( $saved, $saved_env, $saved_log, $log ) {
	foreach ( $saved as $name => $value ) {
		null === $value ? delete_option( $name ) : update_option( $name, $value, false );
	}
	putenv( false === $saved_env ? 'WMWP_LOCAL_SKIP_RECAPTCHA' : 'WMWP_LOCAL_SKIP_RECAPTCHA=' . $saved_env );
	ini_set( 'error_log', $saved_log );
	if ( is_file( $log ) ) {
		unlink( $log );
	}
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore ) {
		$restore();
		echo 'FAIL: errore nel test: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);
ini_set( 'error_log', $log );
putenv( 'WMWP_LOCAL_SKIP_RECAPTCHA' );
update_option( WMWP_OPTION_SHARD, 'forestasdev' );
update_option( WMWP_OPTION_APP_ID, 1 );
update_option( WMWP_APP_CONFIG_OPTION, [ 'url' => wmwp_app_config_url(), 'config' => [ 'APP' => [ 'report_form' => [ wmwp_test_report_form() ] ], 'OPTIONS' => [ 'reports_enabled' => true ] ] ], false );
update_option( WMWP_OPTION_REPORTS_TOKEN, 'token-del-sito', false );
update_option( WMWP_OPTION_RECAPTCHA_SITE_KEY, 'chiave-del-sito', false );
update_option( WMWP_OPTION_RECAPTCHA_SECRET, 'segreto-del-sito', false );
delete_option( WMWP_OPTION_RECAPTCHA_THRESHOLD );
delete_option( WMWP_REPORTS_STATUS_OPTION );
// Il visitatore: un indirizzo riconoscibile che non deve finire nel log
$_SERVER['REMOTE_ADDR'] = 'indirizzo-del-visitatore';

// Google e shard finti: ogni chiamata si registra
$calls   = [];
$replies = [];
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$calls, &$replies ) {
		$calls[] = [ 'url' => $url, 'args' => $args ];
		foreach ( $replies as $prefix => $reply ) {
			if ( 0 === strpos( $url, $prefix ) ) {
				return $reply;
			}
		}
		return new WP_Error( 'http_request_failed', 'richiesta non prevista dal test: ' . $url );
	},
	10,
	3
);
$reply  = function ( int $code, $body, array $headers = [] ): array {
	return [
		'headers'  => $headers,
		'body'     => is_string( $body ) ? $body : (string) wp_json_encode( $body ),
		'response' => [ 'code' => $code, 'message' => '' ],
		'cookies'  => [],
		'filename' => null,
	];
};
$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );
$google = fn( array $over = [] ) => array_merge( [ 'success' => true, 'score' => 0.9, 'action' => 'report', 'hostname' => $host, 'challenge_ts' => gmdate( 'c' ) ], $over );
$verify = function ( string $form_id, string $token ) {
	$request = new WP_REST_Request( 'POST', '/wmwp/v1/reports/verify' );
	$request->set_param( 'form_id', $form_id );
	$request->set_param( 'token', $token );
	return rest_do_request( $request );
};

// 1. Regole della verifica
$check( true === wmwp_recaptcha_check( $google(), $host ), 'verifica valida' );
$check( false === wmwp_recaptcha_check( $google( [ 'score' => 0.3 ] ), $host ), 'punteggio sotto la soglia 0.5' );
$check( false === wmwp_recaptcha_check( $google( [ 'action' => 'login' ] ), $host ), 'azione diversa' );
$check( false === wmwp_recaptcha_check( $google( [ 'hostname' => 'altro.example' ] ), $host ), 'dominio diverso' );
$check( false === wmwp_recaptcha_check( $google( [ 'success' => false ] ), $host ), 'success falso' );
$check( false === wmwp_recaptcha_check( [ 'success' => true ], $host ), 'risposta senza punteggio' );
update_option( WMWP_OPTION_RECAPTCHA_THRESHOLD, '0.3', false );
$check( true === wmwp_recaptcha_check( $google( [ 'score' => 0.3 ] ), $host ), 'soglia 0.3 dalle impostazioni' );
delete_option( WMWP_OPTION_RECAPTCHA_THRESHOLD );

// 2. Rotta di verifica
$replies  = [ 'https://www.google.com/recaptcha/api/siteverify' => $reply( 200, $google() ) ];
$calls    = [];
$response = $verify( 'segnalazione', 'biglietto-di-google' );
$ticket   = (string) ( $response->get_data()['ticket'] ?? '' );
$check( 200 === $response->get_status() && 1 === preg_match( '/^[A-Za-z0-9]{32}$/', $ticket ), 'verifica valida: lasciapassare di 32 caratteri' );
$body = $calls[0]['args']['body'] ?? [];
$check( 1 === count( $calls ) && 'segreto-del-sito' === ( $body['secret'] ?? '' ) && 'biglietto-di-google' === ( $body['response'] ?? '' ), 'Google chiamato con chiave segreta e biglietto' );
$check( false === strpos( (string) wp_json_encode( $response->get_data() ), 'segreto' ), 'la risposta non contiene la chiave segreta' );

$replies  = [ 'https://www.google.com/recaptcha/api/siteverify' => $reply( 200, $google( [ 'score' => 0.2 ] ) ) ];
$response = $verify( 'segnalazione', 'biglietto-di-un-robot' );
$logged   = (string) file_get_contents( $log );
$check( 403 === $response->get_status() && 'wmwp_report_captcha' === ( $response->get_data()['code'] ?? '' ) && 'captcha' === ( $response->get_data()['status'] ?? '' ), 'punteggio basso: 403 captcha' );
$check( false !== strpos( $logged, 'score 0.2' ) && false !== strpos( $logged, 'action report' ), 'rifiuto nel log con punteggio e azione' );
$check( false === strpos( $logged, 'indirizzo-del-visitatore' ) && false === strpos( $logged, 'segreto' ) && false === strpos( $logged, 'biglietto' ), 'il log non ha dati del visitatore né segreti' );
$check( null === wmwp_reports_status()['last_error'], 'un rifiuto per punteggio non tocca la riga di stato' );

$replies  = [ 'https://www.google.com/recaptcha/api/siteverify' => new WP_Error( 'http_request_failed', 'cURL error 28' ) ];
$response = $verify( 'segnalazione', 'biglietto' );
$check( 403 === $response->get_status() && 0 === ( wmwp_reports_status()['last_error']['code'] ?? null ), 'Google irraggiungibile: 403 e riga di stato con codice 0' );
$replies  = [ 'https://www.google.com/recaptcha/api/siteverify' => $reply( 200, [ 'success' => false, 'error-codes' => [ 'invalid-input-secret' ] ] ) ];
$response = $verify( 'segnalazione', 'biglietto' );
$check( 403 === $response->get_status() && false !== strpos( (string) ( wmwp_reports_status()['last_error']['reason'] ?? '' ), 'secret key' ), 'chiave segreta rifiutata: riga di stato' );

$check( 404 === $verify( 'altro', 'biglietto' )->get_status(), 'form che non c\'è: 404' );
$check( 400 === $verify( 'segnalazione', '' )->get_status(), 'senza biglietto: 400' );

// 3. Lasciapassare monouso
$ticket = wmwp_report_ticket_issue( 'segnalazione' );
$check( false === wmwp_report_ticket_take( $ticket, 'altro' ), 'lasciapassare di un altro form: rifiutato' );
$check( true === wmwp_report_ticket_take( $ticket, 'segnalazione' ), 'lasciapassare valido la prima volta' );
$check( false === wmwp_report_ticket_take( $ticket, 'segnalazione' ), 'lasciapassare già usato: rifiutato' );
$check( false === wmwp_report_ticket_take( '', 'segnalazione' ) && false === wmwp_report_ticket_take( 'inventato', 'segnalazione' ), 'lasciapassare vuoto o inventato: rifiutato' );

// 4. In locale la verifica si salta
putenv( 'WMWP_LOCAL_SKIP_RECAPTCHA=1' );
delete_option( WMWP_OPTION_RECAPTCHA_SECRET );
$calls    = [];
$replies  = [];
$response = $verify( 'segnalazione', 'qualsiasi' );
$check( 200 === $response->get_status() && '' !== (string) ( $response->get_data()['ticket'] ?? '' ) && [] === $calls, 'in locale: lasciapassare senza chiamare Google' );
putenv( 'WMWP_LOCAL_SKIP_RECAPTCHA' );

// 5. Invio allo shard
update_option( WMWP_OPTION_RECAPTCHA_SECRET, 'segreto-del-sito', false );
$shard = wmwp_report_shard_url( 1 );
$check( 'https://forestas.dev.maphub.it/api/app/1/reports' === $shard, 'indirizzo dell\'API delle segnalazioni' );
$file = (string) tempnam( sys_get_temp_dir(), 'wmwp' );
file_put_contents( $file, 'immagine' );
$submit = function ( ?string $ticket, array $data, bool $with_file = false ) use ( $file ) {
	$request = new WP_REST_Request( 'POST', '/wmwp/v1/reports' );
	$request->set_body_params( array_filter( [ 'form_id' => 'segnalazione', 'ticket' => $ticket, 'data' => $data ], fn( $v ) => null !== $v ) );
	if ( $with_file ) {
		$request->set_file_params( [ 'files' => [ 'name' => [ 'foto' => [ 'a.jpg' ] ], 'type' => [ 'foto' => [ 'image/jpeg' ] ], 'tmp_name' => [ 'foto' => [ $file ] ], 'error' => [ 'foto' => [ UPLOAD_ERR_OK ] ], 'size' => [ 'foto' => [ 8 ] ] ] ] );
	}
	return rest_do_request( $request );
};
$data = [ 'email' => 'utente@example.test', 'messaggio' => 'Albero caduto', 'sentiero' => '376', 'privacy' => '1', 'estraneo' => 'non nello schema' ];
delete_option( WMWP_REPORTS_STATUS_OPTION );

$replies  = [ $shard => $reply( 201, [ 'id' => 9 ] ) ];
$calls    = [];
$ticket   = wmwp_report_ticket_issue( 'segnalazione' );
$response = $submit( $ticket, $data, true );
$sent     = $calls[0] ?? [];
$body     = (string) ( $sent['args']['body'] ?? '' );
$check( 200 === $response->get_status() && 'sent' === ( $response->get_data()['status'] ?? '' ), '201 dello shard: inviata' );
$check( $shard === ( $sent['url'] ?? '' ) && 'Bearer token-del-sito' === ( $sent['args']['headers']['Authorization'] ?? '' ), 'shard chiamato con il token del sito' );
$check( false !== strpos( $body, 'name="data[messaggio]"' ) && false !== strpos( $body, "Albero caduto\r\n" ) && false !== strpos( $body, 'name="files[foto][]"; filename="a.jpg"' ), 'dati e file inoltrati' );
$check( false === strpos( $body, 'estraneo' ) && false === strpos( $body, 'name="ticket"' ), 'niente campi fuori dallo schema né il lasciapassare' );
$check( false === strpos( (string) wp_json_encode( $response->get_data() ), 'token-del-sito' ), 'la risposta non contiene il token' );
$check( abs( time() - (int) wmwp_reports_status()['last_success_at'] ) < 5, 'riga di stato: ultimo invio riuscito' );
$calls = [];
$check( 'captcha' === ( $submit( $ticket, $data )->get_data()['status'] ?? '' ) && [] === $calls, 'lasciapassare già usato: captcha, shard non chiamato' );
$check( 'captcha' === ( $submit( null, $data )->get_data()['status'] ?? '' ) && [] === $calls, 'senza lasciapassare: captcha, shard non chiamato' );

$replies  = [ $shard => $reply( 422, [ 'message' => 'x', 'errors' => [ 'data.messaggio' => [ 'Il campo è obbligatorio.' ], 'files.foto.0' => [ 'x' ] ] ] ) ];
$response = $submit( wmwp_report_ticket_issue( 'segnalazione' ), $data );
$check( 'invalid' === ( $response->get_data()['status'] ?? '' ) && [ 'messaggio' => true, 'foto' => true ] === ( $response->get_data()['errors'] ?? null ), '422: campi sbagliati per nome, senza il testo dell\'API' );
$check( false === strpos( (string) wp_json_encode( $response->get_data() ), 'obbligatorio' ), '422: il testo dell\'API non passa' );
// Nel motivo (riga di stato e log) i campi restano come li scrive lo shard, con i punti; il resto si toglie
$reason = wmwp_report_failure_reason( [ 'code' => 422, 'data' => [ 'errors' => [ 'data.messaggio' => [ 'x' ], 'files.foto.0' => [ 'x' ], '<b>x</b>' => [ 'x' ] ] ] ] );
$check( 'data rejected by the shard: data.messaggio, files.foto.0, bxb' === $reason, '422: campi nel motivo con i punti (' . $reason . ')' );

$synced = 0;
add_action( 'pre_http_request', function ( $pre, $args, $url ) use ( &$synced ) {
	if ( false !== strpos( (string) $url, 'config.json' ) ) {
		++$synced;
	}
	return $pre;
}, 5, 3 );
$replies  = [ $shard => $reply( 422, [ 'message' => 'x', 'errors' => [ 'data.campo_nuovo' => [ 'x' ] ] ] ) ];
$response = $submit( wmwp_report_ticket_issue( 'segnalazione' ), $data );
$check( 'error' === ( $response->get_data()['status'] ?? '' ) && $synced > 0, '422 su un campo che il form non ha: errore e config.json riletto' );

$replies  = [ $shard => $reply( 429, [ 'message' => 'Too Many Attempts.' ], [ 'retry-after' => '37' ] ) ];
$response = $submit( wmwp_report_ticket_issue( 'segnalazione' ), $data );
$check( 'busy' === ( $response->get_data()['status'] ?? '' ) && 37 === ( $response->get_data()['retry_after'] ?? null ), '429: occupato con Retry-After' );
$replies  = [ $shard => $reply( 429, [ 'message' => 'Too Many Attempts.' ] ) ];
$check( 60 === ( $submit( wmwp_report_ticket_issue( 'segnalazione' ), $data )->get_data()['retry_after'] ?? null ), '429 senza Retry-After: 60 secondi' );
$replies  = [ $shard => $reply( 413, '<html>Request Entity Too Large</html>' ) ];
$check( 'too_large' === ( $submit( wmwp_report_ticket_issue( 'segnalazione' ), $data )->get_data()['status'] ?? '' ), '413: file troppo grandi' );
$replies  = [ $shard => $reply( 401, [ 'message' => 'Unauthenticated.' ] ) ];
$check( 'error' === ( $submit( wmwp_report_ticket_issue( 'segnalazione' ), $data )->get_data()['status'] ?? '' ) && 401 === ( wmwp_reports_status()['last_error']['code'] ?? null ) && 'token rejected by the shard' === ( wmwp_reports_status()['last_error']['reason'] ?? null ), '401: errore e riga di stato' );
$replies  = [ $shard => new WP_Error( 'http_request_failed', 'cURL error 28: timeout' ) ];
$check( 'error' === ( $submit( wmwp_report_ticket_issue( 'segnalazione' ), $data )->get_data()['status'] ?? '' ) && 0 === ( wmwp_reports_status()['last_error']['code'] ?? null ), 'shard irraggiungibile: errore e riga di stato con codice 0' );
$check( false === strpos( (string) file_get_contents( $log ), 'token-del-sito' ) && false === strpos( (string) file_get_contents( $log ), 'Albero caduto' ), 'il log non ha il token né i dati del form' );

// Richiesta oltre post_max_size: PHP butta il corpo, la risposta è «troppo grande», non «captcha»
$calls                     = [];
$_SERVER['CONTENT_LENGTH'] = (string) ( wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) ) + 1 );
$response                  = rest_do_request( new WP_REST_Request( 'POST', '/wmwp/v1/reports' ) );
unset( $_SERVER['CONTENT_LENGTH'] );
$check( 'too_large' === ( $response->get_data()['status'] ?? '' ) && [] === $calls, 'oltre post_max_size: too_large, shard non chiamato' );
unlink( $file );

$restore();

if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
