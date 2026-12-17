<?php
/**
 * Impostazioni dei form dello shard (oc:9135, oc:9179), uguali per tutti i form: chiavi di reCAPTCHA v3, token dello shard e soglia del punteggio,
 * nella pagina WP Package. I due campi segreti non mostrano mai il valore salvato e, lasciati vuoti, lo conservano.
 * Sotto i campi la riga di stato: ultimo invio riuscito e ultimo errore, con codice, ora e motivo breve.
 * In locale la verifica di reCAPTCHA si salta con la variabile d'ambiente WMWP_LOCAL_SKIP_RECAPTCHA=1, che imposta
 * solo il compose locale del sito (stesso schema di WMWP_LOCAL_TESTS).
 * Le option del token e dello stato conservano il nome di quando i form erano solo le segnalazioni: cambiarlo
 * obbligherebbe a riscrivere il token nei siti già configurati.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WMWP_OPTION_RECAPTCHA_SITE_KEY   = 'wmwp_recaptcha_site_key';
const WMWP_OPTION_RECAPTCHA_SECRET     = 'wmwp_recaptcha_secret_key';
const WMWP_OPTION_FORMS_TOKEN          = 'wmwp_reports_token';
const WMWP_OPTION_RECAPTCHA_THRESHOLD  = 'wmwp_recaptcha_threshold';
const WMWP_FORMS_STATUS_OPTION         = 'wmwp_reports_status';
const WMWP_RECAPTCHA_DEFAULT_THRESHOLD = 0.5;

/**
 * Sanitize di un campo segreto: un valore vuoto conserva quello salvato, così salvare la pagina senza riscrivere
 * il token non lo cancella.
 */
function wmwp_forms_keep_secret( string $option ): callable {
	return function ( $value ) use ( $option ) {
		$value = trim( (string) $value );
		return '' === $value ? (string) get_option( $option, '' ) : sanitize_text_field( $value );
	};
}

/** Soglia del punteggio di reCAPTCHA, fra 0 e 1; 0.5 se manca o non è valida. */
function wmwp_recaptcha_threshold(): float {
	$value = get_option( WMWP_OPTION_RECAPTCHA_THRESHOLD, '' );
	if ( ! is_numeric( $value ) ) {
		return WMWP_RECAPTCHA_DEFAULT_THRESHOLD;
	}
	$value = (float) $value;
	return $value >= 0 && $value <= 1 ? $value : WMWP_RECAPTCHA_DEFAULT_THRESHOLD;
}

/** Sanitize della soglia: un valore fuori da 0-1 torna al predefinito. */
function wmwp_recaptcha_sanitize_threshold( $value ): string {
	return is_numeric( $value ) && (float) $value >= 0 && (float) $value <= 1 ? (string) (float) $value : (string) WMWP_RECAPTCHA_DEFAULT_THRESHOLD;
}

/** Vero solo nel container locale, dove la verifica di reCAPTCHA si salta. */
function wmwp_forms_local_skip(): bool {
	return '1' === getenv( 'WMWP_LOCAL_SKIP_RECAPTCHA' );
}

/** Token dello shard presente, e chiavi di reCAPTCHA presenti oppure verifica saltata in locale. */
function wmwp_forms_configured(): bool {
	if ( '' === (string) get_option( WMWP_OPTION_FORMS_TOKEN, '' ) ) {
		return false;
	}
	if ( wmwp_forms_local_skip() ) {
		return true;
	}
	return '' !== (string) get_option( WMWP_OPTION_RECAPTCHA_SITE_KEY, '' ) && '' !== (string) get_option( WMWP_OPTION_RECAPTCHA_SECRET, '' );
}

/**
 * Registra l'esito di un invio nella riga di stato: 201 aggiorna l'ultimo invio riuscito, ogni altro codice
 * l'ultimo errore (0 = shard irraggiungibile), con l'id del form. Il motivo è breve e non contiene i dati inviati.
 */
function wmwp_forms_status_record( int $code, string $reason, string $form_id ): void {
	$status = wmwp_forms_status();
	if ( 201 === $code ) {
		$status['last_success_at'] = time();
	} else {
		$status['last_error'] = [
			'code'   => $code,
			'at'     => time(),
			'reason' => $reason,
			'form'   => $form_id,
		];
	}
	update_option( WMWP_FORMS_STATUS_OPTION, $status, false );
}

