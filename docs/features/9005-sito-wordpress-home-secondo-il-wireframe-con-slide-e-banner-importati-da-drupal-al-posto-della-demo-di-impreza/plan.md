> Ticket: oc:9005
> Stato: seguito, con 3 divergenze annotate in notes.md

# Mappa delle aree, conteggi della copia delle tracce e POI scelti dal tema — piano di implementazione

> **Per chi esegue:** sottoskill richiesta `superpowers:subagent-driven-development` (consigliata) o
> `superpowers:executing-plans`, task per task. **Nessun commit durante l'esecuzione**: il messaggio a fine task è
> quello che userà il dev. Identificatori sempre in inglese; commenti, docblock e documentazione in italiano.

**Obiettivo:** dare al tema tre servizi sui dati che il plugin già scarica: la mappa SVG delle aree di un overlay, i
conteggi della copia delle tracce con la sua data, i POI scelti con campi indicati dal tema.

**Architettura:** tutto ciò che legge dati pesanti (geometrie, copie) gira quando quei dati si salvano — cron degli
overlay, commit delle copie — e scrive option piccole senza autoload; la pagina legge solo quelle e calcola al volo
colori, numeri ed etichette. Il tema configura con filter (`wmwp_tracks_count_rules`, `wmwp_poi_copy_extra_fields`,
`wmwp_poi_selections`, `wmwp_area_map_config`) e con l'override dei template (`wmwp_locate_template()`).

**Tecnologie:** PHP 8.3, WordPress, WP-CLI, JS senza dipendenze, test `wp eval-file` del plugin.

**Spec:** [overview.md](overview.md)

## Vincoli globali

- Testi di base in inglese, traduzione italiana in `languages/` (README, «Traduzioni»); text domain `wp-package`.
- Nessun criterio di Forestas nel plugin: overlay, fasce, colori, regole, campi dei POI li dà il tema.
- Option nuove sempre con `autoload` false, scritte con `update_option( …, false )`.
- Nessuna geometria letta fuori dal cron: la pagina legge `WMWP_AREA_MAP_PATHS_OPTION`, mai `WMWP_APP_OVERLAYS_OPTION`.
- «Nessun dato» è `null`, mai 0 o un array vuoto spacciato per conteggio.
- Versione del plugin `0.8.0` (`index.php`, `Version:` e `WMWP_VERSION`), voce in `CHANGELOG.md`.

## Attenzione in review

1. **Due aree vicine:** lo stesso vertice proiettato dà lo stesso punto nei due path (nessuna fessura) — test nel Task 3.
2. **Copia assente:** WordPress nuovo, prima del primo rebuild: conteggi e POI danno `null`, la mappa mostra le aree
   grigie senza numeri e l'elenco senza conteggi, mai «0 percorsi» — test nei Task 1, 2 e 4.
3. **Overlay indicato dal tema che non c'è più:** si usa il primo overlay con aree e si scrive una riga di log — test
   nel Task 4.
4. **Descrizione del layer con HTML o senza la lingua chiesta:** si mostra come testo, con `lang` della lingua di
   ripiego — test nel Task 4.
5. **Filtro dei POI su un campo che nessun POI ha ancora:** il filtro si ignora e vale il ripiego del tema (solo POI
   con immagine) — test nel Task 2.

---

### Task 1: Conteggi della copia delle tracce e data della copia ([R4](overview.md#r4))

**File:**
- Modifica: `includes/tracks-copy.php`
- Test: `tests/php/tracks-counts.php` (nuovo)

**Interfacce:**
- Produce:
  - `const WMWP_TRACKS_COUNTS_OPTION = 'wmwp_tracks_counts_v1';`
  - `wmwp_tracks_counts_build( array $copy, array $rules ): array` — forma:
    `[ 'total' => int, 'terms' => [ family => [ identifier => int ] ], 'activities' => [ identifier => int ],
    'layers' => [ layer_id => int ], 'groups' => [ rule_id => [ group => int ] ], 'accepted_at' => int ]`
  - `wmwp_tracks_counts(): ?array` — la forma sopra, `null` senza copia.
  - filter `wmwp_tracks_count_rules`: `array<string, callable(array $track): ?string>`; il gruppo `null` non conta.

