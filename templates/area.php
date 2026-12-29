<?php
/**
 * Pagina di un'area di un overlay (oc:9120): template minimo del plugin, da sostituire copiandolo in
 * `wp-package/area.php` del tema. `$area` è wmwp_area_current(): type, id (layer id), lang, path, url, urls (lingua →
 * URL), name e description nella lingua con name_lang e description_lang (lingua del testo quando è di ripiego, se no
 * null), description_html (la descrizione con la formattazione, già pulita), photo (url, large per una testata, thumbnail; null senza foto), count (percorsi, null senza copia delle
 * tracce), page e page_url (pagina base), overlay e overlay_label.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$area = wmwp_area_current();
$lang = static function ( ?string $code ): string {
	return null !== $code ? ' lang="' . esc_attr( $code ) . '"' : '';
};

wmwp_template_header();
?>
<main id="main" class="wmwp-detail-page wmwp-area-page">
	<article class="wmwp-detail-page__inner">
		<h1 class="wmwp-detail-page__title"<?php echo $lang( $area['name_lang'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- attributo già escapato ?>><?php echo esc_html( $area['name'] ); ?></h1>
		<?php if ( null !== $area['photo'] ) : ?>
			<img class="wmwp-area-page__photo" src="<?php echo esc_url( $area['photo']['large'] ); ?>" alt="">
		<?php endif; ?>
		<?php if ( '' !== $area['description_html'] ) : ?>
			<div class="wmwp-detail-page__description"<?php echo $lang( $area['description_lang'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- attributo già escapato ?>><?php echo $area['description_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- pulito da wmwp_rich_text() ?></div>
		<?php endif; ?>
		<?php if ( null !== $area['count'] && $area['count'] > 0 ) : ?>
			<?php /* translators: %s: number of routes */ ?>
			<p class="wmwp-area-page__count"><?php echo esc_html( sprintf( _n( '%s route', '%s routes', $area['count'], 'wp-package' ), number_format_i18n( $area['count'] ) ) ); ?></p>
		<?php endif; ?>
		<?php if ( 0 === $area['count'] ) : ?>
			<p class="wmwp-area-page__empty"><?php echo esc_html__( 'There are no routes in this area yet.', 'wp-package' ); ?></p>
		<?php else : ?>
			<?php echo do_shortcode( '[wmwp_tracks_grid id="' . esc_attr( WMWP_AREA_GRID_ID ) . '" area="' . (int) $area['id'] . '"]' ); ?>
		<?php endif; ?>
		<?php if ( '' !== $area['page_url'] ) : ?>
			<?php /* translators: %s: title of the page with all the areas */ ?>
			<p><a href="<?php echo esc_url( $area['page_url'] ); ?>"><?php echo esc_html( sprintf( __( 'Back to %s', 'wp-package' ), get_the_title( $area['page'] ) ) ); ?></a></p>
		<?php endif; ?>
	</article>
</main>
<?php
wmwp_template_footer();
