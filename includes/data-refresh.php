<?php
/**
 * Aggiornamento dei dati dello shard gestito dalla dashboard (oc:9076): l'elenco dei dati che il sito copia dallo shard,
 * ogni quanto si aggiornano e «Aggiorna ora».
 *
 * Ogni dato ha un intervallo scelto fra quelli ammessi (option `wmwp_data_intervals`, predefinito = i tempi di prima),
 * una funzione di aggiornamento con l'esito (`ok`, `busy`, `error`) e la data dell'ultima copia buona. I dati con un
 * evento WP-Cron (`hook`) li pianifica questo file su `init`, con la ricorrenza dell'intervallo; per quelli letti a ogni
 * visita (dettagli, icone) l'intervallo è la durata della cache. Un tema aggiunge i suoi dati con il filtro
 * `wmwp_data_sources` e legge l'intervallo scelto con wmwp_data_interval().
 *
 * WP-Cron gira solo quando qualcuno visita il sito: con poco traffico l'intervallo è un minimo, e «Aggiorna ora» resta
 * la strada diretta. Il pulsante copia sul sito quello che lo shard ha già pubblicato: i file e l'indice dello shard
 * li scrivono le sue code, dopo il salvataggio in Nova.
 *
 * @package wp-package
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const WMWP_DATA_INTERVALS_OPTION = 'wmwp_data_intervals';
// Tutti gli intervalli che un dato può avere (secondi): ognuno è una ricorrenza di WP-Cron, `wmwp_every_<secondi>`
const WMWP_DATA_ALL_INTERVALS = [ 60, 300, 900, 1800, 3600, 7200, 21600, 43200, 86400 ];
// Un aggiornamento per dato alla volta: il blocco scade da solo se la richiesta muore a metà
const WMWP_DATA_LOCK_TTL = 10 * MINUTE_IN_SECONDS;
// Ora dell'ultimo indice dei dettagli accettato, ed esito dell'ultima ricostruzione (detail-index.php)
const WMWP_DATA_TRACKS_AT_OPTION     = 'wmwp_data_tracks_at';
const WMWP_DATA_TRACKS_RESULT_OPTION = 'wmwp_data_tracks_result';
// Esito di «Aggiorna ora», per l'utente che l'ha chiesto, mostrato una volta nella pagina delle impostazioni
const WMWP_DATA_NOTICE_PREFIX = 'wmwp_data_notice_';

/**
 * Dati che il sito copia dallo shard: id => etichetta, descrizione, evento WP-Cron (null se il dato si legge a ogni
 * visita), predefinito e intervalli ammessi in secondi, funzione di aggiornamento (senza argomenti, con l'esito) e data
 * dell'ultima copia buona (null se non c'è). Le voci senza funzione di aggiornamento si scartano; gli intervalli fuori
 * da WMWP_DATA_ALL_INTERVALS si tolgono.
 *
 * @return array<string, array{label: string, description: string, hook: ?string, default: int, intervals: list<int>, refresh: callable, last: callable}>
 */
