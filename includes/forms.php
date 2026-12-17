<?php
/**
 * Form dello shard (oc:9135, oc:9179): uno shortcode, `[wmwp_form id="…"]`, per ogni form dello schema che lo shard
 * pubblica nel config.json dell'app (shard-forms.php). Questo file dice se un form è disponibile e ne costruisce il
 * markup. L'invio passa dalle rotte di forms-submit.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Il form con quell'id dallo schema dell'app; null se i form sono spenti, se quello chiesto manca o se è rovinato
 * (senza `fields` come lista).
 */
function wmwp_form( string $form_id ): ?array {
	foreach ( wmwp_shard_forms() as $form ) {
		if ( is_array( $form ) && $form_id === (string) ( $form['id'] ?? '' ) ) {
			return isset( $form['fields'] ) && is_array( $form['fields'] ) && array_values( $form['fields'] ) === $form['fields'] ? $form : null;
		}
	}
	return null;
}

/** Il form c'è nello schema e il sito ha token e chiavi (o salta la verifica in locale). */
function wmwp_form_available( string $form_id ): bool {
	return null !== wmwp_form( $form_id ) && wmwp_forms_configured();
}

/**
 * Testo di un'etichetta dello schema: la lingua chiesta, poi l'italiano, poi la prima disponibile, come fa Nova.
 * Una stringa si usa com'è.
 *
 * @param mixed $value
 */
function wmwp_form_label( $value, string $lang ): string {
	return wmwp_text( $value, $lang )['text'];
}

/** Attributo `lang` per un testo dello schema che viene da una lingua diversa da quella chiesta (WCAG 3.1.2), o ''. */
function wmwp_form_lang_attr( $value, string $lang ): string {
	$from = (string) wmwp_text( $value, $lang )['lang'];
	return 1 === preg_match( '/^[a-z]{2,3}(-[A-Za-z0-9]+)*$/', $from ) && substr( $from, 0, 2 ) !== substr( $lang, 0, 2 ) ? ' lang="' . esc_attr( $from ) . '"' : '';
}

/**
 * Etichetta dello schema pronta per il markup, già con esc_html(): se ripiega su un'altra lingua è in uno `<span>` con
 * `lang`, così lo screen reader la legge con la voce giusta.
 *
 * @param mixed $value
 */
function wmwp_form_label_html( $value, string $lang ): string {
	$text = esc_html( wmwp_form_label( $value, $lang ) );
	$attr = wmwp_form_lang_attr( $value, $lang );
	return '' !== $attr ? '<span' . $attr . '>' . $text . '</span>' : $text;
}

/**
 * Testo del pulsante (`submit`) o della conferma (`sent`) di un form: quello dello schema nella lingua chiesta. Se lo
 * schema non ce l'ha in quella lingua vale il testo neutro del plugin, tradotto: un pulsante in un'altra lingua sarebbe
 * peggio di uno generico.
 */
function wmwp_form_text( array $form, string $key, string $lang ): string {
	$value = $form[ WMWP_SHARD_FORM_TEXT_KEYS[ $key ] ] ?? null;
	$text  = is_array( $value ) ? ( $value[ $lang ] ?? '' ) : $value;
	if ( is_string( $text ) && '' !== trim( $text ) ) {
		return $text;
	}
	return 'sent' === $key ? __( 'Thank you, the form has been sent.', 'wp-package' ) : __( 'Send', 'wp-package' );
}

/**
 * Limiti degli allegati quando lo schema non li dà: gli stessi dello shard (`config('wm-package.reports')`:
 * `allowed_extensions`, `max_file_kb`, `max_files`. Lo schema può solo restringerli.
 */
