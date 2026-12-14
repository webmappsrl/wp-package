<?php
/**
 * Form delle segnalazioni (oc:9135): lo schema sta nel config.json dell'app (`APP.report_form`, presente solo con
 * `OPTIONS.reports_enabled` e uno schema non vuoto). Questo file legge lo schema, dice se il form è disponibile e
 * costruisce il markup dello shortcode `[wmwp_report_form id="…"]`. L'invio passa dalle rotte di reports-submit.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Il form con quell'id dallo schema dell'app; null se le segnalazioni sono spente, se il form manca o se è
 * rovinato (senza `fields` come lista).
 */
function wmwp_report_form( string $form_id ): ?array {
	$config = wmwp_app_config();
	if ( ! is_array( $config ) || true !== ( $config['OPTIONS']['reports_enabled'] ?? false ) ) {
		return null;
	}
	$forms = $config['APP']['report_form'] ?? null;
	if ( ! is_array( $forms ) ) {
		return null;
	}
	foreach ( $forms as $form ) {
		if ( is_array( $form ) && $form_id === (string) ( $form['id'] ?? '' ) ) {
			return isset( $form['fields'] ) && is_array( $form['fields'] ) && array_values( $form['fields'] ) === $form['fields'] ? $form : null;
		}
	}
	return null;
}

/** Il form c'è nello schema e il sito ha token e chiavi (o salta la verifica in locale). */
function wmwp_reports_available( string $form_id ): bool {
	return null !== wmwp_report_form( $form_id ) && wmwp_reports_configured();
}

/**
 * Testo di un'etichetta dello schema: la lingua chiesta, poi l'italiano, poi la prima disponibile, come fa Nova.
 * Una stringa si usa com'è.
 *
 * @param mixed $value
 */
function wmwp_report_label( $value, string $lang ): string {
	if ( is_string( $value ) ) {
		return $value;
	}
	if ( ! is_array( $value ) || ! $value ) {
		return '';
	}
	foreach ( [ $lang, 'it' ] as $candidate ) {
		if ( isset( $value[ $candidate ] ) && is_string( $value[ $candidate ] ) && '' !== $value[ $candidate ] ) {
			return $value[ $candidate ];
		}
	}
	foreach ( $value as $text ) {
		if ( is_string( $text ) && '' !== $text ) {
			return $text;
		}
	}
	return '';
}

/**
 * Limiti degli allegati quando lo schema non li dà: gli stessi di `config('wm-package.reports')` dello shard
 * (`allowed_extensions`, `max_file_kb`, `max_files`). Lo schema può solo restringerli.
 */
const WMWP_REPORT_DEFAULT_EXTENSIONS = [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'pdf', 'gpx', 'kml' ];
const WMWP_REPORT_DEFAULT_MAX_KB     = 20480;
const WMWP_REPORT_DEFAULT_MAX_FILES  = 5;
// Lunghezze controllate dall'API (`ReportFormRules`)
const WMWP_REPORT_TEXT_MAX     = 255;
const WMWP_REPORT_TEXTAREA_MAX = 10000;

/**
 * Un avviso dello schema nel log una volta al giorno, non a ogni visita della pagina del form: lo schema sbagliato resta
 * uguale finché qualcuno non lo corregge in Nova. Il transient ha il prefisso cancellato all'eliminazione del plugin.
 */
