> Ticket: oc:9252
> Stato: approvato il 2026-12-29

# Cache delle pagine: piano del plugin

> **Per chi esegue:** si usa `superpowers:executing-plans`, un task alla volta; i passi hanno la casella `- [ ]`. Nessun comando
> git durante l'esecuzione: le righe «Commit» sono testo, il primo commit lo fa il dev. `overview.md` non si tocca: ciò che
> cambia va in `notes.md`.

**Goal:** le pagine pubbliche si calcolano una volta e poi si leggono da un file, finché i loro contenuti non cambiano.

**Architecture:** un drop-in minimo (`wp-content/advanced-cache.php`) carica dal plugin il motore, che non usa WordPress: ricava
la chiave dalla richiesta, controlla la copia e la serve, oppure lascia calcolare la pagina e la salva. Mentre WordPress gira,
delle reti sugli hook vedono scritture nel database, impostazioni lette, dati dello shard e nonce. Il plugin aggiunge
interruttore, riquadro, pulizia e funzioni per il tema.

**Tech Stack:** PHP 7.4+ senza librerie, WordPress 6.3+, mysqli, curl, WP-CLI per i test.

**Spec:** [overview.md](overview.md). La parte di Sardegna Sentieri ha il suo piano, con lo stesso nome, in `wp-forestas`.

## Global Constraints

- PHP 7.4 e WordPress 6.3 (intestazione di `index.php`): niente `match`, argomenti con nome, `readonly`, enum.
- Il motore e il drop-in non chiamano funzioni di WordPress, tranne `add_filter()` e `add_action()`, che al momento del drop-in
  esistono già.
