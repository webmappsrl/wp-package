<?php
/**
 * Invio di un form dello shard in due passi (oc:9135, oc:9179).
 *
 * 1. `POST wmwp/v1/forms/verify` porta il biglietto di reCAPTCHA v3, che vale 2 minuti: WordPress lo verifica
 *    subito con Google e, se è valido, lo scambia con un lasciapassare monouso di 15 minuti.
 * 2. `POST wmwp/v1/forms` porta il lasciapassare con i dati e i file: WordPress lo consuma e chiama l'API dello
 *    shard con il token del sito. Così un upload lungo non fa scadere il biglietto.
 *
 * Il token dello shard e la chiave segreta di reCAPTCHA non arrivano mai al browser né ai log. In locale
 * (WMWP_LOCAL_SKIP_RECAPTCHA=1) la verifica si salta.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WMWP_FORM_TICKET_TTL      = 900;
const WMWP_RECAPTCHA_VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

/**
 * Azione di reCAPTCHA di un form: il biglietto chiesto per un form non vale per un altro, e nel pannello di Google le
 * richieste si leggono per form. reCAPTCHA ammette solo lettere, cifre, `/` e `_`: il trattino dell'id diventa `_`.
 */
function wmwp_form_action( string $form_id ): string {
	return 'form_' . preg_replace( '/[^A-Za-z0-9_]/', '_', $form_id );
}

/**
 * Una verifica è valida se Google risponde `success`, il punteggio è almeno la soglia delle impostazioni, l'azione è
 * quella del form e il dominio è quello del sito.
 *
 * @param array<string, mixed> $google Risposta di siteverify.
 */
function wmwp_recaptcha_check( array $google, string $host, string $form_id ): bool {
	return true === ( $google['success'] ?? false )
		&& is_numeric( $google['score'] ?? null )
		&& (float) $google['score'] >= wmwp_recaptcha_threshold()
		&& wmwp_form_action( $form_id ) === ( $google['action'] ?? '' )
		&& '' !== $host
		&& strtolower( (string) ( $google['hostname'] ?? '' ) ) === strtolower( $host );
}

/** Chiave del transient di un lasciapassare: lo sha1, così il lasciapassare non sta in chiaro nel database. */
function wmwp_form_ticket_key( string $ticket ): string {
	return 'wmwp_form_ticket_' . sha1( $ticket );
}

/** Nuovo lasciapassare monouso per un form, valido WMWP_FORM_TICKET_TTL secondi. */
function wmwp_form_ticket_issue( string $form_id ): string {
	$ticket = wp_generate_password( 32, false );
	set_transient( wmwp_form_ticket_key( $ticket ), $form_id, WMWP_FORM_TICKET_TTL );
	return $ticket;
}

/** Vero una volta sola, per un lasciapassare valido di quel form: lo cancella. */
function wmwp_form_ticket_take( string $ticket, string $form_id ): bool {
	if ( 1 !== preg_match( '/^[A-Za-z0-9]{32}$/', $ticket ) ) {
		return false;
	}
	$key = wmwp_form_ticket_key( $ticket );
	if ( $form_id !== get_transient( $key ) ) {
		return false;
	}
	return delete_transient( $key );
}

/** Risposta REST degli esiti: `status` lo legge lo script del form, `code` resta per chi chiama la rotta da sé. */
function wmwp_form_rest_reply( int $http, string $status, array $extra = [] ): WP_REST_Response {
	return new WP_REST_Response( array_merge( [ 'status' => $status ], $extra ), $http );
}

