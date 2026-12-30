<?php
/**
 * Test (oc:9252): interruttore, configurazione e riquadro della cache delle pagine. Accenderla mette il drop-in, la cartella e la
 * configurazione, spegnerla li toglie; il file di un altro plugin non si tocca; le azioni sono solo per gli amministratori.
 * Si lancia con: wp eval-file tests/php/page-cache-panel.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Accende e spegne la cache vera del sito di prova, con richieste vere, e alla fine
 * la rimette com'era. Serve `WP_CACHE` in wp-config.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Solo nel container locale (oc:9128), come gli altri test
if ( '1' !== getenv( 'WMWP_LOCAL_TESTS' ) ) {
	echo "FAIL: test non lanciato, manca WMWP_LOCAL_TESTS=1: i test girano solo nel container locale\n";
	exit( 1 );
}
if ( ! defined( 'WP_CACHE' ) || ! WP_CACHE ) {
	echo "FAIL: test non lanciato, in wp-config.php manca define( 'WP_CACHE', true )\n";
	exit( 1 );
}

$failures = [];
$check    = function ( bool $ok, string $what ) use ( &$failures ) {
	if ( ! $ok ) {
		$failures[] = $what;
	}
};

foreach ( [ 'wmwp_page_cache_is_enabled', 'wmwp_page_cache_blockers', 'wmwp_page_cache_config', 'wmwp_page_cache_sync', 'wmwp_page_cache_facet_params', 'wmwp_page_cache_status', 'wmwp_page_cache_panel_html', 'wmwp_page_cache_action', 'wmwp_page_cache_prepare', 'wmwp_page_cache_prepare_each' ] as $function ) {
	if ( ! function_exists( $function ) ) {
		echo "FAIL: {$function} non esiste\n";
		exit( 1 );
	}
}

const OPTION = 'wmwp_page_cache_enabled';
$max_age     = get_option( 'wmwp_page_cache_max_age', null );
delete_option( 'wmwp_page_cache_max_age' );
$dropin      = WP_CONTENT_DIR . '/advanced-cache.php';
$dir         = WP_CONTENT_DIR . '/cache/wp-package-pages';
$enabled     = get_option( OPTION, null );
delete_option( OPTION );
clearstatcache();
$other   = is_file( $dropin ) ? file_get_contents( $dropin ) : null; // Di un altro plugin: il nostro se n'è andato con l'option
$user    = get_current_user_id();
$created = [];
$restore = function () use ( $dropin, $dir, $enabled, $max_age, $other, $user, &$created ) {
	null === $max_age ? delete_option( 'wmwp_page_cache_max_age' ) : update_option( 'wmwp_page_cache_max_age', $max_age );
	wp_set_current_user( $user );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	array_map( 'wp_delete_user', $created );
	if ( is_file( $dir . '/off' ) ) {
		unlink( $dir . '/off' );
	}
	delete_option( OPTION );
	if ( is_file( $dropin ) ) {
		unlink( $dropin );
	}
	if ( null !== $other ) {
		file_put_contents( $dropin, $other );
	}
	if ( null !== $enabled ) {
		add_option( OPTION, $enabled );
	}
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore ) {
		$restore();
		echo 'FAIL: interrotto, ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);
if ( null !== $other ) {
	unlink( $dropin );
}

// Una richiesta vera al sito: stato della cache nella risposta
$get  = function ( string $path = '/', string $proto = '' ): string {
	exec( 'curl -s -o /dev/null -D - -H ' . escapeshellarg( 'X-Forwarded-Proto:' . $proto ) . ' -H ' . escapeshellarg( 'Host: ' . wp_parse_url( home_url(), PHP_URL_HOST ) . ( wp_parse_url( home_url(), PHP_URL_PORT ) ? ':' . wp_parse_url( home_url(), PHP_URL_PORT ) : '' ) ) . ' ' . escapeshellarg( 'http://127.0.0.1' . $path ), $lines );
	preg_match_all( '/^x-wmwp-cache(?:-saved)?:\s*(.+?)\s*$/im', implode( "\n", $lines ), $match );
	return $match[1] ? implode( ', ', $match[1] ) : 'none';
};
$conf = fn(): array => (array) json_decode( (string) @file_get_contents( $dir . '/conf.json' ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
$gen  = fn(): string => (string) @file_get_contents( $dir . '/gen' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

// A plugin nuovo è spenta e non c'è niente
$check( ! wmwp_page_cache_is_enabled(), 'nasce spenta' );
$check( ! is_file( $dropin ) && ! is_dir( $dir ), 'da spenta non c\'è niente' );
$check( 'none' === $get(), 'da spenta le risposte sono quelle di prima' );
$check( [] === wmwp_page_cache_blockers(), 'si può accendere: ' . implode( ' ', wmwp_page_cache_blockers() ) );

// Accesa con un comando qualunque sull'option
update_option( OPTION, '1' );
clearstatcache();
$check( wmwp_page_cache_is_enabled() && is_file( $dropin ), 'accesa: c\'è il drop-in' );
$check( str_replace( '%SLUG%', dirname( plugin_basename( WMWP_PATH . 'index.php' ) ), file_get_contents( WMWP_PATH . 'includes/page-cache-dropin.php' ) ) === file_get_contents( $dropin ), 'drop-in uguale al modello' );
$check( '' !== $gen() && is_file( $dir . '/.htaccess' ) && is_file( $dir . '/index.html' ), 'cartella delle copie, non leggibile dal web' );
$check( fileowner( WP_CONTENT_DIR ) === fileowner( $dropin ) && fileowner( WP_CONTENT_DIR ) === fileowner( $dir ) && fileowner( WP_CONTENT_DIR ) === fileowner( $dir . '/conf.json' ), 'file del proprietario di wp-content anche se accende root' );
$check( false !== wp_next_scheduled( 'wmwp_page_cache_sweep' ), 'pulizia programmata' );
$check( 3600 === (int) ( wp_load_alloptions( true )['wmwp_page_cache_max_age'] ?? 0 ), 'la durata si carica insieme alle altre impostazioni: nessuna query in più a ogni pagina' );
$check( 1 === wmwp_page_cache_status()['clears_hour'], 'accesa una volta sola: ' . wmwp_page_cache_status()['clears_hour'] );
$check( false !== wp_next_scheduled( 'wmwp_page_cache_prepare' ), 'appena accesa si preparano le pagine principali' );
$made = $conf();
$check( [ LOGGED_IN_COOKIE, AUTH_COOKIE, SECURE_AUTH_COOKIE ] === ( $made['cookies'] ?? [] ), 'nomi dei cookie di accesso' );
$check( [] === array_diff( [ 'q', 'tab', 'pg', 'view' ], $made['text'] ?? [] ), 'parametri di testo: ' . wp_json_encode( $made['text'] ?? null ) );
$check( in_array( 'layer', $made['list'] ?? [], true ), 'parametri a elenco: ' . wp_json_encode( $made['list'] ?? null ) );
$check( [] === array_intersect( $made['list'] ?? [], $made['text'] ?? [] ), 'un parametro sta in un elenco solo' );
$check( in_array( 'posts', $made['tables'] ?? [], true ) && ! in_array( 'zz', $made['tables'] ?? [], true ), 'tabelle che esistono' );
$check( in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array_map( fn( $host ) => strtok( $host, ':' ), $made['hosts'] ?? [] ), true ), 'host del sito' );
$get();
$visits = [ $get(), wp_json_encode( [ wmwp_page_cache_status()['cleared_why'], md5( (string) wp_json_encode( [ $conf()['list'], $conf()['text'] ] ) ), md5( (string) wp_json_encode( [ $made['list'], $made['text'] ] ) ), $conf()['made'] ] ) ];
$check( 'hit' === $visits[0], 'la seconda visita arriva dalla copia: ' . wp_json_encode( $visits ) );

// Date ed esiti che i giri di aggiornamento riscrivono anche con dati uguali: non svuotano, nemmeno se una pagina li legge
$service = [ WMWP_DETAIL_REBUILT_AT, WMWP_DATA_TRACKS_AT_OPTION, WMWP_DATA_TRACKS_RESULT_OPTION, WMWP_DETAIL_REJECTS_OPTION, WMWP_DETAIL_LEGACY_FAILED_OPTION, WMWP_DETAIL_PATHS_FAILED_OPTION, WMWP_TRACKS_COUNTS_OPTION ];
wmwp_page_cache_read_options( $service );
foreach ( $service as $name ) {
	$old    = get_option( $name, null );
	$before = $gen();
	update_option( $name, is_array( $old ) ? [ 'accepted_at' => 1 ] + $old : 1, false );
	$check( $before === $gen(), 'riscritta da un giro senza novità: ' . $name );
	null === $old ? delete_option( $name ) : update_option( $name, $old, false );
}
// I conteggi hanno dentro una data: per chi li legge conta la copia delle tracce, da cui nascono
unset( $GLOBALS['wmwp_page_cache']['options_read'][ WMWP_TRACKS_COPY_OPTION ] );
wmwp_tracks_counts();
$check( isset( $GLOBALS['wmwp_page_cache']['options_read'][ WMWP_TRACKS_COPY_OPTION ] ), 'chi legge i conteggi dipende dalla copia delle tracce' );

// Riquadro da accesa
$admin = wp_insert_user( [ 'user_login' => 'wmwp-test-admin', 'user_pass' => wp_generate_password(), 'role' => 'administrator' ] );
$staff = wp_insert_user( [ 'user_login' => 'wmwp-test-editor', 'user_pass' => wp_generate_password(), 'role' => 'editor' ] );
if ( is_wp_error( $admin ) || is_wp_error( $staff ) ) {
	throw new RuntimeException( 'utenti di prova non creati' );
}
$created = [ $admin, $staff ];
sleep( 1 );
$get();
$get();
$status = wmwp_page_cache_status();
$check( $status['pages'] >= 1 && $status['bytes'] > 100, 'pagine e spazio: ' . wp_json_encode( $status ) );
$check( $status['cleared_at'] > time() - 100 && $status['clears_today'] >= 1 && '' !== $status['cleared_why'], 'ultimo svuotamento: ' . wp_json_encode( $status ) );
$check( $status['code_ok'] > time() - 100, 'ultimo controllo dei file: ' . wp_json_encode( $status ) );
$check( $status['db_ok'] > time() - 100, 'ultimo controllo del database: ' . wp_json_encode( $status ) );
wmwp_page_cache_state( 'https://shard.test/a.json', [ 'tried' => time(), 'ok' => 1000, 'failed' => time() - 5, 'print' => 'x' ] );
$status = wmwp_page_cache_status();
$check( $status['shard_failed'] >= time() - 10 && ( null === $status['db_failed'] || $status['db_failed'] < time() - 10 ), 'controllo fallito dello shard, non del database: ' . wp_json_encode( $status ) );

// Una modifica trovata dai controlli non è uno svuotamento: il riquadro la mostra a parte
wmwp_page_cache_state( 'database', [ 'changed' => 1000 ] + (array) wmwp_page_cache_state( 'database' ) );
wmwp_page_cache_state( 'code', [ 'changed' => 2000 ] + (array) wmwp_page_cache_state( 'code' ) );
$status = wmwp_page_cache_status();
$check( 1000 === ( $status['db_changed'] ?? 0 ) && 2000 === ( $status['code_changed'] ?? 0 ), 'ultima modifica trovata nel database e nei file: ' . wp_json_encode( $status ) );
wp_set_current_user( $admin );
$html = wmwp_page_cache_panel_html();
$check( false !== strpos( $html, esc_html( sprintf( __( 'Last change found: %s.', 'wp-package' ), wmwp_data_format_time( 1000 ) ) ) ) && false !== strpos( $html, esc_html( sprintf( __( 'Last change found: %s.', 'wp-package' ), wmwp_data_format_time( 2000 ) ) ) ), 'il riquadro dice quando' );
$check( 3 === substr_count( $html, esc_html( strtok( __( 'Last successful: %1$s. Last failed: %2$s.', 'wp-package' ), '%' ) ) ), 'il riquadro mostra i tre controlli: shard, database, file' );
$check( false !== strpos( $html, 'id="wmwp-page-cache"' ) && false !== strpos( $html, 'wmwp_page_cache_switch' ) && false !== strpos( $html, 'wmwp_page_cache_clear' ), 'riquadro con interruttore e pulsante' );
$check( substr_count( $html, '<td' ) === substr_count( $html, '<th scope="row"' ) && substr_count( $html, '<td' ) >= 5, 'ogni valore ha la sua etichetta' );
$check( substr_count( $html, '<form' ) === substr_count( $html, 'name="_wpnonce"' ), 'ogni modulo ha il suo nonce' );
// Storico degli svuotamenti: quanti nell'ultima ora e per quale motivo, poi gli ultimi uno per uno
$history = (string) file_get_contents( $dir . '/cleared.json' );
$recent  = array_merge( array_fill( 0, 12, [ time() - 60, 'options <b>contatore</b>' ] ), [ [ time() - 120, 'posts' ] ], array_fill( 0, 30, [ time() - 2 * HOUR_IN_SECONDS, 'term_taxonomy' ] ) );
file_put_contents( $dir . '/cleared.json', wp_json_encode( [ 'at' => time() - 60, 'why' => 'options <b>contatore</b>', 'day' => wmwp_page_cache_day(), 'today' => 43, 'recent' => $recent ] ) );
$check( 13 === ( wmwp_page_cache_status()['clears_hour'] ?? 0 ), 'svuotamenti dell\'ultima ora: ' . wp_json_encode( wmwp_page_cache_status() ) );
$html = wmwp_page_cache_panel_html();
$check( 1 === preg_match( '#<th scope="row">[^<]+</th><td>13[^<]*<ul class="ul-disc"><li>12 × [^<]*\(options &lt;b&gt;contatore&lt;/b&gt;\)</li><li>1 × [^<]*\(posts\)</li></ul>#u', $html ), 'riquadro: ultima ora con i motivi, dal più frequente' );
$check( 1 === preg_match( '#<details><summary>[^<]*20[^<]*</summary><ol>(.*?)</ol></details>#s', $html, $list ) && 20 === substr_count( $list[1] ?? '', '<li>' ), 'riquadro: gli ultimi 20, chiusi finché non si aprono' );
$check( 13 === preg_match_all( '#\((?:options|posts)#', $list[1] ?? '' ) && 7 === substr_count( $list[1] ?? '', 'term_taxonomy' ), 'riquadro: dal più recente' );
$check( false === strpos( $html, '<b>contatore' ), 'il motivo non porta HTML nel pannello' );
file_put_contents( $dir . '/cleared.json', wp_json_encode( [ 'at' => time() - 7200, 'why' => 'posts', 'recent' => [ [ time() - 7200, 'posts' ] ] ] ) );
$html = wmwp_page_cache_panel_html();
$check( '' !== $html && 0 === wmwp_page_cache_status()['clears_hour'] && false === strpos( $html, ' × ' ) && false === strpos( $html, '<details>' ), 'uno solo, e non nell\'ultima ora: niente da elencare' );
file_put_contents( $dir . '/cleared.json', $history );

wp_set_current_user( $staff );
$check( '' === wmwp_page_cache_panel_html(), 'a un redattore il riquadro non si vede' );

// Azioni: solo amministratori e con il nonce giusto
$nonce = wp_create_nonce( 'wmwp_page_cache_clear' );
$check( null === wmwp_page_cache_action( 'clear', $nonce ), 'un redattore non svuota' );
wp_set_current_user( $admin );
$check( null === wmwp_page_cache_action( 'clear', 'zzz' ), 'senza nonce non si svuota' );
$check( null === wmwp_page_cache_action( 'off', wp_create_nonce( 'wmwp_page_cache_clear' ) ), 'il nonce di un pulsante non vale per l\'altro' );
$before = $gen();
$result = wmwp_page_cache_action( 'clear', wp_create_nonce( 'wmwp_page_cache_clear' ) );
$check( 'ok' === ( $result['status'] ?? '' ) && $before !== $gen(), 'svuotata dal pulsante' );
$check( 'button' === wmwp_page_cache_status()['cleared_why'] && 0 === wmwp_page_cache_status()['pages'], 'motivo e pagine dopo il pulsante: ' . wp_json_encode( wmwp_page_cache_status() ) );
if ( function_exists( 'posix_seteuid' ) && 0 === posix_geteuid() ) {
	$owner = fileowner( $dir );
	array_map( fn( $file ) => chown( $file, 0 ), [ $dir, $dir . '/gen' ] );
	posix_seteuid( (int) posix_getpwnam( 'www-data' )['uid'] );
	$denied = wmwp_page_cache_action( 'clear', wp_create_nonce( 'wmwp_page_cache_clear' ) );
	posix_seteuid( 0 );
	array_map( fn( $file ) => chown( $file, $owner ), [ $dir, $dir . '/gen' ] );
	$check( 'error' === ( $denied['status'] ?? '' ), 'svuotamento non riuscito: ' . wp_json_encode( $denied ) );
}
$notice = wmwp_page_cache_notice_html( $result );
$check( false !== strpos( $notice, 'role="status"' ), 'l\'esito si annuncia' );
$check( false !== strpos( wmwp_page_cache_notice_html( [ 'status' => 'error', 'message' => 'x' ] ), 'role="alert"' ), 'un errore si annuncia subito' );

// Durata massima di una copia: si sceglie nel riquadro, vale da subito e non butta le copie che vanno ancora bene
$choice = function (): array {
	preg_match_all( '/<option value="(\d+)"([^>]*)>([^<]+)</', wmwp_page_cache_panel_html(), $match, PREG_SET_ORDER );
	return array_column( array_map( fn( $option ) => [ (int) $option[1], false !== strpos( $option[2], 'selected' ) ], $match ), 1, 0 );
};
$check( [ 3600 => true, 28800 => false, 86400 => false ] === $choice(), 'tre durate, di base un\'ora: ' . wp_json_encode( $choice() ) );
$check( 3600 === ( $conf()['max_age'] ?? 0 ) && 3600 === wmwp_page_cache_status()['max_age'], 'durata di base nella configurazione: ' . wp_json_encode( $conf()['max_age'] ?? null ) );
$check( 1 === preg_match( '/<label for="([^"]+)">.*<select name="max_age" id="\1" aria-describedby="([^"]+)">.*id="\2"/s', wmwp_page_cache_panel_html() ), 'la tendina ha etichetta e spiegazione' );
$duration = wp_create_nonce( 'wmwp_page_cache_duration' );
$before   = $gen();
$result   = wmwp_page_cache_action( 'duration', $duration, 28800 );
$check( 'ok' === ( $result['status'] ?? '' ) && [ 3600 => false, 28800 => true, 86400 => false ] === $choice(), 'scelte 8 ore: ' . wp_json_encode( $result ) );
$check( 28800 === ( $conf()['max_age'] ?? 0 ) && 28800 === wmwp_page_cache_status()['max_age'], 'vale da subito: ' . wp_json_encode( $conf()['max_age'] ?? null ) );
$check( $before === $gen(), 'cambiare la durata non svuota la cache' );
foreach ( [ 0, 60, 604800 ] as $wrong ) {
	$check( 'error' === ( wmwp_page_cache_action( 'duration', $duration, $wrong )['status'] ?? '' ) && 28800 === $conf()['max_age'], 'durata non prevista rifiutata: ' . $wrong );
}
$refuse = fn( $value, $old ) => $old; // Il database non accetta la scrittura
add_filter( 'pre_update_option_wmwp_page_cache_max_age', $refuse, 10, 2 );
$check( 'error' === ( wmwp_page_cache_action( 'duration', $duration, 86400 )['status'] ?? '' ), 'durata non salvata: il riquadro lo dice' );
remove_filter( 'pre_update_option_wmwp_page_cache_max_age', $refuse );
$check( 'ok' === ( wmwp_page_cache_action( 'duration', $duration, 28800 )['status'] ?? '' ), 'la stessa durata di prima non è un errore' );
$check( null === wmwp_page_cache_action( 'duration', wp_create_nonce( 'wmwp_page_cache_clear' ), 3600 ), 'il nonce di un altro pulsante non vale' );
wp_set_current_user( $staff );
$check( null === wmwp_page_cache_action( 'duration', wp_create_nonce( 'wmwp_page_cache_duration' ), 3600 ), 'un redattore non cambia la durata' );
wp_set_current_user( $admin );
update_option( 'wmwp_page_cache_max_age', '12' ); // Scritto a mano, fuori dalle scelte
$check( 3600 === $conf()['max_age'] && [ 3600 => true, 28800 => false, 86400 => false ] === $choice(), 'valore non previsto: si torna a un\'ora' );
add_filter( 'wmwp_page_cache_config', $theme = fn( $config ) => [ 'max_age' => 5 ] + $config );
$check( 3600 === wmwp_page_cache_config()['max_age'], 'la durata la decide solo il pannello' );
remove_filter( 'wmwp_page_cache_config', $theme );
delete_option( 'wmwp_page_cache_max_age' );
$check( 3600 === $conf()['max_age'], 'tolta l\'impostazione: un\'ora' );

$post = function ( string $action ): string {
	return (string) exec( 'curl -s -o /dev/null -w "%{http_code}" -X POST -d max_age=28800 -d action=' . $action . ' -H ' . escapeshellarg( 'Host: ' . preg_replace( '#^https?://#', '', home_url() ) ) . ' http://127.0.0.1/wp-admin/admin-post.php' );
};
$post( 'none' ); // La prima richiesta al pannello può far riscrivere a un altro plugin i suoi dati, per esempio dopo un'attivazione
$before = $gen();
$codes  = array_map( $post, [ 'wmwp_page_cache_switch', 'wmwp_page_cache_clear', 'wmwp_page_cache_duration' ] );
wp_cache_flush(); // Le richieste girano altrove: conta il database
$check( $before === $gen() && wmwp_page_cache_is_enabled() && null === get_option( 'wmwp_page_cache_max_age', null ), 'chi non è collegato non fa niente: ' . implode( ' ', $codes ) );

// Le pagine principali si preparano da sole: un evento solo dopo uno svuotamento, e non più di una volta al minuto
$forget = function () { // Le richieste vere scrivono lo stesso elenco: quello in memoria può essere vecchio
	wp_cache_delete( 'cron', 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	clearstatcache();
};
$next   = function () use ( $forget ) {
	$forget();
	return wp_next_scheduled( 'wmwp_page_cache_prepare' );
};
$unplan = function () use ( $forget ) {
	$forget();
	wp_clear_scheduled_hook( 'wmwp_page_cache_prepare' );
};
$home = trailingslashit( (string) wp_parse_url( get_option( 'home' ), PHP_URL_PATH ) );
$check( in_array( $home, wmwp_page_cache_config()['prepare'], true ), 'di base la home: ' . wp_json_encode( wmwp_page_cache_config()['prepare'] ) );
$unplan();
@unlink( $dir . '/prepared' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
wmwp_page_cache_clear( 'button' );
wmwp_page_cache_settle();
$first = $next();
$check( $first > time() && $first <= time() + 6, 'dopo uno svuotamento si prepara tra pochi secondi: ' . wp_json_encode( $first ? $first - time() : $first ) );
wmwp_page_cache_clear( 'button' );
wmwp_page_cache_settle();
$check( $first === $next(), 'due svuotamenti vicini, un evento solo' );
$unplan();
wmwp_page_cache_settle();
$check( false === $next(), 'una richiesta che non svuota non prepara niente' );
wmwp_page_cache_write( $dir . '/prepared', '' );
wmwp_page_cache_clear( 'button' );
wmwp_page_cache_settle();
$check( $next() >= time() + 55 && $next() <= time() + 61, 'preparate adesso: la prossima volta tra un minuto, ' . wp_json_encode( $next() ? $next() - time() : false ) );
$unplan();
$idle = function () { // Una preparazione partita da sola con una visita fa saltare quella della prova: si aspetta che finisca
	flock( wmwp_page_cache_lock( 'prepare' ), LOCK_EX );
};
$cron = function ( string $host = '', string $proto = '' ) use ( $forget, $unplan, $idle ) {
	$unplan();
	$idle();
	wp_schedule_single_event( 1, 'wmwp_page_cache_prepare' );
	delete_transient( 'doing_cron' );
	exec( 'curl -s -o /dev/null -m 60 -H ' . escapeshellarg( 'X-Forwarded-Proto:' . $proto ) . ' -H ' . escapeshellarg( 'Host: ' . ( $host ?: preg_replace( '#^https?://#', '', home_url() ) ) ) . ' http://127.0.0.1/wp-cron.php' );
	$forget();
};
$copies = function () use ( $dir ): array {
	$found = [];
	foreach ( glob( $dir . '/p/*/*' ) as $file ) {
		$meta = json_decode( (string) strtok( (string) file_get_contents( $file ), "\n" ), true );
		if ( ( $meta['gen'] ?? '' ) === file_get_contents( $dir . '/gen' ) ) {
			$found[ $meta['uri'] ] = $meta['saved_at'];
		}
	}
	return $found;
};
$idle();
wmwp_page_cache_clear( 'button' );
$check( ! isset( $copies()[ $home ] ), 'prima la home non è pronta' );
$cron( 'altro.test' );
$check( ! isset( $copies()[ $home ] ), 'WP-Cron chiamato con un altro host: la copia non servirebbe a nessuno' );
$cron();
$made_at = $copies();
$check( isset( $made_at[ $home ] ), 'WP-Cron prepara la home: ' . wp_json_encode( $made_at ) );
$check( 'hit' === $get( $home ), 'e la prima visita la trova pronta' );
$check( filemtime( $dir . '/prepared' ) > time() - 60, 'e ricorda quando' );
$cron( '', 'HTTPS' );
$check( 'hit' === $get( $home, 'HTTPS' ), 'un proxy che scrive HTTPS in maiuscolo: stessa copia per chi prepara e per chi visita' );
sleep( 1 );
$cron();
$check( ( $copies()[ $home ] ?? 0 ) === $made_at[ $home ], 'una pagina ancora valida non si rifà' );
$whole = file_get_contents( $dir . '/conf.json' );
$named = [ 'text' => array_merge( $conf()['text'], [ 'wmwp-test-text' ] ), 'prepare' => [ $home . '?wmwp-test-text=due parole' ] ]; // phpcs:ignore WordPress.Arrays
wmwp_page_cache_write( $dir . '/conf.json', (string) wp_json_encode( $named + $conf() ) );
$cron();
$check( isset( $copies()[ $home . '?wmwp-test-text=due%20parole' ] ), 'una pagina da preparare si chiede con l\'indirizzo ripulito: ' . wp_json_encode( $copies() ) );
wmwp_page_cache_write( $dir . '/conf.json', $whole );
$asked = [];
$start = microtime( true );
$count = wmwp_page_cache_prepare_each( [ '/a/', '/b/', '/c/' ], function ( string $path ) use ( &$asked ) {
	$asked[] = $path;
	return '/a/' === $path ? 0.0 : 0.1;
} );
$check( [ '/a/', '/b/', '/c/' ] === $asked && 2 === $count && microtime( true ) - $start >= 0.5, 'una alla volta, con una pausa dopo ogni calcolo: ' . $count . ' in ' . round( microtime( true ) - $start, 2 ) . ' s' );
foreach ( [ 'lento' => 6.0, 'che non risponde' => null ] as $what => $took ) { // phpcs:ignore WordPress.Arrays
	$asked = 0;
	wmwp_page_cache_prepare_each( [ '/a/', '/b/' ], function () use ( &$asked, $took ) {
		++$asked;
		return $took;
	} );
	$check( 1 === $asked, "server {$what}: ci si ferma" );
}

