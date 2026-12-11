> Ticket: oc:9128
> Stato: chiusa il 2026-12-11 · approvata il 2026-12-11

# Il sito WordPress legge i dati dello shard con If-Modified-Since, come le app, senza timer

## Cosa cambia

Il plugin smette di rinnovare con eventi WP-Cron e cache a scadenza i file dello shard che hanno una copia su AWS
(`aws_api`), l'unica che risponde con `ETag` e `Last-Modified`: il `config.json` con i geojson degli overlay, le icone e
i dettagli delle tracce. Come fanno le app (`handleApiCache()` di `wm-core`), ogni volta che una pagina del front-end
ha bisogno di uno di quei file lo chiede con una richiesta condizionale e usa la copia salvata se la risposta è `304`.
Il dettaglio dei POI non ha un file su AWS né validatori: si scarica dall'API dello shard a ogni visita.

La lista delle tracce di Elasticsearch non ha validatori: la sua copia (indice degli indirizzi, griglie, conteggi,
ricerca dei POI) resta con il timer di oggi finché `wm-package` non le dà un `ETag`. I POI dello stesso giro si leggono
da AWS con una richiesta condizionale.

Il lavoro tocca anche il tema child di Forestas: [overview in wp-forestas](https://github.com/webmappsrl/wp-forestas/tree/develop/docs/features/9128-il-sito-wordpress-di-forestas-legge-i-dati-dello-shard-con-if-modified-since-come-le-app-senza-timer/overview.md).

## Perché

Allo scrum dell'11/12 il CTO ha deciso che il sito WordPress deve fare «la stessa cosa» della web app: chiedere il file
quando serve, con If-Modified-Since, invece di controllarlo con un timer. Nella call delle 10:45 dello stesso giorno, con
il dev della web app, si è deciso di farlo per ora dove basta modificare `wp-package` e `wp-forestas`; quello che ha
bisogno di una modifica nello shard (`forestas`, `wm-package`) resta com'è e va in un altro ticket.

## Punto di partenza

- `includes/data-refresh.php`, `wmwp_data_sources()`: quattro dati del plugin con il loro ritmo, regolabile dal pannello
  in Impostazioni → WP Package («Every …», «Next update», «Aggiorna ora»):
  - `tracks` («Tracks and points of interest»): evento WP-Cron `WMWP_DETAIL_CRON_HOOK`, ogni ora (minimo 15 minuti);
  - `config`: evento WP-Cron `WMWP_APP_CONFIG_CRON_HOOK`, ogni ora, seguito dai geojson degli overlay
    (`wmwp_app_overlays_refresh()`, `includes/app-overlays.php`);
  - `details`: controllo del dettaglio ogni minuto, più il JSON in transient per 6 ore (`WMWP_DETAIL_JSON_TTL`);
  - `icons`: transient di un giorno (`includes/icons.php`).
  Gli eventi sono ricorrenze `wmwp_every_<secondi>` pianificate su `init`.
- `includes/app-config.php`, `wmwp_app_config_url()`: il `config.json` si legge dalla rotta Laravel
  `<origin>/api/app/webmapp/<app>/config.json`. `wmwp_app_config_refresh()` manda già `If-None-Match` e
  `If-Modified-Since`, ma quella rotta risponde sempre `200` senza `ETag` né `Last-Modified`: il `304` non arriva mai.
- `includes/detail-index.php`, `wmwp_detail_fetch_items()`: a ogni giro scarica la lista intera delle tracce da
  Elasticsearch e `<origin>/api/v2/app/<app>/pois.geojson` (rotta Laravel), e da quel download scrive l'indice degli
  indirizzi, la copia per la ricerca dei POI e la copia delle tracce. Griglie (`includes/grid.php`) e conteggi
  (`includes/tracks-copy.php`, `wmwp_tracks_counts()`) leggono la copia.
- `includes/detail-render.php`, `wmwp_detail_load_again()`: quando un dettaglio non corrisponde all'indice, l'indice si
  ricostruisce già durante la visita, al massimo ogni 5 minuti (`WMWP_DETAIL_REBUILD_INTERVAL`).
- Validatori misurati l'11/12 dal WordPress di dev e di UAT: `config.json`, `pois.geojson`, `icons.json` e
  `tracks/<id>.json` sotto `aws_api` rispondono `304` a If-Modified-Since; la rotta Laravel del `config.json`, quella di
  `pois.geojson` e la lista di Elasticsearch no.

## Requisiti

- <a id="r1"></a>**R1** — Il `config.json` e i geojson degli overlay si leggono dalla copia su AWS (`aws_api`) con una
  richiesta condizionale (`If-None-Match` e `If-Modified-Since`) da ogni pagina che li usa: con `304` vale la copia
  salvata. Nessun evento WP-Cron per la configurazione.
  - Verifica: [app-config.php](../../../tests/php/app-config.php) › `la richiesta porta If-Modified-Since`
  - Verifica: [app-overlays.php](../../../tests/php/app-overlays.php) › `pagina: richiesta condizionale`
  - Verifica: [app-config.php](../../../tests/php/app-config.php) › `nessun evento WP-Cron per il config`
- <a id="r2"></a>**R2** — Le icone si leggono da `<aws_api>/json/icons.json` con una richiesta condizionale da ogni
  pagina che le usa. La copia salvata scade solo per liberare spazio: se è aggiornata lo decide la richiesta
  condizionale, e una copia scaduta si riscarica intera. La copia porta la versione del plugin (`WMWP_VERSION`): con
  una versione diversa conta come mancante, così un rilascio che cambia il calcolo degli SVG vale dalla prima pagina.
  - Verifica: [icons.php](../../../tests/php/icons.php) › `304 → SVG dalla copia`
  - Verifica: [icons.php](../../../tests/php/icons.php) › `altra versione → set riscaricato senza validatori`
- <a id="r3"></a>**R3** — Il dettaglio di una traccia (`<aws_api>/tracks/<id>.json`) si chiede con una richiesta
  condizionale a ogni visita della pagina di dettaglio, senza controllo a intervalli. La copia salvata resta un
  transient di 6 ore (`WMWP_DETAIL_JSON_TTL`), che non è caricato a ogni richiesta: la scadenza serve solo a liberare
  spazio, e una copia scaduta si riscarica intera.
  - Verifica: [detail-aws.php](../../../tests/php/detail-aws.php) › `con il 304 si riusa il JSON in cache`
- <a id="r4"></a>**R4** — Nel giro della copia delle tracce i POI si leggono da `<aws_api>/<app>/pois.geojson` con
  una richiesta condizionale: con `304` vale la copia salvata.
  - Verifica: [detail-cache.php](../../../tests/php/detail-cache.php) › `giro dopo: con il 304 i POI dalla copia`
- <a id="r5"></a>**R5** — La copia della lista delle tracce (indice degli indirizzi, griglie, conteggi, copia per la
  ricerca dei POI) resta con il suo evento WP-Cron e con lo scarto delle liste a metà, finché la lista di
  Elasticsearch non ha un `ETag`.
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `evento dei percorsi`
  - Verifica: [detail-cache.php](../../../tests/php/detail-cache.php) › `risposta parziale → indice vecchio`
- <a id="r6"></a>**R6** — Nel pannello «Aggiornamento dei dati dello shard» le righe `config`, `details` e `icons` non
  ci sono più; restano la riga delle tracce, come oggi, e i dati che un tema aggiunge con `wmwp_data_sources`.
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `config.json, icone e dettagli non hanno più una voce: li legge la pagina (oc:9128)`
- <a id="r7"></a>**R7** — Dopo l'aggiornamento del plugin l'evento WP-Cron del `config.json`
  (`WMWP_APP_CONFIG_CRON_HOOK`) non resta pianificato su nessun sito; restano l'evento delle tracce e le ricorrenze
  `wmwp_every_<secondi>`, che usano anche i temi.
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `pulizia della 0.11.0: evento del config.json e generazione dei dettagli tolti`
- <a id="r8"></a>**R8** — L'azione `wmwp_data_config_refreshed` parte ogni volta che arriva un `config.json` nuovo
  (risposta `200`): i temi che la ascoltano si rinnovano senza timer.
  - Verifica: [app-config.php](../../../tests/php/app-config.php) › `config cambiato: copia nuova e azione di rinnovo`
- <a id="r9"></a>**R9** — Le richieste condizionali partono solo nelle pagine del front-end, da `template_redirect` in
  poi, la prima volta che la pagina usa il file e una sola volta per richiesta; wp-admin, admin-ajax, REST, WP-Cron e
  WP-CLI leggono la copia salvata. Nella pagina il timeout è di 3 secondi: se la fonte non risponde, la pagina usa la
  copia salvata.
  - Verifica: [live.php](../../../tests/php/live.php) › `in WP-CLI le richieste dal vivo non partono`
  - Verifica: [live.php](../../../tests/php/live.php) › `timeout di 3 secondi`
  - Verifica: [app-overlays.php](../../../tests/php/app-overlays.php) › `fuori dalle pagine: nessuna richiesta`
- <a id="r10"></a>**R10** — Una sola richiesta alla volta fa la richiesta condizionale del `config.json` e il lavoro che
  segue un `200` (overlay, aree, [R8](#r8)); le altre intanto usano la copia salvata, senza aspettare.
  - Verifica: [live.php](../../../tests/php/live.php) › `con il lucchetto preso un secondo lavoro non parte`
- <a id="r11"></a>**R11** — Il dettaglio di un POI (`<origin>/api/ec/poi/<id>`, senza validatori) si scarica a ogni
  visita della pagina di dettaglio, senza cache a scadenza; se la fonte non risponde si serve la copia salvata, come
  oggi (`X-WMWP-Stale`), che scade come quella delle tracce ([R3](#r3)).
  - Verifica: [detail-aws.php](../../../tests/php/detail-aws.php) › `POI: una richiesta a ogni visita, senza validatori`
  - Verifica: [detail-aws.php](../../../tests/php/detail-aws.php) › `POI con la fonte giù → la copia, segnalata`

## Rischi

Superati quelli della challenge dell'11/12 su `wmwp_app_config()` in ogni richiesta PHP ([R9](#r9)), sul `config.json`
riscritto a ogni salvataggio ([R1](#r1), [R10](#r10)), sulla copia senza scadenza ([R3](#r3)) e sulle icone salvate già in
SVG ([R2](#r2)). Ancora aperti, in [notes.md](notes.md#follow-up):

- **Conteggi e faccette hanno bisogno di tutte le tracce**: la copia della lista resta con il suo timer ([R5](#r5))
  finché la lista di Elasticsearch non ha un `ETag`.
- **Il dettaglio dei POI non ha validatori**: si scarica a ogni visita ([R11](#r11)).

Ipotetici, ignorati: `aws_api` di produzione senza validatori; `config.json` assente su AWS per un'app nuova; una cache di
pagina davanti a WordPress in produzione; il ritorno alla 0.11.0, che scarta la copia del config con l'indirizzo AWS
finché non gira il suo WP-Cron.

## Out of scope

- Validatori (`ETag`/`Last-Modified` → `304`) sulle rotte senza file: enti e avvisi (`EnteController` e
  `NoticeController` di `forestas`, call dell'11/12 delle 10:45), la lista delle tracce di Elasticsearch
  (`ElasticsearchController` di `wm-package`) e il dettaglio dei POI (`EcPoiDetailController` di `forestas`). Con un
  `ETag` sulla lista la sua copia si rinnova con una richiesta condizionale invece che con il timer; per il dettaglio dei
  POI vedi [notes.md](notes.md#follow-up). Vanno in un altro ticket, che il dev apre a fine lavoro.
- Enti e avvisi del tema child: restano con il loro timer (vedi l'overview di `wp-forestas`).

## Moduli toccati

Toccati, in `wp-package`:
- `includes/live.php` (nuovo), `includes/app-config.php`, `includes/app-overlays.php`, `includes/icons.php`
- `includes/detail-render.php`, `includes/detail-index.php`, `includes/detail-route.php`, `includes/data-refresh.php`
- `includes/area-map.php`, `includes/area-pages.php`, `includes/map.php` (solo commenti)
- `index.php`, `uninstall-cleanup.php`, `languages/` (`.pot`, `.po`, `.mo`)
- `README.md`, `CHANGELOG.md`, `docs/knowledge/` (8969, 9005, 9076)
- `tests/php/`: 41 file, `live.php` nuovo; in tutti il blocco di `WMWP_LOCAL_TESTS`
