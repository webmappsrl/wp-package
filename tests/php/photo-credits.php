<?php
/**
 * Test (oc:9190): pulsante «Credits foto» (includes/photo-credits.php). Senza autore né crediti niente pulsante, o con
 * `$always` il contenitore nascosto per lo script; i valori sono scritti come testo; `aria-controls` punta al testo;
 * un campo vuoto è nascosto; le etichette sono tradotte in italiano.
 * Si lancia con: wp eval-file tests/php/photo-credits.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1.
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

// 1. Niente da mostrare
$check( '' === wmwp_photo_credits_html( null, '', 'vuoto' ), 'senza valori: stringa vuota' );
$check( '' === wmwp_photo_credits_html( '  ', null, 'spazi' ), 'solo spazi: stringa vuota' );
$always = wmwp_photo_credits_html( null, null, 'card', true );
$check( 1 === preg_match( '/^<div class="wmwp-credits is-hidden" hidden>/', $always ), 'con $always: contenitore nascosto' );
$check( 2 === substr_count( $always, 'data-wmwp-credits=' ), 'con $always: i due campi ci sono per lo script' );

// 2. Valori scritti come testo, e un campo vuoto nascosto
$html = wmwp_photo_credits_html( '<b>Autore</b> & co', null, 'poi-12' );
$check( str_contains( $html, '&lt;b&gt;Autore&lt;/b&gt; &amp; co' ), 'autore scritto come testo' );
$check( ! str_contains( $html, '<b>Autore' ), 'nessun HTML dai valori' );
$check( 1 === preg_match( '/data-wmwp-credits="author">/', $html ), 'autore visibile' );
$check( 1 === preg_match( '/data-wmwp-credits="credits" hidden>/', $html ), 'crediti vuoti nascosti' );
$check( ! str_contains( $html, 'class="wmwp-credits is-hidden" hidden' ), 'contenitore visibile con un valore' );

// 3. Accessibilità: pulsante chiuso, collegato al testo, con l'etichetta
$check( str_contains( $html, 'aria-expanded="false"' ), 'pulsante chiuso all\'apertura' );
$check( str_contains( $html, 'aria-controls="wmwp-credits-poi-12"' ) && str_contains( $html, 'id="wmwp-credits-poi-12"' ), 'aria-controls uguale all\'id del testo' );
// Nome del pulsante = testo che si vede (WCAG 2.5.3), niente aria-label (scelta del dev del 14/12, oc:9135)
$check( 1 === preg_match( '#<button type="button" class="wmwp-credits__button" aria-expanded="false" aria-controls="wmwp-credits-poi-12"><span [^>]*></span> ' . preg_quote( esc_html__( 'Photo credits', 'wp-package' ), '#' ) . ' <#', $html ) && ! str_contains( $html, 'aria-label' ), 'nome del pulsante dal testo, senza aria-label' );
$check( 3 === substr_count( $html, 'aria-hidden="true"' ), 'tre icone nascoste allo screen reader' );

// 4. Etichette in italiano
switch_to_locale( 'it_IT' );
$it = wmwp_photo_credits_html( 'A', 'B', 'it' );
restore_previous_locale();
foreach ( [ 'Credits foto', 'Autore foto', 'Credits immagine' ] as $label ) {
	$check( str_contains( $it, $label ), "testo italiano «{$label}»" );
}
$check( ! str_contains( $it, 'Mostra/nascondi' ), 'niente «Mostra/nascondi credits foto»' );

// 5. Script e stile accodati
$check( wp_script_is( 'wmwp-photo-credits', 'enqueued' ) && wp_style_is( 'wmwp-photo-credits', 'enqueued' ), 'script e stile accodati' );

if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
exit( 0 );