function wmwp_report_log_once( string $message ): void {
	$key = 'wmwp_report_logged_' . md5( $message );
	if ( false !== get_transient( $key ) ) {
		return;
	}
	set_transient( $key, 1, DAY_IN_SECONDS );
	error_log( $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
}

/**
 * Voci della select di un campo `reportable` con `model: ec_track`: i percorsi della copia delle tracce, solo quelli
 * con uno dei termini di `filter` se c'è, in ordine del nome mostrato (senza accenti e senza apostrofi iniziali).
 * `filter.taxonomy` è una famiglia di `terms` della copia, o `activities` per le attività (`taxonomyActivities`).
 *
 * @return list<array{value:int, label:string}>
 */
function wmwp_report_tracks_options( array $field, string $lang ): array {
	$tracks = wmwp_tracks_copy();
	if ( ! is_array( $tracks ) ) {
		return [];
	}
	$filter   = is_array( $field['filter'] ?? null ) ? $field['filter'] : null;
	$taxonomy = null !== $filter ? (string) ( $filter['taxonomy'] ?? '' ) : '';
	$terms    = null !== $filter && is_array( $filter['terms'] ?? null ) ? array_map( 'strval', $filter['terms'] ) : [];
	// Le attività sono stringhe o termini con identifier, le altre tassonomie termini con identifier
	$identifier = fn( $term ) => is_array( $term ) ? (string) ( $term['identifier'] ?? '' ) : ( is_scalar( $term ) ? (string) $term : '' );
	$options    = [];
	$filtered   = [];
	foreach ( $tracks as $track ) {
		$id    = (int) ( $track['id'] ?? 0 );
		$label = $id > 0 ? wmwp_report_label( $track['name'] ?? null, $lang ) : '';
		if ( '' === $label ) {
			continue;
		}
		$options[] = [ 'value' => $id, 'label' => $label ];
		if ( null !== $filter ) {
			$list = 'activities' === $taxonomy ? ( $track['taxonomyActivities'] ?? null ) : ( $track['terms'][ $taxonomy ] ?? null );
			if ( array_intersect( $terms, array_map( $identifier, is_array( $list ) ? $list : [] ) ) ) {
				$filtered[] = end( $options );
			}
		}
	}
	if ( null !== $filter ) {
		if ( $filtered || ! $options ) {
			$options = $filtered;
		} else {
			// Un filter che non lascia nessun percorso è uno schema sbagliato: meglio la select intera di una vuota
			wmwp_report_log_once( sprintf( 'wp-package: report field "%s": the filter %s=%s matches no track, all tracks are listed', sanitize_key( (string) ( $field['name'] ?? '' ) ), sanitize_key( $taxonomy ), implode( ',', array_map( 'sanitize_key', $terms ) ) ) );
		}
	}
	$key = fn( string $label ) => strtolower( (string) preg_replace( '/^[^\p{L}\p{N}]+/u', '', remove_accents( $label ) ) );
	usort( $options, fn( $a, $b ) => strcmp( $key( $a['label'] ), $key( $b['label'] ) ) ?: $a['value'] <=> $b['value'] );
	return $options;
}

/** Primo campo `reportable` del form, null se non c'è. */
function wmwp_report_reportable_field( array $form ): ?array {
	foreach ( $form['fields'] as $field ) {
		if ( is_array( $field ) && 'reportable' === ( $field['type'] ?? '' ) && '' !== (string) ( $field['name'] ?? '' ) ) {
			return $field;
		}
	}
	return null;
}

/**
 * Indirizzo della pagina del form con il contenuto già scelto (`?<name del campo reportable>=<id>`), per il tema:
 * per esempio dal dettaglio di un percorso. Senza form o senza campo `reportable` l'indirizzo resta com'è.
 */
function wmwp_report_prefill_url( string $page_url, string $form_id, int $id ): string {
	$form  = wmwp_report_form( $form_id );
	$field = null !== $form ? wmwp_report_reportable_field( $form ) : null;
	return null !== $field ? add_query_arg( (string) $field['name'], $id, $page_url ) : $page_url;
}

/**
 * Limiti di un campo `file`: quelli dello schema, mai oltre i predefiniti dello shard, e il peso di un file mai
 * oltre `upload_max_filesize` del PHP di WordPress, da cui i file passano.
 *
 * @return array{extensions: list<string>, max_files: int, max_bytes: int}
 */
function wmwp_report_file_limits( array $field ): array {
	$extensions = WMWP_REPORT_DEFAULT_EXTENSIONS;
	if ( is_array( $field['accept'] ?? null ) && $field['accept'] ) {
		$asked      = array_map( fn( $ext ) => strtolower( ltrim( (string) $ext, '.' ) ), $field['accept'] );
		$extensions = array_values( array_intersect( $asked, WMWP_REPORT_DEFAULT_EXTENSIONS ) );
	}
	$max_files = (int) ( $field['max_files'] ?? 0 );
	$max_kb    = (int) ( $field['max_size_kb'] ?? 0 );
	$max_files = $max_files > 0 ? min( $max_files, WMWP_REPORT_DEFAULT_MAX_FILES ) : WMWP_REPORT_DEFAULT_MAX_FILES;
	$max_kb    = $max_kb > 0 ? min( $max_kb, WMWP_REPORT_DEFAULT_MAX_KB ) : WMWP_REPORT_DEFAULT_MAX_KB;
	$upload    = wp_convert_hr_to_bytes( (string) ini_get( 'upload_max_filesize' ) );
	$max_bytes = $max_kb * KB_IN_BYTES;
	return [
		'extensions' => $extensions,
		'max_files'  => $max_files,
		'max_bytes'  => $upload > 0 ? min( $max_bytes, $upload ) : $max_bytes,
	];
}

/**
 * Markup di un campo dello schema; null per un tipo che il plugin non conosce (o un `reportable` di un modello che
 * non sa elencare), che chi chiama salta e scrive nel log.
 */
function wmwp_report_field_html( array $field, string $name, string $type, string $lang ): ?string {
	$id       = 'wmwp-report-' . $name;
	$label    = wmwp_report_label( $field['label'] ?? null, $lang );
	$label    = '' !== $label ? $label : $name;
	$required = true === ( $field['required'] ?? false );
	$optional = $required ? '' : ' <span class="wmwp-report-optional">' . esc_html__( '(optional)', 'wp-package' ) . '</span>';
	$req_attr = $required ? ' required aria-required="true"' : '';
	$holder   = wmwp_report_label( $field['placeholder'] ?? null, $lang );
	$holder   = '' !== $holder ? ' placeholder="' . esc_attr( $holder ) . '"' : '';
	$auto     = preg_replace( '/[^a-z0-9 -]/', '', strtolower( (string) ( $field['autocomplete'] ?? '' ) ) );
	$auto     = '' !== $auto ? ' autocomplete="' . esc_attr( $auto ) . '"' : '';
	// aria-invalid="false" da subito: senza, Safari annuncia «dati non validi» sui campi obbligatori vuoti all'apertura
	// della pagina, anche con novalidate (4.1.2); il JS lo mette a "true" solo con un errore scritto accanto al campo
	$base     = ' id="' . esc_attr( $id ) . '" name="data[' . esc_attr( $name ) . ']" aria-invalid="false"';
	$help     = '';
	$label_el = '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . $optional . '</label>';

	switch ( $type ) {
		case 'text':
			$control = '<input type="text"' . $base . ' maxlength="' . WMWP_REPORT_TEXT_MAX . '"' . $holder . $auto . $req_attr . '>';
			break;
		case 'email':
			$control = '<input type="email"' . $base . ' autocomplete="email"' . $holder . $req_attr . '>';
			break;
		case 'textarea':
			$control = '<textarea' . $base . ' rows="6" maxlength="' . WMWP_REPORT_TEXTAREA_MAX . '"' . $holder . $req_attr . '></textarea>';
			break;
		case 'select':
		case 'reportable':
			if ( 'reportable' === $type ) {
				if ( 'ec_track' !== ( $field['model'] ?? '' ) ) {
					return null;
				}
				$options = wmwp_report_tracks_options( $field, $lang );
				$asked   = isset( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $name ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- precompilazione dall'indirizzo
			} else {
				$options = [];
				foreach ( is_array( $field['values'] ?? null ) ? $field['values'] : [] as $value ) {
					if ( is_array( $value ) && isset( $value['value'] ) && is_scalar( $value['value'] ) ) {
						$text      = wmwp_report_label( $value['label'] ?? null, $lang );
						$options[] = [ 'value' => (string) $value['value'], 'label' => '' !== $text ? $text : (string) $value['value'] ];
					}
				}
				$asked = '';
			}
			$control = '<select' . $base . $req_attr . '><option value="">' . esc_html__( '— Select —', 'wp-package' ) . '</option>';
			foreach ( $options as $option ) {
				$selected = '' !== $asked && (string) $option['value'] === $asked ? ' selected' : '';
				$control .= '<option value="' . esc_attr( (string) $option['value'] ) . '"' . $selected . '>' . esc_html( $option['label'] ) . '</option>';
			}
			$control .= '</select>';
			break;
		case 'file':
			$limits  = wmwp_report_file_limits( $field );
			$help_id = $id . '-help';
			$formats = implode( ', ', array_map( 'strtoupper', $limits['extensions'] ) );
			$text    = 1 === $limits['max_files']
				/* translators: 1: maximum size of the file, for example "10 MB"; 2: allowed formats, for example "JPG, PNG" */
				? sprintf( __( 'One file, up to %1$s. Formats: %2$s.', 'wp-package' ), size_format( $limits['max_bytes'] ), $formats )
				/* translators: 1: maximum number of files; 2: maximum size of each file, for example "10 MB"; 3: allowed formats */
				: sprintf( __( 'Up to %1$d files, %2$s each. Formats: %3$s.', 'wp-package' ), $limits['max_files'], size_format( $limits['max_bytes'] ), $formats );
			$help    = '<p class="wmwp-report-help" id="' . esc_attr( $help_id ) . '">' . esc_html( $text ) . '</p>';
			$accept  = implode( ',', array_map( fn( $ext ) => '.' . $ext, $limits['extensions'] ) );
			$control = '<input type="file" id="' . esc_attr( $id ) . '" name="files[' . esc_attr( $name ) . '][]" aria-invalid="false"' . ( $limits['max_files'] > 1 ? ' multiple' : '' )
				. ' accept="' . esc_attr( $accept ) . '" aria-describedby="' . esc_attr( $help_id ) . '"'
				. ' data-max-files="' . esc_attr( (string) $limits['max_files'] ) . '" data-max-bytes="' . esc_attr( (string) $limits['max_bytes'] ) . '" data-extensions="' . esc_attr( implode( ',', $limits['extensions'] ) ) . '"' . $req_attr . '>';
			break;
		case 'checkbox':
			$url  = wmwp_report_label( $field['url'] ?? null, $lang );
			$link = '' !== $url && wp_http_validate_url( $url )
				? ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Read the policy', 'wp-package' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'wp-package' ) . '</span></a>'
				: '';
			return '<div class="wmwp-report-field wmwp-report-field--checkbox"><input type="checkbox"' . $base . ' value="1"' . $req_attr . '> ' . $label_el . $link
				. '<p class="wmwp-report-error" id="' . esc_attr( $id ) . '-error" hidden></p></div>';
		default:
			return null;
	}
	return '<div class="wmwp-report-field wmwp-report-field--' . esc_attr( $type ) . '">' . $label_el . $control . $help
		. '<p class="wmwp-report-error" id="' . esc_attr( $id ) . '-error" hidden></p></div>';
}

/** Markup del form, o il testo «non disponibili» se il form manca o il sito non ha token e chiavi. */
function wmwp_report_form_html( string $form_id ): string {
	$form = wmwp_reports_available( $form_id ) ? wmwp_report_form( $form_id ) : null;
	if ( null === $form ) {
		$html = '<p class="wmwp-report-unavailable">' . esc_html__( 'Reports are not available at the moment.', 'wp-package' ) . '</p>';
		return (string) apply_filters( 'wmwp_report_form_html', $html, $form_id );
	}
	$lang   = wmwp_current_lang();
	$fields = '';
	foreach ( $form['fields'] as $field ) {
		$name = is_array( $field ) ? (string) ( $field['name'] ?? '' ) : '';
		$type = is_array( $field ) ? (string) ( $field['type'] ?? '' ) : '';
		$html = 1 === preg_match( '/^[A-Za-z0-9_-]+$/', $name ) ? wmwp_report_field_html( $field, $name, $type, $lang ) : null;
		if ( null === $html ) {
			wmwp_report_log_once( sprintf( 'wp-package: report form %s, field «%s» of type «%s» skipped: not supported', $form_id, $name, $type ) );
			continue;
		}
		$fields .= $html;
	}
	$site_key = wmwp_reports_local_skip() ? '' : (string) get_option( WMWP_OPTION_RECAPTCHA_SITE_KEY, '' );
	$title    = wmwp_report_label( $form['label'] ?? null, $lang );
	$html     = '<div class="wmwp-report">'
		. '<form class="wmwp-report-form" method="post" novalidate' . ( '' !== $title ? ' aria-label="' . esc_attr( $title ) . '"' : '' )
		. ' data-form-id="' . esc_attr( $form_id ) . '" data-site-key="' . esc_attr( $site_key ) . '"'
		. ' data-max-post="' . esc_attr( (string) wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) ) ) . '"'
		. ' data-max-files="' . esc_attr( (string) WMWP_REPORT_DEFAULT_MAX_FILES ) . '"'
		. ' data-verify-url="' . esc_url( rest_url( 'wmwp/v1/reports/verify' ) ) . '" data-submit-url="' . esc_url( rest_url( 'wmwp/v1/reports' ) ) . '">'
		. $fields
		. '<noscript><p class="wmwp-report-noscript">' . esc_html__( 'JavaScript is required to send a report.', 'wp-package' ) . '</p></noscript>'
		. '<div class="wmwp-report-alert" role="alert"></div>'
		. '<p class="wmwp-report-actions"><button type="submit" class="wmwp-report-submit" disabled>' . esc_html__( 'Send report', 'wp-package' ) . '</button></p>'
		. '<div class="wmwp-report-status" role="status" aria-live="polite"></div>'
		. '</form></div>';
	return (string) apply_filters( 'wmwp_report_form_html', $html, $form_id );
}

