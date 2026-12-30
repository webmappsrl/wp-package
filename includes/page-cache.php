<?php
/**
 * Cache delle pagine (oc:9252): le pagine già calcolate si servono da file, prima che WordPress parta. Qui ci sono l'interruttore e
 * il riquadro del pannello; il motore è in page-cache-engine.php, le reti che svuotano la cache in page-cache-watch.php, la parte
 * che serve le pagine in page-cache-serve.php, le pagine pronte in anticipo in page-cache-prepare.php, le funzioni per il resto del
 * plugin e per il tema in page-cache-api.php.
 *
 * @package wp-package
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Interruttore. L'option dice cosa si è scelto; `wp-content/advanced-cache.php` e la cartella delle copie ci sono solo a cache
 * accesa. Cambiare l'option, dal pannello o con WP-CLI, vale subito.
 */

const WMWP_PAGE_CACHE_OPTION = 'wmwp_page_cache_enabled';
const WMWP_PAGE_CACHE_MAX_AGE_OPTION = 'wmwp_page_cache_max_age';
// Durate massime di una copia fra cui si sceglie nel riquadro
const WMWP_PAGE_CACHE_MAX_AGES = [ HOUR_IN_SECONDS, 8 * HOUR_IN_SECONDS, DAY_IN_SECONDS ];
// Ogni quanti secondi si fa la pulizia delle copie
const WMWP_PAGE_CACHE_SWEEP_EVERY = 300;
// Righe che i plugin di sicurezza più diffusi aggiungono per una visita sola
const WMWP_PAGE_CACHE_STRIP = [ '#<script[^>]*[?&;]wordfence_(syncAttackData|lh)=[^>]*></script>#' ];

/** L'interruttore è acceso (la cache può comunque essere ferma: wmwp_page_cache_blockers(), wmwp_page_cache_is_stopped()). */
function wmwp_page_cache_is_enabled(): bool {
	return '1' === (string) get_option( WMWP_PAGE_CACHE_OPTION, '0' );
}

/**
 * L'interruttore com'è adesso nel database. Serve prima di creare o togliere i file: una visita partita prima che qualcuno
 * accendesse o spegnesse ha ancora in memoria il valore vecchio.
 */
function wmwp_page_cache_is_enabled_now(): bool {
	foreach ( [ 'alloptions', 'notoptions', WMWP_PAGE_CACHE_OPTION ] as $key ) {
		wp_cache_delete( $key, 'options' );
	}
	return wmwp_page_cache_is_enabled();
}

/** Durata massima di una copia scelta nel riquadro, in secondi: un'ora se non si è scelto o il valore non è fra quelli previsti. */
function wmwp_page_cache_chosen_max_age(): int {
	$seconds = (int) get_option( WMWP_PAGE_CACHE_MAX_AGE_OPTION, WMWP_PAGE_CACHE_MAX_AGE );
	return in_array( $seconds, WMWP_PAGE_CACHE_MAX_AGES, true ) ? $seconds : WMWP_PAGE_CACHE_MAX_AGE;
}

