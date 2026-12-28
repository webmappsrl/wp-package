<?php
/**
 * Elenco HTML dei termini di una tassonomia con la loro icona (oc:9237). Colori, misure e titolo li decide il tema.
 *
 * @package wp-package
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Una riga per termine: lo spazio dell'icona e il nome. Lo spazio resta vuoto se il termine non ha un'icona o il set dello
 * shard non ce l'ha: nessun ripiego. `role="list"` perché VoiceOver in Safari non annuncia un elenco a cui il CSS toglie i
 * punti; un nome che viene da un'altra lingua porta il suo `lang` (WCAG 3.1.2).
 *
 * @param array<int, array<string, mixed>> $terms       Termini di wmwp_detail_terms(); il tema può prima ritoccarne i nomi.
 * @param string                           $lang        Lingua della pagina.
 * @param string                           $class       Classi del tema in più.
 * @param string                           $labelled_by id del titolo del tema, per dare un nome all'elenco.
 * @return string '' senza termini.
 */
function wmwp_term_list( array $terms, string $lang, string $class = '', string $labelled_by = '' ): string {
	$items = '';
	foreach ( $terms as $term ) {
		$name_lang = $term['lang'] ?? null;
		$items    .= sprintf(
			'<li class="wmwp-terms__item"><span class="wmwp-terms__icon" aria-hidden="true">%1$s</span><span class="wmwp-terms__name"%2$s>%3$s</span></li>',
			wmwp_icon_svg( (string) ( $term['icon_name'] ?? '' ) ),
			null !== $name_lang && $lang !== $name_lang ? ' lang="' . esc_attr( $name_lang ) . '"' : '',
			esc_html( (string) ( $term['name'] ?? '' ) )
		);
	}
	if ( '' === $items ) {
		return '';
	}
	return sprintf(
		'<ul class="%1$s" role="list"%2$s>%3$s</ul>',
		esc_attr( trim( 'wmwp-terms ' . $class ) ),
		'' !== $labelled_by ? ' aria-labelledby="' . esc_attr( $labelled_by ) . '"' : '',
		$items
	);
}
