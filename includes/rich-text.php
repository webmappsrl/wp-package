<?php
/**
 * Testo ricco dello shard, scritto con l'editor del catasto (oc:9257): completo per una pagina, anteprima per una card,
 * semplice per i meta tag. Restano grassetti, elenchi e allineamento; colori, sfondi e caratteri, che di solito arrivano
 * incollati con il testo, si tolgono: l'aspetto lo decide il tema.
 *
 * @package wp-package
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Tag che separano le parole: dove si tolgono, al loro posto va uno spazio
const WMWP_RICH_TEXT_BLOCKS = 'address|article|aside|blockquote|caption|dd|details|div|dl|dt|figcaption|figure|footer|header|hr|main|nav|pre|section|summary|table|td|th|tr';
// Attributi di un elenco numerato, nelle due forme con i tag
const WMWP_RICH_TEXT_OL = [ 'start' => true, 'reversed' => true ];

/**
 * Testo completo: titoli, paragrafi, elenchi, tabelle, link e immagini, senza codice eseguibile, colori, caratteri, classi e
 * id. Un testo senza blocchi diventa un paragrafo. L'HTML restituito si stampa così com'è.
 */
function wmwp_rich_text( string $html ): string {
	$cell  = [ 'colspan' => true, 'rowspan' => true, 'scope' => true ];
	$image = [ 'src' => true, 'alt' => true, 'width' => true, 'height' => true, 'title' => true ];
	$tags  = array_fill_keys( [ 'blockquote', 'br', 'caption', 'code', 'dd', 'del', 'div', 'dl', 'dt', 'figcaption', 'figure', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'p', 'pre', 's', 'small', 'span', 'sub', 'sup', 'table', 'tbody', 'tfoot', 'thead', 'tr', 'ul' ], [] );
	return wmwp_rich_text_filter(
		$html,
		$tags + [
			'a'   => [ 'href' => true, 'target' => true, 'rel' => true, 'title' => true ],
			'img' => $image,
			'ol'  => WMWP_RICH_TEXT_OL,
			'td'  => $cell,
			'th'  => $cell,
		],
		static fn( string $text ): string => wmwp_rich_text_replace( '#</?(?:address|article|aside|details|footer|header|main|nav|section|summary)\b[^>]*>#i', ' ', $text )
	);
}

/**
 * Anteprima per una card: paragrafi, elenchi, grassetto, corsivo e sottolineato. I titoli diventano righe in grassetto, i
 * link testo; immagini, linee, tabelle e righe vuote non ci sono. L'HTML restituito si stampa così com'è.
 */
function wmwp_rich_text_preview( string $html ): string {
	return wmwp_rich_text_filter(
		$html,
		array_fill_keys( [ 'br', 'p', 'ul' ], [] ) + [ 'ol' => WMWP_RICH_TEXT_OL ],
		static function ( string $text ): string {
			$text = wmwp_rich_text_replace( '#<h[1-6]\b([^>]*)>(.*?)</h[1-6]\s*>#is', '<p$1><strong>$2</strong></p>', $text );
			return wmwp_rich_text_replace( '#</?(?:' . WMWP_RICH_TEXT_BLOCKS . ')\b[^>]*>#i', ' ', $text );
		},
		static function ( string $text ): string {
			// Righe vuote dell'editor, e poi gli elenchi rimasti senza voci: ruberebbero spazio alla card
			foreach ( [ 'p', 'li', 'ul|ol' ] as $names ) {
				$text = wmwp_rich_text_replace( '#<(' . $names . ')\b[^>]*>(?:\s|&nbsp;|&\#160;|\x{00A0}|<br\b[^>]*>|</?(?:strong|b|em|i|u)>)*</\1>#iu', '', $text );
			}
			return trim( wmwp_rich_text_replace( '#>\s+(?=</?(?:p|ul|ol|li)\b)#i', '>', $text ) );
		}
	);
}

/**
 * Testo semplice, per i meta tag e per chi scrive con `esc_html()`: senza tag, entità decodificate, spazi uniti. Fra un
 * blocco e l'altro (paragrafi, voci, titoli, a capo) resta uno spazio.
 */
function wmwp_rich_text_plain( string $html ): string {
	$text = wmwp_rich_text_drop_code( $html );
	if ( wmwp_rich_text_has_tags( $text ) ) {
		$text = wp_strip_all_tags( wmwp_rich_text_replace( '#</?(?:' . WMWP_RICH_TEXT_BLOCKS . '|br|h[1-6]|li|ol|p|ul)\b[^>]*>#i', ' $0', $text ) );
	}
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	return trim( wmwp_rich_text_replace( '/[\s\x{00A0}]+/u', ' ', $text ) );
}