// Filtri del tema: entrano nella configurazione dopo uno svuotamento o un rilascio
$theme = function ( array $conf ): array {
	$conf['list'][]   = 'wmwp-test-list';
	$conf['text'][]   = 'wmwp-test-text';
	$conf['text'][]   = 'layer';
	$conf['ignore'][] = 'wmwp-test-old';
	$conf['prepare']  = array_merge( [ '/x/', '/x/', 'x', '', [ '/y/' ], 'https://site.test/y/' ], array_map( fn( $i ) => "/n{$i}/", range( 1, 20 ) ) );
	$conf['ignore_on'] = [ 'wmwp-test-page' => [ '/x/', '', '/x', '/', 'https://site.test/y/' ], 'wmwp-test-none' => [ '/' ] ]; // phpcs:ignore WordPress.Arrays
	return $conf;
};
add_filter( 'wmwp_page_cache_config', $theme );
wmwp_page_cache_sync();
$check( ! in_array( 'wmwp-test-list', $conf()['list'], true ) || $made['made'] !== $conf()['made'], 'configurazione rifatta solo quando serve' );
wmwp_page_cache_clear( 'test' );
wmwp_page_cache_sync();
$made = $conf();
$check( in_array( 'wmwp-test-list', $made['list'], true ) && in_array( 'wmwp-test-text', $made['text'], true ) && in_array( 'wmwp-test-old', $made['ignore'], true ), 'parametri del tema: ' . wp_json_encode( [ $made['list'], $made['text'], $made['ignore'] ] ) );
$check( 10 === count( $made['prepare'] ) && [ '/x/', '/n1/' ] === array_slice( $made['prepare'], 0, 2 ), 'pagine da preparare, dieci al massimo: ' . wp_json_encode( $made['prepare'] ) );
$check( [ 'wmwp-test-page' => [ '/x/' ] ] === $made['ignore_on'], 'parametri tolti da una pagina sola: ' . wp_json_encode( $made['ignore_on'] ) );
$check( in_array( 'layer', $made['text'], true ) && ! in_array( 'layer', $made['list'], true ), 'un parametro in due elenchi resta fra i testi, senza riordinarlo' );
$check( [ 'list' => [ 'type' ], 'text' => [ 'km' ] ] === wmwp_page_cache_facet_params( [ [ 'key' => 'type', 'type' => 'terms' ], [ 'key' => 'km', 'type' => 'slider' ], [ 'label' => 'x' ], 'x' ] ), 'i cursori sono testi' );
$check( [ 'list' => [ 'area', 'itinerary' ], 'text' => [] ] === wmwp_page_cache_facet_params( [ [ 'key' => 'area', 'param' => 'itinerary', 'type' => 'list' ] ] ), 'il nome nell\'indirizzo può essere un altro' );
add_filter( 'wmwp_page_cache_config', '__return_null', 99 );
$check( in_array( 'layer', array_merge( wmwp_page_cache_config()['list'], wmwp_page_cache_config()['text'] ), true ), 'un filtro sbagliato non lascia la cache senza configurazione' );
remove_filter( 'wmwp_page_cache_config', '__return_null', 99 );
remove_filter( 'wmwp_page_cache_config', $theme ); // Le richieste vere non ce l'hanno

