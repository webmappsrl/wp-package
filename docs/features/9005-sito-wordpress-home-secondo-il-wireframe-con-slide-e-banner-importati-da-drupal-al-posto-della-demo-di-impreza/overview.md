> Ticket: oc:9005
> Stato: chiusa il 2026-11-30 · approvata il 2026-11-27

# Mappa delle aree di un overlay, conteggi della copia delle tracce e POI scelti dal tema

Parte generica di oc:9005 (home del sito di Forestas). La parte di Forestas è in `wp-forestas`,
`docs/features/9005-sito-wordpress-home-secondo-il-wireframe-con-slide-e-banner-importati-da-drupal-al-posto-della-demo-di-impreza/overview.md`.

## Cosa cambia

Il plugin aggiunge tre cose che ogni shard può usare dal suo tema, tutte sui dati che già scarica:

1. **Mappa delle aree di un overlay**: un SVG con le aree di un overlay del `config.json`, disegnate dalle loro
   geometrie e colorate per numero di percorsi, con le aree come pulsanti, una card dell'area scelta e l'elenco
   testuale.
2. **Conteggi della copia delle tracce**: quante tracce ha ogni termine di una tassonomia (stati, attività, tipi di
   itinerario), ogni layer, e ogni gruppo di una regola data dal tema, più la data della copia.
3. **POI scelti dal tema**: i primi N POI della copia, filtrati e ordinati con i campi che il tema indica.

## Perché

La home di Forestas (tav. 1 del wireframe di oc:8783) le usa per le aree territoriali, lo stato della rete, i
caroselli del catasto e del catalogo e i punti di interesse. Sono dati di wm-package (overlay e layer del
`config.json`, copia delle tracce, copia dei POI), quindi stanno nel plugin: ciò che sta nel wm-package va nel
wp-package, ciò che sta nello shard di Forestas va in `wp-forestas` (Rubens, 27/11). Decisioni del dialogo e della
challenge (Rubens, 27/11):

- **La mappa delle aree è un SVG, non la mappa a tile** (`wmwp_map()`): la tavola chiede uno strumento di scelta
  accessibile con le aree come pulsanti, non una mappa da navigare. Il riuso sta nei dati: le geometrie sono quelle
  degli overlay che il plugin già scarica.
- **Le geometrie le legge solo il cron**, come oggi: i path dell'SVG si preparano quando l'overlay si rinnova, e la
  pagina legge un'option piccola. Colori, numeri ed etichette cambiano con la copia delle tracce (ogni ora) e con la
  lingua, quindi si calcolano a ogni richiesta e non stanno nei path salvati.
- **Conteggi e POI si calcolano quando la copia si salva**, in option piccole: la home è la pagina più visitata, e
  leggere a ogni vista le copie di tracce (1,4 MB) e POI (1,8 MB) costerebbe memoria e tempo senza cache di oggetti.
- **Nessun criterio di Forestas nel plugin**: quale overlay, fasce, colori, regola del semaforo, campo e ordine dei POI
  li dà il tema; il plugin dà dati e markup di base, il tema l'aspetto, come le griglie di oc:9003.

## Punto di partenza

- `wmwp_app_overlays()` (`includes/app-overlays.php`) restituisce gli overlay del `config.json` con le aree, ma solo
  `layer_id` ed etichette: le geometrie stanno in `wmwp_app_overlays_v1` (circa 1 MB) e le legge solo il cron, che
  scarta le aree senza un layer di `MAP.layers`. Sul dev l'overlay «Aree geografiche» ha 39 aree, tutte con
  `layer_id` (27/11). Gli overlay non hanno un identificativo stabile: etichetta, indirizzo (diverso fra ambienti) e
  posizione nell'elenco.
- I layer del `config.json` (`MAP.layers`) hanno `title` e `description` per lingua e un `feature_image`.
- `wmwp_tracks_copy()` (`includes/tracks-copy.php`) è la copia delle tracce, con `terms`, `taxonomyActivities` (le
  attività, come identifier) e `layers` di ogni traccia; non c'è una funzione che conti, né una data della copia.
- La copia dei POI (`WMWP_POI_SEARCH_OPTION`, `includes/search-pois.php`) ha per ogni POI `id` dello shard, nome,
  estratto, immagine e tipi, non le altre proprietà del `pois.geojson`. L'`id` dello shard non dice quale POI è più
  recente: il reset notturno di dev e UAT tronca `ec_pois` con `RESTART IDENTITY` e l'import usa job paralleli.

## Requisiti

- <a id="r1"></a>**R1** — Il tema mostra la mappa delle aree di un overlay del `config.json` con una funzione e uno
  shortcode del plugin; l'overlay lo indica il tema, e senza indicazione vale il primo overlay con aree. L'SVG ha le
  aree disegnate dalle loro geometrie, senza nessuna geometria scritta nel codice: proiettate quando l'overlay si
  rinnova, con la correzione per la latitudine, e senza semplificare un'area per conto suo, così due aree vicine hanno
  lo stesso confine, senza fessure né sovrapposizioni. Ogni area ha il colore della sua fascia di numero di percorsi;
  fasce e colori li dà il tema; sotto c'è la legenda scritta, con anche l'area scelta. Il numero di percorsi di ogni
  area sta dentro l'area, nel suo punto più lontano dai bordi (calcolato con le geometrie), all'inizio è scelta l'area
  con più percorsi, e il tema può dare un'etichetta della card, una riga dopo il numero di percorsi e un testo d'aiuto
  dell'elenco.
  - Verifica: [area-map-paths.php](../../../tests/php/area-map-paths.php) › `i tre vertici del lato in comune coincidono: `
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `numero di percorsi dentro ogni area`
- <a id="r2"></a>**R2** — Ogni area è un pulsante con lo stato «premuto», scelto con clic, Invio o Spazio e mai al
  passaggio del mouse; con il tasto Tab le aree si percorrono in ordine geografico, da nord a sud, e un link le
  scavalca. La scelta aggiorna una card con immagine, titolo e descrizione del layer dell'area, numero di percorsi e
  link ai suoi percorsi (l'indirizzo lo dà il tema; nessun link per un'area con 0 percorsi), e si annuncia con un solo
  messaggio di stato. I testi del layer si inseriscono come testo, mai come HTML, e un testo nella lingua di ripiego
  porta il suo `lang`. Sotto la mappa, l'elenco testuale delle stesse aree con gli stessi numeri, che funziona anche
  senza JavaScript.
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `la prima area premuta, la seconda no`
  - Verifica: a mano — Claude, 2026-11-30: VoiceOver in Safari sulla home locale di Forestas, scelta di un'area annunciata «Area selezionata: Mejlogu, 15 percorsi»
