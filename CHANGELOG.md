# Changelog

Il formato segue [Keep a Changelog](https://keepachangelog.com/it/1.1.0/); le versioni seguono
[Semantic Versioning](https://semver.org/lang/it/).

## 0.18.0 — 2026-12-30

### Aggiunto
- Cache delle pagine (oc:9252): la prima visita calcola la pagina e la salva, le successive ricevono il file senza avviare WordPress.
  La copia si rifà da sola quando cambia un contenuto, un'impostazione, un dato dello shard o un file del sito, e comunque dopo la
  durata massima scelta nel riquadro (1, 8 o 24 ore; di base 1). Spenta di base: si accende in Impostazioni → WP Package o con
  `wp wmwp page-cache on`, e chiede `WP_CACHE` in `wp-config.php`.
- Filtro `wmwp_page_cache_config` e funzioni `wmwp_page_cache_source()`, `wmwp_page_cache_unread()`, `wmwp_page_cache_skip()`,
  `wmwp_page_cache_source_state()`, `wmwp_page_cache_is_outdated()`, `wmwp_page_cache_depends_on_option()` e
  `wmwp_page_cache_facet_params()`, con cui un tema dichiara i suoi parametri e i dati che legge dallo shard.
- Mentre una visita ricalcola una pagina le altre ricevono subito la copia di prima, per 10 secondi al massimo; le pagine principali
  (chiave `prepare`, di base la home) si ricalcolano da sole dopo uno svuotamento; chi ha già una pagina non cambiata riceve un 304.
- Nel riquadro, quante volte la cache si è svuotata nell'ultima ora, per quali motivi, e l'elenco delle ultime 20; `clears_hour` e
  `max_age` in `wp wmwp page-cache status`.
- Intestazioni `X-WMWP-Cache` e `X-WMWP-Cache-Saved`: dicono se la pagina arriva dalla copia e, se non si salva, perché.

## 0.17.1 — 2026-12-30

### Corretto
- Filtri della ricerca e delle griglie (oc:9266): aprire un filtro, «Mostra di più», scegliere una voce o muovere un cursore
  non ridisegna più il filtro in uso, che si aggiorna sul posto. Prima l'elemento premuto veniva sostituito e VoiceOver
  ripartiva dalla cima della pagina. L'aspetto non cambia.

## 0.17.0 — 2026-12-30

### Aggiunto
- Griglia dei percorsi su un elenco di tracce scelto dal tema (oc:9263): chiave `track_ids` del filter `wmwp_grid_config`, al
  posto di un layer. Ricerca, numero dei percorsi, «Elenco | Mappa» e pagine sono quelli delle altre griglie.
- Filter `wmwp_grid_text_ids`: il tema può togliere risultati a una ricerca in una griglia (oc:9263).
- `wmwp_detail_index_stored()`: l'indice dei dettagli senza ricostruirlo, per chi non deve aspettare lo shard (oc:9263).

### Cambiato
- Le card delle griglie dei percorsi portano alla pagina del percorso con il suo indirizzo, senza passare dall'indirizzo per
  id (oc:9263). Vale per tutte le griglie, elenco e mappa; la ricerca resta com'è. Un tema con un suo `link_template` tiene
  il suo.

## 0.16.3 — 2026-12-30

### Corretto
- Mappa delle aree (oc:9266): il link «Salta la mappa delle aree» è sottolineato, così non si riconosce solo dal colore, e la
  regola che toglie il contorno alle aree riguarda solo il focus da tastiera, dove si vede il bordo più spesso dell'area
  (un tema può aggiungere il suo contorno). Con «:focus» i validatori automatici segnalavano ogni area come senza focus
  visibile. L'aspetto delle aree non cambia.

## 0.16.2 — 2026-12-30

### Cambiato
- Ricerca dei percorsi, nella pagina di ricerca e nelle griglie (oc:9262): il codice cercato viene prima di tutto. Con «125»
  esce per primo G-125, poi G-125A, G-125B e G-125C, poi chi ha 125 nel nome; vale anche con altre parole («sentiero
  125»). Prima contava solo il nome, che di solito non contiene il codice. Le ricerche senza un codice non cambiano.

## 0.16.1 — 2026-12-29

### Corretto
- Descrizione delle aree scritta con l'editor del catasto (oc:9257): la card della mappa mostrava i tag HTML come testo e la
  pagina dell'area perdeva la formattazione. Ora grassetti, corsivi, elenchi e titoli si vedono; colori, sfondi e caratteri
  incollati con il testo si tolgono, come ogni codice eseguibile.
- Un testo vuoto dell'editor (`<p></p>`) vale come mancante: si vede l'italiano, con il suo `lang` (oc:9257).

### Aggiunto
- `wmwp_rich_text()`, `wmwp_rich_text_preview()`, `wmwp_rich_text_plain()` e `wmwp_rich_text_pick()` per i testi scritti con
  l'editor del catasto, e `description_html` nei dati delle aree (oc:9257). `description` resta testo semplice.

### Cambiato
- Template `area-map.php` e `area-map-card.php` alla v4: la descrizione della card è un `div` con dentro l'HTML. Un
  override del tema alla v3 va riallineato: con il solo `area-map.php` vecchio la descrizione è formattata all'apertura e
  diventa testo semplice quando si sceglie un'area (oc:9257).

## 0.16.0 — 2026-12-28

### Aggiunto
- Termini di una tassonomia del dettaglio con la loro icona (oc:9237): `wmwp_detail_terms()` legge `taxonomies.<famiglia>` e
  `wmwp_term_list()` ne fa un elenco HTML accessibile, una riga per termine. Colori, misure e titolo restano al tema; le pagine
  di chi non le usa non cambiano.

### Corretto
- `wmwp_detail_poi_types()`: un `identifier` che nel JSON è un elenco dà '' invece di «Array» con un avviso PHP (oc:9237).

## 0.15.0 — 2026-12-23

### Aggiunto
- Parte di una foto da tenere nelle card (oc:9215): campo facoltativo `framing` di `image`, `{ x, y, zoom }`, nelle griglie e
  nella ricerca. `wmwp_image_framing_style()` dà lo stile anche alle foto del tema. Senza il campo le card non cambiano.

## 0.14.0 — 2026-12-23

### Aggiunto
- Vista «Mappa» nelle griglie dei percorsi (oc:9211): chiave `map` di `wmwp_grid_config`, spenta di base, e argomento
  `map` della rotta `wmwp/v1/tracks`: se la griglia ha la mappa accesa, dà le card di tutti i percorsi trovati. Niente
  selezione né scarico.
- `wmWpTrackMap.source()`: la mappa dei risultati, una sola per la ricerca e le griglie.
- `map` nella `query` di `search()` delle source: vero quando è aperta la vista «Mappa» della source.
- Vista «Mappa» dei punti di interesse, nella ricerca e in `[wmwp_pois_grid]` (oc:9211): chiave `map` della source `pois`,
  spenta di base, e argomento `map` della rotta `wmwp/v1/pois`, che dà tutti i punti trovati con la posizione.
- Punti raggruppati nella mappa (`cluster: true` nelle properties di un Point): cerchio con il numero, il clic avvicina la
  mappa. `popup` riceve anche `list`, i dati di tutti i punti di un gruppo che non si divide.
- Opzione `bounds` della mappa, dal riquadro dell'app (`MAP.bbox`): un punto con le coordinate sbagliate non allarga
  l'inquadratura.

### Cambiato
- La griglia dei percorsi tiene in memoria le ultime sei risposte della rotta.
- `map` è un parametro della rotta `wmwp/v1/tracks`: una faccetta di una griglia non può più avere quella chiave.

## 0.13.0 — 2026-12-18

### Aggiunto
- Pulsante «Credits foto» del plugin (`includes/photo-credits.php`, oc:9190): `wmwp_photo_credits_html()`, lo script
  `wmwp-photo-credits` con `window.wmwpPhotoCredits.update()` e lo stile di struttura; un solo pulsante per tutte le
  foto, che il tema disegna; il nome del pulsante è il testo che si vede, senza `aria-label` (WCAG 2.5.3, scelta di
  oc:9135). `wmwp_media_credits()` (con `caption_lang`), `wmwp_media_conversion_url()` e
  `wmwp_layer_media()` per i media del `config.json`.

### Cambiato
- «Tracks and points of interest» del pannello «Aggiornamento dei dati dello shard» ammette anche 1 e 5 minuti
  (oc:9135); il predefinito resta 1 ora.
- Card della mappa delle aree (oc:9190): la foto è l'originale caricato in Nova, con la miniatura 400×200 di riserva
  (`data-wmwp-fallback`, `fallback` nei dati del JS) se non si carica, didascalia come `alt`
  con la sua lingua, pulsante «Credits foto»; `wmwp_area_photo()` porta `caption`, `caption_lang`, `author` e
  `credits`. La foto di un layer con più media è quella della miniatura, non più la prima di `media`. Template `area-map.php` e
  `area-map-card.php` alla v3: un override del tema va riallineato.

## 0.12.0 — 2026-12-11

### Aggiunto
- Letture dalla pagina senza timer (`includes/live.php`, oc:9128): `config.json` (`<awsApi>/<app>/config.json`),
  geojson degli overlay e set delle icone si controllano sul bucket dello shard nella prima pagina del front-end che li
  usa, una volta per richiesta, con `If-None-Match`/`If-Modified-Since`; con il 304 nessuna scrittura. Al più 3 secondi
  per richiesta e 3 secondi in tutto per host nella pagina, un host che non risponde non si richiama nella stessa
  pagina, una pagina alla volta rinnova la copia (option `wmwp_live_lock`, che si toglie solo se è ancora di chi l'ha
  preso). Anche file e API dei dettagli passano da
  lì: nelle pagine 3 secondi invece di 5. Filtro `wmwp_live_requests` per dire in quali richieste si legge.
- Validatori degli overlay nell'option `wmwp_app_overlay_state_v1`: con tutti 304, o con un errore, la pagina non
  legge le geometrie; un overlay mai letto che non risponde ci entra senza validatori.
- `wmwp_live_get_many()`: più richieste condizionali in parallelo (`WpOrg\Requests\Requests::request_multiple()`, con
  gli argomenti, i filtri e il blocco di `WP_HTTP_BLOCK_EXTERNAL` di `wp_remote_get()`); i geojson degli overlay si
  chiedono tutti insieme.
- `pois.geojson` del giro delle tracce dal bucket dello shard (`<awsApi>/<app>/pois.geojson`), con la richiesta
  condizionale e la copia compressa nell'option `wmwp_detail_pois_copy_v1`; senza `awsApi` l'API dello shard come
  prima (oc:9128). Ha il suo timeout di 10 secondi anche in una pagina, fuori dai 3 secondi per host
  (`wmwp_conditional_get()`).

### Cambiato
- Il dettaglio di tracce e POI si legge a ogni visita, una volta per richiesta: una modifica nel backend si vede alla
  visita dopo. La copia di 6 ore resta per la richiesta condizionale e per lo shard che non risponde (oc:9128).
- Icone: la copia `wmwp_icons_v2` tiene gli SVG dei nomi chiesti con i validatori del set e la versione del plugin; la
  prima icona di una pagina controlla il set con la richiesta condizionale (oc:9128).
- L'azione `wmwp_data_config_refreshed` parte quando la pagina trova un `config.json` nuovo, non più a ogni giro
  (oc:9128).
- Al primo caricamento si tolgono l'evento `wmwp_app_config_refresh` della 0.11.0 e le option
  `wmwp_app_config_failed_at` e `wmwp_detail_check_generation`; la disinstallazione cancella anche le option nuove e
  i transient delle icone (oc:9128).
- I test PHP partono solo con `WMWP_LOCAL_TESTS=1`, impostata dal solo ambiente locale, e rimettono anche validatori
  degli overlay, conteggi delle tracce e copia di `pois.geojson`; `area-pages-fixture.php` e `history-sandbox.php`
  lanciati da soli si fermano (oc:9128).

### Tolto
- Righe `config`, `details` e `icons` del pannello «Aggiornamento dei dati dello shard», con i loro «Aggiorna ora»
  (oc:9128).
- Filter `wmwp_detail_cache_ttl`, `wmwp_detail_check_key()` e la generazione dei controlli dei dettagli (oc:9128).
- `wmwp_app_config_refresh()`, `wmwp_app_config_schedule()` e l'evento WP-Cron `wmwp_app_config_refresh` (oc:9128).

## 0.11.0 — 2026-12-10

### Aggiunto
- Pagine delle aree di un overlay (`includes/area-pages.php`, oc:9120): una pagina base collegata a un overlay del
  `config.json` dà a ogni area l'indirizzo `/<pagina base>/<slug del nome>/`. Righe pagina ↔ overlay nel pannello
  («Pagine delle aree», option `wmwp_area_pages`) e dal tema con il filter `wmwp_area_page_rows`; template `area.php`
  con `$area` (`wmwp_area_current()`); risposte 404 e 503 come i dettagli; meta, canonical e hreflang con il filter
  `wmwp_area_meta` e `wmwp_page_meta()`; sottotipo `area` della sitemap, senza le aree con 0 percorsi. Una riga con la
  pagina non pubblicata resta nel pannello, inattiva, e torna in uso quando la pagina si pubblica.
- `wmwp_area_url()`, `wmwp_area_url_for()`, `wmwp_area_page_rows()`, `wmwp_area_row_for_overlay()`,
  `wmwp_area_page_overlay()` per i temi (oc:9120).
- Attributo `area` di `[wmwp_tracks_grid]` e parametro `grid_area` della rotta `wmwp/v1/tracks`: la griglia dei
  percorsi di un'area, senza la faccetta del suo overlay; configurazione di base per l'id `area` (oc:9120).

### Cambiato
- Mappa delle aree: con una riga sull'overlay della mappa card ed elenco portano alla pagina dell'area invece che al
  `link` del tema; senza `overlay`, nella pagina base di una riga, vale l'overlay della riga (oc:9120).

## 0.10.0 — 2026-12-02

### Aggiunto
- `wmwp_app_home_scrolls()` e `wmwp_app_home_scroll()`: i box `horizontal_scroll` della `HOME` del `config.json`
  dell'app, tutti nell'ordine o il primo con un `item_type`, dalla copia del cron (oc:9091).

## 0.9.0 — 2026-12-01

### Aggiunto
- Sezione «Aggiornamento dei dati dello shard» in Impostazioni → WP Package (`includes/data-refresh.php`): per
  percorsi e POI (`tracks`), configurazione (`config`), pagine di dettaglio (`details`) e icone (`icons`) l'ultima copia
  buona, il prossimo giro, «ogni quanto» (option `wmwp_data_intervals`) e «Aggiorna ora» con l'esito (riuscito, già in
  corso, errore) annunciato allo screen reader; predefiniti uguali ai tempi di prima (oc:9076).
- Filtro `wmwp_data_sources` per i dati di un tema (id, etichetta, evento, intervalli, aggiornamento, ultima copia) e
  `wmwp_data_interval()` per leggerne l'intervallo; azione `wmwp_data_config_refreshed` alla fine di ogni rinnovo della
  configurazione, dal giro di WP-Cron o da «Aggiorna ora» (oc:9076).
- `wmwp_detail_check_key()`: il nome del controllo del dettaglio porta la generazione (`wmwp_detail_check_generation`),
  che «Aggiorna ora» delle pagine di dettaglio fa crescere, anche con una object cache (oc:9076).

### Cambiato
- Eventi di indice dei dettagli, configurazione e dati dei temi pianificati in un posto solo, con le ricorrenze
  `wmwp_every_<secondi>`; un evento con la ricorrenza di prima si ripianifica da sé. La disattivazione toglie gli eventi
  di tutti i dati, anche quelli dei temi (oc:9076).
- Cache legate all'intervallo: l'indice dei dettagli dura almeno due giri (`wmwp_detail_index_ttl()`), la cache breve
  del dettaglio e quella delle icone quanto il loro intervallo; il filtro `wmwp_detail_cache_ttl` di un tema vince sul
  pannello (oc:9076).
- «Aggiorna ora» dei percorsi non accetta mai una lista a metà e non la conta fra gli scarti di fila
  (`wmwp_detail_index( …, $manual = true )`) (oc:9076).
- Eliminazione del plugin: cancella anche data ed esito dell'ultimo indice accettato (oc:9076).

## 0.8.0 — 2026-11-27

### Aggiunto
- Mappa delle aree di un overlay (`includes/area-map.php`): shortcode `[wmwp_area_map]` e `wmwp_area_map()`, path SVG
  preparati dal cron degli overlay (option `wmwp_area_map_paths_v1`), aree come pulsanti con card, legenda, elenco e
  messaggio di stato; il numero di percorsi dentro ogni area (polo di inaccessibilità calcolato con i path), la voce
  «area selezionata» nella legenda, l'area con più percorsi scelta all'inizio; filter `wmwp_area_map_config` (fasce,
  link, `card_tag`, `count_detail`, `list_help`); template `area-map.php`, `area-map-card.php`, `area-map-list.php`
  con versione; `wmwp_app_overlays()` dà anche l'`url` dell'overlay (oc:9005).
- Conteggi della copia delle tracce: `wmwp_tracks_counts()` per termine, attività, layer e regole del tema (filter
  `wmwp_tracks_count_rules`), con i nomi dei termini, le icone del set dello shard, i km per termine e per attività
  (somma di `distance`), le tracce di ogni layer per termine (`layer_terms`), gli stessi conteggi per tipo di percorso (`by_kind`) e la
  data di accettazione della copia;
  si riscrivono a ogni scrittura della copia (oc:9005).
- Eliminazione del plugin: cancella anche path della mappa delle aree, conteggi della copia delle tracce, selezioni di
  POI e transient della mappa (`uninstall-cleanup.php`) (oc:9005).
- `wmwp_tracks_counts_refresh()`: conteggi ricalcolati dalla copia salvata con la stessa data di accettazione, che ora
  scrive solo il commit; conteggi e selezioni si ricalcolano da soli quando il tema dichiara una regola o una selezione
  nuova (oc:9005).
- `wmwp_poi_names( $ids, $lang )`, `wmwp_app_layers_by_id()`, azione `wmwp_app_overlays_saved` (oc:9005).
- Mappa delle aree: «nessun dato» senza copia delle tracce, prefissi diversi per più mappe nella stessa pagina, link e
  immagine ripuliti anche nei dati del JS, elenco in ordine alfabetico senza badare a maiuscole e accenti (oc:9005).
- POI scelti dalla redazione nelle selezioni del tema (`pinned`, con `name_lang` per un POI senza traduzione) e
  `wmwp_poi_selections_refresh()` per ricalcolarle quando le scelte cambiano (oc:9005).
- `wmwp_webapp_url( 'layer', $id )`: la webapp con un layer aperto (`#/map?layer=<id>`) (oc:9005).
- POI scelti dal tema: `wmwp_poi_selection()` con nome, estratto, immagine, categoria (`type`, `type_lang`) e indirizzo,
  filter `wmwp_poi_copy_extra_fields` e `wmwp_poi_selections` (oc:9005).

## 0.7.0 — 2026-11-25

### Aggiunto
- Copia delle tracce (`includes/tracks-copy.php`): option `wmwp_tracks_copy` scritta dal rebuild dell'indice dei
  dettagli accanto alla copia dei POI, quindi solo da un rebuild accettato (ultima copia buona); solo i campi di card e
  faccette, ordinata per nome italiano senza spazi ai lati, letta una volta per richiesta; `wmwp_tracks_copy()` e
  `wmwp_tracks_layer_for_term()` (il layer con più tracce di un termine) (oc:9003).
- Comando WP-CLI `wp wmwp tracks-copy load <file>` (copia da una risposta dell'API Elastic salvata, per le prove) e
  `refresh` (oc:9003).
- Rotta `GET wmwp/v1/tracks` (`grid`, `lang`, `pg`, `q` e i parametri delle faccette): filtra, conta e pagina sulla
  copia con le regole di `search-logic.js` rifatte in PHP (`includes/grid.php`); 503 senza copia o se lo shard non
  risponde al testo, 404 per una griglia che il tema non configura (oc:9003).
- Shortcode `[wmwp_tracks_grid]` e `[wmwp_pois_grid]`, configurati dal filter `wmwp_grid_config` (`type`, `layer`,
  `facets`, `per_page`, `nouns`, `search_label`, `placeholder`): la ricerca in modalità griglia (una source, niente
  tab), con la prima pagina (card, numero, link alle pagine) già nell'HTML; una griglia per pagina (oc:9003).
- Source `grid` (`assets/js/source-grid-tracks.js`) sulla rotta delle tracce, con il risultato iniziale del server; la
  source `pois` accetta lo stesso risultato iniziale (oc:9003).
- Testo cercato nella griglia dei percorsi: gli id li dà l'API dello shard, come nella ricerca unica, con la risposta
  nell'object cache (mai nei transient: la rotta è pubblica) e l'ordine di pertinenza di `rankByText()` (oc:9003).
- Faccetta `slider` da un filtro `type: slider` di `MAP.filters` (`wmwp_app_slider_facet()`), anche nella ricerca
  unica: due `input type="range"` con etichetta e `aria-valuetext`, estremi aperti (un cursore al suo estremo non
  pone limiti), valore applicato dopo 600 ms; `L.lastStep()`, `L.sliderBounds()`, `L.sliderValue()` (oc:9003).

### Cambiato
- `wmwp_enqueue_search_assets()` accetta un terzo argomento con le chiavi in più per il JS (modalità griglia,
  risultato iniziale) (oc:9003).
- Dopo il cambio di pagina il focus va ai risultati quando sono disegnati, non prima: VoiceOver leggeva la pagina di
  prima, «occupata» (oc:9003).
- La disattivazione e la disinstallazione cancellano anche la copia delle tracce (oc:9003).

## 0.6.0 — 2026-11-24

### Aggiunto
- `config.json` dell'app scaricato da WP-Cron ogni ora, con richiesta condizionale (`ETag`, `Last-Modified`), in
  un'option con chiave nuova (`wmwp_app_config_v2`): `wmwp_app_config()` (mai una richiesta nella pagina) e
  `wmwp_app_config_refresh()`; un JSON senza `MAP` non sostituisce la copia buona; dopo un download fallito, senza
  copia buona, il giro si riprova dopo 5 minuti (`wmwp_app_config_failed_at`); mappa e ricerca leggono la stessa copia
  (oc:9018).
- Filtri della ricerca dal `config.json`, come le app: `from_config` (`activities`, `layers`, `poi_types` di
  `MAP.filters`: opzioni pubblicate, ordine, nomi e lingua del nome; tipi dei POI senza il prefisso `poi_type_`),
  `from_families` (un filtro per famiglia di `LABELS.taxonomies` con un suffisso, es. `-difficulty`) e
  `from_overlays` (un filtro per overlay con aree, oc:9018).
- Aree degli overlay (`includes/app-overlays.php`): geojson scaricati dal cron con richiesta condizionale, solo le aree
  con `layer_id` presente in `MAP.layers` (un file senza `layer_id` non si decodifica), `wmwp_point_in_geometry()`,
  appartenenza dei POI `wmwp_poi_layers()` rifatta quando cambiano le aree o la copia dei POI; i filtri leggono gli id
  delle aree da un'option piccola (`wmwp_app_overlay_layers_v1`), le geometrie solo il cron; la copia dei POI ha il
  punto (`point`), e una copia senza si riscrive subito; la rotta `wmwp/v1/pois` accetta `layer[]` (oc:9018).
- Parametro condiviso delle faccette (`param`, `ids`): tutte le aree in `layer` (fisso, `WMWP_APP_AREA_PARAM`), come le
  app; `parseState()` e `stateToSearch()` (terzo argomento) lo leggono e lo scrivono (oc:9018).
- Indirizzi vecchi degli elementi nello storico prima che servano: filtro `wmwp_detail_legacy_paths` (lingua del tema
  abbinata al codice del sito per prefisso), POI da `pois.geojson` a ogni giro, percorsi dal dettaglio letto una volta
  e solo nel cron o da WP-CLI (filtro `wmwp_detail_legacy_can_read`; al più 100 letture e 60 s per giro), segnati come
  passati in `wmwp_detail_legacy_done`; un dettaglio che non si legge si riprova dopo 6 ore (`wmwp_detail_legacy_failed`),
  uno letto senza indirizzo vecchio al più 3 volte; le chiavi di elementi che non sono più nell'indice si tolgono; righe
  non attuali che danno 301 alla pagina attuale. Un 404 sotto una base che c'è solo nello storico non forza la ricostruzione
  dell'indice (oc:9018).
- `wmwp_detail_print_url( $type, $id, $lang )`: indirizzo della scheda PDF dello shard (`<shard>/print/ec-track/<id>` o
  `ec-poi`), vuoto se `OPTIONS.ec_pdf_enabled` del `config.json` non è acceso; `lang` solo se l'app ha quella lingua.
  Per il pulsante «Stampa» dei temi, da marcare `rel="nofollow"` (oc:9018, stampa di oc:8982).

### Cambiato
- Registro degli stati senza i nomi della percorribilità, che arrivano con i termini dello shard; resta il nome dello
  stato di assenza «Sconosciuta / Unknown». Un termine senza nome si mostra con il suo identifier (oc:9018).
- `groupValues()`: un valore che non sta in nessun gruppo si tiene dopo i gruppi, con il suo nome, invece di sparire.
- Colore della linea: lo `strokeColor` della traccia se non è vuoto, poi il primo layer colorato. Anello della mappa
  del dettaglio da `roundtrip` della traccia; la regola dei 50 m resta solo senza quel campo (oc:9018).
- `wmwp_detail_normalize_path()` codifica i caratteri non ASCII come il browser: un indirizzo con `’` e lo stesso
  codificato sono lo stesso percorso (oc:9018).
- Faccetta dei tipi dei POI: con `include`, `order`, `labels` della faccetta (es. da `from_config`) solo quei tipi, in
  quell'ordine e con quei nomi; nome del filtro dalla faccetta (oc:9018).
- Un'opzione scelta che con gli altri filtri scende a zero risultati tiene il nome (e la lingua) che ha nei risultati
  che la hanno, invece dell'identifier, anche nei filtri di termini senza `labels` (oc:9018).
- La disattivazione toglie anche il cron del `config.json` e le aree dei POI; la disinstallazione cancella anche le
  option della 0.6.0 (oc:9018).
- `wmwp_poi_search_schedule_rebuild()` diventa `wmwp_detail_schedule_rebuild()` (in `detail-index.php`): pianifica la
  ricostruzione dell'indice, non solo della copia dei POI (oc:9018).

### Tolto
- La transient del `config.json` per carta e colori (`wmwp_map_config_*`) e la sua costante
  `WMWP_MAP_CONFIG_CACHE_PREFIX`: non si legge più (oc:9018).

## 0.5.0 — 2026-11-18

### Aggiunto
- Letture del dettaglio dei dati che nascono in wm-package, pronte per il tema (`includes/detail-data.php`):
  `wmwp_text()` (testo nella lingua con ripiego e la lingua da cui viene), `wmwp_detail_blocks()` (Blocchi Dettaglio),
  `wmwp_detail_gallery()`, `wmwp_detail_feature_image()`, `wmwp_detail_related_pois()` (con la posizione per la mappa),
  `wmwp_detail_stats()`, `wmwp_detail_places()` (terzo parametro `$source`: `taxonomies` o `taxonomy_where`),
  `wmwp_detail_poi_types()` (oc:9000).
- Registro degli stati delle famiglie (`includes/status.php`): `wmwp_status_families()` con la percorribilità di
  wm-package, filtri `wmwp_status_families` e `wmwp_walkability_taxonomy`, `wmwp_status_level()` (livello e totale
  per gli indicatori a tacche: tante tacche quanti sono gli stati della famiglia, ogni stato fino alla sua posizione,
  lo stato di assenza nessuna) e `wmwp_status_name()` (oc:9000).
- Percorribilità e avviso del dettaglio della traccia (`includes/detail-status.php`): `wmwp_walkability()` (la data
  solo se lo stato l'ha messo una persona, `walkability.user` non null) e `wmwp_track_notice()` (acceso con
  `FILTER_VALIDATE_BOOLEAN`, come `EcTrack::isNotAccessibleOn()` dello shard); il template di base li mostra (oc:9000).
- Ricerca unica: sorgente «Punti di interesse» da `pois.geojson` (copia `wmwp_poi_search_copy` scritta dallo stesso
  download dell'indice dei dettagli, solo quando l'indice accetta il nuovo elenco; un'app senza POI ha una copia vuota),
  rotta `GET wmwp/v1/pois` con testo nella lingua della pagina (ripiego sull'italiano), pagine e faccetta dei tipi (un
  tipo scelto resta con conteggio 0 e il suo nome); senza copia, o con una copia nel formato di prima (testo cercabile
  in una stringa sola), risponde 503 e programma la ricostruzione dell'indice.
  `assets/js/source-pois.js`; nomi della faccetta e `type_label` della card presi dalla source (oc:9000).
- Ricerca dei POI: faccette dei luoghi che il tema aggiunge alla source (`type` `list`, `field` `taxonomyWheres`, con
  `include`, `include_pattern`, `exclude`, `exclude_pattern` come per i percorsi), luoghi nella copia (`wheres`),
  parametro `filter[<chiave>][]` della rotta; ogni faccetta, tipi compresi, conta senza il proprio filtro e con gli
  altri (oc:9000).
- Dettaglio della traccia da un file con la versione (oc:8997 di wm-package): filtro `wmwp_track_json_version`
  (`wmwp_track_json_version()`), `tracks/<versione>/<id>.json` con ripiego sul file senza versione e poi sull'API; la
  richiesta condizionale vale solo per il file da cui viene la copia (oc:9000).
- Filtri della ricerca che si aprono e chiudono dal titolo, accesi dal tema con il filtro
  `wmwp_search_collapsible_facets` (pulsante con `aria-expanded` nel `legend`, aperto all'inizio solo il filtro con una
  voce scelta); «Show more» in italiano diventa «Mostra di più» (oc:9000).
- Card della ricerca: `titleLang` e `metaLang`, la lingua del testo quando ripiega su un'altra; `lang` anche sui valori
  delle faccette; la Card li marca con l'attributo `lang` (WCAG 3.1.2, `L.langFor()`) (oc:9000).
- Faccette: proprietà `missing`, il valore per i risultati senza il campo, valido per il filtro e per i conteggi
  (oc:9000).
- Source dei percorsi: `badge_exclude`, i valori del campo dell'etichetta della riga che non la mostrano (oc:9000).

### Cambiato
- **Il plugin non legge più `route-type`**, famiglia creata da uno shard e non da wm-package: la famiglia che dà la
  base degli indirizzi e il tipo delle tracce la indica il tema con il filtro `wmwp_track_kind_taxonomy` (e
  `kind_field` nella source dei percorsi). Senza il filtro le tracce non hanno tipo e la base è `track`: un tema che
  usava `route-type` deve aggiungere il filtro per tenere gli stessi indirizzi (oc:9000).
- Percorsi senza testo cercato: ordine alfabetico sul nome italiano senza spazi ai lati, con il confronto dello shard;
  prima restava l'ordine ricevuto, e i nomi con una tabulazione o uno spazio iniziale andavano in testa (oc:9000).
- La disattivazione toglie anche la copia dei POI; `uninstall.php` la cancella (oc:9000).
- `wmwp_detail_text()` è un involucro di `wmwp_text()`: un solo ripiego di lingua per indirizzi, titoli e testi
  (oc:9000).
- Testo dell'impostazione della base degli indirizzi: per le tracce il tipo è quello scelto dal tema (oc:9000).

## 0.4.0 — 2026-11-16

### Aggiunto
- Pagine di dettaglio di tracce e POI: se lo shard non risponde (qualunque codice diverso da 200, 304 e 404: errore di rete, timeout, 401/403, 5xx, risposta che non è un
  dettaglio) e c'è già una copia in cache, la pagina esce dalla copia con 200 invece del 503; la copia dura almeno
  un'ora e al massimo 6 ore dall'ultimo controllo riuscito. La risposta porta `X-WMWP-Stale: 1` e `nocache_headers()`; lo shard si richiama al
  massimo una volta ogni 60 s; senza copia resta il 503 (oc:8990).
- Filtro `wmwp_detail_stale_if_error` (predefinito `true`) per spegnere il ripiego, e `wmwp_detail_served_stale(
  string $type = '', int $id = 0 )` per sapere se un dettaglio è uscito dalla copia (oc:8990).
- Righe nel log di PHP: «dalla copia», «503, nessuna copia», «503, copia non usata» (oc:8990).
- `wmwp_http_json()` restituisce anche `error`, il messaggio dell'errore di rete (oc:8990).

### Cambiato
- Con il 304 la copia si riscrive solo quando le resta meno di un'ora: dopo l'ultimo controllo riuscito dura almeno
  un'ora e al massimo 6 (oc:8990).
- Il 404 dell'API `api/ec/<tipo>/<id>` (non quello del solo file su AWS) cancella la copia dell'elemento: non esce più al guasto successivo. `$fresh = true` e
  `wmwp_detail_url_by_id()` non usano la copia, come prima (oc:8990).

## 0.3.0 — 2026-11-16

### Aggiunto
- Storico dei percorsi delle pagine di dettaglio, nella tabella `{prefix}wmwp_detail_paths` (una riga per lingua e
  percorso, con l'elemento a cui è stato dato): un percorso resta del suo elemento finché l'elemento esiste, e dopo
  una rinomina, una traduzione del nome o un cambio di base porta con un 301 all'indirizzo attuale anche dopo la
  ricostruzione dell'indice. Tabella creata e aggiornata da sola con la versione dello schema, cancellata da
  `uninstall.php` (oc:8983).
- Comando `wp wmwp detail-paths list|forget` per vedere a chi appartiene un percorso e liberarlo (oc:8983).
- Protezioni dello storico: un indice in cui la chiave della fonte si perde (fra gli elementi presenti anche prima,
  meno della metà la tiene: API cambiate) si scarta sempre; quando lo shard viene svuotato e ricaricato (per un tipo,
  più della metà degli elementi con la chiave della fonte cambia id) le righe registrate con l'id di quel tipo si
  dimenticano; se lo storico non si legge resta l'indice di prima; i controlli usano l'ultimo indice buono anche dopo
  un cambio di configurazione delle basi; lo storico si scrive solo dopo che l'indice è stato accettato (oc:8983).
- Chiave della fonte ripetuta: resta all'id più basso, gli altri elementi contano come senza chiave (oc:8983).
- Suffisso dei doppioni nell'indice (`suffixes`): il controllo del nome accetta solo quello dato all'elemento (oc:8983).

### Cambiato
- Doppioni dello slug: chi ha già il percorso lo tiene, gli altri prendono `-2`, `-3`… in ordine di chiave (chiave
  della fonte numerica, poi testuale, poi solo id) invece di `-<chiave stabile>` o `-<id>`. Al primo giro i doppioni
  della 0.2.0 si ricalcolano e i loro percorsi vecchi portano con un 301 a quelli nuovi (oc:8983).
- Risoluzione di un percorso: lo storico viene prima dell'indice delle altre lingue, e il ripiego per slug vale solo
  per i percorsi che lo storico non conosce (oc:8983).
- Le regole di rewrite coprono anche le basi dello storico (oc:8983).

## 0.2.0 — 2026-11-13

### Aggiunto
- Pagine di dettaglio di tracce e POI senza post: indirizzi `/<base>/<slug>/` per lingua con base dal tipo o da una
  pagina scelta nelle impostazioni, indice dalle API dello shard, JSON della traccia dal file su AWS con richiesta condizionale (ETag/Last-Modified) e del POI dallo shard, cache breve di 60 s (`wmwp_detail_cache_ttl`), 301/404/503, template
  `track.php`, `poi.php`, `detail-unavailable.php` sostituibili dal tema, SEO con il solo core (adattatori per
  Impreza, Yoast, Rank Math), `hreflang` e selettore di lingua con WPML, sitemap del core (oc:8969).
- `wmwp_webapp_url()` e il campo «Webapp» nelle impostazioni: indirizzo della webapp dello shard (dominio proprio da
  `environment.ts` o `https://<app ID>.<shard>.webmapp.it/`), anche con il focus su una traccia o un POI (oc:8969).
- `wmwp_map()`: mappa del dettaglio per i temi, con tracce di stili diversi (la principale, le collegate tratteggiate) e
  punti numerati come la legenda; numeri sui punti aggiunti nella build della mappa (`map/src/index.js`) (oc:8969).
  Con `ends` sulla traccia, partenza (cerchio verde) e arrivo (bandiera a scacchi, `getAdditionalPointStyles` del
  componente); in un anello solo la partenza (oc:8969).
- `wmwp_icon_svg()`: SVG di un'icona del set IcoMoon dello shard (`<awsApi>/json/icons.json`) dal nome, con cache dei
  nomi già chiesti (oc:8969).
- Indirizzo per id `?wmwp_detail=&wmwp_id=` come `link_template` predefinito della ricerca (oc:8969).
- Indirizzo per id controllato con la chiave stabile e con un 302 (`wmwp_detail_url_by_id()`); elemento cancellato →
  404 invece di 503; rinomina → 301; indice rifatto ogni ora dal cron (`wmwp_detail_refresh_index`) e letto una volta
  per richiesta; regola di rewrite che lascia a WordPress feed, embed e pagine dei commenti della pagina base (oc:8969,
  review interna).
- Chiave stabile dei dettagli, `wmwp_detail_source()` e filtro `wmwp_detail_source` (di base `out_source_feature_id`):
  riconosce tracce e POI dopo un reset degli id dello shard, anche le tracce, e dà ai doppioni dello slug il suffisso
  `-<chiave>` invece di `-<id>`, stabile fra un reset e l'altro (oc:8969).
- Filtri `wmwp_api_urls` e `wmwp_server_origin` per uno shard fuori da `environment.ts` o raggiunto dal server da un
  altro indirizzo (oc:8969). Anche il config.json dell'app (carta Webmapp e colori dei layer) si legge all'indirizzo del
  server: con WordPress in Docker e lo shard sull'host la mappa restava su OpenStreetMap.

## 0.1.0 — non rilasciata

### Aggiunto
- Fork di wp-geohub (`osm2cai`, `8255db5`) ridotto alla base: scelta dello shard da wm-types, app id, URL
  dell'API Elasticsearch calcolato (oc:8952).
- Ricerca unica: shortcode `[wmwp_search]`, registro delle source (`wp_package_search_sources`,
  `wmWpSearch.registerSource()`), parametri dell'indirizzo (`wp_package_search_params`), template
  sostituibili dal tema, source dei percorsi da Elasticsearch con filtri e conteggi calcolati nel browser,
  traduzione italiana (oc:8952).
- Selezione e scarico di più percorsi: casella su ogni riga, «Seleziona tutti» della ricerca, barra con formato
  GPX, KML o GeoJSON; tracce da `api/ec/track/multiple` a gruppi di 10 e conversione nel browser
  (`assets/js/track-export.js`) (oc:8952).
- Mappa: il componente `FeatureCollectionMap` di wm-package compilato in `assets/dist/` (`map/`, build con Vite),
  `window.wmWpMap.mount()`, shortcode `[wmwp_map]` (tracce per id o GeoJSON), vista «Mappa» nella ricerca con il
  selettore «Elenco | Mappa» e la vista nell'indirizzo (`view`/`map` in `wp_package_search_params`), pulsante
  dello schermo intero, percorsi selezionati in primo piano e inquadrati, carta di base dal `config.json` dell'app
  (`wp_package_map_tiles`), percorsi nel colore del loro layer (`wp_package_map_layer_colors`), riquadro con la
  card al clic sulla mappa (`popup` in `mount()`, `map.card()` della source) e pulsante per la selezione nel riquadro
  (oc:8952).
- Il componente della mappa viene dal submodule `map/wm-package` (non più scaricato da GitHub dalla build) (oc:8952).
- `assets/js/track-api.js`: tracce da `api/ec/track/multiple` per scarico e mappa, con la cache per id; la mappa e
  lo scarico che chiedono le stesse tracce insieme fanno una richiesta sola (oc:8952).
- Ultima configurazione degli shard letta da wm-types tenuta nell'opzione `wmwp_shards_config_last`: se GitHub non
  risponde e la cache è scaduta vale quella, e wm-types si richiede una volta sola (oc:8952).
- `wmwp_asset_version()`: il `?ver=` degli script e degli stili è la versione del plugin più la data di modifica del
  file, così un file cambiato non resta nella cache dei browser (oc:8952).
- Nomi dei parametri dell'indirizzo e chiavi dei filtri che non possono essere query var di WordPress: tornano al
  predefinito o prendono il prefisso `f_`, con un avviso `_doing_it_wrong`; la pagina dei risultati è `pg`
  (oc:8952).
- `term_labels` della source `tracks`: nomi di tipo ed etichetta di stato nella lingua della pagina (oc:8952).
- Cambiando tab i filtri si tolgono: «Vedi tutti: N» apre N risultati (oc:8952).
- Variabile CSS `--wmwp-selection-height` su `<html>`: l'altezza della barra della selezione quando il tema la rende
  fissa (0px senza barra), per gli elementi fissi del tema che coprirebbe (oc:8952).
- Accessibilità (audit WCAG 2.1 AA): mappa da tastiera (frecce, + e −) e tooltip che si chiude con Esc e resta sotto
  il puntatore, `labels.keyboard` in `mount()`; spazio per la barra della selezione fissa nello scorrimento
  (`scroll-padding-bottom`), così il focus non le finisce sotto; numero dei filtri letto con il nome («Sentiero, 34
  percorsi»); form della ricerca con il nome della sua etichetta (oc:8952).
