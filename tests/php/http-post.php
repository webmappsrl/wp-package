<?php
/**
 * Test (oc:9135): POST multipart allo shard. Corpo con i campi e i file nella forma dell'API delle segnalazioni
 * (`data[<name>]`, `files[<name>][]`), intestazioni con il Bearer, dati decodificati anche per 422 e 429, intestazioni
 * della risposta, errore di rete. Lo shard non si chiama mai: risposte finte con pre_http_request.
 * Si lancia con: wp eval-file tests/php/http-post.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Solo nel container locale (oc:9128), come gli altri test del plugin
if ( '1' !== getenv( 'WMWP_LOCAL_TESTS' ) ) {
	echo "FAIL: test non lanciato, manca WMWP_LOCAL_TESTS=1: i test girano solo nel container locale\n";
	exit( 1 );
}

$failures = [];
$check    = function ( bool $ok, string $what ) use ( &$failures ) {
	if ( ! $ok ) {
		$failures[] = $what;
	}
};

if ( ! function_exists( 'wmwp_http_post_multipart' ) ) {
	echo "FAIL: wmwp_http_post_multipart non esiste\n";
	exit( 1 );
}

$fake = null;
$sent = null;
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$fake, &$sent ) {
		$sent = [ 'args' => $args, 'url' => $url ];
		return $fake;
	},
	10,
	3
);
$reply = function ( int $code, string $body, array $headers = [] ): array {
	return [
		'headers'  => $headers,
		'body'     => $body,
		'response' => [ 'code' => $code, 'message' => '' ],
		'cookies'  => [],
		'filename' => null,
	];
};

$file = tempnam( sys_get_temp_dir(), 'wmwp' );
file_put_contents( $file, "contenuto-del-file\x00\x01" );
$fields = [ 'form_id' => 'segnalazione', 'data[email]' => 'utente@example.test', 'data[messaggio]' => 'Albero caduto' ];
$files  = [ 'foto' => [ [ 'path' => $file, 'name' => 'a.jpg', 'type' => 'image/jpeg' ] ] ];

// 1. Corpo e intestazioni
$fake   = $reply( 201, '{"id":5}' );
$result = wmwp_http_post_multipart( 'https://shard.test/api/app/1/reports', $fields, $files, 'tok', 60 );
$body   = (string) ( $sent['args']['body'] ?? '' );
$type   = (string) ( $sent['args']['headers']['Content-Type'] ?? '' );
$check( 'POST' === ( $sent['args']['method'] ?? '' ) && 'https://shard.test/api/app/1/reports' === ( $sent['url'] ?? '' ), 'POST all\'indirizzo dato' );
$check( 1 === preg_match( '/^multipart\/form-data; boundary=(\S+)$/', $type, $m ), 'Content-Type multipart con boundary' );
$check( 'Bearer tok' === ( $sent['args']['headers']['Authorization'] ?? '' ) && 'application/json' === ( $sent['args']['headers']['Accept'] ?? '' ), 'Bearer e Accept JSON' );
$check( false !== strpos( $body, 'name="form_id"' ) && false !== strpos( $body, "segnalazione\r\n" ), 'campo form_id nel corpo' );
$check( false !== strpos( $body, 'name="data[email]"' ) && false !== strpos( $body, 'name="data[messaggio]"' ), 'campi data[…] nel corpo' );
$check( false !== strpos( $body, 'name="files[foto][]"; filename="a.jpg"' ) && false !== strpos( $body, "Content-Type: image/jpeg\r\n" ) && false !== strpos( $body, "contenuto-del-file\x00\x01" ), 'file nel corpo con nome, tipo e contenuto' );
$check( isset( $m[1] ) && str_ends_with( rtrim( $body ), '--' . $m[1] . '--' ), 'corpo chiuso dal boundary finale' );
$check( 60 === ( $sent['args']['timeout'] ?? null ), 'timeout passato' );
$check( 201 === $result['code'] && 5 === ( $result['data']['id'] ?? null ) && '' === $result['error'], '201 con l\'id' );

// 2. Dati decodificati anche per gli errori, intestazioni della risposta
$fake   = $reply( 422, '{"message":"x","errors":{"data.messaggio":["obbligatorio"]}}' );
$result = wmwp_http_post_multipart( 'https://shard.test/api/app/1/reports', $fields, [], 'tok', 60 );
$check( 422 === $result['code'] && isset( $result['data']['errors']['data.messaggio'] ), '422 con gli errori' );
$fake   = $reply( 429, '{"message":"Too Many Attempts."}', [ 'retry-after' => '40' ] );
$result = wmwp_http_post_multipart( 'https://shard.test/api/app/1/reports', $fields, [], 'tok', 60 );
$check( 429 === $result['code'] && '40' === ( $result['headers']['retry-after'] ?? null ), '429 con Retry-After' );
$fake   = $reply( 413, '<html>Request Entity Too Large</html>' );
$result = wmwp_http_post_multipart( 'https://shard.test/api/app/1/reports', $fields, [], 'tok', 60 );
$check( 413 === $result['code'] && null === $result['data'], '413 senza JSON: data null' );

// 3. Errore di rete
$fake   = new WP_Error( 'http_request_failed', 'cURL error 28: timeout' );
$result = wmwp_http_post_multipart( 'https://shard.test/api/app/1/reports', $fields, [], 'tok', 60 );
$check( 0 === $result['code'] && 'cURL error 28: timeout' === $result['error'], 'errore di rete: code 0 e messaggio' );

unlink( $file );

if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
