<?php
/**
 * Test (oc:9128): helper delle letture dal vivo dello shard. Le richieste dal vivo partono solo nelle pagine del
 * front-end (in WP-CLI no, salvo il filter `wmwp_live_requests`), una volta per chiave nella richiesta; la richiesta
 * condizionale porta `If-None-Match` e `If-Modified-Since` con timeout di 3 secondi, e un host che non risponde non si
 * richiama nella stessa richiesta; il lucchetto lascia lavorare una richiesta alla volta e si riprende dopo 60 secondi.
 * Le risposte sono finte (pre_http_request).
 * Si lancia con: wp eval-file tests/php/live.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Rimette filter e lucchetto com'erano.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Solo nel container locale (oc:9128): i test scrivono nelle option vere del sito, quindi su dev e UAT non partono.
// WMWP_LOCAL_TESTS=1 lo imposta solo l'ambiente locale (per Forestas `compose.local.yml` di wp-forestas)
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

global $wpdb;
$lock_row = function (): ?string {
	global $wpdb;
	$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'wmwp_live_lock' ) );
	return null === $value ? null : (string) $value;
};
$saved_lock = $lock_row();
$restore    = function () use ( $saved_lock ) {
	global $wpdb;
	remove_all_filters( 'wmwp_live_requests' );
	remove_all_filters( 'pre_http_request' );
	$wpdb->delete( $wpdb->options, [ 'option_name' => 'wmwp_live_lock' ] );
	if ( null !== $saved_lock ) {
		$wpdb->insert(
			$wpdb->options,
			[
				'option_name'  => 'wmwp_live_lock',
				'option_value' => $saved_lock,
				'autoload'     => 'off',
			]
		);
	}
	if ( function_exists( 'wmwp_live_reset' ) ) {
		wmwp_live_reset();
	}
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore ) {
		$restore();
		echo 'FAIL: errore nel test: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);
if ( ! function_exists( 'wmwp_live_get' ) ) {
	echo "FAIL: helper delle letture dal vivo mancanti\n";
	exit( 1 );
}
wmwp_live_reset();
$wpdb->delete( $wpdb->options, [ 'option_name' => 'wmwp_live_lock' ] );

// 1. Solo nelle pagine del front-end: in WP-CLI no, con il filter sì
$check( false === wmwp_live_allowed(), 'in WP-CLI le richieste dal vivo non partono' );
add_filter( 'wmwp_live_requests', '__return_true' );
$check( true === wmwp_live_allowed(), 'il filter wmwp_live_requests le ammette' );
remove_all_filters( 'wmwp_live_requests' );

// 2. Una volta per chiave nella richiesta
$check( true === wmwp_live_once( 'x' ) && false === wmwp_live_once( 'x' ), 'la seconda volta la chiave è già usata' );
$check( true === wmwp_live_once( 'y' ), 'chiavi diverse sono indipendenti' );
wmwp_live_reset();
$check( true === wmwp_live_once( 'x' ), 'dopo wmwp_live_reset() la chiave è di nuovo libera' );

// 3. Richiesta condizionale
$calls  = [];
$answer = 304;
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$calls, &$answer ) {
		if ( 'pass' === $answer ) {
			return $pre;
		}
		$calls[] = [
			'url'     => (string) $url,
			'headers' => (array) ( $args['headers'] ?? [] ),
			'timeout' => $args['timeout'] ?? null,
		];
		if ( 'down' === $answer ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		}
		if ( 304 === $answer ) {
			return [ 'headers' => [], 'body' => '', 'response' => [ 'code' => 304, 'message' => 'Not Modified' ], 'cookies' => [] ];
		}
		return [
			'headers'  => [
				'etag'          => '"f"',
				'last-modified' => 'Wed, 25 Nov 2026 06:00:00 GMT',
			],
			'body'     => '{"ok":true}',
			'response' => [ 'code' => 200, 'message' => 'OK' ],
			'cookies'  => [],
		];
	},
	10,
	3
);
$copy   = [
	'etag'          => '"e"',
	'last_modified' => 'Tue, 24 Nov 2026 05:00:32 GMT',
];
$result = wmwp_live_get( 'https://aws.test/a.json', $copy );
$sent   = $calls[0]['headers'] ?? [];
$check( '"e"' === ( $sent['If-None-Match'] ?? null ) && 'Tue, 24 Nov 2026 05:00:32 GMT' === ( $sent['If-Modified-Since'] ?? null ), 'la richiesta porta If-None-Match e If-Modified-Since: ' . wp_json_encode( $sent ) );
$check( 3 === (int) ( $calls[0]['timeout'] ?? 0 ), 'timeout di 3 secondi' );
$check( 304 === $result['code'] && '' === $result['error'], '304 → code 304' );
$answer = 200;
$result = wmwp_live_get( 'https://aws.test/a.json', null );
$check( ! isset( $calls[1]['headers']['If-None-Match'] ) && ! isset( $calls[1]['headers']['If-Modified-Since'] ), 'senza copia nessun validatore' );
$check( 200 === $result['code'] && '{"ok":true}' === $result['body'] && '"f"' === $result['etag'] && 'Wed, 25 Nov 2026 06:00:00 GMT' === $result['last_modified'], '200 → corpo e validatori dagli header: ' . wp_json_encode( $result ) );
$result = wmwp_live_get( 'https://aws.test/a.json', [ 'etag' => '' ], 10 );
$check( 10 === (int) ( $calls[2]['timeout'] ?? 0 ) && ! isset( $calls[2]['headers']['If-None-Match'] ), 'timeout scelto da chi chiama; etag vuoto non si manda' );

// 4. Un host che non risponde non si richiama nella stessa richiesta
$answer = 'down';
$before = count( $calls );
$result = wmwp_live_get( 'https://aws.test/a.json', $copy );
$check( 0 === $result['code'] && '' !== $result['error'], 'WP_Error → code 0 con il motivo' );
$result = wmwp_live_get( 'https://aws.test/b.json', $copy );
$check( 0 === $result['code'] && count( $calls ) === $before + 1, 'stesso host caduto: nessuna richiesta in più' );
$answer = 304;
wmwp_live_get( 'https://other.test/c.json', $copy );
$check( count( $calls ) === $before + 2, 'un altro host si chiede' );
wmwp_live_reset();
wmwp_live_get( 'https://aws.test/b.json', $copy );
$check( count( $calls ) === $before + 3, 'nella richiesta dopo l\'host si richiede' );

// 4b. Review finale (oc:9128): nelle pagine un host lento non somma i suoi tempi oltre i 3 secondi: ogni richiesta ha
// il tempo che resta all'host, e finito quello le altre usano la copia, come con l'host caduto
add_filter( 'wmwp_live_requests', '__return_true' );
wmwp_live_reset();
$answer  = 304;
$slow    = function ( $pre ) {
	usleep( 1200000 );
	return $pre;
};
$results = [];
add_filter( 'pre_http_request', $slow, 5 );
$before = count( $calls );
for ( $i = 0; $i < 4; $i++ ) {
	$results[] = wmwp_live_get( 'https://slow.test/' . $i . '.json', $copy );
}
remove_filter( 'pre_http_request', $slow, 5 );
$made = count( $calls ) - $before;
$check( 3 === $made, "host lento: tre richieste nei 3 secondi, invece {$made}" );
$third = (float) ( $calls[ $before + 2 ]['timeout'] ?? 99 );
$check( $third > 0 && $third < 1, "host lento: la terza richiesta ha solo il tempo che resta, invece {$third}" );
$check( 0 === ( $results[3]['code'] ?? -1 ) && '' !== ( $results[3]['error'] ?? '' ), 'host lento, tempo finito: code 0 con il motivo' );
wmwp_live_get( 'https://other.test/c.json', $copy );
$check( count( $calls ) === $before + 4 && (float) ( $calls[ $before + 3 ]['timeout'] ?? 0 ) >= 2.9, 'un altro host ha i suoi 3 secondi' );
remove_all_filters( 'wmwp_live_requests' );
wmwp_live_reset();

// 4c. Review finale (oc:9128): più file insieme, in parallelo, con richieste vere ai file di prova del plugin serviti dal
// server del sito: 200 con corpo e validatori, poi 304 con quei validatori; un host che non risponde dà code 0 e conta
// come caduto per il resto della richiesta
$answer = 'pass';
$base   = 'http://localhost' . wp_parse_url( plugins_url( 'tests/fixtures/', WMWP_PATH . 'index.php' ), PHP_URL_PATH );
$file_a = $base . 'overlay-areas.geojson';
$file_b = $base . 'overlay-plain.geojson';
$first  = wmwp_live_get_many( [ $file_a => null, $file_b => null ] );
$check( 200 === ( $first[ $file_a ]['code'] ?? 0 ) && 200 === ( $first[ $file_b ]['code'] ?? 0 ), 'insieme: 200 per tutti e due: ' . wp_json_encode( array_map( fn( $r ) => [ $r['code'], $r['error'] ], $first ) ) );
$check( '' !== ( $first[ $file_a ]['etag'] ?? '' ) && false !== strpos( (string) ( $first[ $file_a ]['body'] ?? '' ), 'FeatureCollection' ), 'insieme: corpo e validatori dalla risposta' );
$again = wmwp_live_get_many( [ $file_a => $first[ $file_a ] ?? null, $file_b => $first[ $file_b ] ?? null ] );
$check( 304 === ( $again[ $file_a ]['code'] ?? 0 ) && 304 === ( $again[ $file_b ]['code'] ?? 0 ), 'insieme: 304 con i validatori della risposta prima' );
$closed = wmwp_live_get_many( [ 'http://localhost:9/a.json' => null, 'http://localhost:9/b.json' => null ] );
$check( 0 === ( $closed['http://localhost:9/a.json']['code'] ?? -1 ) && '' !== ( $closed['http://localhost:9/b.json']['error'] ?? '' ), 'insieme, host che non risponde: code 0 con il motivo' );
$after = wmwp_live_get( 'http://localhost:9/c.json', null );
$check( 'host non raggiungibile in questa richiesta' === $after['error'], 'insieme, host che non risponde: caduto per il resto della richiesta' );
$answer = 304;
wmwp_live_reset();

// 5. Lucchetto
$ran    = 0;
$inner  = null;
$locked = wmwp_live_lock(
	function () use ( &$ran, &$inner ) {
		++$ran;
		$inner = wmwp_live_lock(
			function () use ( &$ran ) {
				$ran += 10;
			}
		);
	}
);
$check( true === $locked && 1 === $ran, 'il lavoro gira una volta con il lucchetto' );
$check( false === $inner, 'con il lucchetto preso un secondo lavoro non parte' );
$check( null === $lock_row(), 'il lucchetto si rilascia' );
$wpdb->insert(
	$wpdb->options,
	[
		'option_name'  => 'wmwp_live_lock',
		'option_value' => (string) time(),
		'autoload'     => 'off',
	]
);
$check( false === wmwp_live_lock( '__return_true' ), 'lucchetto di un\'altra richiesta: niente lavoro' );
$wpdb->update( $wpdb->options, [ 'option_value' => (string) ( time() - 61 ) ], [ 'option_name' => 'wmwp_live_lock' ] );
$check( true === wmwp_live_lock( '__return_true' ), 'un lucchetto di più di 60 secondi si riprende' );
$check( null === $lock_row(), 'e poi si rilascia' );
$thrown = false;
try {
	wmwp_live_lock(
		function () {
			throw new RuntimeException( 'errore nel lavoro' );
		}
	);
} catch ( RuntimeException $e ) {
	$thrown = 'errore nel lavoro' === $e->getMessage();
}
$check( $thrown && null === $lock_row(), 'con un\'eccezione il lucchetto si rilascia e l\'eccezione esce' );
// Review interna (C3): un lavoro che dura più di 60 secondi non cancella il lucchetto che un'altra richiesta ha ripreso
$taken = wmwp_live_lock(
	function () use ( $wpdb ) {
		$wpdb->update( $wpdb->options, [ 'option_value' => (string) time() . ':altra' ], [ 'option_name' => 'wmwp_live_lock' ] );
	}
);
$check( true === $taken && (string) time() . ':altra' === $lock_row(), 'il lucchetto ripreso da un\'altra richiesta resta suo (' . $lock_row() . ')' );
$wpdb->delete( $wpdb->options, [ 'option_name' => 'wmwp_live_lock' ] );

// 6. Review interna (C5): le richieste in parallelo rispettano il blocco di WordPress (WP_HTTP_BLOCK_EXTERNAL,
// WP_ACCESSIBLE_HOSTS) come wp_remote_get(). Va per ultimo: la costante resta per tutto il processo
if ( defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && ! WP_HTTP_BLOCK_EXTERNAL ) {
	echo "SKIP: richieste bloccate (WP_HTTP_BLOCK_EXTERNAL falso in questo sito)\n";
} else {
	if ( ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) ) {
		define( 'WP_HTTP_BLOCK_EXTERNAL', true );
	}
	$answer  = 'pass';
	$blocked = wmwp_live_get_many( [ 'http://bloccato.test/a.json' => null ] );
	$single  = wp_remote_get( 'http://bloccato.test/a.json' );
	$check( is_wp_error( $single ) && $single->get_error_message() === ( $blocked['http://bloccato.test/a.json']['error'] ?? '' ), 'insieme: richiesta bloccata come con wp_remote_get() (' . ( $blocked['http://bloccato.test/a.json']['error'] ?? '' ) . ')' );
	$answer = 304;
}

$restore();
if ( $failures ) {
	echo 'FAIL: ' . implode( '; ', $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