/**
 * Motivo dell'ultimo errore nella lingua del pannello. Nel database e nel log il motivo resta in inglese, com'è scritto
 * da wmwp_form_failure_reason() e dalla verifica di reCAPTCHA; un motivo che qui manca si mostra com'è.
 */
function wmwp_forms_reason_label( string $reason ): string {
	$fixed = [
		'reCAPTCHA did not answer'                  => __( 'reCAPTCHA did not answer', 'wp-package' ),
		'reCAPTCHA secret key rejected by Google'   => __( 'reCAPTCHA secret key rejected by Google', 'wp-package' ),
		'attachment lost on this server'            => __( 'attachment lost on this server', 'wp-package' ),
		'token rejected by the shard'               => __( 'token rejected by the shard', 'wp-package' ),
		'app or forms API not found on the shard'   => __( 'app or forms API not found on the shard', 'wp-package' ),
		'files too large for the shard'             => __( 'files too large for the shard', 'wp-package' ),
		'too many requests to the shard'            => __( 'too many requests to the shard', 'wp-package' ),
		'unexpected answer from the shard'          => __( 'unexpected answer from the shard', 'wp-package' ),
	];
	if ( isset( $fixed[ $reason ] ) ) {
		return $fixed[ $reason ];
	}
	$with_detail = [
		/* translators: %s: error of the HTTP request to the shard */
		'the shard did not answer: '   => __( 'the shard did not answer: %s', 'wp-package' ),
		/* translators: %s: fields rejected by the shard, for example "data.message, files.photo.0" */
		'data rejected by the shard: ' => __( 'data rejected by the shard: %s', 'wp-package' ),
	];
	foreach ( $with_detail as $prefix => $label ) {
		if ( 0 === strpos( $reason, $prefix ) ) {
			return sprintf( $label, substr( $reason, strlen( $prefix ) ) );
		}
	}
	return $reason;
}

/** @return array{last_success_at: int|null, last_error: array{code:int, at:int, reason:string, form?:string}|null} */
function wmwp_forms_status(): array {
	$status = get_option( WMWP_FORMS_STATUS_OPTION, [] );
	$status = is_array( $status ) ? $status : [];
	return [
		'last_success_at' => isset( $status['last_success_at'] ) ? (int) $status['last_success_at'] : null,
		'last_error'      => isset( $status['last_error'] ) && is_array( $status['last_error'] ) ? $status['last_error'] : null,
	];
}

