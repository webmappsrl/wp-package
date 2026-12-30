<?php
/**
 * Test (oc:9252): le copie delle pagine seguono i dati dello shard. Ogni dato si controlla al massimo una volta al minuto, tutti
 * insieme e in 2 secondi al massimo; con lo shard fermo le copie restano valide; una pagina calcolata senza un dato non si salva.
 * Si lancia con: wp eval-file tests/php/page-cache-sources.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Lo shard è un piccolo server locale avviato dal test; le copie stanno in una
 * cartella di prova.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Solo nel container locale (oc:9128), come gli altri test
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

foreach ( [ 'wmwp_page_cache_sources_ok', 'wmwp_page_cache_source', 'wmwp_page_cache_unread', 'wmwp_page_cache_skip', 'wmwp_page_cache_source_state', 'wmwp_page_cache_is_outdated', 'wmwp_app_config_follow' ] as $function ) {
	if ( ! function_exists( $function ) ) {
		echo "FAIL: {$function} non esiste\n";
		exit( 1 );
	}
}

$base = '/dev/shm/wmwp-page-cache-' . getmypid();
define( 'WMWP_PAGE_CACHE_DIR', $base . '/cache' );
mkdir( $base . '/cache', 0755, true );
// Shard finto: risponde con lo stato, il corpo e l'ETag scritti in un file JSON, e conta le richieste
file_put_contents(
	$base . '/server.php',
	'<?php $d = __DIR__; $n = basename( strtok( $_SERVER["REQUEST_URI"], "?" ) );
	file_put_contents( "$d/log", $n . "\n", FILE_APPEND | LOCK_EX );
	$r = json_decode( (string) @file_get_contents( "$d/$n.json" ), true ) ?: [ "status" => 404, "body" => "no" ];
	if ( isset( $r["etag"] ) ) { header( "ETag: " . $r["etag"] ); if ( ( $_SERVER["HTTP_IF_NONE_MATCH"] ?? "" ) === $r["etag"] && 200 === $r["status"] ) { http_response_code( 304 ); exit; } }
	http_response_code( $r["status"] ); echo $r["body"];'
);
$port   = 18000 + getmypid() % 900;
$server = proc_open( [ PHP_BINARY, '-d', 'auto_prepend_file=', '-S', '127.0.0.1:' . $port, $base . '/server.php' ], [ [ 'file', '/dev/null', 'r' ], [ 'file', '/dev/null', 'w' ], [ 'file', '/dev/null', 'w' ] ], $pipes, $base, [ 'PHP_CLI_SERVER_WORKERS' => '6' ] );
// Host che accetta la connessione e non risponde mai
$silent      = stream_socket_server( 'tcp://127.0.0.1:0' );
$silent_url  = 'http://' . stream_socket_get_name( $silent, false );
wmwp_page_cache_unwatch(); // A cache accesa le reti ci sono già, con la configurazione del sito
wmwp_page_cache_watch();
$saved_state = $GLOBALS['wmwp_page_cache'];
$restore     = function () use ( $server, $base, $silent, $saved_state ) {
	exec( 'pkill -P ' . (int) proc_get_status( $server )['pid'] );
	proc_terminate( $server );
	proc_close( $server );
	fclose( $silent );
	remove_all_filters( 'wmwp_live_requests' );
	wmwp_live_reset();
	$GLOBALS['wmwp_page_cache'] = $saved_state;
	exec( 'rm -rf ' . escapeshellarg( $base ) );
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore ) {
		$restore();
		echo 'FAIL: interrotto, ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);
for ( $i = 0; $i < 50 && ! @fsockopen( '127.0.0.1', $port ); $i++ ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
	usleep( 50000 );
}

$url    = fn( string $name ): string => "http://127.0.0.1:{$port}/{$name}";
$answer = function ( string $name, int $status, string $body, ?string $etag = null ) use ( $base ) {
	file_put_contents( "{$base}/{$name}.json", json_encode( array_filter( [ 'status' => $status, 'body' => $body, 'etag' => $etag ], fn( $value ) => null !== $value ) ) ); // phpcs:ignore WordPress.Arrays
};
$asked  = fn( string $name ): int => count( array_keys( file( $base . '/log', FILE_IGNORE_NEW_LINES ) ?: [], $name, true ) );
wmwp_page_cache_write( WMWP_PAGE_CACHE_DIR . '/conf.json', (string) wp_json_encode( [ 'check' => 60, 'shard_hosts' => [ '127.0.0.1' ] ] ) );
wmwp_page_cache_conf( true );
$page = function ( bool $computing = true ) {
	$GLOBALS['wmwp_page_cache']['page']    = $computing;
	$GLOBALS['wmwp_page_cache']['sources'] = [];
	$GLOBALS['wmwp_page_cache']['answers'] = [];
	$GLOBALS['wmwp_page_cache']['skip']    = '';
	wmwp_live_reset();
};
$state   = fn( string $key ) => $GLOBALS['wmwp_page_cache'][ $key ];
$minute  = function ( string $target ) {
	foreach ( [ $target, 'host ' . wp_parse_url( $target, PHP_URL_HOST ) . ':' . wp_parse_url( $target, PHP_URL_PORT ) ] as $name ) {
		$saved = wmwp_page_cache_state( $name );
		if ( $saved ) {
			wmwp_page_cache_state( $name, [ 'tried' => time() - 61 ] + $saved );
		}
	}
};

// La pagina legge un dato: la fonte si raccoglie da sola
$answer( 'a', 200, '{"x":1}', '"one"' );
$page( false );
wp_remote_get( $url( 'a' ) );
$check( [] === $state( 'sources' ), 'fuori dal calcolo di una pagina non si raccolgono fonti' );
$page();
wp_remote_get( $url( 'a' ) );
$sources = $state( 'sources' );
$check( [ $url( 'a' ) ] === array_keys( $sources ) && '"one"' === $sources[ $url( 'a' ) ]['etag'], 'fonte raccolta dalla richiesta' );
$before = $asked( 'a' );
$check( wmwp_page_cache_sources_ok( $sources ) && $before === $asked( 'a' ), 'dato appena letto: nessuna richiesta' );
$minute( $url( 'a' ) );
$check( wmwp_page_cache_sources_ok( $sources ) && wmwp_page_cache_sources_ok( $sources ) && $before + 1 === $asked( 'a' ), 'dato uguale: una richiesta sola in un minuto' );
$check( '"one"' === wmwp_page_cache_source_state( $url( 'a' ) ), 'dopo un 304 l\'impronta è l\'ETag' );
$answer( 'a', 200, '{"x":2}', '"two"' );
$check( wmwp_page_cache_sources_ok( $sources ), 'entro il minuto non si ricontrolla' );
$minute( $url( 'a' ) );
$check( ! wmwp_page_cache_sources_ok( $sources ), 'dato cambiato' );
$check( ! wmwp_page_cache_sources_ok( $sources ), 'dato cambiato, anche alla visita dopo' );

// Un server che comprime cambia l'ETag senza cambiare il dato
$answer( 'gzip', 200, 'x', '"abc"' );
$page();
wmwp_page_cache_source( $url( 'gzip' ), null, 'W/"abc-gzip"' );
$sources = $state( 'sources' );
$minute( $url( 'gzip' ) );
$check( wmwp_page_cache_sources_ok( $sources ), 'stesso ETag con un\'altra compressione' );

// Senza ETag conta il dato, non l'ora in cui è stato generato
$answer( 'b', 200, '{"generated_at":"10:00","data":[1,2]}' );
$page();
wp_remote_get( $url( 'b' ) );
$sources = $state( 'sources' );
$answer( 'b', 200, '{"generated_at":"10:01","data":[1,2]}' );
$minute( $url( 'b' ) );
$check( wmwp_page_cache_sources_ok( $sources ), 'cambia solo generated_at' );
$page();
wmwp_page_cache_source( $url( 'b' ), [ 1, 2 ] );
$check( $sources === $state( 'sources' ), 'il tema dichiara lo stesso dato: stessa impronta' );
$answer( 'b', 200, '{"generated_at":"10:02","data":[1,3]}' );
$minute( $url( 'b' ) );
$check( ! wmwp_page_cache_sources_ok( $sources ), 'cambia il dato' );

// Le ricerche a testo vanno a Elasticsearch, che in ogni risposta scrive quanti millisecondi ha impiegato: non è un dato
$answer( 'search', 200, '{"took":20,"timed_out":false,"hits":[{"id":470}]}' );
$page();
wp_remote_get( $url( 'search' ) );
$sources = $state( 'sources' );
$answer( 'search', 200, '{"took":27,"timed_out":false,"hits":[{"id":470}]}' );
$minute( $url( 'search' ) );
$check( wmwp_page_cache_sources_ok( $sources ), 'ricerca: cambia solo il tempo impiegato' );
$answer( 'search', 200, '{"took":27,"timed_out":false,"hits":[{"id":471}]}' );
$minute( $url( 'search' ) );
$check( ! wmwp_page_cache_sources_ok( $sources ), 'ricerca: cambiano i risultati' );
// «took» è il tempo solo nelle risposte di Elasticsearch, dove c'è anche «timed_out»
$answer( 'other', 200, '{"took":1,"data":[1]}' );
$page();
wp_remote_get( $url( 'other' ) );
$sources = $state( 'sources' );
$answer( 'other', 200, '{"took":2,"data":[1]}' );
$minute( $url( 'other' ) );
$check( ! wmwp_page_cache_sources_ok( $sources ), 'un campo «took» di un altro dato conta' );

// Un dato che non esiste è una risposta: se compare, la pagina si ricalcola
$page();
wp_remote_get( $url( 'later' ) );
$sources = $state( 'sources' );
$check( '' === $state( 'skip' ) && [ $url( 'later' ) ] === array_keys( $sources ), 'dato che non esiste: la pagina si salva' );
$minute( $url( 'later' ) );
$check( wmwp_page_cache_sources_ok( $sources ), 'dato che ancora non esiste' );
$answer( 'later', 200, 'x', '"x"' );
$minute( $url( 'later' ) );
$check( ! wmwp_page_cache_sources_ok( $sources ), 'dato comparso' );

// Shard che risponde con un errore: la copia resta
$answer( 'c', 200, 'x', '"c"' );
$page();
wp_remote_get( $url( 'c' ) );
$sources = $state( 'sources' );
$answer( 'c', 500, 'errore' );
$minute( $url( 'c' ) );
$check( wmwp_page_cache_sources_ok( $sources ), 'errore dello shard' );
$check( ! empty( wmwp_page_cache_state( $url( 'c' ) )['failed'] ), 'l\'errore si vede nello stato' );

// Shard fermo: 2 secondi in tutto, e la visita dopo non aspetta
$silent_sources = [];
for ( $i = 0; $i < 12; $i++ ) {
	$silent_sources[ $silent_url . '/' . $i ] = [ 'etag' => '"x"', 'print' => '"x"' ]; // phpcs:ignore WordPress.Arrays
}
$start = microtime( true );
$check( wmwp_page_cache_sources_ok( $silent_sources ), 'shard fermo: la copia resta' );
$took  = microtime( true ) - $start;
$check( $took > 1 && $took < 2.5, 'shard fermo: 12 dati in 2 secondi, non ' . round( $took, 2 ) );
// Un'altra visita sta già aspettando quell'host, per un'altra pagina: questa usa ciò che sa già
$minute( $silent_url . '/1' );
$busy = wmwp_page_cache_lock( 'ask-' . md5( wmwp_page_cache_host_name( $silent_url . '/1' ) ) );
flock( $busy, LOCK_EX );
$start = microtime( true );
$check( wmwp_page_cache_sources_ok( [ $silent_url . '/1' => [ 'etag' => '"x"', 'print' => '"x"' ] ] ) && microtime( true ) - $start < 0.8, 'shard che un\'altra visita sta aspettando: ' . round( microtime( true ) - $start, 2 ) . ' s' ); // phpcs:ignore WordPress.Arrays
flock( $busy, LOCK_UN );
fclose( $busy );
wmwp_page_cache_state( wmwp_page_cache_host_name( $silent_url . '/1' ), [ 'tried' => time() ] ); // phpcs:ignore WordPress.Arrays
$start = microtime( true );
$check( wmwp_page_cache_sources_ok( $silent_sources + [ $silent_url . '/new' => [ 'etag' => '', 'print' => 'x' ] ] ), 'shard fermo, visita dopo' ); // phpcs:ignore WordPress.Arrays
$check( microtime( true ) - $start < 0.1, 'shard fermo: la visita dopo non aspetta' );
$check( wmwp_page_cache_sources_ok( [ $url( 'gzip' ) => [ 'etag' => '"abc"', 'print' => '"abc"' ] ] ), 'un altro host si controlla lo stesso' ); // phpcs:ignore WordPress.Arrays

// Letture del plugin non riuscite (live.php)
add_filter( 'wmwp_live_requests', '__return_true' );
$answer( 'down', 503, '' );
$page();
wmwp_live_get( $url( 'down' ), [ 'etag' => '"copy"' ] );
$check( '' === $state( 'skip' ) && '"copy"' === ( $state( 'sources' )[ $url( 'down' ) ]['etag'] ?? '' ), 'lettura fallita con una copia: la fonte è la copia' );
$page();
wmwp_live_get( $url( 'down' ), null );
$check( 'missing-data' === $state( 'skip' ), 'lettura fallita senza copia: la pagina non si salva' );
$page();
wmwp_live_get( $silent_url . '/z', null, 1 );
$page_sources = $state( 'sources' );
$GLOBALS['wmwp_page_cache']['skip'] = '';
wmwp_live_get( $silent_url . '/a', [ 'etag' => '"copy"' ] );
wmwp_live_get_many( [ $silent_url . '/b' => [ 'etag' => '"copy"' ] ] );
$check( '' === $state( 'skip' ) && 2 === count( array_diff_key( $state( 'sources' ), $page_sources ) ), 'host già caduto, con una copia: la fonte è la copia' );
wmwp_live_get( $silent_url . '/c', null );
$check( 'missing-data' === $state( 'skip' ), 'host già caduto, senza copia' );
$GLOBALS['wmwp_page_cache']['skip'] = '';
wmwp_live_get_many( [ $silent_url . '/d' => null ] );
$check( 'missing-data' === $state( 'skip' ), 'host già caduto, più dati insieme, senza copia' );

// Lo shard dice che un dato non c'è più e il sito tiene la sua copia: la pagina vale finché lo shard risponde così
$answer( 'gone', 403, '' );
$page();
wmwp_live_get( $url( 'gone' ), [ 'etag' => '"copy"' ] );
wmwp_page_cache_source( $url( 'gone' ), null, '"copy"' );
$sources = $state( 'sources' );
$check( '' === $state( 'skip' ) && wmwp_page_cache_sources_ok( $sources ), 'dato tolto dallo shard, con una copia: la pagina resta valida' );
$minute( $url( 'gone' ) );
$check( wmwp_page_cache_sources_ok( $sources ), 'dato tolto, anche al controllo dopo' );
$page();
wmwp_page_cache_unread( $url( 'gone' ), '"copy"' );
$check( wmwp_page_cache_sources_ok( $state( 'sources' ) ), 'dato tolto: vale anche per la pagina che non l\'ha chiesto' );
$answer( 'gone', 200, 'x', '"back"' );
$minute( $url( 'gone' ) );
$check( ! wmwp_page_cache_sources_ok( $sources ), 'dato tornato: la pagina si ricalcola' );

// Il controllo ha visto un dato più nuovo della copia del sito: chi tiene la copia la rinnova
$answer( 'held', 200, 'x', '"new"' );
$page();
wmwp_page_cache_source( $url( 'held' ), null, '"old"' );
$check( ! wmwp_page_cache_is_outdated( $url( 'held' ) ), 'copia uguale all\'ultimo controllo' );
$minute( $url( 'held' ) );
$check( ! wmwp_page_cache_sources_ok( $state( 'sources' ) ) && wmwp_page_cache_is_outdated( $url( 'held' ) ), 'copia più vecchia dell\'ultimo controllo' );
$check( ! wmwp_page_cache_is_outdated( $url( 'never' ) ), 'dato che la pagina non usa' );
wmwp_live_get( $url( 'held' ), [ 'etag' => '"old"' ] );
wmwp_page_cache_source( $url( 'held' ), null, '"old"' );
$check( wmwp_page_cache_sources_ok( $state( 'sources' ) ), 'dato nuovo che il sito scarta: la pagina resta valida finché lo shard risponde così' );

// Il config.json lo legge ogni pagina, all'avvio: se è cambiato lo rinnova anche una pagina che non lo mostra
$config_url = $url( '5/config.json' );
$filters    = [
	'wmwp_api_urls'                           => fn() => [ 'aws_api' => $url( '' ) ], // phpcs:ignore WordPress.Arrays
	'pre_option_' . WMWP_OPTION_APP_ID        => fn() => 5,
	'pre_option_' . WMWP_APP_CONFIG_OPTION    => fn() => [ 'url' => $config_url, 'config' => [ 'MAP' => [] ], 'etag' => '"old"' ], // phpcs:ignore WordPress.Arrays
];
foreach ( $filters as $name => $filter ) {
	add_filter( $name, $filter, 9999 );
}
remove_all_filters( 'wmwp_live_requests' );
$answer( 'config.json', 200, 'non è un config.json', '"new"' ); // Il sito lo scarta: il test non scrive la copia vera
$page();
$check( [ 'MAP' => [] ] === wmwp_app_config() && 0 === $asked( 'config.json' ), 'config.json letto all\'avvio: solo la copia' ); // phpcs:ignore WordPress.Arrays
add_filter( 'wmwp_live_requests', '__return_true' );
wmwp_app_config_follow();
$check( 0 === $asked( 'config.json' ), 'config.json uguale: la pagina non lo richiede' );
$minute( $config_url );
$check( ! wmwp_page_cache_sources_ok( $state( 'sources' ) ) && 1 === $asked( 'config.json' ), 'config.json cambiato: lo vede il controllo' );
wmwp_app_config_follow();
$check( 2 === $asked( 'config.json' ), 'config.json cambiato: lo rinnova anche una pagina che non lo mostra' );
$check( wmwp_page_cache_sources_ok( $state( 'sources' ) ), 'config.json che il sito scarta: la pagina resta valida' );
$check( 0 === has_action( 'template_redirect', 'wmwp_app_config_follow' ), 'il rinnovo parte da template_redirect' );
foreach ( $filters as $name => $filter ) {
	remove_filter( $name, $filter, 9999 );
}

// Cosa non è una fonte
$page();
wp_remote_get( $url( 'a' ), [ 'headers' => [ 'authorization' => 'Bearer x' ] ] );
$check( [] === $state( 'sources' ) && 'credentials' === $state( 'skip' ), 'dato chiesto con una chiave: il controllo non potrebbe chiederlo, la pagina non si salva' );
$page();
wp_remote_get( $url( 'a' ), [ 'blocking' => false ] );
wp_remote_get( str_replace( '127.0.0.1', 'localhost', $url( 'a' ) ) );
wp_remote_get( str_replace( '127.0.0.1', 'localhost', $url( 'nothing' ) ) );
$check( [] === $state( 'sources' ) && '' === $state( 'skip' ), 'richiesta senza risposta o a un altro sito' );
wp_remote_post( $url( 'a' ) );
$check( 'missing-data' !== $state( 'skip' ) && '' !== $state( 'skip' ), 'una richiesta che scrive nello shard: la pagina non si salva' );
$page();
wmwp_page_cache_skip( 'first' );
wmwp_page_cache_skip( 'second' );
$check( 'first' === $state( 'skip' ), 'conta il primo motivo' );

// A cache spenta le funzioni per il tema non fanno niente
$GLOBALS['wmwp_page_cache'] = null;
wmwp_page_cache_source( $url( 'a' ), 1 );
wmwp_page_cache_unread( $url( 'a' ), '' );
wmwp_page_cache_skip( 'x' );
$check( null === $GLOBALS['wmwp_page_cache'] && '' === wmwp_page_cache_source_state( $url( 'a' ) ) && ! wmwp_page_cache_is_outdated( $url( 'a' ) ), 'cache spenta' );

$restore();
if ( $failures ) {
	echo 'FAIL: ' . implode( "\nFAIL: ", $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