const WMWP_FORM_DEFAULT_EXTENSIONS = [ 'jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'pdf', 'gpx', 'kml' ];
const WMWP_FORM_DEFAULT_MAX_KB     = 20480;
const WMWP_FORM_DEFAULT_MAX_FILES  = 5;
// Lunghezze controllate dall'API (`ReportFormRules`)
const WMWP_FORM_TEXT_MAX     = 255;
const WMWP_FORM_TEXTAREA_MAX = 10000;

/**
 * Un avviso dello schema nel log una volta al giorno, non a ogni visita della pagina del form: lo schema sbagliato resta
 * uguale finché qualcuno non lo corregge in Nova. Il transient ha il prefisso cancellato all'eliminazione del plugin.
 *
 * @param string $topic Argomento dell'avviso, se il messaggio cambia ogni volta (per esempio con i millisecondi di cURL).
 */
function wmwp_form_log_once( string $message, string $topic = '' ): void {
	$key = 'wmwp_form_logged_' . md5( '' !== $topic ? $topic : $message );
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
function wmwp_form_tracks_options( array $field, string $lang ): array {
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
		$label = $id > 0 ? wmwp_form_label( $track['name'] ?? null, $lang ) : '';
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
			wmwp_form_log_once( sprintf( 'wp-package: form field "%s": the filter %s=%s matches no track, all tracks are listed', sanitize_key( (string) ( $field['name'] ?? '' ) ), sanitize_key( $taxonomy ), implode( ',', array_map( 'sanitize_key', $terms ) ) ) );
		}
	}
	$key = fn( string $label ) => strtolower( (string) preg_replace( '/^[^\p{L}\p{N}]+/u', '', remove_accents( $label ) ) );
	usort( $options, fn( $a, $b ) => strcmp( $key( $a['label'] ), $key( $b['label'] ) ) ?: $a['value'] <=> $b['value'] );
	return $options;
}

/** Primo campo `reportable` del form, null se non c'è. */
function wmwp_form_related_field( array $form ): ?array {
	foreach ( $form['fields'] as $field ) {
		if ( is_array( $field ) && 'reportable' === ( $field['type'] ?? '' ) && '' !== (string) ( $field['name'] ?? '' ) ) {
			return $field;
		}
	}
	return null;
}

/**
 * Indirizzo della pagina del form con il contenuto già scelto (`?<name del campo reportable>=<id>`), per il tema:
 * per esempio dal dettaglio di un percorso. Nel form il contenuto si vede come testo e non si cambia. Senza form o senza
 * campo `reportable` l'indirizzo resta com'è.
 */
function wmwp_form_prefill_url( string $page_url, string $form_id, int $id ): string {
	$form  = wmwp_form( $form_id );
	$field = null !== $form ? wmwp_form_related_field( $form ) : null;
	return null !== $field ? add_query_arg( (string) $field['name'], $id, $page_url ) : $page_url;
}

/**
 * Limiti di un campo `file`: quelli dello schema, mai oltre i predefiniti dello shard, e il peso di un file mai
 * oltre `upload_max_filesize` del PHP di WordPress, da cui i file passano.
 *
 * @return array{extensions: list<string>, max_files: int, max_bytes: int}
 */
function wmwp_form_file_limits( array $field ): array {
	$extensions = WMWP_FORM_DEFAULT_EXTENSIONS;
	if ( is_array( $field['accept'] ?? null ) && $field['accept'] ) {
		$asked      = array_map( fn( $ext ) => strtolower( ltrim( (string) $ext, '.' ) ), $field['accept'] );
		$extensions = array_values( array_intersect( $asked, WMWP_FORM_DEFAULT_EXTENSIONS ) );
	}
	$max_files = (int) ( $field['max_files'] ?? 0 );
	$max_kb    = (int) ( $field['max_size_kb'] ?? 0 );
	$max_files = $max_files > 0 ? min( $max_files, WMWP_FORM_DEFAULT_MAX_FILES ) : WMWP_FORM_DEFAULT_MAX_FILES;
	$max_kb    = $max_kb > 0 ? min( $max_kb, WMWP_FORM_DEFAULT_MAX_KB ) : WMWP_FORM_DEFAULT_MAX_KB;
	$upload    = wp_convert_hr_to_bytes( (string) ini_get( 'upload_max_filesize' ) );
	$max_bytes = $max_kb * KB_IN_BYTES;
	return [
		'extensions' => $extensions,
		'max_files'  => $max_files,
		'max_bytes'  => $upload > 0 ? min( $max_bytes, $upload ) : $max_bytes,
	];
}

