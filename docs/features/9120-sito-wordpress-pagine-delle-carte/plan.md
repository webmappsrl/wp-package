> Ticket: oc:9120
> Stato: seguito, con 5 divergenze annotate in notes.md

# Pagine delle aree di un overlay sotto una pagina base — piano di implementazione (wp-package)

> **Per chi esegue:** usare superpowers:subagent-driven-development o superpowers:executing-plans, task per task. I
> passi sono caselle (`- [ ]`). **Nessun commit automatico:** i passi «Commit» sono istruzioni per il dev.

**Goal:** ogni area di un overlay collegato a una pagina base ha la sua pagina `/<pagina base>/<slug>` in ogni lingua,
risolta al volo come i dettagli, con template sostituibile, SEO, hreflang e sitemap; le mappe delle aree vi portano e
la griglia dei percorsi si può fissare su un'area.

**Architecture:** un file nuovo, `includes/area-pages.php`, tiene le righe «pagina ↔ overlay» (opzione del pannello più
quelle del tema, filter `wmwp_area_page_rows`), la regola di rewrite con la query var `wmwp_area_path`, la risoluzione
e i dati dell'area. Niente indice: le aree si cercano nella copia del `config.json` e degli overlay che il plugin ha
già (`wmwp_app_overlays()`, `wmwp_app_layers_by_id()`), e i numeri nella copia delle tracce (`wmwp_tracks_counts()`).
SEO, hreflang e selettore di lingua dei dettagli si estendono all'area con un accessor comune; 404 e 503 riusano quelli
dei dettagli. `area-map.php` chiede alla riga il link della card; `grid.php` accetta `area`.

**Tech Stack:** PHP 8.3 / WordPress, WPML, JavaScript senza build (IIFE), `node --test` con Node 22, test PHP con
`wp eval-file`.

**Spec:** [overview.md](overview.md) e l'overview gemella in `wp-forestas`
(`docs/features/9120-sito-wordpress-pagine-delle-carte/overview.md`), che usa le interfacce definite qui.

## Global Constraints

- Identificatori in inglese; commenti, docs e commit in italiano; scope `oc:9120`. Nessun commit durante l'esecuzione.
- Il plugin non conosce nomi, id o indirizzi di Forestas: righe, overlay e testi arrivano da opzioni, filter e dati.
- Testi nuovi in inglese, traduzione italiana in `languages/` (README, «Traduzioni»): in locale il plugin è montato in
  sola lettura, `wp i18n` si lancia sul clone o su una copia.
- Una pagina o un overlay compare in una riga sola; le righe del tema vincono su quelle salvate dal pannello.
- Slug = `wmwp_detail_slug( <nome nella lingua>, <layer id> )`; con due aree dello stesso overlay e lo stesso slug, la
  prima per layer id crescente tiene lo slug, le altre prendono `<slug>-<layer id>`.
- 404 per un indirizzo senza area; 503 (template `detail-unavailable.php`, `Retry-After`) senza copia del `config.json`
  o senza overlay con aree.
