<?php
/**
 * Icone del set IcoMoon dello shard (oc:8969): `<awsApi>/json/icons.json`, il file che lo shard carica da
 * `/icons-upload` e che usano anche Nova (campo icona dei termini) e l'app. Il tema chiede un'icona con il nome che il
 * JSON dello shard porta in `icon_name` e la mostra con il colore del testo (`fill: currentColor`).
 *
 * Il set pesa circa 1 MB: si scarica intero solo per un nome mai chiesto, una volta per richiesta, e nella copia restano
 * solo gli SVG dei nomi già chiesti, con i validatori del file e la versione del plugin (oc:9128). Nella prima icona di
 * una pagina del front-end la copia si controlla con una richiesta condizionale (includes/live.php): con 304 resta,
 * con 200 gli SVG di tutti i nomi si ricalcolano. La copia di un'altra versione del plugin vale come mancante: un
 * rilascio che cambia il calcolo degli SVG vale dalla prima pagina. La scadenza di un giorno serve solo a liberare spazio.
 *
 * @package wp-package
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Copia: version, url, etag, last_modified e gli SVG per nome. Chiave nuova: quella di prima (`wmwp_icons`) aveva una
// scadenza per nome e scade da sola
const WMWP_ICONS_CACHE_KEY = 'wmwp_icons_v2';

/** Indirizzo del set delle icone dello shard ('' senza AWS). */
function wmwp_icons_url(): string {
	$aws = wmwp_configured_api_urls()['aws_api'];
	return '' !== $aws ? $aws . '/json/icons.json' : '';
}

/**
 * Icone del set per nome: name => [ 'paths' => list<string>, 'size' => int ]. Legge il formato IcoMoon «set»
 * (`icons[].paths` + `selection[].name`, o `icons[].tags[0]`) e quello vecchio (`icons[].properties.name` +
 * `icons[].icon.paths`). Null se il JSON non è un set.
 *
 * @return array<string, array{paths: list<string>, size: int}>|null
 */
function wmwp_icons_parse( string $body ): ?array {
	$data = json_decode( $body, true );
	if ( ! is_array( $data ) || ! is_array( $data['icons'] ?? null ) ) {
		return null;
	}
	$size  = (int) ( $data['height'] ?? $data['preferences']['fontPref']['metrics']['emSize'] ?? 1024 );
	$size  = $size > 0 ? $size : 1024;
	$icons = [];
	foreach ( array_values( $data['icons'] ) as $i => $icon ) {
		if ( ! is_array( $icon ) ) {
			continue;
		}
		if ( isset( $icon['properties']['name'] ) ) {
			$name  = (string) $icon['properties']['name'];
			$paths = $icon['icon']['paths'] ?? [];
		} else {
			$name  = (string) ( $data['selection'][ $i ]['name'] ?? $icon['tags'][0] ?? '' );
			$paths = $icon['paths'] ?? [];
		}
		$paths = array_values( array_filter( (array) $paths, 'is_string' ) );
		if ( '' !== $name && $paths ) {
			$icons[ $name ] = [
				'paths' => $paths,
				'size'  => $size,
			];
		}
	}
	return $icons;
}

/**
 * SVG di un'icona del set, decorativo (`aria-hidden`), con il colore del testo.
 *
 * @param array{paths: list<string>, size: int} $icon
 */
function wmwp_icon_svg_build( array $icon ): string {
	$size = (int) $icon['size'];
	$svg  = '<svg class="wmwp-icon" viewBox="0 0 ' . $size . ' ' . $size . '" fill="currentColor" aria-hidden="true" focusable="false">';
	foreach ( $icon['paths'] as $path ) {
		$svg .= '<path d="' . esc_attr( $path ) . '"/>';
	}
	return $svg . '</svg>';
}

/**
 * Copia degli SVG, se è di questa versione del plugin e di questo set; null altrimenti.
 *
 * @return array{version: string, url: string, etag: string, last_modified: string, svgs: array<string, string>}|null
 */
function wmwp_icons_copy(): ?array {
	$copy = get_transient( WMWP_ICONS_CACHE_KEY );
	if ( ! is_array( $copy ) || WMWP_VERSION !== ( $copy['version'] ?? '' ) || wmwp_icons_url() !== ( $copy['url'] ?? '' ) || ! is_array( $copy['svgs'] ?? null ) ) {
		return null;
	}
	return $copy;
}