/** Numero di stelle di un campo `rating`: `max` dello schema, 5 se manca o se non è fra 2 e 10. */
function wmwp_form_rating_max( array $field ): int {
	$max = is_numeric( $field['max'] ?? null ) ? (int) $field['max'] : 5;
	return $max >= 2 && $max <= 10 ? $max : 5;
}

/**
 * Voto a stelle (oc:9179): radio native dentro un gruppo, così tastiera e screen reader funzionano da soli; la stella è
 * un segno nascosto agli screen reader, che sentono il numero. Il valore parte da 1: nessuna scelta vuol dire nessun
 * voto, mai 0. Una radio scelta non si può togliere: sui voti facoltativi c'è «Remove rating», che lo script mostra
 * dopo la scelta; lo script accende anche le stelle fino a quella scelta (`is-on`).
 */
function wmwp_form_rating_html( array $field, string $id, string $name, string $label, string $label_html, bool $required ): string {
	$stars = '';
	for ( $n = 1, $max = wmwp_form_rating_max( $field ); $n <= $max; $n++ ) {
		$stars .= '<input type="radio" id="' . esc_attr( $id . '.' . $n ) . '" name="data[' . esc_attr( $name ) . ']" value="' . $n . '">'
			. '<label for="' . esc_attr( $id . '.' . $n ) . '"><span class="wmwp-form-star" aria-hidden="true">★</span>'
			/* translators: %d: number of stars */
			. '<span class="screen-reader-text">' . esc_html( sprintf( _n( '%d star', '%d stars', $n, 'wp-package' ), $n ) ) . '</span></label>';
	}
	/* translators: %s: name of the rating, for example "Easy to follow" */
	$clear = $required ? '' : '<button type="button" class="wmwp-form-rating-clear" aria-label="' . esc_attr( sprintf( __( 'Remove rating: %s', 'wp-package' ), $label ) ) . '" hidden>' . esc_html__( 'Remove rating', 'wp-package' ) . '</button>';
	return '<fieldset class="wmwp-form-field wmwp-form-field--rating" id="' . esc_attr( $id ) . '" role="radiogroup" aria-labelledby="' . esc_attr( $id ) . '.legend" aria-invalid="false"' . ( $required ? ' aria-required="true"' : '' ) . '>'
		. '<legend id="' . esc_attr( $id ) . '.legend">' . $label_html . '</legend>'
		. '<div class="wmwp-form-stars">' . $stars . '</div>' . $clear
		. wmwp_form_error_html( $id ) . '</fieldset>';
}

/** Posto dell'errore di un campo, vuoto e nascosto: lo riempie lo script. */
function wmwp_form_error_html( string $id ): string {
	return '<p class="wmwp-form-error" id="' . esc_attr( $id ) . '.error" hidden></p>';
}

/**
 * Markup di un campo dello schema; null per un tipo che il plugin non conosce (o un `reportable` di un modello che
 * non sa elencare), che chi chiama salta e scrive nel log.
 *
 * L'id del campo è `<prefisso>-<nome>`, con un prefisso diverso per ogni form stampato: due form nella pagina, anche lo
 * stesso due volte, non ne ripetono nessuno. Gli altri id del campo aggiungono un punto (`.error`, `.1`), che nei nomi
 * dello schema non è ammesso: nessun nome può coincidere con l'id di un altro elemento.
 */
