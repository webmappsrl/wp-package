<?php /* wp-package area-map-card v1 */
/**
 * Card dell'area scelta (oc:9005). Il JS la aggiorna con `textContent` sugli elementi `data-wmwp-area-card="…"`:
 * un override li tiene.
 *
 * @var array                 $selected Area mostrata all'avvio.
 * @var array<string, string> $ids      Id (`card`).
 * @var int                   $heading  Livello del titolo.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wmwp_lang = fn( ?string $lang ): string => null !== $lang ? ' lang="' . esc_attr( $lang ) . '"' : '';
?>
<section class="wmwp-area-map__card" id="<?php echo esc_attr( $ids['card'] ); ?>" tabindex="-1" aria-labelledby="<?php echo esc_attr( $ids['card'] ); ?>-title">
	<div class="wmwp-area-map__card-media">
		<img class="wmwp-area-map__card-image" data-wmwp-area-card="image"<?php echo null === $selected['image'] ? ' hidden' : ' src="' . esc_url( $selected['image'] ) . '"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url ?> alt="" loading="lazy">
		<span class="wmwp-area-map__card-noimage" data-wmwp-area-card="noimage" <?php echo null === $selected['image'] ? '' : 'hidden'; ?>><?php esc_html_e( 'Image not available', 'wp-package' ); ?></span>
	</div>
	<div class="wmwp-area-map__card-body">
		<h<?php echo (int) $heading; ?> class="wmwp-area-map__card-title" id="<?php echo esc_attr( $ids['card'] ); ?>-title" data-wmwp-area-card="title"<?php echo $wmwp_lang( $selected['title_lang'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributo già con esc_attr ?>><?php echo esc_html( $selected['title'] ); ?></h<?php echo (int) $heading; ?>>
		<p class="wmwp-area-map__card-count" data-wmwp-area-card="count"><?php echo esc_html( $selected['count_text'] ); ?></p>
		<p class="wmwp-area-map__card-description" data-wmwp-area-card="description"<?php echo $wmwp_lang( $selected['description_lang'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attributo già con esc_attr ?>><?php echo esc_html( $selected['description'] ); ?></p>
		<a class="wmwp-area-map__card-link" data-wmwp-area-card="link"<?php echo null === $selected['link'] ? ' hidden' : ' href="' . esc_url( $selected['link'] ) . '"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- esc_url ?>><?php esc_html_e( 'See the routes of the area', 'wp-package' ); ?></a>
	</div>
</section>
