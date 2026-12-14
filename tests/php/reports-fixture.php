<?php
/**
 * Dati di prova delle segnalazioni (oc:9135), per i test `reports-form.php` e `reports-submit.php`: il form
 * `segnalazione` dello schema documentato dal backend (wm-package, docs/resources/Reports.md), con il filtro dei
 * sentieri, un campo per tipo e i limiti dei file.
 *
 * Uso: `require_once __DIR__ . '/reports-fixture.php';` poi `wmwp_test_report_form()`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Form dello schema documentato dal backend (wm-package, docs/resources/Reports.md), con il filtro dei sentieri. */
function wmwp_test_report_form(): array {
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