function wmwp_form_field_html( array $field, string $name, string $type, string $lang, string $prefix ): ?string {
	$id         = $prefix . '-' . $name;
	$label      = wmwp_form_label( $field['label'] ?? null, $lang );
	$label_html = '' !== $label ? wmwp_form_label_html( $field['label'], $lang ) : esc_html( $name );
	$label      = '' !== $label ? $label : $name;
	$name_html  = $label_html; // senza il segno di obbligatorio o facoltativo, per il contenuto che non si cambia
	// Come lo shard, che guarda `! empty()`: un 1 al posto di true è comunque un campo obbligatorio
	$required = ! empty( $field['required'] );
	// Un campo obbligatorio ha un elemento vuoto che il tema riempie dal CSS (per esempio con un asterisco): agli screen
	// reader lo dice già aria-required
	$label_html .= $required ? '<span class="wmwp-form-required" aria-hidden="true"></span>' : ' <span class="wmwp-form-optional">' . esc_html__( '(optional)', 'wp-package' ) . '</span>';
	$req_attr = $required ? ' required aria-required="true"' : '';
	$holder   = wmwp_form_label( $field['placeholder'] ?? null, $lang );
	$holder   = '' !== $holder ? ' placeholder="' . esc_attr( $holder ) . '"' : '';
	$auto     = preg_replace( '/[^a-z0-9 -]/', '', strtolower( (string) ( $field['autocomplete'] ?? '' ) ) );
	$auto     = '' !== $auto ? ' autocomplete="' . esc_attr( $auto ) . '"' : '';
	// aria-invalid="false" da subito: senza, Safari annuncia «dati non validi» sui campi obbligatori vuoti all'apertura
	// della pagina, anche con novalidate (4.1.2); il JS lo mette a "true" solo con un errore scritto accanto al campo
	$base     = ' id="' . esc_attr( $id ) . '" name="data[' . esc_attr( $name ) . ']" aria-invalid="false"';
	$help     = '';
	$label_el = '<label for="' . esc_attr( $id ) . '">' . $label_html . '</label>';

	switch ( $type ) {
		case 'text':
			$control = '<input type="text"' . $base . ' maxlength="' . WMWP_FORM_TEXT_MAX . '"' . $holder . $auto . $req_attr . '>';
			break;
		case 'email':
			$control = '<input type="email"' . $base . ' autocomplete="email"' . $holder . $req_attr . '>';
			break;
		case 'textarea':
			$control = '<textarea' . $base . ' rows="6" maxlength="' . WMWP_FORM_TEXTAREA_MAX . '"' . $holder . $req_attr . '></textarea>';
			break;
		case 'select':
		case 'reportable':
			if ( 'reportable' === $type ) {
				if ( 'ec_track' !== ( $field['model'] ?? '' ) ) {
					return null;
				}
				$options = wmwp_form_tracks_options( $field, $lang );
				// Contenuto già scelto nell'indirizzo (dalla scheda di un percorso): si vede come testo e non si cambia. Vale
				// solo se è fra le voci della select, quindi ammesso dal filter; con un id sbagliato resta la select
				$asked = isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? wp_unslash( $_GET[ $name ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- confrontato con gli id dell'elenco
				foreach ( $options as $option ) {
					if ( (string) $option['value'] === $asked ) {
						return '<div class="wmwp-form-field wmwp-form-field--fixed"><span class="wmwp-form-fixed-label">' . $name_html . '</span> <span class="wmwp-form-fixed-value">' . esc_html( $option['label'] ) . '</span>'
							. '<input id="' . esc_attr( $id ) . '" type="hidden" name="data[' . esc_attr( $name ) . ']" value="' . esc_attr( (string) $option['value'] ) . '">' . wmwp_form_error_html( $id ) . '</div>';
					}
				}
			} else {
				$options = [];
				foreach ( is_array( $field['values'] ?? null ) ? $field['values'] : [] as $value ) {
					if ( is_array( $value ) && isset( $value['value'] ) && is_scalar( $value['value'] ) ) {
						$text      = wmwp_form_label( $value['label'] ?? null, $lang );
						$options[] = [ 'value' => (string) $value['value'], 'label' => '' !== $text ? $text : (string) $value['value'], 'lang' => wmwp_form_lang_attr( $value['label'] ?? null, $lang ) ];
					}
				}
			}
			$control = '<select' . $base . $req_attr . '><option value="">' . esc_html__( '— Select —', 'wp-package' ) . '</option>';
			foreach ( $options as $option ) {
				$control .= '<option value="' . esc_attr( (string) $option['value'] ) . '"' . ( $option['lang'] ?? '' ) . '>' . esc_html( $option['label'] ) . '</option>';
			}
			$control .= '</select>';
			break;
		case 'file':
			$limits  = wmwp_form_file_limits( $field );
			$help_id = $id . '.help';
			$formats = implode( ', ', array_map( 'strtoupper', $limits['extensions'] ) );
			$text    = 1 === $limits['max_files']
				/* translators: 1: maximum size of the file, for example "10 MB"; 2: allowed formats, for example "JPG, PNG" */
				? sprintf( __( 'One file, up to %1$s. Formats: %2$s.', 'wp-package' ), size_format( $limits['max_bytes'] ), $formats )
				/* translators: 1: maximum number of files; 2: maximum size of each file, for example "10 MB"; 3: allowed formats */
				: sprintf( __( 'Up to %1$d files, %2$s each. Formats: %3$s.', 'wp-package' ), $limits['max_files'], size_format( $limits['max_bytes'] ), $formats );
			$help    = '<p class="wmwp-form-help" id="' . esc_attr( $help_id ) . '">' . esc_html( $text ) . '</p>';
			$accept  = implode( ',', array_map( fn( $ext ) => '.' . $ext, $limits['extensions'] ) );
			$control = '<input type="file" id="' . esc_attr( $id ) . '" name="files[' . esc_attr( $name ) . '][]" aria-invalid="false"' . ( $limits['max_files'] > 1 ? ' multiple' : '' )
				. ' accept="' . esc_attr( $accept ) . '" aria-describedby="' . esc_attr( $help_id ) . '"'
				. ' data-max-files="' . esc_attr( (string) $limits['max_files'] ) . '" data-max-bytes="' . esc_attr( (string) $limits['max_bytes'] ) . '" data-extensions="' . esc_attr( implode( ',', $limits['extensions'] ) ) . '"' . $req_attr . '>';
			break;
		case 'checkbox':
			$url  = wmwp_form_label( $field['url'] ?? null, $lang );
			// Niente wp_http_validate_url(): cerca l'host nel DNS a ogni visita, e se non lo trova il link sparirebbe
			$link = in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ), [ 'http', 'https' ], true )
				? ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Read the policy', 'wp-package' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'wp-package' ) . '</span></a>'
				: '';
			return '<div class="wmwp-form-field wmwp-form-field--checkbox"><input type="checkbox"' . $base . ' value="1"' . $req_attr . '> ' . $label_el . $link
				. wmwp_form_error_html( $id ) . '</div>';
		case 'rating':
			return wmwp_form_rating_html( $field, $id, $name, $label, $label_html, $required );
		default:
			return null;
	}
	return '<div class="wmwp-form-field wmwp-form-field--' . esc_attr( $type ) . '">' . $label_el . $control . $help
		. wmwp_form_error_html( $id ) . '</div>';
}

