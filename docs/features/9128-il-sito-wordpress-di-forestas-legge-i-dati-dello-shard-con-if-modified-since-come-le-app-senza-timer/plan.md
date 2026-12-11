> Ticket: oc:9128
> Stato: seguito, con 6 divergenze annotate in notes.md

# Dati dello shard con richieste condizionali, senza timer — piano di implementazione (wp-package)

> **Per chi esegue:** usare superpowers:subagent-driven-development o superpowers:executing-plans, task per task. I
> passi sono caselle (`- [ ]`). **Nessun commit automatico:** i passi «Commit» sono istruzioni per il dev.

**Goal:** `config.json`, overlay e icone si leggono da AWS con una richiesta condizionale dalla pagina che li usa, il
dettaglio di tracce e POI a ogni visita, i POI del giro delle tracce da AWS con una richiesta condizionale; spariscono
l'evento WP-Cron del config e le righe `config`, `details` e `icons` del pannello.

**Architecture:** un file nuovo, `includes/live.php`, tiene ciò che serve a tutte le letture «dal vivo»: quando sono
ammesse (pagina del front-end da `template_redirect` in poi), una volta per richiesta, la richiesta condizionale con
timeout di 3 secondi che non riprova un host già caduto nella stessa richiesta, e un lucchetto atomico. Config,
overlay e icone chiamano questi helper dalle funzioni con cui il codice li legge già (`wmwp_app_config()`,
`wmwp_app_overlays()`, `wmwp_poi_layers()`, `wmwp_icon_svg()`); il dettaglio perde la cache breve e tiene solo la copia
di 6 ore; il giro delle tracce legge `pois.geojson` da AWS con la sua copia compressa.

**Tech Stack:** PHP 8.3 / WordPress, test PHP con `wp eval-file` e shard finto (`pre_http_request`), `node --test`.

**Spec:** [overview.md](overview.md) e l'overview gemella in `wp-forestas`
(`docs/features/9128-…/overview.md`), che usa il pannello e l'azione definiti qui.

## Global Constraints

- Identificatori in inglese; commenti, docs e commit in italiano; scope `oc:9128`. Nessun commit durante l'esecuzione.
- Indirizzi AWS (`aws_api` di `wmwp_configured_api_urls()`): `<aws_api>/<app>/config.json`, `<aws_api>/json/icons.json`,
  `<aws_api>/tracks/<id>.json`, `<aws_api>/<app>/pois.geojson`. Il dettaglio dei POI resta `<origin>/api/ec/poi/<id>`.
- Richiesta condizionale = `If-None-Match` con l'`ETag` salvato **e** `If-Modified-Since` con il `Last-Modified`
  salvato, solo se la copia viene dallo stesso indirizzo. Un `304` non scrive niente nel database.
- Timeout nelle pagine: 3 secondi (`WMWP_LIVE_TIMEOUT`). Il dettaglio tiene il suo (`WMWP_DETAIL_TIMEOUT`, 5 s), il giro
  delle tracce il suo (`WMWP_DETAIL_LIST_TIMEOUT`, 10 s).