// Drop-in tolto o cambiato da qualcuno: torna da solo
file_put_contents( $dropin, file_get_contents( $dropin ) . "\n// modificato" );
wmwp_page_cache_sync();
$check( false === strpos( file_get_contents( $dropin ), 'modificato' ), 'drop-in modificato: rimesso com\'era' );
unlink( $dropin );
wmwp_page_cache_sync();
$check( is_file( $dropin ), 'drop-in tolto: rimesso' );

// Scritture da WP-CLI, che non carica il drop-in
exec( 'wp --allow-root eval ' . escapeshellarg( 'echo (int) isset( $GLOBALS["wmwp_page_cache"] );' ) . ' 2>/dev/null', $watched );
$check( '1' === end( $watched ), 'reti attive anche da WP-CLI' );
$before = $gen();
exec( 'wp --allow-root option update blogdescription ' . escapeshellarg( (string) get_option( 'blogdescription' ) . ' ' ) . ' 2>/dev/null' );
exec( 'wp --allow-root option update blogdescription ' . escapeshellarg( (string) get_option( 'blogdescription' ) ) . ' 2>/dev/null' );
$check( $before !== $gen(), 'una modifica da WP-CLI svuota' );

// Spenta dal server con un file: vince sull'interruttore
touch( $dir . '/off' );
$check( 'none' === $get(), 'con il file «off» le risposte sono quelle di prima' );
$check( wmwp_page_cache_is_enabled() && wmwp_page_cache_is_stopped(), 'l\'interruttore resta acceso, ma è ferma' );
$check( false !== strpos( wmwp_page_cache_panel_html(), 'off</code>' ), 'il riquadro dice che l\'ha fermata il server' );
$unplan();
wmwp_page_cache_clear( 'button' );
wmwp_page_cache_settle();
$check( false === $next(), 'ferma dal server: non si programma la preparazione' );
@unlink( $dir . '/prepared' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
$cron();
$check( ! is_file( $dir . '/prepared' ), 'ferma dal server: WP-Cron non calcola niente' );
$result = wmwp_page_cache_action( 'off', wp_create_nonce( 'wmwp_page_cache_switch' ) );
clearstatcache();
$check( 'ok' === ( $result['status'] ?? '' ) && is_file( $dir . '/off' ) && ! is_file( $dir . '/gen' ), 'spegnendola il file del server resta' );
$result = wmwp_page_cache_action( 'on', wp_create_nonce( 'wmwp_page_cache_switch' ) );
wmwp_page_cache_sync();
clearstatcache();
$check( 'ok' === ( $result['status'] ?? '' ) && is_file( $dropin ), 'riaccesa con il file del server: ' . wp_json_encode( $result ) );
$check( ! is_file( $dir . '/gen' ) && ! is_file( $dir . '/conf.json' ), 'ma resta ferma: nessuna visita rifà l\'accensione' );
unlink( $dir . '/off' );
wmwp_page_cache_sync();
clearstatcache();
$check( is_file( $dir . '/gen' ) && is_file( $dir . '/conf.json' ), 'tolto il file del server riparte da sola' );
wmwp_page_cache_action( 'off', wp_create_nonce( 'wmwp_page_cache_switch' ) );
clearstatcache();

// Riaccesa e spenta dal pannello
$result = wmwp_page_cache_action( 'on', wp_create_nonce( 'wmwp_page_cache_switch' ) );
$check( 'ok' === ( $result['status'] ?? '' ) && wmwp_page_cache_is_enabled(), 'accesa dal pannello' );
$visits = [ $get(), $get() ];
$check( 'hit' === $visits[1], 'e serve le copie: ' . wp_json_encode( [ $visits, wmwp_page_cache_status() ] ) );
$result = wmwp_page_cache_action( 'off', wp_create_nonce( 'wmwp_page_cache_switch' ) );
clearstatcache();
$check( 'ok' === ( $result['status'] ?? '' ) && ! is_file( $dropin ) && ! is_dir( $dir ) && false === wp_next_scheduled( 'wmwp_page_cache_sweep' ) && false === $next(), 'spenta: spariscono drop-in, copie ed evento' );
$check( [] === glob( $dir . '*' ), 'nessuna cartella a metà: ' . implode( ' ', glob( $dir . '*' ) ) );
$check( 'none' === $get(), 'da spenta le risposte tornano quelle di prima' );
update_option( 'wmwp_test_after_off', time() );
delete_option( 'wmwp_test_after_off' );
wmwp_page_cache_settle();
$check( ! is_dir( $dir ), 'una scrittura dopo lo spegnimento non rifà la cartella' );
$check( false === strpos( wmwp_page_cache_panel_html(), 'wmwp_page_cache_clear' ), 'da spenta non c\'è niente da svuotare' );

// Il file di un altro plugin non si sovrascrive e non si cancella
file_put_contents( $dropin, "<?php // Un altro plugin\n" );
$result = wmwp_page_cache_action( 'on', wp_create_nonce( 'wmwp_page_cache_switch' ) );
$check( 'error' === ( $result['status'] ?? '' ) && false !== strpos( $result['message'], 'advanced-cache.php' ) && ! wmwp_page_cache_is_enabled(), 'non si accende e dice perché: ' . wp_json_encode( $result ) );
update_option( OPTION, '1' );
wmwp_page_cache_sync();
$check( "<?php // Un altro plugin\n" === file_get_contents( $dropin ), 'il file di un altro non si sovrascrive' );
$check( false !== strpos( wmwp_page_cache_panel_html(), 'advanced-cache.php' ), 'il riquadro dice il motivo' );
update_option( OPTION, '0' );
$check( "<?php // Un altro plugin\n" === file_get_contents( $dropin ), 'e non si cancella' );
unlink( $dropin );

// Comandi, da root
$cli = function ( string $command ): string {
	exec( 'wp --allow-root wmwp page-cache ' . $command . ' 2>&1', $lines, $code );
	return $code . ' ' . implode( "\n", $lines );
};
$check( 0 === strpos( $cli( 'on' ), '0 ' ) && is_file( $dropin ), 'comando on' );
$before = $gen();
wmwp_page_cache_sync(); // Una visita partita prima dell'accensione: in memoria ha ancora «spenta»
clearstatcache();
$check( is_file( $dropin ) && '' !== $before && $before === $gen(), 'accesa mentre una visita era in corso: resta accesa' );
wp_cache_delete( 'alloptions', 'options' );
wp_cache_delete( 'notoptions', 'options' );
$foreign = [];
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $item ) {
	if ( $item->getOwner() !== fileowner( WP_CONTENT_DIR ) ) {
		$foreign[] = $item->getPathname();
	}
}
$check( [] === $foreign, 'nessun file di root: ' . implode( ' ', $foreign ) );
$check( false !== strpos( $cli( 'status' ), 'cleared_why' ), 'comando status: ' . $cli( 'status' ) );
wmwp_page_cache_state( 'database', [ 'changed' => 1000 ] + (array) wmwp_page_cache_state( 'database' ) );
$check( 1 === preg_match( '/db_changed\s+1970-01-01 /', $cli( 'status' ) ), 'comando status: ogni data si legge come data' );
$before = $gen();
$check( 0 === strpos( $cli( 'clear' ), '0 ' ) && $before !== $gen(), 'comando clear' );