- [x] **Passo 1: test che falliscono** in `tests/php/tracks-counts.php` (stesso schema di `tests/php/app-overlays.php`:
  `$failures`, PASS/FAIL, exit 0/1, option ripristinate anche con `set_exception_handler`). Casi:
  - copia di 3 tracce finte: `terms['walkability-status']['walkability-status-walkable'] === 2`,
    `activities['mtb'] === 1`, `layers[12] === 2`, `total === 3`;
  - una regola che mette ogni traccia in un gruppo solo: `groups['test']` somma a 3 anche se una traccia ha due termini
    che soddisfano la regola;
  - `wmwp_tracks_counts()` è `null` dopo `delete_option( WMWP_TRACKS_COUNTS_OPTION )` e senza copia;
  - dopo `wmwp_tracks_copy_commit()` con una copia in attesa, `accepted_at` è fra `time() - 5` e `time()`.
- [x] **Passo 2:** lanciare
  `docker exec -u www-data wordpress-forestas wp --path=/var/www/html eval-file wp-content/plugins/wp-package/tests/php/tracks-counts.php`
  → FAIL (funzioni assenti).
- [x] **Passo 3:** implementare `wmwp_tracks_counts_build()`, `wmwp_tracks_counts()`; in `wmwp_tracks_copy_commit()`,
  dopo `update_option( WMWP_TRACKS_COPY_OPTION, … )`, scrivere
  `update_option( WMWP_TRACKS_COUNTS_OPTION, wmwp_tracks_counts_build( $pending, apply_filters( 'wmwp_tracks_count_rules', [] ) ), false )`.
  Le attività vengono da `taxonomyActivities` (identifier), i termini da `terms[family][].identifier`.
- [x] **Passo 4:** rilanciare il test → PASS.
- Messaggio di commit: `feat(oc:9005): conteggi della copia delle tracce per termine, attività, layer e regole del tema`

### Task 2: POI scelti dal tema ([R5](overview.md#r5))

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-2-poi-scelti-dal-tema)

**File:**
- Modifica: `includes/search-pois.php`
- Test: `tests/php/poi-selections.php` (nuovo)

**Interfacce:**
- Produce:
  - filter `wmwp_poi_copy_extra_fields`: `list<string>` di percorsi a punti dentro `properties` (es. `forestas.created_at`);
    `wmwp_poi_search_build()` li copia in `extra[ percorso ]` di ogni POI.
  - filter `wmwp_poi_selections`: `array<string, array{filter?: string, order: string, limit: int, image: 'always'|'fallback'|'never'}>`.
    `filter` è un percorso: il POI passa se il valore è vero, o se è un array per lingua e il valore della lingua è
    vero. Un `filter` che nessun POI della copia ha si ignora (ripiego). `order` è un percorso, ordine decrescente;
    un POI senza quel valore va in testa. `image` `fallback`: solo POI con immagine quando il filtro è ignorato.
  - `const WMWP_POI_SELECTIONS_OPTION = 'wmwp_poi_selections_v1';` scritta in `wmwp_poi_search_commit()`, per lingua.
  - `wmwp_poi_selection( string $id, string $lang ): ?array` → `list<array{id: int, name: string, excerpt: string, image: ?string, url: string}>`,
    `null` senza copia; `url` con `wmwp_detail_url( 'poi', $id, $lang )`.

- [x] **Passo 1: test che falliscono** in `tests/php/poi-selections.php`:
  - 6 POI finti con `extra['forestas.created_at']`, due con `extra['forestas.promote']` vero: con il filtro
    `forestas.promote` escono i due promossi, dal più recente;
  - nessun POI con `forestas.promote`: il filtro si ignora, escono i 5 più recenti **con immagine**, e uno senza
    `created_at` (nato in Nova) è il primo;
  - `promote` per lingua `[ 'it' => true, 'en' => false ]`: c'è in `it`, non in `en`;
  - copia assente → `null`.
