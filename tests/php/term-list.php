<?php
/**
 * Test (oc:9237): elenco HTML dei termini con la loro icona, wmwp_term_list(). Una riga per termine con lo spazio
 * dell'icona e il nome; lo spazio resta vuoto se il termine non ha un'icona o il set non ce l'ha; l'elenco è accessibile e
 * senza colori né misure. Il set delle icone è finto (`pre_http_request`).
 * Si lancia con: wp eval-file tests/php/term-list.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. La copia delle icone torna com'era, anche su errore.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Solo nel container locale (oc:9128): i test scrivono nelle option vere del sito, quindi su dev e UAT non partono.
// WMWP_LOCAL_TESTS=1 lo imposta solo l'ambiente locale (per Forestas `compose.local.yml` di wp-forestas)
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

if ( ! function_exists( 'wmwp_term_list' ) ) {
	echo "FAIL: wmwp_term_list() non trovata\n";
	exit( 1 );
}

$aws = 'http://aws.test/wmfe/prova';
$set = [
	'height'    => 1024,
	'icons'     => [ [ 'paths' => [ 'M0 0L10 0Z' ], 'tags' => [ 'txn-uno' ] ] ],
	'selection' => [ [ 'name' => 'txn-uno' ] ],
];
add_filter( 'wmwp_api_urls', fn( $urls ) => array_merge( $urls, [ 'aws_api' => $aws ] ), 99 );
$down = false;
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( $aws, $set, &$down ) {
		if ( 0 !== strpos( $url, $aws . '/' ) ) {
			return $pre;
		}
		return $down ? new WP_Error( 'http_request_failed', 'timeout' ) : [
			'headers'  => [],
			'body'     => wp_json_encode( $set ),
			'response' => [ 'code' => 200, 'message' => '' ],
			'cookies'  => [],
		];
	},
	10,
	3
);

$saved   = get_transient( WMWP_ICONS_CACHE_KEY );
$restore = function () use ( $saved ) {
	delete_transient( WMWP_ICONS_CACHE_KEY );
	if ( false !== $saved ) {
		set_transient( WMWP_ICONS_CACHE_KEY, $saved, DAY_IN_SECONDS );
	}
};
set_exception_handler(
	function ( $error ) use ( $restore ) {
		$restore();
		echo 'FAIL: ' . $error->getMessage() . "\n";
		exit( 1 );
	}
);
delete_transient( WMWP_ICONS_CACHE_KEY );
wmwp_live_reset();

$term  = fn( string $name, string $icon = '', ?string $lang = 'it' ): array => [ 'identifier' => 'x', 'name' => $name, 'lang' => $lang, 'icon_name' => $icon ];
$empty = '<span class="wmwp-terms__icon" aria-hidden="true"></span>';

$check( '' === wmwp_term_list( [], 'it' ), 'elenco vuoto: niente' );

$html = wmwp_term_list( [ $term( 'Uno', 'txn-uno' ), $term( 'Due' ) ], 'it' );
$check( 0 === strpos( $html, '<ul class="wmwp-terms" role="list"><li class="wmwp-terms__item"><span class="wmwp-terms__icon" aria-hidden="true"><svg' ), 'prima voce con il disegno, senza classi né titolo del tema' );
$check( false !== strpos( $html, '</svg></span><span class="wmwp-terms__name">Uno</span></li><li class="wmwp-terms__item">' . $empty . '<span class="wmwp-terms__name">Due</span></li></ul>' ), 'seconda voce senza icona: spazio vuoto e nome' );
$check( false === strpos( $html, 'style=' ), 'nessuno stile nel markup' );

$check( false !== strpos( wmwp_term_list( [ $term( 'Uno', 'txn-manca' ) ], 'it' ), $empty . '<span class="wmwp-terms__name">Uno</span>' ), 'icona che il set non ha: spazio vuoto' );
$check( false !== strpos( wmwp_term_list( [ $term( 'Rocce <b>&' ) ], 'it' ), '>Rocce &lt;b&gt;&amp;</span>' ), 'nome con caratteri HTML' );
$check( false !== strpos( wmwp_term_list( [ $term( 'Zecche' ) ], 'en' ), '<span class="wmwp-terms__name" lang="it">Zecche</span>' ), 'nome in un\'altra lingua marcato' );
$check( false === strpos( wmwp_term_list( [ $term( 'Zecche', '', null ) ], 'en' ), 'lang=' ), 'nome senza lingua: nessun lang' );
$check( 0 === strpos( wmwp_term_list( [ $term( 'Uno' ) ], 'it', 'a b', 'titolo' ), '<ul class="wmwp-terms a b" role="list" aria-labelledby="titolo">' ), 'classi e titolo del tema' );

// Set che non risponde e nessuna copia: le righe restano, con lo spazio vuoto
delete_transient( WMWP_ICONS_CACHE_KEY );
wmwp_live_reset();
$down = true;
$check( false !== strpos( wmwp_term_list( [ $term( 'Uno', 'txn-uno' ) ], 'it' ), $empty . '<span class="wmwp-terms__name">Uno</span>' ), 'set che non risponde: spazio vuoto e nome' );

$restore();
if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