function wmwp_data_sources(): array {
	$sources = [
		'tracks'  => [
			'label'       => __( 'Tracks and points of interest', 'wp-package' ),
			'description' => __( 'Lists, search, detail page addresses and home page counts.', 'wp-package' ),
			'hook'        => WMWP_DETAIL_CRON_HOOK,
			'default'     => HOUR_IN_SECONDS,
			// Non meno di 15 minuti: lo scarto delle liste a metà conta i giri, e giri fitti durante il reset notturno
			// dello shard accetterebbero una lista a metà in pochi minuti
			'intervals'   => [ 900, 1800, 3600, 7200, 21600, 43200, 86400 ],
			'refresh'     => 'wmwp_data_refresh_tracks',
			'last'        => fn(): ?int => (int) get_option( WMWP_DATA_TRACKS_AT_OPTION, 0 ) ?: null,
		],
		'config'  => [
			'label'       => __( 'App configuration', 'wp-package' ),
			'description' => __( 'Filters, layers, map and map areas.', 'wp-package' ),
			'hook'        => WMWP_APP_CONFIG_CRON_HOOK,
			'default'     => HOUR_IN_SECONDS,
			'intervals'   => [ 300, 900, 1800, 3600, 7200, 21600, 43200, 86400 ],
			'refresh'     => 'wmwp_data_refresh_config',
			'last'        => function (): ?int {
				$stored = get_option( WMWP_APP_CONFIG_OPTION, null );
				return is_array( $stored ) && (int) ( $stored['fetched_at'] ?? 0 ) > 0 ? (int) $stored['fetched_at'] : null;
			},
		],
		'details' => [
			'label'       => __( 'Detail pages', 'wp-package' ),
			'description' => __( 'How often the detail of a track or a point of interest is checked again on the shard.', 'wp-package' ),
			'hook'        => null,
			'default'     => MINUTE_IN_SECONDS,
			// Al massimo 15 minuti: lo stato del sentiero (percorribilità, avviso) sta nel dettaglio
			'intervals'   => [ 60, 300, 900 ],
			'refresh'     => 'wmwp_data_refresh_details',
			'last'        => fn(): ?int => null,
		],
		'icons'   => [
			'label'       => __( 'Icons', 'wp-package' ),
			'description' => __( 'Icon set of the shard.', 'wp-package' ),
			'hook'        => null,
			'default'     => DAY_IN_SECONDS,
			'intervals'   => [ 3600, 7200, 21600, 43200, 86400 ],
			'refresh'     => 'wmwp_data_refresh_icons',
			'last'        => fn(): ?int => null,
		],
	];
	/**
	 * Dati del tema, con la stessa forma delle voci del plugin.
	 *
	 * @param array<string, array<string, mixed>> $sources
	 */
	$sources = (array) apply_filters( 'wmwp_data_sources', $sources );
	$valid   = [];
	foreach ( $sources as $id => $source ) {
		if ( ! is_array( $source ) || ! is_callable( $source['refresh'] ?? null ) ) {
			continue;
		}
		$intervals = array_values( array_intersect( WMWP_DATA_ALL_INTERVALS, array_map( 'intval', (array) ( $source['intervals'] ?? [] ) ) ) );
		if ( ! $intervals ) {
			continue;
		}
		$valid[ (string) $id ] = [
			'label'       => (string) ( $source['label'] ?? $id ),
			'description' => (string) ( $source['description'] ?? '' ),
			'hook'        => isset( $source['hook'] ) && '' !== (string) $source['hook'] ? (string) $source['hook'] : null,
			'default'     => (int) ( $source['default'] ?? $intervals[0] ),
			'intervals'   => $intervals,
			'refresh'     => $source['refresh'],
			'last'        => is_callable( $source['last'] ?? null ) ? $source['last'] : fn(): ?int => null,
		];
	}
	return $valid;
}

/** L'intervallo ammesso più vicino a un valore (a pari distanza il più breve). */
function wmwp_data_nearest( int $value, array $allowed ): int {
	$best = (int) $allowed[0];
	foreach ( $allowed as $candidate ) {
		if ( abs( (int) $candidate - $value ) < abs( $best - $value ) ) {
			$best = (int) $candidate;
		}
	}
	return $best;
}

/**
 * Intervallo di un dato in secondi: quello salvato, o il predefinito, portato al più vicino ammesso (un form
 * manomesso, un predefinito del tema fuori elenco). 0 per un dato sconosciuto.
 */
function wmwp_data_interval( string $id ): int {
	$source = wmwp_data_sources()[ $id ] ?? null;
	if ( null === $source ) {
		return 0;
	}
	$saved = (array) get_option( WMWP_DATA_INTERVALS_OPTION, [] );
	return wmwp_data_nearest( (int) ( $saved[ $id ] ?? $source['default'] ), $source['intervals'] );
}

/** Nome della ricorrenza WP-Cron di un intervallo. */
function wmwp_data_schedule_name( int $seconds ): string {
	return 'wmwp_every_' . $seconds;
}

add_filter(
	'cron_schedules',
	function ( array $schedules ): array {
		foreach ( WMWP_DATA_ALL_INTERVALS as $seconds ) {
			$schedules[ wmwp_data_schedule_name( $seconds ) ] = [
				'interval' => $seconds,
				'display'  => sprintf( 'WP Package: every %d seconds', $seconds ),
			];
		}
		return $schedules;
	}
);