- Uno shard senza righe non cambia: nessuna regola nuova, mappe con il `link` del tema ([R7](overview.md#r7)).
- Versione 0.11.0 (`index.php`, README).
- Comando dei test PHP: `docker exec wordpress-forestas wp --allow-root eval-file wp-content/plugins/wp-package/tests/php/<file>.php`;
  test JS: `~/.nvm/versions/node/v22.23.1/bin/node --test tests/js/*.test.js` (il node della shell è il 16 e conta i
  file, non i test).

## Review Focus

- **Pagina base cambiata o rinominata** (slug della pagina «carte» modificato, o pagina in bozza): le regole si
  rigenerano e il vecchio indirizzo risponde 404; una pagina non pubblicata non dà righe — test nel Task 2.
- **Pagina base uguale a quella dei dettagli di tracce o POI**: la riga si scarta, i dettagli restano come prima — test
  nel Task 1.
- **Overlay della riga sparito dal `config.json`**: pagine 404, avviso nel pannello, mappa senza link verso pagine che
  non esistono — test nei Task 1, 2 e 4.
- **Area con 0 percorsi**: risponde 200, fuori dalla sitemap, nessun link dalla mappa — test nei Task 2, 3 e 4.
- **Griglia con `area` che non è un'area di nessun overlay** (indirizzo REST costruito a mano): messaggio o 404, mai
  tutte le tracce — test nel Task 5.

---

### Task 1: righe pagina ↔ overlay e pannello

> ⚠️ Eseguito con differenze: vedi [notes.md](notes.md#divergenze-dal-piano-task-per-task), Task 1.

Copre [R1](overview.md#r1) e la parte «nessuna riga» di [R7](overview.md#r7).

**Files:**
- Create: `includes/area-pages.php`
- Modify: `index.php` (`require_once` dopo `includes/area-map.php`), `includes/settings.php` (register_setting e
  sezione dopo la tabella «Detail pages», righe 245–253 e 320–352)
- Test: `tests/php/area-pages-rows.php`

**Interfaces:**
- Produces:
  - `const WMWP_AREA_PAGES_OPTION = 'wmwp_area_pages';` — lista salvata dal pannello.
  - Filter `wmwp_area_page_rows` (`list<array{page: int, overlay: string}>`, vuoto di base): righe del tema.
  - `wmwp_area_page_rows(): list<array{page: int, overlay: string, theme: bool}>` — prima quelle del tema, poi le
    salvate; scarta `page` non pubblicata o 0, `overlay` vuoto, pagina o overlay già in una riga precedente, pagina che
    è la base dei dettagli (`wmwp_detail_base_page( $type )` per `WMWP_DETAIL_TYPES`, con l'opzione «Address under a
    page» attiva). `page` è sempre l'id nella lingua predefinita (`wpml_object_id`).
  - `wmwp_area_sanitize_rows( $value ): list<array{page: int, overlay: string}>` — `sanitize_callback`: `absint`,
    `esc_url_raw`, righe vuote e doppioni (anche con le righe del tema) tolti.
  - `wmwp_area_page_overlay( int $page_id ): string` — overlay della riga di una pagina (anche tradotta), '' se la
    pagina non è una base. È la funzione con cui il tema sa quale overlay è collegato a una pagina ([R5](overview.md#r5)).
  - `wmwp_area_row_for_overlay( string $overlay ): ?array` — la riga di un overlay, o null.

- [x] **Step 1: test che falliscono** — `tests/php/area-pages-rows.php`, stessa forma di `tests/php/area-map-render.php`
  (salva e rimette `WMWP_AREA_PAGES_OPTION`, le opzioni dei dettagli e i filter, anche con `set_exception_handler`).
  Due pagine pubblicate create dal test (`A`, `B`) e una in bozza (`C`); casi:
  - nessuna opzione e nessun filter → `wmwp_area_page_rows() === []`;
  - filter con `[ 'page' => A, 'overlay' => 'https://x/1.geojson' ]` e opzione con `[ B, '…/1.geojson' ]`,
    `[ B, '…/2.geojson' ]`, `[ C, '…/3.geojson' ]` → due righe: `A/1` con `theme => true`, `B/2` con `theme => false`;
  - `update_option( 'wmwp_detail_tracks_use_page', '1' )` e `wmwp_detail_tracks_page = A` → la riga di `A` sparisce;
  - `wmwp_area_sanitize_rows( [ [ 'page' => '0', 'overlay' => '' ], [ 'page' => (string) B, 'overlay' => 'javascript:x' ] ] )`
    → `[]`;
  - `wmwp_area_page_overlay( A ) === 'https://x/1.geojson'`, `wmwp_area_page_overlay( 999999 ) === ''`;
  - HTML di `wmwp_render_settings_page()` (con `ob_start`, utente amministratore): una riga per ogni riga del tema con
    `disabled` e «Set by the theme: changes here have no effect.», una per ogni riga salvata, una vuota per aggiungerne;
    una riga con un overlay che non è fra quelli della copia mostra «This overlay is not in the app configuration: its
    area pages answer 404.»

- [x] **Step 2:** lanciare il test → `FAIL` (funzioni mancanti).
- [x] **Step 3:** scrivere le funzioni in `includes/area-pages.php` e la sezione del pannello: titolo «Area pages», una
  frase che spiega «Every area of the overlay gets the address /<page path>/<area name>.», per riga una
  `wp_dropdown_pages` (`name="wmwp_area_pages[<i>][page]"`) e una `<select>` degli overlay di
  `wmwp_app_overlays( wmwp_detail_languages()[0] )` (etichetta → url, `name="wmwp_area_pages[<i>][overlay]"`), con label
  visibili o `screen-reader-text`; per togliere una riga si sceglie «— Select —». `register_setting( 'wmwp_settings',
  WMWP_AREA_PAGES_OPTION, [ 'type' => 'array', 'sanitize_callback' => 'wmwp_area_sanitize_rows' ] )`.
- [x] **Step 4:** test → `PASS`; `tests/php/detail-base.php` e `tests/php/detail-route.php` → `PASS` (non regressione).
- [x] **Step 5: Commit** (fatto il 10/12 in un commit unico per repo, `2afc8e3`, su richiesta del dev): `feat(oc:9120): righe pagina base ↔ overlay nel pannello dei dettagli`

### Task 2: indirizzi, risoluzione e template dell'area

> ⚠️ Eseguito con differenze: vedi [notes.md](notes.md#divergenze-dal-piano-task-per-task), Task 2.

Copre [R2](overview.md#r2), la parte di template di [R3](overview.md#r3) e [R7](overview.md#r7).

**Files:**
- Modify: `includes/area-pages.php`
- Create: `templates/area.php`
- Test: `tests/php/area-pages-route.php`

**Interfaces:**
- Consumes: `wmwp_area_page_rows()` (Task 1); `wmwp_detail_languages()`, `wmwp_detail_normalize_path()`,
  `wmwp_detail_split_path()`, `wmwp_detail_slug()`, `wmwp_detail_rewrite_regex()`, `wmwp_detail_bases()`,
  `wmwp_locate_template()`, `wmwp_template_header()/footer()`, `wmwp_app_label()`, `WMWP_DETAIL_RETRY_AFTER`.
- Produces:
  - `const WMWP_AREA_RULES_SIGNATURE = 'wmwp_area_rules_signature';`, query var `wmwp_area_path`.
  - `const WMWP_AREA_GRID_ID = 'area';` — id della griglia delle pagine delle aree (configurazione di base nel Task 5).
  - `wmwp_area_base( array $row, string $lang ): string` — `get_page_uri()` della pagina tradotta in `$lang`, '' se manca.
  - `wmwp_area_bases(): list<string>` — basi di tutte le righe in tutte le lingue, senza `WMWP_DETAIL_RESERVED_BASES` e
    senza le basi di `wmwp_detail_bases()`.
  - `wmwp_area_slugs( array $row, string $lang ): ?array<string, int>` — slug → layer id delle aree dell'overlay della
    riga; null senza `wmwp_app_config()` o con `wmwp_app_overlays( $lang )` vuoto; `[]` se l'overlay non c'è.
  - `wmwp_area_resolve( string $lang, string $path ): array{status: int, row?: array, id?: int}` — 200, 404 o 503.
  - `wmwp_area_url( array $row, int $layer_id, string $lang ): string` — URL assoluto (home senza prefisso più
    `wpml_permalink`, come `wmwp_detail_url()`), '' se l'area non è nell'overlay.
  - `wmwp_area_url_for( string $overlay, int $layer_id, string $lang ): string` — lo stesso dall'overlay, '' senza riga.
  - `wmwp_area_photo( array $layer ): ?array{url: string, large: string, thumbnail: string}` — da `media[0]`:
    `url` = `original_url`, `large` = la conversione `thumbnail_1440_500` se `generated_conversions` la segna (stesso
    percorso dell'originale, `conversions/<nome senza estensione>-thumbnail_1440_500.jpg`), se no `url`; `thumbnail` =
    `feature_image` (stringa o `thumbnail`/`url`). Senza `media`, tutti e tre da `feature_image`; null senza foto.
  - `wmwp_area_build( array $row, int $layer_id, string $lang ): array` — i dati dell'area per il template:
    `type` ('area'), `id`, `lang`, `path`, `url`, `urls` (lingua → URL), `name`, `name_lang`, `description` (testo
    senza tag), `description_lang`, `photo`, `count` (`?int`, null senza copia delle tracce), `page` (id della pagina
    base nella lingua), `page_url`, `overlay`, `overlay_label`. Le chiavi `*_lang` hanno il valore di
    `wmwp_app_label()` (lingua del testo).
  - `wmwp_area_current(): ?array` — `$GLOBALS['wmwp_area']`.
  - Template `area.php` del plugin, sostituibile con `wp-package/area.php` nel tema.

- [x] **Step 1: test che falliscono** — `tests/php/area-pages-route.php` con un `config.json` di prova in
  `WMWP_APP_CONFIG_OPTION` e `WMWP_APP_OVERLAY_LAYERS_OPTION` (overlay `…/1.geojson` con le aree 11 «Sarcidano», 12 «Coros»,
  13 «Gallura», 14 «Gallura», 15 senza nome ma con `name` del layer «Ogliastra») e una copia dei numeri in
  `WMWP_TRACKS_COUNTS_OPTION` (11 → 13, 12 → 0); riga dal filter con una pagina «carte» creata dal test:
  - `wmwp_area_slugs( $row, 'it' )` → `[ 'sarcidano' => 11, 'coros' => 12, 'gallura' => 13, 'gallura-14' => 14, 'ogliastra' => 15 ]`;
  - `wmwp_area_resolve( 'it', 'carte/sarcidano' )` → `[ 'status' => 200, 'row' => …, 'id' => 11 ]`; `carte/coros` → 200
    (0 percorsi); `carte/nessuna` → 404; `altra/sarcidano` → 404;
  - senza `WMWP_APP_CONFIG_OPTION` → `status` 503; con l'overlay della riga tolto dagli overlay → 404;
  - `wmwp_area_url( $row, 11, 'it' )` finisce con `/carte/sarcidano/`;
  - `wmwp_area_build( $row, 11, 'it' )`: `name` «Sarcidano», `count` 13, `photo['large']` con `thumbnail_1440_500`,
    `page_url` della pagina «carte»; senza `WMWP_TRACKS_COUNTS_OPTION`, `count` null;
  - `wmwp_area_bases()` contiene `carte`; impostando «carte» come pagina dei dettagli delle tracce non la contiene più;
  - richiesta simulata (`$wp->query_vars['wmwp_area_path'] = 'carte/sarcidano'`, `do_action( 'template_redirect' )`):
    `wmwp_area_current()['id'] === 11` e `apply_filters( 'template_include', 'x.php' )` finisce con `area.php`; con
    `carte/nessuna` `is_404()`; senza config `wmwp_detail_unavailable()` e template `detail-unavailable.php`;
  - una pagina WordPress figlia vera `carte/sarcidano` vince (filter `request`).
- [x] **Step 2:** lanciare il test → `FAIL`.
- [x] **Step 3:** scrivere le funzioni; le regole come in `detail-route.php` righe 252–270: `init` priorità 20,
  `add_rewrite_rule( wmwp_detail_rewrite_regex( $bases ), 'index.php?wmwp_area_path=$matches[1]/$matches[2]', 'top' )`
  solo con basi, firma `md5( wp_json_encode( [ $regex, WMWP_VERSION ] ) )` in `WMWP_AREA_RULES_SIGNATURE`, flush su
  `wp_loaded` quando cambia; filter `request` per la pagina vera; `template_redirect` priorità 1 (404 con
  `set_404()`, 503 con `$GLOBALS['wmwp_detail_unavailable'] = true`, `status_header( 503 )`, `Retry-After`,
  `nocache_headers()`; 200 con `$GLOBALS['wmwp_area']`, `is_404 = false`, `is_home = false`); `template_include`
  priorità 99; `body_class` `wmwp-area`.
- [x] **Step 4:** `templates/area.php`: `wmwp_template_header()`, `<h1>` col nome (`lang` quando `name_lang` non è
  null), foto `large` con `alt=""`, descrizione in `<p>` (`lang` come sopra), numero di percorsi con
  `_n( '%s route', '%s routes' )`, link «Back to %s» alla pagina base, poi la griglia `[wmwp_tracks_grid id="<WMWP_AREA_GRID_ID>" area="<id>"]`
  (fino al Task 5 l'attributo `area` non è letto e la griglia mostra il suo messaggio); con `count === 0`, al posto della griglia «There are no routes in this area yet.»; `wmwp_template_footer()`.
- [x] **Step 5:** test → `PASS`; `tests/php/detail-route.php`, `detail-index.php` → `PASS`.
- [x] **Step 6: Commit** (fatto il 10/12 in un commit unico per repo, `2afc8e3`, su richiesta del dev): `feat(oc:9120): indirizzi e template delle pagine delle aree`

### Task 3: SEO, lingue e sitemap

> ⚠️ Eseguito con differenze: vedi [notes.md](notes.md#divergenze-dal-piano-task-per-task), Task 3.

Copre la parte SEO di [R3](overview.md#r3).

**Files:**
- Modify: `includes/detail-seo.php` (hook alle righe 56–155), `includes/detail-wpml.php` (righe 39–101),
  `includes/class-wmwp-detail-sitemap-provider.php`, `includes/area-pages.php`
- Test: `tests/php/area-pages-seo.php`

**Interfaces:**
- Consumes: `wmwp_area_current()`, `wmwp_area_build()`, `wmwp_area_resolve()`, `wmwp_area_page_rows()` (Task 1–2).
- Produces:
  - `wmwp_detail_meta_text( string $text ): string` — testo ripulito e tagliato a `WMWP_DETAIL_DESCRIPTION_LENGTH`,
    estratto da `wmwp_detail_meta()` (che lo usa).
  - `wmwp_area_meta( array $area ): array{title: string, description: string, image: string, url: string, locale: string}`,
    con il filter `wmwp_area_meta`; `image` = `photo['url']`.
  - `wmwp_page_meta(): ?array` — meta del dettaglio o dell'area della richiesta, null altrimenti: la usano i sei hook
    di `detail-seo.php` al posto di `wmwp_detail_current()` (anche `us_rel_canonical`, con `url` del meta).
  - `wmwp_area_request_urls(): array<string, string>` — URL per lingua dell'area della richiesta, anche prima del
    `template_redirect` (dalla query var), per il selettore di WPML; `wmwp_detail_request_urls()` la usa quando non c'è
    un dettaglio.
  - `wmwp_area_sitemap_urls(): list<string>` — tutte le aree di tutte le righe in ogni lingua, tranne `count === 0`
    (con `count` null l'area resta: il dato manca, non è zero).
  - Sottotipo `area` del provider `wmwpdetail`, solo con almeno una riga.
- [x] **Step 1: test che falliscono** — `tests/php/area-pages-seo.php`, con i dati del Task 2 e una seconda lingua
  finta (filter `wpml_active_languages` e `wpml_permalink`, come `tests/php/detail-sitemap.php`):
  - su `carte/sarcidano`: `wp_get_document_title()` comincia con «Sarcidano – »; l'output di `wp_head` ha
    `<link rel="canonical"` con l'URL dell'area, `description` tagliata a 160 caratteri, `hreflang` per le due lingue e
    `x-default`;
  - `apply_filters( 'icl_ls_languages', [ 'en' => [ 'url' => 'x' ] ] )['en']['url']` è l'URL inglese dell'area;
  - `wmwp_area_sitemap_urls()` contiene Sarcidano in due lingue e non Coros; il provider elenca il sottotipo `area`;
    senza righe niente sottotipo;
  - su un dettaglio di traccia i meta restano quelli di prima (`tests/php/detail-seo.php`).
- [x] **Step 2:** test → `FAIL`.
- [x] **Step 3:** scrivere le funzioni e cambiare gli hook.
- [x] **Step 4:** test → `PASS`; `tests/php/detail-seo.php`, `detail-sitemap.php` → `PASS`.
- [x] **Step 5: Commit** (fatto il 10/12 in un commit unico per repo, `2afc8e3`, su richiesta del dev): `feat(oc:9120): SEO, hreflang e sitemap delle pagine delle aree`

### Task 4: link delle mappe delle aree e overlay della pagina base

Copre [R4](overview.md#r4), [R5](overview.md#r5) e la parte mappe di [R7](overview.md#r7).

**Files:**
- Modify: `includes/area-map.php` (righe 313–330 e 351)
- Test: `tests/php/area-map-render.php` (casi nuovi in fondo)

**Interfaces:**
- Consumes: `wmwp_area_url_for()`, `wmwp_area_page_overlay()` (Task 1–2).
- Produces: `wmwp_area_map()` senza `overlay` usa `wmwp_area_page_overlay( (int) get_queried_object_id() )` quando non è
  ''; il `link` di un'area con `count > 0` è `wmwp_area_url_for( $overlay['url'], $id, $lang )` se l'overlay ha una riga,
  altrimenti il `link` del tema come oggi.
- [x] **Step 1: test che falliscono** — in `tests/php/area-map-render.php`: con una riga sull'overlay della fixture,
  il link della card e dell'elenco dell'area con percorsi è `…/carte/<slug>/` e non quello del filter; l'area con 0
  percorsi non ha link; senza righe il link è quello del filter (casi di oggi invariati); con la riga su un overlay che
  non è quello della mappa, link del filter; con `get_queried_object_id()` sulla pagina base (impostare
  `$GLOBALS['wp_query']->queried_object_id`) e due overlay nella copia, `wmwp_area_map( [] )` disegna l'overlay della
  riga e non il primo.
- [x] **Step 2:** test → `FAIL` sui casi nuovi.
- [x] **Step 3:** modificare `wmwp_area_map()`.
- [x] **Step 4:** `tests/php/area-map-render.php` e `area-map-paths.php` → `PASS`.
- [x] **Step 5: Commit** (fatto il 10/12 in un commit unico per repo, `2afc8e3`, su richiesta del dev): `feat(oc:9120): le mappe delle aree portano alla pagina dell'area`

### Task 5: griglia dei percorsi fissata su un'area

> ⚠️ Eseguito con differenze: vedi [notes.md](notes.md#divergenze-dal-piano-task-per-task), Task 5.

Copre [R6](overview.md#r6).

**Files:**
- Modify: `includes/grid.php` (shortcode righe 808–860, rotta righe 556–596, `wmwp_grid_tracks_result()` righe
  526–554), `assets/js/source-grid-tracks.js` (riga 31), `includes/area-pages.php`
- Test: `tests/php/grid-render.php` (casi nuovi), `tests/js/source-grid-tracks.test.js`

**Interfaces:**
- Produces:
  - Configurazione di base per `WMWP_AREA_GRID_ID` (Task 2) con il filter `wmwp_grid_config` a priorità 5, solo se
    `$config` è null: `[ 'type' => 'tracks', 'per_page' => 12, 'facets' => [ [ 'from_overlays' => true ] ] ]`.
  - Attributo `area` di `[wmwp_tracks_grid]` (layer id); chiave `area` (int) nella source `grid`; parametro REST
    `grid_area`.
  - `wmwp_grid_area_config( array $config, int $area ): ?array` — `$config` con `layer` = `area` = `$area`; null se
    `$area` non è un'area di nessun overlay di `wmwp_app_overlays( $lang )`.
  - `wmwp_grid_drop_area_facets( array $facets, int $area ): array` — toglie dalle faccette espanse quelle con
    `field === 'layers'` i cui `ids` contengono l'area; le altre restano nell'ordine.
- [x] **Step 1: test che falliscono** —
  - PHP: `[wmwp_tracks_grid id="area" area="11"]` sulla copia di prova mostra solo i percorsi con 11 in `layers`, 12
    per pagina, e nessuna faccetta con le aree dell'overlay di 11, mentre quella di un secondo overlay resta;
    `area="999"` → `wmwp_grid_message( 'tracks' )`; la rotta `wmwp/v1/tracks?grid=area&grid_area=11` dà lo stesso
    totale della prima pagina, `grid_area=999` → 404 `wmwp_grid_unknown`; senza `area` la griglia di una pagina
    d'elenco è identica a prima (casi di oggi invariati).
  - JS: con `source.area = 11` l'URL chiesto ha `grid_area=11`; senza, non ha il parametro.
- [x] **Step 2:** test → `FAIL`.
- [x] **Step 3:** modificare shortcode, rotta, `wmwp_grid_tracks_result()` e la source JS.
- [x] **Step 4:** `tests/php/grid-render.php`, `tracks-route.php` → `PASS`; test JS → tutti verdi.
- [x] **Step 5: Commit** (fatto il 10/12 in un commit unico per repo, `2afc8e3`, su richiesta del dev): `feat(oc:9120): griglia dei percorsi fissata su un'area`

### Task 6: traduzioni, versione e documentazione

> ⚠️ Eseguito con differenze: vedi [notes.md](notes.md#divergenze-dal-piano-task-per-task), Task 6.

Copre [R8](overview.md#r8) e [R9](overview.md#r9).

**Files:**
- Modify: `languages/wp-package.pot`, `languages/wp-package-it_IT.po` / `.mo` / `.json`, `index.php` (0.11.0),
  `README.md` («Pagine di dettaglio» riga 566, «Mappa delle aree» riga 126, versione)
- Create: `docs/knowledge/9120-pagine-delle-aree-di-un-overlay.md`

- [x] **Step 1:** comandi del README «Traduzioni» (righe 680–684) sul clone; traduzioni italiane dei testi nuovi:
  «Area pages» → «Pagine delle aree», «Every area of the overlay gets the address /<page path>/<area name>.» →
  «Ogni area dell'overlay ha l'indirizzo /<percorso della pagina>/<nome dell'area>.», «This overlay is not in the app
  configuration: its area pages answer 404.» → «Questo overlay non è nella configurazione dell'app: le pagine delle sue
  aree rispondono 404.», «%s route» / «%s routes» → «%s percorso» / «%s percorsi», «Back to %s» → «Torna a %s»,
  «There are no routes in this area yet.» → «In quest'area non ci sono ancora percorsi.», «Overlay» → «Overlay».
- [x] **Step 2:** README e pagina di conoscenza: righe e filter `wmwp_area_page_rows`, indirizzi e slug con i
  doppioni, 404/503, dati del template e `wmwp_area_current()`, griglia con `area`, sitemap senza le aree a 0 percorsi,
  rischi della rinomina e dell'overlay sparito; controllo di forma con `wm-context-guard`.
- [x] **Step 3:** tutti i test PHP di `tests/php/` e i test JS → `PASS`.
- [x] **Step 4: Commit** (fatto il 10/12 in un commit unico per repo, `2afc8e3`, su richiesta del dev): `docs(oc:9120): pagine delle aree, traduzioni e versione 0.11.0`

Le prove nel browser e l'accessibilità si fanno una volta per plugin e child insieme: Task 4 del piano di
`wp-forestas`, esito in `notes.md` di questo repo.