- Nessun nome di Sardegna Sentieri nel codice, nei test e nel README ([R15](overview.md#r15)).
- Identificatori in inglese; commenti, documenti e commit in italiano; testi del pannello in inglese con la traduzione italiana
  in `languages/`.
- Ogni file di test nuovo comincia con il blocco di `tests/php/data-refresh.php` (`WMWP_LOCAL_TESTS=1`), stampa «PASS» o
  «FAIL: …» e rimette option, transient, eventi e file com'erano, anche dopo un errore.
- I test girano sulla copia di prova isolata, uguale alla produzione; il WordPress locale di sviluppo non si usa.
- Valori: controllo ogni 60 secondi; 2 secondi in tutto per lo shard; 15 secondi di attesa per un calcolo di altri; 30 secondi
  per una pagina che non si può salvare; 60 minuti (task 14) e mezzanotte del sito; 1 GB; pulizia ogni 5 minuti; intestazione `X-WMWP-Cache`.

## Review Focus

Casi che l'overview non nomina, in ordine di probabilità. Ognuno ha il suo test nel task indicato.

1. Un programma che non accetta gzip riceve la pagina leggibile, non un file compresso (task 5).
2. La stessa pagina chiesta in `http` e in `https` non condivide la copia: gli indirizzi dentro la pagina sono diversi (task 1).
3. Una pagina cominciata alle 23:59:59 e finita dopo mezzanotte vale per il giorno prima, quindi non si usa (task 5).
4. Il disco è pieno: la pagina arriva calcolata e nessuna copia vecchia torna valida (task 2).
5. Un file del tema cambia mentre una pagina si sta calcolando: la copia non è valida (task 5).

## File

| File | Compito |
|---|---|
| `includes/page-cache-engine.php` | motore senza WordPress: chiave, file, lucchetti, controlli, pulizia |
| `includes/page-cache-watch.php` | reti sugli hook: scritture, impostazioni lette, transient, nonce, richieste HTTP |
| `includes/page-cache-serve.php` | chiamato dal drop-in: serve la copia oppure salva la pagina calcolata |
| `includes/page-cache-dropin.php` | modello del file copiato in `wp-content/advanced-cache.php` |
| `includes/page-cache.php` | interruttore, configurazione, riquadro, evento di pulizia, funzioni per il tema |
| `includes/class-wmwp-page-cache-command.php` | `wp wmwp page-cache status`, `on`, `off`, `clear` |

L'overview prevedeva due file nuovi: sono sei perché motore, reti e risposta si caricano in momenti diversi.

La cartella delle copie è `wp-content/cache/wp-package-pages`, o la costante `WMWP_PAGE_CACHE_DIR` se c'è (la usano i test).
Contiene `conf.json`, `gen`, `cleared.json`, `read-options.json`, `parts.json`, `unread`, `cron-next`, `off` (spenta dal server),
`p/` (copie), `src/` (stato dei controlli), `lock/`, `.htaccess` e `index.html` che ne vietano la lettura.

---

### Task 1: Dalla richiesta alla chiave

Requisiti: [R2](overview.md#r2), [R3](overview.md#r3), [R8](overview.md#r8), [R20](overview.md#r20).

**Files:** Create `includes/page-cache-engine.php`; Test `tests/php/page-cache-request.php`.

**Interfaces — Produces:**

- `wmwp_page_cache_request( array $server, array $cookies, array $conf ): array`: `[ 'bypass' => <motivo> ]` oppure
  `[ 'key' => string, 'uri' => string, 'query' => string, 'get' => array ]`.
- Motivi: `method`, `host`, `logged-in`, `path`, `not-a-page`, `parameter`.
- `$conf`: `list` e `text` (parametri letti), `ignore`, `hosts`, `prefix`, `timezone`, `code_paths`, `shard_hosts`,
  `ignored_options`, `tracked_transients`, `known_transients`, `strip`, `max_bytes`, `check`, `made`.

- [x] **Step 1: test che fallisce.** Con `$conf = [ 'list' => [ 'tag', 'layer' ], 'text' => [ 'q', 'pg' ], 'ignore' => [ 'old' ],
  'hosts' => [ 'site.test' ] ]` e `$key( $uri, $server = [], $cookies = [] )` che dà la chiave o `bypass:<motivo>`:

```php
$check( $key( '/a/?tag=x,y&q=z' ) === $key( '/a/?q=z&tag=y,x,x' ), 'ordine di parametri e valori' );
$check( $key( '/a/?q=b,a' ) !== $key( '/a/?q=a,b' ), 'il testo cercato non si riordina' );
$check( $key( '/a/?utm_source=1&fbclid=2&old=3' ) === $key( '/a/' ), 'parametri ignorati' );
$check( 'bypass:parameter' === $key( '/a/?foo=1' ), 'parametro non dichiarato' );
$check( 'bypass:parameter' === $key( '/a/?tag[]=x' ), 'parametro come array' );
$check( 'bypass:parameter' === $key( '/a/?q=' . str_repeat( 'a', 501 ) ), 'valore lungo' );
$check( $key( '/a/' ) !== $key( '/a/', [ 'HTTP_X_FORWARDED_PROTO' => 'https' ] ), 'http e https separati' );
$check( 'bypass:method' === $key( '/a/', [ 'REQUEST_METHOD' => 'POST' ] ), 'POST' );
$check( 'bypass:host' === $key( '/a/', [ 'HTTP_HOST' => 'evil.test' ] ), 'host sconosciuto' );
$check( 'bypass:logged-in' === $key( '/a/', [], [ 'wordpress_logged_in_x' => '1' ] ), 'collegato' );
foreach ( [ '/wp-admin/', '/wp-login.php', '/wp-json/x', '/xmlrpc.php', '/robots.txt', '/feed/', '/wp-sitemap.xml' ] as $path ) {
	$check( 'bypass:not-a-page' === $key( $path ), $path );
}
foreach ( [ '/a//b/', '/a/../b/', '/' . str_repeat( 'a', 301 ), '/a%00/' ] as $path ) {
	$check( 'bypass:path' === $key( $path ), 'percorso strano' );
}
$check( $key( '/a/', [], [], [ 'text' => [ 'q' ] ] ) !== $key( '/a/' ), 'elenco cambiato, chiave diversa' );
```

- [x] **Step 2:** `WMWP_LOCAL_TESTS=1 wp eval-file <plugin>/tests/php/page-cache-request.php` → FAIL: la funzione non esiste.
- [x] **Step 3: implementare.** La chiave è `sha256` di elenchi dei parametri, protocollo, host, percorso e query normalizzata.
  Liste: valori divisi dalla virgola, ripuliti, senza doppioni, ordinati; testo: solo `trim`. Parametri vuoti tolti, gli altri
  in ordine alfabetico. Sempre ignorati: `utm_*`, `fbclid`, `gclid`, `gbraid`, `wbraid`, `msclkid`, `mc_cid`, `mc_eid`,
  `igshid`. Cookie che escludono: `wordpress_*`, `wp-postpass*`, `comment_author*`, `wp-settings*`, `PHPSESSID`.
- [x] **Step 4:** stesso comando → PASS.
- [x] **Step 5: Commit** `feat(oc:9252): chiave della cache delle pagine dalla richiesta`

### Task 2: Copie, validità, lucchetti e pulizia

Requisiti: [R7](overview.md#r7), [R11](overview.md#r11), [R12](overview.md#r12), [R21](overview.md#r21).

**Files:** Modify `includes/page-cache-engine.php`; Test `tests/php/page-cache-store.php`.

**Interfaces — Produces:**

- `wmwp_page_cache_dir(): string`, `wmwp_page_cache_conf(): array`, `wmwp_page_cache_write( string $file, string $content ): bool`
  (file temporaneo e `rename`; da `root` il file passa al proprietario di `wp-content`).
- `wmwp_page_cache_lock( string $name )`: risorsa aperta, o `null` se il file non si apre nemmeno dopo averlo rifatto.
- `wmwp_page_cache_generation(): string`, `wmwp_page_cache_clear( string $why ): void`.
- `wmwp_page_cache_code_state(): string`: impronta dei file; `'?'` se il controllo non si può fare.
- `wmwp_page_cache_save( string $key, array $meta, string $html ): bool`, `wmwp_page_cache_load( string $key ): ?array`.
- `$meta`: `gen`, `db`, `code`, `saved_at`, `day`, `expires_at` (0 = nessuna), `sources`, `uri`, `headers`, `refused` (motivo, o
  `''`).
- `wmwp_page_cache_sweep( int $max_bytes ): array{seen: int, removed: int, bytes: int}`.

- [x] **Step 1: test che fallisce**, con `WMWP_PAGE_CACHE_DIR` su una cartella di prova:
  - una copia salvata si rilegge uguale; con `day` di ieri, `saved_at` di 60 minuti fa (task 14), `expires_at` passato, `gen` o `code` diversi
    `wmwp_page_cache_load()` dà `null`;
  - `wmwp_page_cache_clear( 'x' )` cambia la generazione e `cleared.json` contiene ora, motivo e quante volte è successo oggi;
  - se il file `gen` non si può scrivere si cancella, e senza generazione nessuna copia è valida;
  - disco pieno (cartella in `/dev/shm` riempita): `wmwp_page_cache_save()` dà `false`, non lascia file a metà, e dopo uno
    svuotamento la copia di prima non è valida;
  - cambiata la data di un file di `code_paths`, l'impronta del controllo successivo è diversa;
  - pulizia: con 5 copie da 100 KB e un massimo di 300 KB restano le più recenti, sotto 270 KB; una copia più vecchia
    dell'ultimo svuotamento sparisce anche sotto il massimo.
- [x] **Step 2:** `… tests/php/page-cache-store.php` → FAIL.
- [x] **Step 3: implementare.** Una copia è una riga JSON con `$meta`, poi l'HTML in gzip, in `p/<2 caratteri>/<chiave>`. File
  che entrano nell'impronta del codice: `.php .css .js .json .mo .svg .html` di `code_paths` (tema attivo, plugin,
  `wp-content/languages`, senza `.git`, `node_modules`, `docs`, `tests`), più i file principali degli altri plugin, gli
  `style.css` dei temi, `mu-plugins/*.php`, `wp-includes/version.php` e `wp-config.php`: nome, data e dimensione.
- [x] **Step 4:** PASS; le prove con i permessi si ripetono come `www-data`.
- [x] **Step 5: Commit** `feat(oc:9252): copie delle pagine su file, validità e pulizia`

### Task 3: Le modifiche al database

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-3).

Requisiti: [R4](overview.md#r4), [R17](overview.md#r17), [R19](overview.md#r19).

**Files:** Modify `includes/page-cache-engine.php`; Create `includes/page-cache-watch.php`; Test `tests/php/page-cache-watch.php`.

**Interfaces:**

- Consumes: `wmwp_page_cache_clear()`, `wmwp_page_cache_write()`, `wmwp_page_cache_lock()`.
- Produces:
  - `WMWP_PAGE_CACHE_ROW_TABLES` (`posts`, `postmeta`, `icl_translations`, `users`) e `WMWP_PAGE_CACHE_TABLES` (`terms`,
    `term_taxonomy`, `term_relationships`, `termmeta`, `icl_strings`, `icl_string_translations`, `icl_languages`,
    `icl_locale_map`): l'unico elenco, per le scritture e per il controllo;
  - `wmwp_page_cache_ignores_option( string $name ): bool`;
  - `wmwp_page_cache_db_state( bool $force = false ): string` (`'?'` se il controllo non si può fare);
  - `wmwp_page_cache_watch(): void`: registra le reti, una volta sola;
  - `$GLOBALS['wmwp_page_cache']`: `sources`, `skip`, `nonces`, `transients`, `options_read`, `dirty`.

- [x] **Step 1: test che fallisce.** `$clears( callable $change ): bool` dice se la generazione è cambiata.

```php
$check( $clears( fn() => wp_update_post( [ 'ID' => $post, 'post_title' => 'x' ] ) ), 'contenuto' );
$check( $clears( fn() => $wpdb->update( $wpdb->posts, [ 'menu_order' => 7 ], [ 'ID' => $post ] ) ), 'senza save_post' );
$check( $clears( fn() => update_post_meta( $image, '_test_credit', 'x' ) ), 'dato di una foto' );
$check( $clears( fn() => wp_update_term( $term, 'category', [ 'name' => 'x' ] ) ), 'termine' );
$check( $clears( fn() => update_option( 'blogname', 'x' ) ), 'impostazione caricata a ogni visita' );
$check( $clears( fn() => update_option( $read_option, 'x', false ) ), 'impostazione letta da una pagina' );
$check( ! $clears( fn() => update_option( $unread_option, 'x', false ) ), 'impostazione che nessuna pagina legge' );
$check( ! $clears( fn() => wp_set_post_lock( $post ) ), 'contenuto aperto nel pannello' );
$check( ! $clears( fn() => wp_create_post_autosave( $draft ) ), 'salvataggio automatico' );
$check( ! $clears( fn() => set_transient( 'test_x', time(), 60 ) ), 'dato temporaneo' );
$check( ! $clears( fn() => update_option( 'cron', $cron ) ), 'lavori programmati' );
```

  Poi, con una seconda connessione MySQL e il controllo a 0 secondi: titolo, nome di un termine e impostazione cambiati da fuori
  cambiano `wmwp_page_cache_db_state()`; una tabella estranea no; un database che non risponde lascia l'impronta di prima; una
  scrittura fatta da WordPress non cambia l'impronta una seconda volta al controllo dopo. Un transient di `known_transients`
  riscritto uguale non svuota, con un valore diverso sì.
- [x] **Step 2:** `… tests/php/page-cache-watch.php` → FAIL.
- [x] **Step 3: implementare le reti.**
  - Filtro `query`: `INSERT`, `UPDATE`, `DELETE`, `REPLACE` sulle tabelle dell'elenco e su `options`. Revisioni, bozze
    automatiche, il solo `guid` e i dati `_edit_lock`, `_edit_last`, `_encloseme`, `_pingme`, `_trackbackme` non contano.
  - Una impostazione conta se una pagina l'ha letta (`pre_option` e `SELECT`, salvate in `read-options.json`) o se WordPress la
    carica sempre (`yes`, `on`, `auto`, `auto-on`). Escluse per nome: `_transient*`, `_site_transient*`, `_icl_cache*`,
    `cron`, `action_scheduler_lock*`, `wordfence_*`, `WPML(last*`, `wpml_pull_delivery_state`, `*_lock`, `*.lock`, e
    `ignored_options` del sito.
  - Una scrittura su un'impostazione non ancora conosciuta cambia il file `unread`: chi sta calcolando una pagina se ne accorge.
  - La generazione cambia prima della scrittura e di nuovo alla fine della richiesta, dopo le altre funzioni di chiusura.
- [x] **Step 4: implementare il controllo.** Connessione `mysqli` propria (2 secondi), con le costanti di `wp-config.php`. Tabelle
  con righe da escludere: conteggio, somma e XOR dei CRC32 delle colonne che finiscono nelle pagine; le altre: `CHECKSUM
  TABLE`. Il confronto è voce per voce (`parts.json`): una voce nuova non è una modifica.
- [x] **Step 5:** PASS.
- [x] **Step 6: Commit** `feat(oc:9252): la cache delle pagine si svuota quando cambia il database`

### Task 4: I dati dello shard

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-4).

Requisiti: [R5](overview.md#r5), [R6](overview.md#r6), [R17](overview.md#r17).

**Files:** Modify `includes/page-cache-engine.php`, `includes/page-cache-watch.php`, `includes/live.php`; Create
`includes/page-cache.php` (solo le funzioni per il tema); Modify `index.php`; Test `tests/php/page-cache-sources.php`.

**Interfaces — Produces:**

- `wmwp_page_cache_sources_ok( array $sources ): bool`; `$sources` è `[ <url> => [ 'etag' => string, 'print' => string ] ]`.
- Per il tema e per il plugin, senza effetto a cache spenta:
  - `wmwp_page_cache_source( string $url, $data, string $etag = '' ): void`: da quale dato nasce la pagina;
  - `wmwp_page_cache_unread( string $url, string $etag ): void`: dato che lo shard non ha dato; con l'`etag` di una copia la
    pagina si salva, senza no;
  - `wmwp_page_cache_skip( string $why ): void`: la pagina non si salva;
  - `wmwp_page_cache_source_state( string $url ): string`: ultima impronta vista dal controllo, `''` se manca.

- [x] **Step 1: test che fallisce**, con file veri di `tests/fixtures` serviti dal sito, come in `tests/php/live.php`:
  - file uguale → `true` e una richiesta sola in un minuto; file cambiato → `false`; risposta 304 → impronta uguale all'`etag`;
  - risposta senza `ETag` che cambia solo in `generated_at` → `true`; se cambia `data` → `false`;
  - 12 dati su un host che non risponde → `true` in meno di 2,5 secondi, e la chiamata dopo in meno di 0,1;
  - `wmwp_live_get()` e `wmwp_live_get_many()` fallite: con una copia in mano la fonte ha l'`etag` della copia, senza copia
    `skip` vale `missing-data`; lo stesso quando l'host è già caduto e la richiesta non parte;
  - una richiesta non bloccante o verso un host che non è dello shard non aggiunge fonti; una richiesta diversa da GET verso lo
    shard impedisce il salvataggio.
- [x] **Step 2:** `… tests/php/page-cache-sources.php` → FAIL.
- [x] **Step 3: implementare.** Controlli in parallelo (`curl_multi`), 2 secondi in tutto, un lucchetto per dato: chi non lo
  prende usa l'impronta che c'è. Un host che non risponde non si richiama per 60 secondi. Le fonti si raccolgono da
  `http_api_debug`; per i dati letti da una copia nelle impostazioni (`config.json`, overlay) la fonte la dichiara la funzione
  che legge la copia, `wmwp_app_config()` e `wmwp_app_overlays()`. Transient conosciuti: `wmwp_shards_config`,
  `wmwp_webapp_redirects`; seguito: `wmwp_detail_index`.
- [x] **Step 4:** PASS, e `tests/php/live.php`, `app-config.php`, `app-overlays.php`, `detail-cache.php` restano PASS.
- [x] **Step 5: Commit** `feat(oc:9252): le copie delle pagine seguono i dati dello shard`

### Task 5: Servire e salvare

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-5).

Requisiti: [R1](overview.md#r1), [R8](overview.md#r8), [R13](overview.md#r13), [R14](overview.md#r14), [R17](overview.md#r17),
[R18](overview.md#r18), e la parte di [R16](overview.md#r16) sul file rimasto.

**Files:** Create `includes/page-cache-serve.php`, `includes/page-cache-dropin.php`; Modify `includes/grid.php`; Test
`tests/php/page-cache-http.php`.

**Interfaces:**

- Consumes: tutto il motore e `wmwp_page_cache_watch()`.
- Produces: `wmwp_page_cache_serve(): void`; `wmwp_page_cache_refusal( string $html, array $headers, int $status, array $state ): string`
  (`''` se la pagina si può salvare).
- Intestazioni: `X-WMWP-Cache: hit`, `miss` o `bypass; <motivo>`; su `miss` anche `X-WMWP-Cache-Saved: yes` o `no; <motivo>`.
- Motivi di `bypass` oltre a quelli del task 1: `head`, `lock`. Motivi di `no`: `status-<n>`, `cookie`, `no-store`,
  `stale-copy`, `missing-data`, `incomplete`, `logged-in`, `check-failed`, `too-short`, `visitor-address`, `nonce`,
  `option-changed`.

- [x] **Step 1: test che fallisce**, con richieste vere a `127.0.0.1` e l'`Host` del sito:
  - prima `miss` e `yes`, poi `hit` con lo stesso HTML e le stesse intestazioni; `HEAD` con copia → `hit` senza corpo, senza
    copia → `bypass; head`;
  - senza `Accept-Encoding` la risposta è HTML leggibile; con gzip c'è `Vary: Accept-Encoding`;
  - 20 richieste insieme della stessa pagina: un solo `miss`;
  - un segno messo in ogni intestazione della richiesta non compare nella copia; la pagina che scrive l'indirizzo del
    visitatore dà `no; visitor-address`;
  - pagine finte registrate dal test: con un cookie `no; cookie`, con un nonce scritto `no; nonce`, con un nonce solo creato
    `yes`, interrotta prima di `wp_footer` `no; incomplete`, 404 `no; status-404`;
  - `day` e impronta del codice salvati sono quelli dell'inizio del calcolo: cambiati durante il calcolo, la copia non vale;
  - un transient che il plugin non conosce, letto dalla pagina e con 20 secondi di vita, dà una copia che scade con lui;
  - con un evento WP-Cron scaduto, una pagina servita dalla copia lo fa partire;
  - motore con un errore di sintassi, o cartella del plugin tolta: il sito risponde 200 senza `X-WMWP-Cache`, e quando il plugin
    torna la prima risposta è `miss`.
- [x] **Step 2:** `… tests/php/page-cache-http.php` → FAIL.
- [x] **Step 3: il drop-in**, per intero perché gira quando tutto il resto può mancare (`%SLUG%` è la cartella del plugin):

```php
<?php
// WP Package: cache delle pagine (oc:9252). Scritto dal plugin: non si modifica a mano.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$wmwp_page_cache_dir  = defined( 'WMWP_PAGE_CACHE_DIR' ) ? WMWP_PAGE_CACHE_DIR : WP_CONTENT_DIR . '/cache/wp-package-pages';
$wmwp_page_cache_file = ( defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : WP_CONTENT_DIR . '/plugins' ) . '/%SLUG%/includes/page-cache-serve.php';
try {
	if ( ! is_file( $wmwp_page_cache_file ) ) {
		@unlink( $wmwp_page_cache_dir . '/gen' ); // Plugin tolto: le copie di prima non valgono più
	} elseif ( ! is_file( $wmwp_page_cache_dir . '/off' ) ) {
		require_once $wmwp_page_cache_file;
		wmwp_page_cache_serve();
	}
} catch ( Throwable $e ) {
	error_log( 'WP Package, cache delle pagine: ' . $e->getMessage() );
}
```

- [x] **Step 4: implementare `wmwp_page_cache_serve()`.**
  1. Senza `conf.json`, o da riga di comando, non fa niente.
  2. Prima del calcolo riscrive `REQUEST_URI`, `QUERY_STRING`, `$_GET` e `$_REQUEST` con l'indirizzo ripulito, svuota `$_COOKIE`,
     toglie le intestazioni della richiesta tranne `HTTP_HOST`, `HTTP_X_FORWARDED_PROTO` e `HTTP_X_FORWARDED_FOR`, e le
     credenziali. `REMOTE_ADDR` resta.
  3. Un lucchetto per pagina, 15 secondi al massimo, poi si calcola lo stesso. Una pagina non salvabile lo dice per 30 secondi:
     le altre richieste non aspettano.
  4. Il salvataggio è nel callback di `ob_start()`, dentro `try`/`catch`: qualunque errore restituisce l'HTML com'è. Dalla copia
     si tolgono le righe di `strip`; quella predefinita copre lo script di servizio dei plugin di sicurezza più diffusi.
  5. WP-Cron: una richiesta locale senza aspettare la risposta, quando è passata l'ora di `cron-next` (al massimo una ogni 10
     secondi) e comunque una al minuto; mai con `DISABLE_WP_CRON`.
- [x] **Step 5:** `includes/grid.php`: le griglie senza dati (`wmwp_grid_message()`) chiamano `wmwp_page_cache_skip( 'missing-data' )`.
- [x] **Step 6:** PASS; una pagina pronta sotto 0,05 secondi, mediana di 50 richieste.
- [x] **Step 7: Commit** `feat(oc:9252): le pagine già calcolate si servono da file`

### Task 6: Interruttore, configurazione e riquadro

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-6).

Requisiti: [R3](overview.md#r3), [R9](overview.md#r9), [R10](overview.md#r10), [R11](overview.md#r11), [R15](overview.md#r15),
[R16](overview.md#r16), [R20](overview.md#r20).

**Files:** Modify `includes/page-cache.php`, `includes/settings.php`, `index.php`, `uninstall-cleanup.php`; Create
`includes/class-wmwp-page-cache-command.php`; Test `tests/php/page-cache-panel.php`, `tests/php/uninstall.php`.

**Interfaces — Produces:**

- Option `wmwp_page_cache_enabled` (`'1'` o `'0'`): cambiarla, dal pannello o con WP-CLI, accende o spegne subito.
- `wmwp_page_cache_blockers(): string[]`: perché non si può accendere: manca `WP_CACHE` in `wp-config.php` (con la riga da
  aggiungere), `wp-content` non scrivibile, `advanced-cache.php` di un altro plugin, multisito.
- `wmwp_page_cache_sync(): void`: su `wp_loaded`, a cache accesa: rimette il drop-in se manca o è diverso, riscrive `conf.json`
  se da allora sono cambiati generazione o codice, programma la pulizia.
- `wmwp_page_cache_facet_params( array $facets ): array{list: string[], text: string[]}`: cursori fra i testi, il resto fra le
  liste.
- Filtro `wmwp_page_cache_config`: riceve la configurazione del plugin (`list`: `layer` e filtri di `wmwp_search_sources()`;
  `text`: nomi di `wmwp_search_params()`), il tema aggiunge i suoi valori.
- Azioni `wmwp_page_cache_switch` e `wmwp_page_cache_clear` di `admin-post.php`, con nonce e `manage_options`.
- `wmwp_page_cache_status(): array{pages: int, bytes: int, cleared_at: ?int, cleared_why: string, clears_today: int, shard_ok: ?int, shard_failed: ?int, db_ok: ?int, db_failed: ?int}`.

- [x] **Step 1: test che fallisce.**
  - A plugin nuovo l'option manca, `advanced-cache.php` non c'è, le risposte non hanno `X-WMWP-Cache`.
  - Accesa: drop-in uguale al modello, `conf.json` con `q`, `tab`, `pg`, `view` e `layer`; dopo aver aggiunto un filtro con
    `wmwp_page_cache_config` e svuotato, `conf.json` lo contiene.
  - Spenta: drop-in, copie ed evento spariscono; il file `off` del server vince sull'option e il riquadro lo dice.
  - Un `advanced-cache.php` di altri non si sovrascrive e non si cancella; il riquadro dice il motivo.
  - Le due azioni senza nonce o da un redattore rispondono 403; «Svuota la cache» cambia la generazione e scrive il motivo.
  - Il riquadro mostra pagine, spazio, ultimo svuotamento con il motivo, quanti oggi, ultimi controlli riusciti e falliti; ogni
    campo ha un'etichetta, e l'esito di un'azione è in un messaggio con `role="status"`.
  - Disattivato il plugin non restano drop-in, cartella delle copie ed evento; l'option è nell'elenco di `wmwp_uninstall_options()`.
  - `wp wmwp page-cache off` lanciato da `root` lascia file che `www-data` può riscrivere.
- [x] **Step 2:** `… tests/php/page-cache-panel.php` → FAIL.
- [x] **Step 3: implementare.** Il riquadro è una sezione `wmwp-page-cache` dopo il form delle impostazioni, con i suoi form,
  come i pulsanti «Aggiorna ora». Se la cache è accesa e WP-CLI non ha caricato il drop-in, il plugin chiama
  `wmwp_page_cache_watch()` appena parte. La pulizia è l'evento `wmwp_page_cache_sweep`, ogni 5 minuti.
- [x] **Step 4:** traduzione italiana dei testi nuovi, con i comandi del README, sezione «Traduzioni».
- [x] **Step 5:** PASS.
- [x] **Step 6:** riquadro provato da tastiera e con VoiceOver in Safari, contrasto WCAG 2.2 AA, a 1280 e 390 px.
- [x] **Step 7: Commit** `feat(oc:9252): interruttore e riquadro della cache delle pagine`

### Task 7: Documenti e versione

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-7).

Requisito: [R15](overview.md#r15).

**Files:** Modify `README.md`, `CHANGELOG.md`, `index.php`.

- [x] **Step 1:** `README.md`: sezione «Cache delle pagine» (cosa fa, `WP_CACHE`, intestazioni e motivi, cosa la svuota,
  comandi, file `off`), filtro e funzioni per i temi in «Filter hook», comandi in «WP-CLI», i sei test in «Test».
- [x] **Step 2:** versione 0.17.0 in `index.php` (intestazione e `WMWP_VERSION`) e voce del `CHANGELOG.md`.
- [x] **Step 3:** `grep -rniE 'forestas|sardegna' includes/page-cache* includes/class-wmwp-page-cache* tests/php/page-cache*` →
  nessuna riga.
- [x] **Step 4: Commit** `docs(oc:9252): cache delle pagine nel README, versione 0.17.0`

### Task 8: Prova completa sulla copia uguale alla produzione

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-8).

Verifica di tutti i requisiti, insieme al child: [R1](overview.md#r1), [R4](overview.md#r4), [R5](overview.md#r5),
[R6](overview.md#r6), [R14](overview.md#r14), [R18](overview.md#r18), [R19](overview.md#r19).

- [x] **Step 1:** nella copia di prova si toglie il prototipo e si mette il codice dei due repo.
- [x] **Step 2:** si rilanciano le serie del controllo dei rischi con le intestazioni nuove. Atteso: tutte riuscite; alla fine 16
  copie su 16 uguali alla pagina calcolata.
- [x] **Step 3:** 4 giri di aggiornamento, 160 visite e una news aperta nel pannello: nessuno svuotamento.
- [x] **Step 4:** tutti i test PHP e JS del plugin (JS con Node 22): PASS.
- [x] **Step 5:** esiti in `notes.md`. Un requisito che non passa si corregge e si riprova qui, prima della PR.

## Aggiunte del 30/12/2026

I requisiti sono in [notes.md](notes.md#modifiche-ai-requisiti). Ogni task comincia dal test che fallisce.

### Task 9: La copia di prima mentre si calcola quella nuova

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-9).

Requisiti: [R22](overview.md#r22), [R4](overview.md#r4) e [R18](overview.md#r18) come sono scritti in [notes.md](notes.md#modifiche-ai-requisiti).

**Files:** Modify `includes/page-cache-engine.php`, `includes/page-cache-serve.php`, `includes/page-cache-watch.php`; Test
`tests/php/page-cache-store.php`, `page-cache-watch.php`, `page-cache-http.php`.

**Interfaces — Produces:**

- `wmwp_page_cache_hide(): void` e `wmwp_page_cache_hide_mark(): string`: file `hide`, un segno che ogni copia porta con sé (`hide`
  nei suoi dati). Quando cambia, le copie di prima non si mostrano più. Lo cambiano gli svuotamenti `start`, `button` e `command`.
- `wmwp_page_cache_query_hides( string $table, string $sql ): bool`: contenuto cancellato, non più pubblico o con una password.
- `wmwp_page_cache_previous( string $key ): ?array`: copia superata che si può mostrare: stesso segno, stesso giorno, stessi file.
- `WMWP_PAGE_CACHE_PREVIOUS_FOR = 10`: secondi dall'inizio del calcolo, scritto nel lucchetto da chi calcola.
- `X-WMWP-Cache: stale`.

- [x] **Step 1: test che fallisce.** Dieci visite insieme dopo una modifica: una calcola, nove ricevono subito la pagina di prima; la
  visita dopo riceve quella nuova. Dopo il pulsante nessuna riceve quella di prima. Oltre i 10 secondi si aspetta. Una pagina che non
  si può più salvare perde la copia di prima. Una copia superata resta su disco fino alla pulizia successiva.
- [x] **Step 2: implementare**, poi PASS.

### Task 10: La pagina non cambiata non si riscarica

Requisito: [R23](overview.md#r23), in [notes.md](notes.md#modifiche-ai-requisiti).

**Files:** Modify `includes/page-cache-engine.php`, `includes/page-cache-serve.php`; Test `tests/php/page-cache-http.php`.

**Interfaces — Produces:** `etag` nei dati della copia (impronta di intestazioni e HTML), `ETag: W/"…"` e, se la pagina non dice altro,
`Cache-Control: no-cache` nelle risposte `hit` e `stale`; `304` se `If-None-Match` contiene quell'impronta.

- [x] **Step 1: test che fallisce.** 304 senza corpo con l'impronta giusta, anche in un elenco o con `-gzip`; 200 con un'altra, dopo una
  modifica o da collegati; stessa impronta per una pagina ricalcolata uguale; il `Cache-Control` della pagina resta il suo.
- [x] **Step 2: implementare**, poi PASS.

### Task 11: Le pagine principali pronte da sole

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-11).

Requisito: [R24](overview.md#r24), in [notes.md](notes.md#modifiche-ai-requisiti).

**Files:** Create `includes/page-cache-prepare.php`; Modify `includes/page-cache.php`, `includes/page-cache-watch.php`,
`includes/page-cache-serve.php`, `index.php`; Test `tests/php/page-cache-panel.php`.

**Interfaces — Produces:**

- Chiave `prepare` di `wmwp_page_cache_config`: percorsi, 10 al massimo; di base la home.
- Evento `wmwp_page_cache_prepare`, programmato alla fine di una richiesta che ha svuotato: dopo 5 secondi, e non prima di un minuto
  dall'ultima preparazione. La preparazione gira anche dopo la pulizia, ogni 5 minuti.
- `wmwp_page_cache_prepare_each( array $paths, callable $ask ): int`: una alla volta, pausa lunga quanto il calcolo e mai meno di mezzo
  secondo, stop se una pagina ci mette più di 5 secondi o se ne sono passati 30.

- [x] **Step 1: test che fallisce.** La configurazione ha la home; un sito ne dichiara altre, al massimo 10; uno svuotamento programma un
  evento solo; dopo l'evento la prima visita è `hit`; una pagina valida non si rifà; con il server lento ci si ferma; spenta la cache
  l'evento sparisce.
- [x] **Step 2: implementare**, poi PASS.

### Task 13: Lo storico degli svuotamenti

Requisito: [R25](overview.md#r25), in [notes.md](notes.md#modifiche-ai-requisiti).

**Files:** Modify `includes/page-cache-engine.php`, `includes/page-cache.php`; Test `tests/php/page-cache-store.php`,
`tests/php/page-cache-panel.php`.

**Interfaces — Produces:** `recent` in `cleared.json` (`[ora, motivo]`, dal più recente, 100 al massimo);
`wmwp_page_cache_clears(): list<array{at: int, why: string}>`; `clears_hour` in `wmwp_page_cache_status()`.

- [x] **Step 1: test che fallisce.** Ordine, ora e motivo; non oltre 100; un file di prima o rovinato non rompe niente; nel riquadro i
  motivi dell'ultima ora dal più frequente e gli ultimi 20 chiusi; il motivo non porta HTML; con uno solo niente elenco.
- [x] **Step 2: implementare**, poi PASS.

### Task 14: La durata massima, di base 60 minuti

Requisito: [R7](overview.md#r7), in [notes.md](notes.md#modifiche-ai-requisiti).

**Files:** Modify `includes/page-cache-engine.php`, `includes/page-cache.php`, `uninstall-cleanup.php`, `languages/`; Test
`tests/php/page-cache-store.php`, `tests/php/page-cache-panel.php`, `tests/php/uninstall.php`.

**Interfaces — Produces:** option `wmwp_page_cache_max_age` (secondi: 3600, 28800 o 86400); `wmwp_page_cache_chosen_max_age(): int` per il
pannello, `max_age` in `conf.json` e `wmwp_page_cache_max_age(): int` per il motore; azione `duration` di `wmwp_page_cache_action()`.

- [x] **Step 1: test che fallisce.** Una copia di 3601 secondi fa non vale, una di 3500 sì; senza uno svuotamento chi arriva durante il
  ricalcolo riceve ancora quella scaduta; il riquadro non la conta; la pulizia la toglie al secondo giro.
- [x] **Step 2: implementare**: `WMWP_PAGE_CACHE_MAX_AGE` a 3600, usato anche da `wmwp_page_cache_cutoff()`; poi PASS.
- [x] **Step 3: test che fallisce.** Tre durate nel riquadro, di base la prima; solo amministratori, con il loro nonce; un valore diverso si
  rifiuta o vale un'ora; vale da subito e non svuota; il tema non la cambia; il motore la rispetta.
- [x] **Step 4: implementare**, poi PASS.
- [x] **Step 5: correzioni della review**, ognuna con il suo test (i difetti sono in [notes.md](notes.md#bug-trovati)):
  `wmwp_page_cache_is_enabled_now(): bool` rilegge l'interruttore prima di creare o togliere i file; `wmwp_page_cache_put_dropin(): void`
  scrive solo il file fuori dal plugin quando la cache è ferma con `off`; `wmwp_page_cache_max_age_changed(): void` riscrive la
  configurazione solo se la durata è diversa; all'accensione l'option della durata si crea; una copia appena scritta non è detta `stale`;
  una copia con la data nel futuro non vale.

### Task 12: Documenti e prova completa

- [x] **Step 1:** `README.md`, `CHANGELOG.md` e `docs/knowledge/9252-cache-delle-pagine.md`.
- [x] **Step 2:** tutti i test PHP e JS del plugin; prova con il child sulla copia uguale alla produzione.
- [x] **Step 3:** review con un agente che non conosce il lavoro, finché non restano bloccanti.

## Dopo il codice

Review con un agente che non conosce il lavoro, primo commit del dev, PR verso `develop` chiusa con squash and merge. Poi dev e UAT,
con le istruzioni del piano di `wp-forestas`. La produzione solo quando lo decide il dev.