/**
 * Eventi ricorrenti di un hook (quelli singoli, come i ritentativi, non si contano).
 *
 * @return list<array{time: int, schedule: string, args: array}>
 */
function wmwp_data_recurring_events( string $hook ): array {
	$events = [];
	foreach ( (array) _get_cron_array() as $time => $hooks ) {
		foreach ( (array) ( $hooks[ $hook ] ?? [] ) as $event ) {
			if ( ! empty( $event['schedule'] ) ) {
				$events[] = [
					'time'     => (int) $time,
					'schedule' => (string) $event['schedule'],
					'args'     => (array) ( $event['args'] ?? [] ),
				];
			}
		}
	}
	return $events;
}

/**
 * Pianificazione dei dati con un evento: se l'evento ricorrente manca, è doppio o ha un'altra ricorrenza (l'`hourly`
 * delle versioni di prima, un intervallo appena cambiato), si toglie e si ripianifica. Gli eventi singoli dello stesso
 * hook (ritentativi, ricostruzioni chieste dalle visite) restano.
 */
function wmwp_data_schedule(): void {
	foreach ( wmwp_data_sources() as $id => $source ) {
		if ( null === $source['hook'] ) {
			continue;
		}
		$name      = wmwp_data_schedule_name( wmwp_data_interval( $id ) );
		$recurring = wmwp_data_recurring_events( $source['hook'] );
		if ( 1 === count( $recurring ) && $name === $recurring[0]['schedule'] ) {
			continue;
		}
		foreach ( $recurring as $event ) {
			wp_unschedule_event( $event['time'], $source['hook'], $event['args'] );
		}
		wp_schedule_event( time() + MINUTE_IN_SECONDS, $name, $source['hook'] );
	}
}
add_action( 'init', 'wmwp_data_schedule', 20 );

/**
 * Aggiorna subito un dato, uno alla volta per dato: l'esito della sua funzione di aggiornamento, `busy` se un altro
 * aggiornamento dello stesso dato è in corso.
 *
 * @return array{status: string, message: string}
 */
function wmwp_data_run( string $id ): array {
	$source = wmwp_data_sources()[ $id ] ?? null;
	if ( null === $source ) {
		return [
			'status'  => 'error',
			'message' => __( 'Unknown data.', 'wp-package' ),
		];
	}
	$lock = 'wmwp_data_lock_' . $id;
	if ( get_transient( $lock ) ) {
		return [
			'status'  => 'busy',
			'message' => __( 'An update of this data is already running.', 'wp-package' ),
		];
	}
	set_transient( $lock, 1, WMWP_DATA_LOCK_TTL );
	try {
		$result = call_user_func( $source['refresh'] );
	} finally {
		delete_transient( $lock );
	}
	if ( is_bool( $result ) ) {
		$result = [ 'status' => $result ? 'ok' : 'error' ];
	}
	$status = is_array( $result ) && in_array( $result['status'] ?? '', [ 'ok', 'busy', 'error' ], true ) ? $result['status'] : 'error';
	return [
		'status'  => $status,
		'message' => (string) ( is_array( $result ) ? ( $result['message'] ?? '' ) : '' ),
	];
}

/**
 * «Aggiorna ora» di percorsi e punti di interesse: ricostruzione dell'indice dei dettagli (con copia delle tracce, copia
 * dei POI e conteggi) senza l'attesa fra due ricostruzioni; una lista a metà si scarta sempre e non conta fra gli scarti.
 *
 * @return array{status: string, message: string}
 */
function wmwp_data_refresh_tracks(): array {
	// Vale solo un esito scritto da questa ricostruzione: con un'altra in corso (lucchetto dell'indice) non se ne scrive
	// nessuno, e quello del giro di prima resta com'è
	$start = time();
	wmwp_detail_index( true, true, true );
	$result = get_option( WMWP_DATA_TRACKS_RESULT_OPTION, null );
	if ( ! is_array( $result ) || (int) ( $result['at'] ?? 0 ) < $start ) {
		return [
			'status'  => 'busy',
			'message' => __( 'Another rebuild of the tracks and points of interest is running: try again in a minute.', 'wp-package' ),
		];
	}
	return [
		'status'  => 'ok' === ( $result['status'] ?? '' ) ? 'ok' : 'error',
		'message' => (string) ( $result['message'] ?? '' ),
	];
}