/** Markup del form, o il testo «non disponibile» se il form manca o il sito non ha token e chiavi. */
function wmwp_form_html( string $form_id ): string {
	$form = wmwp_form_available( $form_id ) ? wmwp_form( $form_id ) : null;
	if ( null === $form ) {
		$html = '<p class="wmwp-form-unavailable">' . esc_html__( 'This form is not available at the moment.', 'wp-package' ) . '</p>';
		return (string) apply_filters( 'wmwp_form_html', $html, $form_id );
	}
	$lang   = wmwp_current_lang();
	$prefix = wp_unique_id( 'wmwp-form-' );
	$fields = '';
	foreach ( $form['fields'] as $field ) {
		$name = is_array( $field ) ? (string) ( $field['name'] ?? '' ) : '';
		$type = is_array( $field ) ? (string) ( $field['type'] ?? '' ) : '';
		$html = 1 === preg_match( '/^[A-Za-z0-9_-]+$/', $name ) ? wmwp_form_field_html( $field, $name, $type, $lang, $prefix ) : null;
		if ( null === $html ) {
			wmwp_form_log_once( sprintf( 'wp-package: form %s, field «%s» of type «%s» skipped: not supported', $form_id, $name, $type ) );
			continue;
		}
		$fields .= $html;
	}
	$site_key = wmwp_forms_local_skip() ? '' : (string) get_option( WMWP_OPTION_RECAPTCHA_SITE_KEY, '' );
	$title    = wmwp_form_label( $form['label'] ?? null, $lang );
	$html     = '<div class="wmwp-form">'
		. '<form class="wmwp-form-body" method="post" novalidate' . ( '' !== $title ? ' aria-label="' . esc_attr( $title ) . '"' : '' )
		. ' data-form-id="' . esc_attr( $form_id ) . '" data-site-key="' . esc_attr( $site_key ) . '" data-recaptcha-action="' . esc_attr( wmwp_form_action( $form_id ) ) . '"'
		. ' data-sent-text="' . esc_attr( wmwp_form_text( $form, 'sent', $lang ) ) . '"'
		. ' data-max-post="' . esc_attr( (string) wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) ) ) . '"'
		. ' data-max-files="' . esc_attr( (string) WMWP_FORM_DEFAULT_MAX_FILES ) . '"'
		. ' data-verify-url="' . esc_url( rest_url( 'wmwp/v1/forms/verify' ) ) . '" data-submit-url="' . esc_url( rest_url( 'wmwp/v1/forms' ) ) . '">'
		. $fields
		. '<noscript><p class="wmwp-form-noscript">' . esc_html__( 'JavaScript is required to send this form.', 'wp-package' ) . '</p></noscript>'
		. '<div class="wmwp-form-alert" role="alert"></div>'
		// Per il tema: un testo subito prima del pulsante, per esempio che cosa vuol dire l'asterisco
		. (string) apply_filters( 'wmwp_form_before_submit', '', $form_id )
		. '<p class="wmwp-form-actions"><button type="submit" class="wmwp-form-submit" disabled>' . esc_html( wmwp_form_text( $form, 'submit', $lang ) ) . '</button></p>'
		. '<div class="wmwp-form-status" role="status" aria-live="polite"></div>'
		. '</form></div>';
	return (string) apply_filters( 'wmwp_form_html', $html, $form_id );
}

