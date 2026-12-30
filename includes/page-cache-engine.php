<?php
/**
 * Motore della cache delle pagine (oc:9252): dalla richiesta alla chiave, copie su file, controlli e pulizia. Lo carica
 * `wp-content/advanced-cache.php` prima che WordPress parta, quindi qui non si chiamano funzioni di WordPress. La parte che gira
 * con WordPress è in page-cache-watch.php (reti sugli hook) e page-cache.php (interruttore, riquadro, funzioni per il tema).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/page-cache-api.php';

// Parametri che aggiungono le campagne pubblicitarie: nessuna pagina li legge
const WMWP_PAGE_CACHE_CAMPAIGN_PARAMS = '/^(utm_\w+|fbclid|gclid|gbraid|wbraid|msclkid|mc_cid|mc_eid|igshid)$/';
// Cookie di chi è collegato, ha commentato o ha scritto la password di un contenuto
const WMWP_PAGE_CACHE_PERSONAL_COOKIES = '/^(wordpress_|wp-postpass|comment_author|wp-settings|PHPSESSID)/i';
// Oltre questa lunghezza un valore o un percorso non è di un link del sito
const WMWP_PAGE_CACHE_MAX_VALUE = 500;
const WMWP_PAGE_CACHE_MAX_PATH  = 300;

/**
 * Dalla richiesta alla chiave della copia. La chiave contiene tutto ciò con cui la pagina si calcola: protocollo, host, percorso
 * e i soli parametri dichiarati dal sito, con i valori delle liste in ordine e senza doppioni.
 *
 * @param array<string, mixed>  $server  Come $_SERVER.
 * @param array<string, mixed>  $cookies Come $_COOKIE.
 * @param array<string, mixed>  $conf    `list` e `text` (parametri letti), `ignore` (non più letti), `hosts`.
 * @return array{bypass: string}|array{key: string, uri: string, query: string, get: array<string, string>}
 */
function wmwp_page_cache_request( array $server, array $cookies, array $conf ): array {
	if ( ! in_array( $server['REQUEST_METHOD'] ?? '', [ 'GET', 'HEAD' ], true ) ) {
		return [ 'bypass' => 'method' ];
	}
	$host = strtolower( (string) ( $server['HTTP_HOST'] ?? '' ) );
	if ( ! in_array( $host, (array) ( $conf['hosts'] ?? [] ), true ) ) {
		return [ 'bypass' => 'host' ];
	}
	foreach ( array_keys( $cookies ) as $name ) {
		if ( preg_match( WMWP_PAGE_CACHE_PERSONAL_COOKIES, (string) $name ) || in_array( (string) $name, (array) ( $conf['cookies'] ?? [] ), true ) ) {
			return [ 'bypass' => 'logged-in' ];
		}
	}
	$parts = explode( '?', (string) ( $server['REQUEST_URI'] ?? '/' ), 2 );
	$path  = $parts[0];
	if ( strlen( $path ) > WMWP_PAGE_CACHE_MAX_PATH || preg_match( '#^[^/]|[^A-Za-z0-9/_.~-]|//|/\.|\.\.#', $path ) ) {
		return [ 'bypass' => 'path' ];
	}
	if ( preg_match( '#/wp-|^/robots\.|\.[a-z0-9]{2,5}$|/feed/?$|sitemap#i', $path ) ) {
		return [ 'bypass' => 'not-a-page' ];
	}
	$get = wmwp_page_cache_clean_params( $parts[1] ?? '', $conf, $path );
	if ( null === $get ) {
		return [ 'bypass' => 'parameter' ];
	}
	// La virgola resta leggibile, come nei link del sito
	$query = str_replace( '%2C', ',', http_build_query( $get, '', '&', PHP_QUERY_RFC3986 ) );
	$uri   = $path . ( '' === $query ? '' : '?' . $query );
	return [
		'key'   => hash( 'sha256', implode( "\n", [ wmwp_page_cache_params_print( $conf ), wmwp_page_cache_scheme( $server ), $host, $uri ] ) ),
		'uri'   => $uri,
		'query' => $query,
		'get'   => $get,
	];
}

/**
 * Parametri di un indirizzo, ripuliti e in ordine alfabetico; null se ce n'è uno che il sito non dichiara, un array o un valore
 * strano.
 *
 * @param array<string, mixed> $conf
 * @return array<string, string>|null
 */
function wmwp_page_cache_clean_params( string $query, array $conf, string $path = '' ): ?array {
	parse_str( $query, $params );
	$get    = [];
	$ignore = (array) ( $conf['ignore'] ?? [] );
	foreach ( (array) ( $conf['ignore_on'] ?? [] ) as $name => $starts ) {
		if ( array_filter( (array) $starts, fn( $start ): bool => 0 === strpos( $path . '/', (string) $start ) ) ) {
			$ignore[] = (string) $name;
		}
	}
	foreach ( $params as $name => $value ) {
		$name = (string) $name;
		if ( preg_match( WMWP_PAGE_CACHE_CAMPAIGN_PARAMS, $name ) || in_array( $name, $ignore, true ) ) {
			continue;
		}
		$is_list = in_array( $name, (array) ( $conf['list'] ?? [] ), true );
		if ( ! $is_list && ! in_array( $name, (array) ( $conf['text'] ?? [] ), true ) ) {
			return null;
		}
		if ( ! is_string( $value ) || strlen( $value ) > WMWP_PAGE_CACHE_MAX_VALUE || ! preg_match( '//u', $value ) || preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $value ) ) {
			return null;
		}
		if ( $is_list ) {
			$values = array_unique( array_filter( array_map( 'trim', explode( ',', $value ) ), 'strlen' ) );
			sort( $values, SORT_STRING );
			$value = implode( ',', $values );
		}
		$value = trim( $value );
		if ( '' !== $value ) {
			$get[ $name ] = $value;
		}
	}
	ksort( $get, SORT_STRING );
	return $get;
}

/** Impronta degli elenchi dei parametri: se cambiano, le copie di prima hanno un'altra chiave. */
function wmwp_page_cache_params_print( array $conf ): string {
	$lists = [];
	foreach ( [ 'list', 'text', 'ignore' ] as $name ) {
		$list = array_map( 'strval', (array) ( $conf[ $name ] ?? [] ) );
		sort( $list, SORT_STRING );
		$lists[] = $list;
	}
	$lists[] = (array) ( $conf['ignore_on'] ?? [] );
	return (string) json_encode( $lists );
}

/** Protocollo come lo vede WordPress (is_ssl()) e come lo dice il proxy: i due possono non essere d'accordo. */
function wmwp_page_cache_scheme( array $server ): string {
	$ssl = in_array( strtolower( (string) ( $server['HTTPS'] ?? '' ) ), [ 'on', '1' ], true ) || '443' === (string) ( $server['SERVER_PORT'] ?? '' );
	return ( $ssl ? 'https' : 'http' ) . ( 'https' === strtolower( (string) ( $server['HTTP_X_FORWARDED_PROTO'] ?? '' ) ) ? '+proxy' : '' );
}