/**
 * Testo dello shard nella lingua della pagina, come wmwp_app_label(), ma una lingua senza parole né immagini vale come
 * mancante: l'editor del catasto lascia `<p></p>` al posto del testo cancellato.
 *
 * @param mixed $value Testi per lingua.
 * @return array{text: string, lang: ?string}
 */
function wmwp_rich_text_pick( $value, string $lang ): array {
	$texts = array_filter(
		is_array( $value ) ? $value : [],
		static fn( $text ): bool => is_string( $text ) && ( '' !== wmwp_rich_text_plain( $text ) || false !== stripos( wmwp_rich_text( $text ), '<img' ) )
	);
	return wmwp_app_label( $texts, $lang );
}

/**
 * Passi comuni alle due forme con i tag: via il codice, solo i tag dell'elenco, solo l'allineamento, tag chiusi.
 *
 * @param array<string, array<string, bool>> $allowed Tag ammessi, con i loro attributi, oltre a quelli di ogni forma.
 * @param callable|null                      $before  Cambia il testo prima della pulizia.
 * @param callable|null                      $after   Cambia il testo pulito.
 */
function wmwp_rich_text_filter( string $html, array $allowed, ?callable $before = null, ?callable $after = null ): string {
	$html = trim( wmwp_rich_text_drop_code( $html ) );
	if ( '' === $html ) {
		return '';
	}
	if ( ! wmwp_rich_text_has_tags( $html ) ) {
		return '<p>' . esc_html( $html ) . '</p>';
	}
	$html     = wmwp_rich_text_encode_attributes( $html );
	$html     = $before ? $before( $html ) : $html;
	$allowed += array_fill_keys( [ 'b', 'em', 'i', 'li', 'strong', 'u' ], [] );
	$allowed  = array_map( static fn( array $attributes ): array => $attributes + [ 'lang' => true, 'style' => true ], $allowed );
	// Un tag chiuso di troppo, o lasciato aperto, cambierebbe il resto della pagina
	$html     = force_balance_tags( wmwp_rich_text_clean_attributes( wp_kses( $html, $allowed ) ) );
	$html     = $after ? $after( $html ) : trim( $html );
	if ( '' === $html || preg_match( '#<(?:blockquote|div|dl|figure|h[1-6]|hr|ol|p|pre|table|ul)\b#i', $html ) ) {
		return $html;
	}
	return '<p>' . $html . '</p>';
}

/** `preg_replace()` che, se la regola non regge un testo troppo grande, lascia il testo com'è invece di perderlo. */
function wmwp_rich_text_replace( string $pattern, string $replacement, string $text ): string {
	return preg_replace( $pattern, $replacement, $text ) ?? $text;
}

/** Toglie commenti, script e stili con il loro contenuto: `wp_kses()` toglie i tag e lascerebbe il codice come testo. */
function wmwp_rich_text_drop_code( string $html ): string {
	return wmwp_rich_text_replace( '#<!--.*?(?:-->|$)|<(script|style|template|title|noscript|iframe|svg|textarea)\b[^>]*>.*?(?:</\1\s*>|$)#is', '', $html );
}

/** Vero se nel testo c'è almeno un tag: «quota < 500 m» non ne ha. */
function wmwp_rich_text_has_tags( string $html ): bool {
	return 1 === preg_match( '#</?[a-z][^>]*>#i', $html );
}

/** Codifica `<` e `>` dentro gli attributi: `wp_kses()` finisce o apre un tag al primo che trova. */
function wmwp_rich_text_encode_attributes( string $html ): string {
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag() ) {
		foreach ( (array) $tags->get_attribute_names_with_prefix( '' ) as $name ) {
			$value = $tags->get_attribute( $name );
			if ( is_string( $value ) && false !== strpbrk( $value, '<>' ) ) {
				$tags->set_attribute( $name, $value );
			}
		}
	}
	return $tags->get_updated_html();
}

/** Di `style` resta il solo allineamento. Un'immagine senza `alt` lo ha vuoto. */
function wmwp_rich_text_clean_attributes( string $html ): string {
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag() ) {
		$style = $tags->get_attribute( 'style' );
		if ( null !== $style ) {
			if ( preg_match( '/(?:^|;)\s*text-align\s*:\s*(center|right|justify)\b/i', (string) $style, $align ) ) {
				$tags->set_attribute( 'style', 'text-align: ' . strtolower( $align[1] ) );
			} else {
				$tags->remove_attribute( 'style' );
			}
		}
		if ( 'IMG' === $tags->get_tag() && null === $tags->get_attribute( 'alt' ) ) {
			$tags->set_attribute( 'alt', '' );
		}
	}
	// L'attributo tolto lascia il suo spazio: `<p >`
	return wmwp_rich_text_replace( '#<([a-z][a-z0-9]*)\s+>#i', '<$1>', $tags->get_updated_html() );
}
