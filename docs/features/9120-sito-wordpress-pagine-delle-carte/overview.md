> Ticket: oc:9120
> Stato: chiusa il 2026-12-10 · approvata il 2026-12-10

# Pagine di dettaglio delle aree di un overlay, sotto una pagina base

Parte generica di oc:9120. La parte di Forestas (pagina «Carte», template della pagina dell'area, home) è in
`wp-forestas`, `docs/features/9120-sito-wordpress-pagine-delle-carte/overview.md`.

## Cosa cambia

In «Detail pages» il pannello del plugin ha una sezione per le aree, fatta di righe «pagina base ↔ overlay del
`config.json`». Per ogni riga, ogni area dell'overlay ha la sua pagina, `/<pagina base>/<slug del nome>` in ogni
lingua: il plugin la risolve dinamicamente come i dettagli di tracce e POI, e la disegna con un template che il
tema può sostituire. Per esempio, la riga «Carte ↔ Aree geografiche» dà `/carte/sarcidano` e `/en/carte/sarcidano`.

Le mappe delle aree (`wmwp_area_map`) portano dalla card e dall'elenco alla pagina dell'area quando il loro overlay ha
una riga; la pagina base può mostrare la mappa del suo overlay; la griglia dei percorsi (`wmwp_tracks_grid`) si può
fissare su un'area.

## Perché

Decisioni del dialogo con il dev (10/12):

- **Indirizzi come Drupal**: sul sito attuale ogni zona ha `/carte/<slug>` (per esempio `/carte/sarcidano`, in inglese
  `/en/carte/sarcidano`), e quegli indirizzi stanno dietro i codici QR dei pannelli.
- **La pagina base si sceglie in «Detail pages»**, come per tracce e POI, e la pagina della singola area è dinamica:
  nessun post WordPress per area.
- **Più righe pagina ↔ overlay**: al 10/12 serve solo «Carte ↔ Aree geografiche», ma un domani un altro overlay deve
  poter avere la sua pagina base (per esempio le aree forestali) senza codice nuovo.
- **I link delle card li ricava il plugin dall'overlay della mappa**: così la home e la pagina base non possono portare
  a indirizzi di overlay diversi (una mappa delle aree forestali con link cercati fra le aree geografiche darebbe 404).
- **Una riga si può imporre dal tema**, come le opzioni di tracce e POI: su un sito con pagine create da script l'id
  della pagina e l'indirizzo dell'overlay cambiano fra ambienti.
- **Codice generico nel plugin, contenuto della pagina nel tema** (regola dei repo): il plugin non conosce nomi o id di
  Forestas.

## Punto di partenza

- `includes/detail-base.php`: i tipi dei dettagli sono due (`WMWP_DETAIL_TYPES = [ 'track', 'poi' ]`); per ciascuno
  «Address under a page» e la pagina (`wmwp_detail_tracks_use_page`, `wmwp_detail_tracks_page`…), mostrati in
  `includes/settings.php`, sezione «Detail pages». Un tema le impone con `pre_option_<nome>` e il pannello le mostra
  disattivate.
- `includes/detail-route.php`, `detail-index.php`, `detail-wpml.php`, `detail-seo.php`, la sitemap: indirizzi, indice
  slug → elemento, lingue, SEO e sitemap solo di tracce e POI. Lo slug è `wmwp_detail_slug()`, cioè `sanitize_title` del
  nome. Lo storico degli indirizzi (`detail-history.php`, oc:8983) vale solo per tracce e POI.
- `includes/area-map.php`: `[wmwp_area_map]` ha gli attributi `overlay` (url del geojson; senza, il primo overlay con
  aree) e `id`. Il link di card ed elenco è uno per tutto il sito: `link( layer, lang )` del filter
  `wmwp_area_map_config`, nessun link con 0 percorsi. Il testo del pulsante è fisso, «See the routes of the area».
- Dati delle aree: `wmwp_app_overlays()` (aree e nomi per overlay), `wmwp_app_layers_by_id()` (titolo, descrizione,
  `feature_image` nella conversione 400×200, `media` con le altre conversioni), numeri da `wmwp_tracks_counts()`.
  Nessuna funzione restituisce i dati di una singola area.
- `includes/grid.php`: `[wmwp_tracks_grid]` è la griglia dei percorsi di un layer (oc:9003), configurata dal tema con
  `wmwp_grid_config`.
- Versione 0.10.0.

## Requisiti

- <a id="r1"></a>**R1** — In «Detail pages» c'è una sezione delle aree con righe ripetibili: pagina pubblicata e overlay
  del `config.json` che ha aree, scelto fra quelli dell'app. Le righe salvate dal pannello si aggiungono e si tolgono;
  quelle imposte dal tema (filter) si vedono disattivate con «Set by the theme», come le opzioni di tracce e POI. Una
  pagina o un overlay non compare in due righe.
  - Verifica: [area-pages-rows.php](../../../tests/php/area-pages-rows.php) › `riga del tema, poi la salvata senza doppioni né bozze`
- <a id="r2"></a>**R2** — Per ogni riga, ogni area dell'overlay ha l'indirizzo `/<percorso della pagina base>/<slug>` in
  ogni lingua del sito: con WPML la pagina base tradotta (`/en/carte/sarcidano`). Lo slug viene dal nome dell'area nella
  lingua, come per i dettagli, ed è cercato solo fra le aree di quell'overlay; due aree dello stesso overlay non hanno
  mai lo stesso indirizzo. Un indirizzo che non corrisponde a nessuna area risponde 404; senza la copia del
  `config.json` o degli overlay, 503 come i dettagli non disponibili.
  - Verifica: [area-pages-route.php](../../../tests/php/area-pages-route.php) › `URL per lingua`
- <a id="r3"></a>**R3** — La pagina dell'area la disegna un template del plugin che il tema può sostituire, come
  `track.php` e `poi.php`. Il template riceve i dati dell'area: id del layer, nome e descrizione nella lingua con la
  lingua del testo, foto (anche nella conversione per una testata, quando c'è), numero di percorsi, pagina base e
  overlay. Titolo del documento, descrizione, canonical e hreflang come i dettagli; le pagine delle aree sono nella
  sitemap, tranne quelle delle aree con 0 percorsi, che ne restano fuori finché non ne hanno: nessun link del sito le
  raggiunge ([R4](#r4)), ma rispondono al loro indirizzo.
  - Verifica: [area-pages-route.php](../../../tests/php/area-pages-route.php) › `template area.php`
- <a id="r4"></a>**R4** — Card ed elenco di `[wmwp_area_map]` portano alla pagina dell'area quando l'overlay della mappa
  ha una riga; altrimenti vale il `link` del tema, come oggi. Un'area con 0 percorsi resta senza link, come oggi.
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `link ai percorsi della prima area`
- <a id="r5"></a>**R5** — `[wmwp_area_map]` senza `overlay`, in una pagina base, usa l'overlay della sua riga; il tema può
  sapere quale overlay è collegato a una pagina base.
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `nella pagina base la mappa del suo overlay`
- <a id="r6"></a>**R6** — `[wmwp_tracks_grid]` si può fissare su un'area: mostra i percorsi che hanno quel layer, e non
  mostra la faccetta del suo overlay, che altrimenti darebbe l'intersezione con un'altra area.
  - Verifica: [grid-render.php](../../../tests/php/grid-render.php) › `area: faccetta del suo overlay tolta`
- <a id="r7"></a>**R7** — Uno shard senza righe delle aree non cambia: nessun indirizzo nuovo, mappe con il link del tema.
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `senza righe il link del tema, come prima`
- <a id="r8"></a>**R8** — I testi nuovi del plugin sono in inglese, con la traduzione italiana nei file del plugin.
  - Verifica: a mano — Claude, 2026-12-10: `msgattrib --untranslated` sul `.po` italiano lascia solo «WP Package», «Shard» e «App ID», nomi già senza traduzione prima del lavoro; `msgfmt --check` senza errori
- <a id="r9"></a>**R9** — Versione minore nuova del plugin; README («Pagine di dettaglio», «Mappa delle aree») e pagina di
  conoscenza aggiornati.
  - Verifica: [index.php](../../../index.php) › `define( 'WMWP_VERSION', '0.11.0' )`

## Rischi

- **Un nome d'area che cambia cambia l'indirizzo, senza storico**: l'import orario dello shard riscrive le aree, e lo
  storico degli indirizzi (oc:8983) vale solo per tracce e POI. Un indirizzo vecchio risponde 404.
- **Overlay che sparisce o cambia indirizzo** nel `config.json`: la riga non trova più le aree e le sue pagine rispondono
  404; il pannello deve mostrarlo.

Restano aperti tutti e due: sono fra le trappole della pagina di conoscenza,
[9120-pagine-delle-aree-di-un-overlay.md](../../knowledge/9120-pagine-delle-aree-di-un-overlay.md). Quello delle regole
di rewrite è superato: si rigenerano da sole quando cambiano le righe (firma in `wmwp_area_rules_signature`).

## Out of scope

- Lo storico degli indirizzi delle aree e i redirect dei vecchi slug.
- Una pagina dell'area senza pagina base (`/area/<slug>`): le aree hanno un indirizzo solo con una riga.
- Il testo del pulsante della card resta quello di 0.10.0, «See the routes of the area».

## Moduli toccati

Toccati, repo `wp-package` (da git, rispetto a `develop`):

- `includes/area-pages.php` (nuovo), `includes/settings.php`: righe pagina ↔ overlay, indirizzi, risposte, pannello.
- `includes/detail-index.php`, `detail-seo.php`, `detail-wpml.php`, `class-wmwp-detail-sitemap-provider.php`: lingua per
  WPML, meta, hreflang e sitemap delle aree.
- `includes/area-map.php`: link da riga, overlay della pagina base.
- `includes/grid.php`, `assets/js/source-grid-tracks.js`: griglia fissata su un'area.
- `templates/area.php` (nuovo), `index.php` (versione), `languages/`, `README.md`, `CHANGELOG.md`,
  `docs/knowledge/9120-pagine-delle-aree-di-un-overlay.md`.
- Test: `tests/php/area-pages-fixture.php`, `area-pages-route.php`, `area-pages-rows.php`, `area-pages-seo.php` (nuovi),
  `area-map-render.php`, `detail-sitemap.php`, `grid-render.php`, `tests/js/source-grid-tracks.test.js`.