/**
 * «Aggiorna ora» della configurazione: config.json, poi overlay e aree, come il giro di WP-Cron.
 *
 * @return array{status: string, message: string}
 */
function wmwp_data_refresh_config(): array {
	if ( ! wmwp_app_config_refresh() ) {
		return [
			'status'  => 'error',
			'message' => __( 'The app configuration could not be downloaded from the shard: the previous copy is kept.', 'wp-package' ),
		];
	}
	$overlays = wmwp_app_overlays_refresh();
	do_action( 'wmwp_data_config_refreshed' );
	if ( ! $overlays ) {
		return [
			'status'  => 'error',
			'message' => __( 'The app configuration is updated, but some map areas could not be downloaded: the previous ones are kept.', 'wp-package' ),
		];
	}
	return [
		'status'  => 'ok',
		'message' => __( 'App configuration and map areas updated.', 'wp-package' ),
	];
}

/**
 * Fine del giro di WP-Cron della configurazione (dopo config e overlay): la stessa azione di «Aggiorna ora», così un tema
 * rinnova i suoi dati legati alla configurazione agganciandosi solo a `wmwp_data_config_refreshed`. Qui parte anche se lo
 * scarico del config non è riuscito (come prima il rinnovo del tema agganciato al giro): chi la ascolta sostituisce i suoi
 * dati solo se lo shard risponde. «Aggiorna ora» invece la lancia solo con il config aggiornato.
 */
function wmwp_data_config_cron_done(): void {
	/** Configurazione rinnovata, dal giro di WP-Cron o da «Aggiorna ora» (oc:9076). */
	do_action( 'wmwp_data_config_refreshed' );
}
add_action( WMWP_APP_CONFIG_CRON_HOOK, 'wmwp_data_config_cron_done', 25 );

/**
 * «Aggiorna ora» delle pagine di dettaglio: una generazione nuova dei controlli, così la visita dopo rilegge lo shard.
 * Vale anche con una object cache, dove i transient non si elencano.
 *
 * @return array{status: string, message: string}
 */
function wmwp_data_refresh_details(): array {
	update_option( WMWP_DETAIL_CHECK_GENERATION_OPTION, (int) get_option( WMWP_DETAIL_CHECK_GENERATION_OPTION, 0 ) + 1, false );
	return [
		'status'  => 'ok',
		'message' => __( 'Detail pages will be read again from the shard at the next visit.', 'wp-package' ),
	];
}

/**
 * «Aggiorna ora» delle icone: la cache si svuota, e la visita dopo riscarica il set.
 *
 * @return array{status: string, message: string}
 */
function wmwp_data_refresh_icons(): array {
	delete_transient( WMWP_ICONS_CACHE_KEY );
	return [
		'status'  => 'ok',
		'message' => __( 'Icons will be downloaded again from the shard at the next visit.', 'wp-package' ),
	];
}

/**
 * «Aggiorna ora» chiesto dalla pagina delle impostazioni: l'esito, o null se l'utente non può gestire le impostazioni o
 * il nonce non vale (nessun aggiornamento).
 *
 * @return array{status: string, message: string}|null
 */
function wmwp_data_refresh_request( string $id, string $nonce ): ?array {
	if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'wmwp_data_refresh_' . $id ) ) {
		return null;
	}
	return wmwp_data_run( $id );
}

