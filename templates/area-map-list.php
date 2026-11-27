<?php /* wp-package area-map-list v1 */
/**
 * Elenco delle aree (oc:9005): l'alternativa testuale alla mappa, in ordine alfabetico, che funziona senza JS. Un'area
 * senza link (0 percorsi, o il tema non dà l'indirizzo) ha solo il nome.
 *
 * @var list<array> $areas Aree della mappa.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wmwp_sorted = $areas;
usort( $wmwp_sorted, fn( array $a, array $b ): int => strcoll( $a['title'], $b['title'] ) );
?>
<details class="wmwp-area-map__list">
	<summary><?php esc_html_e( 'See the areas as a list', 'wp-package' ); ?></summary>
	<ul>
		<?php foreach ( $wmwp_sorted as $wmwp_area ) : ?>
			<li>
				<?php if ( null !== $wmwp_area['link'] ) : ?>
					<a href="<?php echo esc_url( $wmwp_area['link'] ); ?>"<?php echo null !== $wmwp_area['title_lang'] ? ' lang="' . esc_attr( $wmwp_area['title_lang'] ) . '"' : ''; ?>><?php echo esc_html( $wmwp_area['title'] ); ?></a>
				<?php else : ?>
					<span<?php echo null !== $wmwp_area['title_lang'] ? ' lang="' . esc_attr( $wmwp_area['title_lang'] ) . '"' : ''; ?>><?php echo esc_html( $wmwp_area['title'] ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $wmwp_area['count_text'] ) : ?>
					<span class="wmwp-area-map__list-count"><?php echo esc_html( $wmwp_area['count_text'] ); ?></span>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</details>
