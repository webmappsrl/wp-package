> Ticket: oc:9128
> Overview approvata il 2026-12-11 · impronta `3ff0723087ea6bda889d973ead72b580615972eb`

# Notes — Il sito WordPress legge i dati dello shard con If-Modified-Since, come le app, senza timer

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano, task per task

### Task 3: overlay a richiesta
I validatori degli overlay stanno in un'option piccola nuova, `wmwp_app_overlay_state_v1` (`WMWP_APP_OVERLAY_STATE_OPTION`:
`etag`, `last_modified` e impronta di `MAP.layers` per indirizzo). Con il piano ogni pagina avrebbe letto la copia con
le geometrie (circa 1 MB, 24 ms in locale) solo per avere i validatori, contro la regola del test degli overlay «i
filtri non leggono le geometrie». Con tutti 304 o errori la pagina non legge né scrive le geometrie; la prima volta dopo
l'aggiornamento i validatori si prendono dalla copia con le geometrie e si scrivono nell'option piccola. L'option si
cancella alla disinstallazione (Task 7).

### Task 5: dettaglio a ogni visita
- La memoria della richiesta tiene al più 8 dettagli (`WMWP_DETAIL_MEMO_MAX`), il più vecchio esce: il giro delle
  letture dell'indice legge fino a 100 tracce (`WMWP_DETAIL_LEGACY_BATCH`) e tenerne tutte le geometrie in memoria
  peserebbe sul cron.
- La memoria tiene il verdetto della fonte (`ok`, `not_found`, `down` con la copia), in `wmwp_detail_read_source()`:
  così una lettura fresca dopo un ripiego dà 503 senza richiamare la fonte, e una lettura normale dopo una fresca
  fallita dà ancora la copia.
- Anche `tests/php/detail-route.php` è cambiato (una visita nuova, `wmwp_live_reset()`, dopo ogni cancellazione della
  copia): il test cambiava lo shard nello stesso processo contando sulla cache breve.

### Task 6: POI da AWS nel giro delle tracce
Senza `aws_api` `wmwp_detail_pois_url()` dà l'indirizzo di prima, `<origin>/api/v2/app/<app>/pois.geojson`, con la
stessa richiesta condizionale. [R4](overview.md#r4) non dice cosa fare in quel caso, e senza POI l'indice non si
ricostruirebbe più, tracce comprese (`detail-legacy.php` e `detail-route.php`, che girano senza `aws_api`, lo
mostravano). Il `config.json` invece resta solo su AWS, come nel Task 2.

### Task 7: disinstallazione, traduzioni, versione e documentazione
Il grep del piano non cercava «cron»: alla review-gate restavano commenti per cui `config.json`, overlay e path
della mappa delle aree li scarica o li prepara il cron. Corretti in `includes/map.php`, `includes/area-map.php`,
`includes/app-overlays.php` e `includes/area-pages.php`, e nei commenti di `tests/php/area-map-paths.php`,
`tests/php/area-map-render.php` e `tests/php/map-tiles.php`: solo commenti, il codice non cambia.

## Bug trovati

### `detail-render.php` fallisce già prima di questo lavoro
Il caso «ripiego: traccia, motivo del file e dell'API» aspetta nel log `file AWS: HTTP 404; API: HTTP 500`, ma con il
tema child di Forestas attivo `wmwp_track_json_version` vale `v1` e il log dice `file AWS v1/8990.json: HTTP 404; file
AWS tracks/8990.json: HTTP 404; API: HTTP 500`. Fallisce uguale sul commit di partenza; il test dipende dal tema attivo.
Non corretto: è fuori da questo lavoro.

### Dettagli fuori dai 3 secondi delle letture dalla pagina (review finale)
File su AWS e API dello shard dei dettagli usavano `wp_remote_get` con 5 secondi, senza la memoria degli host caduti:
con AWS giù e la versione `v1` del tema di Forestas una visita aspettava file v1, file senza versione e API (fino a 15
secondi) prima di servire la copia, e la pagina dopo di nuovo. Ora passano da `wmwp_live_get()` (3 secondi nelle
pagine, 5 nel cron e in WP-CLI): test `detail-aws.php`, sezione 7d.

### Overlay con un errore HTTP fisso: geometrie lette a ogni pagina (review finale)
Con la copia, solo il 304 o un errore di rete lasciavano la pagina senza leggere le geometrie: un geojson tolto dal
bucket (404) o un 5xx facevano leggere la copia con le geometrie (circa 1 MB) a ogni pagina; lo stesso con due overlay
allo stesso indirizzo. Ora ogni risposta diversa dal 200 lascia le aree di prima senza leggerle, e gli indirizzi
doppi contano una volta: test `app-overlays.php`, dopo «host giù».

### `detail-cache.php` usciva in rete e falliva quando il bucket del dev si bloccava (review-gate)
Con il tema child di Forestas attivo la ricostruzione dell'indice in WP-CLI leggeva i dettagli delle tracce per lo
storico (`wmwp_detail_legacy_can_read`), e quelle richieste andavano al bucket vero del dev. Con la memoria degli host
caduti un timeout segnava l'host giù per il resto del processo, e il `pois.geojson` delle sezioni dopo non partiva
più: su tre lanci uno passava e due no. Ora il test spegne quelle letture, che prova `detail-legacy.php`, e non fa
richieste reali: tre lanci su tre passano.

### `pois.geojson` con il tempo che restava all'host nella pagina (review interna)
Una ricostruzione dell'indice fatta da una pagina (dettaglio, o link per id dopo un POI nuovo) leggeva `pois.geojson`
con `wmwp_live_get()`: il timeout era il tempo che restava all'host dopo il file della traccia (0,4 secondi in una
prova del revisore), un timeout segnava l'host giù e faceva saltare il ripiego sull'API, e l'indice si scartava per 5
minuti. Il piano dava al giro delle tracce i suoi 10 secondi (`WMWP_DETAIL_LIST_TIMEOUT`). Ora passa da
`wmwp_conditional_get()`, fuori dalle regole delle letture dalla pagina: test `detail-cache.php`, sezione 1c.