/*
 * Copie su file. Ogni file si scrive a parte e poi si rinomina: chi legge trova quello di prima o quello nuovo, mai uno a metà.
 */

// Durata massima di una copia, anche se nessun controllo ha trovato differenze: se ne sfuggisse una, durerebbe al massimo questo tempo.
// È quella di base: nel pannello se ne può scegliere un'altra, fino al limite sotto
const WMWP_PAGE_CACHE_MAX_AGE = 3600;
const WMWP_PAGE_CACHE_MAX_AGE_LIMIT = 86400;
// Secondi fra due controlli della stessa cosa (file del sito, database, un dato dello shard)
const WMWP_PAGE_CACHE_CHECK = 60;
// Secondi prima di riprovare un controllo senza il quale le copie non si usano
const WMWP_PAGE_CACHE_CHECK_AGAIN = 5;
// File che possono cambiare una pagina, nelle cartelle del tema, del plugin e delle traduzioni
const WMWP_PAGE_CACHE_CODE_FILES = '/\.(php|css|js|json|mo|svg|html)$/';
const WMWP_PAGE_CACHE_CODE_SKIP  = [ '.git', 'node_modules', 'docs', 'tests' ];

/** Cartella delle copie. La costante la usano i test. */
function wmwp_page_cache_dir(): string {
	return defined( 'WMWP_PAGE_CACHE_DIR' ) ? WMWP_PAGE_CACHE_DIR : WP_CONTENT_DIR . '/cache/wp-package-pages';
}

/**
 * Configurazione scritta dal plugin (page-cache.php), riletta una volta per richiesta.
 *
 * @return array<string, mixed>
 */
function wmwp_page_cache_conf( bool $fresh = false ): array {
	static $conf = null;
	if ( null === $conf || $fresh ) {
		$conf = wmwp_page_cache_read_json( wmwp_page_cache_dir() . '/conf.json' );
	}
	return $conf;
}