- <a id="r3"></a>**R3** — Il markup della mappa, della card e dell'elenco sta in template del plugin che il tema può
  sovrascrivere, come quelli delle griglie.
  - Verifica: [includes/area-map.php](../../../includes/area-map.php) › `wmwp_area_map_template`
- <a id="r4"></a>**R4** — Il plugin dà, calcolati quando la copia delle tracce si salva: quante tracce ha ogni termine
  di una tassonomia, attività comprese, e quanti km (somma della lunghezza delle tracce; un termine senza km non ha la
  voce); quante ne ha ogni layer, anche per termine (per esempio i sentieri di un'area); gli stessi conteggi per tipo
  di percorso; quante ne ha ogni gruppo di una regola del tema che mette ogni traccia in un gruppo solo (per esempio i
  colori di un semaforo); la data in cui la copia è stata accettata. Senza copia restituiscono «nessun dato», mai
  zero.
  - Verifica: [tracks-counts.php](../../../tests/php/tracks-counts.php) › `km per termine: `
  - Verifica: [tracks-counts.php](../../../tests/php/tracks-counts.php) › `senza copia i conteggi devono essere null`
- <a id="r5"></a>**R5** — Il plugin dà i primi N POI della copia dei POI: prima quelli scelti dal tema (`pinned`),
  nell'ordine dato, in ogni lingua e senza filtro né obbligo di immagine (un POI scelto senza traduzione ha nome ed
  estratto in italiano, con la lingua indicata); poi quelli filtrati da un campo e ordinati da un altro, entrambi
  indicati dal tema fra le proprietà del `pois.geojson`, senza doppioni. Ogni POI nella lingua chiesta, con nome,
  estratto, immagine, categoria (il primo tipo, nella lingua o in quella di ripiego) e indirizzo del dettaglio; il
  tema può chiedere solo i POI con immagine. La copia conserva i campi che il tema indica, e la scelta si calcola
  quando la copia si salva o quando il tema lo chiede (`wmwp_poi_selections_refresh()`).
  - Verifica: [poi-selections.php](../../../tests/php/poi-selections.php) › `promossi dal più recente: `
  - Verifica: [poi-selections.php](../../../tests/php/poi-selections.php) › `scelto senza inglese: nome ed estratto italiani con name_lang: `
- <a id="r6"></a>**R6** — I testi del plugin (legenda, etichette della card, messaggio di stato, «nessun dato») sono
  nel text domain `wp-package`, con la traduzione italiana.
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `senza copia «no data» nella card e nei dati del JS`
  - Verifica: a mano — Claude, 2026-11-30: `__( 'no data' )` in italiano dà «nessun dato» (`.mo` ricompilato)

## Rischi

- **Copia rinnovata durante il reset notturno di dev e UAT**: per un'ora le aree possono avere numeri parziali. Non
  riguarda la produzione. Resta aperto: è nella pagina di knowledge
  [9005-mappa-delle-aree-conteggi-e-poi-scelti-dal-tema.md](../../knowledge/9005-mappa-delle-aree-conteggi-e-poi-scelti-dal-tema.md).
- Superati: il peso dell'SVG (70 kB, 16 kB compressi, con coordinate intere e spostamenti relativi: notes, Task 3) e
  gli override dei template rimasti indietro (commento di versione nei template e controllo descritto nel README).

## Out of scope

- La mappa a tile (`wmwp_map()`) non cambia.
- Aspetto delle sezioni della home di Forestas, regola dei colori del semaforo, criterio dei POI, slide e ultimi
  contenuti: sono in `wp-forestas`.

## Moduli toccati

- `includes/area-map.php` (nuovo), `includes/app-overlays.php`, `includes/tracks-copy.php`, `includes/search-pois.php`,
  `includes/settings.php`, `index.php`
- `templates/area-map.php`, `templates/area-map-card.php`, `templates/area-map-list.php` (nuovi)
- `assets/css/area-map.css`, `assets/js/area-map.js` (nuovi)
- `uninstall.php`, `uninstall-cleanup.php` (nuovo)
- `languages/wp-package-it_IT.po`, `languages/wp-package-it_IT.mo`, `languages/wp-package.pot`
- `tests/php/`: `area-map-paths.php`, `area-map-render.php`, `tracks-counts.php`, `poi-selections.php`,
  `uninstall.php`, `webapp-url.php` (nuovi); `app-overlays.php`, `grid-render.php`, `tracks-copy.php`, `tracks-route.php`;
  `tests/fixtures/overlay-shared-border.geojson` (nuovo)
- `CHANGELOG.md`, `README.md`