/** Primo passo: verifica del biglietto di reCAPTCHA e lasciapassare. */
function wmwp_form_verify_rest( WP_REST_Request $request ): WP_REST_Response {
	$form_id = (string) $request->get_param( 'form_id' );
	if ( ! wmwp_form_available( $form_id ) ) {
		return wmwp_form_rest_reply( 404, 'error', [ 'code' => 'wmwp_form_unavailable' ] );
	}
	if ( wmwp_forms_local_skip() ) {
		return wmwp_form_rest_reply( 200, 'verified', [ 'ticket' => wmwp_form_ticket_issue( $form_id ) ] );
	}
	$response = wp_remote_post(
		WMWP_RECAPTCHA_VERIFY_URL,
		[
			'timeout' => 10,
			'body'    => [
				'secret'   => (string) get_option( WMWP_OPTION_RECAPTCHA_SECRET, '' ),
				'response' => (string) $request->get_param( 'token' ),
			],
		]
	);
	$rejected = wmwp_form_rest_reply( 403, 'captcha', [ 'code' => 'wmwp_form_captcha' ] );
	if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
		$reason = is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . (int) wp_remote_retrieve_response_code( $response );
		error_log( 'wp-package: form ' . $form_id . ' not verified, reCAPTCHA unreachable: ' . $reason ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		wmwp_forms_status_record( 0, 'reCAPTCHA did not answer', $form_id );
		return $rejected;
	}
	$google = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	$google = is_array( $google ) ? $google : [];
	if ( wmwp_recaptcha_check( $google, (string) wp_parse_url( home_url(), PHP_URL_HOST ), $form_id ) ) {
		return wmwp_form_rest_reply( 200, 'verified', [ 'ticket' => wmwp_form_ticket_issue( $form_id ) ] );
	}
	$errors = is_array( $google['error-codes'] ?? null ) ? array_map( 'strval', $google['error-codes'] ) : [];
	error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		sprintf(
			'wp-package: form %s rejected by reCAPTCHA: success %s, score %s, action %s, hostname %s, errors %s',
			$form_id,
			true === ( $google['success'] ?? false ) ? 'yes' : 'no',
			is_numeric( $google['score'] ?? null ) ? (string) $google['score'] : '-',
			sanitize_key( (string) ( $google['action'] ?? '-' ) ),
			sanitize_text_field( (string) ( $google['hostname'] ?? '-' ) ),
			$errors ? implode( ',', array_map( 'sanitize_key', $errors ) ) : '-'
		)
	);
	// Solo gli errori di configurazione vanno nella riga di stato: un robot respinto non è un problema del sito
	if ( array_intersect( $errors, [ 'missing-input-secret', 'invalid-input-secret' ] ) ) {
		wmwp_forms_status_record( 403, 'reCAPTCHA secret key rejected by Google', $form_id );
	}
	return $rejected;
}

/**
 * File di un campo da `$_FILES['files']` (`files[<name>][]`). Un file oltre `upload_max_filesize` del PHP di WordPress
 * rende `too_large`; uno perso per strada (invio interrotto, disco pieno, cartella temporanea assente) rende `error`:
 * senza, chi scrive leggerebbe «Grazie» e l'allegato non sarebbe arrivato.
 *
 * @param array<string, mixed> $uploads `$_FILES['files']`.
 * @return list<array{path:string, name:string, type:string}>|string Elenco dei file, `too_large` o `error`.
 */