/**
 * Set intero, scaricato al più una volta per richiesta (anche quando non risponde: gli altri nomi della richiesta non
 * riprovano). Null se non si legge.
 *
 * @return array{icons: array<string, array{paths: list<string>, size: int}>, etag: string, last_modified: string}|null
 */
function wmwp_icons_full_set(): ?array {
	if ( ! array_key_exists( 'icons_set', (array) ( $GLOBALS['wmwp_live'] ?? [] ) ) ) {
		// Il set intero vale anche come controllo della richiesta: le icone dopo non fanno la richiesta condizionale (R9)
		wmwp_live_once( 'icons' );
		$GLOBALS['wmwp_live']['icons_set'] = wmwp_icons_set_from( wmwp_live_get( wmwp_icons_url(), null ) );
	}
	return $GLOBALS['wmwp_live']['icons_set'];
}

/**
 * Set dalla risposta di una lettura: icone e validatori con il 200, null altrimenti.
 *
 * @param array{code: int, body: string, etag: string, last_modified: string} $result Risultato di wmwp_live_get().
 * @return array{icons: array<string, array{paths: list<string>, size: int}>, etag: string, last_modified: string}|null
 */
function wmwp_icons_set_from( array $result ): ?array {
	$icons = 200 === $result['code'] ? wmwp_icons_parse( $result['body'] ) : null;
	return null === $icons ? null : [
		'icons'         => $icons,
		'etag'          => $result['etag'],
		'last_modified' => $result['last_modified'],
	];
}

/**
 * Scrive la copia con gli SVG dei nomi dati, dal set (stringa vuota per un nome che il set non ha).
 *
 * @param list<string>                                                                                    $names
 * @param array{icons: array<string, array{paths: list<string>, size: int}>, etag: string, last_modified: string} $set
 * @return array{version: string, url: string, etag: string, last_modified: string, svgs: array<string, string>}
 */
function wmwp_icons_store( array $names, array $set ): array {
	$svgs = [];
	foreach ( array_unique( $names ) as $name ) {
		$svgs[ $name ] = isset( $set['icons'][ $name ] ) ? wmwp_icon_svg_build( $set['icons'][ $name ] ) : '';
	}
	$copy = [
		'version'       => WMWP_VERSION,
		'url'           => wmwp_icons_url(),
		'etag'          => $set['etag'],
		'last_modified' => $set['last_modified'],
		'svgs'          => $svgs,
	];
	set_transient( WMWP_ICONS_CACHE_KEY, $copy, DAY_IN_SECONDS );
	return $copy;
}

/**
 * SVG di un'icona del set dello shard, decorativo (`aria-hidden`), con il colore del testo; '' se il nome non c'è o il
 * set non risponde. Il nome viene di solito da `icon_name` di un termine nel JSON dello shard.
 */
function wmwp_icon_svg( string $name ): string {
	$name = trim( $name );
	if ( '' === $name || '' === wmwp_icons_url() ) {
		return '';
	}
	$copy = wmwp_icons_copy();
	if ( null !== $copy && wmwp_live_allowed() && wmwp_live_once( 'icons' ) ) {
		$set = wmwp_icons_set_from( wmwp_live_get( wmwp_icons_url(), $copy ) );
		if ( null !== $set ) {
			// Set cambiato: tutti i nomi della copia dal set nuovo, che resta in memoria per i nomi nuovi della pagina
			$GLOBALS['wmwp_live']['icons_set'] = $set;
			$copy                              = wmwp_icons_store( array_keys( $copy['svgs'] ), $set );
		}
	}
	if ( null !== $copy && array_key_exists( $name, $copy['svgs'] ) ) {
		return (string) $copy['svgs'][ $name ];
	}
	$set = wmwp_icons_full_set();
	if ( null === $set ) {
		return '';
	}
	$copy = wmwp_icons_store( array_merge( array_keys( $copy['svgs'] ?? [] ), [ $name ] ), $set );
	return (string) $copy['svgs'][ $name ];
}
