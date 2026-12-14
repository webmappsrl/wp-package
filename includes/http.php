<?php
/**
 * Richieste HTTP comuni del plugin.
 *
 * @package wp-package
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Richiesta GET con il JSON della risposta: stato HTTP (0 se la richiesta non è arrivata: rete, timeout), dati
 * decodificati (anche una stringa JSON dentro un JSON, come pois.geojson sul dev; null se non è JSON o lo stato non è
 * 200), risposta grezza, per le intestazioni, e messaggio dell'errore di rete (stringa vuota se la richiesta ha avuto
 * risposta). L'indirizzo si usa com'è: per lo shard passa da wmwp_server_url().
 *
 * @param array<string, string> $headers Intestazioni della richiesta.
 * @return array{code: int, data: array<mixed>|null, response: array<string, mixed>|null, error: string}
 */
function wmwp_http_json( string $url, int $timeout, array $headers = [] ): array {
	$response = wp_remote_get(
		$url,
		[
			'timeout' => $timeout,
			'headers' => $headers,
		]
	);
	if ( is_wp_error( $response ) ) {
		return [
			'code'     => 0,
			'data'     => null,
			'response' => null,
			'error'    => $response->get_error_message(),
		];
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$data = null;
	if ( 200 === $code ) {
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( is_string( $data ) ) {
			$data = json_decode( $data, true );
		}
	}
	return [
		'code'     => $code,
		'data'     => is_array( $data ) ? $data : null,
		'response' => $response,
		'error'    => '',
	];
}

/**
 * POST multipart/form-data con il token del sito (oc:9135, invio delle segnalazioni allo shard). `$fields` sono i
 * campi già nella forma dell'API (`form_id`, `data[<name>]`); `$files` diventa `files[<name>][]`. Risponde con lo
 * stato HTTP (0 se la richiesta non è arrivata), il JSON decodificato per qualunque stato (null se non è JSON), le
 * intestazioni della risposta con il nome in minuscolo e il messaggio dell'errore di rete. Il token non finisce mai
 * nel risultato.
 *
 * @param array<string, scalar>                                          $fields Campi del form.
 * @param array<string, list<array{path:string, name:string, type:string}>> $files  File per nome del campo.
 * @return array{code: int, data: array<mixed>|null, headers: array<string, string>, error: string}
 */
function wmwp_http_post_multipart( string $url, array $fields, array $files, string $bearer, int $timeout ): array {
	$boundary = 'wmwp' . wp_generate_password( 24, false );
	$body     = '';
	foreach ( $fields as $name => $value ) {
		$body .= '--' . $boundary . "\r\n"
			. 'Content-Disposition: form-data; name="' . wmwp_http_multipart_quote( (string) $name ) . "\"\r\n\r\n"
			. (string) $value . "\r\n";
	}
	foreach ( $files as $name => $list ) {
		foreach ( $list as $file ) {
			$content = is_readable( $file['path'] ) ? (string) file_get_contents( $file['path'] ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions -- file temporaneo dell'upload
			$body   .= '--' . $boundary . "\r\n"
				. 'Content-Disposition: form-data; name="files[' . wmwp_http_multipart_quote( (string) $name ) . '][]"; filename="' . wmwp_http_multipart_quote( $file['name'] ) . "\"\r\n"
				. 'Content-Type: ' . ( '' !== $file['type'] ? preg_replace( '/[^\w.+\/-]/', '', $file['type'] ) : 'application/octet-stream' ) . "\r\n\r\n"
				. $content . "\r\n";
		}
	}
	$body    .= '--' . $boundary . "--\r\n";
	$response = wp_remote_post(
		$url,
		[
			'timeout' => $timeout,
			'headers' => [
				'Content-Type'  => 'multipart/form-data; boundary=' . $boundary,
				'Authorization' => 'Bearer ' . $bearer,
				'Accept'        => 'application/json',
			],
			'body'    => $body,
		]
	);
	if ( is_wp_error( $response ) ) {
		return [
			'code'    => 0,
			'data'    => null,
			'headers' => [],
			'error'   => $response->get_error_message(),
		];
	}
	$data    = json_decode( (string) wp_remote_retrieve_body( $response ), true );
	$headers = [];
	foreach ( wp_remote_retrieve_headers( $response ) as $name => $value ) {
		$headers[ strtolower( (string) $name ) ] = is_array( $value ) ? (string) reset( $value ) : (string) $value;
	}
	return [
		'code'    => (int) wp_remote_retrieve_response_code( $response ),
		'data'    => is_array( $data ) ? $data : null,
		'headers' => $headers,
		'error'   => '',
	];
}

/** Nome di un campo o di un file dentro le virgolette di Content-Disposition: niente virgolette né a capo. */
function wmwp_http_multipart_quote( string $value ): string {
	return str_replace( [ '"', "\r", "\n" ], [ '%22', '', '' ], $value );
}
