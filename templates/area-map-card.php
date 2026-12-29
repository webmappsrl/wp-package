<?php /* wp-package area-map-card v4 */
/**
 * Card dell'area scelta (oc:9005). Il JS la aggiorna con `textContent` sugli elementi `data-wmwp-area-card="…"`:
 * un override li tiene; solo la descrizione è HTML, quello di `description_html` pulito dal server (oc:9257), e sta in un
 * `div` dentro il blocco a cui il tema può mettere un limite di righe. La foto è l'originale caricato in Nova, con la miniatura 400×200 in `data-wmwp-fallback` se
 * l'originale non si carica, e la didascalia come `alt`. Sopra la foto c'è il pulsante «Credits foto» del plugin,
 * sempre presente e nascosto senza autore né crediti, che il JS riempie (oc:9190).
 *
 * @var array                 $selected Area mostrata all'avvio.
 * @var array<string, string> $ids      Id (`card`).
 * @var int                   $heading  Livello del titolo.
 * @var string                $tag      Etichetta sopra il nome (tema), '' per nessuna.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wmwp_lang = fn( ?string $lang ): string => null !== $lang ? ' lang="' . esc_attr( $lang ) . '"' : '';
?>
<section class="wmwp-area-map__card" id="<?php echo esc_attr( $ids['card'] ); ?>" tabindex="-1" aria-labelledby="<?php echo esc_attr( $ids['card'] ); ?>-title">
	<div class="wmwp-area-map__card-media">
		<img class="wmwp-area-map__card-image" data-wmwp-area-card="image"<?php echo null === $selected['image'] ? ' hidden' : ' src="' . esc_url( $selected['image'] ) . '"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url ?><?php echo null === $selected['image'] || null === $selected['fallback'] ? '' : ' data-wmwp-fallback="' . esc_url( $selected['fallback'] ) . '"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url ?> alt="<?php echo esc_attr( $selected['alt'] ); ?>"<?php echo '' !== $selected['alt'] ? $wmwp_lang( $selected['alt_lang'] ?? null ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_attr ?> loading="lazy">
		<span class="wmwp-area-map__card-noimage" data-wmwp-area-card="noimage" <?php echo null === $selected['image'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Image not available', 'wp-package' ); ?></span>
		<?php echo wmwp_photo_credits_html( $selected['author'], $selected['credits'], $ids['card'], true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- markup già escapato ?>
	</div>
	<div class="wmwp-area-map__card-body">
		<?php if ( '' !== $tag ) : ?>
			<span class="wmwp-area-map__card-tag"><?php echo esc_html( $tag ); ?></span>
		<?php endif; ?>
		<h<?php echo (int) $heading; ?> class="wmwp-area-map__card-title" id="<?php echo esc_attr( $ids['card'] ); ?>-title" data-wmwp-area-card="title"<?php echo $wmwp_lang( $selected['title_lang'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributo già con esc_attr ?>><?php echo esc_html( $selected['title'] ); ?></h<?php echo (int) $heading; ?>>
		<p class="wmwp-area-map__card-count"><b class="wmwp-area-map__card-number" data-wmwp-area-card="number"><?php echo esc_html( $selected['number'] ); ?></b> <span data-wmwp-area-card="word"><?php echo esc_html( $selected['word'] ); ?></span><span data-wmwp-area-card="detail"><?php echo esc_html( $selected['detail'] ); ?></span></p>
		<div class="wmwp-area-map__card-description"><div data-wmwp-area-card="description"<?php echo $wmwp_lang( $selected['description_lang'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributo già con esc_attr ?>><?php echo $selected['description_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pulito da wmwp_rich_text_preview() ?></div></div>
		<a class="wmwp-area-map__card-link" data-wmwp-area-card="link"<?php echo null === $selected['link'] ? ' hidden' : ' href="' . esc_url( $selected['link'] ) . '"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url ?>><?php esc_html_e( 'See the routes of the area', 'wp-package' ); ?></a>
	</div>
</section>
