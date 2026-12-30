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
- **Ordine con un testo cercato** (oc:9262): prima il codice (`ref`), poi il nome; i gradini sono nel README. `rankByText()` di
  `search-logic.js` per la ricerca, `wmwp_grid_rank_by_text()` di `includes/grid.php` per le griglie;
  `tests/fixtures/rank-parity.json` prova entrambe.
- **Prima pagina dal server**: card riempite come `fill()` di `search.js` (`wmwp_grid_card_html()`, DOMDocument, link con
  `esc_url_raw()`), numero dei risultati e link alle pagine; il JS riceve il risultato in `config.initial`.
- **Tracce della griglia** (oc:9263): `wmwp_grid_config_tracks()` le sceglie dalla copia, con `track_ids` se il tema lo dà,
  altrimenti con `layer`. `wmwp_tracks_query()` le riceve già scelte (`$layer` null).
- **Indirizzo delle card** (oc:9263): `wmwp_grid_detail_paths()` legge gli indirizzi dall'indice dei dettagli una volta per
  griglia, e `wmwp_grid_track_card()` sceglie quello della lingua con `wmwp_detail_language_code()`, perché la griglia ha
  la lingua corta (`en`) e l'indice quella di WPML (`en-us`).
- **Slider**: faccetta `slider` da un filtro `type: slider` di `MAP.filters`; `L.lastStep()`, `L.sliderBounds()`
  (estremi aperti), `renderSlider()` in `search.js`. Il valore si applica dopo `SLIDER_SETTLE_MS` dal `change`; il testo
  dice «28 km+» e lo screen reader «nessun massimo» al cursore tutto a destra. Lo stile di binario e cursore lo dà il
  tema (Forestas: `style.css` del child, variabile `--wmwp-fill` scritta da `search.js`).
- **Vista mappa** (oc:9211): `source-grid-tracks.js` registra `map` se il server gli dà `tracks_url`, cioè se il tema ha
  acceso `map` in `wmwp_grid_config`. `search.js` disegna la mappa solo con gli `ids` di tutti i risultati: li dà la rotta
  con `map=1`, chiesta quando `query.map` è vero (vista aperta). `config.initial` è una pagina dell'elenco senza `ids`:
  con `?view=map` non si usa. La mappa è `wmWpTrackMap.source()`, la stessa di `source-tracks.js`.
- **Mappa dei punti di interesse** (oc:9211): la accende `map` nella source `pois`, una volta sola per la ricerca e la
  griglia. `source-pois.js` chiede la rotta con `map=1` e tiene in memoria l'ultima risposta, non le ultime sei
  come i percorsi: contiene tutti i punti. I punti vicini li raggruppa `clusterLayer()` di `map/src/index.js`.
- **Focus dopo il cambio di pagina**: sui risultati quando sono disegnati e `aria-busy` è già `false` (due frame dopo),
  nella griglia e nella ricerca.

## Perché così

- **L'ordine lo fa il plugin e non Elastic** (oc:9262): l'API dello shard restituisce i percorsi per nome e decide solo quali
  si trovano. Un ordine per attinenza nell'API varrebbe anche per l'app, ma il plugin dovrebbe smettere di riordinare.
- **La stessa regola in JavaScript e in PHP** (oc:9262): la ricerca ordina nel browser, le griglie sul server. Unirle vuol
  dire portare sul server anche la ricerca, con filtri, mappa e scarico.
- **Un numero incompleto non è un codice** (oc:9262): con «10» G-100 non sale, contano solo i nomi come prima.
- **Tutto il testo nel nome viene prima del numero fra altre parole** (oc:9262): «tappa 10» mostra per prime le tappe 10, non un
  percorso con il numero 10.
- **Copia sul server** (oc:9003, challenge del 25/11): l'indice nel browser costa 2,7 MB a ogni visita e lascia la pagina
  vuota con lo shard giù e per i crawler; la copia eredita lo scarto delle liste a metà dell'indice dei dettagli.
