<?php /* wp-package area-map v4 */
/**
 * Mappa delle aree di un overlay (oc:9005). Un tema lo sovrascrive in `wp-package/area-map.php`; il JS
 * (assets/js/area-map.js) cerca le classi `wmwp-area-map__*` e gli attributi `data-wmwp-area*`: un override li tiene.
 *
 * @var list<array{layer_id: int, d: string, lx: int, ly: int, count: ?int, count_text: string, number: string, word: string, detail: string, band_class: string, title: string, title_lang: ?string, description: string, description_html: string, description_lang: ?string, image: ?string, fallback: ?string, alt: string, alt_lang: ?string, author: ?string, credits: ?string, link: ?string, label: string, status: string}> $areas
 * @var array                       $selected Area premuta all'avvio (quella con più percorsi).
 * @var string                      $tag      Etichetta sopra il nome nella card (tema), '' per nessuna.
 * @var string                      $help     Testo d'aiuto dell'elenco (tema), '' per nessuno.
 * @var list<array>                 $bands    Fasce della legenda (vuote senza copia delle tracce).
 * @var string                      $view_box View box dell'SVG.
 * @var array<string, string>       $ids      Id di radice, card, messaggio di stato, fine.
 * @var int                         $heading  Livello del titolo della card.
 * @var string                      $lang     Lingua della pagina.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wmwp_data = [];
foreach ( $areas as $wmwp_area ) {
	$wmwp_data[ $wmwp_area['layer_id'] ] = array_intersect_key( $wmwp_area, array_flip( [ 'title', 'title_lang', 'description_html', 'description_lang', 'image', 'fallback', 'alt', 'alt_lang', 'author', 'credits', 'link', 'number', 'word', 'detail', 'status' ] ) );
}
?>
<div class="wmwp-area-map" id="<?php echo esc_attr( $ids['root'] ); ?>" data-wmwp-area-map>
	<a class="wmwp-area-map__skip" href="#<?php echo esc_attr( $ids['end'] ); ?>"><?php esc_html_e( 'Skip the areas map', 'wp-package' ); ?></a>
	<div class="wmwp-area-map__grid">
		<div class="wmwp-area-map__map">
			<svg class="wmwp-area-map__svg" viewBox="<?php echo esc_attr( $view_box ); ?>" role="group" aria-label="<?php esc_attr_e( 'Areas map', 'wp-package' ); ?>" focusable="false">
				<?php foreach ( $areas as $wmwp_area ) : ?>
					<a href="#<?php echo esc_attr( $ids['card'] ); ?>" role="button" aria-pressed="<?php echo $wmwp_area['layer_id'] === $selected['layer_id'] ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $ids['card'] ); ?>" aria-label="<?php echo esc_attr( $wmwp_area['label'] ); ?>" class="wmwp-area-map__area <?php echo esc_attr( $wmwp_area['band_class'] ); ?>" data-wmwp-area="<?php echo (int) $wmwp_area['layer_id']; ?>"><path d="<?php echo esc_attr( $wmwp_area['d'] ); ?>"/></a>
				<?php endforeach; ?>
				<?php // Numeri dentro le aree: decorativi, nome e numero li dice già il pulsante ?>
				<g class="wmwp-area-map__numbers" aria-hidden="true">
					<?php foreach ( $areas as $wmwp_area ) : ?>
						<?php if ( '' !== $wmwp_area['number'] ) : ?>
							<text x="<?php echo (int) $wmwp_area['lx']; ?>" y="<?php echo (int) $wmwp_area['ly']; ?>"><?php echo esc_html( $wmwp_area['number'] ); ?></text>
						<?php endif; ?>
					<?php endforeach; ?>
				</g>
			</svg>
			<?php if ( $bands ) : ?>
				<ul class="wmwp-area-map__legend" aria-label="<?php esc_attr_e( 'Number of routes per area', 'wp-package' ); ?>">
					<?php foreach ( $bands as $wmwp_band ) : ?>
						<li class="wmwp-area-map__legend-item"><span class="wmwp-area-map__swatch <?php echo esc_attr( (string) $wmwp_band['class'] ); ?>" aria-hidden="true"></span><?php echo esc_html( (string) $wmwp_band['label'] ); ?></li>
					<?php endforeach; ?>
					<li class="wmwp-area-map__legend-item"><span class="wmwp-area-map__swatch wmwp-area-map__swatch--selected" aria-hidden="true"></span><?php esc_html_e( 'selected area', 'wp-package' ); ?></li>
				</ul>
			<?php endif; ?>
		</div>
		<?php wmwp_area_map_template( 'area-map-card.php', compact( 'selected', 'ids', 'heading', 'tag' ) ); ?>
	</div>
	<p class="wmwp-area-map__status" id="<?php echo esc_attr( $ids['status'] ); ?>" role="status" aria-atomic="true"></p>
	<?php wmwp_area_map_template( 'area-map-list.php', compact( 'areas', 'help' ) ); ?>
	<span class="wmwp-area-map__end" id="<?php echo esc_attr( $ids['end'] ); ?>" tabindex="-1"></span>
	<script type="application/json" class="wmwp-area-map__data"><?php echo wp_json_encode( $wmwp_data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); ?></script>
</div>
