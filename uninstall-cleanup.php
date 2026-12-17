<?php
/**
 * Cosa cancella l'eliminazione del plugin (uninstall.php), in un file a parte perché i test possano controllare
 * l'elenco senza lanciare l'eliminazione, che cancella anche lo storico dei percorsi. All'eliminazione il plugin non è
 * caricato: nomi delle option scritti per esteso, come in `includes/detail-history.php`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wmwp_uninstall_options' ) ) {
	/**
	 * Option del plugin cancellate in ogni sito.
	 *
	 * @return list<string>
	 */
	function wmwp_uninstall_options(): array {
		return [
			'wmwp_detail_paths_db_version',
			'wmwp_detail_paths_seed_pending',
			'wmwp_detail_paths_failed_at',
			'wmwp_poi_search_copy',
			'wmwp_tracks_copy',
			// oc:9018
			'wmwp_app_config_v2',
			'wmwp_app_config_failed_at',
			'wmwp_app_overlays_v1',
			'wmwp_app_overlay_layers_v1',
			'wmwp_poi_layers_v1',
			'wmwp_detail_legacy_done',
			'wmwp_detail_legacy_failed',
			// oc:9005: senza copia queste option darebbero dati vecchi dopo una reinstallazione (gli hook di
			// cancellazione della copia non girano, il plugin non è caricato)
			'wmwp_area_map_paths_v1',
			'wmwp_tracks_counts_v1',
			'wmwp_poi_selections_v1',
			// oc:9076: data ed esito dell'ultimo indice accettato, che il pannello di aggiornamento mostrerebbe senza la
			// copia; gli intervalli scelti sono impostazioni e restano, come le altre
			'wmwp_data_tracks_at',
			'wmwp_data_tracks_result',
			// oc:9128: copia di pois.geojson, validatori degli overlay, lucchetto delle letture dal front-end e la
			// generazione dei controlli dei dettagli rimasta da una 0.11.0
			'wmwp_detail_pois_copy_v1',
			'wmwp_app_overlay_state_v1',
			'wmwp_live_lock',
			'wmwp_detail_check_generation',
			// oc:9135: ultimo invio e ultimo errore dei form, e i due segreti, che non devono restare nei dump
			// del database dopo l'eliminazione; chiave del sito di reCAPTCHA e soglia sono impostazioni e restano
			'wmwp_reports_status',
			'wmwp_recaptcha_secret_key',
			'wmwp_reports_token',
		];
	}

	/**
	 * Prefissi dei transient del plugin cancellati in ogni sito (oc:9005: overlay delle aree scelto e non trovato;
	 * oc:9128: copie delle icone, `wmwp_icons` della 0.11.0 e `wmwp_icons_v2`; oc:9135: lasciapassare dei
	 * form e avvisi dello schema già scritti nel log; oc:9179: pausa delle letture delle recensioni).
	 *
	 * @return list<string>
	 */
	function wmwp_uninstall_transient_prefixes(): array {
		return [ 'wmwp_area_map_missing_', 'wmwp_icons', 'wmwp_form_ticket_', 'wmwp_form_logged_', 'wmwp_reviews_' ];
	}

	/**
	 * Prefissi delle option cancellate in ogni sito: le copie delle recensioni sono una per percorso (oc:9179).
	 *
	 * @return list<string>
	 */
	function wmwp_uninstall_option_prefixes(): array {
		return [ 'wmwp_reviews_' ];
	}

	/** Cancella le option con un prefisso dal sito corrente. */
	function wmwp_uninstall_delete_options( string $prefix ): void {
		global $wpdb;
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ) as $name ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			delete_option( $name );
		}
	}

	/** Cancella i transient con un prefisso, valore e scadenza, dalla tabella delle option del sito corrente. */
	function wmwp_uninstall_delete_transients( string $prefix ): void {
		global $wpdb;
		foreach ( [ '_transient_', '_transient_timeout_' ] as $kind ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $kind . $prefix ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}
}