add_action(
	'admin_post_wmwp_data_refresh',
	function () {
		$id     = sanitize_key( wp_unslash( (string) ( $_POST['source'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification -- il nonce lo controlla wmwp_data_refresh_request()
		$nonce  = sanitize_text_field( wp_unslash( (string) ( $_POST['_wpnonce'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$result = wmwp_data_refresh_request( $id, $nonce );
		if ( null === $result ) {
			wp_die( esc_html__( 'You are not allowed to update this data.', 'wp-package' ), '', [ 'response' => 403 ] );
		}
		set_transient(
			WMWP_DATA_NOTICE_PREFIX . get_current_user_id(),
			[
				'id'      => $id,
				'status'  => $result['status'],
				'message' => $result['message'],
				'at'      => time(),
			],
			5 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect( admin_url( 'options-general.php?page=wp-package#wmwp-data' ) );
		exit;
	}
);

/** Avviso con l'esito di «Aggiorna ora», una volta, nella pagina delle impostazioni del plugin. */
add_action(
	'admin_notices',
	function () {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'settings_page_wp-package' !== $screen->id ) {
			return;
		}
		$key    = WMWP_DATA_NOTICE_PREFIX . get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) ) {
			return;
		}
		delete_transient( $key );
		echo wmwp_data_notice_html( $notice ); // phpcs:ignore WordPress.Security.EscapeOutput -- markup già escapato
	}
);

/**
 * Avviso dell'esito: verde riuscito, giallo già in corso, rosso errore; l'errore si annuncia subito allo screen
 * reader (`role="alert"`), gli altri con `role="status"`.
 *
 * @param array{id: string, status: string, message: string, at: int} $notice
 */
function wmwp_data_notice_html( array $notice ): string {
	$source = wmwp_data_sources()[ $notice['id'] ] ?? null;
	$label  = null !== $source ? $source['label'] : $notice['id'];
	$titles = [
		'ok'    => __( '%1$s: updated at %2$s.', 'wp-package' ),
		'busy'  => __( '%1$s: already updating (%2$s).', 'wp-package' ),
		'error' => __( '%1$s: not updated (%2$s).', 'wp-package' ),
	];
	$status = isset( $titles[ $notice['status'] ] ) ? $notice['status'] : 'error';
	$class  = [
		'ok'    => 'notice-success',
		'busy'  => 'notice-warning',
		'error' => 'notice-error',
	][ $status ];
	$time   = wp_date( (string) get_option( 'time_format' ), (int) $notice['at'] );
	$text   = sprintf( $titles[ $status ], $label, $time );
	if ( '' !== $notice['message'] ) {
		$text .= ' ' . $notice['message'];
	}
	return sprintf(
		'<div class="notice %1$s is-dismissible" role="%2$s"><p>%3$s</p></div>',
		esc_attr( $class ),
		'error' === $status ? 'alert' : 'status',
		esc_html( $text )
	);
}

/** Data e ora nel formato del sito, «Never» se manca. */
function wmwp_data_format_time( ?int $timestamp ): string {
	if ( null === $timestamp || $timestamp <= 0 ) {
		return __( 'Never', 'wp-package' );
	}
	return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
}

/** Nome leggibile di un intervallo: «1 minute», «15 minutes», «1 hour», «24 hours». */
function wmwp_data_interval_label( int $seconds ): string {
	if ( $seconds < HOUR_IN_SECONDS ) {
		$minutes = (int) ( $seconds / MINUTE_IN_SECONDS );
		/* translators: %d: minutes */
		return sprintf( _n( '%d minute', '%d minutes', $minutes, 'wp-package' ), $minutes );
	}
	$hours = (int) ( $seconds / HOUR_IN_SECONDS );
	/* translators: %d: hours */
	return sprintf( _n( '%d hour', '%d hours', $hours, 'wp-package' ), $hours );
}

/**
 * Sezione «Aggiornamento dei dati dello shard» della pagina delle impostazioni, dentro il form delle impostazioni:
 * una riga per dato con ultima copia buona, prossimo giro, «ogni quanto» e il pulsante, che appartiene a un form
 * separato (wmwp_data_refresh_forms_html(), dopo il form delle impostazioni) con l'attributo `form`.
 */
function wmwp_data_settings_html(): string {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	$saved = (array) get_option( WMWP_DATA_INTERVALS_OPTION, [] );
	$html  = '<h2 id="wmwp-data">' . esc_html__( 'Shard data updates', 'wp-package' ) . '</h2>';
	$html .= '<p>' . esc_html__( 'The site keeps a copy of these data from the shard. «Update now» copies what the shard has already published: a change just saved in Nova may not be there yet, until the shard has processed it.', 'wp-package' ) . '</p>';
	$html .= '<p class="description">' . esc_html__( 'Scheduled updates run when someone visits the site (WP-Cron): with little traffic they can run later than the interval.', 'wp-package' ) . '</p>';
	$html .= '<table class="form-table" role="presentation">';
	foreach ( wmwp_data_sources() as $id => $source ) {
		$field    = 'wmwp_data_interval_' . $id;
		$interval = wmwp_data_interval( $id );
		$last     = call_user_func( $source['last'] );
		$next     = null !== $source['hook'] ? wp_next_scheduled( $source['hook'] ) : false;
		$html    .= '<tr><th scope="row"><label for="' . esc_attr( $field ) . '">' . esc_html( $source['label'] ) . '</label></th><td>';
		$html    .= '<select name="' . esc_attr( WMWP_DATA_INTERVALS_OPTION ) . '[' . esc_attr( $id ) . ']" id="' . esc_attr( $field ) . '" aria-describedby="' . esc_attr( $field . '_help' ) . '">';
		foreach ( $source['intervals'] as $seconds ) {
			$html .= '<option value="' . esc_attr( (string) $seconds ) . '"' . selected( $interval, $seconds, false ) . '>' . esc_html( sprintf( __( 'Every %s', 'wp-package' ), wmwp_data_interval_label( $seconds ) ) ) . '</option>';
		}
		$html .= '</select> ';
		$html .= '<button type="submit" class="button" form="' . esc_attr( 'wmwp-data-refresh-' . $id ) . '">' . esc_html__( 'Update now', 'wp-package' ) . '<span class="screen-reader-text">: ' . esc_html( $source['label'] ) . '</span></button>';
		$html .= '<p class="description" id="' . esc_attr( $field . '_help' ) . '">' . esc_html( $source['description'] ) . ' ';
		if ( null !== $source['hook'] ) {
			$html .= esc_html( sprintf( __( 'Last good copy: %1$s. Next update: %2$s.', 'wp-package' ), wmwp_data_format_time( $last ), false !== $next ? wmwp_data_format_time( (int) $next ) : __( 'not scheduled', 'wp-package' ) ) );
		} else {
			$html .= esc_html__( 'Read at each visit: the interval is how long the copy is kept.', 'wp-package' );
			if ( null !== $last ) {
				$html .= ' ' . esc_html( sprintf( __( 'Last good copy: %s.', 'wp-package' ), wmwp_data_format_time( $last ) ) );
			}
		}
		$html .= '</p>';
		if ( isset( $saved[ $id ] ) && (int) $saved[ $id ] !== $interval ) {
			$html .= '<p class="description">' . esc_html__( 'The saved value is not allowed: the nearest allowed one is used.', 'wp-package' ) . '</p>';
		}
		$html .= '</td></tr>';
	}
	return $html . '</table>';
}

/** Form dei pulsanti «Aggiorna ora», fuori dal form delle impostazioni (un form non si annida in un altro). */
function wmwp_data_refresh_forms_html(): string {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	$html = '';
	foreach ( array_keys( wmwp_data_sources() ) as $id ) {
		$html .= '<form id="' . esc_attr( 'wmwp-data-refresh-' . $id ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" hidden>'
			. '<input type="hidden" name="action" value="wmwp_data_refresh">'
			. '<input type="hidden" name="source" value="' . esc_attr( $id ) . '">'
			. wp_nonce_field( 'wmwp_data_refresh_' . $id, '_wpnonce', false, false )
			. '</form>';
	}
	return $html;
}

/**
 * Intervalli salvati dal form: solo dati conosciuti, ognuno portato al più vicino ammesso.
 *
 * @param mixed $value
 * @return array<string, int>
 */
function wmwp_data_sanitize_intervals( $value ): array {
	$clean = [];
	foreach ( wmwp_data_sources() as $id => $source ) {
		if ( is_array( $value ) && isset( $value[ $id ] ) ) {
			$clean[ $id ] = wmwp_data_nearest( (int) $value[ $id ], $source['intervals'] );
		}
	}
	return $clean;
}

add_action(
	'admin_init',
	function () {
		register_setting(
			'wmwp_settings',
			WMWP_DATA_INTERVALS_OPTION,
			[
				'type'              => 'object',
				'sanitize_callback' => 'wmwp_data_sanitize_intervals',
				'default'           => [],
			]
		);
	}
);
// Un intervallo cambiato si applica subito, senza aspettare il prossimo init
add_action( 'update_option_' . WMWP_DATA_INTERVALS_OPTION, fn() => wmwp_data_schedule() );
add_action( 'add_option_' . WMWP_DATA_INTERVALS_OPTION, fn() => wmwp_data_schedule() );
