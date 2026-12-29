<?php
/**
 * Test (oc:9257): testo ricco dello shard, scritto con l'editor del catasto (Nova): completo, anteprima, semplice, e scelta
 * della lingua che salta i testi vuoti dell'editor. Non scrive nel database.
 * Si lancia con: wp eval-file wp-content/plugins/wp-package/tests/php/rich-text.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Solo nel container locale (oc:9128): WMWP_LOCAL_TESTS=1 lo imposta solo `compose.local.yml` di wp-forestas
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

// Il testo inglese di un'area di produzione: scritte chiare su fondo scuro, incollate con il testo
$dark  = '<p style="text-align: left;"><span style="color: rgba(255, 255, 255, 0.93); background-color: rgb(31, 31, 31);">South by the <strong><em>Campidano plain</em></strong></span></p>';
$clean = wmwp_rich_text( $dark );
$check( false !== strpos( $clean, '<strong><em>Campidano plain</em></strong>' ), 'completo: grassetto e corsivo restano: ' . $clean );
$check( ! preg_match( '/style=|color|background/', $clean ), 'completo: nessun colore né sfondo: ' . $clean );
$hex = wmwp_rich_text( '<p style="text-align: center; color: #fff; background: #000; font-size: 30px" class="x" id="y"><font color="red" face="Arial">x</font></p>' );
$check( false !== strpos( $hex, 'style="text-align: center"' ) && ! preg_match( '/#fff|#000|30px|red|Arial|class|id=/', $hex ), 'completo: allineamento sì, colori, caratteri, classi e id no: ' . $hex );
$full = '<h2>Titolo</h2><p>vai <a href="https://x.test">qui</a> <u>sotto</u></p><hr><ol><li>uno</li></ol>';
$check( 1 === preg_match( '#^<h2>Titolo</h2><p>vai <a href="https://x\.test">qui</a> <u>sotto</u></p><hr ?/?><ol><li>uno</li></ol>$#', wmwp_rich_text( $full ) ), 'completo: titoli, link, sottolineati, linee ed elenchi: ' . wmwp_rich_text( $full ) );
$check( false !== strpos( wmwp_rich_text( '<p><img src="https://x.test/a.jpg"></p>' ), 'alt=""' ), 'immagine senza alt: alt vuoto' );
$check( false !== strpos( wmwp_rich_text( '<p><img src="https://x.test/a.jpg" alt="Il lago"></p>' ), 'alt="Il lago"' ), 'immagine con alt: resta' );

// Testo senza tag: un paragrafo, con `<` e `&` leggibili
$check( '<p>quota &lt; 500 m, A &amp; B</p>' === wmwp_rich_text( 'quota < 500 m, A & B' ), 'testo semplice: un paragrafo: ' . wmwp_rich_text( 'quota < 500 m, A & B' ) );
$check( '<p>Monti <b>alti</b></p>' === wmwp_rich_text( 'Monti <b>alti</b>' ) && '<p>Monti <b>alti</b></p>' === wmwp_rich_text_preview( 'Monti <b>alti</b>' ), 'testo con soli tag in linea: un paragrafo' );
$check( '' === wmwp_rich_text( '' ) && '' === wmwp_rich_text_preview( " \n" ) && '' === wmwp_rich_text_plain( '' ), 'testo vuoto: stringa vuota' );

// Testo malevolo: niente di eseguibile, e nessun resto di script, stile o commento
$evil = '<p>a<img src=x onerror=alert(1)><a href="javascript:alert(1)" onclick=x>l</a></p><script>alert(2)</script><iframe src=//e></iframe><svg onload=alert(3)></svg><style>p{}</style><!--<script>--><p>fine</p>';
foreach ( [ 'wmwp_rich_text', 'wmwp_rich_text_preview', 'wmwp_rich_text_plain' ] as $form ) {
	$safe = $form( $evil );
	$check( ! preg_match( '/script|onerror|onclick|onload|iframe|svg|alert\(2\)|p\{\}|&lt;!--|<!--/i', $safe ) && false !== strpos( $safe, 'fine' ), $form . ': testo malevolo ripulito: ' . $safe );
}

// Anteprima: titoli in grassetto, link come testo, senza linee, immagini, tabelle e paragrafi vuoti
$preview = wmwp_rich_text_preview( '<h2 style="color:red">Titolo</h2><p>vai <a href="https://x.test">qui</a><img src="https://x.test/a.jpg"></p><p></p><p>&nbsp;<br></p><hr><ul><li>uno</li></ul>' );
$check( '<p><strong>Titolo</strong></p><p>vai qui</p><ul><li>uno</li></ul>' === $preview, 'anteprima: ' . $preview );
$check( false !== strpos( wmwp_rich_text_preview( $dark ), '<strong><em>Campidano plain</em></strong>' ) && ! preg_match( '/span|color/', wmwp_rich_text_preview( $dark ) ), 'anteprima: grassetto e corsivo, niente colori' );

// Testo semplice: le parole di blocchi diversi non si incollano, entità decodificate
$plain = wmwp_rich_text_plain( '<p>uno<br>riga</p><ul><li>due</li><li>tre</li></ul><h2>Titolo</h2><p>testo</p>' );
$check( 'uno riga due tre Titolo testo' === $plain, 'semplice: spazi fra i blocchi: ' . $plain );
$check( 'A & B < C' === wmwp_rich_text_plain( '<p>A &amp; B&nbsp;&lt; C</p>' ), 'semplice: entità decodificate: ' . wmwp_rich_text_plain( '<p>A &amp; B&nbsp;&lt; C</p>' ) );
$check( 'Altopiani calcarei...' === wmwp_rich_text_plain( 'Altopiani <b>calcarei</b>...' ), 'semplice: i tag in linea non aggiungono spazi' );

// HTML rotto: un tag chiuso di troppo o lasciato aperto non esce dal blocco della pagina
$check( '<p>a</p><p>b</p>' === str_replace( '> <', '><', wmwp_rich_text( '<p>a</p></div></section><p>b</p>' ) ), 'chiusure di troppo: ' . wmwp_rich_text( '<p>a</p></div></section><p>b</p>' ) );
$check( '<p><strong>a</strong></p>' === wmwp_rich_text_preview( '<div><strong>a' ), 'anteprima, tag aperti chiusi: ' . wmwp_rich_text_preview( '<div><strong>a' ) );
$nested = '<ul><li><p>a</p><ul><li><p>b</p></li></ul></li><li>c</li></ul>';
$check( $nested === wmwp_rich_text( $nested ) && $nested === wmwp_rich_text_preview( $nested ), 'elenchi annidati intatti: ' . wmwp_rich_text( $nested ) );
$glued = wmwp_rich_text( '<p>x</p><text<textarea></textarea>area>resto' );
$check( false === stripos( $glued, '<textarea' ), 'nessun textarea aperto: ' . $glued );
// Solo i tag di un testo: niente moduli, video, né gli attributi con cui il plugin riconosce i suoi elementi
$other = wmwp_rich_text( '<p data-wmwp="link" hidden>a <button>b</button><video autoplay src="https://x.test/v.mp4"></video></p>' );
$check( '<p>a b</p>' === $other, 'tag e attributi fuori dall\'elenco: ' . $other );
$table = '<table><tbody><tr><td colspan="2">a</td><td>b</td></tr></tbody></table>';
$check( $table === wmwp_rich_text( $table ), 'tabella intatta: ' . wmwp_rich_text( $table ) );
// Un `>` dentro un attributo non taglia il tag
$greater = wmwp_rich_text( '<p>a<img alt="x > y" src="https://x.test/a.jpg">b</p>' );
$check( 1 === preg_match( '#^<p>a<img [^>]*alt="x &gt; y"[^>]*>b</p>$#', $greater ), 'attributo con «>»: ' . $greater );
$less = wmwp_rich_text( '<p><img alt="a <b" src="https://x.test/a.jpg">b</p>' );
$check( 1 === preg_match( '#^<p><img [^>]*alt="a &lt;b"[^>]*>b</p>$#', $less ), 'attributo con «<»: ' . $less );
$check( '<p>uno due</p>' === preg_replace( '/\s+/', ' ', str_replace( [ '<p> ', ' </p>' ], [ '<p>', '</p>' ], wmwp_rich_text( '<section>uno</section><section>due</section>' ) ) ), 'completo: blocchi fuori dall\'elenco, parole separate: ' . wmwp_rich_text( '<section>uno</section><section>due</section>' ) );
$check( '<ol start="3"><li>tre</li></ol>' === wmwp_rich_text_preview( '<ol start="3"><li>tre</li></ol>' ), 'anteprima: numero di partenza di un elenco' );
// Blocchi che l'anteprima non ha: le parole non si incollano
$check( '<p>a</p>uno due' === wmwp_rich_text_preview( '<p>a</p>uno<hr>due' ) && 'Uno Due' === wmwp_rich_text_plain( '<details><summary>Uno</summary>Due</details>' ), 'linea e blocchi richiudibili: ' . wmwp_rich_text_preview( '<p>a</p>uno<hr>due' ) );
// Un testo troppo grande per una regola non sparisce
$huge = wmwp_rich_text_preview( '<p>' . str_repeat( '&nbsp; ', 6000 ) . 'fine</p>' );
$check( false !== strpos( $huge, 'fine' ), 'testo enorme: resta (' . strlen( $huge ) . ' byte)' );

// Lingua: i testi vuoti dell'editor non contano, un testo con la sola immagine sì
foreach ( [ '', '<p></p>', '<p style="text-align: left;"></p>', '<p>&nbsp;</p>', '<p><br></p>', null ] as $empty ) {
	$pick = wmwp_rich_text_pick( [ 'en' => $empty, 'it' => 'Testo' ], 'en' );
	$check( [ 'text' => 'Testo', 'lang' => 'it' ] === $pick, 'inglese vuoto (' . wp_json_encode( $empty ) . '): italiano con la sua lingua: ' . wp_json_encode( $pick ) );
}
$check( null === wmwp_rich_text_pick( [ 'en' => 'Text', 'it' => 'Testo' ], 'en-us' )['lang'] && 'Text' === wmwp_rich_text_pick( [ 'en' => 'Text', 'it' => 'Testo' ], 'en-us' )['text'], 'lingua con la regione: il testo inglese' );
$check( null === wmwp_rich_text_pick( [ 'en' => '<p><img src="https://x.test/a.jpg"></p>', 'it' => 'Testo' ], 'en' )['lang'], 'inglese con la sola immagine: resta l\'inglese' );
$check( [ 'text' => '', 'lang' => null ] === wmwp_rich_text_pick( null, 'it' ) && [ 'text' => '', 'lang' => null ] === wmwp_rich_text_pick( [ 'it' => '<p></p>' ], 'it' ), 'nessun testo: vuoto' );

if ( $failures ) {
	echo 'FAIL: ' . implode( "\nFAIL: ", $failures ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- test da riga di comando
	exit( 1 );
}
echo "PASS\n";