- [x] **Passo 2:** lanciare il test (comando del Task 1 con `poi-selections.php`) → FAIL.
- [x] **Passo 3:** implementare; la selezione si calcola in `wmwp_poi_search_commit()` dopo `update_option`, per ogni
  lingua del POI (`name`), e si salva per id di selezione e lingua.
- [x] **Passo 4:** test → PASS; `tests/php/` del plugin che toccano la copia dei POI (search, app-overlays) ancora PASS.
- Messaggio di commit: `feat(oc:9005): POI scelti dal tema con campi della copia, filtro e ordine`

### Task 3: Path SVG delle aree preparati dal cron ([R1](overview.md#r1))

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-3-path-svg-delle-aree-preparati-dal-cron)

**File:**
- Crea: `includes/area-map.php` (richiesto in `index.php` dopo `includes/app-overlays.php`)
- Modifica: `includes/app-overlays.php` (fine di `wmwp_app_overlays_refresh()`; `wmwp_app_overlays()` aggiunge `url`)
- Test: `tests/php/area-map-paths.php` (nuovo), fixture `tests/fixtures/overlay-shared-border.geojson` (nuova: due
  poligoni con un lato in comune)

**Interfacce:**
- Produce:
  - `const WMWP_AREA_MAP_PATHS_OPTION = 'wmwp_area_map_paths_v1';` → `[ url => [ 'view_box' => string, 'areas' => list<array{layer_id: int, d: string, cx: float, cy: float}> ] ]`,
    aree in ordine geografico: `cy` crescente (nord in alto), a pari fascia di 1/20 dell'altezza `cx` crescente.
  - `wmwp_area_map_project( array $areas, int $width = 800 ): array` → la forma del valore per un url. Proiezione:
    x = lon · cos(latitudine media), y = −lat, scalati su `$width`; coordinate arrotondate a una cifra decimale; punti
    consecutivi uguali tolti; nessuna semplificazione per area.
  - `wmwp_app_overlays()` restituisce anche `url` per ogni overlay.

- [x] **Passo 1: test che falliscono**: con la fixture, il vertice in comune compare con le stesse coordinate nei due
  `d`; `view_box` racchiude tutti i punti; l'area più a nord è la prima; un MultiPolygon dà un `d` con più `M`.
- [x] **Passo 2:** lanciare il test → FAIL.
- [x] **Passo 3:** implementare `wmwp_area_map_project()`; in fondo a `wmwp_app_overlays_refresh()` scrivere
  `WMWP_AREA_MAP_PATHS_OPTION` per ogni overlay con aree, solo se il geojson è cambiato (stesso controllo che decide
  l'`update_option` degli overlay).
- [x] **Passo 4:** test → PASS; `tests/php/app-overlays.php` → PASS. Misurare la dimensione dell'option sul dev
  (`wp option get wmwp_area_map_paths_v1 --format=json | wc -c`) e scriverla in `notes.md`.
- Messaggio di commit: `feat(oc:9005): path SVG delle aree degli overlay preparati dal cron`

### Task 4: Mappa delle aree, card ed elenco ([R1](overview.md#r1), [R2](overview.md#r2), [R3](overview.md#r3), [R6](overview.md#r6))

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-4-mappa-delle-aree-card-ed-elenco)

**File:**
- Modifica: `includes/area-map.php`
- Crea: `templates/area-map.php`, `templates/area-map-card.php`, `templates/area-map-list.php`,
  `assets/js/area-map.js`, `assets/css/area-map.css`
- Test: `tests/php/area-map-render.php` (nuovo)