/** Sezione «Forms» della pagina WP Package. */
function wmwp_forms_settings_html(): string {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	$site_key   = (string) get_option( WMWP_OPTION_RECAPTCHA_SITE_KEY, '' );
	$has_secret = '' !== (string) get_option( WMWP_OPTION_RECAPTCHA_SECRET, '' );
	$has_token  = '' !== (string) get_option( WMWP_OPTION_FORMS_TOKEN, '' );
	$saved      = __( 'A value is saved: leave empty to keep it.', 'wp-package' );
	$missing    = __( 'No value saved.', 'wp-package' );

	$html  = '<h2 id="wmwp-forms">' . esc_html__( 'Forms', 'wp-package' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'The forms send to the shard from this server, after the reCAPTCHA v3 check. The token and the keys are the same for every form: without them a form shows that it is not available.', 'wp-package' ) . '</p>';
	$html .= '<table class="form-table" role="presentation">';

	$html .= '<tr><th scope="row"><label for="wmwp_recaptcha_site_key">' . esc_html__( 'reCAPTCHA site key', 'wp-package' ) . '</label></th><td>';
	$html .= '<input type="text" class="regular-text" name="' . esc_attr( WMWP_OPTION_RECAPTCHA_SITE_KEY ) . '" id="wmwp_recaptcha_site_key" value="' . esc_attr( $site_key ) . '" autocomplete="off">';
	$html .= '</td></tr>';

	$html .= '<tr><th scope="row"><label for="wmwp_recaptcha_secret_key">' . esc_html__( 'reCAPTCHA secret key', 'wp-package' ) . '</label></th><td>';
	$html .= '<input type="password" class="regular-text" name="' . esc_attr( WMWP_OPTION_RECAPTCHA_SECRET ) . '" id="wmwp_recaptcha_secret_key" value="" autocomplete="new-password" aria-describedby="wmwp_recaptcha_secret_key_help">';
	$html .= '<p class="description" id="wmwp_recaptcha_secret_key_help">' . esc_html( $has_secret ? $saved : $missing ) . '</p>';
	$html .= '</td></tr>';

	$html .= '<tr><th scope="row"><label for="wmwp_reports_token">' . esc_html__( 'Shard token for the forms', 'wp-package' ) . '</label></th><td>';
	$html .= '<input type="password" class="regular-text" name="' . esc_attr( WMWP_OPTION_FORMS_TOKEN ) . '" id="wmwp_reports_token" value="" autocomplete="new-password" aria-describedby="wmwp_reports_token_help">';
	$html .= '<p class="description" id="wmwp_reports_token_help">' . esc_html( $has_token ? $saved : $missing ) . ' ' . esc_html__( 'It is the WM_REPORTS_CLIENT_TOKEN of the shard.', 'wp-package' ) . '</p>';
	$html .= '</td></tr>';

	$html .= '<tr><th scope="row"><label for="wmwp_recaptcha_threshold">' . esc_html__( 'reCAPTCHA score threshold', 'wp-package' ) . '</label></th><td>';
	$html .= '<input type="number" min="0" max="1" step="0.1" class="small-text" name="' . esc_attr( WMWP_OPTION_RECAPTCHA_THRESHOLD ) . '" id="wmwp_recaptcha_threshold" value="' . esc_attr( (string) wmwp_recaptcha_threshold() ) . '" aria-describedby="wmwp_recaptcha_threshold_help">';
	$html .= '<p class="description" id="wmwp_recaptcha_threshold_help">' . esc_html__( 'Submissions with a lower score are rejected. 0.5 is the value Google suggests:', 'wp-package' ) . ' <a href="https://developers.google.com/recaptcha/docs/v3" target="_blank" rel="noopener">«By default, you can use a threshold of 0.5»</a>.</p>';
	$html .= '</td></tr>';

	$status = wmwp_forms_status();
	$error  = $status['last_error'];
	$html  .= '<tr><th scope="row">' . esc_html__( 'Status', 'wp-package' ) . '</th><td><p>';
	if ( null !== $status['last_success_at'] ) {
		/* translators: %s: date and time of the last form sent to the shard */
		$html .= esc_html( sprintf( __( 'Last submission sent: %s.', 'wp-package' ), wmwp_forms_format_time( $status['last_success_at'] ) ) );
	} else {
		$html .= esc_html__( 'Last submission sent: none yet.', 'wp-package' );
	}
	$html .= '<br>';
	if ( null !== $error ) {
		/* translators: 1: HTTP code of the shard, or "no answer"; 2: date and time; 3: short reason; 4: id of the form */
		$html .= esc_html( sprintf( __( 'Last error: %1$s at %2$s, form "%4$s" — %3$s.', 'wp-package' ), 0 === (int) $error['code'] ? __( 'no answer', 'wp-package' ) : (string) (int) $error['code'], wmwp_forms_format_time( (int) $error['at'] ), wmwp_forms_reason_label( (string) $error['reason'] ), (string) ( $error['form'] ?? '-' ) ) );
	} else {
		$html .= esc_html__( 'Last error: none.', 'wp-package' );
	}
	$html .= '</p><p class="description">' . esc_html__( 'Every error is also written in the PHP log.', 'wp-package' ) . '</p></td></tr>';

	$html .= '</table>';
	return $html;
}

/** Data e ora nel formato del sito. */
function wmwp_forms_format_time( int $timestamp ): string {
	return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
}

add_action(
	'admin_init',
	function () {
		register_setting( 'wmwp_settings', WMWP_OPTION_RECAPTCHA_SITE_KEY, [ 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field', 'default' => '' ] );
		register_setting( 'wmwp_settings', WMWP_OPTION_RECAPTCHA_SECRET, [ 'type' => 'string', 'sanitize_callback' => wmwp_forms_keep_secret( WMWP_OPTION_RECAPTCHA_SECRET ), 'default' => '' ] );
		register_setting( 'wmwp_settings', WMWP_OPTION_FORMS_TOKEN, [ 'type' => 'string', 'sanitize_callback' => wmwp_forms_keep_secret( WMWP_OPTION_FORMS_TOKEN ), 'default' => '' ] );
		register_setting( 'wmwp_settings', WMWP_OPTION_RECAPTCHA_THRESHOLD, [ 'type' => 'string', 'sanitize_callback' => 'wmwp_recaptcha_sanitize_threshold', 'default' => (string) WMWP_RECAPTCHA_DEFAULT_THRESHOLD ] );
	}
);