// Disattivazione: via tutto, ma l'interruttore resta per quando torna
$check( has_action( 'deactivate_' . plugin_basename( WMWP_PATH . 'index.php' ) ), 'azione di disattivazione' );
wmwp_page_cache_deactivate();
do_action( 'deactivated_plugin', plugin_basename( WMWP_PATH . 'index.php' ), false );
wmwp_page_cache_sync(); // Una visita già partita, che aveva ancora il plugin: WordPress lo toglie dall'elenco solo adesso
do_action( 'update_option_active_plugins', get_option( 'active_plugins' ), get_option( 'active_plugins' ), 'active_plugins' );
clearstatcache();
$check( ! is_file( $dropin ) && ! is_dir( $dir ) && false === wp_next_scheduled( 'wmwp_page_cache_sweep' ) && '1' === get_option( OPTION ), 'disattivato il plugin non resta niente' );
wmwp_page_cache_sync();
$check( is_file( $dropin ) && is_dir( $dir ), 'riattivato, riparte' );
// Spenta mentre il server la tiene ferma e una visita era in corso
touch( $dir . '/off' );
$cli( 'off' );
$check( wmwp_page_cache_is_enabled(), 'questa richiesta ha ancora «accesa» in memoria, da ferma' );
wmwp_page_cache_sync();
clearstatcache();
$check( ! is_file( $dropin ) && is_file( $dir . '/off' ), 'spenta da ferma: il file fuori dal plugin non torna' );
unlink( $dir . '/off' );
$cli( 'on' );
wp_cache_delete( 'alloptions', 'options' );
clearstatcache();
$check( wmwp_page_cache_is_enabled() && is_file( $dropin ) && is_file( $dir . '/conf.json' ), 'riaccesa da WP-CLI' );

$check( 0 === strpos( $cli( 'off' ), '0 ' ), 'comando off' );
clearstatcache();
$check( ! is_file( $dropin ) && ! is_dir( $dir ), 'comando off: via tutto' );
$check( wmwp_page_cache_is_enabled(), 'questa richiesta ha ancora «accesa» in memoria' );
wmwp_page_cache_sync();
clearstatcache();
$check( ! is_file( $dropin ) && ! is_dir( $dir ), 'spenta mentre una visita era in corso: i file non tornano' );

$restore();
if ( $failures ) {
	echo 'FAIL: ' . implode( "\nFAIL: ", $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
