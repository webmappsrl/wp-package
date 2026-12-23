<?php
/**
 * Test (oc:9215): parte della foto di una card da tenere (`image.framing`). wmwp_image_framing_style() dà lo stile in
 * linea dell'immagine; la card lo ha solo con un valore valido, e senza il campo esce identica a prima.
 * Si lancia con: wp eval-file tests/php/image-framing.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Non scrive niente.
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

if ( ! function_exists( 'wmwp_image_framing_style' ) ) {
	echo "FAIL: wmwp_image_framing_style() non trovata\n";
	exit( 1 );
}

$valid = [
	'object-position:30% 10%;transform-origin:30% 10%;scale:1.5' => [ 'x' => 30, 'y' => 10, 'zoom' => 1.5 ],
	'object-position:33.3% 0%;transform-origin:33.3% 0%'         => [ 'x' => 33.3, 'y' => 0, 'zoom' => 1 ],
	'object-position:50% 50%;transform-origin:50% 50%;scale:4'   => [ 'x' => 50, 'y' => 50, 'zoom' => 4 ],
];
// Al massimo due decimali, uguali in PHP e in JavaScript: ogni linguaggio scrive a modo suo i numeri molto piccoli o lunghi
$valid['object-position:33.33% 0%;transform-origin:33.33% 0%;scale:1.1'] = [ 'x' => 100 / 3, 'y' => 1e-7, 'zoom' => 1.1 ];
$valid['object-position:0% 1%;transform-origin:0% 1%']                   = [ 'x' => -0.0, 'y' => 1.0049, 'zoom' => 1.001 ];
$precision = ini_set( 'serialize_precision', '17' ); // come in certi php.ini vecchi, dove 1.1 diventa 1.1000000000000001
foreach ( $valid as $style => $framing ) {
	$check( $style === wmwp_image_framing_style( $framing ), 'atteso «' . $style . '», avuto «' . wmwp_image_framing_style( $framing ) . '»' );
}
ini_set( 'serialize_precision', (string) $precision );

$none = [
	'centro senza ingrandimento' => [ 'x' => 50, 'y' => 50, 'zoom' => 1 ],
	'centro dopo l\'arrotondamento' => [ 'x' => 50.001, 'y' => 49.999, 'zoom' => 1.001 ],
	'null'                       => null,
	'stringa'                    => 'x',
	'vuoto'                      => [],
	'senza x'                    => [ 'y' => 10, 'zoom' => 1 ],
	'senza zoom'                 => [ 'x' => 10, 'y' => 10 ],
	'x 101'                      => [ 'x' => 101, 'y' => 10, 'zoom' => 1 ],
	'y -1'                       => [ 'x' => 10, 'y' => -1, 'zoom' => 1 ],
	'zoom 0.5'                   => [ 'x' => 10, 'y' => 10, 'zoom' => 0.5 ],
	'zoom 5'                     => [ 'x' => 10, 'y' => 10, 'zoom' => 5 ],
	'x testo'                    => [ 'x' => 'a', 'y' => 10, 'zoom' => 1 ],
	'x numero scritto come testo' => [ 'x' => '10', 'y' => 10, 'zoom' => 1 ],
	'x non un numero'            => [ 'x' => NAN, 'y' => 10, 'zoom' => 1 ],
];
foreach ( $none as $name => $framing ) {
	$check( '' === wmwp_image_framing_style( $framing ), $name . ': atteso nessuno stile, avuto «' . wmwp_image_framing_style( $framing ) . '»' );
}

$item  = [
	'title'     => 'Prova',
	'url'       => 'https://example.test/prova/',
	'typeKey'   => 'news',
	'typeLabel' => 'News',
	'image'     => [ 'src' => 'https://example.test/foto.jpg', 'alt' => '' ],
];
$style = function ( array $item ): ?string {
	return 1 === preg_match( '/<img[^>]*\sstyle="([^"]*)"/', wmwp_grid_card_html( $item, 'it' ), $match ) ? $match[1] : null;
};
$plain = wmwp_grid_card_html( $item, 'it' );
$check( false !== strpos( $plain, 'src="https://example.test/foto.jpg"' ), 'la card di prova non ha la foto' );
$check( null === $style( $item ), 'card senza framing: lo style non deve esserci' );
$item['image']['framing'] = [ 'x' => 30, 'y' => 10, 'zoom' => 1.5 ];
$check( 'object-position:30% 10%;transform-origin:30% 10%;scale:1.5' === $style( $item ), 'card con framing: style «' . $style( $item ) . '»' );
$item['image']['framing'] = [ 'x' => 300, 'y' => 10, 'zoom' => 1.5 ];
$check( $plain === wmwp_grid_card_html( $item, 'it' ), 'card con framing non valido: diversa da quella senza' );

echo $failures ? 'FAIL: ' . implode( '; ', $failures ) . "\n" : "PASS\n";
exit( $failures ? 1 : 0 );