- [R9](overview.md#r9) vale per i file di [R1](overview.md#r1) e [R2](overview.md#r2) (config, overlay, icone): sono
  loro che oggi passano da `init` in ogni richiesta PHP. Il dettaglio ([R3](overview.md#r3), [R11](overview.md#r11)) si
  chiede dove lo si chiede già oggi: pagina di dettaglio, redirect per id, letture degli indirizzi vecchi nel giro delle
  tracce.
- Nessun timer nuovo: niente WP-Cron, niente cache a scadenza che decide quando richiedere. Le scadenze che restano
  servono solo a liberare spazio (6 ore il dettaglio, un giorno le icone).
- Testi nuovi o tolti: inglese nel codice, italiano in `languages/` (README, «Traduzioni»). Versione 0.12.0.
- Comando dei test PHP: `docker exec wordpress-forestas wp --allow-root eval-file wp-content/plugins/wp-package/tests/php/<file>.php`;
  i test forzano le richieste dal vivo con `add_filter( 'wmwp_live_requests', '__return_true' )` e azzerano lo stato
  della richiesta con `wmwp_live_reset()`.

## Review Focus

- **AWS che non risponde (timeout, non un 5xx)**: una pagina aspetta al più 3 secondi in tutto, non 3 per il config, 3
  per ognuno dei 5 overlay e 3 per le icone — test nei Task 1 e 3.
- **Sito appena aggiornato dalla 0.11.0**: la copia del config ha l'indirizzo vecchio
  (`<origin>/api/app/webmapp/<app>/config.json`). wp-admin, WP-Cron e `init` continuano a leggerla (mai null: le
  regole di rewrite delle aree non si perdono) finché una pagina non la rinnova da AWS — test nel Task 2.
- **`304` del config a ogni pagina**: nessuna scrittura e nessun `update_option_wmwp_app_config_v2`, che svuoterebbe
  gli slug delle aree a ogni visita (`area-pages.php:338`) — test nel Task 2.
- **Lucchetto rimasto preso** (errore fatale o timeout di PHP a metà lavoro): dopo 60 secondi un'altra pagina lo
  riprende — test nel Task 1.
- **Dettaglio chiesto più volte nella stessa pagina** (`wmwp_detail_load()` lo richiede con `$fresh` se il nome non
  torna): una sola richiesta alla fonte per richiesta — test nel Task 5.

---

### Task 1: letture dal vivo (helper comuni)

Copre la parte comune di [R9](overview.md#r9) e [R10](overview.md#r10).

**Files:**
- Create: `includes/live.php`
- Modify: `index.php` (`require_once` subito dopo `includes/http.php`)
- Test: `tests/php/live.php` (nuovo)

**Interfaces:**
- Produces:
  - `const WMWP_LIVE_TIMEOUT = 3;`, `const WMWP_LIVE_LOCK_OPTION = 'wmwp_live_lock';`, `const WMWP_LIVE_LOCK_TTL = MINUTE_IN_SECONDS;`
  - `wmwp_live_allowed(): bool` — vero solo con `did_action( 'template_redirect' )` e fuori da wp-admin, admin-ajax,
    REST (`REST_REQUEST`), WP-Cron e WP-CLI; poi filter `wmwp_live_requests` (bool).
  - `wmwp_live_once( string $key ): bool` — vero la prima volta per chiave nella richiesta (`config`, `overlays`, `icons`).
  - `wmwp_live_reset(): void` — azzera lo stato della richiesta (`$GLOBALS['wmwp_live']`: chiavi già usate, host caduti,
    memoria dei dettagli del Task 5).
  - `wmwp_live_get( string $url, ?array $copy, int $timeout = WMWP_LIVE_TIMEOUT ): array{code: int, body: string, etag: string, last_modified: string, error: string}`
    — GET a `wmwp_server_url( $url )` con `If-None-Match` = `$copy['etag']` e `If-Modified-Since` =
    `$copy['last_modified']` quando non vuoti. Un `WP_Error` dà `code` 0 e segna l'host come caduto per la richiesta:
    le chiamate seguenti allo stesso host rispondono `code` 0 senza rete.
  - `wmwp_live_lock( callable $work ): bool` — esegue `$work` con il lucchetto; falso, senza eseguirlo, se un'altra
    richiesta lo tiene. Lucchetto atomico: `INSERT IGNORE` della riga `WMWP_LIVE_LOCK_OPTION` (valore `time()`,
    autoload `off`) con `$wpdb`, preso solo se inserisce una riga; una riga più vecchia di `WMWP_LIVE_LOCK_TTL` si
    cancella confrontando il valore letto e si riprova una volta; rilascio in `finally`. Niente `get_option`: la riga
    non passa dalla cache delle opzioni.

- [ ] **Step 1: test che falliscono** — `tests/php/live.php`, stessa forma di `tests/php/app-config.php` (salva e
  rimette filter e riga del lucchetto, anche con `set_exception_handler`). Shard finto su `https://aws.test/`:
  - `false === wmwp_live_allowed()` in WP-CLI; con il filter a vero → `true`;
  - `wmwp_live_once( 'x' )` → `true`, poi `false`; dopo `wmwp_live_reset()` → `true`;
  - `wmwp_live_get( 'https://aws.test/a.json', [ 'etag' => '"e"', 'last_modified' => 'Tue, 24 Nov 2026 05:00:32 GMT' ] )`
    → la richiesta porta i due header e `timeout` 3; risposta finta 304 → `code` 304; risposta 200 con `etag` `"f"` →
    `body`, `etag` `"f"` e `last_modified` dagli header;
  - `WP_Error` da `aws.test` → `code` 0; una seconda chiamata a `https://aws.test/b.json` non fa richieste; una a
    `https://other.test/c.json` sì;
  - `wmwp_live_lock( fn )` esegue `fn` e restituisce `true`, poi la riga non c'è; dentro `fn` un secondo
    `wmwp_live_lock()` restituisce `false` senza eseguire; con la riga a `time() - 61` il lucchetto si prende; con
    un'eccezione dentro `fn` la riga sparisce e l'eccezione esce.
- [ ] **Step 2:** lanciare il test → `FAIL` (funzioni mancanti).
- [ ] **Step 3:** scrivere `includes/live.php` e il `require_once`.
- [ ] **Step 4:** test → `PASS`.
- [ ] **Step 5: Commit** — `feat(oc:9128): helper per le letture dal vivo dello shard`

### Task 2: `config.json` da AWS a richiesta, senza WP-Cron

Copre [R1](overview.md#r1) (config), [R7](overview.md#r7), [R8](overview.md#r8), [R10](overview.md#r10) e la riga
`config` di [R6](overview.md#r6).

**Files:**
- Modify: `includes/app-config.php`, `includes/app-overlays.php` (solo l'`add_action` su `WMWP_APP_CONFIG_CRON_HOOK`),
  `includes/data-refresh.php` (voce `config`, `wmwp_data_refresh_config()`, `wmwp_data_config_cron_done()`)
- Test: `tests/php/app-config.php` (riscritto nella parte dello scarico; i box `horizontal_scroll` restano),
  `tests/php/map-tiles.php`, `tests/php/data-refresh.php`

**Interfaces:**
- Consumes: Task 1.
- Produces:
  - `wmwp_app_config_url(): string` — `<aws_api>/<app>/config.json`, '' senza `aws_api` o app.
  - `wmwp_app_config_legacy_url(): string` — `<origin>/api/app/webmapp/<app>/config.json`: la copia della 0.11.0 vale
    finché una pagina non la rinnova.
  - `wmwp_app_config(): ?array` — se `wmwp_live_allowed()` e `wmwp_live_once( 'config' )` chiama
    `wmwp_app_config_sync()`; poi la copia se il suo `url` è uno dei due indirizzi, altrimenti null. Non pianifica niente.
  - `wmwp_app_config_fetch(): string` — `'new'` (200 con `MAP`, copia salvata con `url`, `etag`, `last_modified`),
    `'same'` (304: nessuna scrittura), `'error'` (copia intatta, riga nel log). Validatori solo se la copia ha
    l'indirizzo AWS. Sostituisce `wmwp_app_config_refresh()`.
  - `wmwp_app_config_sync(): void` — dentro `wmwp_live_lock()`: `wmwp_app_config_fetch()`; con `'new'` segna
    `wmwp_live_once( 'overlays' )`, chiama `wmwp_app_overlays_refresh()` e poi `do_action( 'wmwp_data_config_refreshed' )`.
  - `wmwp_data_legacy_cleanup(): void` (in `data-refresh.php`, su `init` priorità 20) — se
    `wp_next_scheduled( WMWP_APP_CONFIG_CRON_HOOK )` trova l'evento: `wp_clear_scheduled_hook()` e
    `delete_option( 'wmwp_app_config_failed_at' )`. `WMWP_APP_CONFIG_CRON_HOOK` resta solo per questo.
  - Tolti: `WMWP_APP_CONFIG_TIMEOUT`, `WMWP_APP_CONFIG_FAILED_OPTION`, `WMWP_APP_CONFIG_RETRY`,
    `wmwp_app_config_schedule()`, `wmwp_app_config_refresh()`, i tre `add_action( WMWP_APP_CONFIG_CRON_HOOK, … )`, la
    voce `config` di `wmwp_data_sources()`, `wmwp_data_refresh_config()`, `wmwp_data_config_cron_done()`.

- [ ] **Step 1: test che falliscono** — in `tests/php/app-config.php`, shard finto su `/1/config.json` di `aws_api`,
  contatore delle richieste e degli `update_option_wmwp_app_config_v2`:
  - senza filter (WP-CLI): `null === wmwp_app_config()`, 0 richieste, `false === wp_next_scheduled( WMWP_APP_CONFIG_CRON_HOOK )`;
  - con il filter e `wmwp_live_reset()`: `wmwp_app_config()` → 1 richiesta a `wmwp_app_config_url()` con `timeout` 3,
    copia con `etag` `"a"`; una seconda `wmwp_app_config()` → sempre 1 richiesta;
  - reset, risposta 304 → la richiesta porta `If-None-Match: "a"` e `If-Modified-Since`; 0 `update_option`; stessa copia;
  - reset, 200 nuovo → `did_action( 'wmwp_data_config_refreshed' )` +1; reset, 304 → invariato;
  - riga del lucchetto presa (`time()`) e reset → 0 richieste, `wmwp_app_config()` dà la copia;
  - copia con `url` = `wmwp_app_config_legacy_url()`: senza filter la dà; con il filter la richiesta parte senza
    `If-None-Match`, e dopo il 200 la copia ha `url` = `wmwp_app_config_url()`;
  - copia con un `url` di un altro shard → null;
  - 500 e JSON senza `MAP` → `'error' === wmwp_app_config_fetch()`, copia invariata;
  - `wp_schedule_event( time(), 'hourly', WMWP_APP_CONFIG_CRON_HOOK )` e `update_option( 'wmwp_app_config_failed_at', 1 )`
    → dopo `wmwp_data_legacy_cleanup()` nessun evento e nessuna option.
  In `tests/php/map-tiles.php` il finto risponde su `<aws_api>/1/config.json` e lo scarico passa da
  `wmwp_app_config_fetch()`. In `tests/php/data-refresh.php`: `! isset( wmwp_data_sources()['config'] )`.
- [ ] **Step 2:** lanciare i tre test → `FAIL`.
- [ ] **Step 3:** scrivere le modifiche; docblock di `app-config.php` e di `wmwp_app_home_scrolls()` senza «cron».
- [ ] **Step 4:** i tre test → `PASS`; `app-filters.php`, `area-pages-rows.php`, `area-pages-route.php` → `PASS`.
- [ ] **Step 5: Commit** — `feat(oc:9128): config.json da AWS con richiesta condizionale dalla pagina, senza WP-Cron`

### Task 3: overlay a richiesta

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-3-overlay-a-richiesta)

Copre [R1](overview.md#r1) (overlay) e [R9](overview.md#r9) per gli overlay.

**Files:**
- Modify: `includes/app-overlays.php`
- Test: `tests/php/app-overlays.php`

**Interfaces:**
- Consumes: Task 1, `wmwp_app_config()` del Task 2.
- Produces:
  - `wmwp_app_overlays_sync(): void` — chiamata in testa a `wmwp_app_overlays()` e `wmwp_poi_layers()`: prima
    `wmwp_app_config()`, poi, se `wmwp_live_allowed()` e `wmwp_live_once( 'overlays' )`,
    `wmwp_live_lock( 'wmwp_app_overlays_refresh' )`.
  - `wmwp_app_overlays_refresh(): bool` — come oggi, ma ogni geojson passa da `wmwp_live_get( $url, $prev )`; tolto
    `WMWP_APP_OVERLAYS_TIMEOUT`.

- [ ] **Step 1: test che falliscono** — in `tests/php/app-overlays.php`, con il filter e copie di config e overlay
  già salvate (fixture attuali), contatore per indirizzo:
  - `wmwp_app_overlays( 'it' )` → una richiesta per overlay, con i validatori salvati; poi `wmwp_poi_layers()` nella
    stessa richiesta → nessuna richiesta in più;
  - reset, overlay 200 con un'area nuova (fixture con un `layer_id` di `MAP.layers` in più) → `wmwp_app_overlays( 'it' )`
    la mostra;
  - reset, config 200 nuovo → ogni overlay chiesto una volta sola nella richiesta;
  - reset, `WP_Error` sul primo overlay → 1 richiesta in tutto, aree di prima;
  - senza filter → 0 richieste.
- [ ] **Step 2:** test → `FAIL`.
- [ ] **Step 3:** scrivere le modifiche; docblock in testa al file senza «cron».
- [ ] **Step 4:** test → `PASS`; `area-map-paths.php`, `area-map-render.php`, `search-pois.php` → `PASS`.
- [ ] **Step 5: Commit** — `feat(oc:9128): overlay da AWS con richiesta condizionale dalla pagina`

### Task 4: icone a richiesta

Copre [R2](overview.md#r2) e la riga `icons` di [R6](overview.md#r6).

**Files:**
- Modify: `includes/icons.php`, `includes/data-refresh.php` (voce `icons`, `wmwp_data_refresh_icons()`)
- Test: `tests/php/icons.php`, `tests/php/data-refresh.php`

**Interfaces:**
- Consumes: Task 1.
- Produces:
  - `const WMWP_ICONS_CACHE_KEY = 'wmwp_icons_v2';` — transient di un giorno:
    `array{version: string, url: string, etag: string, last_modified: string, svgs: array<string, string>}`. Il set
    (1 MB, 595 icone in locale) non si salva: solo gli SVG dei nomi chiesti.
  - `wmwp_icons_url(): string` — `<aws_api>/json/icons.json`.
  - `wmwp_icons_parse( string $body ): ?array` — il parse di oggi (due formati), senza download; sostituisce
    `wmwp_icons_set()`.
  - `wmwp_icon_svg_build( array $icon ): string` — l'SVG di oggi da `paths` e `size`.
  - `wmwp_icon_svg( string $name ): string` — copia valida solo con `version` = `WMWP_VERSION` e stesso `url`; se
    `wmwp_live_allowed()` e `wmwp_live_once( 'icons' )`, richiesta condizionale: con 200 si ricalcolano gli SVG di
    tutti i nomi della copia. Un nome che non è nella copia chiede il set intero, una volta per richiesta e in ogni
    contesto, come oggi; il nome si salva ('' se il set non lo ha) solo se il set è arrivato.

- [ ] **Step 1: test che falliscono** — in `tests/php/icons.php` (set finto attuale):
  - senza copia: `wmwp_icon_svg( 'hiking' )` → 1 richiesta senza validatori, SVG con `viewBox="0 0 1024 1024"`, copia
    con `version` `WMWP_VERSION` ed `etag`; un altro nome nella stessa richiesta → 0 richieste in più;
  - reset, filter, 304 → 1 richiesta con `If-None-Match`, SVG dalla copia;
  - reset, filter, 200 con altri `paths` per `hiking` → SVG nuovo;
  - copia con `version` `'0.0.1'` → riscaricata senza validatori;
  - reset, filter, 304 e un nome nuovo → 2 richieste (condizionale e set intero), un terzo nome → nessuna in più;
  - senza filter e con la copia → 0 richieste;
  - `WP_Error` senza copia → `''` e il nome non entra nella copia.
  In `tests/php/data-refresh.php`: `! isset( wmwp_data_sources()['icons'] )`.
- [ ] **Step 2:** test → `FAIL`.
- [ ] **Step 3:** scrivere le modifiche; docblock senza «un giorno, un'ora».
- [ ] **Step 4:** i due test → `PASS`; `detail-render.php`, `grid-render.php` → `PASS`.
- [ ] **Step 5: Commit** — `feat(oc:9128): icone da AWS con richiesta condizionale, copia legata alla versione`

### Task 5: dettaglio a ogni visita

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-5-dettaglio-a-ogni-visita)

Copre [R3](overview.md#r3), [R11](overview.md#r11) e la riga `details` di [R6](overview.md#r6).

**Files:**
- Modify: `includes/detail-render.php`, `includes/data-refresh.php` (voce `details`, `wmwp_data_refresh_details()`,
  `wmwp_data_legacy_cleanup()`)
- Test: `tests/php/detail-aws.php`, `tests/php/detail-render.php`, `tests/php/detail-legacy.php`, `tests/php/data-refresh.php`

**Interfaces:**
- Consumes: `wmwp_live_reset()` del Task 1.
- Produces:
  - `wmwp_detail_fetch( string $type, int $id, bool $fresh = false )` — stessa firma e stessi errori. Niente cache
    breve: tolti il filter `wmwp_detail_cache_ttl`, il segno del controllo, `wmwp_detail_check_key()`,
    `WMWP_DETAIL_CHECK_GENERATION_OPTION`, `WMWP_DETAIL_STALE_MARK`. La copia si scrive sempre (`WMWP_DETAIL_JSON_TTL`,
    6 ore; con il 304 si riscrive solo se le resta meno di un'ora, come oggi). Nella richiesta l'esito resta in
    `$GLOBALS['wmwp_live']['detail']["<type>/<id>"]`: una seconda chiamata lo riusa; con `$fresh` e un esito servito
    dalla copia dà `wmwp_detail_unavailable` senza richiedere.
  - `wmwp_data_legacy_cleanup()` cancella anche `wmwp_detail_check_generation`.
  - Tolti la voce `details` di `wmwp_data_sources()` e `wmwp_data_refresh_details()`.

- [ ] **Step 1: test che falliscono**:
  - `detail-aws.php`: traccia 200 dal file, seconda `wmwp_detail_fetch()` → 0 richieste in più; dopo
    `wmwp_live_reset()` subito una richiesta con `If-None-Match` → 304 → stessa feature;
  - `detail-aws.php`: POI, a ogni reset 1 richiesta a `/api/ec/poi/<id>` senza validatori, transient
    `wmwp_detail_json_poi_<id>` con scadenza fra 5 e 6 ore;
  - `detail-aws.php`: POI con la fonte giù e la copia → copia, `wmwp_detail_served_stale( 'poi', $id )`, 1 richiesta;
    traccia con file e API giù → copia, 2 richieste; poi `wmwp_detail_fetch( 'track', $id, true )` →
    `wmwp_detail_unavailable`, 0 richieste in più;
  - `detail-render.php` e `detail-legacy.php`: il filter `wmwp_detail_cache_ttl` e `wmwp_detail_check_key()` lasciano
    il posto a `wmwp_live_reset()`, stessi esiti di oggi;
  - `data-refresh.php`: `! isset( wmwp_data_sources()['details'] )`; `wmwp_data_legacy_cleanup()` toglie
    `wmwp_detail_check_generation`.
- [ ] **Step 2:** test → `FAIL`.
- [ ] **Step 3:** scrivere le modifiche; docblock di `wmwp_detail_fetch()` senza «cache breve».
- [ ] **Step 4:** i quattro test → `PASS`; `detail-route.php`, `detail-seo.php`, `detail-status.php`, `map-detail.php` → `PASS`.
- [ ] **Step 5: Commit** — `feat(oc:9128): dettaglio di tracce e POI a ogni visita, senza cache breve`

### Task 6: POI da AWS nel giro delle tracce

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-6-poi-da-aws-nel-giro-delle-tracce)

Copre [R4](overview.md#r4); [R5](overview.md#r5) resta com'è (verifica di non regressione).

**Files:**
- Modify: `includes/detail-index.php` (`wmwp_detail_fetch_items()`)
- Test: `tests/php/detail-cache.php`

**Interfaces:**
- Consumes: `wmwp_live_get()` del Task 1.
- Produces:
  - `const WMWP_DETAIL_POIS_COPY_OPTION = 'wmwp_detail_pois_copy_v1';` — autoload no,
    `array{url: string, etag: string, last_modified: string, body: string}` con `body` =
    `base64_encode( gzcompress( <json> ) )` (in locale `pois.geojson` è 5,3 MB, 955 POI).
  - `wmwp_detail_pois_url(): string` — `<aws_api>/<app>/pois.geojson`.
  - `wmwp_detail_pois(): ?array` — `wmwp_live_get( $url, <copia dello stesso url>, WMWP_DETAIL_LIST_TIMEOUT )`: 304 →
    la copia decodificata; 200 con `features` → copia salvata e dati; altro → null (l'indice non si ricostruisce, come
    oggi). La decodifica regge la doppia codifica, come `wmwp_http_json()`.
  - La lista di Elasticsearch, lo scarto delle liste a metà e `WMWP_DETAIL_CRON_HOOK` non cambiano.

- [ ] **Step 1: test che falliscono** — in `tests/php/detail-cache.php`: i POI si chiedono a `wmwp_detail_pois_url()`
  (host di `aws_api`); dopo una ricostruzione la copia c'è e `strlen( body ) <` del JSON; una ricostruzione forzata dopo
  porta `If-None-Match`, e con il 304 l'indice ha ancora il POI 10; con il 304 e la copia cancellata → null, indice di
  prima.
- [ ] **Step 2:** test → `FAIL`.
- [ ] **Step 3:** scrivere le modifiche.
- [ ] **Step 4:** test → `PASS`; `detail-kind.php`, `detail-legacy.php`, `detail-route.php`, `tracks-copy.php`,
  `tracks-counts.php`, `search-pois.php`, `data-refresh.php` → `PASS`.
- [ ] **Step 5: Commit** — `feat(oc:9128): POI del giro delle tracce da AWS con richiesta condizionale`

### Task 7: disinstallazione, traduzioni, versione e documentazione

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-7-disinstallazione-traduzioni-versione-e-documentazione)

Chiude [R6](overview.md#r6) e [R7](overview.md#r7) nei documenti.

**Files:**
- Modify: `uninstall-cleanup.php` (option `wmwp_detail_pois_copy_v1`, `wmwp_live_lock`, `wmwp_detail_check_generation`;
  prefisso di transient `wmwp_icons`), `index.php` (`WMWP_VERSION` 0.12.0), `languages/` (pot, po, mo, json),
  `README.md` («Aggiornamento dei dati dello shard», elenco dei test), `CHANGELOG.md` (0.12.0, con «Tolto» per il filter
  `wmwp_detail_cache_ttl`, le righe del pannello e `wmwp_app_config_refresh()`),
  `docs/knowledge/9076-aggiornamento-dei-dati-dello-shard.md`
- Test: `tests/php/uninstall.php`

- [ ] **Step 1:** in `tests/php/uninstall.php` le tre option e un transient `wmwp_icons_v2` spariscono → `FAIL`.
- [ ] **Step 2:** scrivere `uninstall-cleanup.php` → test `PASS`.
- [ ] **Step 3:** traduzioni con i comandi del README (`wp i18n make-pot`, `.po`, `make-mo`, `make-json --no-purge`)
  sul clone; testi del pannello tolti anche dal `.po`.
- [ ] **Step 4:** versione, README, CHANGELOG, knowledge 9076. Poi
  `grep -rn "wmwp_detail_cache_ttl\|wmwp_app_config_refresh()\|WMWP_APP_CONFIG_FAILED\|wmwp_icons_set\|wmwp_detail_check\|giro della configurazione" includes tests README.md docs/knowledge`
  → solo `WMWP_APP_CONFIG_CRON_HOOK` in `app-config.php` e `data-refresh.php`.
- [ ] **Step 5:** tutti i test PHP di `tests/php/` → `PASS`; `node --test tests/js/*.test.js` → `PASS`.
- [ ] **Step 6:** in locale, con il plugin del clone: home e un dettaglio con `curl -s -o /dev/null -w '%{time_total}'`
  due volte di fila; nel log del container nessuna riga `WP Package:` nuova; `wp cron event list` senza
  `wmwp_app_config_refresh`. Tempi annotati in `notes.md`.
- [ ] **Step 7: Commit** — `feat(oc:9128): disinstallazione, traduzioni e documentazione (0.12.0)`
