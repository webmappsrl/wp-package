<?php
/**
 * Comando WP-CLI della cache delle pagine (oc:9252): gli stessi pulsanti del riquadro, per quando il pannello non si apre.
 * Caricato solo con WP-CLI.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cache delle pagine.
 */
class WMWP_Page_Cache_Command {

	/**
	 * Accende la cache delle pagine.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wmwp page-cache on
	 */
	public function on(): void {
		$reasons = wmwp_page_cache_blockers();
		if ( $reasons ) {
			WP_CLI::error( implode( ' ', $reasons ) );
		}
		update_option( WMWP_PAGE_CACHE_OPTION, '1' );
		if ( ! wmwp_page_cache_has_dropin() ) {
			WP_CLI::error( 'File della cache non scritti in wp-content: controlla i permessi.' );
		}
		WP_CLI::success( 'Cache delle pagine accesa.' );
	}

	/**
	 * Spegne la cache delle pagine e cancella le copie.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wmwp page-cache off
	 */
	public function off(): void {
		update_option( WMWP_PAGE_CACHE_OPTION, '0' );
		wmwp_page_cache_remove(); // Anche se l'interruttore era già spento
		WP_CLI::success( 'Cache delle pagine spenta.' );
	}

	/**
	 * Svuota la cache: ogni pagina si ricalcola alla visita successiva.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wmwp page-cache clear
	 */
	public function clear(): void {
		if ( ! wmwp_page_cache_is_enabled() ) {
			WP_CLI::error( 'La cache delle pagine è spenta.' );
		}
		if ( ! wmwp_page_cache_clear( 'command' ) ) {
			WP_CLI::error( 'Cache non svuotata: questo utente non può scrivere nella sua cartella.' );
		}
		WP_CLI::success( 'Cache svuotata.' );
	}

	/**
	 * Mostra lo stato della cache: se funziona, quante pagine ci sono, quando e perché si è svuotata.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Formato dell'uscita: table, csv, json, yaml.
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp wmwp page-cache status
	 *
	 * @param list<string>          $args
	 * @param array<string, string> $assoc_args
	 */
	public function status( array $args, array $assoc_args ): void {
		$status = [
			'enabled'  => wmwp_page_cache_is_enabled() ? 'yes' : 'no',
			'stopped'  => wmwp_page_cache_is_stopped() ? 'yes' : 'no',
			'blockers' => implode( ' ', wmwp_page_cache_blockers() ),
		] + wmwp_page_cache_status();
		$rows   = [];
		foreach ( $status as $field => $value ) {
			$is_date = is_int( $value ) && preg_match( '/_(at|ok|failed|changed)$/', $field );
			$rows[]  = [
				'field' => $field,
				'value' => $is_date ? wp_date( 'Y-m-d H:i:s', $value ) : (string) $value,
			];
		}
		WP_CLI\Utils\format_items( $assoc_args['format'] ?? 'table', $rows, [ 'field', 'value' ] );
	}
}
