<?php
/**
 * Dati di prova dei form dello shard (oc:9135, oc:9179), per i test `forms-form.php` e `forms-submit.php`: il form
 * `segnalazione` dello schema documentato dal backend (wm-package, docs/resources/Reports.md), con il filtro dei
 * sentieri, un campo per tipo e i limiti dei file; e il form `recensione` con i voti a stelle (oc:9179).
 *
 * Uso: `require_once __DIR__ . '/forms-fixture.php';` poi `wmwp_test_form()` o `wmwp_test_review_form()`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Form dello schema documentato dal backend (wm-package, docs/resources/Reports.md), con il filtro dei sentieri. */
function wmwp_test_form(): array {
	return [
		'id'     => 'segnalazione',
		'label'  => [ 'it' => 'Segnala un problema', 'en' => 'Report a problem' ],
		'fields' => [
			[ 'name' => 'sentiero', 'type' => 'reportable', 'model' => 'ec_track', 'label' => [ 'it' => 'Sentiero', 'en' => 'Trail' ], 'filter' => [ 'taxonomy' => 'route-type', 'terms' => [ 'route-type-trail' ] ] ],
			[ 'name' => 'comune', 'type' => 'text', 'label' => [ 'it' => 'Comune' ], 'autocomplete' => 'address-level2' ],
			[ 'name' => 'email', 'type' => 'email', 'required' => true, 'label' => [ 'it' => 'La tua email', 'en' => 'Your email' ] ],
			[ 'name' => 'tipo', 'type' => 'select', 'label' => [ 'it' => 'Tipo' ], 'values' => [ [ 'value' => 'frana', 'label' => [ 'it' => 'Frana', 'en' => 'Landslide' ] ], [ 'value' => 'segnaletica', 'label' => [ 'it' => 'Segnaletica' ] ] ] ],
			[ 'name' => 'messaggio', 'type' => 'textarea', 'required' => true, 'label' => [ 'it' => 'Descrizione' ] ],
			[ 'name' => 'foto', 'type' => 'file', 'label' => [ 'it' => 'Foto' ], 'accept' => [ 'jpg', 'png', 'pdf' ], 'max_files' => 5, 'max_size_kb' => 10240 ],
			[ 'name' => 'privacy', 'type' => 'checkbox', 'required' => true, 'label' => [ 'it' => 'Ho letto l\'informativa sulla privacy', 'en' => 'I have read the privacy policy' ], 'url' => [ 'it' => 'https://example.org/privacy', 'en' => 'https://example.org/en/privacy' ] ],
		],
	];
}

/** Form delle recensioni: sentiero obbligatorio, un voto obbligatorio e due facoltativi, di cui uno su 3 stelle. */
function wmwp_test_review_form(): array {
	return [
		'id'     => 'recensione',
		'label'  => [ 'it' => 'Valuta la tua esperienza', 'en' => 'Rate your experience' ],
		'fields' => [
			[ 'name' => 'sentiero', 'type' => 'reportable', 'model' => 'ec_track', 'required' => true, 'label' => [ 'it' => 'Sentiero', 'en' => 'Trail' ], 'filter' => [ 'taxonomy' => 'route-type', 'terms' => [ 'route-type-trail' ] ] ],
			[ 'name' => 'overall', 'type' => 'rating', 'required' => true, 'label' => [ 'it' => 'Valutazione generale', 'en' => 'General rating' ] ],
			[ 'name' => 'easy_to_follow', 'type' => 'rating', 'max' => 5, 'label' => [ 'it' => 'Facile da seguire', 'en' => 'Easy to follow' ] ],
			[ 'name' => 'dangers', 'type' => 'rating', 'max' => 3, 'label' => [ 'it' => 'Pericoli da considerare', 'en' => 'Dangers to watch out for' ] ],
			[ 'name' => 'author_name', 'type' => 'text', 'autocomplete' => 'nickname', 'label' => [ 'it' => 'Il tuo nome o nickname (visibile sul sito)', 'en' => 'Your name or nickname (visible on the site)' ] ],
			[ 'name' => 'text', 'type' => 'textarea', 'label' => [ 'it' => 'La tua recensione', 'en' => 'Your review' ] ],
		],
	];
}
