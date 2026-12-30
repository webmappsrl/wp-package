<?php
/**
 * Test (oc:9252): le pagine già calcolate si servono da file, con richieste vere al sito. La prima visita calcola e salva, le
 * altre ricevono la stessa pagina; niente di chi la chiede finisce nella copia; una pagina con un cookie, un nonce, un errore o
 * un dato mancante non si salva; se il plugin manca o è rotto il sito risponde come sempre.
 * Si lancia con: wp eval-file tests/php/page-cache-http.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Mette in wp-content un advanced-cache.php di prova, con alcune pagine finte e una
 * cartella di copie sua, per qualche secondo un object-cache.php, e alla fine rimette tutto com'era. Serve `WP_CACHE` in wp-config.php.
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

$model = WMWP_PATH . 'includes/page-cache-dropin.php';
foreach ( [ $model, WMWP_PATH . 'includes/page-cache-serve.php' ] as $file ) {
	if ( ! is_file( $file ) ) {
		echo 'FAIL: ' . basename( $file ) . " non esiste\n";
		exit( 1 );
	}
}

$base    = '/dev/shm/wmwp-page-cache-' . getmypid();
$cache   = $base . '/cache';
$dropin  = WP_CONTENT_DIR . '/advanced-cache.php';
$saved   = is_file( $dropin ) ? file_get_contents( $dropin ) : null;
$enabled = get_option( 'wmwp_page_cache_enabled', null );
$blocker = WP_CONTENT_DIR . '/object-cache.php';
if ( is_file( $blocker ) ) {
	echo "FAIL: test non lanciato, il sito ha già wp-content/object-cache.php\n";
	exit( 1 );
}
$restore = function () use ( $base, $dropin, $saved, $enabled, $blocker ) {
	is_file( $blocker ) && unlink( $blocker );
	null === $saved ? ( is_file( $dropin ) && unlink( $dropin ) ) : file_put_contents( $dropin, $saved );
	null === $enabled ? delete_option( 'wmwp_page_cache_enabled' ) : update_option( 'wmwp_page_cache_enabled', $enabled );
	delete_transient( 'wmwp_test_unknown' );
	delete_option( 'wmwp_test_page_option' );
	is_link( WP_PLUGIN_DIR . '/wmwp-test-copy' ) && unlink( WP_PLUGIN_DIR . '/wmwp-test-copy' );
	exec( 'rm -rf ' . escapeshellarg( sys_get_temp_dir() . '/wmwp-test-copy' ) );
	wp_clear_scheduled_hook( 'wmwp_test_cron' );
	$GLOBALS['wpdb']->query( "DROP TABLE IF EXISTS {$GLOBALS['wpdb']->prefix}wmwp_test_lock" ); // phpcs:ignore WordPress.DB
	sleep( 3 ); // Le richieste ancora in corso scrivono nella cartella di prova
	exec( 'rm -rf ' . escapeshellarg( $base ) );
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore ) {
		$restore();
		echo 'FAIL: interrotto, ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);
if ( '1' === $enabled ) {
	update_option( 'wmwp_page_cache_enabled', '0' );
}
define( 'WMWP_PAGE_CACHE_DIR', $cache );
mkdir( $cache, 0777, true );
mkdir( $base . '/broken/includes', 0755, true );
mkdir( $base . '/code' );
file_put_contents( $base . '/broken/includes/page-cache-serve.php', '<?php function (' );
file_put_contents( $base . '/code/a.php', 'x' );

// Pagine finte, agganciate prima che WordPress parta: /wmwp-test-<nome>/
$pages = <<<'PHP'
<?php
define( 'WMWP_PAGE_CACHE_DIR', '%BASE%/cache' );
if ( is_file( '%BASE%/plugin' ) ) {
	// Il nostro plugin sparisce dall'elenco, o al suo posto c'è una copia
	add_filter( 'option_active_plugins', fn( $list ) => array_filter( array_map( fn( $file ) => '%PLUGIN%' === $file ? (string) file_get_contents( '%BASE%/plugin' ) : $file, (array) $list ) ) );
}
add_filter( 'wp_headers', fn( $headers ) => false === strpos( $_SERVER['REQUEST_URI'], 'old-wordpress' ) ? $headers : array_diff_key( $headers, [ 'Cache-Control' => 1 ] ) );
add_action( 'wmwp_test_cron', function () { touch( '%BASE%/cron-ran' ); } );
add_action( 'template_redirect', function () {
	if ( ! preg_match( '#^/wmwp-test-([a-z-]+)/#', $_SERVER['REQUEST_URI'], $match ) ) {
		return;
	}
	status_header( 'missing' === $match[1] ? 404 : 200 );
	header_remove( 'Cache-Control' ); // Per WordPress l'indirizzo non esiste, e di un 404 dice «no-store»
	file_put_contents( '%BASE%/calculated', $match[1] . "\n", FILE_APPEND | LOCK_EX );
	echo '<!doctype html><html><head></head><body>' . str_repeat( 'x', 600 );
	switch ( $match[1] ) {
		case 'cookie': setcookie( 'zz', '1' ); break;
		case 'private': nocache_headers(); break;
		case 'stale': header( 'X-WMWP-Stale: 1' ); break;
		case 'skip': wmwp_page_cache_skip( 'missing-data' ); break;
		case 'nonce': echo wp_create_nonce( 'zz' ); break;
		case 'nonce-unused': wp_create_nonce( 'zz' ); break;
		case 'address': echo $_SERVER['HTTP_X_FORWARDED_FOR']; break;
		case 'address-real': echo $_SERVER['HTTP_X_REAL_IP'] ?? ''; break;
		case 'constant': define( 'DONOTCACHEPAGE', true ); break;
		case 'redirect': wp_safe_redirect( home_url( '/wmwp-test-page/?q=1#x' ) ); exit;
		case 'redirect-away': wp_redirect( 'http://altro.test/' ); exit;
		case 'half': exit;
		case 'footer-half': wp_footer(); exit;
		case 'source-changed':
			wmwp_page_cache_source( 'http://shard.test/x', 1 );
			wmwp_page_cache_state( 'http://shard.test/x', [ 'tried' => time(), 'print' => 'other' ] );
			break;
		case 'option': echo 'option:' . get_option( 'wmwp_test_page_option' ); break;
		case 'remote': echo wp_remote_retrieve_response_code( wp_remote_get( 'http://127.0.0.1/wp-includes/images/blank.gif' ) ) ? 'remote-ok' : ''; break;
		case 'server': echo json_encode( [ array_diff_key( $_SERVER, [ 'REMOTE_ADDR' => 1, 'SERVER_ADDR' => 1, 'HTTP_X_FORWARDED_FOR' => 1 ] ), $_GET, $_REQUEST, $_COOKIE ] ); break;
		case 'transient': echo get_transient( 'wmwp_test_unknown' ); break;
		case 'slow': usleep( 700000 ); break;
		case 'slow-edit': usleep( 700000 ); wmwp_page_cache_clear( 'test' ); break;
		case 'slow-version': usleep( 700000 ); echo 'version:' . file_get_contents( '%BASE%/version' ); break;
		case 'version': if ( 'cookie' === file_get_contents( '%BASE%/version' ) ) { setcookie( 'zz', '1' ); } echo 'version:' . file_get_contents( '%BASE%/version' ); break;
		case 'gone':
			usleep( 700000 );
			wmwp_page_cache_source( 'http://shard.test/gone', file_get_contents( '%BASE%/version' ) );
			status_header( 'gone' === file_get_contents( '%BASE%/version' ) ? 404 : 200 );
			header_remove( 'Cache-Control' );
			echo 'version:' . file_get_contents( '%BASE%/version' );
			break;
		case 'lost':
			if ( 'lost' === file_get_contents( '%BASE%/version' ) ) {
				while ( ob_get_level() ) {
					ob_end_clean();
				}
				exit( 'lost' ); // La pagina finisce senza passare dal salvataggio, come se il processo fosse stato interrotto
			}
			usleep( 700000 );
			echo 'version:' . file_get_contents( '%BASE%/version' );
			break;
		case 'css': echo '<style>a::before{color:red}.title::after{color:red}li::marker{color:red}.a:b{}</style>'; break;
		case 'proto': echo 'proto:' . ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? 'none' ) . '.'; break;
		case 'max-age': header( 'Cache-Control: max-age=60' ); break;
		case 'slow-cookie': usleep( 700000 ); setcookie( 'zz', '1' ); break;
		case 'flush': ob_flush(); echo 'after-flush'; break;
		case 'code': touch( '%BASE%/code/a.php', time() - 900 ); break;
		case 'midnight':
			foreach ( [ 'Pacific/Kiritimati', 'Pacific/Pago_Pago' ] as $zone ) {
				if ( wmwp_page_cache_day() !== ( new DateTime( 'now', new DateTimeZone( $zone ) ) )->format( 'Y-m-d' ) ) {
					wmwp_page_cache_write( WMWP_PAGE_CACHE_DIR . '/conf.json', json_encode( [ 'timezone' => $zone ] + wmwp_page_cache_conf() ) );
					wmwp_page_cache_conf( true );
					break;
				}
			}
			break;
	}
	wp_footer();
	exit( '</body></html>' );
}, 0 );
PHP;
$slug = dirname( plugin_basename( WMWP_PATH . 'index.php' ) );
file_put_contents( $base . '/slug', $slug );
$model_text = (string) preg_replace( '/^<\?php/', '', str_replace( '%SLUG%', "' . file_get_contents( '{$base}/slug' ) . '", (string) file_get_contents( $model ) ) );
file_put_contents( $dropin, str_replace( [ '%BASE%', '%PLUGIN%' ], [ $base, plugin_basename( WMWP_PATH . 'index.php' ) ], $pages ) . $model_text );

$host = wp_parse_url( home_url(), PHP_URL_HOST ) . ( wp_parse_url( home_url(), PHP_URL_PORT ) ? ':' . wp_parse_url( home_url(), PHP_URL_PORT ) : '' );
$conf = [
	'list'               => [ 'tag' ],
	'text'               => [ 'q' ],
	'ignore'             => [ 'old' ],
	'hosts'              => [ strtolower( $host ) ],
	'prefix'             => $GLOBALS['wpdb']->prefix,
	'tables'             => [ 'posts', 'postmeta', 'terms' ],
	'timezone'           => wp_timezone_string(),
	'code_paths'         => [ $base . '/code' ],
	'shard_hosts'        => [],
	'ignored_options'    => wmwp_page_cache_config()['ignored_options'], // I giri di aggiornamento partono anche durante il test
	'tracked_transients' => [],
	'known_transients'   => [],
	'strip'              => [ '#<i>strip</i>#' ],
	'cron_path'          => (string) wp_parse_url( site_url( 'wp-cron.php' ), PHP_URL_PATH ),
	'check'              => 60,
];
$set  = function ( array $change = [] ) use ( $conf ) {
	wmwp_page_cache_write( WMWP_PAGE_CACHE_DIR . '/conf.json', (string) wp_json_encode( $change + $conf ) );
	wmwp_page_cache_conf( true );
};
$set();
wmwp_page_cache_write( $cache . '/off', '' );
exec( 'chown -R www-data:www-data ' . escapeshellarg( $base ) . ' 2>/dev/null' );
sleep( 3 ); // Apache può tenere in memoria per qualche secondo il file di prima

$handle  = function ( string $path, array $headers = [], string $method = 'GET' ) use ( $host ) {
	$curl = curl_init( 'http://127.0.0.1' . $path );
	curl_setopt_array( $curl, [ CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 60, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_NOBODY => 'HEAD' === $method, CURLOPT_HTTPHEADER => array_merge( [ 'Host: ' . $host ], $headers ) ] ); // phpcs:ignore WordPress.Arrays
	return $curl;
};
$parse   = function ( $curl, string $raw ): array {
	$size    = curl_getinfo( $curl, CURLINFO_HEADER_SIZE );
	$headers = [];
	foreach ( explode( "\r\n", substr( $raw, 0, $size ) ) as $line ) {
		if ( strpos( $line, ': ' ) ) {
			[ $name, $value ]                = explode( ': ', $line, 2 );
			$headers[ strtolower( $name ) ][] = $value;
		}
	}
	return [
		'status'  => curl_getinfo( $curl, CURLINFO_RESPONSE_CODE ),
		'cache'   => implode( ',', $headers['x-wmwp-cache'] ?? [] ),
		'saved'   => implode( ',', $headers['x-wmwp-cache-saved'] ?? [] ),
		'headers' => $headers,
		'body'    => substr( $raw, $size ),
		'time'    => curl_getinfo( $curl, CURLINFO_STARTTRANSFER_TIME ),
	];
};
$get     = function ( string $path, array $headers = [], string $method = 'GET' ) use ( $handle, $parse ): array {
	$curl = $handle( $path, $headers, $method );
	return $parse( $curl, (string) curl_exec( $curl ) );
};
$many    = function ( string $path, int $count ) use ( $handle, $parse ): array {
	$multi = curl_multi_init();
	$all   = [];
	for ( $i = 0; $i < $count; $i++ ) {
		$all[ $i ] = $handle( $path );
		curl_multi_add_handle( $multi, $all[ $i ] );
	}
	do {
		curl_multi_exec( $multi, $running );
		curl_multi_select( $multi, 0.1 );
	} while ( $running );
	return array_map( fn( $curl ) => $parse( $curl, (string) curl_multi_getcontent( $curl ) ), $all );
};
$counted = fn( string $page ): int => count( array_keys( file( $base . '/calculated', FILE_IGNORE_NEW_LINES ) ?: [], $page, true ) );

// Spenta dal server
$check( '' === $get( '/wmwp-test-page/' )['cache'], 'con il file off la cache non risponde' );
unlink( $cache . '/off' );

$get( '/?tag=warm' ); // I dati temporanei mai visti prima svuotano la cache: si fanno vedere subito

// La prima visita calcola, le altre leggono il file
$first  = $get( '/' );
$second = $get( '/' );
$check( 'miss' === $first['cache'] && 'yes' === $first['saved'], "prima visita: {$first['cache']} {$first['saved']}" );
$check( 'hit' === $second['cache'] && '' === $second['saved'], 'seconda visita: ' . $second['cache'] );
$check( '' !== $first['body'] && $first['body'] === $second['body'], 'stesso HTML' );
$own = fn( array $answer ): array => array_diff_key( $answer['headers'], array_flip( [ 'date', 'x-wmwp-cache', 'x-wmwp-cache-saved', 'x-powered-by', 'content-length', 'transfer-encoding', 'vary', 'etag', 'cache-control' ] ) );
$check( $own( $first ) === $own( $second ), 'stesse intestazioni: ' . wp_json_encode( [ $own( $first ), $own( $second ) ] ) );
$gzip = $get( '/', [ 'Accept-Encoding: gzip' ] );
$check( 'gzip' === ( $gzip['headers']['content-encoding'][0] ?? '' ) && $first['body'] === gzdecode( $gzip['body'] ), 'compressa per chi la accetta' );
$check( false !== stripos( implode( ',', $gzip['headers']['vary'] ?? [] ), 'accept-encoding' ), 'Vary: Accept-Encoding' );
$check( $first['body'] === $get( '/', [ 'Accept-Encoding: gzip;q=0' ] )['body'], 'leggibile per chi rifiuta gzip' );
$times = [];
for ( $i = 0; $i < 50; $i++ ) {
	$times[] = $get( '/' )['time'];
}
sort( $times );
$check( $times[25] < 0.05, 'pagina pronta in ' . round( $times[25] * 1000 ) . ' ms' );

// HEAD
$head = $get( '/', [], 'HEAD' );
$check( 'hit' === $head['cache'] && 200 === $head['status'] && '' === $head['body'], 'HEAD con la copia' );
$check( 'bypass; head' === $get( '/wmwp-test-head/', [], 'HEAD' )['cache'] && 'miss' === $get( '/wmwp-test-head/' )['cache'], 'HEAD senza copia' );

// Chi non passa dalla cache
$check( 'bypass; logged-in' === $get( '/', [ 'Cookie: wordpress_logged_in_x=1' ] )['cache'], 'collegato' );
$check( 'bypass; parameter' === $get( '/?zz=1' )['cache'], 'parametro non dichiarato' );

// Una copia che non si può scrivere, o un controllo che non riesce: chi arriva insieme non si mette in fila
$rush = function ( string $what ) use ( $many, $check, $base ) {
	file_put_contents( $base . '/calculated', '' );
	$start   = microtime( true );
	$answers = $many( '/wmwp-test-slow/', 8 );
	$took    = microtime( true ) - $start;
	$count   = substr_count( (string) file_get_contents( $base . '/calculated' ), "slow\n" );
	$check( 8 === count( array_filter( $answers, fn( array $answer ): bool => 200 === $answer['status'] ) ) && 8 === $count && $took < 8 * 0.7, "{$what}: 8 visite insieme in " . round( $took, 1 ) . " s, {$count} calcoli" );
	file_put_contents( $base . '/calculated', '' );
	return $answers;
};
exec( 'rm -rf ' . escapeshellarg( $cache . '/p' ) );
mkdir( $cache . '/p', 0755 ); // Del server di prova, non del sito: come un disco pieno
$rush( 'copie che non si possono scrivere' );
rmdir( $cache . '/p' );

// Un contenuto che cambia di continuo: ogni copia nasce superata, ma nessuno aspetta il turno di tutti
$start   = microtime( true );
$answers = $many( '/wmwp-test-slow-edit/', 12 );
$took    = microtime( true ) - $start;
$check( 12 === count( array_filter( $answers, fn( array $answer ): bool => 200 === $answer['status'] ) ) && $took < 12 * 0.7, 'modifiche continue: 12 visite insieme in ' . round( $took, 1 ) . ' s' );
file_put_contents( $base . '/calculated', '' );

mkdir( $base . '/closed', 0700 );
$set( [ 'code_paths' => [ $base . '/code', $base . '/closed' ], 'check' => 0 ] );
$get( '/wmwp-test-page/' ); // La prima visita se ne accorge
$answers = $rush( 'cartella che non si legge' );
$check( [ 'bypass; check-failed' ] === array_values( array_unique( array_column( $answers, 'cache' ) ) ), 'cartella che non si legge: ' . wp_json_encode( array_column( $answers, 'cache' ) ) );
rmdir( $base . '/closed' );
$set();
sleep( 6 );
$get( '/wmwp-test-page/' );
sleep( 4 ); // Nel frattempo i file possono essere cambiati: come dopo un rilascio
$get( '/wmwp-test-page/' );
$check( 'hit' === $get( '/wmwp-test-page/' )['cache'], 'cartella di nuovo leggibile: la cache riparte da sola' );

// Il primo controllo del database non risponde, per esempio durante un dump: le visite aspettano insieme, non una dietro l'altra
$table = $GLOBALS['wpdb']->prefix . 'wmwp_test_lock';
$GLOBALS['wpdb']->query( "CREATE TABLE {$table} (id int)" ); // phpcs:ignore WordPress.DB
$locker = wmwp_page_cache_db_connect();
$locker->query( "LOCK TABLES {$table} WRITE" );
$set( [ 'tables' => [ 'wmwp_test_lock' ] ] );
unlink( $cache . '/src/' . md5( 'database' ) );
$start   = microtime( true );
$answers = $many( '/wmwp-test-page/', 6 );
$took    = microtime( true ) - $start;
$check( [ 200 ] === array_values( array_unique( array_column( $answers, 'status' ) ) ) && $took < 8, 'database che non risponde al primo controllo: 6 visite insieme in ' . round( $took, 1 ) . ' s' );
$answer = $get( '/wmwp-test-page/' );
$check( 'bypass; check-failed' === $answer['cache'] && $answer['time'] < 2, 'e la visita dopo non aspetta: ' . $answer['cache'] . ', ' . round( $answer['time'], 1 ) . ' s' );
$locker->query( 'UNLOCK TABLES' );
$locker->close();
$GLOBALS['wpdb']->query( "DROP TABLE {$table}" ); // phpcs:ignore WordPress.DB
unlink( $cache . '/src/' . md5( 'database' ) );
$set();
$get( '/wmwp-test-page/' );
$check( 'hit' === $get( '/wmwp-test-page/' )['cache'], 'il database torna a rispondere: la cache riparte' );

// Tante visite insieme: una sola calcola
$answers = $many( '/wmwp-test-slow/', 20 );
$check( 1 === $counted( 'slow' ) && 20 === count( array_filter( $answers, fn( $answer ) => 200 === $answer['status'] && $answer['body'] === $answers[0]['body'] ) ), '20 visite insieme, calcoli: ' . $counted( 'slow' ) );
// Mentre una visita ricalcola la pagina, le altre ricevono subito quella di prima, e dopo quella nuova
$version = fn( string $value ) => file_put_contents( $base . '/version', $value );
$group   = function ( array $answers ): array {
	$found = [];
	foreach ( $answers as $answer ) {
		preg_match( '/version:(\w+)/', $answer['body'], $match );
		$name           = $answer['cache'] . ' ' . ( $match[1] ?? '' );
		$found[ $name ] = ( $found[ $name ] ?? 0 ) + 1;
	}
	ksort( $found );
	return $found;
};
$version( 'one' );
$get( '/wmwp-test-slow-version/' );
$version( 'two' );
wmwp_page_cache_clear( 'posts' );
$answers = $many( '/wmwp-test-slow-version/', 10 );
$check( [ 'miss two' => 1, 'stale one' => 9 ] === $group( $answers ), 'pagina di prima a chi arriva durante il calcolo: ' . wp_json_encode( $group( $answers ) ) );
$old_times = array_column( array_filter( $answers, fn( $answer ) => 'stale' === $answer['cache'] ), 'time' );
$check( $old_times && max( $old_times ) < 0.5, 'senza aspettare: ' . round( max( $old_times ?: [ 9 ] ), 2 ) . ' s' );
$check( [ 'hit two' => 1 ] === $group( [ $get( '/wmwp-test-slow-version/' ) ] ), 'poi arriva quella nuova' );
$version( 'three' );
wmwp_page_cache_clear( 'button' );
$answers = $many( '/wmwp-test-slow-version/', 10 );
$check( [ 'hit three' => 9, 'miss three' => 1 ] === $group( $answers ), 'dopo il pulsante nessuno riceve la pagina di prima: ' . wp_json_encode( $group( $answers ) ) );

// Per 10 secondi dall'inizio del calcolo; poi si aspetta
$version( 'four' );
wmwp_page_cache_clear( 'posts' );
$request = wmwp_page_cache_request( [ 'REQUEST_METHOD' => 'GET', 'HTTP_HOST' => $host, 'REQUEST_URI' => '/wmwp-test-slow-version/' ], [], wmwp_page_cache_conf() ); // phpcs:ignore WordPress.Arrays
$name    = 'page-' . substr( $request['key'], 0, 3 );
$turn    = wmwp_page_cache_lock( $name );
flock( $turn, LOCK_EX );
file_put_contents( $cache . '/lock/' . $name, $request['key'] . ' ' . time() );
$check( [ 'stale three' => 1 ] === $group( [ $get( '/wmwp-test-slow-version/' ) ] ), 'calcolo cominciato adesso: la pagina di prima' );
file_put_contents( $cache . '/lock/' . $name, $request['key'] . ' ' . ( time() - 12 ) );
$multi = curl_multi_init();
$late  = $handle( '/wmwp-test-slow-version/' );
curl_multi_add_handle( $multi, $late );
$until = microtime( true ) + 0.6;
do {
	curl_multi_exec( $multi, $running );
	curl_multi_select( $multi, 0.05 );
} while ( $running && microtime( true ) < $until );
$check( $running > 0, 'calcolo che dura da più di 10 secondi: si aspetta' );
flock( $turn, LOCK_UN );
fclose( $turn );
do {
	curl_multi_exec( $multi, $running );
	curl_multi_select( $multi, 0.1 );
} while ( $running );
$answer = $parse( $late, (string) curl_multi_getcontent( $late ) );
$check( [ 'miss four' => 1 ] === $group( [ $answer ] ), 'e poi arriva la pagina nuova: ' . wp_json_encode( $group( [ $answer ] ) ) );

// Una pagina che non si può più salvare perde la copia di prima
$version( 'one' );
$get( '/wmwp-test-version/' );
$key = wmwp_page_cache_request( [ 'REQUEST_METHOD' => 'GET', 'HTTP_HOST' => $host, 'REQUEST_URI' => '/wmwp-test-version/' ], [], wmwp_page_cache_conf() )['key']; // phpcs:ignore WordPress.Arrays
$check( is_file( wmwp_page_cache_file( $key ) ), 'pagina salvata' );
$version( 'cookie' );
wmwp_page_cache_clear( 'posts' );
$check( 'no; cookie' === $get( '/wmwp-test-version/' )['saved'] && ! is_file( wmwp_page_cache_file( $key ) ), 'adesso mette un cookie: la copia di prima non c\'è più' );

// Un dato tolto dallo shard, senza uno svuotamento: appena si sa che la pagina non c'è più, nessuno rivede quella di prima
$key_of = fn( string $uri ): string => wmwp_page_cache_request( [ 'REQUEST_METHOD' => 'GET', 'HTTP_HOST' => $host, 'REQUEST_URI' => $uri ], [], wmwp_page_cache_conf() )['key']; // phpcs:ignore WordPress.Arrays
$shard  = fn( string $value ) => wmwp_page_cache_state( 'http://shard.test/gone', [ 'tried' => time(), 'ok' => time(), 'print' => wmwp_page_cache_data_print( $value ) ] ); // phpcs:ignore WordPress.Arrays
$version( 'here' );
$shard( 'here' );
$get( '/wmwp-test-gone/' );
$check( 'hit' === $get( '/wmwp-test-gone/' )['cache'], 'scheda di un dato dello shard' );
$version( 'gone' );
$shard( 'gone' );
$before = $group( $many( '/wmwp-test-gone/', 8 ) );
$check( [ 'miss gone' => 1, 'stale here' => 7 ] === $before, 'dato tolto, primo calcolo: ' . wp_json_encode( $before ) );
$answers = array_merge( $many( '/wmwp-test-gone/', 8 ), $many( '/wmwp-test-gone/', 4 ) );
$check( [ 404 ] === array_values( array_unique( array_column( $answers, 'status' ) ) ) && ! is_file( wmwp_page_cache_file( $key_of( '/wmwp-test-gone/' ) ) ), 'dato tolto, poi: ' . wp_json_encode( $group( $answers ) ) );

// Calcoli che non arrivano mai in fondo: i 10 secondi contano dal primo, non ripartono ogni volta
$version( 'one' );
$get( '/wmwp-test-lost/' );
$version( 'lost' );
wmwp_page_cache_clear( 'posts' );
$get( '/wmwp-test-lost/' );
$turn_file = $cache . '/lock/page-' . substr( $key_of( '/wmwp-test-lost/' ), 0, 3 );
$started   = explode( ' ', (string) file_get_contents( $turn_file ) );
$check( $key_of( '/wmwp-test-lost/' ) === $started[0] && isset( $started[1] ), 'calcolo interrotto: resta scritto quando era cominciato' );
file_put_contents( $turn_file, $started[0] . ' ' . ( time() - 12 ) );
$version( 'two' );
$found = $group( $many( '/wmwp-test-lost/', 4 ) );
$check( [ 'hit two' => 3, 'miss two' => 1 ] === $found, 'cominciato da più di 10 secondi, anche se da un altro calcolo: ' . wp_json_encode( $found ) );
$check( '' === file_get_contents( $turn_file ), 'calcolo finito: si ricomincia a contare' );

// La copia nuova non si può scrivere e quella di prima resta sul disco: nemmeno qui i 10 secondi ripartono
$kept_file = wmwp_page_cache_file( $key_of( '/wmwp-test-slow-version/' ) );
$turn_file = $cache . '/lock/page-' . substr( basename( $kept_file ), 0, 3 );
$version( 'one' );
wmwp_page_cache_clear( 'posts' );
$get( '/wmwp-test-slow-version/' );
$owner = fileowner( dirname( $kept_file ) );
chown( dirname( $kept_file ), 0 );
chmod( dirname( $kept_file ), 0755 );
$version( 'two' );
wmwp_page_cache_clear( 'posts' );
file_put_contents( $turn_file, basename( $kept_file ) . ' ' . ( time() - 12 ) );
$get( '/wmwp-test-slow-version/' );
$found = $group( $many( '/wmwp-test-slow-version/', 4 ) );
$check( is_file( $kept_file ) && [ 'miss two' => 4 ] === $found, 'copia che non si può scrivere, dopo 10 secondi: ' . wp_json_encode( $found ) );
chown( dirname( $kept_file ), $owner );

// Chi ha già la pagina riceve solo la conferma che non è cambiata
$get( '/wmwp-test-page/' );
$known = $get( '/wmwp-test-page/' );
$etag  = $known['headers']['etag'][0] ?? '';
$check( 'hit' === $known['cache'] && 1 === preg_match( '/^W\/"\w{32}"$/', $etag ), 'impronta della pagina: ' . $etag );
$check( [ 'no-cache' ] === ( $known['headers']['cache-control'] ?? [] ), 'il browser chiede conferma ogni volta: ' . wp_json_encode( $known['headers']['cache-control'] ?? [] ) );
foreach ( [ 'uguale' => $etag, 'in un elenco' => '"x", ' . $etag, 'dopo un server che comprime' => str_replace( '"', '', $etag ) === $etag ? '' : substr( $etag, 0, -1 ) . '-gzip"' ] as $what => $value ) { // phpcs:ignore WordPress.Arrays
	$answer = $get( '/wmwp-test-page/', [ 'If-None-Match: ' . $value, 'Accept-Encoding: gzip' ] );
	$check( 304 === $answer['status'] && '' === $answer['body'] && 'hit' === $answer['cache'] && ! isset( $answer['headers']['content-encoding'] ), "304, impronta {$what}: {$answer['status']}, " . strlen( $answer['body'] ) . ' byte' );
	$check( [ $etag ] === ( $answer['headers']['etag'] ?? [] ), "304, impronta {$what}: la ripete" );
}
$check( 304 === $get( '/wmwp-test-page/', [ 'If-None-Match: ' . $etag ], 'HEAD' )['status'], '304 anche con HEAD' );
$answer = $get( '/wmwp-test-page/', [ 'If-None-Match: W/"zzz"' ] );
$check( 200 === $answer['status'] && $known['body'] === $answer['body'], 'con un\'altra impronta arriva la pagina' );
$answer = $get( '/wmwp-test-page/', [ 'If-None-Match: ' . $etag, 'Cookie: wordpress_logged_in_x=1' ] );
$check( 200 === $answer['status'] && 'bypass; logged-in' === $answer['cache'], 'da collegati arriva la pagina: ' . $answer['status'] );
wmwp_page_cache_clear( 'posts' );
$answer = $get( '/wmwp-test-page/', [ 'If-None-Match: ' . $etag ] );
$check( 200 === $answer['status'] && 'miss' === $answer['cache'], 'pagina da ricalcolare: ' . $answer['status'] );
$check( 304 === $get( '/wmwp-test-page/', [ 'If-None-Match: ' . $etag ] )['status'], 'ricalcolata uguale: vale l\'impronta di prima' );
$version( 'five' );
$get( '/wmwp-test-version/?q=etag' );
$etag = $get( '/wmwp-test-version/?q=etag' )['headers']['etag'][0] ?? '';
$version( 'six' );
wmwp_page_cache_clear( 'posts' );
$get( '/wmwp-test-version/?q=etag' );
$answer = $get( '/wmwp-test-version/?q=etag', [ 'If-None-Match: ' . $etag ] );
$check( '' !== $etag && 200 === $answer['status'] && [ 'hit six' => 1 ] === $group( [ $answer ] ), 'pagina cambiata: arriva intera' );
$get( '/wmwp-test-max-age/' );
$check( [ 'max-age=60' ] === ( $get( '/wmwp-test-max-age/' )['headers']['cache-control'] ?? [] ), 'una pagina che dice quanto dura resta com\'è' );

// Una pagina che non si può salvare non mette in fila le visite
$get( '/wmwp-test-slow-cookie/' );
$start = microtime( true );
$many( '/wmwp-test-slow-cookie/', 5 );
$check( microtime( true ) - $start < 2.5, 'pagina non salvabile: 5 visite in ' . round( microtime( true ) - $start, 1 ) . ' s' );

// Niente di chi chiede la pagina finisce nella copia
$marks = [];
foreach ( [ 'User-Agent', 'Referer', 'Accept-Language', 'Cookie: zz', 'X-Real-IP', 'X-Forwarded-Host', 'X-Anything', 'Accept', 'Origin', 'Authorization: Basic', 'If-None-Match', 'Range' ] as $i => $name ) {
	$marks[] = strpos( $name, ':' ) ? $name . ( 'Cookie: zz' === $name ? '=' : ' ' ) . 'ZZMARK' . $i : $name . ': ZZMARK' . $i;
}
$marked = $get( '/wmwp-test-server/?utm_source=ZZMARKU&old=ZZMARKO&q=ok', $marks );
$check( 'yes' === $marked['saved'], 'pagina con i dati della richiesta: ' . $marked['saved'] );
preg_match_all( '/ZZMARK\w+/', $marked['body'], $found );
$check( [] === $found[0], 'dati del visitatore nella copia: ' . implode( ', ', $found[0] ) );
$check( 'hit' === $get( '/wmwp-test-server/?q=ok' )['cache'], 'stessa pagina senza i parametri ignorati' );
$check( 'no; visitor-address' === $get( '/wmwp-test-address/', [ 'X-Forwarded-For: 203.0.113.77' ] )['saved'], 'indirizzo del visitatore' );
$check( 'no; visitor-address' === $get( '/wmwp-test-address-real/', [ 'X-Real-IP: 203.0.113.78' ] )['saved'], 'indirizzo del visitatore, scritto da un proxy in X-Real-IP' );
$check( 'no; visitor-address' === $get( '/wmwp-test-address/?q=6', [ 'X-Forwarded-For: 2001:db8::77' ] )['saved'], 'indirizzo IPv6 del visitatore' );
foreach ( [ '::', 'e::a', 'a::b' ] as $i => $address ) {
	$answer = $get( '/wmwp-test-css/?q=' . $i, [ 'X-Forwarded-For: ' . $address ] );
	$check( 'yes' === $answer['saved'], "indirizzo finto {$address}, uguale a un pezzo di CSS: la pagina si salva, " . $answer['saved'] );
}
foreach ( [ 'ZZMARK' => 'none', 'http' => 'none', 'https' => 'https' ] as $sent => $read ) { // phpcs:ignore WordPress.Arrays
	$answer = $get( '/wmwp-test-proto/?q=' . $sent, [ 'X-Forwarded-Proto: ' . $sent ] );
	$check( false !== strpos( $answer['body'], "proto:{$read}." ), "protocollo del proxy «{$sent}»: la pagina legge solo quello che sta nella chiave" );
}
$locked = wp_insert_post( [ 'post_title' => 'Prova cache con password', 'post_status' => 'publish', 'post_password' => 'x' ] ); // phpcs:ignore WordPress.Arrays
$path = (string) wp_parse_url( get_permalink( $locked ), PHP_URL_PATH );
$answer = $get( $path );
$check( 200 === $answer['status'] && 0 === strpos( $answer['saved'], 'no; ' ), "contenuto protetto da password: {$answer['status']} {$answer['saved']}" );
$answer = $get( $path . '?q=old-wordpress' );
$check( 200 === $answer['status'] && 'no; password' === $answer['saved'], "lo stesso con WordPress prima della 6.8, che non chiede di non conservarlo: {$answer['status']} {$answer['saved']}" );
wp_delete_post( $locked, true );
$answer = $get( '/wmwp-test-address/?q=2', [ 'X-Forwarded-For: ZZMARK, 203.0.113.77' ] );
$check( false === strpos( $answer['body'], 'ZZMARK' ) && false !== strpos( $answer['body'], '203.0.113.77' ), 'in X-Forwarded-For restano solo indirizzi' );
$answer = $get( '/wmwp-test-nonce-unused/?q=2', [ 'X-Forwarded-For: x' ] );
$check( 'yes' === $answer['saved'], 'X-Forwarded-For senza senso: la pagina si salva lo stesso, ' . $answer['saved'] );

// I parametri delle campagne non arrivano alla pagina, ma un redirect del sito li porta con sé come senza cache
$answer = $get( '/wmwp-test-redirect/?utm_source=a%20b&old=1&fbclid=2' );
$check( home_url( '/wmwp-test-page/?q=1&utm_source=a%20b&fbclid=2#x' ) === ( $answer['headers']['location'][0] ?? '' ), 'redirect con i parametri di una campagna: ' . ( $answer['headers']['location'][0] ?? '' ) );
$check( home_url( '/wmwp-test-page/?q=1#x' ) === ( $get( '/wmwp-test-redirect/' )['headers']['location'][0] ?? '' ), 'redirect senza parametri di una campagna' );
$check( 'http://altro.test/' === ( $get( '/wmwp-test-redirect-away/?utm_source=a' )['headers']['location'][0] ?? '' ), 'redirect verso un altro sito' );

// Pagine che non si salvano, e una che si salva
foreach ( [ 'cookie' => 'no; cookie', 'private' => 'no; no-store', 'constant' => 'no; no-store', 'stale' => 'no; stale-copy', 'skip' => 'no; missing-data', 'nonce' => 'no; nonce', 'nonce-unused' => 'yes', 'half' => 'no; incomplete', 'footer-half' => 'no; incomplete', 'source-changed' => 'no; source-changed', 'missing' => 'no; status-404' ] as $page => $expected ) { // phpcs:ignore WordPress.Arrays
	$answer = $get( "/wmwp-test-{$page}/" );
	$check( $expected === $answer['saved'], "{$page}: {$answer['cache']}, {$answer['saved']}" );
	$check( ( 'yes' === $expected ? 'hit' : 'miss' ) === $get( "/wmwp-test-{$page}/" )['cache'], "{$page}, seconda visita" );
}
$flushed = $get( '/wmwp-test-flush/' );
$again   = $get( '/wmwp-test-flush/' );
$check( 'hit' === $again['cache'] && $flushed['body'] === $again['body'] && false !== strpos( $again['body'], 'after-flush' ), 'pagina mandata a pezzi: copia intera' );

// Il giorno e i file del sito sono quelli dell'inizio del calcolo
$set( [ 'check' => 0 ] );
$get( '/wmwp-test-code/' );
$check( 'miss' === $get( '/wmwp-test-code/' )['cache'], 'file cambiato durante il calcolo' );
$set();
$get( '/wmwp-test-midnight/' );
$check( 'miss' === $get( '/wmwp-test-midnight/' )['cache'], 'mezzanotte passata durante il calcolo' );
$set();

// Appena dopo un rilascio PHP può usare ancora per qualche secondo i file compilati di prima
$get( '/wmwp-test-page/' );
touch( $base . '/code/a.php', time() - 1800 );
$set( [ 'check' => 0 ] );
$check( 'no; new-code' === $get( '/wmwp-test-page/' )['saved'], 'file appena cambiato: la pagina non si salva' );
sleep( (int) ini_get( 'opcache.revalidate_freq' ) + 3 );
$check( 'yes' === $get( '/wmwp-test-page/' )['saved'], 'poco dopo si salva' );
$set();

// Un'impostazione letta per la prima volta e poi cambiata nel database, senza passare da WordPress
add_option( 'wmwp_test_page_option', 'uno', '', false );
$get( '/wmwp-test-option/' );
$check( 'hit' === $get( '/wmwp-test-option/' )['cache'], 'pagina con un\'impostazione nuova' );
$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->options, [ 'option_value' => 'due' ], [ 'option_name' => 'wmwp_test_page_option' ] );
$set( [ 'check' => 1 ] );
sleep( 2 );
$check( false !== strpos( $get( '/wmwp-test-option/' )['body'], 'option:due' ), 'impostazione cambiata da fuori prima del primo controllo' );
$set();

// Un dato temporaneo che il plugin non conosce: la copia scade con lui
set_transient( 'wmwp_test_unknown', 'a', 3 );
$get( '/wmwp-test-transient/' );
$check( 'hit' === $get( '/wmwp-test-transient/' )['cache'], 'dato temporaneo ancora valido' );
sleep( 4 );
$check( 'miss' === $get( '/wmwp-test-transient/' )['cache'], 'dato temporaneo scaduto' );

// WP-Cron parte anche se tutte le pagine sono pronte
$get( '/wmwp-test-page/' );
wp_schedule_single_event( 1, 'wmwp_test_cron' ); // Il più in ritardo di tutti: parte per primo
wmwp_page_cache_note_cron();
foreach ( glob( $cache . '/cron-last' ) as $file ) {
	unlink( $file );
}
sleep( 1 ); // Le pagine calcolate qui sopra fanno partire WP-Cron dopo la risposta, e ne prendono il lucchetto
delete_transient( 'doing_cron' );
$check( 'hit' === $get( '/wmwp-test-page/' )['cache'], 'pagina pronta con un lavoro in ritardo' );
for ( $i = 0; $i < 60 && ! is_file( $base . '/cron-ran' ); $i++ ) {
	usleep( 100000 );
	clearstatcache();
}
$check( is_file( $base . '/cron-ran' ), 'il lavoro in ritardo parte' );

// Plugin rotto o tolto: il sito risponde, e quando torna le copie di prima non valgono
foreach ( [ 'plugin rotto' => '../../../../..' . $base . '/broken', 'plugin tolto' => 'wmwp-no-plugin' ] as $what => $other ) { // phpcs:ignore WordPress.Arrays
	$before = $get( '/wmwp-test-page/' );
	$answer = $get( '/wmwp-test-page/' );
	$check( 'hit' === $answer['cache'], "{$what}: prima c'è la copia, {$before['cache']} {$before['saved']}, poi {$answer['cache']}; ultimo svuotamento " . wp_json_encode( wmwp_page_cache_read_json( $cache . '/cleared.json' ) ) );
	file_put_contents( $base . '/slug', $other );
	$answer = $get( '/wmwp-test-page/' );
	$check( 200 === $answer['status'] && '' === $answer['cache'] && false !== strpos( $answer['body'], 'xxx' ), "{$what}: il sito risponde" );
	file_put_contents( $base . '/slug', $slug );
	$check( 'miss' === $get( '/wmwp-test-page/' )['cache'], "{$what}: quando torna si ricalcola" );
}

// Un errore nel codice della cache, o un file che manca, non ferma il sito nemmeno a plugin attivo
$copy = sys_get_temp_dir() . '/wmwp-test-copy';
exec( 'mkdir -p ' . escapeshellarg( $copy ) . ' && cd ' . escapeshellarg( WMWP_PATH ) . ' && cp -R index.php includes assets languages templates ' . escapeshellarg( $copy ) . ' && chmod -R a+rX ' . escapeshellarg( $copy ) );
symlink( $copy, WP_PLUGIN_DIR . '/wmwp-test-copy' );
file_put_contents( $base . '/slug', 'wmwp-test-copy' );
file_put_contents( $base . '/plugin', 'wmwp-test-copy/index.php' );
$check( 200 === $get( '/' )['status'], 'copia del plugin: il sito risponde' );
foreach ( [ 'engine' => '<?php function (', 'watch' => null, '' => '<?php function (' ] as $part => $content ) { // phpcs:ignore WordPress.Arrays
	$file  = $copy . '/includes/page-cache' . ( '' === $part ? '' : '-' . $part ) . '.php';
	$right = (string) file_get_contents( $file );
	null === $content ? unlink( $file ) : file_put_contents( $file, $content );
	sleep( 3 );
	foreach ( [ '/', '/wp-login.php' ] as $path ) {
		$answer = $get( $path );
		$check( 200 === $answer['status'] && false !== strpos( $answer['body'], '</html>' ), basename( $file ) . ( null === $content ? ' mancante, ' : ' con un errore, ' ) . $path . ': ' . $answer['status'] );
	}
	file_put_contents( $file, $right );
}

// Plugin non attivo ma con i suoi file ancora lì: la cache si toglie da sola
file_put_contents( $base . '/slug', $slug );
unlink( $base . '/plugin' );
// L'errore di prima ha tolto anche la cartella: la rimette il plugin, qui la prova
is_dir( $cache ) || mkdir( $cache );
chmod( $cache, 0777 );
$set();
$get( '/wmwp-test-page/' );
sleep( 4 );
$get( '/wmwp-test-page/' );
$check( 'hit' === $get( '/wmwp-test-page/' )['cache'], 'prima di spegnere il plugin c\'è la copia' );
for ( $i = 0; $i < 4000; $i++ ) {
	mkdir( "{$cache}/p/zz{$i}" );
	touch( "{$cache}/p/zz{$i}/x" );
}
exec( 'chown -R www-data:www-data ' . escapeshellarg( $cache . '/p' ) );
// Da qui qualunque visita, anche quella di WP-Cron, toglie la cache: le otto di prova partono subito
$plain_dropin  = (string) file_get_contents( $dropin );
$marked_dropin = '<?php // ' . WMWP_PAGE_CACHE_DROPIN_MARK . "\n" . preg_replace( '/^<\?php/', '', $plain_dropin );
file_put_contents( $base . '/plugin', '' );
file_put_contents( $dropin, $marked_dropin );
// La pagina finta sta in advanced-cache.php, e la prima visita lo toglie: chi arriva dopo, come la nona, riceve il 404 di WordPress
$answers = [ ...$many( '/wmwp-test-remote/', 8 ), $get( '/wmwp-test-remote/' ) ];
$whole   = array_filter( $answers, fn( array $answer ): bool => false !== strpos( $answer['body'], '</html>' ) && ( false !== strpos( $answer['body'], 'remote-ok' ) ? 200 : 404 ) === $answer['status'] );
$check( 9 === count( $whole ), 'plugin non attivo, visite insieme che tolgono la cache: ' . wp_json_encode( array_column( $answers, 'status' ) ) );
$check( in_array( 200, array_column( $answers, 'status' ), true ), 'plugin non attivo: la pagina si calcola' );
$check( 404 === $answers[8]['status'], 'plugin non attivo: dopo resta solo WordPress, ' . $answers[8]['status'] );
clearstatcache();
$check( ! is_file( $dropin ) && ! is_dir( $cache ) && [] === glob( $cache . '-*' ), 'plugin non attivo: via advanced-cache.php e le copie' );
$check( '' === $get( '/' )['cache'], 'plugin non attivo: la cache non risponde più' );

// Un impedimento arrivato a cache accesa, qui una object cache persistente: le copie si tolgono invece di restare ferme
unlink( $base . '/plugin' );
mkdir( $cache );
chmod( $cache, 0777 );
$set();
file_put_contents( $dropin, $plain_dropin );
sleep( 3 );
$get( '/wmwp-test-page/' );
$check( 'hit' === $get( '/wmwp-test-page/' )['cache'], 'prima dell\'impedimento c\'è la copia' );
$switch = function ( string $value ) { // Senza passare da update_option(), che qui rimetterebbe i file veri
	$GLOBALS['wpdb']->query( "REPLACE INTO {$GLOBALS['wpdb']->options} (option_name, option_value, autoload) VALUES ('wmwp_page_cache_enabled', '{$value}', 'yes')" ); // phpcs:ignore WordPress.DB
	wp_cache_delete( 'alloptions', 'options' );
};
file_put_contents( $blocker, "<?php // Resto di un test: si può cancellare\nif ( is_dir( '{$base}' ) ) {\n\trequire_once ABSPATH . WPINC . '/cache.php';\n}\n" );
file_put_contents( $dropin, $marked_dropin );
$switch( '1' );
sleep( 3 );
$answer = $get( '/?zz=1' ); // Un parametro non dichiarato: la richiesta arriva a WordPress
$switch( '0' );
clearstatcache();
$check( 200 === $answer['status'] && ! is_file( $dropin ) && ! is_file( $cache . '/conf.json' ), 'impedimento a cache accesa: via advanced-cache.php e le copie, ' . $answer['status'] );

$restore();
if ( $failures ) {
	echo 'FAIL: ' . implode( "\nFAIL: ", $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