/** Contenuto di advanced-cache.php, con la cartella di questo plugin. */
function wmwp_page_cache_dropin_content(): string {
	$model = (string) file_get_contents( WMWP_PATH . 'includes/page-cache-dropin.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return str_replace( '%SLUG%', dirname( plugin_basename( WMWP_PATH . 'index.php' ) ), $model );
}

/**
 * Perché la cache non può funzionare su questo sito; vuoto se può.
 *
 * @return list<string>
 */
function wmwp_page_cache_blockers(): array {
	$reasons = [];
	if ( ! defined( 'WP_CACHE' ) || ! WP_CACHE ) {
		/* translators: %s: line of code to add to wp-config.php */
		$reasons[] = sprintf( __( 'In wp-config.php this line is missing, before the one that loads wp-settings.php: %s', 'wp-package' ), "define( 'WP_CACHE', true );" );
	}
	if ( is_file( wmwp_page_cache_dropin_file() ) && ! wmwp_page_cache_has_dropin() ) {
		$reasons[] = __( 'Another plugin already uses the file wp-content/advanced-cache.php.', 'wp-package' );
	}
	if ( ! wp_is_writable( WP_CONTENT_DIR ) ) {
		$reasons[] = __( 'WordPress cannot write in the wp-content folder.', 'wp-package' );
	}
	if ( is_multisite() ) {
		$reasons[] = __( 'It does not work with a network of sites.', 'wp-package' );
	}
	if ( wp_using_ext_object_cache() ) {
		$reasons[] = __( 'It does not work together with a persistent object cache (wp-content/object-cache.php).', 'wp-package' );
	}
	foreach ( [ 'curl', 'zlib' ] as $extension ) {
		if ( ! extension_loaded( $extension ) ) {
			/* translators: %s: name of a PHP extension */
			$reasons[] = sprintf( __( 'The PHP extension %s is missing.', 'wp-package' ), $extension );
		}
	}
	return $reasons;
}

/**
 * Configurazione che il motore legge prima che WordPress parta: quella del plugin, con ciò che aggiunge il tema.
 *
 * @return array<string, mixed>
 */
function wmwp_page_cache_config(): array {
	global $wpdb;
	$search = wmwp_search_params();
	$list   = [ WMWP_APP_AREA_PARAM ];
	$text   = [ $search['q'], $search['tab'], $search['page'], $search['view'] ];
	foreach ( wmwp_search_sources() as $source ) {
		$params = wmwp_page_cache_facet_params( (array) $source['facets'] );
		$list   = array_merge( $list, $params['list'] );
		$text   = array_merge( $text, $params['text'] );
	}
	$hosts = [];
	foreach ( [ 'home', 'siteurl' ] as $option ) {
		$address = wp_parse_url( (string) get_option( $option ) );
		$hosts[] = strtolower( (string) ( $address['host'] ?? '' ) ) . ( isset( $address['port'] ) ? ':' . $address['port'] : '' );
	}
	$shard_hosts = [];
	foreach ( wmwp_configured_api_urls() as $url ) {
		$shard_hosts[] = strtolower( (string) wp_parse_url( wmwp_server_url( $url ), PHP_URL_HOST ) );
	}
	$tables  = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$default = [
		// Parametri letti dal sito: elenchi di valori e testi. Con un parametro sconosciuto la pagina non passa dalla cache
		'list'               => $list,
		'text'               => $text,
		// Parametri che il sito non legge più: si tolgono dall'indirizzo prima di calcolare la pagina
		'ignore'             => [],
		// Lo stesso, ma solo per le pagine il cui percorso comincia così: nome => [ '/news/' ]
		'ignore_on'          => [],
		'hosts'              => $hosts,
		// Il sito può averne cambiato il nome in wp-config.php
		'cookies'            => [ LOGGED_IN_COOKIE, AUTH_COOKIE, SECURE_AUTH_COOKIE ],
		'shard_hosts'        => $shard_hosts,
		// Impostazioni di servizio: cambiano di continuo senza cambiare le pagine. Queste sono date ed esiti dei giri di
		// aggiornamento; i conteggi hanno dentro una data, e chi li legge dipende dalla copia delle tracce. La durata delle copie vale
		// per quelle che ci sono già, senza rifarle
		'ignored_options'    => [ WMWP_PAGE_CACHE_MAX_AGE_OPTION, WMWP_DETAIL_REBUILT_AT, WMWP_DATA_TRACKS_AT_OPTION, WMWP_DATA_TRACKS_RESULT_OPTION, WMWP_DETAIL_REJECTS_OPTION, WMWP_DETAIL_LEGACY_FAILED_OPTION, WMWP_DETAIL_PATHS_FAILED_OPTION, WMWP_TRACKS_COUNTS_OPTION ],
		// Dati temporanei di cui la pagina dichiara la fonte: la loro scadenza non conta
		'tracked_transients' => [],
		// Dati temporanei usati da tutte le pagine: svuotano solo se riscritti con un altro valore
		'known_transients'   => [ WMWP_SHARDS_CACHE_KEY, WMWP_WEBAPP_REDIRECTS_KEY, WMWP_DETAIL_INDEX_KEY ],
		// Espressioni regolari delle righe da togliere dalla copia
		'strip'              => WMWP_PAGE_CACHE_STRIP,
		// Percorsi delle pagine da tenere pronte senza aspettare una visita, poche: page-cache-prepare.php
		'prepare'            => [ trailingslashit( (string) wp_parse_url( (string) get_option( 'home' ), PHP_URL_PATH ) ) ],
		'code_paths'         => array_values( array_unique( [ get_stylesheet_directory(), get_template_directory(), untrailingslashit( WMWP_PATH ), WP_LANG_DIR ] ) ),
		'max_bytes'          => GB_IN_BYTES,
		'check'              => WMWP_PAGE_CACHE_CHECK,
	];
	/**
	 * Configurazione della cache delle pagine: il tema aggiunge i suoi parametri, le sue impostazioni di servizio e i suoi dati.
	 *
	 * @param array<string, mixed> $config
	 */
	$config = apply_filters( 'wmwp_page_cache_config', $default );
	$config = array_intersect_key( is_array( $config ) ? $config : [], $default ) + $default;
	$strings = fn( $values ): array => array_values( array_unique( array_filter( array_map( 'strval', array_filter( (array) $values, 'is_scalar' ) ), 'strlen' ) ) );
	foreach ( $default as $name => $value ) {
		if ( 'ignore_on' === $name ) {
			// Vale per i percorsi che cominciano così: quello della home toglierebbe il parametro a tutto il sito
			$starts          = fn( $paths ): array => array_values( array_unique( preg_grep( '#^/[^/]#', array_map( 'trailingslashit', $strings( $paths ) ) ) ) );
			$config[ $name ] = array_filter( array_map( $starts, (array) $config[ $name ] ) );
		} elseif ( is_array( $value ) ) {
			$config[ $name ] = $strings( $config[ $name ] );
		} else {
			$config[ $name ] = max( 1, (int) $config[ $name ] );
		}
	}
	$config['prepare'] = array_slice( array_values( preg_grep( '#^/#', $config['prepare'] ) ), 0, WMWP_PAGE_CACHE_PREPARE_MAX );
	// Nel dubbio un parametro è un testo, che non si riordina, e uno letto non si ignora
	$config['list']   = array_values( array_diff( $config['list'], $config['text'] ) );
	$config['ignore'] = array_values( array_diff( $config['ignore'], $config['list'], $config['text'] ) );
	return $config + [
		'prefix'    => $wpdb->prefix,
		'tables'    => array_values( array_filter( array_merge( WMWP_PAGE_CACHE_ROW_TABLES, WMWP_PAGE_CACHE_TABLES ), fn( string $table ): bool => in_array( $wpdb->prefix . $table, $tables, true ) ) ),
		'timezone'  => wp_timezone_string(),
		'max_age'   => wmwp_page_cache_chosen_max_age(),
		'cron_path' => (string) wp_parse_url( site_url( 'wp-cron.php' ), PHP_URL_PATH ),
	];
}

/** Il tema scelto è caricato: senza (WP-CLI con --skip-themes, modalità di ripristino, anteprima di un altro tema) mancano i suoi parametri. */
function wmwp_page_cache_has_theme(): bool {
	if ( defined( 'WP_CLI' ) && WP_CLI && WP_CLI::get_config( 'skip-themes' ) ) {
		return false;
	}
	return ! wp_is_recovery_mode() && ! is_customize_preview() && empty( $_GET['wp_theme_preview'] ); // phpcs:ignore WordPress.Security.NonceVerification -- solo lettura
}

/** Scrive `advanced-cache.php` se manca o non è quello di questa versione. */
function wmwp_page_cache_put_dropin(): void {
	$content = wmwp_page_cache_dropin_content();
	$file    = wmwp_page_cache_dropin_file();
	if ( ! is_file( $file ) || file_get_contents( $file ) !== $content ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
		wmwp_page_cache_write( $file, $content );
		wmwp_page_cache_forget_compiled( $file );
	}
}

/**
 * Porta i file nello stato che dice l'interruttore. A ogni richiesta che arriva a WordPress costa la lettura di due file; la
 * configurazione si riscrive solo se da quando è stata fatta la cache è stata svuotata o sono cambiati i file del sito o la durata.
 */
function wmwp_page_cache_sync(): void {
	if ( wp_installing() ) {
		return;
	}
	if ( ! wmwp_page_cache_is_enabled() ) {
		if ( wmwp_page_cache_has_dropin() && ! wmwp_page_cache_is_enabled_now() ) {
			wmwp_page_cache_remove();
		}
		return;
	}
	if ( wmwp_page_cache_blockers() ) {
		// Arrivato a cache accesa: le copie resterebbero ferme, e nessuno le seguirebbe più. Da WP-CLI può essere solo il PHP, o
		// l'utente, della riga di comando
		if ( 'cli' !== PHP_SAPI && wmwp_page_cache_has_dropin() && is_file( wmwp_page_cache_dir() . '/conf.json' ) ) {
			wmwp_page_cache_remove();
		}
		return;
	}
	$dir    = wmwp_page_cache_dir();
	$is_new = ! is_file( $dir . '/conf.json' );
	if ( $is_new && wmwp_page_cache_is_stopped() ) {
		// Accesa mentre il server la tiene ferma: parte alla prima visita dopo che il file «off» è stato tolto
		if ( wmwp_page_cache_has_dropin() || wmwp_page_cache_is_enabled_now() ) {
			wmwp_page_cache_put_dropin();
		}
		return;
	}
	if ( $is_new && ( ! wmwp_page_cache_is_enabled_now() || ! wmwp_page_cache_make_home() ) ) {
		return;
	}
	if ( ! wmwp_page_cache_is_stopped() ) {
		wmwp_page_cache_write_config( $is_new );
	}
	if ( $is_new ) {
		// Un'impostazione che non c'è si cerca nel database a ogni pagina calcolata; se c'è, arriva insieme alle altre
		add_option( WMWP_PAGE_CACHE_MAX_AGE_OPTION, WMWP_PAGE_CACHE_MAX_AGE );
		wmwp_page_cache_clear( 'start' );
	}
	wmwp_page_cache_put_dropin();
	if ( false === wp_next_scheduled( WMWP_PAGE_CACHE_SWEEP_HOOK ) ) {
		wp_schedule_event( time() + WMWP_PAGE_CACHE_SWEEP_EVERY, wmwp_data_schedule_name( WMWP_PAGE_CACHE_SWEEP_EVERY ), WMWP_PAGE_CACHE_SWEEP_HOOK );
	}
	wmwp_page_cache_watch();
	if ( $is_new ) {
		wmwp_page_cache_plan_prepare();
	}
}
add_action( 'wp_loaded', 'wmwp_page_cache_sync' );

/** Un contenuto protetto da una password non si salva, nemmeno la pagina che la chiede. WordPress lo chiede da sé solo dalla 6.8. */
function wmwp_page_cache_skip_protected(): void {
	if ( is_singular() && post_password_required( get_queried_object_id() ) ) {
		wmwp_page_cache_skip( 'password' );
	}
}
add_action( 'template_redirect', 'wmwp_page_cache_skip_protected', 0 );

/** Crea la cartella delle copie, che il server web non deve servire. */
function wmwp_page_cache_make_home(): bool {
	$dir     = wmwp_page_cache_dir();
	$missing = array_filter( [ dirname( $dir ), $dir ], fn( string $path ): bool => ! is_dir( $path ) );
	if ( ! wp_mkdir_p( $dir ) ) {
		return false;
	}
	array_map( 'wmwp_page_cache_give_back', $missing );
	return wmwp_page_cache_write( $dir . '/index.html', '' )
		&& wmwp_page_cache_write( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
}

/** Scrive la configurazione, se serve: una richiesta sola per volta, le altre usano quella che c'è. */
function wmwp_page_cache_write_config( bool $force ): void {
	$conf = wmwp_page_cache_conf( true );
	// L'elenco dei filtri può venire dal config.json dell'app
	$made = implode( '|', [ wmwp_page_cache_chosen_max_age(), wmwp_page_cache_generation(), $force ? '' : wmwp_page_cache_code_state(), wmwp_page_cache_state( wmwp_server_url( wmwp_app_config_url() ) )['print'] ?? '' ] );
	if ( ! $force && ( ( $conf['made'] ?? '' ) === $made || ! wmwp_page_cache_has_theme() ) ) {
		return;
	}
	$lock = wmwp_page_cache_lock( 'conf' );
	if ( null === $lock || ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
		return;
	}
	wmwp_page_cache_write( wmwp_page_cache_dir() . '/conf.json', (string) wp_json_encode( [ 'made' => $made ] + wmwp_page_cache_config() ) );
	wmwp_page_cache_conf( true );
	flock( $lock, LOCK_UN );
}

/**
 * Il plugin si disattiva: via tutto, e di nuovo quando WordPress l'ha tolto dall'elenco, che scrive solo dopo l'azione
 * `deactivated_plugin`: una visita già partita può aver rimesso i file nel frattempo.
 */
function wmwp_page_cache_deactivate(): void {
	wmwp_page_cache_remove();
	add_action( 'update_option_active_plugins', 'wmwp_page_cache_remove', 10, 0 );
}

/** L'interruttore è cambiato, da qualunque parte: vale subito. */
function wmwp_page_cache_option_changed(): void {
	wmwp_page_cache_is_enabled() ? wmwp_page_cache_sync() : wmwp_page_cache_remove();
}
add_action( 'add_option_' . WMWP_PAGE_CACHE_OPTION, 'wmwp_page_cache_option_changed', 10, 0 );
add_action( 'update_option_' . WMWP_PAGE_CACHE_OPTION, 'wmwp_page_cache_option_changed', 10, 0 );
add_action( 'delete_option_' . WMWP_PAGE_CACHE_OPTION, 'wmwp_page_cache_option_changed', 10, 0 );

/** La durata scelta vale da subito, anche per le copie che ci sono già. */
function wmwp_page_cache_max_age_changed(): void {
	if ( ( wmwp_page_cache_conf( true )['max_age'] ?? null ) !== wmwp_page_cache_chosen_max_age() ) {
		wmwp_page_cache_sync();
	}
}
add_action( 'add_option_' . WMWP_PAGE_CACHE_MAX_AGE_OPTION, 'wmwp_page_cache_max_age_changed', 10, 0 );
add_action( 'update_option_' . WMWP_PAGE_CACHE_MAX_AGE_OPTION, 'wmwp_page_cache_max_age_changed', 10, 0 );
add_action( 'delete_option_' . WMWP_PAGE_CACHE_MAX_AGE_OPTION, 'wmwp_page_cache_max_age_changed', 10, 0 );

add_action(
	WMWP_PAGE_CACHE_SWEEP_HOOK,
	function () {
		if ( wmwp_page_cache_is_enabled() ) {
			wmwp_page_cache_sweep( (int) ( wmwp_page_cache_conf()['max_bytes'] ?? GB_IN_BYTES ) );
			wmwp_page_cache_prepare();
		}
	}
);

// WP-CLI non carica advanced-cache.php: le reti le mette il plugin appena parte
if ( wmwp_page_cache_is_enabled() && wmwp_page_cache_conf() ) {
	wmwp_page_cache_watch();
}

/*
 * Riquadro del pannello, solo per gli amministratori.
 */

/**
 * Stato della cache. Le date sono null se quel controllo non è mai riuscito o non è mai fallito.
 *
 * @return array{max_age: int, pages: int, bytes: int, cleared_at: ?int, cleared_why: string, clears_today: int, clears_hour: int, shard_ok: ?int, shard_failed: ?int, db_ok: ?int, db_failed: ?int, db_changed: ?int, code_ok: ?int, code_failed: ?int, code_changed: ?int}
 */
function wmwp_page_cache_status(): array {
	$dir    = wmwp_page_cache_dir();
	$cutoff = wmwp_page_cache_cutoff();
	$pages  = 0;
	$bytes  = 0;
	foreach ( glob( $dir . '/p/*', GLOB_ONLYDIR ) ?: [] as $folder ) {
		foreach ( wmwp_page_cache_files_in( $folder ) as $file ) {
			if ( 64 === strlen( basename( $file ) ) && (int) @filemtime( $file ) > $cutoff ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- può sparire intanto
				++$pages;
				$bytes += (int) @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
		}
	}
	$shard = [
		'ok'     => 0,
		'failed' => 0,
	];
	foreach ( glob( $dir . '/src/*' ) ?: [] as $file ) {
		if ( ! in_array( basename( $file ), [ md5( 'database' ), md5( 'code' ) ], true ) ) {
			$state = wmwp_page_cache_read_json( $file );
			foreach ( $shard as $field => $time ) {
				$shard[ $field ] = max( $time, (int) ( $state[ $field ] ?? 0 ) );
			}
		}
	}
	$database = wmwp_page_cache_state( 'database' );
	$code     = wmwp_page_cache_state( 'code' );
	$cleared  = wmwp_page_cache_read_json( $dir . '/cleared.json' );
	return [
		'max_age'      => wmwp_page_cache_chosen_max_age(),
		'pages'        => $pages,
		'bytes'        => $bytes,
		'cleared_at'   => (int) ( $cleared['at'] ?? 0 ) ?: null,
		'cleared_why'  => (string) ( $cleared['why'] ?? '' ),
		'clears_today' => ( $cleared['day'] ?? '' ) === wmwp_page_cache_day() ? (int) ( $cleared['today'] ?? 0 ) : 0,
		'clears_hour'  => count( wmwp_page_cache_clears_since( time() - HOUR_IN_SECONDS ) ),
		'shard_ok'     => $shard['ok'] ?: null,
		'shard_failed' => $shard['failed'] ?: null,
		'db_ok'        => (int) ( $database['ok'] ?? 0 ) ?: null,
		'db_failed'    => (int) ( $database['failed'] ?? 0 ) ?: null,
		'db_changed'   => (int) ( $database['changed'] ?? 0 ) ?: null,
		'code_ok'      => (int) ( $code['ok'] ?? 0 ) ?: null,
		'code_failed'  => (int) ( $code['failed'] ?? 0 ) ?: null,
		'code_changed' => (int) ( $code['changed'] ?? 0 ) ?: null,
	];
}

/**
 * Svuotamenti dopo un certo momento, dal più recente.
 *
 * @return list<array{at: int, why: string}>
 */
function wmwp_page_cache_clears_since( int $time ): array {
	return array_values( array_filter( wmwp_page_cache_clears(), fn( array $clear ): bool => $clear['at'] > $time ) );
}

/** Quante volte la cache si è svuotata nell'ultima ora e per quali motivi, dal più frequente: fa trovare chi scrive di continuo. */
function wmwp_page_cache_hour_html(): string {
	$whys = array_count_values( array_column( wmwp_page_cache_clears_since( time() - HOUR_IN_SECONDS ), 'why' ) );
	arsort( $whys );
	$count = array_sum( $whys );
	// Lo storico ne tiene un certo numero: se sono tutti dell'ultima ora, potevano essere di più
	$html  = esc_html( number_format_i18n( $count ) . ( $count >= WMWP_PAGE_CACHE_CLEARS_MAX ? '+' : '' ) );
	$items = '';
	foreach ( array_slice( $whys, 0, 5, true ) as $why => $times ) {
		$items .= '<li>' . esc_html( number_format_i18n( $times ) . ' × ' . wmwp_page_cache_why_label( (string) $why ) ) . '</li>';
	}
	return $html . ( '' !== $items ? '<ul class="ul-disc">' . $items . '</ul>' : '' );
}

/** Gli ultimi 20 svuotamenti con ora e motivo, chiusi finché non si aprono. Se ce n'è uno solo è quello già scritto nella riga. */
function wmwp_page_cache_history_html(): string {
	$clears = array_slice( wmwp_page_cache_clears(), 0, 20 );
	if ( count( $clears ) < 2 ) {
		return '';
	}
	$html = '';
	foreach ( $clears as $clear ) {
		$html .= '<li>' . esc_html( wmwp_data_format_time( $clear['at'] ) . ', ' . wmwp_page_cache_why_label( $clear['why'] ) ) . '</li>';
	}
	/* translators: %s: how many times are listed */
	$title = sprintf( __( 'Show the latest times, with the reason (%s)', 'wp-package' ), number_format_i18n( count( $clears ) ) );
	return '<details><summary>' . esc_html( $title ) . '</summary><ol>' . $html . '</ol></details>';
}

/** Motivo di uno svuotamento in parole; quello tecnico (tabella, impostazione) resta fra parentesi, per chi deve capire chi scrive. */
function wmwp_page_cache_why_label( string $why ): string {
	$labels = [
		'start'   => __( 'cache turned on', 'wp-package' ),
		'button'  => __( 'button «Clear the cache»', 'wp-package' ),
		'command' => __( 'command line', 'wp-package' ),
	];
	if ( isset( $labels[ $why ] ) ) {
		return $labels[ $why ];
	}
	$kind   = strtok( $why, ' ' );
	$labels = [
		'posts'     => __( 'a content changed', 'wp-package' ),
		'postmeta'  => __( 'a content changed', 'wp-package' ),
		'term'      => __( 'a category or a tag changed', 'wp-package' ),
		'icl'       => __( 'a translation changed', 'wp-package' ),
		'users'     => __( 'a user name changed', 'wp-package' ),
		'options'   => __( 'a setting changed', 'wp-package' ),
		'transient' => __( 'shared data changed', 'wp-package' ),
	];
	$label  = $labels[ $kind ] ?? $labels[ (string) preg_replace( '/^(term|icl).*$/', '$1', $kind ) ] ?? '';
	return '' !== $label ? $label . ' (' . $why . ')' : $why;
}

/**
 * Azione chiesta dal riquadro: `on`, `off`, `clear` o `duration`. Null se l'utente non può gestire le impostazioni o il nonce non vale.
 *
 * @param int $max_age Durata massima scelta, in secondi: solo per `duration`.
 * @return array{status: string, message: string}|null
 */
function wmwp_page_cache_action( string $action, string $nonce, int $max_age = 0 ): ?array {
	if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'wmwp_page_cache_' . ( in_array( $action, [ 'clear', 'duration' ], true ) ? $action : 'switch' ) ) ) {
		return null;
	}
	if ( 'duration' === $action ) {
		if ( ! in_array( $max_age, WMWP_PAGE_CACHE_MAX_AGES, true ) ) {
			return [
				'status'  => 'error',
				'message' => __( 'This duration cannot be chosen: nothing has changed.', 'wp-package' ),
			];
		}
		update_option( WMWP_PAGE_CACHE_MAX_AGE_OPTION, $max_age );
		if ( wmwp_page_cache_chosen_max_age() !== $max_age ) {
			return [
				'status'  => 'error',
				'message' => __( 'The duration has not been saved: nothing has changed.', 'wp-package' ),
			];
		}
		return [
			'status'  => 'ok',
			/* translators: %s: duration, e.g. 8 hours */
			'message' => sprintf( __( 'Duration saved: a page is kept for %s at most.', 'wp-package' ), wmwp_data_interval_label( $max_age ) ),
		];
	}
	if ( 'clear' === $action && wmwp_page_cache_is_enabled() ) {
		if ( ! wmwp_page_cache_clear( 'button' ) ) {
			return [
				'status'  => 'error',
				'message' => __( 'The cache has not been cleared: WordPress cannot write in its folder.', 'wp-package' ),
			];
		}
		return [
			'status'  => 'ok',
			'message' => __( 'Cache cleared: every page is computed again at its next visit.', 'wp-package' ),
		];
	}
	if ( 'on' === $action ) {
		$reasons = wmwp_page_cache_blockers();
		if ( $reasons ) {
			return [
				'status'  => 'error',
				'message' => __( 'The page cache cannot be turned on.', 'wp-package' ) . ' ' . implode( ' ', $reasons ),
			];
		}
		update_option( WMWP_PAGE_CACHE_OPTION, '1' );
		return [
			'status'  => wmwp_page_cache_has_dropin() ? 'ok' : 'error',
			'message' => wmwp_page_cache_has_dropin() ? __( 'Page cache turned on.', 'wp-package' ) : __( 'The page cache is on, but its files could not be written in wp-content.', 'wp-package' ),
		];
	}
	update_option( WMWP_PAGE_CACHE_OPTION, '0' );
	return [
		'status'  => 'ok',
		'message' => __( 'Page cache turned off: the saved pages have been deleted.', 'wp-package' ),
	];
}

/** Risponde a un pulsante del riquadro e torna alla pagina delle impostazioni, sul messaggio con l'esito. */
function wmwp_page_cache_answer( string $action ): void {
	$max_age = is_scalar( $_POST['max_age'] ?? 0 ) ? (int) ( $_POST['max_age'] ?? 0 ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- lo controlla wmwp_page_cache_action()
	$result  = wmwp_page_cache_action( $action, sanitize_text_field( wp_unslash( (string) ( $_POST['_wpnonce'] ?? '' ) ) ), $max_age ); // phpcs:ignore WordPress.Security.NonceVerification -- come sopra
	if ( null === $result ) {
		wp_die( esc_html__( 'You are not allowed to manage the page cache.', 'wp-package' ), '', [ 'response' => 403 ] );
	}
	set_transient( 'wmwp_page_cache_notice_' . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS );
	wp_safe_redirect( admin_url( 'options-general.php?page=wp-package#wmwp-page-cache-result' ) );
	exit;
}
add_action( 'admin_post_wmwp_page_cache_switch', fn() => wmwp_page_cache_answer( 'on' === ( $_POST['turn'] ?? '' ) ? 'on' : 'off' ) ); // phpcs:ignore WordPress.Security.NonceVerification -- come sopra
add_action( 'admin_post_wmwp_page_cache_clear', fn() => wmwp_page_cache_answer( 'clear' ) );
add_action( 'admin_post_wmwp_page_cache_duration', fn() => wmwp_page_cache_answer( 'duration' ) );

/**
 * Messaggio con l'esito. Riceve il punto di partenza della tastiera e dello screen reader, perché l'indirizzo dopo un pulsante
 * finisce qui.
 *
 * @param array{status: string, message: string} $result
 */
function wmwp_page_cache_notice_html( array $result ): string {
	$failed = 'ok' !== $result['status'];
	return sprintf(
		'<div id="wmwp-page-cache-result" class="notice inline %1$s" role="%2$s" tabindex="-1"><p>%3$s</p></div>',
		$failed ? 'notice-error' : 'notice-success',
		$failed ? 'alert' : 'status',
		esc_html( $result['message'] )
	);
}

/** Riquadro «Cache delle pagine» della pagina delle impostazioni, dopo il suo form: interruttore, pulsante e stato. */
function wmwp_page_cache_panel_html(): string {
	if ( ! current_user_can( 'manage_options' ) ) {
		return '';
	}
	$enabled = wmwp_page_cache_is_enabled();
	$reasons = wmwp_page_cache_blockers();
	$key     = 'wmwp_page_cache_notice_' . get_current_user_id();
	$notice  = get_transient( $key );
	$html    = '<h2 id="wmwp-page-cache">' . esc_html__( 'Page cache', 'wp-package' ) . '</h2>';
	if ( is_array( $notice ) ) {
		delete_transient( $key );
		$html .= wmwp_page_cache_notice_html( $notice );
	}
	$html .= '<p>' . esc_html__( 'The first visit computes a page and saves it; the next ones receive the saved page, much faster. When something changes on the site or in the shard, the page is computed again. Logged-in users always see the page computed at that moment.', 'wp-package' ) . '</p>';
	$state = $enabled ? __( 'On', 'wp-package' ) : __( 'Off', 'wp-package' );
	if ( $enabled && $reasons ) {
		$state = __( 'On, but it is not working:', 'wp-package' );
	} elseif ( $reasons ) {
		$state = __( 'Off. It cannot be turned on:', 'wp-package' );
	}
	$state = '<strong>' . esc_html( $state ) . '</strong>';
	if ( $reasons ) {
		$state .= '<ul class="ul-disc"><li>' . implode( '</li><li>', array_map( 'esc_html', $reasons ) ) . '</li></ul>';
	} elseif ( wmwp_page_cache_is_stopped() ) {
		/* translators: %s: path of a file */
		$state .= '<p>' . sprintf( esc_html__( 'Stopped from the server: it starts again when this file is deleted: %s', 'wp-package' ), '<code>' . esc_html( str_replace( ABSPATH, '', wmwp_page_cache_dir() ) . '/off' ) . '</code>' ) . '</p>';
	}
	$rows     = [ __( 'State', 'wp-package' ) => $state ];
	$duration = __( 'Maximum duration', 'wp-package' );
	if ( $enabled || ! $reasons ) {
		$rows[ $duration ] = wmwp_page_cache_duration_html();
	}
	if ( $enabled && ! $reasons ) {
		$status = wmwp_page_cache_status();
		/* translators: 1: date of the last successful check, 2: date of the last failed check */
		$checks = __( 'Last successful: %1$s. Last failed: %2$s.', 'wp-package' );
		/* translators: %s: date */
		$changes = __( 'Last change found: %s.', 'wp-package' );
		// Una modifica trovata da un controllo fa ricalcolare le pagine senza essere uno svuotamento
		$check_text = function ( string $name ) use ( $status, $checks, $changes ): string {
			$text = sprintf( $checks, wmwp_data_format_time( $status[ $name . '_ok' ] ), wmwp_data_format_time( $status[ $name . '_failed' ] ) );
			return esc_html( 'shard' === $name ? $text : $text . ' ' . sprintf( $changes, wmwp_data_format_time( $status[ $name . '_changed' ] ) ) );
		};
		$cleared = wmwp_data_format_time( $status['cleared_at'] );
		if ( '' !== $status['cleared_why'] ) {
			$cleared .= ', ' . wmwp_page_cache_why_label( $status['cleared_why'] );
		}
		/* translators: %s: number of times */
		$cleared .= '. ' . sprintf( _n( 'Today: %s time.', 'Today: %s times.', $status['clears_today'], 'wp-package' ), number_format_i18n( $status['clears_today'] ) );
		$rows    += [
			__( 'Saved pages', 'wp-package' )           => esc_html( number_format_i18n( $status['pages'] ) ),
			__( 'Disk space', 'wp-package' )            => esc_html( (string) size_format( $status['bytes'], $status['bytes'] >= MB_IN_BYTES ? 1 : 0 ) ),
			__( 'Last cleared', 'wp-package' )          => esc_html( $cleared ) . wmwp_page_cache_history_html(),
			__( 'Times cleared in the last hour', 'wp-package' ) => wmwp_page_cache_hour_html(),
			__( 'Checks of the shard', 'wp-package' )   => $check_text( 'shard' ),
			__( 'Checks of the database', 'wp-package' ) => $check_text( 'db' ),
			__( 'Checks of the site files', 'wp-package' ) => $check_text( 'code' ),
		];
	}
	$html .= '<table class="form-table">';
	foreach ( $rows as $label => $value ) {
		// Il titolo della riga con la tendina è la sua etichetta
		$title = $label === $duration ? '<label for="wmwp-page-cache-max-age">' . esc_html( $label ) . '</label>' : esc_html( $label );
		$html .= '<tr><th scope="row">' . $title . '</th><td>' . $value . '</td></tr>';
	}
	$html .= '</table>';
	if ( $enabled || ! $reasons ) {
		$html .= wmwp_page_cache_button_html( 'wmwp_page_cache_switch', $enabled ? __( 'Turn off the page cache', 'wp-package' ) : __( 'Turn on the page cache', 'wp-package' ), [ 'turn' => $enabled ? 'off' : 'on' ] );
	}
	if ( $enabled && ! $reasons ) {
		$html .= wmwp_page_cache_button_html( 'wmwp_page_cache_clear', __( 'Clear the cache', 'wp-package' ), [] );
	}
	return $html;
}

/** La scelta della durata massima di una copia, con il suo form. L'etichetta è il titolo della riga. */
function wmwp_page_cache_duration_html(): string {
	$action = 'wmwp_page_cache_duration';
	$html   = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	$html  .= str_replace( ' id="_wpnonce"', '', wp_nonce_field( $action, '_wpnonce', false, false ) );
	$html  .= '<select name="max_age" id="wmwp-page-cache-max-age" aria-describedby="wmwp-page-cache-max-age-help">';
	foreach ( WMWP_PAGE_CACHE_MAX_AGES as $seconds ) {
		$html .= '<option value="' . esc_attr( (string) $seconds ) . '"' . selected( wmwp_page_cache_chosen_max_age(), $seconds, false ) . '>' . esc_html( wmwp_data_interval_label( $seconds ) ) . '</option>';
	}
	$html .= '</select> <button type="submit" class="button">' . esc_html__( 'Save the duration', 'wp-package' ) . '</button></form>';
	return $html . '<p class="description" id="wmwp-page-cache-max-age-help">' . esc_html__( 'Even if nothing has changed, a saved page is computed again after this time, and always after midnight. Changes show up sooner, without waiting for it.', 'wp-package' ) . '</p>';
}

/** Un pulsante del riquadro, con il suo form. */
function wmwp_page_cache_button_html( string $action, string $label, array $fields ): string {
	$html = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 8px 8px 0"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
	foreach ( $fields as $name => $value ) {
		$html .= '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
	}
	return $html . str_replace( ' id="_wpnonce"', '', wp_nonce_field( $action, '_wpnonce', false, false ) ) . '<button type="submit" class="button">' . esc_html( $label ) . '</button></form>';
}