### Icone: due richieste al set nella prima pagina senza copia (review interna)
Il set intero non segnava la chiave `icons` della richiesta: alla seconda icona della pagina partiva anche la richiesta
condizionale (1 MB più un 304), contro [R9](overview.md#r9). Ora il set intero vale anche come controllo della
richiesta: test `icons.php`, sezione 6b.

### Overlay mai letto che non risponde: geometrie lette a ogni pagina (review interna)
Un overlay che dal primo giro risponde con un errore non entrava nell'option dei validatori, e ogni pagina leggeva la
copia con le geometrie. Ora entra senza validatori, e dalla pagina dopo vale come gli altri errori: test
`app-overlays.php`, «overlay mai letto con 404».

### Lucchetto tolto per nome, copia dei POI rovinata, blocco di WordPress (review interna)
- Un lavoro di più di 60 secondi cancellava il lucchetto ripreso da un'altra richiesta: ora il valore porta un segno
  della richiesta e si cancella solo quello (`live.php`, sezione 5).
- Una copia dei POI non base64 dava un warning di `gzuncompress()`: ora vale come assente (`detail-cache.php`, 1d).
- `wmwp_live_get_many()` non guardava `WP_HTTP_BLOCK_EXTERNAL` e `WP_ACCESSIBLE_HOSTS` e non registrava gli hook dei
  redirect di `WP_Http::request()`: ora sì (`live.php`, sezione 6).
- Il segnale della copia dei dettagli (`X-WMWP-Stale`) stava fuori dallo stato della richiesta e `wmwp_live_reset()`
  non lo azzerava: ora sta in `$GLOBALS['wmwp_live']` (`detail-aws.php`, 7a).

### Test che dipendevano dal lucchetto del sito e sporcavano la copia dei POI (review interna)
`app-overlays.php` e `app-config.php` fallivano se una visita al sito locale teneva `wmwp_live_lock`; `detail-legacy.php`,
`search-pois.php` e `detail-route.php` lasciavano la copia dei POI con le risposte finte. Ora ogni pagina simulata
parte senza lucchetto e la copia si rimette com'era. Resta un caso: una visita che prende il lucchetto proprio durante
un caso del test lo fa ancora fallire.

### Fixture lanciata da sola e test che lasciavano option cambiate (dopo la review interna)
Un giro su tutti i file di `tests/php/` ha lanciato da sola `area-pages-fixture.php`, che non è un test: ha scritto
tracce, conteggi, `config.json`, overlay di prova e una pagina pubblicata senza rimetterli, e il sito locale mostrava
i numeri a 0. Ricostruito dallo shard del dev, pagina di prova nel cestino. Con una copia delle option prima e dopo
ogni test, `app-config.php` lasciava cambiati i validatori degli overlay, `data-refresh.php` e `detail-kind.php` la
copia di `pois.geojson`, i test con `history-sandbox.php` conteggi, esito e ora del giro delle tracce: ora li
salvano e li rimettono. Test del child e della configurazione: nessuna option cambiata.

## Decisioni

### 2026-12-11 — Il submodule `map/wm-package` resta al commit fissato dal plugin
- **Decide:** dev
- **Perché:** il checkout del submodule coincide con il commit fissato; il suo branch locale `main` è indietro rispetto
  a `origin/main`, ma il lavoro non tocca il submodule.
- **Scartato:** il pull del submodule, che avrebbe spostato il commit fissato senza motivo.

### 2026-12-11 — Il dettaglio dei POI si scarica a ogni visita
- **Decide:** dev
- **Perché:** `<origin>/api/ec/poi/<id>` non ha `ETag` né `Last-Modified` (`Cache-Control: no-cache, private`,
  misurato su dev e UAT), quindi un `304` non c'è; `pois.geojson`, da cui l'app prende il POI, non ha i campi del
  dettaglio del sito (`forestas.nearby_tracks`, `forestas.related_pois`, `forestas.directions`). Scaricare a ogni visita
  toglie il timer: costa 0,09–0,28 s e 10–42 KB per visita (misurato su dev e UAT) e una chiamata a Laravel.
- **Scartato:** la cache di 60 secondi di oggi, con la riga del pannello solo per i POI: è un timer.

### 2026-12-11 — La generazione dei controlli si cancella insieme all'evento del `config.json`
- **Decide:** agente
- **Perché:** `wmwp_data_legacy_cleanup()` gira su `init` e controlla solo l'elenco degli eventi, già in memoria;
  cercare anche l'option `wmwp_detail_check_generation`, che non è in autoload, costerebbe una query a ogni
  richiesta. I siti della 0.11.0 hanno sempre l'evento del `config.json`, quindi l'option si cancella con lui.
- **Scartato:** un controllo dell'option a ogni `init`.

### 2026-12-11 — Nelle pagine ogni host ha 3 secondi in tutto
- **Decide:** agente, dalla review finale
- **Perché:** il bucket del dev a tratti risponde in 2–3 secondi senza andare in timeout, e con sette file sullo stesso
  host (config, cinque overlay, icone) una pagina poteva sommare molti secondi; il rischio approvato prometteva «al
  più 3 secondi». Ogni richiesta ha il tempo che resta all'host, e finito quello gli altri file usano la copia. Solo
  nelle pagine: il cron legge fino a 100 dettagli di fila. Per host e non per pagina, perché l'API dello shard è il
  ripiego dei file su AWS. Test `live.php`, sezione 4b.
- **Scartato:** un tempo unico per la pagina, che con AWS giù non lascerebbe tempo all'API dello shard.

### 2026-12-11 — Gli overlay si chiedono tutti insieme, in parallelo
- **Decide:** dev, dopo la review finale
- **Perché:** con sette richieste in sequenza (config, cinque overlay, icone) la home costava circa 2 secondi in più a
  ogni visita con S3 che risponde. `wmwp_live_get_many()` manda i geojson insieme con
  `WpOrg\Requests\Requests::request_multiple()`, con gli argomenti e i filtri di `wp_remote_get()`
  (`http_request_args`, `pre_http_request`, `https_ssl_verify`, proxy, `http_api_curl`, `http_api_debug`,
  `http_response`): i test con le risposte finte passano da `pre_http_request` come prima, e `live.php` (sezione 4c)
  prova le richieste vere sui file di prova serviti dal sito. Con AWS giù gli overlay partono tutti e la pagina aspetta
  un timeout solo.
- **Scartato:** il controllo dopo l'invio della pagina (`fastcgi_finish_request`): l'immagine di WordPress è
  `php:8.3-apache`, con mod_php, e la funzione non esiste.

### 2026-12-11 — Il lucchetto resta prima della richiesta condizionale
- **Decide:** agente, dalla review interna
- **Perché:** con il lucchetto preso prima della richiesta, mentre una pagina rinnova un file grande le altre non
  chiamano nemmeno AWS e usano la copia. Costa un `INSERT IGNORE` e un `DELETE` per config e overlay in ogni pagina del
  front-end, anche con tutti 304.
- **Scartato:** prenderlo solo dopo un 200, che toglierebbe le due query ma farebbe scaricare lo stesso file a tutte le
  pagine che arrivano insieme dopo un cambio.

### 2026-12-11 — I test partono solo nel container locale
- **Decide:** dev, dopo la fixture lanciata da sola nel sito locale
- **Perché:** i test scrivono nelle option vere del sito, e i test del child e della configurazione di Forestas sono
  anche sui server, montati dal repo. Senza `WMWP_LOCAL_TESTS=1` ogni test esce con 1 prima di toccare qualcosa; la
  variabile la imposta solo l'ambiente locale (per Forestas `compose.local.yml` di wp-forestas). Il nome ha il
  prefisso del plugin perché wp-package è condiviso fra più siti. `area-pages-fixture.php` e `history-sandbox.php` si
  fermano anche se lanciati da soli: `wp eval-file` valuta il file con `eval`, e l'inclusione da un test si riconosce
  con `debug_backtrace()`.
- **Scartato:** controllare `wp_get_environment_type()`, che su dev, UAT e locale vale `production`.

## Follow-up

### 2026-12-11 — Quanto costano le letture dalla pagina, misurato in locale
In locale, con il plugin di questo branch e lo shard del dev (`curl` sul sito, tre visite di fila):

| Pagina | Letture dalla pagina spente (`wmwp_live_requests` a `false`) | Accese |
|---|---|---|
| Home | 0,65–0,75 s | 3,4–4,9 s |
| Dettaglio di un itinerario | 0,7–0,95 s | 1,0–3,3 s |

- La home fa in sequenza la richiesta condizionale del `config.json` e quelle dei 5 overlay, più le icone: ogni 304
  costa 0,25–0,3 s quando la connessione va (misurato da curl e da PHP nel container).
- Il bucket del dev (MinIO dietro il dominio dello shard) a tratti non apre la connessione: 16 richieste condizionali
  su 50 da PHP oltre 1 s o in timeout a 3 s, e 5 su 30 anche da curl sul Mac, fino a 8 s. Quando succede la pagina
  aspetta i 3 secondi di [R9](overview.md#r9), salta gli altri file dello stesso host e scrive una riga nel log
  (`WP Package: geojson degli overlay non raggiungibili …`).
- `wp cron event list` non ha più `wmwp_app_config_refresh`: la pulizia è partita al primo caricamento.
- Dopo le correzioni della review finale (3 secondi in tutto per host) la home resta a 3,2–5,5 s e il dettaglio a
  1,2–1,9 s: le richieste partono ancora una dopo l'altra, e il bucket del dev continua a non aprire alcune connessioni.
- Con gli overlay in parallelo i cinque geojson finiscono insieme, 0,31 s dopo il `config.json`, e la home scende a
  1,57 s quando il bucket risponde (config 0,3 s, overlay 0,3 s, icone 0,3 s). Quando una connessione del bucket del
  dev resta appesa la pagina aspetta il resto dei 3 secondi dell'host: home a 2,9–5,1 s su cinque prove.

### 2026-12-11 — Punti aperti della review finale
- **Config, overlay e icone sono ancora tre giri.** Con gli overlay in parallelo restano tre attese di circa 0,3 s
  (config, overlay, icone): un giro solo chiederebbe insieme anche config e icone, con gli indirizzi degli overlay presi
  dalla copia del config.
- **Un file che non si scarica in 3 secondi non si aggiorna.** Anche il 200 di un overlay grande (2,4 MB in 0,7 s
  misurati dal container locale) o del set delle icone ha i 3 secondi della pagina; senza cron e senza «Aggiorna ora»
  non c'è un modo per forzarlo con un timeout lungo (un comando WP-CLI, o un evento singolo dopo un 200 fallito).
- **Nel cron e in WP-CLI un host che non risponde vale per tutto il giro.** La memoria degli host è per richiesta, e
  un giro dell'indice o un comando WP-CLI è una richiesta sola: dopo un timeout i dettagli che seguono usano la copia
  fino alla fine del giro (visto in locale nel giro delle tracce: «host non raggiungibile in questa richiesta»). Da
  decidere se fuori dalle pagine l'host si richiama.

### 2026-12-11 — Dettaglio dei POI con una richiesta condizionale
Possibile miglioria, da mettere nel ticket dei validatori in `forestas`: il dettaglio dei POI torna a una copia salvata,
che si rinnova con una richiesta condizionale invece di scaricare l'API a ogni visita. Due strade, tutte e due in
`forestas` (la rotta `api/ec/poi/{id}` la serve `EcPoiDetailController::show`, registrato in
`app/Providers/AppServiceProvider.php`):
- `ETag` sulla rotta con il middleware `cache.headers` di Laravel (`etag`): risponde `304` quando il contenuto non
  cambia, ma lo shard costruisce comunque il JSON a ogni visita, e si risparmiano solo i byte;
- un file per POI su AWS, come `tracks/<id>.json`, riscritto quando cambiano il POI o i suoi percorsi vicini
  (`CalculateNearbyTracksChunkJob`): il `304` arriva dal file, senza passare da Laravel.
In attesa di una delle due, l'alternativa senza modifiche allo shard è la cache di 60 secondi di oggi, con la riga del
pannello solo per i POI.