/** @return array<mixed> Contenuto di un file JSON, vuoto se manca o è rovinato. */
function wmwp_page_cache_read_json( string $file ): array {
	$value = json_decode( (string) @file_get_contents( $file ), true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	return is_array( $value ) ? $value : [];
}

/** Un file creato da un comando di root passa al proprietario di wp-content, altrimenti il sito non lo potrebbe aggiornare. */
function wmwp_page_cache_give_back( string $path ): void {
	if ( function_exists( 'posix_geteuid' ) && 0 === posix_geteuid() ) {
		@chown( $path, (int) fileowner( WP_CONTENT_DIR ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		@chgrp( $path, (int) filegroup( WP_CONTENT_DIR ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	}
}

/**
 * Crea una cartella dentro quella delle copie. Quella delle copie la crea solo chi accende la cache: così una richiesta ancora in
 * corso quando si spegne non la rifà.
 */
function wmwp_page_cache_make_dir( string $dir ): bool {
	if ( is_dir( $dir ) ) {
		return true;
	}
	if ( strlen( $dir ) <= strlen( wmwp_page_cache_dir() ) || ! wmwp_page_cache_make_dir( dirname( $dir ) ) ) {
		return false;
	}
	if ( ! @mkdir( $dir, 0755 ) && ! is_dir( $dir ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		return false;
	}
	wmwp_page_cache_give_back( $dir );
	return true;
}

/** Scrive un file per intero o niente. */
function wmwp_page_cache_write( string $file, string $content ): bool {
	if ( ! wmwp_page_cache_make_dir( dirname( $file ) ) ) {
		return false;
	}
	$temporary = $file . '.' . bin2hex( random_bytes( 6 ) );
	// phpcs:disable WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	if ( strlen( $content ) === @file_put_contents( $temporary, $content ) ) {
		wmwp_page_cache_give_back( $temporary );
		if ( @rename( $temporary, $file ) ) {
			return true;
		}
	}
	@unlink( $temporary );
	// phpcs:enable
	return false;
}

/**
 * Apre un lucchetto. Se il file è di un altro utente e non si apre, si toglie e si rifà.
 *
 * @return resource|null Null se non si può aprire: in quel caso la copia non si usa.
 */
function wmwp_page_cache_lock( string $name ) {
	$file = wmwp_page_cache_dir() . '/lock/' . $name;
	wmwp_page_cache_make_dir( dirname( $file ) );
	// phpcs:disable WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	$is_new = ! file_exists( $file );
	$lock   = @fopen( $file, 'c' );
	if ( false === $lock ) {
		@unlink( $file );
		$is_new = true;
		$lock   = @fopen( $file, 'c' );
	}
	// phpcs:enable
	if ( false === $lock ) {
		return null;
	}
	if ( $is_new ) {
		wmwp_page_cache_give_back( $file );
	}
	return $lock;
}

/** Generazione delle copie: quelle fatte con un'altra non valgono. '' se non c'è: nessuna copia vale. */
function wmwp_page_cache_generation(): string {
	return (string) @file_get_contents( wmwp_page_cache_dir() . '/gen' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
}

/** Cambia la generazione. Se non si può scrivere si toglie: senza generazione nessuna copia vale. Falso se le copie valgono ancora. */
function wmwp_page_cache_renew(): bool {
	$file = wmwp_page_cache_dir() . '/gen';
	return wmwp_page_cache_write( $file, bin2hex( random_bytes( 8 ) ) ) || @unlink( $file ) || ! file_exists( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
}

// Svuotamenti dopo i quali non si mostra più nessuna copia di prima: chiesti da qualcuno, o dopo un tempo in cui nessuno seguiva le modifiche
const WMWP_PAGE_CACHE_HIDING = [ 'start', 'button', 'command' ];
// Quanti svuotamenti si ricordano
const WMWP_PAGE_CACHE_CLEARS_MAX = 100;

/** Segno che ogni copia porta con sé: quando cambia, le copie di prima non si mostrano più a nessuno. '' se non si è potuto scrivere. */
function wmwp_page_cache_hide_mark(): string {
	return (string) @file_get_contents( wmwp_page_cache_dir() . '/hide' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
}

/** Le copie di prima non si mostrano più, nemmeno mentre si calcolano quelle nuove. */
function wmwp_page_cache_hide(): void {
	$file = wmwp_page_cache_dir() . '/hide';
	wmwp_page_cache_write( $file, bin2hex( random_bytes( 8 ) ) ) || @unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
}

/** Svuota la cache e ricorda quando e perché, con gli svuotamenti di prima, per il riquadro del pannello. Falso se non ci riesce. */
function wmwp_page_cache_clear( string $why ): bool {
	if ( in_array( $why, WMWP_PAGE_CACHE_HIDING, true ) ) {
		wmwp_page_cache_hide();
	}
	if ( isset( $GLOBALS['wmwp_page_cache'] ) ) {
		$GLOBALS['wmwp_page_cache']['cleared'] = true;
	}
	$done = wmwp_page_cache_renew();
	// Il lucchetto serve solo a non perdere voci quando due richieste svuotano insieme: senza, lo storico si scrive lo stesso
	$lock = wmwp_page_cache_lock( 'cleared' );
	if ( null !== $lock ) {
		flock( $lock, LOCK_EX );
	}
	$file  = wmwp_page_cache_dir() . '/cleared.json';
	$last  = wmwp_page_cache_read_json( $file );
	$day   = wmwp_page_cache_day();
	$today = ( $last['day'] ?? '' ) === $day ? (int) ( $last['today'] ?? 0 ) : 0;
	$now   = time();
	$older = array_map( fn( array $clear ): array => [ $clear['at'], $clear['why'] ], array_slice( wmwp_page_cache_clears(), 0, WMWP_PAGE_CACHE_CLEARS_MAX - 1 ) );
	wmwp_page_cache_write(
		$file,
		(string) json_encode(
			[
				'at'     => $now,
				'why'    => $why,
				'day'    => $day,
				'today'  => $today + 1,
				'recent' => array_merge( [ [ $now, $why ] ], $older ),
			],
			JSON_INVALID_UTF8_SUBSTITUTE
		)
	);
	if ( null !== $lock ) {
		flock( $lock, LOCK_UN );
	}
	return $done;
}

/**
 * Ultimi svuotamenti dal più recente, WMWP_PAGE_CACHE_CLEARS_MAX al massimo.
 *
 * @return list<array{at: int, why: string}>
 */
function wmwp_page_cache_clears(): array {
	$clears = [];
	$recent = wmwp_page_cache_read_json( wmwp_page_cache_dir() . '/cleared.json' )['recent'] ?? [];
	foreach ( is_array( $recent ) ? $recent : [] as $clear ) {
		if ( is_array( $clear ) && isset( $clear[0], $clear[1] ) && is_int( $clear[0] ) && is_string( $clear[1] ) ) {
			$clears[] = [
				'at'  => $clear[0],
				'why' => $clear[1],
			];
		}
	}
	return $clears;
}

/** Giorno di oggi nel fuso del sito. */
function wmwp_page_cache_day(): string {
	try {
		$zone = new DateTimeZone( (string) ( wmwp_page_cache_conf()['timezone'] ?? '' ) ?: 'UTC' );
	} catch ( Exception $e ) {
		$zone = new DateTimeZone( 'UTC' );
	}
	return ( new DateTime( 'now', $zone ) )->format( 'Y-m-d' );
}

/**
 * Stato di un controllo: `tried` (ultimo tentativo), `took` (quanti secondi è durato), `ok` e `failed` (ultimo riuscito e ultimo
 * fallito), `print` (impronta), `changed` (quando è cambiata).
 *
 * @param array<string, mixed>|null $set Nuovo stato da salvare.
 * @return array<string, mixed>
 */
function wmwp_page_cache_state( string $name, ?array $set = null ): array {
	$file = wmwp_page_cache_dir() . '/src/' . md5( $name );
	if ( null !== $set ) {
		return wmwp_page_cache_write( $file, (string) json_encode( $set ) ) ? $set : [];
	}
	return wmwp_page_cache_read_json( $file );
}

/** Il controllo è stato fatto da meno di un minuto. */
function wmwp_page_cache_is_recent( array $state ): bool {
	$age  = time() - (int) ( $state['tried'] ?? 0 );
	$wait = (int) ( wmwp_page_cache_conf()['check'] ?? WMWP_PAGE_CACHE_CHECK );
	if ( '?' === ( $state['print'] ?? '' ) ) {
		// Le copie sono ferme: si riprova presto, ma più di rado se il controllo fa aspettare chi lo fa
		$wait = max( WMWP_PAGE_CACHE_CHECK_AGAIN, min( WMWP_PAGE_CACHE_CHECK, 10 * (int) ( $state['took'] ?? 0 ) ) );
	}
	return $age >= 0 && $age < $wait;
}

/**
 * Impronta di una cosa che si controlla al massimo una volta al minuto, da una richiesta sola. Le altre usano quella che c'è.
 *
 * @param callable(string): ?string $read  Riceve l'impronta di prima e dà quella attuale; null se non si è potuto controllare.
 * @param bool                      $force Controlla adesso, anche se il minuto non è passato.
 * @return string '?' se il controllo non si può fare per un problema del server: in quel caso la copia non si usa.
 */
function wmwp_page_cache_checked( string $name, callable $read, bool $force = false ): string {
	$state = wmwp_page_cache_state( $name );
	$print = (string) ( $state['print'] ?? '' );
	if ( ! $force && '' !== $print && wmwp_page_cache_is_recent( $state ) ) {
		return $print;
	}
	$asked = time();
	$lock  = wmwp_page_cache_lock( 'check-' . $name );
	if ( null === $lock ) {
		return '?';
	}
	// Senza un'impronta non c'è niente da usare nel frattempo: si aspetta chi la sta facendo, che dura al massimo un controllo
	if ( ! flock( $lock, $force || '' === $print ? LOCK_EX : LOCK_EX | LOCK_NB ) ) {
		return $print;
	}
	$state = wmwp_page_cache_state( $name );
	$print = (string) ( $state['print'] ?? '' );
	// Se mentre si aspettava il controllo non è riuscito, rifarlo subito farebbe aspettare tutti in fila
	$has_failed = $asked < (int) ( $state['failed'] ?? 0 ) && '' !== $print;
	if ( ! $has_failed && ( $force || '' === $print || ! wmwp_page_cache_is_recent( $state ) ) ) {
		$start          = time();
		$now            = $read( $print );
		$state['tried'] = time();
		$state['took']  = time() - $start;
		if ( '?' === $now || ( null === $now && '' === $print ) ) {
			$state['failed'] = time();
			$state['print']  = '?';
		} elseif ( null === $now ) {
			$state['failed'] = time();
		} else {
			$state['ok'] = time();
			if ( '' !== $print && $print !== $now ) {
				$state['changed'] = time();
			}
			$state['print'] = $now;
		}
		$print = [] === wmwp_page_cache_state( $name, $state ) ? '?' : (string) ( $state['print'] ?? '' );
	}
	flock( $lock, LOCK_UN );
	fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $print;
}

/** Il nostro advanced-cache.php, che fa partire la cache prima di WordPress. */
function wmwp_page_cache_dropin_file(): string {
	return WP_CONTENT_DIR . '/advanced-cache.php';
}

// Riconosce il nostro advanced-cache.php da quello di un altro plugin
const WMWP_PAGE_CACHE_DROPIN_MARK = 'WP Package: cache delle pagine (oc:9252)';

/** C'è un advanced-cache.php ed è il nostro. */
function wmwp_page_cache_has_dropin(): bool {
	clearstatcache();
	$file = wmwp_page_cache_dropin_file();
	return is_file( $file ) && false !== strpos( (string) file_get_contents( $file, false, null, 0, 100 ), WMWP_PAGE_CACHE_DROPIN_MARK ); // phpcs:ignore WordPress.WP.AlternativeFunctions
}

/** PHP tiene in memoria i file compilati: uno cambiato o tolto si dimentica subito. */
function wmwp_page_cache_forget_compiled( string $file ): void {
	if ( function_exists( 'opcache_invalidate' ) ) {
		@opcache_invalidate( $file, true ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- il server può vietarlo
	}
}

/** Impronta dei file da cui nascono le pagine: un rilascio cambia almeno una data, senza che nessuno alzi una versione. */
function wmwp_page_cache_code_state(): string {
	return wmwp_page_cache_checked(
		'code',
		function (): ?string {
			clearstatcache();
			$hash = hash_init( 'md5' );
			try {
				$files = wmwp_page_cache_code_files();
			} catch ( UnexpectedValueException $e ) {
				return '?'; // Una cartella che non si legge, o sparita durante un rilascio: non si sa se i file sono cambiati
			}
			foreach ( $files as $file ) {
				hash_update( $hash, $file . '|' . @filemtime( $file ) . '|' . @filesize( $file ) . "\n" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			}
			return hash_final( $hash );
		}
	);
}

/**
 * I file del sito sono cambiati da pochi secondi: PHP può avere ancora in memoria quelli di prima, e la pagina nascere vecchia con
 * l'impronta nuova.
 */
function wmwp_page_cache_code_is_new(): bool {
	if ( ! ini_get( 'opcache.enable' ) ) {
		return false;
	}
	return time() - (int) ( wmwp_page_cache_state( 'code' )['changed'] ?? 0 ) <= (int) ini_get( 'opcache.revalidate_freq' ) + 1;
}

/**
 * File che contano per wmwp_page_cache_code_state(): quelli di `code_paths`, i file principali degli altri plugin e dei temi, i
 * plugin sempre attivi, la versione e la configurazione di WordPress.
 *
 * @return list<string>
 */
function wmwp_page_cache_code_files(): array {
	$files = [];
	foreach ( (array) ( wmwp_page_cache_conf()['code_paths'] ?? [] ) as $dir ) {
		if ( ! is_dir( (string) $dir ) ) {
			continue;
		}
		$tree = new RecursiveCallbackFilterIterator(
			new RecursiveDirectoryIterator( (string) $dir, FilesystemIterator::SKIP_DOTS ),
			fn( $item ): bool => ! in_array( $item->getFilename(), WMWP_PAGE_CACHE_CODE_SKIP, true )
		);
		foreach ( new RecursiveIteratorIterator( $tree ) as $item ) {
			if ( preg_match( WMWP_PAGE_CACHE_CODE_FILES, $item->getFilename() ) ) {
				$files[] = $item->getPathname();
			}
		}
	}
	$plugins = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : WP_CONTENT_DIR . '/plugins';
	foreach ( [ $plugins . '/*.php', $plugins . '/*/*.php', WP_CONTENT_DIR . '/themes/*/style.css', WP_CONTENT_DIR . '/mu-plugins/*.php' ] as $pattern ) {
		$files = array_merge( $files, glob( $pattern ) ?: [] );
	}
	$files = array_unique( $files );
	sort( $files, SORT_STRING );
	return array_merge( $files, [ ABSPATH . 'wp-includes/version.php', ABSPATH . 'wp-config.php' ] );
}

// Fine del nome del file di una pagina che non si può salvare: ne resta solo il motivo, per pochi secondi
const WMWP_PAGE_CACHE_REFUSED_SUFFIX = '.no';

/** File di una copia. */
function wmwp_page_cache_file( string $key ): string {
	return wmwp_page_cache_dir() . '/p/' . substr( $key, 0, 2 ) . '/' . $key;
}

/** Durata massima di una copia scelta nel pannello, in secondi. Quella di base se manca o non ha senso. */
function wmwp_page_cache_max_age(): int {
	$seconds = wmwp_page_cache_conf()['max_age'] ?? 0;
	return is_int( $seconds ) && $seconds > 0 && $seconds <= WMWP_PAGE_CACHE_MAX_AGE_LIMIT ? $seconds : WMWP_PAGE_CACHE_MAX_AGE;
}

/** Le copie scritte prima di questo momento non valgono più: ultimo svuotamento, mezzanotte del sito o durata massima. */
function wmwp_page_cache_cutoff(): int {
	$zone = (string) ( wmwp_page_cache_conf()['timezone'] ?? '' );
	try {
		$midnight = new DateTime( 'today', new DateTimeZone( '' !== $zone ? $zone : 'UTC' ) );
	} catch ( Exception $e ) {
		$midnight = new DateTime( 'today', new DateTimeZone( 'UTC' ) );
	}
	clearstatcache();
	return max( (int) @filemtime( wmwp_page_cache_dir() . '/gen' ), $midnight->getTimestamp(), time() - wmwp_page_cache_max_age() ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
}

/**
 * Salva una copia: una riga JSON con i dati per controllarla, poi l'HTML compresso.
 *
 * @param array<string, mixed> $meta `gen`, `hide`, `db`, `code`, `saved_at`, `day`, `expires_at` (0 = nessuna), `sources`, `uri`,
 *                                   `headers`, `refused` (perché la pagina non si può salvare, '' se si può).
 */
function wmwp_page_cache_save( string $key, array $meta, string $html ): bool {
	$file = wmwp_page_cache_file( $key );
	if ( '' !== ( $meta['refused'] ?? '' ) ) {
		// La copia resta solo se vale ancora per intero, per esempio se il motivo riguarda questa visita sola
		$copy = wmwp_page_cache_load_file( $file );
		if ( null === $copy || ( $copy['db'] ?? null ) !== wmwp_page_cache_db_state() || ! wmwp_page_cache_sources_match( (array) ( $copy['sources'] ?? [] ) ) ) {
			@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		}
		return wmwp_page_cache_write( $file . WMWP_PAGE_CACHE_REFUSED_SUFFIX, json_encode( $meta ) . "\n" );
	}
	// Impronta per il browser: la stessa pagina ricalcolata uguale ha la stessa
	$meta['etag'] = md5( json_encode( $meta['headers'] ?? [] ) . $html );
	$body         = gzencode( $html, 6 );
	return false !== $body && wmwp_page_cache_write( $file, json_encode( $meta ) . "\n" . $body );
}

/**
 * Copia valida di una pagina: gli stessi dati di wmwp_page_cache_save(), più `etag` e `body` (HTML compresso). Null se non c'è, è scaduta
 * o non si è potuta controllare. Senza una copia valida, il motivo per cui la pagina non si è potuta salvare poco fa.
 *
 * @return array<string, mixed>|null
 */
function wmwp_page_cache_load( string $key ): ?array {
	$file = wmwp_page_cache_file( $key );
	return wmwp_page_cache_load_file( $file ) ?? wmwp_page_cache_load_file( $file . WMWP_PAGE_CACHE_REFUSED_SUFFIX );
}

/**
 * Copia superata, da dare a chi arriva mentre si calcola quella nuova. Null se non c'è o se non si deve più vedere: dopo uno
 * svuotamento che nasconde (wmwp_page_cache_hide()), di un altro giorno o fatta con altri file del sito.
 *
 * @return array<string, mixed>|null
 */
function wmwp_page_cache_previous( string $key ): ?array {
	$copy = wmwp_page_cache_read_file( wmwp_page_cache_file( $key ) );
	$mark = wmwp_page_cache_hide_mark();
	if ( null === $copy || '' === $mark || ( $copy['hide'] ?? null ) !== $mark || ( $copy['day'] ?? null ) !== wmwp_page_cache_day() ) {
		return null;
	}
	return ( $copy['code'] ?? null ) === wmwp_page_cache_code_state() ? $copy : null;
}

/** @return array<string, mixed>|null Contenuto di una copia, valida o no; null se manca, è rovinata o non ha l'impronta per il browser. */
function wmwp_page_cache_read_file( string $file ): ?array {
	$raw  = @file_get_contents( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	$cut  = false === $raw ? false : strpos( $raw, "\n" );
	$meta = false === $cut ? null : json_decode( substr( $raw, 0, $cut ), true );
	return is_array( $meta ) && isset( $meta[ '' === ( $meta['refused'] ?? '' ) ? 'etag' : 'refused' ] ) ? [ 'body' => substr( $raw, $cut + 1 ) ] + $meta : null;
}

/** @return array<string, mixed>|null */
function wmwp_page_cache_load_file( string $file ): ?array {
	$meta       = wmwp_page_cache_read_file( $file );
	$generation = wmwp_page_cache_generation();
	if ( null === $meta || '' === $generation || ( $meta['gen'] ?? null ) !== $generation || ( $meta['day'] ?? null ) !== wmwp_page_cache_day() ) {
		return null;
	}
	$expires = (int) ( $meta['expires_at'] ?? 0 );
	$age     = time() - (int) ( $meta['saved_at'] ?? 0 );
	// Una data nel futuro viene da un orologio corretto dopo: la copia durerebbe di più. Qualche secondo di differenza non conta
	if ( $age > wmwp_page_cache_max_age() || $age < -5 || ( $expires > 0 && time() >= $expires ) ) {
		return null;
	}
	$code = wmwp_page_cache_code_state();
	if ( '?' === $code || ( $meta['code'] ?? null ) !== $code ) {
		return null;
	}
	return $meta;
}

/**
 * File di una cartella; nessuno se non si legge o se è sparita intanto.
 *
 * @return list<string>
 */
function wmwp_page_cache_files_in( string $dir ): array {
	$names = @scandir( $dir, SCANDIR_SORT_NONE ) ?: []; // phpcs:ignore WordPress.PHP.NoSilencedErrors
	return array_map( fn( string $name ): string => $dir . '/' . $name, array_values( array_diff( $names, [ '.', '..' ] ) ) );
}

/**
 * Pulizia: via le copie che non valevano già più alla pulizia prima (di prima di uno svuotamento, di ieri o scadute), poi le più vecchie finché
 * si torna sotto lo spazio massimo (con un decimo di margine, per non rifarla a ogni copia nuova). Una copia appena superata resta un
 * giro: la riceve chi arriva mentre si calcola quella nuova. Gli stati dei controlli non usati da una settimana si tolgono.
 *
 * @return array{seen: int, removed: int, bytes: int}
 */
function wmwp_page_cache_sweep( int $max_bytes ): array {
	$swept   = wmwp_page_cache_dir() . '/swept';
	$cutoff  = (int) @file_get_contents( $swept ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	$seen    = 0;
	$removed = 0;
	$bytes   = 0;
	$copies  = [];
	foreach ( glob( wmwp_page_cache_dir() . '/p/*', GLOB_ONLYDIR ) ?: [] as $dir ) {
		foreach ( wmwp_page_cache_files_in( $dir ) as $path ) {
			$mtime = (int) @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- può sparire intanto
			++$seen;
			$age   = time() - $mtime;
			// Cinque secondi di margine: una copia appena scritta può avere la data dello svuotamento
			if ( ( $mtime < $cutoff && $age > 5 ) || ( $age > 60 && WMWP_PAGE_CACHE_REFUSED_SUFFIX === substr( $path, -strlen( WMWP_PAGE_CACHE_REFUSED_SUFFIX ) ) ) ) {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
				++$removed;
				continue;
			}
			$size     = (int) @filesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			$bytes   += $size;
			$copies[] = [ $mtime, $size, $path ];
		}
	}
	if ( $bytes > $max_bytes ) {
		sort( $copies );
		foreach ( $copies as $copy ) {
			if ( $bytes <= $max_bytes * 0.9 ) {
				break;
			}
			@unlink( $copy[2] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			$bytes -= $copy[1];
			++$removed;
		}
	}
	foreach ( glob( wmwp_page_cache_dir() . '/src/*' ) ?: [] as $file ) {
		if ( time() - (int) @filemtime( $file ) > 7 * 86400 ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			@unlink( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
			@unlink( wmwp_page_cache_dir() . '/lock/source-' . basename( $file ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		}
	}
	wmwp_page_cache_write( $swept, (string) wmwp_page_cache_cutoff() );
	return [
		'seen'    => $seen,
		'removed' => $removed,
		'bytes'   => $bytes,
	];
}

/*
 * Database. Le tabelle e le impostazioni che contano sono qui, in un elenco solo: lo usano la rete sulle scritture di WordPress
 * (page-cache-watch.php) e il controllo periodico, che vede anche le modifiche fatte da altri programmi. Le tabelle degli altri
 * plugin non contano: alcune cambiano a ogni visita.
 */

// Tabelle con righe che non cambiano le pagine (revisioni, bozze automatiche, appunti interni): si confrontano solo le altre righe
const WMWP_PAGE_CACHE_ROW_TABLES = [ 'posts', 'postmeta', 'icl_translations', 'users' ];
// Tabelle che si confrontano per intero
const WMWP_PAGE_CACHE_TABLES = [ 'terms', 'term_taxonomy', 'term_relationships', 'termmeta', 'icl_strings', 'icl_string_translations', 'icl_languages', 'icl_locale_map' ];
// Appunti di WordPress sui contenuti
const WMWP_PAGE_CACHE_IGNORED_META = [ '_edit_lock', '_edit_last', '_encloseme', '_pingme', '_trackbackme' ];
// Valori di `autoload` delle impostazioni che WordPress carica a ogni visita
const WMWP_PAGE_CACHE_AUTOLOAD = [ 'yes', 'on', 'auto', 'auto-on' ];
// Impostazioni di servizio, che cambiano di continuo senza cambiare le pagine: dati temporanei, lucchetti, code, e gli stati di WPML
// e dei plugin di sicurezza più diffusi
const WMWP_PAGE_CACHE_IGNORED_OPTIONS = '/^(_transient|_site_transient|_icl_cache|cron$|action_scheduler_lock|wordfence_|WPML\(last|wpml_pull_delivery_state$)|[_.]lock$/';
// Secondi per collegarsi al database
const WMWP_PAGE_CACHE_DB_TIMEOUT = 2;
// Secondi per ogni risposta: una tabella può essere bloccata da un altro programma, per esempio durante un dump
const WMWP_PAGE_CACHE_DB_READ_TIMEOUT = 5;

/** Impostazione di servizio: una scrittura non cambia le pagine. Il sito ne aggiunge altre con `ignored_options`. */
function wmwp_page_cache_ignores_option( string $name ): bool {
	return (bool) preg_match( WMWP_PAGE_CACHE_IGNORED_OPTIONS, $name ) || in_array( $name, (array) ( wmwp_page_cache_conf()['ignored_options'] ?? [] ), true );
}

/**
 * Impostazioni lette da almeno una pagina. Una scrittura su un'altra, se WordPress non la carica a ogni visita, non può cambiare
 * le copie.
 *
 * @param string[] $add Nomi da aggiungere.
 * @return array<string, int> Nome → 1.
 */
function wmwp_page_cache_read_options( array $add = [] ): array {
	static $known = [];
	$file = wmwp_page_cache_dir() . '/read-options.json';
	$add  = array_fill_keys( array_filter( $add, fn( $name ): bool => ! wmwp_page_cache_ignores_option( (string) $name ) ), 1 );
	if ( ! $add ) {
		// Un'altra richiesta può averne imparate altre: si rilegge il file quando cambia
		clearstatcache( true, $file );
		$stamp = @filemtime( $file ) . '-' . @filesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ( $known['stamp'] ?? '' ) !== $file . $stamp ) {
			$known = [
				'stamp' => $file . $stamp,
				'names' => wmwp_page_cache_read_json( $file ),
			];
		}
		return $known['names'];
	}
	$names = wmwp_page_cache_read_json( $file );
	if ( ! array_diff_key( $add, $names ) ) {
		return $names;
	}
	$lock = wmwp_page_cache_lock( 'read-options' );
	if ( null === $lock ) {
		return $names;
	}
	flock( $lock, LOCK_EX );
	$names = wmwp_page_cache_read_json( $file ) + $add;
	wmwp_page_cache_write( $file, (string) json_encode( $names ) );
	$known = [];
	flock( $lock, LOCK_UN );
	fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return $names;
}

/**
 * Impronta del database. Cambia quando cambia una riga da cui nascono le pagine, chiunque l'abbia scritta.
 *
 * @param bool $force Subito, dopo una modifica fatta da WordPress: così il controllo dopo non la vede una seconda volta.
 */
function wmwp_page_cache_db_state( bool $force = false ): string {
	return wmwp_page_cache_checked(
		'database',
		function ( string $was ): ?string {
			$now = wmwp_page_cache_db_parts();
			if ( null === $now ) {
				return null;
			}
			$file   = wmwp_page_cache_dir() . '/parts.json';
			$before = wmwp_page_cache_read_json( $file );
			if ( $before !== $now && ! wmwp_page_cache_write( $file, (string) json_encode( $now ) ) ) {
				return null;
			}
			return in_array( $was, [ '', '?' ], true ) || ! $before || wmwp_page_cache_db_differs( $before, $now ) ? bin2hex( random_bytes( 8 ) ) : $was;
		},
		$force
	);
}

/**
 * Una voce di prima è cambiata o è sparita, o è comparsa un'impostazione che WordPress carica a ogni visita. Un'impostazione
 * letta da una pagina per la prima volta è una voce nuova, non una modifica.
 *
 * @param array<string, string> $before
 * @param array<string, string> $now
 */
function wmwp_page_cache_db_differs( array $before, array $now ): bool {
	foreach ( $before as $name => $value ) {
		// Un'impostazione sempre caricata passa da `loaded` a `read` quando una pagina la legge per nome
		$other = 0 === strpos( $name, 'loaded ' ) ? 'read ' . substr( $name, 7 ) : $name;
		if ( ( $now[ $name ] ?? $now[ $other ] ?? null ) !== $value ) {
			return true;
		}
	}
	foreach ( array_diff_key( $now, $before ) as $name => $value ) {
		if ( 0 === strpos( $name, 'loaded ' ) && ( $before[ 'read ' . substr( $name, 7 ) ] ?? null ) !== $value ) {
			return true;
		}
	}
	return false;
}

/** Collegamento al database con le costanti di wp-config.php: WordPress può non essere ancora partito. Null se non risponde. */
function wmwp_page_cache_db_connect(): ?mysqli {
	$host   = DB_HOST;
	$socket = null;
	$at     = strpos( $host, ':/' );
	if ( false !== $at ) {
		$socket = substr( $host, $at + 1 );
		$host   = substr( $host, 0, $at );
	}
	$port = null;
	if ( preg_match( '/^(\[[0-9a-f:]+\]|[^:]*):(\d+)$/i', $host, $match ) ) {
		$host = trim( $match[1], '[]' );
		$port = (int) $match[2];
	}
	mysqli_report( MYSQLI_REPORT_OFF ); // Come fa WordPress: un errore è una risposta, non un'eccezione
	$db = mysqli_init();
	$db->options( MYSQLI_OPT_CONNECT_TIMEOUT, WMWP_PAGE_CACHE_DB_TIMEOUT );
	if ( defined( 'MYSQLI_OPT_READ_TIMEOUT' ) ) { // Manca nei PHP senza mysqlnd
		$db->options( MYSQLI_OPT_READ_TIMEOUT, WMWP_PAGE_CACHE_DB_READ_TIMEOUT );
	}
	$flags = defined( 'MYSQL_CLIENT_FLAGS' ) ? MYSQL_CLIENT_FLAGS : 0;
	if ( ! @$db->real_connect( $host, DB_USER, DB_PASSWORD, DB_NAME, $port, $socket, $flags ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return null;
	}
	$db->set_charset( defined( 'DB_CHARSET' ) && 'utf8' !== DB_CHARSET && DB_CHARSET ? DB_CHARSET : 'utf8mb4' );
	return $db;
}

/** Scrive nel log perché il controllo del database non è riuscito: il riquadro dice solo quando. */
function wmwp_page_cache_db_failed( string $error ): ?array {
	error_log( 'WP Package, cache delle pagine: controllo del database non riuscito, ' . $error ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
	return null;
}

/**
 * Voci da confrontare: le tabelle, le impostazioni lette dalle pagine (`read <nome>`) e quelle sempre caricate (`loaded <nome>`).
 * Null se il database non risponde.
 *
 * @return array<string, string>|null
 */
function wmwp_page_cache_db_parts(): ?array {
	$db = wmwp_page_cache_db_connect();
	if ( null === $db ) {
		return wmwp_page_cache_db_failed( (string) mysqli_connect_error() );
	}
	$conf   = wmwp_page_cache_conf();
	$prefix = (string) ( $conf['prefix'] ?? 'wp_' );
	$tables = (array) ( $conf['tables'] ?? [] );
	$parts  = [];
	foreach ( wmwp_page_cache_db_queries( $prefix ) as $table => $sql ) {
		if ( in_array( $table, $tables, true ) ) {
			$result = $db->query( $sql );
			if ( ! $result ) {
				return wmwp_page_cache_db_failed( $db->error );
			}
			$parts[ $table ] = implode( ',', $result->fetch_row() );
		}
	}
	$whole = array_diff( $tables, WMWP_PAGE_CACHE_ROW_TABLES );
	if ( $whole ) {
		$result = $db->query( 'CHECKSUM TABLE ' . implode( ', ', array_map( fn( $table ): string => "`{$prefix}{$table}`", $whole ) ) );
		if ( ! $result ) {
			return wmwp_page_cache_db_failed( $db->error );
		}
		while ( $row = $result->fetch_row() ) {
			if ( null === $row[1] ) {
				return wmwp_page_cache_db_failed( "la tabella {$row[0]} non c'è o non si legge" );
			}
			$parts[ $row[0] ] = $row[1];
		}
	}
	$result = $db->query( "SELECT option_name, CRC32(option_value) FROM `{$prefix}options` WHERE autoload IN ('" . implode( "','", WMWP_PAGE_CACHE_AUTOLOAD ) . "')" );
	if ( ! $result ) {
		return wmwp_page_cache_db_failed( $db->error );
	}
	while ( $row = $result->fetch_row() ) {
		if ( ! wmwp_page_cache_ignores_option( $row[0] ) ) {
			$parts[ 'loaded ' . $row[0] ] = $row[1];
		}
	}
	$read = array_filter( array_map( 'strval', array_keys( wmwp_page_cache_read_options() ) ), fn( $name ): bool => ! wmwp_page_cache_ignores_option( $name ) );
	if ( $read ) {
		$names  = array_map( fn( $name ): string => "'" . $db->real_escape_string( $name ) . "'", $read );
		$result = $db->query( "SELECT option_name, CRC32(option_value) FROM `{$prefix}options` WHERE option_name IN (" . implode( ',', $names ) . ')' );
		if ( ! $result ) {
			return wmwp_page_cache_db_failed( $db->error );
		}
		$found = [];
		while ( $row = $result->fetch_row() ) {
			$found[ strtolower( $row[0] ) ] = $row[1]; // Il database non distingue maiuscole e minuscole
		}
		foreach ( $read as $name ) {
			unset( $parts[ 'loaded ' . $name ] );
			$parts[ 'read ' . $name ] = $found[ strtolower( $name ) ] ?? 'missing';
		}
	}
	$db->close();
	return $parts;
}

/**
 * Confronto delle tabelle con righe da lasciare fuori: numero di righe, somma e XOR delle impronte delle colonne che finiscono
 * nelle pagine.
 *
 * @return array<string, string> Tabella → query.
 */
function wmwp_page_cache_db_queries( string $prefix ): array {
	$print = fn( string $columns ): string => "COUNT(*), SUM(CRC32(CONCAT_WS('|', {$columns}))), BIT_XOR(CRC32(CONCAT_WS('|', {$columns})))";
	$all   = 'p.ID, p.post_author, p.post_date, p.post_modified, p.post_title, p.post_content, p.post_excerpt, p.post_status, p.post_password, p.post_name, p.post_parent, p.menu_order, p.post_type, p.post_mime_type, p.comment_status, p.comment_count';
	$live  = "p.post_type <> 'revision' AND p.post_status NOT IN ('auto-draft', 'draft')";
	$meta  = "'" . implode( "','", WMWP_PAGE_CACHE_IGNORED_META ) . "'";
	return [
		// Di una bozza contano solo indirizzo e titolo, se ha già un indirizzo: possono stare nelle pagine figlie e nei menu. Il
		// resto WordPress lo riscrive a ogni salvataggio automatico
		'posts'            => 'SELECT ' . $print( "IF(p.post_status = 'draft', CONCAT_WS('|', p.ID, p.post_name, p.post_parent, p.post_title), CONCAT_WS('|', {$all}))" ) . " FROM `{$prefix}posts` p WHERE {$live} OR (p.post_type <> 'revision' AND p.post_status = 'draft' AND p.post_name <> '')",
		'postmeta'         => 'SELECT ' . $print( 'm.meta_id, m.post_id, m.meta_key, m.meta_value' ) . " FROM `{$prefix}postmeta` m JOIN `{$prefix}posts` p ON p.ID = m.post_id WHERE {$live} AND m.meta_key NOT IN ({$meta})",
		'icl_translations' => 'SELECT ' . $print( 't.translation_id, t.element_type, t.element_id, t.trid, t.language_code, t.source_language_code' ) . " FROM `{$prefix}icl_translations` t LEFT JOIN `{$prefix}posts` p ON p.ID = t.element_id AND t.element_type LIKE 'post\\_%' WHERE p.ID IS NULL OR ({$live})",
		'users'            => 'SELECT ' . $print( 'ID, display_name, user_nicename' ) . " FROM `{$prefix}users`",
	];
}

/*
 * Dati dello shard. Una copia ricorda da quali dati nasce la pagina, con la loro impronta; prima di servirla si guarda, al
 * massimo una volta al minuto per dato, se nello shard sono ancora quelli.
 */

// Secondi per controllare tutti i dati di una pagina, insieme
const WMWP_PAGE_CACHE_SOURCES_TIMEOUT = 2;
// Secondi in cui una visita aspetta che un'altra finisca di chiedere allo stesso host: a chi risponde bastano
const WMWP_PAGE_CACHE_HOST_WAIT = 0.3;
// Risposte che dicono «questo dato non c'è»: valgono come un dato (AWS risponde 403 per un file che manca)
const WMWP_PAGE_CACHE_ABSENT = [ 403, 404, 410 ];

/** Impronta di un ETag, senza ciò che cambia con la compressione della risposta. */
function wmwp_page_cache_etag_print( string $etag ): string {
	return (string) preg_replace( '/^W\/|-gzip(?="?$)/', '', $etag );
}

/** Impronta di una risposta dello shard; '' se la risposta è un errore e non dice niente del dato. */
function wmwp_page_cache_answer_print( int $status, string $etag, string $body ): string {
	if ( in_array( $status, WMWP_PAGE_CACHE_ABSENT, true ) ) {
		return 'status-' . $status;
	}
	if ( ! in_array( $status, [ 200, 304 ], true ) || ( 304 === $status && '' === $etag ) ) {
		return '';
	}
	return '' !== $etag ? wmwp_page_cache_etag_print( $etag ) : wmwp_page_cache_data_print( json_decode( $body, true ) ?? $body );
}

/**
 * Impronta di una copia usata al posto di un dato. Se lo shard dice che il dato non c'è, la pagina vale finché lo dice: con
 * l'impronta della copia non varrebbe mai.
 */
function wmwp_page_cache_copy_print( string $url, string $print ): string {
	$now = (string) ( wmwp_page_cache_state( $url )['print'] ?? '' );
	return 0 === strpos( $now, 'status-' ) ? $now : $print;
}

/** Nome dello stato di un host che non risponde. */
function wmwp_page_cache_host_name( string $url ): string {
	$port = parse_url( $url, PHP_URL_PORT );
	return 'host ' . strtolower( (string) parse_url( $url, PHP_URL_HOST ) ) . ( $port ? ':' . $port : '' );
}

/**
 * Turno per chiedere qualcosa a un host. Se un'altra visita lo sta già aspettando da un po', o ha appena visto che è fermo, null.
 *
 * @return resource|null
 */
function wmwp_page_cache_host_turn( string $host ) {
	$lock = wmwp_page_cache_lock( 'ask-' . md5( $host ) );
	$end  = microtime( true ) + WMWP_PAGE_CACHE_HOST_WAIT;
	while ( null !== $lock && ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
		if ( microtime( true ) > $end ) {
			return null;
		}
		usleep( 20000 );
	}
	return null === $lock || wmwp_page_cache_is_recent( wmwp_page_cache_state( $host ) ) ? null : $lock;
}

/**
 * I dati da cui nasce una pagina sono ancora quelli. Se lo shard non risponde vale l'ultima impronta vista: la pagina pronta si
 * serve lo stesso, e quell'host non si richiama per un minuto.
 *
 * @param array<string, array{etag: string, print: string}> $sources Dati per indirizzo.
 */
function wmwp_page_cache_sources_ok( array $sources ): bool {
	$prints = [];
	$ask    = [];
	$locks  = [];
	foreach ( $sources as $url => $source ) {
		$url            = (string) $url;
		$state          = wmwp_page_cache_state( $url );
		$prints[ $url ] = (string) ( $state['print'] ?? '' );
		if ( wmwp_page_cache_is_recent( $state ) || wmwp_page_cache_is_recent( wmwp_page_cache_state( wmwp_page_cache_host_name( $url ) ) ) ) {
			continue;
		}
		$lock = wmwp_page_cache_lock( 'source-' . md5( $url ) );
		if ( null === $lock ) {
			return false;
		}
		// Lo sta già controllando un'altra visita: qui vale l'impronta che c'è
		if ( flock( $lock, LOCK_EX | LOCK_NB ) ) {
			$locks[]     = $lock;
			$ask[ $url ] = (string) ( $source['etag'] ?? '' );
		}
	}
	// Un host che non risponde fa aspettare una visita sola: le altre, anche di altre pagine, usano ciò che sanno già
	foreach ( array_unique( array_map( 'wmwp_page_cache_host_name', array_keys( $ask ) ) ) as $host ) {
		$lock = wmwp_page_cache_host_turn( $host );
		if ( null === $lock ) {
			$ask = array_filter( $ask, fn( string $url ): bool => wmwp_page_cache_host_name( $url ) !== $host, ARRAY_FILTER_USE_KEY );
		} else {
			$locks[] = $lock;
		}
	}
	foreach ( wmwp_page_cache_ask( $ask ) as $url => $answer ) {
		$state          = wmwp_page_cache_state( $url );
		$state['tried'] = time();
		$print          = wmwp_page_cache_answer_print( $answer['status'], '' !== $answer['etag'] || 304 !== $answer['status'] ? $answer['etag'] : $ask[ $url ], $answer['body'] );
		if ( '' === $print ) {
			$state['failed'] = time();
		} else {
			$state['ok']    = time();
			$state['print'] = $print;
		}
		if ( 0 === $answer['status'] ) {
			wmwp_page_cache_state( wmwp_page_cache_host_name( $url ), [ 'tried' => time() ] );
		}
		wmwp_page_cache_state( $url, $state );
		$prints[ $url ] = (string) ( $state['print'] ?? '' );
	}
	foreach ( $locks as $lock ) {
		flock( $lock, LOCK_UN );
		fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	return wmwp_page_cache_sources_match( $sources, $prints );
}

/**
 * I dati di una pagina sono quelli dell'ultimo controllo, senza chiederli allo shard.
 *
 * @param array<string, array{etag: string, print: string}> $sources Dati per indirizzo.
 * @param array<string, string>|null                        $prints  Impronte dell'ultimo controllo, se sono già state lette.
 */
function wmwp_page_cache_sources_match( array $sources, ?array $prints = null ): bool {
	foreach ( $sources as $url => $source ) {
		$print = $prints[ $url ] ?? (string) ( wmwp_page_cache_state( (string) $url )['print'] ?? '' );
		if ( '' !== $print && $print !== ( $source['print'] ?? '' ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Richieste condizionali allo shard, tutte insieme. Con curl e non con le funzioni di WordPress, che può non essere partito.
 *
 * @param array<string, string> $etags ETag della copia per indirizzo, '' se non c'è.
 * @return array<string, array{status: int, etag: string, body: string}> `status` 0 se l'host non ha risposto in tempo.
 */
function wmwp_page_cache_ask( array $etags ): array {
	if ( ! $etags ) {
		return [];
	}
	// phpcs:disable WordPress.WP.AlternativeFunctions
	$multi   = curl_multi_init();
	$handles = [];
	$found   = [];
	foreach ( $etags as $url => $etag ) {
		$found[ $url ] = '';
		$handle        = curl_init( $url );
		curl_setopt_array(
			$handle,
			[
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_MAXREDIRS      => 3,
				CURLOPT_TIMEOUT_MS     => WMWP_PAGE_CACHE_SOURCES_TIMEOUT * 1000,
				CURLOPT_NOSIGNAL       => true,
				CURLOPT_ENCODING       => '',
				CURLOPT_USERAGENT      => 'WP Package page cache',
				CURLOPT_HTTPHEADER     => '' !== $etag ? [ 'If-None-Match: ' . $etag ] : [],
				CURLOPT_HEADERFUNCTION => function ( $handle, string $line ) use ( &$found, $url ): int {
					if ( 0 === stripos( $line, 'HTTP/' ) ) {
						$found[ $url ] = ''; // Dopo un redirect contano le intestazioni della risposta finale
					} elseif ( 0 === stripos( $line, 'etag:' ) ) {
						$found[ $url ] = trim( substr( $line, 5 ) );
					}
					return strlen( $line );
				},
			]
		);
		// Gli stessi certificati di WordPress
		$certificates = ABSPATH . 'wp-includes/certificates/ca-bundle.crt';
		if ( is_file( $certificates ) ) {
			curl_setopt( $handle, CURLOPT_CAINFO, $certificates );
		}
		curl_multi_add_handle( $multi, $handle );
		$handles[ $url ] = $handle;
	}
	do {
		$status = curl_multi_exec( $multi, $running );
		if ( $running ) {
			curl_multi_select( $multi, 0.2 );
		}
	} while ( $running && CURLM_OK === $status );
	$failed = [];
	while ( $info = curl_multi_info_read( $multi ) ) {
		if ( CURLE_OK !== $info['result'] ) {
			$failed[] = $info['handle'];
		}
	}
	$answers = [];
	foreach ( $handles as $url => $handle ) {
		// Una risposta arrivata a metà non è una risposta
		$complete        = ! in_array( $handle, $failed, true );
		$answers[ $url ] = [
			'status' => $complete ? (int) curl_getinfo( $handle, CURLINFO_RESPONSE_CODE ) : 0,
			'etag'   => $found[ $url ],
			'body'   => $complete ? (string) curl_multi_getcontent( $handle ) : '',
		];
		curl_multi_remove_handle( $multi, $handle );
		curl_close( $handle );
	}
	curl_multi_close( $multi );
	// phpcs:enable
	return $answers;
}
