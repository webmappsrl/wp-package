<?php
/**
 * Pulsante «Credits foto» (oc:9190): un pulsante sopra la foto che mostra e nasconde autore e crediti, chiuso
 * all'apertura. È l'unico del sito: lo usano la card delle aree del plugin e i template del tema per le foto dello
 * shard (dettagli di percorsi, POI, enti) e per le immagini di WordPress, passando i loro valori.
 *
 * Il plugin dà markup, comportamento e struttura (testo nascosto, icona mostra/nascondi secondo lo stato); aspetto,
 * posizione e icone li dà il tema, con le classi `wmwp-credits*`. Le icone sono `span` vuoti
 * (`wmwp-credits__icon`, `wmwp-credits__show`, `wmwp-credits__hide`) che il tema disegna come vuole.
 *
 * @package wp-package
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTML del pulsante «Credits foto» con autore e crediti di una foto.
 *
 * Niente autore né crediti: stringa vuota; con `$always` il contenitore c'è lo stesso, con `hidden`, per uno script che
 * cambia foto e lo riempie (`wmwpPhotoCredits.update()`, la card delle aree). I valori sono sempre scritti come testo.
 *
 * @param string|null $author  Autore della foto.
 * @param string|null $credits Crediti della foto.
 * @param string      $key     Parte dell'id del testo (`wmwp-credits-<key>`), unica nella pagina.
 * @param bool        $always  Contenitore anche senza valori, nascosto.
 */
function wmwp_photo_credits_html( ?string $author, ?string $credits, string $key, bool $always = false ): string {
	$author  = trim( (string) $author );
	$credits = trim( (string) $credits );
	if ( '' === $author && '' === $credits && ! $always ) {
		return '';
	}
	wp_enqueue_style( 'wmwp-photo-credits' );
	wp_enqueue_script( 'wmwp-photo-credits' );
	$id     = 'wmwp-credits-' . sanitize_html_class( $key );
	$fields = [
		'author'  => [ __( 'Photo author', 'wp-package' ), $author ],
		'credits' => [ __( 'Image credits', 'wp-package' ), $credits ],
	];
	$text = '';
	foreach ( $fields as $name => [ $label, $value ] ) {
		// Ogni campo c'è sempre, nascosto se vuoto: lo script lo riempie quando la foto cambia
		$text .= sprintf(
			' <span data-wmwp-credits="%1$s"%2$s><strong>%3$s</strong> <span class="wmwp-credits__value">%4$s</span></span>',
			esc_attr( $name ),
			'' === $value ? ' hidden' : '',
			esc_html( $label ),
			esc_html( $value )
		);
	}
	// Il nome del pulsante è il testo che si vede, «Credits foto» (WCAG 2.5.3); aperto o chiuso lo dice aria-expanded.
	// Niente aria-label «Mostra/nascondi credits foto», che ripeteva lo stato (scelta del dev del 14/12, oc:9135)
	return sprintf(
		'<div class="wmwp-credits is-hidden"%1$s><button type="button" class="wmwp-credits__button" aria-expanded="false" aria-controls="%2$s"><span class="wmwp-credits__icon" aria-hidden="true"></span> %3$s <span class="wmwp-credits__show" aria-hidden="true"></span><span class="wmwp-credits__hide" aria-hidden="true"></span></button><p class="wmwp-credits__text" id="%2$s">%4$s</p></div>',
		'' === $author && '' === $credits ? ' hidden' : '',
		esc_attr( $id ),
		esc_html__( 'Photo credits', 'wp-package' ),
		$text
	);
}

/** Script e stile del pulsante, accodati solo dalle pagine che lo mostrano. */
function wmwp_register_photo_credits_assets(): void {
	wp_register_style( 'wmwp-photo-credits', WMWP_URL . 'assets/css/photo-credits.css', [], wmwp_asset_version( 'assets/css/photo-credits.css' ) );
	wp_register_script( 'wmwp-photo-credits', WMWP_URL . 'assets/js/photo-credits.js', [], wmwp_asset_version( 'assets/js/photo-credits.js' ), [ 'in_footer' => true, 'strategy' => 'defer' ] );
}
add_action( 'init', 'wmwp_register_photo_credits_assets' );
