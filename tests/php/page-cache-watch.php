<?php
/**
 * Test (oc:9252): quando si svuota la cache delle pagine (includes/page-cache-watch.php). Conta la scrittura nel database, da
 * qualunque codice arrivi: contenuti, termini, impostazioni che le pagine leggono. Non contano i salvataggi automatici, chi ha un
 * contenuto aperto, i dati temporanei, gli accessi. Una modifica fatta fuori da WordPress la vede il controllo del database.
 * Si lancia con: wp eval-file tests/php/page-cache-watch.php
 * Stampa «PASS» o «FAIL: …» ed esce con 0 o 1. Crea un contenuto, una bozza, un termine e alcune option di prova, e li cancella
 * alla fine anche dopo un errore. Le copie stanno in una cartella di prova.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Solo nel container locale (oc:9128), come gli altri test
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

foreach ( [ 'wmwp_page_cache_watch', 'wmwp_page_cache_ignores_option', 'wmwp_page_cache_db_state', 'wmwp_page_cache_db_connect', 'wmwp_page_cache_read_options' ] as $function ) {
	if ( ! function_exists( $function ) ) {
		echo "FAIL: {$function} non esiste\n";
		exit( 1 );
	}
}

global $wpdb;
require_once ABSPATH . 'wp-admin/includes/post.php';
$base = '/dev/shm/wmwp-page-cache-' . getmypid();
define( 'WMWP_PAGE_CACHE_DIR', $base );
mkdir( $base );
$admin = (int) get_users( [ 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ] )[0]; // phpcs:ignore WordPress.Arrays
wp_set_current_user( $admin );
$post       = wp_insert_post( [ 'post_title' => 'Prova cache', 'post_status' => 'publish' ] ); // phpcs:ignore WordPress.Arrays
$draft      = wp_insert_post( [ 'post_title' => 'Prova cache bozza', 'post_status' => 'draft' ] ); // phpcs:ignore WordPress.Arrays
$term       = (int) wp_insert_term( 'Prova cache ' . getmypid(), 'category' )['term_id'];
// Il valore scritto nel database: WPML traduce il nome del sito quando lo si legge, e update_option() crederebbe di non avere niente da scrivere
$saved      = [];
foreach ( [ 'blogname', 'cron' ] as $name ) {
	$saved[ $name ] = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
}
$user_name  = get_userdata( $admin )->display_name;
$other      = null; // Seconda connessione al database
$auto_draft = 0;
$attachment = 0;
$gone       = 0;
$restore    = function () use ( &$auto_draft, &$attachment, &$gone, $post, $draft, $term, $saved, $base, $admin, $user_name, $wpdb ) {
	foreach ( array_filter( [ $post, $draft, $auto_draft, $attachment, $gone ] ) as $id ) {
		wp_delete_post( $id, true );
	}
	wp_delete_term( $term, 'category' );
	foreach ( $saved as $name => $value ) {
		$wpdb->update( $wpdb->options, [ 'option_value' => $value ], [ 'option_name' => $name ] );
	}
	wp_cache_flush();
	foreach ( [ 'wmwp_test_read', 'wmwp_test_unread', 'wmwp_test_late', 'wmwp_test_loaded', 'wmwp_test_state', 'wmwp_test_new' ] as $name ) {
		delete_option( $name );
	}
	foreach ( [ 'wmwp_test_t', 'wmwp_test_known' ] as $name ) {
		delete_transient( $name );
	}
	delete_user_meta( $admin, 'wmwp_test' );
	$wpdb->update( $wpdb->users, [ 'display_name' => $user_name ], [ 'ID' => $admin ] );
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wmwp_test_other" ); // phpcs:ignore WordPress.DB
	exec( 'rm -rf ' . escapeshellarg( $base ) );
};
set_exception_handler(
	function ( Throwable $e ) use ( $restore ) {
		$restore();
		echo 'FAIL: interrotto, ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ")\n";
		exit( 1 );
	}
);

$tables = $wpdb->get_col( "SHOW TABLES LIKE '{$wpdb->prefix}%'" ); // phpcs:ignore WordPress.DB
$conf   = [
	'prefix'             => $wpdb->prefix,
	'timezone'           => 'Europe/Rome',
	'tables'             => array_values( array_filter( array_merge( WMWP_PAGE_CACHE_ROW_TABLES, WMWP_PAGE_CACHE_TABLES ), fn( $table ) => in_array( $wpdb->prefix . $table, $tables, true ) ) ),
	'ignored_options'    => [ 'wmwp_test_state' ],
	'known_transients'   => [ 'wmwp_test_known' ],
	'tracked_transients' => [],
	'check'              => 0,
];
$set    = function ( array $change = [] ) use ( $conf ) {
	wmwp_page_cache_write( WMWP_PAGE_CACHE_DIR . '/conf.json', (string) wp_json_encode( $change + $conf ) );
	wmwp_page_cache_conf( true );
};
$set();
add_option( 'wmwp_test_read', 'a', '', false );
add_option( 'wmwp_test_unread', 'a', '', false );
add_option( 'wmwp_test_late', 'a', '', false );
add_option( 'wmwp_test_loaded', 'a', '', true );
add_option( 'wmwp_test_state', 'a', '', true );
set_transient( 'wmwp_test_known', [ 'a' ], 600 );
$cookie_time = time() + 3600;

wmwp_page_cache_clear( 'inizio' );
wmwp_page_cache_unwatch(); // A cache accesa le reti ci sono già, con la configurazione del sito
wmwp_page_cache_watch();
wmwp_page_cache_watch();
wmwp_page_cache_read_options( [ 'wmwp_test_read' ] );

$clears = function ( callable $change ): bool {
	$before = wmwp_page_cache_generation();
	$change();
	return $before !== wmwp_page_cache_generation();
};
$why    = fn(): string => (string) ( wmwp_page_cache_read_json( WMWP_PAGE_CACHE_DIR . '/cleared.json' )['why'] ?? '' );

// Contano
$check( $clears( fn() => wp_update_post( [ 'ID' => $post, 'post_title' => 'Prova cache due' ] ) ), 'contenuto' ); // phpcs:ignore WordPress.Arrays
$check( $clears( fn() => $wpdb->update( $wpdb->posts, [ 'menu_order' => 7 ], [ 'ID' => $post ] ) ), 'scrittura senza save_post' );
$check( $clears( fn() => update_post_meta( $post, '_test_credit', 'x' ) ), 'dato di un contenuto' );
$check( $clears( fn() => delete_post_meta( $post, '_test_credit' ) ), 'dato di un contenuto tolto' );
$check( $clears( fn() => wp_update_term( $term, 'category', [ 'name' => 'Prova cache tre ' . getmypid() ] ) ), 'termine' );
$check( $clears( fn() => wp_set_object_terms( $post, [ $term ], 'category' ) ), 'termine di un contenuto' );
$check( $clears( fn() => update_option( 'blogname', 'Prova' ) ), 'impostazione caricata a ogni visita' );
$check( $clears( fn() => update_option( 'wmwp_test_loaded', 'b' ) ), 'impostazione caricata a ogni visita, di un tema' );
$check( $clears( fn() => add_option( 'wmwp_test_new', 'a' ) ), 'impostazione nuova, caricata a ogni visita' );
$GLOBALS['wmwp_page_cache']['dirty'] = false; // Come in una richiesta nuova: il motivo si scrive alla prima scrittura
$check( $clears( fn() => update_option( 'wmwp_test_read', 'b', false ) ), 'impostazione letta da una pagina' );
$check( false !== strpos( $why(), 'wmwp_test_read' ), 'il motivo dice quale impostazione: ' . $why() );
$check( $clears( fn() => delete_option( 'wmwp_test_read' ) ), 'impostazione tolta' );
$check( $clears( fn() => $wpdb->update( $wpdb->users, [ 'display_name' => 'Prova' ], [ 'ID' => $admin ] ) ), 'nome di un autore' );

// Una modifica normale lascia mostrare la copia di prima mentre si calcola quella nuova; togliere qualcosa dal sito no
$hides = function ( callable $change ): bool {
	$before = wmwp_page_cache_hide_mark();
	$change();
	return $before !== wmwp_page_cache_hide_mark();
};
$shown = wp_insert_post( [ 'post_title' => 'Prova cache nascosta', 'post_status' => 'publish' ] ); // phpcs:ignore WordPress.Arrays
$check( ! $hides( fn() => wp_update_post( [ 'ID' => $shown, 'post_title' => 'Prova', 'post_content' => "`post_status` = 'draft', `post_password` = 'x'" ] ) ), 'contenuto modificato' ); // phpcs:ignore WordPress.Arrays
$check( ! $hides( fn() => update_option( 'blogname', 'Prova hide' ) ), 'impostazione modificata' );
$check( $hides( fn() => wp_update_post( [ 'ID' => $shown, 'post_password' => 'x' ] ) ), 'password aggiunta' ); // phpcs:ignore WordPress.Arrays
$check( ! $hides( fn() => wp_update_post( [ 'ID' => $shown, 'post_password' => '' ] ) ), 'password tolta' ); // phpcs:ignore WordPress.Arrays
$check( $hides( fn() => wp_update_post( [ 'ID' => $shown, 'post_status' => 'private' ] ) ), 'contenuto privato' ); // phpcs:ignore WordPress.Arrays
$check( ! $hides( fn() => wp_publish_post( $shown ) ), 'contenuto pubblicato' );
$check( $hides( fn() => wp_trash_post( $shown ) ), 'contenuto nel cestino' );
$check( $hides( fn() => wp_delete_post( $shown, true ) ), 'contenuto cancellato' );

// Non contano
$check( ! $clears( fn() => update_option( 'wmwp_test_unread', 'b', false ) ), 'impostazione che nessuna pagina legge' );
$check( ! $clears( fn() => update_option( 'wmwp_test_state', 'b' ) ), 'impostazione di stato dichiarata dal sito' );
$check( ! $clears( fn() => wp_set_post_lock( $post ) ), 'contenuto aperto nel pannello' );
$check( ! $clears( fn() => delete_post_meta( $post, '_edit_lock' ) ), 'contenuto chiuso' );
$check( ! $clears( fn() => wp_create_post_autosave( [ 'post_ID' => $post, 'post_type' => 'post', 'post_title' => 'x', 'post_content' => 'zz', 'post_excerpt' => '' ] ) ), 'salvataggio automatico' ); // phpcs:ignore WordPress.Arrays
$check(
	! $clears(
		function () use ( &$auto_draft ) {
			$auto_draft = get_default_post_to_edit( 'post', true )->ID;
		}
	),
	'contenuto nuovo non ancora salvato'
);
// Una bozza che resta bozza: WordPress la riscrive a ogni salvataggio automatico
$autosave = function () use ( $draft ) {
	$GLOBALS['wmwp_page_cache']['dirty'] = false;
	$_POST = [ 'post_ID' => $draft, 'post_type' => 'post', 'content' => 'Testo ' . uniqid(), 'post_title' => 'Prova', 'excerpt' => '', 'catslist' => '', 'comment_status' => '', 'ping_status' => '' ]; // phpcs:ignore WordPress
	wp_autosave( [ 'post_id' => $draft, '_wpnonce' => wp_create_nonce( 'update-post_' . $draft ) ] + $_POST ); // phpcs:ignore WordPress
	$_POST = [];
};
$autosave();
$check( ! $clears( $autosave ), 'salvataggio automatico di una bozza: ' . $why() );
$check( false !== strpos( (string) get_post( $draft )->post_content, 'Testo ' ), 'il salvataggio automatico riscrive la bozza' );
$check( ! $clears( fn() => wp_update_post( [ 'ID' => $draft, 'post_content' => 'Testo nuovo' ] ) ), 'bozza salvata, ancora bozza: ' . $why() ); // phpcs:ignore WordPress.Arrays
$check( ! $clears( fn() => update_post_meta( $draft, '_test_credit', 'x' ) ), 'dato di una bozza' );
$check( $clears( fn() => wp_update_post( [ 'ID' => $draft, 'post_status' => 'publish' ] ) ), 'bozza pubblicata' ); // phpcs:ignore WordPress.Arrays
$check( $clears( fn() => wp_update_post( [ 'ID' => $draft, 'post_status' => 'draft' ] ) ), 'contenuto tolto dal sito' ); // phpcs:ignore WordPress.Arrays
$check( ! $clears( fn() => wp_update_post( [ 'ID' => $draft, 'post_content' => 'Testo ancora' ] ) ), 'contenuto tolto dal sito e poi modificato' ); // phpcs:ignore WordPress.Arrays
$check( $clears( fn() => wp_update_post( [ 'ID' => $draft, 'post_name' => 'prova-cache-altro' ] ) ), 'indirizzo di una bozza, che può stare in quello delle pagine figlie' ); // phpcs:ignore WordPress.Arrays
$check( $clears( fn() => wp_update_post( wp_slash( [ 'ID' => $draft, 'post_title' => "L'altro titolo" ] ) ) ), 'titolo di una bozza che ha un indirizzo: può stare nel percorso delle pagine figlie o in un menu' ); // phpcs:ignore WordPress.Arrays
$check( ! $clears( fn() => wp_update_post( [ 'ID' => $draft, 'post_content' => 'Testo dopo il titolo' ] ) ), 'testo di una bozza che ha un indirizzo' ); // phpcs:ignore WordPress.Arrays
$long = str_repeat( 'Un titolo lunghissimo ', 2500 );
$check( $clears( fn() => wp_update_post( [ 'ID' => $draft, 'post_title' => $long ] ) ), 'titolo lunghissimo di una bozza che ha un indirizzo' ); // phpcs:ignore WordPress.Arrays
$check( ! $clears( fn() => $wpdb->query( "UPDATE {$wpdb->posts} SET `post_title` = '" . trim( $long ) . "' WHERE ID = {$draft}" ) ), 'lo stesso titolo lunghissimo riscritto' );
// Chi scrive in un contenuto già pubblicato: WordPress tiene il salvataggio automatico in una revisione, con i suoi dati, e la cancella da
// solo quando il testo torna uguale o quando si riapre la schermata
$typing = function ( string $content ) use ( $post ) {
	$_POST = [ 'post_ID' => $post, 'post_type' => 'post', 'content' => $content, 'post_title' => get_post( $post )->post_title, 'excerpt' => '', 'catslist' => '', 'comment_status' => '', 'ping_status' => '' ]; // phpcs:ignore WordPress
	wp_autosave( [ 'post_id' => $post, '_wpnonce' => wp_create_nonce( 'update-post_' . $post ) ] + $_POST ); // phpcs:ignore WordPress
	$_POST = [];
};
$saved_copy = fn() => wp_get_post_autosave( $post, $admin );
wp_delete_post_revision( $saved_copy()->ID ); // Quello di prima: il primo salvataggio crea la revisione, gli altri la riscrivono
$check( ! $clears( fn() => $typing( 'Testo a metà' ) ) && $saved_copy(), 'contenuto pubblicato, primo salvataggio automatico: ' . $why() );
$check( ! $clears( fn() => $typing( 'Testo quasi finito' ) ), 'contenuto pubblicato, salvataggio automatico dopo: ' . $why() );
$check( ! $clears( fn() => add_metadata( 'post', $saved_copy()->ID, '_test_credit', 'x' ) ), 'dato di una revisione: ' . $why() );
$check( ! $clears( fn() => delete_metadata( 'post', $saved_copy()->ID, '_test_credit' ) ), 'dato tolto a una revisione: ' . $why() );
add_metadata( 'post', $saved_copy()->ID, '_test_credit', 'x' );
$check( ! $clears( fn() => $typing( get_post( $post )->post_content ) ) && ! $saved_copy(), 'testo tornato uguale, WordPress cancella il salvataggio automatico: ' . $why() );
wp_delete_auto_drafts(); // Quelle del sito, che potrebbero avere dei file
$wpdb->update( $wpdb->posts, [ 'post_date' => '2020-01-01 10:00:00' ], [ 'ID' => $auto_draft ] );
$check( ! $clears( fn() => wp_delete_auto_drafts() ) && ! get_post( $auto_draft ), 'pulizia di ogni giorno delle bozze vuote: ' . $why() );
// Un'importazione può ridare lo stesso id a un contenuto vero, nella stessa richiesta
$gone = wp_insert_post( [ 'import_id' => $auto_draft, 'post_title' => 'Prova cache id riusato', 'post_status' => 'publish' ] ); // phpcs:ignore WordPress.Arrays
$check( $gone === $auto_draft, 'id di una bozza cancellata ridato a un contenuto' );
$check( $clears( fn() => update_post_meta( $gone, '_test_credit', 'x' ) ), 'dato di un contenuto con l\'id di una bozza cancellata' );
$check( $clears( fn() => wp_delete_post( $gone, true ) ), 'contenuto con l\'id di una bozza cancellata, tolto' );
// Un file caricato in una bozza mai salvata cambia posto quando la bozza se ne va, e il suo indirizzo può stare in una pagina
$auto_draft = get_default_post_to_edit( 'post', true )->ID;
$attachment = wp_insert_attachment( [ 'post_title' => 'Prova cache file', 'post_mime_type' => 'image/png' ], false, $auto_draft ); // phpcs:ignore WordPress.Arrays
$check( $clears( fn() => wp_delete_post( $auto_draft, true ) ), 'bozza vuota con un file' );
wp_delete_attachment( $attachment, true );
$gone = wp_insert_post( [ 'post_title' => 'Prova cache da togliere', 'post_status' => 'publish' ] ); // phpcs:ignore WordPress.Arrays
$check( $clears( fn() => wp_delete_post( $gone, true ) ), 'contenuto pubblicato cancellato' );
$check( ! $clears( fn() => set_transient( 'wmwp_test_t', time(), 60 ) ), 'dato temporaneo' );
$check( ! $clears( fn() => delete_expired_transients( true ) ), 'pulizia dei dati temporanei scaduti' );
$check( ! $clears( fn() => wp_schedule_single_event( time() + 9000, 'wmwp_test_event' ) ), 'lavoro programmato' );
$check( ! $clears( fn() => update_user_meta( $admin, 'wmwp_test', 'x' ) ), 'accesso di un utente' );
$check( ! $clears( fn() => $wpdb->update( $wpdb->users, [ 'user_activation_key' => '' ], [ 'ID' => $admin ] ) ), 'chiave di un utente' );
$check( ! $clears( fn() => get_option( 'blogdescription' ) ), 'una lettura' );
foreach ( [ 'cron', '_transient_x', '_site_transient_timeout_x', '_icl_cache_x', 'x_lock', 'x.lock', 'action_scheduler_lock_x', 'WPML(last-x' ] as $name ) {
	$check( wmwp_page_cache_ignores_option( $name ), 'impostazione di servizio ' . $name );
}
$check( ! wmwp_page_cache_ignores_option( 'blockset' ) && ! wmwp_page_cache_ignores_option( 'cronaca' ), 'nomi che somigliano a quelli di servizio' );

// Chi calcola una pagina si accorge di un'impostazione cambiata intanto, anche se nessuna pagina l'aveva ancora letta
$unread = fn(): string => (string) @file_get_contents( WMWP_PAGE_CACHE_DIR . '/unread' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
$token  = $unread();
update_option( 'wmwp_test_late', 'b', false );
$check( $token !== $unread(), 'scrittura su un\'impostazione non ancora conosciuta' );
get_option( 'wmwp_test_late' );
$check( isset( $GLOBALS['wmwp_page_cache']['options_read']['wmwp_test_late'] ), 'impostazione letta: imparata da get_option()' );
$wpdb->get_var( "SELECT option_value FROM {$wpdb->options} WHERE option_name = 'wmwp_test_direct'" );
$check( isset( $GLOBALS['wmwp_page_cache']['options_read']['wmwp_test_direct'] ), 'impostazione letta: imparata da una query' );
get_transient( 'wmwp_test_t' );
$check( isset( $GLOBALS['wmwp_page_cache']['transients']['wmwp_test_t'] ), 'dato temporaneo letto' );

// Dato temporaneo di cui si conosce la fonte: conta che cambi, non che si rilegga
$expire = function ( array $value ) {
	delete_transient( 'wmwp_test_known' ); // Come quando è scaduto: WordPress lo riscrive anche se è uguale
	set_transient( 'wmwp_test_known', $value, 900 );
};
$check( $clears( fn() => $expire( [ 'a' ] ) ), 'dato temporaneo conosciuto, mai visto prima' );
$check( ! $clears( fn() => $expire( [ 'a' ] ) ), 'dato temporaneo conosciuto, riletto uguale' );
$check( $clears( fn() => set_transient( 'wmwp_test_known', [ 'b' ], 900 ) ), 'dato temporaneo conosciuto, cambiato' );

// Modifiche fatte fuori da WordPress
$other = wmwp_page_cache_db_connect();
$check( $other instanceof mysqli, 'seconda connessione' );
$sees = function ( string $sql ) use ( $other ): bool {
	$before = wmwp_page_cache_db_state();
	if ( '' !== $sql && ! $other->query( $sql ) ) {
		throw new RuntimeException( $other->error );
	}
	return $before !== wmwp_page_cache_db_state();
};
wmwp_page_cache_read_options( [ 'wmwp_test_late' ] );
for ( $i = 0; $i < 3 && '?' === wmwp_page_cache_db_state( true ); $i++ ) {
	sleep( 1 ); // Il database non ha risposto: senza la prima impronta tutti i confronti qui sotto non valgono
}
$check( ! $sees( '' ), 'nessuna modifica, stessa impronta' );
$state = wmwp_page_cache_state( 'database' );
$check( ! in_array( $state['print'] ?? '', [ '', '?' ], true ) && 0 === wmwp_page_cache_conf()['check'], 'il controllo del database riesce: ' . wp_json_encode( [ $state, wmwp_page_cache_conf()['check'] ?? null, count( wmwp_page_cache_db_parts() ?? [] ) ] ) );
$check( $sees( "UPDATE {$wpdb->posts} SET post_title = 'Da fuori' WHERE ID = {$post}" ), 'titolo cambiato da fuori' );
$check( $sees( "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES ({$post}, '_test_out', 'x')" ), 'dato aggiunto da fuori' );
$check( $sees( "UPDATE {$wpdb->terms} SET name = 'Da fuori' WHERE term_id = {$term}" ), 'nome di un termine cambiato da fuori' );
$check( $sees( "UPDATE {$wpdb->options} SET option_value = 'c' WHERE option_name = 'wmwp_test_late'" ), 'impostazione cambiata da fuori' );
$check( $sees( "UPDATE {$wpdb->options} SET option_value = 'c' WHERE option_name = 'wmwp_test_loaded'" ), 'impostazione sempre caricata, cambiata da fuori' );
$check( ! $sees( "UPDATE {$wpdb->options} SET option_value = 'c' WHERE option_name = 'wmwp_test_unread'" ), 'impostazione che nessuna pagina legge, da fuori' );
$check( ! $sees( "UPDATE {$wpdb->options} SET option_value = 'c' WHERE option_name = 'wmwp_test_state'" ), 'impostazione di stato, da fuori' );
$check( ! $sees( "UPDATE {$wpdb->postmeta} SET meta_value = 'x' WHERE meta_key = '_edit_last'" ), 'appunto interno, da fuori' );
$check( ! $sees( "UPDATE {$wpdb->posts} SET post_content = 'yy' WHERE post_type = 'revision' AND post_parent = {$post}" ), 'revisione, da fuori' );
$check( ! $sees( "UPDATE {$wpdb->posts} SET post_content = 'yy' WHERE ID = {$draft}" ), 'bozza, da fuori' );
$check( $sees( "UPDATE {$wpdb->posts} SET post_title = 'zz' WHERE ID = {$draft}" ), 'titolo di una bozza che ha un indirizzo, da fuori' );
$check( ! $sees( "INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value) VALUES ({$draft}, '_test_out', 'x')" ), 'dato di una bozza, da fuori' );
$check( $sees( "UPDATE {$wpdb->posts} SET post_status = 'publish' WHERE ID = {$draft}" ), 'bozza pubblicata da fuori' );
$check( $sees( "UPDATE {$wpdb->posts} SET post_status = 'draft' WHERE ID = {$draft}" ), 'contenuto tolto dal sito da fuori' );
$check( ! $sees( "CREATE TABLE {$wpdb->prefix}wmwp_test_other (id int)" ) && ! $sees( "INSERT INTO {$wpdb->prefix}wmwp_test_other VALUES (1)" ), 'tabella di un altro plugin' );

// Un'impostazione letta per la prima volta non è una modifica
$before = wmwp_page_cache_db_state();
wmwp_page_cache_read_options( [ 'wmwp_test_unread' ] );
$check( $before === wmwp_page_cache_db_state(), 'impostazione imparata adesso' );

// Una modifica fatta da WordPress non si vede una seconda volta al controllo dopo
$wpdb->update( $wpdb->posts, [ 'menu_order' => 8 ], [ 'ID' => $post ] );
$check( ! empty( $GLOBALS['wmwp_page_cache']['dirty'] ), 'alla fine della richiesta si rifà il controllo' );
$generation = wmwp_page_cache_generation();
wmwp_page_cache_settle();
$check( $generation !== wmwp_page_cache_generation(), 'la generazione cambia anche alla fine' );
// Una pagina calcolata fra il segno e la cancellazione ha ancora il contenuto: alla fine il segno cambia di nuovo
// Le revisioni e le bozze automatiche si riconoscono dalla colonna, non da un titolo o da un indirizzo uguale
foreach ( [ 'revision', 'auto-draft' ] as $word ) {
	$sql = "UPDATE `{$wpdb->posts}` SET `post_title` = '{$word}', `post_name` = '{$word}', `post_password` = 'x' WHERE `ID` = {$post}";
	$why = wmwp_page_cache_query_clears( $sql );
	$check( 'posts' === $why && wmwp_page_cache_query_hides( $why, $sql ), "pagina con indirizzo «{$word}» e una password nuova: " . wp_json_encode( $why ) );
}
$check( '' === wmwp_page_cache_query_clears( "UPDATE `{$wpdb->posts}` SET `post_content` = 'x', `post_type` = 'revision' WHERE `ID` = 5" ), 'revisione riscritta' );
$check( '' === wmwp_page_cache_query_clears( "UPDATE `{$wpdb->posts}` SET `post_content` = 'x', `post_status` = 'auto-draft', `post_type` = 'post' WHERE `ID` = 5" ), 'bozza automatica riscritta' );
$check( '' === wmwp_page_cache_query_clears( "INSERT INTO `{$wpdb->posts}` (`post_title`, `post_status`, `post_type`) VALUES ('x', 'inherit', 'revision')" ), 'revisione nuova' );
// Chi inserisce scrive solo nella prima tabella: le altre le legge
$check( '' === wmwp_page_cache_query_clears( "INSERT INTO {$wpdb->prefix}wmwp_test_other\n\t\t\t\tSELECT um.meta_value FROM {$wpdb->usermeta} um INNER JOIN {$wpdb->users} u ON u.ID = um.user_id" ), 'tabella di un altro plugin riempita leggendo gli utenti' );
foreach ( [ "INSERT INTO {$wpdb->posts} SELECT * FROM {$wpdb->prefix}wmwp_test_other", "INSERT IGNORE INTO `{$wpdb->posts}` (`post_title`) VALUES ('x')", "insert low_priority ignore {$wpdb->posts} set post_title = 'x'", "REPLACE INTO `" . DB_NAME . "`.`{$wpdb->posts}` (`ID`) VALUES (5)", "INSERT /* da un plugin */ INTO {$wpdb->posts} (`post_title`) VALUES ('x')", "INSERT INTO /* da un plugin */ {$wpdb->posts} (`post_title`) VALUES ('x')", "INSERT IGNORE /* da un plugin */ INTO {$wpdb->posts} (`post_title`) VALUES ('x')", "INSERT INTO `un_db` . `{$wpdb->posts}` (`post_title`) VALUES ('x')", "INSERT INTO `un db`.`{$wpdb->posts}` (`post_title`) VALUES ('x')", "INSERT INTO`{$wpdb->posts}`(`post_title`) VALUES ('x')" ] as $sql ) {
	$check( 'posts' === wmwp_page_cache_query_clears( $sql ), 'riga inserita nei contenuti: ' . $sql );
}