// Asset del form, registrati presto: lo shortcode li accoda solo dove il form c'è
add_action(
	'init',
	function () {
		wp_register_style( 'wmwp-reports', WMWP_URL . 'assets/css/reports.css', [], wmwp_asset_version( 'assets/css/reports.css' ) );
		wp_register_script( 'wmwp-reports', WMWP_URL . 'assets/js/reports.js', [ 'wp-i18n' ], wmwp_asset_version( 'assets/js/reports.js' ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
		wp_set_script_translations( 'wmwp-reports', 'wp-package', WMWP_PATH . 'languages' );
	}
);

add_shortcode(
	'wmwp_report_form',
	function ( $atts ) {
		$atts    = shortcode_atts( [ 'id' => '' ], is_array( $atts ) ? $atts : [], 'wmwp_report_form' );
		$form_id = sanitize_key( (string) $atts['id'] );
		if ( wmwp_reports_available( $form_id ) ) {
			wp_enqueue_style( 'wmwp-reports' );
			wp_enqueue_script( 'wmwp-reports' );
			if ( ! wmwp_reports_local_skip() ) {
				wp_enqueue_script( 'wmwp-recaptcha', 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode( (string) get_option( WMWP_OPTION_RECAPTCHA_SITE_KEY, '' ) ), [], null, [ 'in_footer' => true ] ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- script di Google, versione decisa da Google
			}
		}
		return wmwp_report_form_html( $form_id );
	}
);
