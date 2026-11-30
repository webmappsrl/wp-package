<?php /* wp-package area-map-list v2 */
/**
 * Elenco delle aree (oc:9005): l'alternativa testuale alla mappa, in ordine alfabetico, che funziona senza JS. Un'area
 * senza link (0 percorsi, o il tema non dà l'indirizzo) ha solo il nome.
 *
 * @var list<array> $areas Aree della mappa.
 * @var string      $help  Testo d'aiuto sotto il titolo dell'elenco (tema), '' per nessuno.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wmwp_sorted = $areas;
// Senza badare a maiuscole e accenti: strcoll() dipende da LC_COLLATE, che WordPress non imposta (ordine per byte)
usort( $wmwp_sorted, fn( array $a, array $b ): int => strcasecmp( remove_accents( $a['title'] ), remove_accents( $b['title'] ) ) );
?>
<details class="wmwp-area-map__list">
	<summary><?php esc_html_e( 'See the areas as a list', 'wp-package' ); ?></summary>
	<?php if ( '' !== $help ) : ?>
		<p class="wmwp-area-map__list-help"><?php echo esc_html( $help ); ?></p>
	<?php endif; ?>
	<ul>
		<?php foreach ( $wmwp_sorted as $wmwp_area ) : ?>
			<?php
			// Nome e numero nello stesso link; la parola «percorsi» la legge solo lo screen reader
			$wmwp_inner = '<span class="wmwp-area-map__list-name"' . ( null !== $wmwp_area['title_lang'] ? ' lang="' . esc_attr( $wmwp_area['title_lang'] ) . '"' : '' ) . '>' . esc_html( $wmwp_area['title'] ) . '</span>'
				// Senza copia delle tracce (numero vuoto) la parola è «nessun dato», visibile come nella card (R6)
				. ( '' !== $wmwp_area['number'] ? '<b class="wmwp-area-map__list-count">' . esc_html( $wmwp_area['number'] ) . '</b><span class="wmwp-area-map__vh"> ' . esc_html( $wmwp_area['word'] ) . '</span>' : '<span class="wmwp-area-map__list-count">' . esc_html( $wmwp_area['word'] ) . '</span>' );
			?>
			<li>
				<?php if ( null !== $wmwp_area['link'] ) : ?>
					<a class="wmwp-area-map__list-link" href="<?php echo esc_url( $wmwp_area['link'] ); ?>"><?php echo $wmwp_inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- costruito con esc_html ed esc_attr ?></a>
				<?php else : ?>
					<span class="wmwp-area-map__list-link"><?php echo $wmwp_inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- costruito con esc_html ed esc_attr ?></span>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</details>
