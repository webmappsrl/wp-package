<?php
/**
 * Test (oc:9252): le copie delle pagine su file (includes/page-cache-engine.php). Una copia vale finché non cambiano generazione,
 * giorno e file del sito, e mai più di 60 minuti; con il disco pieno non resta niente a metà e nessuna copia vecchia torna valida;
 * la pulizia toglie le copie superate e le più vecchie oltre lo spazio massimo.
 * Si lancia con: wp eval-file tests/php/page-cache-store.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Usa una cartella di prova in /dev/shm, che cancella anche dopo un errore: le
 * copie vere del sito non si toccano.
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

foreach ( [ 'wmwp_page_cache_dir', 'wmwp_page_cache_write', 'wmwp_page_cache_lock', 'wmwp_page_cache_clear', 'wmwp_page_cache_code_state', 'wmwp_page_cache_save', 'wmwp_page_cache_load', 'wmwp_page_cache_sweep', 'wmwp_page_cache_previous', 'wmwp_page_cache_hide_mark' ] as $function ) {
	if ( ! function_exists( $function ) ) {
		echo "FAIL: {$function} non esiste\n";
		exit( 1 );
	}
}

$base = '/dev/shm/wmwp-page-cache-' . getmypid();
define( 'WMWP_PAGE_CACHE_DIR', $base . '/cache' );
$remove = function ( string $path ) use ( &$remove ) {
	if ( is_dir( $path ) && ! is_link( $path ) ) {
		array_map( $remove, glob( $path . '/{,.}[!.]*', GLOB_BRACE ) ?: [] );
		rmdir( $path );
	} elseif ( file_exists( $path ) || is_link( $path ) ) {
		unlink( $path );
	}
};
set_exception_handler(
	function ( Throwable $e ) use ( $remove, $base ) {
		$remove( $base );
		echo 'FAIL: interrotto, ' . $e->getMessage() . ' (riga ' . $e->getLine() . ")\n";
		exit( 1 );
	}
);

mkdir( $base . '/code', 0755, true );
$check( ! wmwp_page_cache_write( WMWP_PAGE_CACHE_DIR . '/x', 'x' ) && ! is_dir( WMWP_PAGE_CACHE_DIR ), 'la cartella delle copie non si crea da sola' );
mkdir( WMWP_PAGE_CACHE_DIR );
file_put_contents( $base . '/code/a.php', '<?php // a' );
file_put_contents( $base . '/code/readme.txt', 'x' );
$conf = [
	'timezone'   => 'Europe/Rome',
	'code_paths' => [ $base . '/code' ],
	'check'      => 60,
];
wmwp_page_cache_write( WMWP_PAGE_CACHE_DIR . '/conf.json', (string) wp_json_encode( $conf ) );
$check( $conf === wmwp_page_cache_conf( true ), 'configurazione riletta' );
$check( WMWP_PAGE_CACHE_DIR === wmwp_page_cache_dir(), 'cartella di prova' );

// Generazione
$check( '' === wmwp_page_cache_generation(), 'nessuna generazione all\'inizio' );
wmwp_page_cache_clear( 'prova uno' );
$first = wmwp_page_cache_generation();
wmwp_page_cache_clear( 'prova due' );
$check( '' !== $first && $first !== wmwp_page_cache_generation(), 'svuotare cambia la generazione' );
$cleared = json_decode( (string) file_get_contents( WMWP_PAGE_CACHE_DIR . '/cleared.json' ), true );
$check( 'prova due' === ( $cleared['why'] ?? '' ) && abs( time() - ( $cleared['at'] ?? 0 ) ) < 5 && 2 === ( $cleared['today'] ?? 0 ), 'ora, motivo e numero degli svuotamenti di oggi' );

// Storico: gli ultimi, dal più recente, con ora e motivo
$check( function_exists( 'wmwp_page_cache_clears' ), 'esiste wmwp_page_cache_clears()' );
if ( function_exists( 'wmwp_page_cache_clears' ) ) {
	$check( [ 'prova due', 'prova uno' ] === array_column( wmwp_page_cache_clears(), 'why' ), 'storico dal più recente: ' . wp_json_encode( wmwp_page_cache_clears() ) );
	$check( abs( time() - wmwp_page_cache_clears()[1]['at'] ) < 5, 'con la sua ora' );
	// Quattro richieste che svuotano insieme: lo storico e il conto di oggi le hanno tutte
	$code  = 'define( "ABSPATH", "/" ); define( "WP_CONTENT_DIR", ' . var_export( WP_CONTENT_DIR, true ) . ' ); define( "WMWP_PAGE_CACHE_DIR", ' . var_export( WMWP_PAGE_CACHE_DIR, true ) . ' ); require ' . var_export( WMWP_PATH . 'includes/page-cache-engine.php', true ) . '; for ( $i = 0; $i < 20; $i++ ) { wmwp_page_cache_clear( "insieme" ); }';
	$pipes = [];
	$runs  = array_map( fn() => proc_open( [ PHP_BINARY, '-d', 'auto_prepend_file=', '-r', $code ], [ [ 'file', '/dev/null', 'r' ], [ 'file', '/dev/null', 'w' ], [ 'file', '/dev/null', 'w' ] ], $pipes ), range( 1, 4 ) );
	$ended = array_map( 'proc_close', $runs );
	$count = count( array_keys( array_column( wmwp_page_cache_clears(), 'why' ), 'insieme', true ) );
	$today = json_decode( (string) file_get_contents( WMWP_PAGE_CACHE_DIR . '/cleared.json' ), true )['today'] ?? 0;
	$check( [ 0, 0, 0, 0 ] === $ended && 80 === $count && 82 === $today, "svuotamenti insieme: {$count} nello storico, {$today} oggi, uscite " . wp_json_encode( $ended ) );
	for ( $i = 0; $i < WMWP_PAGE_CACHE_CLEARS_MAX; $i++ ) {
		wmwp_page_cache_clear( 'tanti' );
	}
	$check( WMWP_PAGE_CACHE_CLEARS_MAX === count( wmwp_page_cache_clears() ) && ! in_array( 'prova due', array_column( wmwp_page_cache_clears(), 'why' ), true ), 'non cresce oltre il massimo: ' . count( wmwp_page_cache_clears() ) );
	wmwp_page_cache_clear( "options rovinata\xC3" );
	$check( WMWP_PAGE_CACHE_CLEARS_MAX === count( wmwp_page_cache_clears() ) && 0 === strpos( wmwp_page_cache_clears()[0]['why'], 'options rovinata' ), 'un nome con caratteri rovinati non cancella lo storico' );
	// Un file scritto dalla versione di prima, o rovinato, non rompe niente
	foreach ( [ [ 'at' => 5, 'why' => 'x' ], [ 'recent' => 'x' ], [ 'recent' => [ 'x', [ 1 ], [ 7, 'buono' ] ] ] ] as $case => $written ) {
		file_put_contents( WMWP_PAGE_CACHE_DIR . '/cleared.json', wp_json_encode( $written ) );
		$check( ( 2 === $case ? [ [ 'at' => 7, 'why' => 'buono' ] ] : [] ) === wmwp_page_cache_clears(), "storico illeggibile, caso {$case}: " . wp_json_encode( wmwp_page_cache_clears() ) );
	}
}

// Una copia si rilegge uguale
$key  = hash( 'sha256', 'pagina' );
$html = '<html>' . str_repeat( 'perché ', 500 ) . '</html>';
$meta = function ( array $change = [] ): array {
	return $change + [
		'gen'        => wmwp_page_cache_generation(),
		'hide'       => wmwp_page_cache_hide_mark(),
		'db'         => '',
		'code'       => wmwp_page_cache_code_state(),
		'saved_at'   => time(),
		'day'        => wmwp_page_cache_day(),
		'expires_at' => 0,
		'sources'    => [],
		'uri'        => '/pagina/',
		'headers'    => [ 'Content-Type: text/html; charset=UTF-8' ],
		'refused'    => '',
	];
};
$valid = function ( array $change = [] ) use ( $key, $html, $meta ): bool {
	wmwp_page_cache_save( $key, $meta( $change ), $html );
	return null !== wmwp_page_cache_load( $key );
};
$check( null === wmwp_page_cache_load( $key ), 'nessuna copia prima di salvarla' );
$check( true === wmwp_page_cache_save( $key, $meta(), $html ), 'copia salvata' );
$copy = wmwp_page_cache_load( $key );
$check( null !== $copy && $html === gzdecode( $copy['body'] ), 'stesso HTML' );
$check( [ 'Content-Type: text/html; charset=UTF-8' ] === ( $copy['headers'] ?? null ), 'stesse intestazioni' );
$check( filesize( wmwp_page_cache_file( $key ) ) < strlen( $html ), 'copia compressa' );

// Quando non vale più
$check( ! $valid( [ 'day' => '2000-01-01' ] ), 'dopo la mezzanotte' );
$check( ! $valid( [ 'saved_at' => time() - 3601 ] ), 'dopo 60 minuti la copia non vale più, anche se niente è cambiato' );
$check( $valid( [ 'saved_at' => time() - 3500 ] ), 'prima di 60 minuti' );
$check( ! $valid( [ 'saved_at' => time() + 7200 ] ), 'scritta con l\'orologio avanti di due ore: non dura tre ore' );
$check( $valid( [ 'saved_at' => time() + 2 ] ), 'una differenza di un paio di secondi non conta' );
$check( ! $valid( [ 'expires_at' => time() - 1 ] ), 'scaduta con il suo dato temporaneo' );
$check( ! $valid( [ 'gen' => 'zzz' ] ), 'altra generazione' );
$check( ! $valid( [ 'code' => 'zzz' ] ), 'altri file del sito' );
wmwp_page_cache_save( $key, $meta(), $html );
wmwp_page_cache_clear( 'prova' );
$check( null === wmwp_page_cache_load( $key ), 'dopo uno svuotamento' );
$check( 'cookie' === ( ( $valid( [ 'refused' => 'cookie' ] ) ? wmwp_page_cache_load( $key ) : [] )['refused'] ?? '' ), 'motivo di una pagina che non si salva' );

// La copia di prima: chi arriva mentre si calcola quella nuova la può ricevere, se non c'è un motivo per nasconderla
$superseded = function ( array $change = [], string $why = 'posts' ) use ( $key, $html, $meta ): bool {
	wmwp_page_cache_save( $key, $meta( $change ), $html );
	wmwp_page_cache_clear( $why );
	return null === wmwp_page_cache_load( $key ) && null !== wmwp_page_cache_previous( $key );
};
wmwp_page_cache_clear( 'start' ); // Come all'accensione: nasce il segno
$check( $superseded(), 'dopo una modifica la copia di prima c\'è ancora' );
$check( $html === gzdecode( wmwp_page_cache_previous( $key )['body'] ?? '' ), 'ed è intera' );
wmwp_page_cache_clear( 'posts' );
$check( null !== wmwp_page_cache_previous( $key ), 'anche dopo due modifiche' );
foreach ( [ 'button', 'command', 'start' ] as $why ) {
	$check( ! $superseded( [], $why ), 'svuotata apposta, la copia di prima non si mostra: ' . $why );
}
$check( ! $superseded( [ 'day' => '2000-01-01' ] ), 'copia di ieri' );
$check( ! $superseded( [ 'code' => 'zzz' ] ), 'copia fatta con altri file del sito' );
$check( $superseded( [ 'expires_at' => time() - 1 ] ), 'copia scaduta da poco' );
$check( ! $valid( [ 'saved_at' => time() - 3601 ] ) && null !== wmwp_page_cache_previous( $key ), 'passati i 60 minuti, senza uno svuotamento: chi arriva durante il ricalcolo la riceve ancora' );
// Chi arriva mentre un'altra visita tiene ancora il turno: la copia di prima, o quella nuova se è appena stata scritta
function_exists( 'wmwp_page_cache_wait' ) || require_once WMWP_PATH . 'includes/page-cache-serve.php';
$other = wmwp_page_cache_lock( 'page-' . substr( $key, 0, 3 ) );
flock( $other, LOCK_EX );
ftruncate( $other, 0 );
fwrite( $other, $key . ' ' . time() );
$waits = function () use ( $key ): ?array {
	$waited = false;
	return wmwp_page_cache_wait( wmwp_page_cache_lock( 'page-' . substr( $key, 0, 3 ) ), $key, $waited );
};
$check( $superseded() && isset( $waits()['is_previous'] ), 'durante il calcolo: la copia di prima, detta come tale' );
wmwp_page_cache_save( $key, $meta( [ 'db' => wmwp_page_cache_db_state() ] ), $html );
$check( null !== wmwp_page_cache_find( $key ), 'copia nuova appena scritta' );
$answer = $waits();
$check( null !== $answer && ! isset( $answer['is_previous'] ), 'è quella nuova: non si dice che è di prima' );
flock( $other, LOCK_UN );
$mark = wmwp_page_cache_hide_mark();
unlink( WMWP_PAGE_CACHE_DIR . '/hide' );
$check( '' !== $mark && null === wmwp_page_cache_previous( $key ), 'senza il segno non se ne mostra nessuna' );
wmwp_page_cache_clear( 'start' );
$superseded();
wmwp_page_cache_save( $key, $meta( [ 'refused' => 'cookie' ] ), $html );
$check( null === wmwp_page_cache_previous( $key ) && ! is_file( wmwp_page_cache_file( $key ) ), 'pagina che non si può più salvare: via la copia di prima' );
unlink( wmwp_page_cache_file( $key ) . WMWP_PAGE_CACHE_REFUSED_SUFFIX );
// Lo stesso senza uno svuotamento: la generazione è quella di prima, ma il dato della copia è cambiato
$source = 'http://shard.test/gone';
wmwp_page_cache_state( $source, [ 'tried' => time(), 'print' => 'new' ] );
$changes = [
	'dato dello shard cambiato'  => [ 'sources' => [ $source => [ 'etag' => '', 'print' => 'old' ] ] ], // phpcs:ignore WordPress.Arrays
	'database cambiato da fuori' => [ 'db' => 'zzz' ],
];
foreach ( $changes as $what => $change ) {
	wmwp_page_cache_save( $key, $meta( [ 'db' => wmwp_page_cache_db_state() ] ), $html );
	wmwp_page_cache_save( $key, $meta( $change + [ 'db' => wmwp_page_cache_db_state() ] ), $html );
	wmwp_page_cache_save( $key, $meta( [ 'refused' => 'status-404' ] ), $html );
	$check( ! is_file( wmwp_page_cache_file( $key ) ) && 'status-404' === ( wmwp_page_cache_load( $key )['refused'] ?? '' ), "{$what}, e la pagina non si può più salvare: via la copia di prima" );
	unlink( wmwp_page_cache_file( $key ) . WMWP_PAGE_CACHE_REFUSED_SUFFIX );
}
wmwp_page_cache_save( $key, $meta( [ 'db' => wmwp_page_cache_db_state() ] ), $html );
wmwp_page_cache_save( $key, $meta( [ 'refused' => 'visitor-address' ] ), $html );
$check( null !== wmwp_page_cache_load( $key ) && '' === wmwp_page_cache_load( $key )['refused'], 'una copia ancora valida resta' );

$day = new DateTime( 'now', new DateTimeZone( 'Europe/Rome' ) );
$check( $day->format( 'Y-m-d' ) === wmwp_page_cache_day(), 'giorno nel fuso del sito' );
unlink( wmwp_page_cache_file( $key ) . WMWP_PAGE_CACHE_REFUSED_SUFFIX );
// Scritta da una versione del plugin senza impronta per il browser
file_put_contents( wmwp_page_cache_file( $key ), wp_json_encode( $meta() ) . "\n" . gzencode( $html ) );
$check( null === wmwp_page_cache_load( $key ) && null === wmwp_page_cache_previous( $key ), 'copia senza impronta' );
file_put_contents( wmwp_page_cache_file( $key ), 'rovinata' );
$check( null === wmwp_page_cache_load( $key ), 'copia rovinata' );

// File del sito: al massimo un controllo al minuto, e poi il file cambiato si vede
$age    = function ( string $name ) {
	$state = wmwp_page_cache_state( $name );
	wmwp_page_cache_state( $name, [ 'tried' => time() - 61 ] + $state );
};
$before = wmwp_page_cache_code_state();
touch( $base . '/code/readme.txt', time() - 500 );
$age( 'code' );
$check( $before === wmwp_page_cache_code_state(), 'un file che non crea pagine non conta' );
touch( $base . '/code/a.php', time() - 500 );
$check( $before === wmwp_page_cache_code_state(), 'entro un minuto non si ricontrolla' );
$age( 'code' );
$check( $before !== wmwp_page_cache_code_state(), 'file cambiato' );
$after = wmwp_page_cache_code_state();
file_put_contents( $base . '/code/b.js', 'x' );
$age( 'code' );
$check( $after !== wmwp_page_cache_code_state(), 'file nuovo' );

// Una cartella che non si legge: finché dura le copie non si usano, poi valgono di nuovo
class Wmwp_Test_Closed_Folder {
	/** @var resource|null */
	public $context;
	public function url_stat( string $path, int $flags ): array {
		return [ 'mode' => 040755 ];
	}
	public function dir_opendir( string $path, int $options ): bool {
		return false;
	}
}
stream_wrapper_register( 'wmwpclosed', 'Wmwp_Test_Closed_Folder' );
$after = wmwp_page_cache_code_state();
$paths = wmwp_page_cache_conf()['code_paths'];
wmwp_page_cache_write( WMWP_PAGE_CACHE_DIR . '/conf.json', (string) wp_json_encode( [ 'code_paths' => array_merge( $paths, [ 'wmwpclosed://x' ] ) ] + wmwp_page_cache_conf() ) );
wmwp_page_cache_conf( true );
$age( 'code' );
wmwp_page_cache_state( 'code', [ 'ok' => time() - 100 ] + wmwp_page_cache_state( 'code' ) );
$check( '?' === @wmwp_page_cache_code_state(), 'cartella che non si legge: nessuna impronta' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
$state = wmwp_page_cache_state( 'code' );
$check( ( $state['failed'] ?? 0 ) >= time() - 5 && ( $state['ok'] ?? 0 ) < time() - 50, 'cartella che non si legge: il controllo risulta fallito' );
wmwp_page_cache_write( WMWP_PAGE_CACHE_DIR . '/conf.json', (string) wp_json_encode( [ 'code_paths' => $paths ] + wmwp_page_cache_conf() ) );
wmwp_page_cache_conf( true );
$check( '?' === wmwp_page_cache_code_state(), 'nei primi secondi non si rilegge: non a ogni visita' );
wmwp_page_cache_state( 'code', [ 'tried' => time() - 6 ] + wmwp_page_cache_state( 'code' ) );
$check( $after === wmwp_page_cache_code_state(), 'la cartella torna: si rilegge dopo pochi secondi, senza aspettare il minuto' );

// Lucchetti: uno per volta, e un controllo in corso non fa aspettare
$lock = wmwp_page_cache_lock( 'prova' );
$check( is_resource( $lock ) && flock( $lock, LOCK_EX | LOCK_NB ), 'lucchetto preso' );
$other = wmwp_page_cache_lock( 'prova' );
$check( is_resource( $other ) && ! flock( $other, LOCK_EX | LOCK_NB ), 'lucchetto già preso' );
fclose( $lock );
fclose( $other );

// Pulizia: via le copie di prima dell'ultimo svuotamento, poi le più vecchie finché lo spazio basta
$remove( WMWP_PAGE_CACHE_DIR . '/p' );
wmwp_page_cache_clear( 'prova' );
clearstatcache();
$cleared_at = filemtime( WMWP_PAGE_CACHE_DIR . '/gen' );
$keys       = [];
for ( $i = 0; $i < 6; $i++ ) {
	$keys[ $i ] = hash( 'sha256', 'copia ' . $i );
	wmwp_page_cache_write( wmwp_page_cache_file( $keys[ $i ] ), random_bytes( 100 * 1024 ) );
	touch( wmwp_page_cache_file( $keys[ $i ] ), 0 === $i ? $cleared_at - 60 : $cleared_at + $i );
}
$swept = wmwp_page_cache_sweep( 1024 * 1024 );
$check( [ 'seen' => 6, 'removed' => 0, 'bytes' => 600 * 1024 ] === $swept, 'una copia appena superata resta fino alla pulizia dopo: ' . wp_json_encode( $swept ) );
touch( WMWP_PAGE_CACHE_DIR . '/gen', $cleared_at + 1 ); // Un altro svuotamento: la prima se ne va lo stesso
$swept = wmwp_page_cache_sweep( 1024 * 1024 );
$check( [ 'seen' => 6, 'removed' => 1, 'bytes' => 500 * 1024 ] === $swept, 'tolta solo la copia superata: ' . wp_json_encode( $swept ) );
$swept = wmwp_page_cache_sweep( 300 * 1024 );
$check( [ 'seen' => 5, 'removed' => 3, 'bytes' => 200 * 1024 ] === $swept, 'tolte le più vecchie: ' . wp_json_encode( $swept ) );
$check( ! is_file( wmwp_page_cache_file( $keys[3] ) ) && is_file( wmwp_page_cache_file( $keys[4] ) ) && is_file( wmwp_page_cache_file( $keys[5] ) ), 'restano le più recenti' );

// Il motivo di una pagina non salvata non conta come copia e si toglie dopo un minuto; le copie di ieri non servono più
$remove( WMWP_PAGE_CACHE_DIR . '/p' );
$valid( [ 'refused' => 'cookie' ] );
$check( ! is_file( wmwp_page_cache_file( $key ) ) && 0 === wmwp_page_cache_sweep( 1024 * 1024 )['removed'], 'motivo in un file a parte' );
touch( wmwp_page_cache_file( $key ) . WMWP_PAGE_CACHE_REFUSED_SUFFIX, time() - 61 );
$check( 1 === wmwp_page_cache_sweep( 1024 * 1024 )['removed'], 'motivo vecchio tolto' );
// Uno stato non usato da una settimana se ne va con il suo lucchetto; quello di un dato ancora usato resta
foreach ( [ 'http://shard.test/unused' => 8, 'http://shard.test/used' => 1 ] as $url => $days ) { // phpcs:ignore WordPress.Arrays
	wmwp_page_cache_state( $url, [ 'tried' => time(), 'print' => 'x' ] );
	fclose( wmwp_page_cache_lock( 'source-' . md5( $url ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	touch( WMWP_PAGE_CACHE_DIR . '/src/' . md5( $url ), time() - $days * 86400 );
	touch( WMWP_PAGE_CACHE_DIR . '/lock/source-' . md5( $url ), time() - 30 * 86400 );
	wmwp_page_cache_sweep( 1024 * 1024 );
	clearstatcache();
	$left = [ is_file( WMWP_PAGE_CACHE_DIR . '/src/' . md5( $url ) ), is_file( WMWP_PAGE_CACHE_DIR . '/lock/source-' . md5( $url ) ) ];
	$check( [ $days < 7, $days < 7 ] === $left, "dato usato {$days} giorni fa, stato e lucchetto: " . wp_json_encode( $left ) );
}
// Il fuso si sceglie dall'ora del test, così i due limiti (mezzanotte e 60 minuti) si provano a qualunque ora
$zone = function ( int $hour ): string {
	$offset = $hour - (int) gmdate( 'G' );
	$offset = $offset < -11 ? $offset + 24 : $offset;
	$name   = 0 === $offset ? 'UTC' : 'Etc/GMT' . ( $offset > 0 ? '-' : '+' ) . abs( $offset ); // Nei nomi `Etc` il segno è al contrario
	wmwp_page_cache_write( WMWP_PAGE_CACHE_DIR . '/conf.json', (string) wp_json_encode( [ 'timezone' => $name ] + wmwp_page_cache_conf() ) );
	wmwp_page_cache_conf( true );
	return $name;
};
touch( WMWP_PAGE_CACHE_DIR . '/gen', time() - 30 * 3600 );
$midnight = ( new DateTime( 'today', new DateTimeZone( $zone( 0 ) ) ) )->getTimestamp();
$check( time() - $midnight <= 3601 && $midnight === wmwp_page_cache_cutoff(), 'mezzanotte passata da meno di un\'ora: le copie di prima non valgono più' );
$zone( 12 );
$check( abs( time() - 3600 - wmwp_page_cache_cutoff() ) <= 1, 'a mezzogiorno valgono solo le copie degli ultimi 60 minuti' );
// La durata si sceglie nel pannello; un valore che manca o non ha senso vale 60 minuti
$lasts = function ( $max_age ) use ( $valid ): array {
	wmwp_page_cache_write( WMWP_PAGE_CACHE_DIR . '/conf.json', (string) wp_json_encode( [ 'max_age' => $max_age ] + wmwp_page_cache_conf() ) );
	wmwp_page_cache_conf( true );
	return array_map( fn( int $age ): bool => $valid( [ 'saved_at' => time() - $age, 'expires_at' => 0 ] ), [ 3500, 3700, 28700, 28900 ] );
};
$check( [ true, true, true, false ] === $lasts( 28800 ), 'durata di 8 ore: ' . wp_json_encode( $lasts( 28800 ) ) );
$check( abs( time() - 28800 - wmwp_page_cache_cutoff() ) <= 1, 'riquadro e pulizia seguono la durata scelta' );
$check( [ true, true, true, true ] === $lasts( 86400 ), 'durata di 24 ore' );
foreach ( [ null, 0, -5, 'x', 999999 ] as $wrong ) {
	$check( [ true, false, false, false ] === $lasts( $wrong ), 'durata senza senso, valgono 60 minuti: ' . wp_json_encode( $wrong ) );
}
$lasts( 3600 );
// Il riquadro non conta quelle scadute e la pulizia le toglie, dopo un giro in cui servono ancora a chi aspetta il ricalcolo
$remove( WMWP_PAGE_CACHE_DIR . '/p' );
foreach ( [ 'nuova' => 10, 'scaduta' => 3700 ] as $name => $seconds ) { // phpcs:ignore WordPress.Arrays
	$file = wmwp_page_cache_file( hash( 'sha256', $name ) );
	wmwp_page_cache_write( $file, 'x' );
	touch( $file, time() - $seconds );
}
clearstatcache();
$check( 1 === wmwp_page_cache_status()['pages'], 'il riquadro conta solo la copia che vale: ' . wmwp_page_cache_status()['pages'] );
wmwp_page_cache_write( WMWP_PAGE_CACHE_DIR . '/swept', '0' );
$rounds = [ wmwp_page_cache_sweep( 1024 * 1024 )['removed'], wmwp_page_cache_sweep( 1024 * 1024 )['removed'] ];
$check( [ 0, 1 ] === $rounds, 'la pulizia toglie la copia scaduta al secondo giro: ' . wp_json_encode( $rounds ) );
wmwp_page_cache_write( WMWP_PAGE_CACHE_DIR . '/conf.json', (string) wp_json_encode( [ 'timezone' => 'Europe/Rome' ] + wmwp_page_cache_conf() ) );
wmwp_page_cache_conf( true );
wmwp_page_cache_clear( 'prova' );

// Una cartella che non si legge non ferma la pulizia né il riquadro, e uno svuotamento non riuscito si sa
if ( function_exists( 'posix_seteuid' ) && 0 === posix_geteuid() ) {
	wmwp_page_cache_save( $key, $meta(), $html );
	mkdir( WMWP_PAGE_CACHE_DIR . '/p/zzz', 0700 );
	posix_seteuid( (int) posix_getpwnam( 'www-data' )['uid'] );
	try {
		$swept = wmwp_page_cache_sweep( 1024 * 1024 );
		$check( $swept['seen'] >= 1 && is_int( wmwp_page_cache_status()['pages'] ), 'cartella che non si legge: si passa alla successiva, ' . wp_json_encode( $swept ) );
	} catch ( Throwable $e ) {
		$check( false, 'cartella che non si legge: ' . $e->getMessage() );
	}
	$check( false === wmwp_page_cache_clear( 'prova' ) && null !== wmwp_page_cache_load( $key ), 'svuotamento non riuscito, detto a chi l\'ha chiesto' );
	posix_seteuid( 0 );
	rmdir( WMWP_PAGE_CACHE_DIR . '/p/zzz' );
}
$check( true === wmwp_page_cache_clear( 'prova' ), 'svuotamento riuscito' );

// Disco pieno
wmwp_page_cache_save( $key, $meta(), $html );
$check( null !== wmwp_page_cache_load( $key ), 'copia valida prima del disco pieno' );
$fill = fopen( $base . '/fill', 'w' );
while ( false !== @fwrite( $fill, str_repeat( 'x', 4096 ) ) && ! ( error_get_last() && false !== strpos( error_get_last()['message'], 'No space' ) ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors -- il disco pieno è lo scopo
	continue;
}
$big = hash( 'sha256', 'grande' );
$check( false === @wmwp_page_cache_save( $big, $meta(), bin2hex( random_bytes( 200000 ) ) ), 'con il disco pieno la copia non si salva' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
$check( [] === glob( dirname( wmwp_page_cache_file( $big ) ) . '/' . $big . '*' ), 'nessun file a metà' );
@wmwp_page_cache_clear( 'disco pieno' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
$check( null === wmwp_page_cache_load( $key ), 'con il disco pieno lo svuotamento vale lo stesso' );
fclose( $fill );
unlink( $base . '/fill' );
$check( null === wmwp_page_cache_load( $key ), 'e la copia di prima non torna valida quando c\'è posto' );

$remove( $base );
if ( $failures ) {
	echo 'FAIL: ' . implode( "\nFAIL: ", $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