function wmwp_form_uploaded_files( array $uploads, string $name ) {
	$names = is_array( $uploads['name'][ $name ] ?? null ) ? $uploads['name'][ $name ] : [];
	$files = [];
	foreach ( $names as $i => $file_name ) {
		$error = (int) ( $uploads['error'][ $name ][ $i ] ?? UPLOAD_ERR_NO_FILE );
		if ( in_array( $error, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) ) {
			return 'too_large';
		}
		// Il campo lasciato vuoto arriva comunque, con questo codice
		if ( UPLOAD_ERR_NO_FILE === $error ) {
			continue;
		}
		$path = (string) ( $uploads['tmp_name'][ $name ][ $i ] ?? '' );
		if ( UPLOAD_ERR_OK !== $error || '' === $path || ! is_readable( $path ) ) {
			error_log( sprintf( 'wp-package: form field %s: attachment lost on this server, upload error %d', $name, $error ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			return 'error';
		}
		$files[] = [
			'path' => $path,
			'name' => sanitize_file_name( (string) $file_name ),
			'type' => (string) ( $uploads['type'][ $name ][ $i ] ?? '' ),
		];
	}
	return $files;
}

/**
 * Campi sbagliati di un 422 dello shard, per nome del campo del form: `data.messaggio` e `files.foto.0` diventano
 * `messaggio` e `foto`, `files` (il totale dei file) il primo campo `file`. Null se l'API nomina qualcosa che il form
 * non ha: lo schema della copia è più vecchio di quello dello shard.
 *
 * @param array<string, mixed> $errors Chiavi di `errors` della risposta.
 * @return array<string, true>|null
 */
function wmwp_form_invalid_fields( array $errors, array $form ): ?array {
	$names = [];
	$first = '';
	foreach ( $form['fields'] as $field ) {
		$name = is_array( $field ) ? (string) ( $field['name'] ?? '' ) : '';
		if ( '' !== $name ) {
			$names[] = $name;
			$first   = '' === $first && 'file' === ( $field['type'] ?? '' ) ? $name : $first;
		}
	}
	$invalid = [];
	foreach ( array_keys( $errors ) as $key ) {
		$parts = explode( '.', (string) $key );
		$name  = 'files' === $parts[0] && ! isset( $parts[1] ) ? $first : (string) ( $parts[1] ?? '' );
		if ( ! in_array( $parts[0], [ 'data', 'files' ], true ) || ! in_array( $name, $names, true ) ) {
			return null;
		}
		$invalid[ $name ] = true;
	}
	return $invalid ?: null;
}

/** Motivo breve di un errore dello shard per la riga di stato e il log: niente dati del form. */
function wmwp_form_failure_reason( array $result ): string {
	switch ( $result['code'] ) {
		case 0:
			return 'the shard did not answer: ' . sanitize_text_field( $result['error'] );
		case 401:
			return 'token rejected by the shard';
		case 404:
			return 'app or forms API not found on the shard';
		case 413:
			return 'files too large for the shard';
		case 422:
			// I campi come li scrive lo shard (data.message, files.photo.0): solo lettere, cifre, punto, trattino e _
			return 'data rejected by the shard: ' . implode( ', ', array_map( fn( $key ): string => (string) preg_replace( '/[^A-Za-z0-9_.-]/', '', (string) $key ), array_keys( is_array( $result['data']['errors'] ?? null ) ? $result['data']['errors'] : [] ) ) );
		case 429:
			return 'too many requests to the shard';
		default:
			return 'unexpected answer from the shard';
	}
}

/** Secondo passo: consuma il lasciapassare e inoltra dati e file allo shard con il token del sito. */
function wmwp_form_submit_rest( WP_REST_Request $request ): WP_REST_Response {
	// Oltre post_max_size PHP butta il corpo: senza questo controllo la risposta sarebbe «lasciapassare mancante»
	$length = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
	$limit  = wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) );
	if ( $limit > 0 && $length > $limit ) {
		return wmwp_form_rest_reply( 413, 'too_large' );
	}
	$form_id = sanitize_key( is_scalar( $request->get_param( 'form_id' ) ) ? (string) $request->get_param( 'form_id' ) : '' );
	$form    = wmwp_form_available( $form_id ) ? wmwp_form( $form_id ) : null;
	if ( null === $form ) {
		return wmwp_form_rest_reply( 404, 'error', [ 'code' => 'wmwp_form_unavailable' ] );
	}
	$ticket = $request->get_param( 'ticket' );
	if ( ! is_string( $ticket ) || ! wmwp_form_ticket_take( $ticket, $form_id ) ) {
		return wmwp_form_rest_reply( 403, 'captcha', [ 'code' => 'wmwp_form_captcha' ] );
	}

	// Solo i campi dello schema: l'API rifiuta ogni nome che non conosce
	$data    = is_array( $request->get_param( 'data' ) ) ? $request->get_param( 'data' ) : [];
	$uploads = is_array( $request->get_file_params()['files'] ?? null ) ? $request->get_file_params()['files'] : [];
	$fields  = [ 'form_id' => $form_id ];
	$files   = [];
	foreach ( $form['fields'] as $field ) {
		$name = is_array( $field ) ? (string) ( $field['name'] ?? '' ) : '';
		if ( 1 !== preg_match( '/^[A-Za-z0-9_-]+$/', $name ) ) {
			continue;
		}
		if ( 'file' === ( $field['type'] ?? '' ) ) {
			$list = wmwp_form_uploaded_files( $uploads, $name );
			if ( is_string( $list ) ) {
				if ( 'too_large' !== $list ) {
					wmwp_forms_status_record( 500, 'attachment lost on this server', $form_id );
				}
				return wmwp_form_rest_reply( 'too_large' === $list ? 413 : 500, $list );
			}
			if ( $list ) {
				$files[ $name ] = $list;
			}
		} elseif ( 'rating' === ( $field['type'] ?? '' ) ) {
			// Un voto è un intero da 1 al numero di stelle: un valore diverso non viene dal form e non parte
			$stars = is_string( $data[ $name ] ?? null ) && ctype_digit( $data[ $name ] ) ? (int) $data[ $name ] : 0;
			if ( $stars >= 1 && $stars <= wmwp_form_rating_max( $field ) ) {
				$fields[ 'data[' . $name . ']' ] = (string) $stars;
			}
		} elseif ( isset( $data[ $name ] ) && is_scalar( $data[ $name ] ) && '' !== (string) $data[ $name ] ) {
			// Il browser manda gli a capo come CRLF: lo shard ne conterebbe due per ognuno nel limite di lunghezza
			$fields[ 'data[' . $name . ']' ] = str_replace( "\r\n", "\n", (string) $data[ $name ] );
		}
	}

	$result = wmwp_http_post_multipart( wmwp_shard_form_submit_url( (int) get_option( WMWP_OPTION_APP_ID, 0 ) ), $fields, $files, (string) get_option( WMWP_OPTION_FORMS_TOKEN, '' ), 60 );
	if ( 201 === $result['code'] ) {
		wmwp_forms_status_record( 201, '', $form_id );
		return wmwp_form_rest_reply( 200, 'sent' );
	}
	$reason = wmwp_form_failure_reason( $result );
	wmwp_forms_status_record( $result['code'], $reason, $form_id );
	error_log( sprintf( 'wp-package: form %s not sent, the shard answered %d: %s', $form_id, $result['code'], $reason ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions

	if ( 422 === $result['code'] ) {
		$invalid = wmwp_form_invalid_fields( is_array( $result['data']['errors'] ?? null ) ? $result['data']['errors'] : [], $form );
		if ( null !== $invalid ) {
			return wmwp_form_rest_reply( 422, 'invalid', [ 'errors' => $invalid ] );
		}
		// Lo shard conosce campi che la copia dello schema non ha: si rilegge il config.json per il prossimo visitatore
		wmwp_app_config_sync();
		return wmwp_form_rest_reply( 502, 'error' );
	}
	if ( 413 === $result['code'] ) {
		return wmwp_form_rest_reply( 413, 'too_large' );
	}
	if ( 429 === $result['code'] ) {
		$wait = (string) ( $result['headers']['retry-after'] ?? '' );
		return wmwp_form_rest_reply( 429, 'busy', [ 'retry_after' => ctype_digit( $wait ) && (int) $wait > 0 ? (int) $wait : 60 ] );
	}
	return wmwp_form_rest_reply( 502, 'error' );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'wmwp/v1',
			'/forms/verify',
			[
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => 'wmwp_form_verify_rest',
				'args'                => [
					'form_id' => [
						'required'          => true,
						'sanitize_callback' => fn( $value ) => sanitize_key( is_scalar( $value ) ? (string) $value : '' ),
					],
					'token'   => [
						'required'          => true,
						'validate_callback' => fn( $value ) => is_string( $value ) && '' !== $value && strlen( $value ) <= 4096,
					],
				],
			]
		);
		// Nessun argomento obbligatorio: oltre post_max_size il corpo arriva vuoto, e la risposta deve dire «troppo grande»
		register_rest_route(
			'wmwp/v1',
			'/forms',
			[
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => 'wmwp_form_submit_rest',
			]
		);
	}
);