$gone = wp_insert_post( [ 'post_title' => 'Prova cache tolta', 'post_status' => 'publish' ] ); // phpcs:ignore WordPress.Arrays
wmwp_page_cache_settle();
$mark = wmwp_page_cache_hide_mark();
wmwp_page_cache_settle();
$check( $mark === wmwp_page_cache_hide_mark(), 'una fine senza scritture non cambia il segno' );
wp_delete_post( $gone, true );
$mark = wmwp_page_cache_hide_mark();
wmwp_page_cache_settle();
$check( $mark !== wmwp_page_cache_hide_mark(), 'contenuto cancellato: il segno cambia anche alla fine' );
$before = wmwp_page_cache_db_state();
$check( $before === wmwp_page_cache_db_state(), 'controllo dopo una modifica di WordPress' );

// Se il controllo non riesce resta l'impronta di prima
$set( [ 'tables' => [ 'wmwp_no_table', 'posts' ] ] );
$check( $before === wmwp_page_cache_db_state(), 'controllo non riuscito' );
$check( ! empty( wmwp_page_cache_state( 'database' )['failed'] ), 'il controllo non riuscito si vede nello stato' );
$set();

// Il primo controllo non riesce: le copie non si usano, e si riprova dopo un po' invece che a ogni visita
$set( [ 'tables' => [ 'wmwp_no_table', 'posts' ], 'check' => 60 ] );
unlink( WMWP_PAGE_CACHE_DIR . '/src/' . md5( 'database' ) );
$check( '?' === wmwp_page_cache_db_state() && wmwp_page_cache_is_recent( wmwp_page_cache_state( 'database' ) ), 'primo controllo non riuscito: ' . wp_json_encode( wmwp_page_cache_state( 'database' ) ) );
$set();
wmwp_page_cache_db_state( true );
$check( 16 === strlen( wmwp_page_cache_db_state() ), 'poi il controllo riesce' );

// Una tabella bloccata da un altro programma, per esempio un dump: il controllo rinuncia dopo pochi secondi
$before = wmwp_page_cache_db_state();
$other->query( "LOCK TABLES {$wpdb->posts} WRITE" );
$start = microtime( true );
$same  = $before === wmwp_page_cache_db_state( true );
$took  = microtime( true ) - $start;
$other->query( 'UNLOCK TABLES' );
$check( $same && $took < 8, 'tabella bloccata: il controllo dura ' . round( $took, 1 ) . ' s' );

// Un elenco solo di tabelle, per le scritture e per il controllo
foreach ( $conf['tables'] as $table ) {
	$check( $clears( fn() => $wpdb->query( "DELETE FROM {$wpdb->prefix}{$table} WHERE 1 = 0" ) ), 'scrittura vista sulla tabella ' . $table ); // phpcs:ignore WordPress.DB
}

$other->close();
wp_clear_scheduled_hook( 'wmwp_test_event' );
$restore();
if ( $failures ) {
	echo 'FAIL: ' . implode( "\nFAIL: ", $failures ) . "\n";
	exit( 1 );
}
echo "PASS\n";
