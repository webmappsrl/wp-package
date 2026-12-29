<?php
/**
 * Test (oc:9252): dalla richiesta alla chiave della copia di una pagina (includes/page-cache-engine.php). Gli stessi filtri in
 * un altro ordine sono la stessa pagina, i parametri delle campagne non contano, con un parametro sconosciuto o per chi è
 * collegato la pagina non passa dalla cache.
 * Si lancia con: wp eval-file tests/php/page-cache-request.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Non scrive niente.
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

if ( ! function_exists( 'wmwp_page_cache_request' ) ) {
	echo "FAIL: wmwp_page_cache_request non esiste\n";
	exit( 1 );
}

$conf    = [
	'list'   => [ 'tag', 'layer' ],
	'text'   => [ 'q', 'pg', 'distance' ],
	'ignore' => [ 'old' ],
	'hosts'  => [ 'site.test' ],
];
$request = function ( string $uri, array $server = [], array $cookies = [], array $change = [] ) use ( $conf ): array {
	$server += [
		'REQUEST_METHOD' => 'GET',
		'HTTP_HOST'      => 'site.test',
		'REQUEST_URI'    => $uri,
	];
	return wmwp_page_cache_request( $server, $cookies, array_merge( $conf, $change ) );
};
$key     = function ( string $uri, array $server = [], array $cookies = [], array $change = [] ) use ( $request ): string {
	$result = $request( $uri, $server, $cookies, $change );
	return isset( $result['bypass'] ) ? 'bypass:' . $result['bypass'] : $result['key'];
};

// Stessi filtri, stessa pagina
$check( 64 === strlen( $key( '/a/' ) ), 'chiave di una pagina senza parametri' );
$check( $key( '/a/?tag=x,y&q=z' ) === $key( '/a/?q=z&tag=y,x,x' ), 'ordine di parametri e valori' );
$check( $key( '/a/?tag=x%2Cy' ) === $key( '/a/?tag=y,%20x' ), 'virgola codificata e spazi' );
$check( $key( '/a/?q=b,a' ) !== $key( '/a/?q=a,b' ), 'il testo cercato non si riordina' );
$check( $key( '/a/?distance=5,5-10' ) !== $key( '/a/?distance=5-10,5' ), 'un cursore con i decimali non si riordina' );
$check( $key( '/a/?tag=x' ) !== $key( '/a/?tag=y' ), 'filtri diversi' );
$check( $key( '/a/?tag=&q=' ) === $key( '/a/' ), 'parametri vuoti' );
$check( $key( '/a/?utm_source=1&fbclid=2&old=3' ) === $key( '/a/' ), 'parametri ignorati' );
$check( $key( '/a/?old[]=3' ) === $key( '/a/' ), 'parametro ignorato scritto come array' );

// L'indirizzo ripulito con cui la pagina si calcola
$clean = $request( '/a/?utm_source=1&tag=y,x&q=due parole' );
$check( '/a/?q=due%20parole&tag=x,y' === ( $clean['uri'] ?? '' ), 'indirizzo ripulito: ' . ( $clean['uri'] ?? '' ) );
$check( 'q=due%20parole&tag=x,y' === ( $clean['query'] ?? '' ), 'query ripulita' );
$check( [ 'q' => 'due parole', 'tag' => 'x,y' ] === ( $clean['get'] ?? null ), 'parametri ripuliti' );

// Quello che la cache non tocca
$check( 'bypass:parameter' === $key( '/a/?foo=1' ), 'parametro non dichiarato' );
$check( 'bypass:parameter' === $key( '/a/?tag[]=x' ), 'parametro come array' );
$check( 'bypass:parameter' === $key( '/a/?q=' . str_repeat( 'a', 501 ) ), 'valore lungo' );
$check( 'bypass:parameter' === $key( '/a/?q=%00' ), 'carattere di controllo' );
$check( 'bypass:parameter' === $key( '/a/?q=%FF' ), 'testo che non è UTF-8' );
$check( 'bypass:method' === $key( '/a/', [ 'REQUEST_METHOD' => 'POST' ] ), 'POST' );
$check( $key( '/a/', [ 'REQUEST_METHOD' => 'HEAD' ] ) === $key( '/a/' ), 'HEAD' );
$check( 'bypass:host' === $key( '/a/', [ 'HTTP_HOST' => 'evil.test' ] ), 'host sconosciuto' );
$check( $key( '/a/', [ 'HTTP_HOST' => 'SITE.test' ] ) === $key( '/a/' ), 'host in maiuscolo' );
foreach ( [ 'wordpress_logged_in_x', 'wp-postpass_x', 'comment_author_x', 'wp-settings-1', 'PHPSESSID' ] as $cookie ) {
	$check( 'bypass:logged-in' === $key( '/a/', [], [ $cookie => '1' ] ), 'cookie ' . $cookie );
}
$check( $key( '/a/', [], [ 'wp-wpml_current_language' => 'en' ] ) === $key( '/a/' ), 'cookie che non riconosce nessuno' );
foreach ( [ '/wp-admin/', '/wp-login.php', '/wp-cron.php', '/wp-json/x', '/blog/wp-json/x', '/blog/wp-admin/', '/xmlrpc.php', '/robots.txt', '/feed/', '/a/feed', '/wp-sitemap.xml', '/sitemap.xml', '/a/foto.jpg' ] as $path ) {
	$check( 'bypass:not-a-page' === $key( $path ), $path );
}
foreach ( [ '/a//b/', '/a/../b/', '/.git/', '/' . str_repeat( 'a', 301 ), '/a%00/', '/<b>/' ] as $path ) {
	$check( 'bypass:path' === $key( $path ), 'percorso strano ' . substr( $path, 0, 20 ) );
}

$check( 0 !== strpos( $key( '/news/robots-in-montagna/' ), 'bypass' ), 'una pagina che comincia come robots.txt' );

// Un parametro che una pagina sola non legge più
$on = [ 'ignore_on' => [ 'tag' => [ '/news/' ] ] ];
$check( $key( '/news/?tag=x&q=a', [], [], $on ) === $key( '/news/?q=a', [], [], $on ), 'parametro ritirato da una pagina' );
$check( $key( '/news/page/2/?tag=x', [], [], $on ) === $key( '/news/page/2/', [], [], $on ), 'parametro ritirato, seconda pagina della lista' );
$check( $key( '/news?tag=x', [], [], $on ) === $key( '/news', [], [], $on ), 'parametro ritirato, indirizzo senza barra' );
$check( $key( '/events/?tag=x', [], [], $on ) !== $key( '/events/', [], [], $on ), 'parametro ancora letto dalle altre pagine' );
$check( $key( '/news-old/?tag=x', [], [], $on ) !== $key( '/news-old/', [], [], $on ), 'pagina con un nome che comincia allo stesso modo' );
$check( $key( '/events/', [], [], $on ) !== $key( '/events/' ), 'elenco per pagina cambiato, chiave diversa' );

// Cookie di accesso con un nome scelto dal sito in wp-config.php
$check( 'bypass:logged-in' === $key( '/a/', [], [ 'my_login' => '1' ], [ 'cookies' => [ 'my_login' ] ] ), 'cookie di accesso con un altro nome' );
$check( $key( '/a/', [], [ 'my_login' => '1' ] ) === $key( '/a/' ), 'cookie che non riguarda l\'accesso' );

// La chiave contiene tutto quello con cui la pagina si calcola
$check( $key( '/a/' ) !== $key( '/b/' ), 'percorsi diversi' );
$check( $key( '/a/' ) !== $key( '/a/', [ 'HTTP_X_FORWARDED_PROTO' => 'https' ] ), 'http e https separati' );
// WordPress crede a `HTTPS`, che wp-config.php può ricavare dal proxy: un'intestazione scritta in un altro modo, che wp-config.php
// non riconosce, ha una copia sua e non sporca quella buona
$check( $key( '/a/', [ 'HTTPS' => 'on', 'HTTP_X_FORWARDED_PROTO' => 'https' ] ) !== $key( '/a/', [ 'HTTP_X_FORWARDED_PROTO' => 'HTTPS' ] ), 'https detto solo dal proxy' );
$check( $key( '/a/', [ 'HTTPS' => 'off' ] ) === $key( '/a/', [ 'HTTP_X_FORWARDED_PROTO' => 'zzz' ] ), 'protocollo inventato' );
$check( $key( '/a/', [], [], [ 'text' => [ 'q' ] ] ) !== $key( '/a/' ), 'elenco cambiato, chiave diversa' );
$check( $key( '/a/', [], [], [ 'max_bytes' => 5 ] ) === $key( '/a/' ), 'il resto della configurazione non cambia la chiave' );

// Il server chiama sé stesso per indirizzo, ma chiede il certificato del sito: alcuni rifiutano un nome diverso da quello di Host
function_exists( 'wmwp_page_cache_own_ssl' ) || require_once WMWP_PATH . 'includes/page-cache-serve.php';
$check( function_exists( 'wmwp_page_cache_own_ssl' ) && 'site.test' === ( wmwp_page_cache_own_ssl( 'site.test:8443' )['peer_name'] ?? '' ), 'nome del sito nella chiamata di WP-Cron' );

// Le funzioni per i temi ci sono anche a cache rotta: stanno nel file che non dipende dagli altri
foreach ( [ 'is_computing', 'source', 'unread', 'depends_on_option', 'skip', 'source_state', 'facet_params', 'data_print' ] as $name ) {
	$check( 'page-cache-api.php' === basename( (string) ( new ReflectionFunction( 'wmwp_page_cache_' . $name ) )->getFileName() ), 'funzione per i temi: ' . $name );
}

if ( $failures ) {
	echo 'FAIL: ' . implode( "\nFAIL: ", $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