**Interfacce:**
- Consuma: `wmwp_tracks_counts()` (Task 1), `WMWP_AREA_MAP_PATHS_OPTION` e `wmwp_app_overlays()` (Task 3),
  `MAP.layers` del `config.json` per `title`, `description`, `feature_image`.
- Produce:
  - `wmwp_area_map( array $args = [] ): string`, shortcode `[wmwp_area_map overlay="<url>"]`. `$args`: `overlay` (url),
    `id` (prefisso degli id, default `wmwp-area-map`). Overlay mancante o assente dal `config.json` → primo overlay con
    aree, e `error_log( 'wp-package: overlay … non trovato, uso …' )` solo nel secondo caso.
  - filter `wmwp_area_map_config`: `array{bands: list<array{min: int, max: ?int, class: string, label: string}>, link: callable(int $layer_id, string $lang): ?string}`.
    Senza filter: una fascia unica e nessun link.
  - template con le variabili: `$areas` (layer_id, d, count, band, title, title_lang, description, description_lang,
    image, link), `$bands`, `$ids`; ogni template comincia con `<?php /* wp-package area-map v1 */`.
- Comportamento del markup (dalla tavola, ripetuto qui perché il test lo verifica):
  - link «Skip the areas map» prima dell'SVG, verso l'id dopo l'elenco;
  - ogni area è `<a role="button" aria-pressed="false" href="#">` attorno al `<path>`, nell'ordine dei path, con
    `aria-label` «<nome>, <n> routes»; la prima area è premuta all'avvio;
  - card con `role="region"` e un messaggio di stato `role="status"` («Selected area: <nome>, <n> routes»), aggiornato
    da JS con `textContent`, mai `innerHTML`;
  - legenda scritta con le fasce; elenco in `<details>` chiuso con link per area (senza link se `count` è 0 o il link
    è `null`), che funziona senza JS;
  - copia assente: aree senza fascia (classe `wmwp-area-map__area--nodata`), nessun numero, legenda nascosta.
- [x] **Passo 1: test che falliscono** in `tests/php/area-map-render.php`, su option di prova ripristinate: 2 aree, una
  con 0 percorsi; verificare `aria-pressed`, ordine, nessun link per l'area a 0, `lang="it"` sulla descrizione
  quando la pagina è in inglese e la descrizione c'è solo in italiano, `&lt;b&gt;` per una descrizione con HTML,
  ripiego sul primo overlay con la riga di log, assenza di numeri senza copia.
- [x] **Passo 2:** lanciare il test → FAIL.
- [x] **Passo 3:** implementare render, template, JS (clic, Invio, Spazio; aggiorna `aria-pressed`, card e messaggio)
  e CSS di base (focus visibile di 3 px, nessun colore fisso oltre il grigio delle aree senza dati).
- [x] **Passo 4:** test → PASS. Prova nel browser sul WordPress locale con una pagina di prova che contiene lo shortcode:
  tastiera (Tab, Invio, Spazio), nessun errore in console.
- [x] **Passo 5:** stringhe nuove in `languages/` con i comandi del README («Traduzioni»), in italiano.
- Messaggio di commit: `feat(oc:9005): mappa SVG delle aree di un overlay con card, elenco e messaggio di stato`

### Task 5: Versione, CHANGELOG e README

**File:** `index.php`, `CHANGELOG.md`, `README.md`

- [x] **Passo 1:** `Version: 0.8.0` e `WMWP_VERSION` `0.8.0`; `CHANGELOG.md` con la sezione `0.8.0` (Aggiunto: conteggi,
  POI scelti, mappa delle aree; i filter nuovi).
- [x] **Passo 2:** README: sezione «Mappa delle aree» (shortcode, `wmwp_area_map_config`, template e loro versione,
  cosa controllare in un override dopo un aggiornamento), «Conteggi della copia» e «POI scelti dal tema».
- [x] **Passo 3:** lanciare tutti i `tests/php/*.php` del plugin uno alla volta → PASS.
- Messaggio di commit: `docs(oc:9005): versione 0.8.0, CHANGELOG e README`
