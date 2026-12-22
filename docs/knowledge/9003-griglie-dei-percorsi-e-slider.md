# Griglie dei percorsi e slider

> Lavoro d'origine: oc:9003. Artefatti in
> `docs/features/9003-sito-wordpress-pagine-sentieri-itinerari-cammini-punti-di-interesse-e-carte/`. L'uso (shortcode,
> filter `wmwp_grid_config`, rotta, comando WP-CLI) è nel `README.md`, «Griglie».

## Come funziona oggi

- **Griglia = ricerca in modalità griglia.** `[wmwp_tracks_grid]` e `[wmwp_pois_grid]` stampano il template della
  ricerca con `grid` acceso: tab nascosti, campo di testo visibile, niente `role="tabpanel"`, una source sola (`grid` sulla rotta
  `wmwp/v1/tracks`, o `pois` sulla sua rotta). `search.js` in modalità griglia non scrive il tab nell'indirizzo e non
  disegna il riepilogo «Tutti». Una griglia per pagina (`wmwp_grid_rendered()`).
- **Copia delle tracce** (`includes/tracks-copy.php`): nasce nel rebuild dell'indice dei dettagli
  (`wmwp_detail_fetch_items()` → `wmwp_tracks_copy_pending()`, commit accanto a quello dei POI), quindi solo da un
  rebuild accettato; campi di card e faccette (`WMWP_TRACKS_COPY_FIELDS`), ordinata per nome italiano senza spazi ai
  lati, come `sortName()` della ricerca unica (l'API ordina per `name.keyword` grezzo: i nomi con un tab in testa
  andavano prima della A). Su Forestas 1,17 MB serializzati per 778 tracce, letti una volta per richiesta.
- **Regole delle faccette in PHP** (`includes/grid.php`): le stesse di `search-logic.js`. `tests/php/tracks-route.php`
  e `tests/js/search-logic.test.js` («stessi conteggi di wmwp_grid_compute_facets()») provano gli stessi casi.
- **Prima pagina dal server**: card riempite come `fill()` di `search.js` (`wmwp_grid_card_html()`, DOMDocument, link con
  `esc_url_raw()`), numero dei risultati e link alle pagine; il JS riceve il risultato in `config.initial`.
- **Slider**: faccetta `slider` da un filtro `type: slider` di `MAP.filters`; `L.lastStep()`, `L.sliderBounds()`
  (estremi aperti), `renderSlider()` in `search.js`. Il valore si applica dopo `SLIDER_SETTLE_MS` dal `change`; il testo
  dice «28 km+» e lo screen reader «nessun massimo» al cursore tutto a destra. Lo stile di binario e cursore lo dà il
  tema (Forestas: `style.css` del child, variabile `--wmwp-fill` scritta da `search.js`).
- **Vista mappa** (oc:9211): `source-grid-tracks.js` registra `map` se il server gli dà `tracks_url`, cioè se il tema ha
  acceso `map` in `wmwp_grid_config`. `search.js` disegna la mappa solo con gli `ids` di tutti i risultati: li dà la rotta
  con `map=1`, chiesta quando `query.map` è vero (vista aperta). `config.initial` è una pagina dell'elenco senza `ids`:
  con `?view=map` non si usa. La mappa è `wmWpTrackMap.source()`, la stessa di `source-tracks.js`.
- **Focus dopo il cambio di pagina**: sui risultati quando sono disegnati e `aria-busy` è già `false` (due frame dopo),
  nella griglia e nella ricerca.

## Perché così

- **Copia sul server** (oc:9003, challenge del 25/11): l'indice nel browser costa 2,7 MB a ogni visita e lascia la pagina
  vuota con lo shard giù e per i crawler; la copia eredita lo scarto delle liste a metà dell'indice dei dettagli.
- **Modalità griglia invece di un'interfaccia nuova**: faccette, filtri attivi, annunci, focus e pannello dei filtri sul
  telefono sono quelli della ricerca, già provati per l'accessibilità (oc:9000, oc:9018).
- **`tracks_url` e non `download_url`** (oc:9211): `download_url` in una source vuol dire anche selezione e scarico, che
  nelle griglie non ci sono; un nome diverso evita di accenderli per sbaglio.
- **Mappa spenta di base** (oc:9211): un sito che aggiorna il plugin non si ritrova un selettore che non ha chiesto; la
  accende il tema griglia per griglia.
- **Tutti i percorsi solo dalla rotta** (oc:9211): se li desse anche lo shortcode, un `?map=1` nell'indirizzo della pagina
  metterebbe centinaia di card nell'HTML.
- **Limiti noti della vista mappa** (oc:9211): i tracciati arrivano dallo shard a gruppi di 10, quindi un elenco di 617
  percorsi fa 62 richieste (circa 17 MB non compressi, stima); la mappa li disegna mentre arrivano. I totali possono
  differire da quelli della ricerca fino al rinnovo della copia, perché la ricerca legge lo shard dal vivo.
- **Estremi aperti** (Rubens, 25/11): un cursore lasciato al suo estremo non toglie risultati.

## Come ci siamo arrivati

- **`grid.js` come interfaccia a sé** (piano di oc:9003): superato durante il lavoro, vedi sopra.
- **Focus sui risultati al clic** (ricerca, oc:8952): con una source sul server VoiceOver leggeva la pagina di prima,
  «occupata»; ora il focus aspetta il disegno.
- **`accent-color` per il colore dello slider**: in Safari il cursore restava bianco su bianco (sotto 3:1); ora binario e
  cursore li disegna il tema.