- **`track_ids` e non un parametro della rotta** (oc:9263): la rotta è pubblica, e un elenco scritto nell'indirizzo farebbe
  scegliere le tracce a chiunque. Il plugin non sa perché quelle tracce stanno insieme: lo sa il tema.
- **Elenco vuoto = zero** (oc:9263): come `layer` 0, una configurazione sbagliata non deve mostrare tutte le tracce.
- **Filter dopo la ricerca e non prima** (oc:9263): il testo lo cerca l'API dello shard, che non dice in quale campo l'ha
  trovato. Il tema può solo togliere, guardando i dati delle tracce della griglia.
- **Indirizzo diretto nelle griglie, per id nella ricerca** (oc:9263): la griglia nasce sul server, che ha l'indice dei
  dettagli; la ricerca legge l'API dal browser e conosce solo l'id. Le griglie usavano l'indirizzo per id perché
  prendevano le chiavi della source della ricerca: ogni clic costava un redirect.
- **La griglia non ricostruisce l'indice** (oc:9263): `wmwp_detail_url()` lo fa se è scaduto, e con lo shard giù una visita
  aspetterebbe anche 10 secondi. Nella finestra fra due tentativi rileggerebbe l'ultimo indice per ogni card: 2 secondi per
  776 percorsi (misura del 2026-12-30).
- **Modalità griglia invece di un'interfaccia nuova**: faccette, filtri attivi, annunci, focus e pannello dei filtri sul
  telefono sono quelli della ricerca, già provati per l'accessibilità (oc:9000, oc:9018).
- **`tracks_url` e non `download_url`** (oc:9211): `download_url` in una source vuol dire anche selezione e scarico, che
  nelle griglie non ci sono; un nome diverso evita di accenderli per sbaglio.
- **Mappa spenta di base** (oc:9211): un sito che aggiorna il plugin non si ritrova un selettore che non ha chiesto; la
  accende il tema griglia per griglia.
- **Tutti i percorsi solo dalla rotta** (oc:9211): se li desse anche lo shortcode, un `?map=1` nell'indirizzo della pagina
  metterebbe centinaia di card nell'HTML.
- **Limiti noti della vista mappa** (oc:9211): i tracciati arrivano dallo shard a gruppi di 10 e non compressi. Misurato
  con i dati di UAT il 2026-12-23: 616 sentieri fanno 62 richieste, 13,6 MB e circa 9 secondi, con le linee disegnate
  mentre arrivano. I totali possono differire da quelli della ricerca fino al rinnovo della copia, perché la ricerca
  legge lo shard dal vivo.
- **Raggruppamento nel plugin e non in wm-package** (oc:9211): il componente `FeatureCollectionMap` non raggruppa i punti e
  si usa com'è. Il layer è a parte e riceve solo i punti con `cluster: true`, così le altre mappe restano identiche. La
  distanza, 60 pixel, è quella delle app (`map-core`).
- **Card una sotto l'altra e non a ventaglio** (oc:9211): le app aprono a ventaglio i punti che stanno nello stesso posto;
  qui il clic mostra le loro card, che si leggono anche da telefono.
- **Inquadratura sul riquadro dell'app** (oc:9211): un punto dello shard ha latitudine e longitudine scambiate, cade in
  Etiopia e da solo portava la mappa a mostrare mezza Africa. La nota dice quanti punti restano fuori dalla vista.
- **Estremi aperti** (Rubens, 25/11): un cursore lasciato al suo estremo non toglie risultati.

## Come ci siamo arrivati

- **`grid.js` come interfaccia a sé** (piano di oc:9003): superato durante il lavoro, vedi sopra.
- **Focus sui risultati al clic** (ricerca, oc:8952): con una source sul server VoiceOver leggeva la pagina di prima,
  «occupata»; ora il focus aspetta il disegno.
- **`accent-color` per il colore dello slider**: in Safari il cursore restava bianco su bianco (sotto 3:1); ora binario e
  cursore li disegna il tema.