// Asset del form, registrati presto: lo shortcode li accoda solo dove il form c'è
add_action(
	'init',
	function () {
		wp_register_style( 'wmwp-forms', WMWP_URL . 'assets/css/forms.css', [], wmwp_asset_version( 'assets/css/forms.css' ) );
		wp_register_script( 'wmwp-forms', WMWP_URL . 'assets/js/forms.js', [ 'wp-i18n' ], wmwp_asset_version( 'assets/js/forms.js' ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
		wp_set_script_translations( 'wmwp-forms', 'wp-package', WMWP_PATH . 'languages' );
	}
);

add_shortcode(
	'wmwp_form',
	function ( $atts ) {
		$atts    = shortcode_atts( [ 'id' => '' ], is_array( $atts ) ? $atts : [], 'wmwp_form' );
		$form_id = sanitize_key( (string) $atts['id'] );
		if ( wmwp_form_available( $form_id ) ) {
			wp_enqueue_style( 'wmwp-forms' );
			wp_enqueue_script( 'wmwp-forms' );
			if ( ! wmwp_forms_local_skip() ) {
				wp_enqueue_script( 'wmwp-recaptcha', 'https://www.google.com/recaptcha/api.js?render=' . rawurlencode( (string) get_option( WMWP_OPTION_RECAPTCHA_SITE_KEY, '' ) ), [], null, [ 'in_footer' => true ] ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- script di Google, versione decisa da Google
			}
		}
		return wmwp_form_html( $form_id );
	}
);
