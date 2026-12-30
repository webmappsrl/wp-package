# WP Package

Plugin WordPress di Webmapp per la **ricerca unica del sito**: i percorsi arrivano dall'API Elasticsearch dello
shard, le altre source le aggiunge il tema. Un solo plugin per tutti gli shard: quello che cambia da un sito
all'altro (nomi dei parametri, filtri, testi, aspetto) lo decide il tema con i filter hook e i template.

Nasce come fork di [wp-geohub](https://github.com/webmappsrl/wp-geohub), ramo `osm2cai` (`8255db5`), da cui
tiene solo la scelta dello shard e la logica generica della ricerca (oc:8952). Sincronizzazione, tipi di post
`track`/`poi`, shortcode di dettaglio (`single_track`, `single_poi`, `grid_poi`), la mappa di wp-geohub e gli stili
sono rimasti fuori: si recuperano da quel repo. La mappa di questo plugin è un'altra: il componente
`FeatureCollectionMap` di wm-package («Mappa», sotto).

> **Versione 0.x.** Fino alla 1.0 l'interfaccia pubblica può cambiare fra una versione e l'altra
> ([Semantic Versioning](https://semver.org/lang/it/), punto 4).

## Installazione

1. Il plugin sta in `wp-content/plugins/wp-package` (il nome della cartella non è scritto nel codice).
2. Si attiva dal pannello o con `wp plugin activate wp-package`.
3. In **Impostazioni → WP Package** si scelgono lo shard (elenco letto da `environment.ts` di
   [wm-types](https://github.com/webmappsrl/wm-types)) e l'app id. L'URL dell'API Elasticsearch si calcola da
   lì, per esempio `forestasdev` e app 1 danno `https://forestas.dev.maphub.it/api/v2/elasticsearch`.

Le opzioni sono `wmwp_shard` e `wmwp_app_id`: un'installazione automatica può scriverle con WP-CLI.

## Aggiornamento dei dati dello shard

In **Impostazioni → WP Package**, sezione «Aggiornamento dei dati dello shard» (oc:9076, `includes/data-refresh.php`),
ogni dato che il sito copia dallo shard con un evento WP-Cron ha l'ultima copia buona, il prossimo giro, «ogni quanto»
e «Aggiorna ora»:

| Dato | Cosa riguarda | Predefinito | Intervalli |
|---|---|---|---|
| `tracks` | elenchi, ricerca, indirizzi dei dettagli, conteggi della home (indice, copia delle tracce, copia dei POI) | 1 ora | da 1 minuto a 24 ore |

- Gli intervalli scelti stanno nell'option `wmwp_data_intervals`; i dati con un evento li pianifica il plugin su
  `init` con le ricorrenze `wmwp_every_<secondi>`, lasciando gli eventi singoli dello stesso hook. Un tema aggiunge le
  sue righe con il filtro `wmwp_data_sources`.
- «Aggiorna ora» gira un dato alla volta (`busy` se ce n'è già uno) e dice l'esito: per `tracks` una lista a metà si
  scarta sempre e non conta fra gli scarti, l'attesa di 5 minuti fra due ricostruzioni non vale.
- WP-Cron gira solo con le visite: con poco traffico l'intervallo è un minimo. Il pulsante copia quello che lo shard ha
  già pubblicato: file e indice li scrivono le code dello shard dopo il salvataggio in Nova.
- **Tornare a una versione di prima del plugin** dopo aver cambiato un intervallo lascia l'evento delle tracce con
  quell'intervallo: `wp cron event delete wmwp_detail_refresh_index`, e la versione di prima lo ripianifica ogni ora,
  insieme a quello del `config.json`.

**Letture dalla pagina, senza timer** (oc:9128, `includes/live.php`). `config.json`, geojson degli overlay e set delle
icone non hanno una riga nel pannello: li controlla la prima pagina del front-end che li usa, una volta per richiesta,
con la richiesta condizionale (`If-None-Match` con l'ETag, `If-Modified-Since` con la data), come le app. Con il 304
resta la copia, senza scritture nel database; con il 200 la copia si rinnova. Ogni richiesta aspetta al più 3 secondi,
e un host che non ha risposto non si richiama nella stessa pagina: con AWS giù una pagina aspetta al più 3 secondi e
mostra la copia. Nella pagina ogni host ha 3 secondi in tutto: una richiesta ha il tempo che gli resta, e finito quello
gli altri file usano la copia, così un host lento non somma i suoi tempi. Le letture valgono solo nelle pagine del front-end (dopo `template_redirect`; non in admin, AJAX,
cron, REST e WP-CLI; il filtro `wmwp_live_requests` lo cambia) e una pagina alla volta rinnova la copia (lucchetto
nell'option `wmwp_live_lock`, che dopo 60 secondi si considera abbandonato; chi l'ha preso lo toglie solo se è ancora
suo).

- **`config.json`**: `<awsApi>/<app>/config.json`. Quando è nuovo, nella stessa richiesta si controllano gli overlay e
  il plugin lancia l'azione `wmwp_data_config_refreshed`: un tema che rinnova dati legati alla configurazione si
  aggancia solo a quella. Con la cache delle pagine accesa, se il controllo ne vede uno nuovo lo rinnova anche una pagina che non lo
  mostra (`wmwp_app_config_follow()`, oc:9252). La copia della 0.11.0, presa dall'API dello shard, vale finché non arriva quella da AWS.
- **Overlay**: i geojson indicati nel `config.json`, chiesti tutti insieme in parallelo (`wmwp_live_get_many()`, con
  gli argomenti, i filtri e il blocco di `WP_HTTP_BLOCK_EXTERNAL` di `wp_remote_get()`): la pagina aspetta il più
  lento, non la somma. I validatori stanno in
  un'option piccola
  (`wmwp_app_overlay_state_v1`), così con tutti 304 la pagina non legge le geometrie; lo stesso con un errore (rete,
  404 di un file tolto dal bucket, 5xx), che lascia le aree di prima e una riga nel log. Un overlay mai letto che non
  risponde entra nell'option senza validatori, così dalla pagina dopo non fa leggere le geometrie. Due overlay con lo
  stesso indirizzo sono un file solo.
- **Icone**: vedi «Icone del set dello shard».
- **Dettagli** di tracce e POI: a ogni visita, vedi «Pagine di dettaglio».
- **POI del giro delle tracce**: `<awsApi>/<app>/pois.geojson`, con la richiesta condizionale e la copia compressa
  nell'option `wmwp_detail_pois_copy_v1` (senza `awsApi`, l'API dello shard come prima). Ha il timeout del giro delle
  tracce (10 secondi) anche quando l'indice lo ricostruisce una pagina: non usa i 3 secondi dell'host nella pagina e un
  suo errore non fa contare l'host come caduto (`wmwp_conditional_get()`).
- Al primo caricamento della 0.12.0 l'evento `wmwp_app_config_refresh` della 0.11.0 si toglie da solo, con le option
  `wmwp_app_config_failed_at` e `wmwp_detail_check_generation`.

Come lo scarto delle liste a metà si comporta con i giri brevi e perché config, overlay, icone e dettagli non hanno più
una riga:
[docs/knowledge/9076-aggiornamento-dei-dati-dello-shard.md](docs/knowledge/9076-aggiornamento-dei-dati-dello-shard.md).

## Cache delle pagine

La prima visita calcola la pagina e la salva in un file; le successive ricevono il file, senza avviare WordPress (oc:9252). Quando
qualcosa cambia nel sito o nello shard la pagina si ricalcola da sola. Nasce spenta: si accende in **Impostazioni → WP Package**,
riquadro «Cache delle pagine», solo per chi ha `manage_options`.

**Cosa serve.** `define( 'WP_CACHE', true );` in `wp-config.php`, prima della riga che carica `wp-settings.php`; le estensioni PHP
`curl` e `zlib`; `wp-content` scrivibile. Non funziona con una rete di siti, con una object cache persistente o se un altro plugin
usa già `wp-content/advanced-cache.php`: il pannello dice quale delle cose manca. Se uno di questi impedimenti arriva a cache accesa,
la prima pagina calcolata da WordPress toglie le copie.

**File.** Accesa, ci sono `wp-content/advanced-cache.php` e la cartella `wp-content/cache/wp-package-pages` (costante
`WMWP_PAGE_CACHE_DIR` per cambiarla). Il plugin vi mette un `.htaccess` che la chiude al web; con un server che non legge i
`.htaccess` va chiusa a mano. Spegnendo la cache o disattivando il plugin spariscono tutti e due. Se il plugin viene tolto o
riportato a una versione senza cache, `advanced-cache.php` rimasto lì non fa niente. Se WordPress non carica il plugin anche se i suoi
file ci sono (disattivato durante un aggiornamento o dal database), la prima pagina calcolata toglie la cache. Un errore nel codice
della cache, o un suo file che manca, finisce nel log e il sito continua senza cache; fa eccezione `page-cache-api.php`, che è parte del
plugin.

**Dopo un rilascio.** PHP deve controllare la data dei file (`opcache.validate_timestamps`, acceso di base). Se è spento, dopo ogni
rilascio si riavvia PHP e poi si svuota la cache.

**Quando una copia non vale più.**

- WordPress scrive nel database qualcosa da cui nascono le pagine: contenuti, termini, menu, traduzioni, impostazioni lette da una
  pagina o caricate a ogni visita. Lo vede il filtro `query`, quindi vale da qualunque codice arrivi la modifica. Tutte le copie
  si rifanno alla visita dopo. Non contano gli accessi, i dati temporanei, i salvataggi automatici, le revisioni e le bozze vuote (nemmeno
  quando WordPress le cancella) e una bozza che resta bozza (se ha già un indirizzo contano quello e il titolo, che possono stare nelle
  pagine figlie e nei menu). Il primo salvataggio di una bozza nuova conta una volta, se WordPress le assegna una categoria.
- Qualcuno scrive nel database senza passare da WordPress (client MySQL, dump): entro un minuto.
- Cambia un dato dello shard usato da quella pagina: entro un minuto, con una richiesta condizionale. Se lo shard non risponde la
  copia resta, fino alla sua durata massima; una visita al minuto aspetta al massimo 2 secondi, le altre usano la copia. Dopo, la
  pagina si ricalcola con i dati che il sito ha già, come farebbe senza cache: una scheda esce finché dura la copia dei suoi dati (da 1 a
  6 ore dall'ultima lettura riuscita), poi dà 503. Con uno shard lento, e tante pagine diverse chieste insieme, un controllo può
  slittare alla visita dopo.
- Cambia un file del tema, di questo plugin o delle traduzioni: entro un minuto. Conta la data del file, non il numero di versione.
  Degli altri plugin si guardano solo i file `.php` nella loro cartella principale, che un aggiornamento riscrive sempre: dopo aver
  copiato a mano un file più interno si svuota la cache.
- È passata la durata massima da quando è stata calcolata, anche se niente è cambiato: se un controllo non vedesse una modifica, la
  pagina vecchia non durerebbe di più. Si sceglie nel riquadro, «Durata massima»: 1 ora (di base), 8 ore o 24 ore. Vale da subito, anche
  per le copie già fatte, e cambiarla non svuota la cache. Dal server:
  `wp option update wmwp_page_cache_max_age 28800` (in secondi; un valore diverso dai tre vale 1 ora).
- Passa la mezzanotte del sito, o scade un dato temporaneo di cui il plugin non conosce la fonte.

**Mentre una pagina si ricalcola.** La prima visita dopo una modifica la calcola; chi arriva nel frattempo riceve subito la copia di
prima, per 10 secondi al massimo dall'inizio del calcolo, poi aspetta quella nuova. Tutti aspettano, e la copia di prima non la vede
nessuno, quando WordPress cancella un contenuto, lo toglie dal sito o gli mette una password, dopo «Svuota la cache» o l'accensione, se
sono cambiati i file del sito o il giorno. Un contenuto tolto dallo shard, o scrivendo nel database da fuori, si può vedere ancora finché
dura il primo calcolo.

**Pagine pronte in anticipo.** Poche pagine, di base la sola home, il plugin le ricalcola da sé senza aspettare una visita: qualche
secondo dopo uno svuotamento, non più di una volta al minuto, e comunque ogni 5 minuti, quindi anche dopo la mezzanotte. Le dichiara il
tema con `prepare`, 10 al massimo. Vanno una alla volta, con una pausa; se una ci mette più di 5 secondi si lascia stare fino al giro
dopo. Le fa WP-Cron, che parte con le visite: su un sito che nessuno apre non si prepara niente. Non si preparano nemmeno se WP-Cron
parte da WP-CLI, o da un indirizzo con host o protocollo diversi da quelli del sito: le copie non servirebbero a chi visita.

**Chi ha già la pagina non la riscarica.** Le copie hanno un `ETag`, l'impronta del loro contenuto, e `Cache-Control: no-cache`, se la
pagina non dice altro: il browser tiene la pagina ma a ogni apertura chiede se è cambiata, e se non lo è riceve un 304 senza contenuto.

**Cosa risponde.** Ogni pagina ha un'intestazione che dice com'è andata.

| `X-WMWP-Cache` | Significato |
|---|---|
| `hit` | arriva dalla copia |
| `stale` | arriva dalla copia di prima, mentre un'altra visita calcola quella nuova |
| `miss` | calcolata adesso; `X-WMWP-Cache-Saved` vale `yes`, o `no` con il motivo |
| `bypass; logged-in` | chi la chiede è collegato, ha scritto un commento o ha la password di un contenuto |
| `bypass; parameter` | nell'indirizzo c'è un parametro che nessuno ha dichiarato |
| `bypass; method`, `host`, `path`, `not-a-page`, `head`, `lock` | invio di un modulo, altro host, indirizzo strano, file o servizio di WordPress, richiesta `HEAD` senza copia, cartella non scrivibile |
| `bypass; check-failed` | una cartella del sito o il database non si leggono (il log di PHP dice perché, per il database): le copie non si usano finché dura, e si riprova ogni 5 secondi (ogni minuto se il controllo stesso è lento) |

| `X-WMWP-Cache-Saved: no; …` | Perché la pagina non si salva |
|---|---|
| `missing-data` | lo shard non ha dato un dato e il sito non ne ha una copia |
| `password` | il contenuto è protetto da una password |
| `stale-copy` | scheda di una traccia o di un POI fatta con la copia vecchia |
| `shard-write` | la pagina scrive nello shard |
| `cookie`, `no-store`, `status-<n>` | la risposta mette un cookie, chiede di non essere conservata (`Cache-Control` o la costante `DONOTCACHEPAGE`), o non è un 200 |
| `nonce`, `visitor-address`, `logged-in` | nell'HTML c'è un nonce o l'indirizzo di rete di chi visita, o la pagina è di chi è collegato |
| `incomplete`, `too-short` | la pagina si è interrotta prima della fine |
| `credentials` | la pagina chiede un dato con una chiave (`Authorization`): il controllo non potrebbe chiederlo |
| `source-changed` | un dato dello shard è cambiato mentre la pagina si calcolava |
| `new-code` | i file del sito sono cambiati da pochi secondi: PHP può usare ancora quelli di prima |
| `option-changed` | un'impostazione è cambiata mentre la pagina la leggeva per la prima volta |
| `check-failed`, `disk`, `off` | un controllo o la scrittura non riescono per un problema del server, o la cache è stata spenta nel frattempo |

**Con cosa si calcola una pagina.** Con ciò che è uguale per tutti: l'indirizzo ripulito, nessun cookie, un solo user agent. Quindi in
una pagina salvata `wp_is_mobile()` è sempre falso: un tema che dà ai telefoni un HTML diverso non può usarla, mentre CSS e JavaScript
funzionano come sempre. Restano l'indirizzo di chi visita (`REMOTE_ADDR`, `X-Forwarded-For`, `X-Real-IP`, `CF-Connecting-IP`), per i
plugin che limitano le visite; se finisce nell'HTML la pagina non si salva. I parametri delle campagne (`utm_…`, `fbclid`…) non
arrivano alla pagina, ma un redirect del sito li porta con sé.

**Vedere il sito come un visitatore.** Chi è collegato non riceve mai le copie: per controllare si usa una finestra in incognito.

**Fermarla quando il pannello non si apre.** `wp wmwp page-cache off`, oppure un file vuoto `off` in
`wp-content/cache/wp-package-pages`: vale dalla richiesta dopo, e toglierlo la fa ripartire. Prima di tornare a una versione del plugin
senza cache conviene spegnerla.

**Spazio.** Al massimo 1 GB, poi si tolgono le copie più vecchie; la pulizia gira ogni 5 minuti con WP-Cron e toglie anche le copie
superate da più di un giro. Le pagine pronte fanno
partire WP-Cron almeno una volta al minuto, quindi i lavori programmati non si fermano.

**Quanto si svuota.** Il riquadro dice quante volte la cache si è svuotata nell'ultima ora e per quali motivi, e con «Mostra le ultime
volte» elenca le ultime 20. Se il numero cresce mentre nessuno lavora, il motivo più frequente è il nome dell'impostazione o della
tabella che un plugin scrive di continuo: se le pagine non la leggono, si esclude con `ignored_options`. Se ne ricordano 100: con «100+»
potevano essere di più. `wp wmwp page-cache status` ha lo stesso numero in `clears_hour`. Una modifica trovata dal controllo del database
o dei file, cioè fatta da fuori WordPress, fa rifare le pagine senza essere uno svuotamento: il riquadro ne dà la data a parte, «Ultima
modifica trovata».

**Quante visite arrivano dalla copia.** Il plugin non le conta, perché costerebbe una scrittura a ogni visita: lo può fare il server web.
Con Apache basta aggiungere al formato del registro `cache=\"%{X-WMWP-Cache}o\" saved=\"%{X-WMWP-Cache-Saved}o\" ms=%{ms}T`. Le
richieste che il plugin fa a sé stesso hanno come user agent `WP Package page cache` e vanno tolte dal conto.

**Limiti.** Si controllano contenuti, termini, menu, impostazioni e nomi degli autori. Il testo di un commento corretto dopo la
pubblicazione e la biografia di un autore restano quelli di prima fino alla modifica successiva di un contenuto, o alla durata massima
della copia. Un plugin che scrive nei contenuti a ogni visita, come un contatore, fa ricalcolare le pagine di continuo: in quel caso la
cache non conviene. La cache aiuta solo le pagine che hanno già una copia: tante pagine diverse e senza copia, chieste nello stesso
momento, si calcolano tutte. Con `DISABLE_WP_CRON` serve un cron del server che lanci `wp-cron.php`: senza, lo spazio massimo non si controlla.

Perché è fatta così, e cosa va dichiarato quando il sito tiene una sua copia di un dato:
[docs/knowledge/9252-cache-delle-pagine.md](docs/knowledge/9252-cache-delle-pagine.md).

### Cosa dichiara il tema

Il plugin conosce i parametri della ricerca e i filtri delle sue source. Il resto lo aggiunge il tema con il filtro
**`wmwp_page_cache_config`** (`$config`). Con un parametro che nessuno dichiara la pagina si calcola sempre: funziona, ma senza cache.

| Chiave | Valore |
|---|---|
| `list` | parametri con un elenco di valori separati da virgole: l'ordine non conta |
| `text` | parametri con un testo o un intervallo: valgono come sono scritti |
| `ignore` | parametri che il sito non legge più: la pagina è la stessa di quella senza |
| `ignore_on` | parametri che solo alcune pagine non leggono più: nome del parametro => elenco dei percorsi con cui cominciano (`'tag' => [ '/news/' ]`); la home non si può indicare |
| `ignored_options` | impostazioni di servizio che cambiano di continuo senza cambiare le pagine; ci sono già le date e gli esiti dei giri di aggiornamento del plugin |
| `tracked_transients` | dati temporanei di cui il tema dichiara la fonte: la loro scadenza non conta |
| `known_transients` | dati temporanei usati da tutte le pagine: svuotano solo se riscritti con un altro valore, e la prima volta dopo l'accensione |
| `strip` | espressioni regolari delle righe da togliere dalla copia, perché valgono per una visita sola |
| `hosts`, `shard_hosts`, `code_paths`, `cookies` | host del sito e dello shard, cartelle dei file da controllare, nomi dei cookie di accesso |
| `prepare` | percorsi delle pagine da tenere pronte, scritti come nei link del sito, con la barra finale (`'/news/'`): un redirect non si salva; 10 al massimo, c'è già la home |
| `max_bytes`, `check` | spazio massimo e secondi fra due controlli (60) |

Funzioni per un tema che legge lo shard da sé:

- `wmwp_page_cache_facet_params( $facets )`: parametri di un elenco di faccette, `{ list, text }` (i cursori sono testi).
- `wmwp_page_cache_source( $url, $data, $etag = '' )`: la pagina nasce da questo dato. Le richieste allo shard fatte con le funzioni
  di WordPress si dichiarano da sole: serve quando il dato viene da una copia del tema.
- `wmwp_page_cache_unread( $url, $etag )`: lo shard non ha dato questo dato. Con l'ETag della copia usata al suo posto la pagina si
  salva e si ricalcola appena il dato è diverso; senza copia non si salva.
- `wmwp_page_cache_skip( $why )`: la pagina non si salva, per esempio perché manca un dato.
- `wmwp_page_cache_depends_on_option( $name )`: la pagina dipende da un'impostazione che non legge. Serve quando il tema legge un
  riassunto che sta fra le `ignored_options`: i conteggi delle tracce, per esempio, seguono la copia delle tracce.
- `wmwp_page_cache_source_state( $url )`: ultima impronta vista dal controllo, da confrontare con
  `wmwp_page_cache_data_print( $data )` per rileggere una copia che non è più attuale.
- `wmwp_page_cache_is_outdated( $url )`: la pagina usa una copia di quel dato più vecchia di quella vista dal controllo. Chi tiene la
  copia la rinnova, altrimenti la pagina si ricalcola a ogni visita.
- `wmwp_page_cache_is_computing()`: vero mentre si calcola una pagina da salvare.

Stanno in `includes/page-cache-api.php`, quindi ci sono anche a cache spenta o rotta: in quel caso le dichiarazioni non fanno niente.

## Ricerca

Lo shortcode `[wmwp_search]` stampa lo scheletro della pagina (campo, tab, colonna dei filtri, `<noscript>` con
la ricerca di WordPress) e i template di card e righe; risultati e filtri li disegna `assets/js/search.js`.
Lo stato della ricerca sta nell'indirizzo (testo, tab, pagina, filtri), quindi ogni ricerca si può
condividere.

La source dei percorsi (`tracks`) chiede all'API Elasticsearch solo il testo: la risposta contiene tutti i
percorsi trovati, e filtri, conteggi e pagine si calcolano nel browser (`assets/js/search-logic.js`). Un clic su
un filtro non scarica niente. Funziona finché l'API restituisce tutti i risultati in una risposta: se un giorno
la pagina, i conteggi devono tornare all'API. Senza testo cercato i percorsi sono in ordine alfabetico sul nome
italiano senza spazi ai lati, con il confronto dello shard (`rankByText`). Con un testo l'ordine è (oc:9262): il codice
cercato, intero o solo il numero («G-100», «100»); lo stesso codice con una lettera in più (G-100A); tutto il testo nel
nome; il codice scritto fra altre parole («sentiero 100»); tutte le parole nel nome; gli altri. Il codice è il campo `ref`.

La source dei punti di interesse (`pois`, oc:9000) non scarica niente nel browser: chiede alla rotta REST
`GET wmwp/v1/pois` del plugin (`includes/search-pois.php`, `assets/js/source-pois.js`), che cerca in una copia ridotta
di `pois.geojson` e calcola pagine e faccette sul server (il file pesa 6 MB). Parametri: `q`, `page`,
`per_page` (al massimo 48), `lang`, `poi_type[]`, `filter[<chiave>][]`, `map` («Mappa dei punti di interesse», sotto). Risposta: `total`, `items` (nel formato delle
card, vedi «JavaScript») e `facets` (la faccetta `poi-type`, i cui valori portano `lang`, poi quelle dei luoghi).
Faccette dei luoghi: il tema le aggiunge alla source dopo quella dei tipi, con `type` `list`, `field`
`taxonomyWheres` e le chiavi `include`, `include_pattern`, `exclude`, `exclude_pattern` delle faccette dei percorsi
(per dividere i luoghi in area, provincia, comune…); la rotta le legge dalla source e le riceve come
`filter[<chiave>][]`. Ogni faccetta conta senza il proprio filtro e con gli altri (OR dentro un filtro, AND fra i
filtri), come `computeFacets()` per i percorsi. La ricerca cerca nella lingua della
pagina con ripiego sull'italiano; un tipo scelto resta nella faccetta anche con 0 risultati. La copia sta
nell'opzione `wmwp_poi_search_copy` (senza autoload) e si scrive con la ricostruzione dell'indice dei dettagli, dallo
stesso download di `pois.geojson`, solo quando l'indice accetta il nuovo elenco; la disattivazione la toglie e
`uninstall.php` la cancella; un'app senza POI ha una copia vuota (0 risultati). Senza copia (subito dopo
l'aggiornamento, o con un sito nuovo), o con una copia di un formato precedente (testo cercabile in una stringa sola),
la rotta risponde 503 e programma subito la ricostruzione dell'indice, invece di aspettare il cron orario. Una copia
senza i luoghi (scritta prima della 0.5.0 finale) risponde, senza luoghi, e programma la ricostruzione allo stesso
modo.

## Griglie

Gli shortcode `[wmwp_tracks_grid id="…"]` e `[wmwp_pois_grid id="…"]` (oc:9003, `includes/grid.php`) mostrano una
griglia di card con le faccette, per le pagine d'elenco di un sito (es. «Sentieri»). Sono l'interfaccia della ricerca in
**modalità griglia** (`config.grid` di `search.js`): una source sola, senza tab, con il campo di testo; faccette, filtri
attivi, pagine, annunci e pannello dei filtri sul telefono sono quelli della ricerca. Una griglia per pagina, e non
nella pagina della ricerca: configurazione e parametri sono unici.

La configurazione la dà il tema con il filter `wmwp_grid_config` (`apply_filters( 'wmwp_grid_config', null, $id )`):

- `type`: `tracks` o `pois`;
- `layer` (solo `tracks`): id del layer i cui percorsi vanno nella griglia, filtro fisso che non usa il parametro
  `layer` dell'indirizzo (resta quello della faccetta delle aree). Assente, 0 o null: un messaggio, mai tutte le tracce.
  Per non scrivere id che cambiano fra ambienti, `wmwp_tracks_layer_for_term( $famiglia, $termine, $ammessi )` dà, fra
  i layer ammessi, quello con più tracce di un termine (es. il layer «Sentieri» per `route-type-trail`);
- `track_ids` (solo `tracks`, oc:9263): gli id delle tracce della griglia, al posto di quelle di un layer; vedi «Griglia su
  un elenco di tracce»;
- `facets` (solo `tracks`): faccette nel formato della ricerca, compresi `from_config`, `from_families`,
  `from_overlays` e gli slider; la griglia dei POI usa quelle della source `pois` della ricerca. Una faccetta non può
  avere come chiave un parametro della rotta: `grid`, `grid_area`, `lang`, `pg`, `map`, `q`;
- `per_page`, `nouns` (`one`/`other` con `%s`, per «27 sentieri»);
- `map` (solo `tracks`, spenta di base): il selettore «Elenco | Mappa» della ricerca, vedi «Vista mappa». La griglia dei
  POI ha la mappa se ce l'ha la source `pois` della ricerca, che usa.

**Griglia fissata su un'area** (oc:9120). `[wmwp_tracks_grid id="…" area="<layer id>"]` mostra i percorsi di un'area di
un overlay: `layer` della configurazione diventa l'area, e la faccetta del suo overlay sparisce (filtrare per le aree
dello stesso overlay darebbe sempre zero); quelle degli altri overlay restano. La source del JS ha la chiave `area` e
manda la rotta con `grid_area`. Un'area che non è in nessun overlay del `config.json`: il messaggio della griglia, e la
rotta risponde 404. Per l'id `area` (`WMWP_AREA_GRID_ID`) il plugin dà una configurazione di base (percorsi, 12 per
pagina, faccette degli overlay), che il tema sostituisce con la sua.

**Griglia su un elenco di tracce** (oc:9263). Con `track_ids` la griglia mostra solo quelle tracce, nell'ordine delle altre
griglie: ricerca, conteggi, pagine e mappa lavorano su quelle. L'elenco vince su `layer` e su `area`; vuoto
o null dà zero risultati, mai tutte le tracce, e un id che la copia non ha si ignora. Lo decide solo il tema: la rotta riceve il nome della
griglia e chiede l'elenco al filter, quindi il tema deve dare la stessa configurazione anche nella richiesta REST, per
esempio ricavando l'elenco dal nome della griglia.

**Togliere risultati a una ricerca** (oc:9263). Con un testo cercato, gli id trovati dall'API passano dal filter
`wmwp_grid_text_ids` (`$text_ids`, `$raw` il testo com'è scritto, `$config`, `$tracks` le tracce della griglia). Il filter
può solo togliere: un id che l'API non ha trovato non entra, e un valore che non è un array si ignora. Serve quando l'API trova una traccia per un dato che in quella griglia non distingue nulla.

**Indirizzo delle card** (oc:9263). Le card di una griglia portano alla pagina del percorso nella lingua della griglia,
letta dall'indice dei dettagli; l'indirizzo per id resta per un percorso che l'indice non ha ancora. Con l'indice scaduto
vale l'ultimo buono e la ricostruzione si programma: una griglia non aspetta mai lo shard per gli indirizzi. Un tema che calcola `track_ids`
dall'indice dei dettagli usa `wmwp_detail_index_stored()`, che non lo ricostruisce, e non `wmwp_detail_index()`. Se la source
`tracks` ha un `link_template` diverso da quello predefinito, vale quello.

**Vista mappa** (oc:9211). Con `'map' => true` la griglia dei percorsi ha il selettore «Elenco | Mappa» della ricerca e
si apre sull'elenco; la vista aperta sta nell'indirizzo (`?view=map`). La mappa ha tutti i percorsi trovati con testo e
filtri, non solo quelli della pagina: la rotta riceve `map=1` e dà tutte le card. Un clic su un percorso apre la sua card
con il link. Selezione e scarico restano della ricerca: la source riceve `tracks_url` (`api/ec/track/multiple`), mai
`download_url`. Il file della mappa, i tracciati e le card di tutti i percorsi si scaricano solo aprendo la mappa, e le
ultime sei risposte restano in memoria: tornare a una vista già aperta non le richiede. `map=1` scritto a mano
nell'indirizzo della pagina non cambia l'HTML, e la rotta lo ignora per una griglia senza `map`. Colori e spessore delle
linee sono quelli della ricerca, compresa la chiave `map_style` della source `tracks`.

**Mappa dei punti di interesse** (oc:9211). Con `'map' => true` nella source `pois` (`wp_package_search_sources`) il
selettore c'è nella scheda dei POI della ricerca e nella griglia `[wmwp_pois_grid]`; spenta di base. Aperta la mappa, la
rotta `wmwp/v1/pois` riceve `map=1` e dà tutti i punti trovati, senza pagine, ognuno con `point` (`[lon, lat]` o `null`);
con la source spenta `map=1` non cambia niente. Quelli senza posizione sono contati nella nota sotto la
mappa. L'ultima risposta per la mappa resta in memoria: tornarci con gli stessi filtri non la richiede; l'elenco si
richiede, è una pagina sola. I punti vicini si raggruppano in un cerchio con il loro numero («Punti raggruppati», in
«Mappa»). Colore dei punti: `map_style.color` della source, altrimenti rosso `#DE1B0D`.

**Percorsi dal server.** La griglia dei percorsi non scarica l'indice nel browser (2,7 MB senza compressione né cache su
Forestas): lavora su una **copia delle tracce** (`includes/tracks-copy.php`, option `wmwp_tracks_copy` senza autoload),
scritta dal rebuild dell'indice dei dettagli dallo stesso download della lista Elasticsearch e solo quando quel rebuild
è accettato, come la copia dei POI (cron orario, scarto delle liste a metà). La rotta `GET wmwp/v1/tracks` (`grid`,
`lang`, `pg`, `map`, `q` e i parametri delle faccette come nell'indirizzo; con `q` gli id li dà l'API Elasticsearch dello
shard, come nella ricerca unica, con la risposta nell'object cache: 10 minuti per testo con un object cache esterno,
altrimenti la sola richiesta, mai nei transient perché la rotta è pubblica) filtra, conta e pagina sulla copia con le regole di
`search-logic.js` rifatte in PHP, in ordine di nome (come la ricerca unica) e risponde `total`, `page`, `pages`, `items` (card costruite come `toCard()` della
source `tracks`, con le sue chiavi) e `facets`; 503 senza copia, 404 per una griglia che il tema non configura. La
prima pagina (card, numero, link alle pagine) arriva già nell'HTML: la vedono anche i crawler e chi non ha
JavaScript; il JS (`source-grid-tracks.js`) la riceve in `config.initial` e non chiama la rotta per ripeterla.

**Slider.** Un filtro `type: slider` di `MAP.filters` (es. `track_distance`, `track_duration`) diventa una faccetta
`slider` con `from_config`: limiti, passo e unità dal `config.json`, campo dell'indice dall'`identifier`. Si disegna con
due `input type="range"` nativi (minimo e massimo), nella griglia e nella ricerca. Estremi aperti: un cursore al suo
estremo non pone limiti da quel lato (anche quando il passo non arriva al `max`: con `min 1`, `max 30`, `steps 3` il
cursore arriva a 28 e vale «nessun massimo»); un percorso senza valore (0 nell'indice) non passa un filtro attivo. Le
app chiudono invece l'intervallo appena si tocca lo slider. Nell'indirizzo il valore è `<min>-<max>` con un lato vuoto
se aperto (`?track_distance=-10`). Uno slider compare solo se qualche percorso ha il valore; si applica quando il
valore si ferma, con una sola voce di cronologia.

## Mappa delle aree

Scelte e storia di mappa delle aree, conteggi e POI scelti dal tema in
[docs/knowledge/9005-mappa-delle-aree-conteggi-e-poi-scelti-dal-tema.md](docs/knowledge/9005-mappa-delle-aree-conteggi-e-poi-scelti-dal-tema.md).

Lo shortcode `[wmwp_area_map overlay="<url>"]` e la funzione `wmwp_area_map( [ 'overlay' => …, 'id' => …, 'lang' => …, 'heading' => 3 ] )`
(oc:9005, `includes/area-map.php`) disegnano le aree di un overlay del `config.json` in un SVG, per scegliere un'area:
non è una mappa da navigare (quella è `wmwp_map()`). L'overlay si indica con l'indirizzo del suo geojson, che si legge
in `url` di `wmwp_app_overlays()`; senza indicazione, o se l'overlay chiesto non c'è più (una riga nel log), vale il
primo overlay con aree. Senza indicazione nella pagina base di una riga delle «Pagine delle aree» vale l'overlay della
riga, e con una riga sull'overlay della mappa card ed elenco portano alla pagina dell'area invece che al `link` del
tema (oc:9120).

- **Path al rinnovo degli overlay.** Le geometrie si leggono solo quando un geojson degli overlay cambia (lo vede la
  pagina con la richiesta condizionale, oc:9128): allora
  `wmwp_area_map_paths_update()` proietta le aree (longitudine corretta per la latitudine media, nord in alto,
  coordinate intere, path relativi, nessuna semplificazione per area, quindi confini condivisi identici) e le scrive
  nell'option `wmwp_area_map_paths_v1`, in ordine geografico (fasce da nord a sud, da ovest a est), che è l'ordine del
  tasto Tab. Per ogni area anche il punto del numero di percorsi (`lx`, `ly`): il polo di inaccessibilità del suo
  poligono più grande, cioè il punto interno più lontano dai bordi (`wmwp_area_map_pole()`), dentro anche quando
  l'area è concava. Le 39 aree di Forestas pesano 70 kB, 16 kB compressi, e i punti si calcolano in mezzo secondo.
  Prima che una pagina abbia letto gli overlay la mappa non c'è.
- **Aree come pulsanti.** Ogni area è un link con `role="button"` e `aria-pressed` (all'inizio quella con più percorsi),
  scelta con clic,
  Invio o Spazio, mai al passaggio del mouse; un link la scavalca; la card mostra immagine, titolo e descrizione del
  layer (`MAP.layers`), numero di percorsi e link; la foto è l'originale del media del layer (`original_url`), con la
  miniatura 400×200 di `feature_image` in `data-wmwp-fallback` se l'originale non si carica, e la sola miniatura
  quando il layer non ha media; la didascalia del media come `alt` (con `lang` quando è in un'altra
  lingua) e il pulsante «Credits foto» con autore e crediti (oc:9190). La foto del layer è il media il cui id è
  nell'indirizzo di `feature_image`, se no il primo (`wmwp_layer_media()`): un layer può averne più di uno, e l'ordine
  di `media` cambia fra gli shard; un messaggio di stato annuncia l'area scelta; sotto, l'elenco delle
  aree in un `<details>`, che funziona senza JavaScript. I testi del layer escono come testo (anche dal JS, con
  `textContent`), con `lang` quando sono nella lingua di ripiego; solo la descrizione tiene la formattazione dell'editor,
  già pulita dal server (`description_html`, vedi «Testi scritti con l'editor del catasto», oc:9257). Il numero di
  percorsi sta anche dentro ogni area, in
  un gruppo `aria-hidden` (nome e numero li dice già il pulsante); la legenda ha la voce «area selezionata». Senza copia
  delle tracce niente numeri né legenda, e la card dice «nessun dato». Più mappe nella stessa pagina senza `id` hanno
  prefissi diversi (`wmwp-area-map`, `wmwp-area-map-2`…). L'elenco è in ordine alfabetico, senza badare a maiuscole e
  accenti. I path si ricalcolano con l'azione `wmwp_app_overlays_saved` (`$overlays`, `$changed`), che il rinnovo
  degli overlay lancia dopo averli salvati.
- **Configurazione dal tema** con il filter `wmwp_area_map_config`: `bands` (fasce di numero di percorsi: `min`, `max` o
  null, `class` messa sull'area e sul campione della legenda, `label`) e `link` (callable `( int $layer_id, string
  $lang ): ?string`, l'indirizzo dei percorsi di un'area; nessun link per un'area con 0 percorsi), `card_tag`
  (etichetta sopra il nome nella card), `count_detail` (callable `( int $layer_id, ?int $count, string $lang ): string`,
  la riga dopo il numero di percorsi, per esempio « · di cui 87 sentieri del catasto») e `list_help` (testo d'aiuto
  sotto il titolo dell'elenco).
- **Template.** `area-map.php`, `area-map-card.php`, `area-map-list.php` si sovrascrivono in `wp-package/` del tema.
  Ognuno comincia con un commento di versione (`/* wp-package area-map v4 */`; `area-map-list` è alla v2): dopo un aggiornamento del plugin, un
  override con una versione diversa da quella del template del plugin va riallineato. Il JS cerca le classi
  `wmwp-area-map__*` e gli attributi `data-wmwp-area*`: un override li tiene.

## Testi scritti con l'editor del catasto

I testi dei layer si scrivono in Nova con un editor, e arrivano nel `config.json` come HTML, spesso con i colori della pagina da
cui sono stati incollati. Quattro funzioni (`includes/rich-text.php`, oc:9257) li preparano:

- `wmwp_rich_text_pick( $value, $lang )`: il testo nella lingua, come `wmwp_app_label()`; una lingua senza parole né immagini
  (`<p></p>`) vale come mancante.
- `wmwp_rich_text( $html )`: il testo completo, da stampare così com'è. Restano titoli, paragrafi, allineamento, elenchi, link,
  immagini, citazioni e tabelle, in un elenco chiuso di tag; via colori, sfondi, caratteri, classi, id, video, moduli e
  codice eseguibile. I tag lasciati aperti si chiudono. Un testo senza tag diventa un paragrafo.
- `wmwp_rich_text_preview( $html )`: l'anteprima di una card. Paragrafi, elenchi, grassetto, corsivo e sottolineato; un titolo
  diventa una riga in grassetto, un link solo testo; niente immagini, linee, tabelle e righe vuote.
- `wmwp_rich_text_plain( $html )`: il testo semplice per i meta tag, con uno spazio fra un blocco e l'altro.

## Pulsante «Credits foto»

Un solo pulsante per tutte le foto del sito (oc:9190, `includes/photo-credits.php`): mostra e nasconde autore e crediti,
chiuso all'apertura, come la testata di Drupal. Lo usano la card della mappa delle aree e i template del tema, per le
foto dello shard e per le immagini di WordPress. Motivi delle scelte e trappole in
[docs/knowledge/9190-foto-delle-aree-e-pulsante-credits-foto.md](docs/knowledge/9190-foto-delle-aree-e-pulsante-credits-foto.md).

- `wmwp_photo_credits_html( ?string $author, ?string $credits, string $key, bool $always = false )`: il markup, con
  i valori sempre scritti come testo; stringa vuota senza autore né crediti, oppure con `$always` il contenitore con
  `hidden`, che lo script riempie quando la foto cambia. `$key` fa l'id del testo (`wmwp-credits-<key>`), unico nella
  pagina. Accoda script e stile `wmwp-photo-credits`.
- Markup: `.wmwp-credits.is-hidden` (chiuso) con il pulsante `.wmwp-credits__button` (`aria-expanded`,
  `aria-controls`; il nome è il testo che si vede, «Credits foto», senza `aria-label`), le icone `.wmwp-credits__icon`, `.wmwp-credits__show`
  e `.wmwp-credits__hide` (`span` vuoti `aria-hidden` che il tema disegna), il testo `.wmwp-credits__text` con un
  elemento `[data-wmwp-credits="author|credits"]` per campo (etichetta in `strong`, valore in
  `.wmwp-credits__value`, `hidden` se vuoto).
- `assets/js/photo-credits.js`: un listener sul documento apre e chiude ogni pulsante e aggiorna `aria-expanded`;
  `window.wmwpPhotoCredits.update( root, author, credits )` scrive i valori di un'altra foto, nasconde i campi vuoti
  e il contenitore senza valori, e lo richiude.
- `assets/css/photo-credits.css` dà solo la struttura (testo nascosto, icona mostra o nascondi secondo lo stato):
  posizione sopra la foto, colori e icone li dà il tema.
- Dati: `wmwp_media_credits( $media, $lang )` legge `caption` (testo o per lingua: la lingua, poi l'italiano),
  `author` e `credits` dalle custom properties di un media del `config.json`, e dà `caption_lang`, la lingua della
  didascalia quando non è quella della pagina (un testo semplice è il campo unico di Nova, in italiano), da mettere
  come `lang` sull'immagine perché lo screen reader la legga con la voce giusta; `wmwp_media_conversion_url( $media,
  $name )` l'indirizzo di una conversione di Spatie Media Library (`thumbnail_1440_500`…), null se lo shard non l'ha
  generata.

## Parte di una foto da tenere

Il riquadro di una card taglia la foto, di base al centro (`object-fit: cover`). Il sito può dire quale parte tenere (oc:9215,
`includes/image-framing.php`):

- `framing` nella foto di una card, `image: { src, alt, framing? }`, vale nelle griglie stampate dal server e nei risultati
  disegnati dal JavaScript: `{ x, y, zoom }`, numeri, con `x` e `y` da 0 a 100 (percentuale da sinistra e dall'alto) e
  `zoom` da 1 a 4; nello stile hanno al massimo due decimali. Con un valore mancante o fuori misura la card esce come senza il campo.
- `wmwp_image_framing_style( $framing )`: lo stile in linea dell'immagine, `''` se non serve. Il tema la usa per le sue
  foto con `object-fit: cover`; in JavaScript `imageFramingStyle( framing )` di `assets/js/search-logic.js`.
- Il punto al 30% della foto sta al 30% del riquadro, quindi si vede a ogni larghezza. Con `zoom` sopra 1 il riquadro
  dell'immagine deve avere `overflow: clip`: senza, la foto ne esce, e con `hidden` il riquadro scorre dentro quando il
  browser porta la foto in vista. `src` deve essere una misura abbastanza grande.

## Pagine delle aree

Scelte e storia in
[docs/knowledge/9120-pagine-delle-aree-di-un-overlay.md](docs/knowledge/9120-pagine-delle-aree-di-un-overlay.md).

Ogni area di un overlay del `config.json` può avere una pagina, senza post in WordPress (oc:9120,
`includes/area-pages.php`): si collega una **pagina base** a un overlay, e ogni area dell'overlay ha l'indirizzo
`/<percorso della pagina base>/<slug del nome dell'area>/` (con WPML il prefisso della lingua e la pagina tradotta).

- **Righe pagina ↔ overlay.** Nel pannello, sotto «Pagine di dettaglio», la tabella «Pagine delle aree»: una pagina
  pubblicata e l'url dell'overlay, quante righe servono (option `wmwp_area_pages`). Il tema può imporre righe con il
  filter `wmwp_area_page_rows` (lista di `[ 'page' => id, 'overlay' => url ]`): vengono prima, nel pannello sono
  bloccate, e una riga salvata con la stessa pagina o lo stesso overlay non conta. Una pagina base dei dettagli non può
  essere pagina base delle aree. Una pagina non pubblicata (bozza, programmata, privata) rende la riga inattiva: il
  pannello la mostra con un avviso e con la sua pagina scelta, al salvataggio resta, e torna in uso quando la pagina si
  pubblica (`wmwp_area_inactive_rows()`). `wmwp_area_page_rows()` dà le righe in uso, `wmwp_area_row_for_overlay( $url )`
  e `wmwp_area_page_overlay( $page_id )` la riga di un overlay e l'overlay di una pagina.
- **Slug.** Dal nome dell'area (`name ?? title` del layer, come l'etichetta dell'overlay), solo fra le aree dello
  stesso overlay: due aree con lo stesso slug, la prima per layer id lo tiene e le altre prendono `<slug>-<layer id>`.
  Rinominare un'area in `MAP.layers` cambia l'indirizzo, e il vecchio risponde 404.
- **Risposte.** 200 con i dati; 404 per un'area che non è nell'overlay o un overlay che non è più nel `config.json`
  (nel pannello la riga lo dice); 503 con `Retry-After` e il template `detail-unavailable.php` senza la copia del
  `config.json` o degli overlay. Una pagina vera con lo stesso percorso (es. una figlia della pagina base) la serve
  WordPress. Le regole di rewrite si rigenerano da sole quando cambiano le basi.
- **Template** `area.php`, sostituibile in `wp-package/` del tema, con `$area` (`wmwp_area_current()`): `type`
  (`area`), `id` (layer id), `lang`, `path`, `url`, `urls` (lingua → indirizzo), `name` e `description` (testo senza
  tag) con `name_lang` e `description_lang` (lingua del testo quando è di ripiego, se no null), `description_html` (la descrizione
  con la formattazione, da stampare così com'è; c'è dalla 0.16.1), `photo` (`url`,
  `large` 1440×500 se lo shard l'ha generata, `thumbnail`, e `caption`, `caption_lang`, `author`, `credits` della
  foto, null se vuoti; senza `media` la miniatura `feature_image`, null senza l'una e l'altra), `count` (percorsi; null senza copia delle
  tracce), `page` e `page_url` (pagina base nella lingua), `overlay` e `overlay_label`. Quello del plugin mostra nome,
  foto, descrizione, numero, la griglia `[wmwp_tracks_grid id="area" area="<id>"]` e il link alla pagina base; con 0
  percorsi un messaggio al posto della griglia. Sul `body`: `wmwp-area`.
- **SEO e lingue.** Titolo del documento, meta, canonical (anche per Impreza, Yoast e Rank Math) e hreflang come i
  dettagli; il filter `wmwp_area_meta` li cambia. Il selettore di lingua di WPML porta alla stessa area.
  `wmwp_page_meta()` dà i meta della richiesta, dettaglio o area. Sitemap: sottotipo `area` del provider dei dettagli,
  quando c'è almeno una riga, con ogni area in ogni lingua tranne quelle con 0 percorsi (nessun link del sito le
  raggiunge); senza copia delle tracce il numero manca e le aree restano.
- **Indirizzi.** `wmwp_area_url( $row, $layer_id, $lang )` e `wmwp_area_url_for( $overlay_url, $layer_id, $lang )`
  ('' se l'area non è nell'overlay o l'overlay non ha una pagina base).

## Conteggi della copia e POI scelti dal tema

- **`wmwp_tracks_counts()`** (oc:9005, `includes/tracks-copy.php`): tracce in tutto, per termine di ogni famiglia di
  `terms`, per attività (`taxonomyActivities`), per layer, per gruppo delle regole del tema (filter
  `wmwp_tracks_count_rules`: `[ id => callable( array $traccia ): ?string ]`, una traccia in un gruppo solo), `names`
  (nomi dei termini per lingua), `icons` (icone del set dello shard, da `taxonomyIcons`), `distances` (km per termine e
  per attività, `[ 'terms' => [ famiglia => [ id => km ] ], 'activities' => [ id => km ] ]`, somma di `distance`: un termine
  senza km non ha la voce), `layer_terms` (tracce di ogni layer per termine, `[ layer => [ famiglia => [ id => n ] ] ]`)
  , `by_kind` (gli stessi conteggi di termini, attività e km per tipo di percorso, dalla famiglia di
  `wmwp_track_kind_taxonomy()`: `[ tipo => [ 'terms' => …, 'activities' => …, 'distances' => … ] ]`; una pagina d'elenco
  di un tipo mostra solo i suoi percorsi, e un numero che porta lì conta solo quelli) e `accepted_at`, quando il rebuild ha accettato la copia: la scrive solo il commit, gli altri ricalcoli
  (copia scritta dal comando `load`, regole del tema cambiate) la conservano, e manca finché la copia non è passata da
  un commit. Si riscrivono a ogni scrittura della copia (option `wmwp_tracks_counts_v1`) e alla prima lettura se il
  tema dichiara una regola che i conteggi salvati non hanno; `wmwp_tracks_counts_refresh()` li ricalcola a richiesta.
  Null senza copia, mai zero.
- **`wmwp_poi_selection( $id, $lang )`** (`includes/search-pois.php`): POI della copia (nome, estratto, immagine,
  categoria `type` con `type_lang` quando è nella lingua di ripiego, indirizzo del dettaglio) scelti con il filter
  `wmwp_poi_selections` (`[ id => [ 'pinned' => [ id, … ], 'filter' => campo, 'order' => campo, 'limit' => n, 'image' => 'always'|'fallback'|'never' ] ]`).
  `pinned` sono POI scelti dalla redazione: in testa, nell'ordine dato e in ogni lingua, senza filtro né obbligo di
  immagine; un id che non è nella copia si salta, i posti rimasti fino a `limit` vanno alla regola senza doppioni. Un
  POI scelto senza nome nella lingua ha nome ed estratto in italiano, con `name_lang` (altrimenti null). Quando le
  scelte cambiano, `wmwp_poi_selections_refresh()` ricalcola le selezioni dalla copia salvata.
  I campi sono percorsi a punti dentro `properties` del `pois.geojson`, che la copia conserva se il tema li chiede con
  `wmwp_poi_copy_extra_fields`. Il filtro vuole un valore vero (o vero nella lingua, per un array per lingua) e si
  ignora se nessun POI ha quel campo; l'ordine è decrescente, con i POI senza valore in testa; `fallback` chiede
  l'immagine solo quando il filtro si ignora. Si riscrivono a ogni scrittura della copia (option
  `wmwp_poi_selections_v1`), e alla prima lettura di una selezione che il tema dichiara ma che non è salvata; null senza
  copia o per una selezione non dichiarata.
- **`wmwp_poi_names( $ids, $lang )`**: nomi dei POI della copia per id, nell'ordine dato, con il ripiego di
  `wmwp_text()`; un id che non è nella copia non c'è; null senza copia. Per il tema che mostra e controlla i POI scelti
  dalla redazione senza leggere la copia da sé.
- **`wmwp_app_home_scrolls()`** e **`wmwp_app_home_scroll( $item_type )`** (oc:9091, `includes/app-config.php`): i box
  `horizontal_scroll` della `HOME` del `config.json` dell'app, la stessa fonte dei caroselli della home di webmapp-app e
  wm-webapp. La prima li dà tutti, nell'ordine della `HOME`; la seconda il primo con quell'`item_type` (`activities`,
  `poi_types`, l'identifier di una famiglia di tassonomia), null se non c'è. Ogni box ha `item_type`, `title` e `items`,
  e ogni elemento `res`, `title` (per lingua o stringa, da leggere con `wmwp_text()`) e `image_url` (anche vuoto); gli
  elementi senza `res` si scartano. Leggono il `config.json` di `wmwp_app_config()`: senza copia o senza `HOME` nessun box. Quali box
  usare e come disegnarli lo decide il tema.

## Interfaccia pubblica

Fino alla 1.0 può cambiare (vedi sopra). Tutto ciò che non è in questo elenco è interno.

### Filter hook

**`wp_package_search_sources`** — array delle source, nell'ordine dei gruppi del tab «Tutti». Chiavi comuni:

| Chiave | Valore |
|---|---|
| `slug` | valore del tab nell'indirizzo |
| `label` | nome del tab e del gruppo |
| `nouns` | `['one' => '%s …', 'other' => '%s …']`, per «1 percorso», «28 percorsi» |
| `preview` | card nel tab «Tutti» (4) |
| `per_page` | risultati per pagina (12) |
| `script` | handle dello script che registra la source in JS |
| `layout` | `cards` o `rows` (righe come la tavola 2 del wireframe di oc:8952) |
| `search_label`, `placeholder` | testi del campo quando il tab è aperto |
| `facets` | filtri, vedi sotto |

Chiavi della source `tracks`: `endpoint` e `app` (calcolati dalle impostazioni), `link_template` (indirizzo del
dettaglio con `{id}` e `{ref}`; vuoto = card senza link), `badge_field` (campo dell'etichetta di stato nella riga, es.
`terms.validation-status`; vuoto = nessuna etichetta; classe `wmwp-badge--<identifier>`), `meta_facet` (`key` del filtro i cui
valori vanno all'inizio della riga, es. i comuni), `meta_last_field` (campo del risultato di cui va all'inizio della
riga solo l'ultimo valore, es. `taxonomyWheres`, che finisce con il comune: come la card delle app, oc:9018; vale se
non c'è `meta_facet`), `term_labels` (identifier → nome, per tipo ed etichetta di stato
nella lingua della pagina: l'API dà i nomi dei termini solo in italiano; senza, il nome dell'API). Con un testo
cercato vengono prima i percorsi con quel codice (`ref`), poi quelli che lo hanno nel nome (l'API ordina per nome). `kind_field` (percorso nel risultato
della famiglia che dà il tipo sulla card, es. `terms.route-type`; calcolato dal filtro `wmwp_track_kind_taxonomy`,
vuoto = nessun tipo) e `badge_exclude` (identifier del campo `badge_field` che non mostrano l'etichetta, es. lo stato
«non lo sappiamo»).

Chiavi della source `pois`: `endpoint` (la rotta `wmwp/v1/pois`, calcolata), `map` (vista «Mappa», spenta di base) con
`map_style.color`, e `type_label` (testo del tipo sulla card al posto di «Point of interest»; la faccetta di base `poi-type` ha `label` «Type»).

Selezione e scarico di più percorsi, sempre della source `tracks`: `download_url` (calcolato dalle impostazioni:
`<origin dello shard>/api/ec/track/multiple`; vuoto = niente caselle né barra), `download_name` (nome di base del
file, `<download_name>-<numero>.gpx`; con un solo percorso il file prende il nome del percorso, es.
`pedras-rujas-sa-pala-e-sa-trae-sentiero-di-san-francesco-g-602-c.gpx`), `selected` (`['one' => …, 'other' => …]`, «3 percorsi selezionati»),
`selection_label` (nome della barra per gli screen reader). Ogni riga ha una casella, sopra l'elenco c'è «Seleziona
tutti i N … della ricerca» (tutta la ricerca, non la pagina) e in fondo una barra con riepilogo, «Deseleziona tutto»,
formato (GPX, KML, GeoJSON) e pulsante di scarico. Se il tema rende la barra `fixed` o `sticky`, il plugin tiene
libero il suo spazio nello scorrimento (`scroll-padding-bottom`) e ne scrive l'altezza nella variabile CSS
`--wmwp-selection-height` di `<html>` (`0px` senza barra), per spostare gli elementi fissi del tema che coprirebbe. Le tracce si chiedono all'API a gruppi di 10, il limite di
`multiple`, quattro richieste alla volta, e si convertono nel browser (`assets/js/track-export.js`): le rotte GPX e
KML dell'API non si usano. La quota resta fuori dal file quando una traccia l'ha a 0 su tutti i punti (DEM non
calcolato); i percorsi senza tracciato restano fuori e la barra lo dice. La selezione resta cambiando testo, filtri,
tab e pagina, ma non sta nell'indirizzo.

Un filtro è un array con `key` (nome del parametro nell'indirizzo), `label`, `type` (`list` per un elenco di
stringhe, `terms` per un elenco di `{identifier, name}`), `field` (percorso nel risultato, es.
`terms.hiking-difficulty`), e facoltativi `exclude_prefix`, `labels` (id → nome), `order` (elenco di id),
`disabled` e `help` (filtro visibile ma spento), `missing` (identifier che vale per i risultati senza il campo, nel
filtro e nei conteggi: es. le tracce senza percorribilità contano come «Sconosciuta»; il testo viene da `labels`),
`groups` (fasce: `[{id, label, values: [id…]}]`, più valori sotto una
voce sola, che nell'indirizzo porta l'`id` della fascia). `include` / `include_pattern` tengono solo i valori dell'elenco o
dell'espressione regolare, `exclude` / `exclude_pattern` li tolgono: con più filtri sullo stesso campo si divide un
campo misto (es. `taxonomyWheres` in aree, province e comuni). OR dentro un filtro, AND fra filtri; i conteggi di un filtro si
calcolano senza il filtro stesso. I filtri valgono nel tab in cui si scelgono: cambiando tab si tolgono (il numero sul
tab e «Vedi tutti» contano il solo testo, ed è quello che il tab mostra appena aperto); «Indietro» li ritrova.

**Filtri dal `config.json` dell'app** (oc:9018), come le app Webmapp: il tema dice quali filtri vuole, il plugin ci
mette valori, nomi e ordine dello shard. Il `config.json` (e i geojson degli overlay) li controlla la pagina con la
richiesta condizionale, una volta per richiesta (`wmwp_app_config()`, oc:9128); senza copia questi filtri non ci sono
e la ricerca funziona lo stesso. Tre forme, nella lista `facets` della source, al posto di un filtro:

- `[ 'key' => 'activity', 'from_config' => 'activities' ]` (o `layers`, `poi_types`): opzioni di `MAP.filters`,
  solo quelle pubblicate (`include`), nell'ordine dell'array, con il nome nella lingua della pagina (`labels`) e la
  lingua del nome quando è un'altra (`lang_labels`, che la faccetta mette in `lang`). Campo: `taxonomyActivities`,
  `layers`, il tipo del POI; i tipi dei POI perdono il prefisso `poi_type_`, come in wm-core. La chiave `poi_type`
  (copia per le app vecchie) non si usa. Il nome del filtro è quello di `MAP.filters`, salvo un `label` del tema.
- `[ 'from_families' => '-difficulty', 'exclude' => [ 'inclusivity-difficulty' ], 'order' => [ famiglia => [ id… ] ] ]`:
  un filtro per ogni famiglia di `LABELS.taxonomies` con quel suffisso (`type` `terms`, `field` `terms.<famiglia>`,
  valore l'identifier intero: scale diverse non si mescolano), con il nome della famiglia; `order` è l'ordine di
  ripiego del tema, `key_prefix` il prefisso della chiave. Un filtro senza valori non si mostra.
- `[ 'from_overlays' => true ]`: un filtro per ogni overlay di `MAP.controls.overlays` con aree il cui `layer_id` sta
  in `MAP.layers` (le altre si saltano), con il nome dell'overlay e un'opzione per area (nome del layer). Un percorso
  sta in un'area se il suo `layers` ha il `layer_id`; un POI se il suo punto cade nel poligono (calcolato sul
  server, `wmwp_poi_layers()`, rifatto quando cambiano le aree o la copia dei POI). Tutte le aree stanno in un solo
  parametro dell'indirizzo, `layer`, come nelle app (`?layer=3,50`): `param` e `ids` della faccetta dicono a
  `parseState()` e `stateToSearch()` quali id sono suoi. Il parametro è fisso (`WMWP_APP_AREA_PARAM`), perché lo legge
  anche la rotta dei POI (`layer[]`): un `param` del tema si ignora. Chiave `area-<posizione dell'overlay>`
  (`key_prefix`). Le geometrie si leggono solo quando un geojson cambia; i filtri delle pagine leggono un'option piccola con gli
  id delle aree.

Un'opzione scelta resta anche a zero risultati, così si può togliere, con il nome che ha nei risultati che la hanno
(poi quello del tema, poi l'identifier); le altre a zero non si mostrano. Un valore che non
sta in nessun gruppo (`groups`) resta, dopo i gruppi, con il nome dello shard.

**`wp_package_search_params`** — nomi dei parametri dell'indirizzo: `['q' => 'q', 'tab' => 'tab',
'page' => 'pg', 'view' => 'view', 'map' => 'map']`; `view` è il nome del parametro della vista e `map` il valore
della vista mappa («?view=map»). Un nome vuoto, già usato da un altro parametro o che è una
query var pubblica di WordPress (`page`, `s`, `p`, `year`… : con `?page=2` su una pagina il redirect canonico toglie
il parametro e la ricerca torna alla pagina 1) torna al predefinito, con un avviso `_doing_it_wrong`. Lo stesso vale
per la `key` di un filtro: se è una query var o il nome di un parametro prende il prefisso `f_` (`year` → `f_year`,
anche in `meta_facet`).

**`wmwp_detail_legacy_paths`** (oc:9018) — indirizzi vecchi di un elemento (es. quelli del sito di prima), da portare
con un 301 alla sua pagina: riceve `[]`, il tipo (`track`, `poi`) e le proprietà (di `pois.geojson` per i POI, del
dettaglio per i percorsi) e restituisce `[ [ 'lang' => 'it', 'path' => 'sentieri/nome' ], … ]` (solo
`<base>/<slug>`; una lingua come `en` si abbina al codice del sito con lo stesso prefisso). Il plugin li mette nello
storico, come righe non attuali con la chiave dell'elemento, alla ricostruzione dell'indice: i POI a ogni giro, i
percorsi leggendo il dettaglio una volta, solo nel cron o da WP-CLI (**`wmwp_detail_legacy_can_read`**), al più 100
letture e 60 secondi per giro; un dettaglio che non si legge, o senza indirizzo, si riprova dopo 6 ore. Le basi di
quegli indirizzi entrano nelle regole di rewrite; un 404 sotto una base che c'è solo nello storico non forza la
ricostruzione dell'indice.

**`wmwp_api_urls`** — `[ 'elastic_api' => …, 'origin' => …, 'aws_api' => … ]` dello shard configurato: per uno
shard che non sta in `environment.ts` (es. in locale). **`wmwp_server_origin`** — origin dello shard per le richieste
del server WordPress, se diverso da quello del browser (es. WordPress in Docker: `http://host.docker.internal:8000`).
Vale per tutte le richieste del server allo shard (config.json dell'app per carta e colori, indice e dettagli), che
passano da `wmwp_server_url()`.

**`wmwp_search_collapsible_facets`** — `true` per avere i filtri della ricerca che si aprono e chiudono dal titolo
(predefinito `false`): il `legend` contiene un pulsante `.wmwp-facet__toggle` con `aria-expanded` e
`aria-controls`, il titolo (`.wmwp-facet__title-text`) e `.wmwp-facet__chevron` per la freccia; il filtro aperto ha
`.is-open`. All'apertura della pagina è aperto solo il filtro con una voce scelta; poi ognuno resta come l'ha lasciato
chi cerca, finché la pagina non si ricarica. Lo stile (freccia compresa) è del tema.

**`wmwp_track_json_version`** — versione del file della traccia su AWS da leggere per il dettaglio (oc:8997 di
wm-package): `''` (predefinito) per `tracks/<id>.json`, `v1`, `v2`… per `tracks/<versione>/<id>.json`; un valore che non
ha la forma `v<numero>` vale come `''`. Se il file della versione non c'è (shard che non la scrive ancora) si legge
quello senza versione, poi l'API. Riguarda solo le tracce: POI, `pois.geojson` ed Elasticsearch non hanno versioni.

**`wmwp_track_kind_taxonomy`** — identifier della famiglia di tassonomia che dà il tipo delle tracce (predefinito `''`):
la base degli indirizzi, il `kind` dell'indice dei dettagli e il tipo sulle card (`kind_field`). Il plugin non legge
più `route-type`, famiglia che nasce in uno shard e non in wm-package: senza il filtro le tracce non hanno tipo e la
base è `/track/`; un tema che vuole gli indirizzi di prima lo aggiunge (es. Forestas: `route-type`)
(`wmwp_track_kind_taxonomy()`, `includes/detail-base.php`).
**`wmwp_data_sources`** — dati del pannello di aggiornamento (`includes/data-refresh.php`, oc:9076): id → `label`,
`description`, `hook` (evento WP-Cron, null per un dato letto a ogni visita), `default` e `intervals` in secondi (fra
`WMWP_DATA_ALL_INTERVALS`), `refresh` (senza argomenti, restituisce `['status' => 'ok'|'busy'|'error', 'message' => …]`)
e `last` (ora dell'ultima copia buona o null). Il plugin pianifica e mostra il dato come i suoi; il tema legge
l'intervallo scelto con `wmwp_data_interval( $id )`.
**`wmwp_live_requests`** (oc:9128, `includes/live.php`) — `true` se in questa richiesta `config.json`, overlay e set
delle icone si controllano sullo shard (predefinito: solo nelle pagine del front-end, dopo `template_redirect`, non in
admin, AJAX, cron, REST e WP-CLI); con `false` valgono le copie.
**`wmwp_status_families`** — famiglie «a stati» del registro (`includes/status.php`): identifier → `absent` (stato di
assenza, null se non c'è) e `states` (`[{identifier, name}]` con i nomi per lingua, nell'ordine dello shard; il primo
è di solito l'assenza). Di base c'è la percorribilità di wm-package. **`wmwp_walkability_taxonomy`** — identifier della
famiglia della percorribilità (predefinito `walkability-status`, come
`wm-package.features.trail_registry.walkability_taxonomy` dello shard).
**`wmwp_detail_items`** — elementi dell'indice dei dettagli (`type`, `id`, `names`, `kind`, `source`) prima della
costruzione; togliere un elemento libera i suoi percorsi, come se non esistesse più. **`wmwp_detail_source`** —
chiave stabile di una traccia o di un POI (`$source`, `$type`, `$props`), che non cambia quando lo shard rinumera gli
id: di base `out_source_feature_id`. Si chiama sulle proprietà del dettaglio, su quelle di `pois.geojson` e sul
`_source` dell'indice Elasticsearch delle tracce: un tema che la cambia legge tutte e tre le forme (es. Forestas: il
nid di Drupal, `forestas.sardegnasentieri_id` o `sardegnasentieri_id`). Dalla 0.3.0 è l'identità con cui lo storico
dei percorsi ricorda a chi appartiene un indirizzo: deve essere unica per tipo (una ripetuta vale solo per l'id più
basso), non deve mai cambiare valore né forma per lo stesso elemento (con un valore nuovo le righe vecchie restano
orfane: i 301 delle rinomine diventano 404 e gli omonimi possono scambiarsi l'indirizzo), e se è numerica decide fra
gli omonimi chi ha l'indirizzo senza suffisso. Deve arrivare dalle API già al primo giro della 0.3.0: un primo giro
senza chiave registra gli elementi con l'id, e quando la chiave arriva quelle righe non si convertono. **`wmwp_detail_meta`** — meta del dettaglio (`title`, `description`, `image`, `url`, `locale`).
**`wmwp_detail_print_meta`** — `false` per non far stampare i meta al plugin (predefinito: `true` senza Impreza).
**`wmwp_detail_stale_if_error`** — `true` (predefinito) per servire la copia in cache di una traccia o di un POI
quando lo shard non risponde; `false` per tornare al 503 (`$stale`, `$type`, `$id`). Vedi «Copia quando lo shard non
risponde».

Pagine delle aree (oc:9120): **`wmwp_area_page_rows`** (righe pagina ↔ overlay imposte dal tema),
**`wmwp_area_meta`** (meta della pagina di un'area, come `wmwp_detail_meta`).

Mappa delle aree, conteggi e POI scelti dal tema (oc:9005; vedi le due sezioni sopra): **`wmwp_area_map_config`**
(fasce, link, `card_tag`, `count_detail`, `list_help`), **`wmwp_tracks_count_rules`** (regole che mettono una traccia in
un gruppo), **`wmwp_poi_selections`** (selezioni di POI, con `pinned`), **`wmwp_poi_copy_extra_fields`** (campi del
`pois.geojson` che la copia conserva). Azione **`wmwp_app_overlays_saved`** (`$overlays`, `$changed`), dopo il
salvataggio degli overlay del `config.json`.

Cache delle pagine (oc:9252): **`wmwp_page_cache_config`**, vedi «Cosa dichiara il tema».

### JavaScript

`window.wmWpSearch.registerSource( id, { search( query, signal ) } )`, da chiamare prima di
`DOMContentLoaded` (script in fondo alla pagina, con dipendenza `wmwp-search`):

- `query` = `{ text, rawText, page, perPage, filters, lang, map }` (`text` ripulito per Elasticsearch, `rawText` com'è
  stato scritto, per le source che non passano da Elasticsearch; `map` è vero quando è aperta la vista «Mappa» della
  source: chi di solito dà solo la pagina chiesta deve dare gli `ids` di tutti i risultati, le altre lo ignorano);
- `signal` = `AbortSignal` della ricerca: una ricerca nuova annulla la precedente, e dopo 15 secondi senza risposta
  la source va in errore (nel tab «—»); ogni source parte da sola, senza aspettare le altre;
- restituisce `Promise<{ total, items, facets?, summary?, ids? }>`, dove ogni elemento di `items` è
  `{ id, title, url|null, typeKey, typeLabel, image: {src, alt, framing?}|null, code|null, meta: string[], badge: {key, label}|null }`
  (facoltativi `titleLang` e `metaLang`: la lingua da cui viene il testo, quando ripiega su un'altra, perché
  la Card lo marchi con `lang`, WCAG 3.1.2),
  `facets` è `[{ key, label, disabled, values: [{ id, label, count, selected, lang? }] }]` (`lang` marca il nome del
  valore se ripiega su un'altra lingua; `L.langFor( testo, pagina )` in `assets/js/search-logic.js` dà il valore
  dell'attributo, `''` se è la lingua della pagina o non si sa) e `ids` sono gli id di tutti i
  risultati della ricerca (per «Seleziona tutti»).

Una source permette la selezione e lo scarico di più risultati se registra anche `selection` («Seleziona tutti»
compare solo con un testo cercato o almeno un filtro: senza, i risultati sono l'intero catalogo; le caselle delle
righe restano sempre):
`summary( ids, lang )` → testo della barra, e `download( ids, format, signal, onProgress( done, total ) )` →
`Promise<{ content, mime, name, count, missing }>` (`format` è `gpx`, `kml` o `geojson`; `missing` gli id rimasti
fuori).

Una source mostra i risultati anche su una mappa (selettore «Elenco | Mappa» sopra i risultati, vista nell'indirizzo)
se registra `map` (con `points: true` se sulla mappa ci sono punti e non percorsi: cambiano le frasi sotto la mappa):
`collection( ids, lang, signal, onProgress( done, total ), selected )` →
`Promise<{ collection, missing }>`, con `collection` la FeatureCollection da disegnare (proprietà lette dalla mappa:
`strokeColor`, `strokeWidth`, `lineLabel`, `tooltip`, `casing`, `context`, `pointFillColor` e `cluster` per i punti,
`id` per il riquadro al clic e `url`,
l'indirizzo della scheda, che la mappa non apre) e `selected` gli id scelti, e `card( id, lang )` → Card|null, la card che si apre in un riquadro al clic su un elemento della mappa
(senza `card` il clic non fa niente). La mappa prende il posto di elenco e pagine; «Seleziona tutti» e la barra della
selezione restano, e la mappa si ridisegna quando la selezione cambia. Il clic sulla mappa non apre il percorso: apre
il riquadro con la card, che porta alla scheda solo se il percorso ha un indirizzo (`link_template`), e, se la source
permette la selezione, il pulsante «Aggiungi alla selezione» / «Togli dalla selezione» (`aria-pressed`). Una scelta
fatta lì cambia solo i colori della mappa: la vista non si muove e il riquadro resta aperto (`update( …, { keepView,
keepPopup } )`). Nella source `tracks` i percorsi selezionati fra i risultati stanno in
primo piano, con un contorno bianco, e gli altri diventano sfondo tratteggiato blu ardesia (`#5B7A99`, come i
«sentieri collegati» del wireframe di Forestas) con `context: true`: per il componente
vuol dire «sotto le altre e fuori dall'inquadratura», quindi la mappa si inquadra sui selezionati. La source `tracks` la registra quando lo shard è
configurato: ogni percorso nel colore del suo layer nell'app (sotto, «Colori dei layer»), 4px, con il codice lungo
la linea; senza colore del layer rosso `#DE1B0D`. Colore di riserva e spessore si cambiano con la chiave `map_style`
della source (`['color' => …, 'width' => …]`).

Mentre le tracce arrivano la mappa disegna quelle già arrivate, senza cambiare inquadratura (`onProgress( done, total,
partial )` di `map.collection`), e alla fine inquadra tutto una volta: la ricerca di prima non resta mai sulla mappa
mentre il totale è già quello nuovo.

Le tracce per scarico e mappa vengono da `api/ec/track/multiple` con `assets/js/track-api.js`
(`window.wmWpTrackApi`): gruppi di 10 id, perché l'API ne tiene al massimo 10 per richiesta, quattro richieste alla
volta, e in memoria solo geometria, id e codice di ogni traccia già arrivata. Passare dall'elenco alla mappa, o
cambiare un filtro con la mappa aperta, non riscarica niente. Sul dev (10/11) la mappa di tutti i 769 percorsi è 77
richieste, 11,5 MB, circa 7 secondi; dopo, un filtro risponde in 0,3 secondi.

### Template

Si sostituiscono copiandoli in `wp-package/` nel tema: `search.php` (scheletro), `card.php`, `row.php`; per i
dettagli `track.php`, `poi.php` e `detail-unavailable.php`, che ricevono `$detail` (`wmwp_detail_current()`: `type`,
`id`, `lang`, `path`, `name`, `url`, `urls` per lingua, `feature` con il JSON dello shard, le cui chiavi possono mancare)
e aprono e chiudono la pagina con `wmwp_template_header()`/`wmwp_template_footer()` (temi classici e a blocchi). Sul
`body` dei dettagli: `wmwp-detail`, `wmwp-detail-<type>`. Il `track.php` di base mostra anche l'avviso del sentiero e la
percorribilità (`wmwp_track_notice()`, `wmwp_walkability()`), con una resa semplice che il tema sostituisce (oc:9000).
`area.php` è la pagina di un'area di un overlay, con `$area` (oc:9120: vedi «Pagine delle aree»).

Letture dei dati del dettaglio, per i temi (oc:9000; `includes/detail-data.php`, `status.php`, `detail-status.php`):
restituiscono dati, mai markup, e non hanno testi visibili; la grafica e le regole del sito (per esempio quali zone
mostrare) restano al tema. `$properties` sono le `properties` del JSON del dettaglio.

| Funzione | Restituisce |
|---|---|
| `wmwp_text( $value, $lang )` | `{ text, lang }`: testo nella lingua, poi in italiano, poi la prima lingua non vuota; `lang` è la lingua da cui viene (null per un valore senza lingue), per marcare con `lang` un ripiego. Una lista per lingua si unisce con un a capo |
| `wmwp_detail_blocks( $properties, $lang )` | righe dei Blocchi Dettaglio (`config_detail`, blocchi `info`): `{ title, title_lang, content }`, `content` è il valore per lingua (HTML); le righe senza testo si saltano |
| `wmwp_detail_gallery( $properties, $lang )` | foto di `image_gallery`: `{ url, thumbnail, caption, author, credits }` (miniatura 400x200, poi `thumbnail`, poi l'immagine intera) |
| `wmwp_detail_feature_image( $properties, $lang )` | foto principale: `{ url, large, caption, author, credits }` (`large` = 1440x500 o l'immagine intera); null senza foto |
| `wmwp_detail_related_pois( $properties, $lang )` | POI correlati: `{ id, name, type, image, coordinates }`, `type` il primo di `wmwp_detail_poi_types()`, `coordinates` = `[lon, lat]` se la geometria è un punto (per la mappa); l'indirizzo lo aggiunge il tema con `wmwp_detail_url()` |
| `wmwp_detail_stats( $properties )` | `distance` (km), `ascent`, `descent`, `ele_min`, `ele_max` (m), `duration_forward` (minuti); `null` se assente o non numerico |
| `wmwp_detail_places( $properties, $lang, $source )` | zone `where`: `{ identifier, name, admin_level }` (8 comune, 6 provincia, 4 regione, null senza livello); `$source` è `taxonomies` (predefinito) o `taxonomy_where`; i nomi uguali all'identifier non contano |
| `wmwp_detail_poi_types( $properties, $lang )` | tipi del POI: `{ identifier, name, lang }`, dal formato vecchio `taxonomy.poi_type` se il nuovo manca |
| `wmwp_detail_terms( $properties, $family, $lang )` | termini di una tassonomia (`taxonomies.<famiglia>`, per esempio `activity` o `warnings`): `{ identifier, name, lang, icon_name }` nell'ordine del JSON, con il nome com'è nello shard; `icon_name` è '' se il termine non ha un'icona |
| `wmwp_walkability( $properties, $lang )` | percorribilità: `identifier`, `name`, `name_lang`, `level`, `total`, `absent`, `note`, `note_lang`, `updated_at`; la data c'è solo se lo stato l'ha messo una persona (`walkability.user` non null), perché quello dell'import ha la data dell'import |
| `wmwp_track_notice( $properties, $lang )` | avviso del sentiero `{ message, lang, updated_at }`, null se spento (`not_accessible` letto con `FILTER_VALIDATE_BOOLEAN`, come `EcTrack::isNotAccessibleOn()` dello shard) o senza messaggio |
| `wmwp_status_families()`, `wmwp_walkability_taxonomy()`, `wmwp_status_name( $family, $identifier, $lang )` | registro degli stati (filtri sopra) e nome di uno stato nella lingua, `{ text, lang }` |
| `wmwp_status_level( $family, $identifier )` | `{ level, total, known }` per gli indicatori a tacche: `total` è il numero degli stati della famiglia (assenza compresa), `level` la posizione dello stato (da 1); lo stato di assenza, il termine mancante e una famiglia o uno stato sconosciuti valgono 0 (`known` falso per un identifier che il registro non ha: si mostra a parole, senza tacche). Percorribilità: 4 tacche, «Non percorribile» ne accende 2 |

Funzioni dei dettagli per i temi: `wmwp_detail_url( $type, $id, $lang )` (indirizzo dall'indice, '' se l'elemento non
c'è; `$lang` è il codice WPML, es. `en-us`), `wmwp_detail_urls( $type, $id )` (lingua → indirizzo),
`wmwp_detail_url_by_id( $type, $id, $lang )` (come la prima, ma controlla con la chiave stabile che l'id sia ancora
dello stesso elemento e, se serve, ricostruisce l'indice: la usa l'indirizzo per id), `wmwp_detail_source( $type,
$props )` (chiave stabile), `wmwp_detail_print_url( $type, $id, $lang )` (scheda PDF dello shard,
`<shard>/print/ec-track/<id>?lang=<lingua>` o `ec-poi`: '' se la stampa dell'app è spenta, cioè `OPTIONS.ec_pdf_enabled`
del `config.json` non è `true`, o se la copia del `config.json` non c'è; `lang` solo se è fra `LANGUAGES.available`,
altrimenti lo shard risponde 404. La rotta accoda la generazione del PDF: il link va marcato `rel="nofollow"`, e lo
shard esclude `/print/` nel suo `robots.txt`; oc:9018). I `track.php` e `poi.php` di base non hanno il pulsante. Per le richieste allo shard `wmwp_http_json( $url, $timeout, $headers )` restituisce stato
HTTP (0 se la richiesta non arriva), JSON decodificato, risposta e `error` (il messaggio dell'errore di rete, stringa
vuota se una risposta è arrivata; `includes/http.php`). `wmwp_detail_served_stale( string $type = '', int $id = 0 )` dice se
il dettaglio letto è uscito dalla copia (senza argomenti: almeno uno; con tipo e id: quello). Il JS
cerca gli elementi `data-wmwp`. Il `<noscript>` di `search.php` manda alla ricerca di WordPress con `nojs=1`: un tema che
reindirizza `?s=` alla pagina di ricerca non deve farlo quando c'è quel parametro. Una sola ricerca per pagina
(gli id dello scheletro sono fissi). Classi su cui il tema può contare: `wmwp-search`, `wmwp-card`, `wmwp-row`,
`wmwp-card--type-<typeKey>`, `wmwp-row--type-<typeKey>`, `wmwp-badge--<key>`, `wmwp-facet`, `wmwp-search__active` (riga dei
filtri attivi sopra i risultati), `wmwp-chip` (un filtro attivo, togliibile), `wmwp-search__clear-all`, `is-loading`,
`has-filters`, `filters-open`; per la selezione `wmwp-row__select`, `is-selectable` (elenco con le caselle),
`is-selected` (riga scelta), `wmwp-search__select-all`, `wmwp-selection` (barra) con `__top`, `__count`, `__clear`,
`__group`, `__group-label`, `__formats`, `__download`, `__status`, e `has-selection`, `is-downloading` sul
contenitore; per la mappa `wmwp-search__toolbar` (totale e selettore), `wmwp-search__view` (selettore, pulsanti con
`aria-pressed`), `wmwp-search__map` con `__map-canvas` e `__map-note` (avanzamento e inquadratura).

Mappa delle aree, conteggi e POI scelti dal tema (oc:9005): template `area-map.php`, `area-map-card.php`,
`area-map-list.php` (con il commento di versione), shortcode `[wmwp_area_map]` e funzioni `wmwp_area_map()`,
`wmwp_tracks_counts()`, `wmwp_tracks_counts_refresh()`, `wmwp_poi_selection()`, `wmwp_poi_selections_refresh()`,
`wmwp_poi_names()`, `wmwp_app_overlays()`, `wmwp_app_layers_by_id()`, `wmwp_webapp_url()` (vedi le sezioni sopra). Box
della home dell'app (oc:9091): `wmwp_app_home_scrolls()` e `wmwp_app_home_scroll()`.

### WP-CLI

`wp wmwp detail-paths list <percorso>` (o `--type=<track|poi> --key=<chiave della fonte>` / `--id=<id>`) mostra a quale
elemento appartiene un percorso dello storico, o i percorsi di un elemento. `wp wmwp detail-paths forget <percorso>
[--lang=<lingua>]` lo libera: toglie le sue righe, rimette in gioco gli omonimi e ricostruisce l'indice, così il
percorso va all'elemento che oggi porta quel nome e i percorsi di prima degli omonimi portano con un 301 a quelli nuovi.
Serve alle correzioni a mano: con le regole dello storico un nome corretto su un altro elemento lascia quest'ultimo con
il suffisso (oc:8983).

`wp wmwp tracks-copy load <file>` riempie la copia delle tracce delle griglie da una risposta salvata dell'API
Elasticsearch (per provare in locale con i dati di un altro ambiente), `wp wmwp tracks-copy refresh` la ricarica dallo
shard collegato con un rebuild dell'indice; il rebuild orario la riscrive comunque (oc:9003).

`wp wmwp page-cache on|off|clear|status` accende, spegne, svuota la cache delle pagine e ne mostra lo stato (`--format=json` per uno
script): gli stessi pulsanti del pannello, vedi «Cache delle pagine» (oc:9252).

## Mappa

Un componente solo per tutto il sito (ricerca, dettaglio di track, POI, layer): il componente `FeatureCollectionMap`
di [wm-package](https://github.com/webmappsrl/wm-package) (`src/Nova/Fields/FeatureCollectionMap`, Vue 3 e
OpenLayers 9), lo stesso del campo Nova, compilato com'è in `assets/dist/wp-package-map.js` e `.css` (800 KB, 240 KB
compressi). Il file compilato è versionato: WordPress non ha bisogno di Node. Come si ricompila e come si porta a un
commit più recente di wm-package: [map/README.md](map/README.md).

Si usa in quattro modi:

- **Ricerca e griglie:** la vista «Mappa» (sopra, e «Vista mappa» in «Griglie»). Il file della mappa si carica solo al primo passaggio alla vista.
- **Shortcode `[wmwp_map]`:** `tracks="343,250"` (id delle tracce dello shard, lette da `api/ec/track/multiple`)
  oppure `geojson="https://…/api/ec/poi/12.geojson"` (un GeoJSON qualsiasi); `height` in pixel (420), `label` per
  gli screen reader («Map»). Senza dati, o con le tracce ma senza shard configurato, non stampa niente.
- **Mappa del dettaglio, da PHP:** `wmwp_map( [ 'tracks' => [...], 'points' => [...], 'height' => 460, 'label' => '…' ] )`
  restituisce il contenitore della mappa (oc:8969). Ogni traccia è `[ 'id', 'color', 'width', 'dash', 'context',
  'label', 'tooltip', 'url', 'ends' ]`: `context` la disegna sotto le altre e fuori dall'inquadratura, `dash` la
  tratteggia, `label` è il testo lungo la linea, `url` la scheda che si apre al clic, `ends` (`true` o `[ 'start' =>
  '…', 'end' => '…' ]`, le etichette del tooltip; di base «Partenza» e «Arrivo» tradotte) mette un cerchio verde
  all'inizio e una bandiera a scacchi alla fine, come la mappa di GeoHub dei siti Drupal; in un anello solo la
  partenza: l'anello lo dice `roundtrip` della traccia, e senza quel campo la fine entro 50 m dall'inizio. I due segni hanno raggio 15, come il cerchio di GeoHub e più dei punti
  (raggio 9): un punto sopra lascia vedere l'anello intorno. Ogni punto è `[ 'coordinates' => [ lon,
  lat ], 'color', 'number', 'tooltip', 'url' ]`: con `number` il punto è più grande e porta il numero al centro, per
  legarlo alla legenda che stampa il tema. Le geometrie delle tracce si leggono da `api/ec/track/multiple`; i colori
  validi sono esadecimali o rgb()/rgba(), gli indirizzi solo http(s). Senza tracce né punti, ''. In JS la stessa
  composizione è `wmWpTrackMap.detail( features, { tracks, points } )`.
- **JavaScript:** si accoda `wmwp-map` (script e stile registrati da `includes/map.php`), poi
  `window.wmWpMap.mount( element, options )` → `{ update( geojson, { keepView, keepPopup } ), destroy() }`; `update()`
  inquadra i dati nuovi, con `keepView: true` lascia la vista dov'è (per disegnare i dati man mano che arrivano), con
  `keepPopup: true` lascia aperto il riquadro. `options`: `geojson`
  (FeatureCollection) o `url`, `height` (420), `padding` (40, margine dell'inquadratura), `slopeChart` (profilo
  altimetrico al clic su una linea, `false`), `onFeatureClick( properties )`, `onReady( { map, features } )` (`map`
  è la `Map` di OpenLayers), `fullScreen` (pulsante «schermo intero» sotto i +/−, `false`), `popup( properties, list )` →
  elemento da mostrare in un riquadro sul punto cliccato di una feature con `id` (si chiude con il pulsante, con Esc, con
  un clic fuori o a ogni `update()`; `list` ha le properties di tutto ciò che sta sotto il clic, sotto «Punti
  raggruppati»), `bounds` (`[ovest, sud, est, nord]`, il riquadro dell'app), `labels: { zoomIn, zoomOut, fullScreen, exitFullScreen, closePopup, keyboard }`
  (nomi dei pulsanti nella lingua della pagina; `keyboard` è il nome della mappa quando prende il focus, con i tasti),
  `tiles: { url, maxZoom, attributions, viewMaxZoom }` (carta di base al posto di OpenStreetMap). Ricerca e shortcode
  accendono lo schermo intero.
- **Accessibilità della mappa** (WCAG 2.1 AA, aggiunta dal wrapper perché il componente non la ha): la mappa prende il
  focus con Tab (`tabindex="0"`, `role="application"`, attributo `data-wmwp-map-surface`), si sposta con le frecce e
  si ingrandisce con + e −; la tooltip al passaggio del mouse si chiude con Esc e resta mentre il puntatore ci passa
  sopra (`data-wmwp-map-tooltip`). Il colore del contorno del focus è la variabile CSS `--wmwp-focus`.

**Punti raggruppati** (oc:9211). I Point con `cluster: true` nelle properties li disegna un layer del plugin e non il
componente, che non li raggruppa: quelli entro 60 pixel, la distanza delle app, diventano un cerchio con il loro numero.
Con `popup`, il clic su un cerchio avvicina la mappa ai suoi punti (senza animazione con `prefers-reduced-motion`); se i
punti non si dividono nemmeno al massimo ingrandimento, `popup` riceve in `list` tutti i loro dati, e la ricerca mostra
una card sotto l'altra. Linee e punti senza `cluster` (mappe dei percorsi e delle schede) restano al componente. La mappa
si inquadra sui punti dentro `bounds`, che la ricerca prende da `MAP.bbox` del `config.json`, come le app: un punto con
latitudine e longitudine scambiate resta sulla mappa, ma non la allarga a un altro continente. `update()` dà il numero dei
punti rimasti fuori, e la ricerca lo scrive nella nota («Fuori dalla vista: 1 punto di interesse»).

**Requisito per il tema:** la classe `screen-reader-text` (testo per gli screen reader, nascosto alla vista), che i
temi WordPress definiscono di solito (Impreza in `common/css/base/_general.css`). Il plugin la usa per la `legend` dei
formati e per il numero dei filtri letto con il nome («, 34 percorsi»): un tema senza la mostrerebbe accanto al
numero. Il plugin non ha ancora un foglio di stile della ricerca; quando ci sarà (grafica di base), la porterà lui.

**Carta di base.** Ricerca e shortcode usano la prima carta di `MAP.tiles` del `config.json` dell'app configurata
(`<awsApi>/<app id>/config.json`), la stessa che la webapp mostra per prima: per Forestas
la carta Webmapp, `https://api.webmapp.it/tiles/{z}/{x}/{y}.png`, con «© Webmapp © OpenStreetMap». Le tile Webmapp
arrivano allo zoom 16 (il 17 risponde 404): oltre si ingrandiscono, e la vista si ferma al `MAP.maxZoom` dell'app. Il
`config.json` lo controlla la prima pagina del front-end che lo usa, con la richiesta condizionale e al più 3 secondi,
e mappa e ricerca leggono la stessa copia (`wmwp_app_config()`, oc:9018, oc:9128). Senza copia (sito appena
installato, prima della prima pagina) resta OpenStreetMap; se lo shard non risponde resta l'ultima copia buona. Il tema cambia la carta con il filter **`wp_package_map_tiles`**
(`['url' => …, 'maxZoom' => …, 'attributions' => …, 'viewMaxZoom' => …]`, o `[]` per OpenStreetMap); per una carta
diversa da quella Webmapp l'attribuzione la scrive il tema.

**Colori dei layer.** Dallo stesso `config.json` il plugin legge i colori dei layer dell'app (`MAP.layers[].style.color`,
nell'ordine dell'app), con cui la webapp disegna le tracce: per Forestas Sentieri `#de1b0d`, Itinerari `#608d0d`,
Cammini `#1a416f`, Sentieri Accessibili `#e100ff`. Ogni traccia prende il suo `strokeColor` se non è vuoto, altrimenti
il colore del primo layer colorato a cui appartiene, nell'ordine dell'app (`properties.layers`, che
`api/ec/track/multiple` restituisce). Non è la regola delle app (map-core usa il primo layer della traccia e, senza
colore, il rosso di default): su Forestas il primo layer è quasi sempre un'area catastale senza colore (oc:9018). Il tema li cambia, o ne cambia l'ordine, con
il filter **`wp_package_map_layer_colors`** (`[['id' => 11, 'color' => '#de1b0d'], …]`).

Lo stile viene dalle `properties` di ogni feature: linee `strokeColor`, `strokeWidth`, `strokeDash`, `lineLabel`
(etichetta lungo la linea), punti `pointFillColor`, `pointStrokeColor`, `pointRadius`, e `tooltip` (o `name`) al
passaggio del mouse; l'elenco completo è nel README del componente in wm-package. La mappa inquadra i dati a ogni
`update()`.

Limiti del componente usato com'è (modifiche possibili in wm-package, che è condiviso con Nova): base OpenStreetMap
fissa (qui sostituita da fuori, `tiles`), testo «Caricamento mappa...» solo in italiano (qui nascosto), popup
predefinito con le classi di Nova (qui non si usa: il clic lo decide `onFeatureClick`), etichette delle linee nel
colore della linea.

## Pagine di dettaglio

Ogni traccia e ogni POI dello shard ha una pagina, senza post in WordPress: l'indirizzo `/<base>/<slug>/` (con WPML
`/en/<base>/<slug>/`) si risolve con un indice costruito dalla lista delle tracce dell'API Elasticsearch e da
`pois.geojson`, e il JSON del dettaglio si legge **a ogni visita** (oc:9128; oc:8969 per il resto, il perché delle
scelte e la loro storia in [docs/knowledge/8969-…](docs/knowledge/8969-pagine-di-dettaglio-di-percorsi-e-punti-di-interesse-sul-sito-wordpress.md)):

- **traccia**: il file pubblicato dallo shard, `<awsApi>/tracks/<id>.json`, con l'`awsApi` che `environment.ts` dà
  per lo shard scelto. Il plugin non distingue gli ambienti: qualunque cosa ci sia dietro quell'indirizzo (S3, o il
  MinIO dietro il dominio dello shard), la logica è la stessa. È lo stesso JSON di `api/ec/track/<id>`, che lo shard
  prende da lì, ma non passa da Laravel. La richiesta è condizionale (`If-None-Match` con l'ETag, se manca `If-Modified-Since`):
  con il 304 si riusa il JSON già letto, senza scaricarlo. Se il file non c'è ancora (traccia appena creata), o
  `awsApi` manca, si legge `api/ec/track/<id>`;
- **POI**: `api/ec/poi/<id>` dello shard, che costruisce il dettaglio a ogni chiamata (un file per POI non esiste).

File e API passano da `wmwp_live_get()`: nelle pagine il timeout è di 3 secondi, con il tempo in tutto per host delle
letture dalla pagina, e un host che non ha risposto non si richiama nella stessa richiesta (con la versione `v1` il
file senza versione non si chiede, si passa all'API). Fuori dalle pagine, nelle letture dell'indice del cron e da
WP-CLI, il timeout resta `WMWP_DETAIL_TIMEOUT` (5 secondi).

Una modifica nel backend si vede alla visita dopo (oc:9128). Nella stessa richiesta la fonte si legge una volta: una
seconda lettura dello stesso dettaglio, anche con `$fresh = true`, riusa la risposta (la memoria della richiesta tiene
al più 8 dettagli, `WMWP_DETAIL_MEMO_MAX`, così il giro delle letture dell'indice non tiene in memoria cento
geometrie). Il JSON resta salvato 6 ore per la richiesta condizionale e per la copia quando la fonte non risponde. Un
errore senza copia non va in cache: la visita successiva richiama la fonte. Se lo shard non risponde e c'è già una copia, la pagina esce dalla copia invece del 503 (oc:8990): vedi
«Copia quando lo shard non risponde». `aws_api` si può cambiare con il filtro
`wmwp_api_urls`, come gli altri indirizzi, e lo usa solo il server.

**Copia quando lo shard non risponde** (oc:8990). Se la richiesta del JSON di una traccia o di un POI fallisce (codice
diverso da 200, 304 e 404: errore di rete, timeout, 401/403, 5xx o risposta che non è un dettaglio) e in cache c'è già una copia, la pagina esce dalla copia con 200
invece del 503. La copia dura almeno un'ora e al massimo 6 ore dall'ultimo controllo riuscito. Cosa succede:

- la risposta porta l'header `X-WMWP-Stale: 1` e `nocache_headers()`, così una cache di pagina o una CDN non tiene la
  pagina vecchia oltre il guasto;
- lo shard si richiama alla visita dopo, al più una volta per richiesta;
- il filtro `wmwp_detail_stale_if_error` (predefinito `true`) la spegne; `wmwp_detail_served_stale()` dice se un
  dettaglio è uscito dalla copia;
- senza copia il 503 resta com'era; il 404 dell'API `api/ec/<tipo>/<id>` resta 404 e cancella la copia, così non esce più nemmeno al
  guasto successivo (il 404 del solo file su AWS non la cancella: è uno dei motivi del ripiego);
- con `$fresh = true` (rilettura dopo un indirizzo che non torna) e in `wmwp_detail_url_by_id()` la copia non si usa:
  il comportamento è quello di prima; nella stessa richiesta la lettura fresca non richiama la fonte che non ha
  risposto;
- nel log di PHP: `[wp-package] dettaglio <tipo> <id> dalla copia, fonte non raggiungibile: <motivo>`, `… 503, nessuna
  copia: <motivo>` e `… 503, copia non usata: <motivo>` (copia presente ma `$fresh` o filtro spento).

**Webapp dello shard.** `wmwp_webapp_url()` restituisce l'indirizzo della webapp dello shard e dell'app configurati,
con la barra finale: quello scritto nelle impostazioni («Webapp», opzione `wmwp_webapp_url`), altrimenti il dominio
proprio dichiarato nei `redirects` di `environment.ts` per quello shard e quell'app, altrimenti
`https://<app ID>.<shard>.webmapp.it/` (es. `https://1.forestasdev.webmapp.it/`); il filtro `wmwp_webapp_url` lo può
cambiare. `wmwp_webapp_url( 'track', $id )` e `( 'poi', $id )` aprono la mappa su quell'elemento (`#/map?track=<id>`,
`#/map?poi=<id>`, id dello shard); `( 'layer', $id )` apre la mappa con quel layer (`#/map?layer=<id>`, parametro
`layer` dell'url-handler di wm-core). Un altro tipo o un id non valido danno l'indirizzo della mappa. I `redirects` si leggono con gli shard e restano in cache un giorno (oc:8969).

**Icone del set dello shard.** `wmwp_icon_svg( $nome )` restituisce l'SVG di un'icona del set IcoMoon dello shard,
`<awsApi>/json/icons.json` (lo stesso di Nova e dell'app, caricato da `/icons-upload`), decorativo e con il colore del
testo; '' se il nome non c'è. Il nome di solito è `icon_name` di un termine nel JSON del dettaglio. Il set (circa 1 MB)
si scarica intero solo per un nome mai chiesto, una volta per richiesta; gli SVG dei nomi già chiesti stanno nel
transient `wmwp_icons_v2`, con i validatori del set e la versione del plugin (oc:8969, oc:9128). La prima icona di una
pagina del front-end controlla il set con la richiesta condizionale: con il 304 la copia resta, con il 200 gli SVG di
tutti i nomi si ricalcolano. Una copia di un'altra versione del plugin vale come mancante, così un rilascio che cambia
gli SVG vale dalla prima pagina; se il set non risponde il nome resta senza icona e non entra nella copia.

- **Base**, per tracce e POI, nelle impostazioni «WP Package»: dal tipo (per le tracce il nome del termine della
  famiglia indicata dal filtro `wmwp_track_kind_taxonomy`, per i POI del `poi-type`, nella lingua; `track`/`poi` se
  manca, e per le tracce senza filtro è sempre `track`) oppure, con «Indirizzo sotto una pagina», il percorso della pagina scelta.
  Le opzioni sono `wmwp_detail_tracks_use_page`, `wmwp_detail_tracks_page`, `wmwp_detail_pois_use_page`,
  `wmwp_detail_pois_page`: un tema le impone con `pre_option_<nome>`.
- **Slug**: il nome nella lingua della pagina (italiano se manca) passato in `sanitize_title`. Fra i doppioni nella
  stessa base e lingua chi ha già il percorso lo tiene, e gli altri prendono `-2`, `-3`… in ordine di chiave: prima la
  chiave della fonte (filtro `wmwp_detail_source`) numerica in ordine crescente, poi quella testuale, poi gli elementi
  con il solo id. Una chiave della fonte ripetuta (due elementi con lo stesso valore) resta all'id più basso; gli altri
  elementi contano come senza chiave. Il risultato non dipende dall'ordine in cui gli elementi arrivano dall'API e,
  con lo storico, un omonimo nuovo non toglie l'indirizzo a chi c'era (oc:8983). L'indice ricorda il suffisso dato a
  ogni elemento (`suffixes`): il controllo del nome accetta quello e nessun altro.
- **Storico dei percorsi** (oc:8983): tabella `{prefix}wmwp_detail_paths`, una riga per lingua e percorso con
  l'elemento a cui è stato dato (tipo e chiave: la chiave della fonte se c'è, altrimenti l'id). Un percorso resta
  dell'elemento a cui è stato dato finché quell'elemento esiste: dopo una rinomina, una traduzione del nome o un cambio
  di base il percorso vecchio porta con un 301 a quello attuale anche dopo che l'indice è stato ricostruito, e non va a
  nessun altro elemento; quando l'elemento non c'è più dà 404 e torna libero per un elemento nuovo con quel nome.
  Cambia solo con un indice accettato: righe con l'id dimenticate, primo giro e percorsi nuovi si scrivono dopo i
  controlli, e solo le righe che cambiano. Due protezioni: un indice in cui, fra gli elementi presenti anche
  nell'indice precedente che avevano la chiave della fonte, meno della metà ce l'ha ancora (API che hanno smesso di
  darla) si scarta sempre, mentre cancellazioni e aggiunte le giudica il controllo sui conteggi; quando, per un tipo,
  più della metà degli elementi con la chiave della fonte cambia id (shard svuotato e ricaricato, come il reset di dev
  e UAT) le righe registrate con l'id di quel tipo si dimenticano. Se lo storico c'è ma non si legge, resta l'indice di
  prima. I controlli usano l'ultimo indice buono anche quando cambia la configurazione delle basi. La tabella si crea e
  si aggiorna da sola (`dbDelta()`, versione dello schema in `wmwp_detail_paths_db_version`, anche quando il plugin si
  aggiorna sostituendo i file); se non si può creare il plugin funziona senza storico e riprova dopo un'ora. La
  disattivazione la lascia, l'eliminazione del plugin (e, in multisite, quella di un sito) la cancella. Al primo giro
  i percorsi dell'indice esistente entrano nello storico come non attuali: i doppioni della 0.2.0 (`-<chiave>`) si
  ricalcolano e portano con un 301 a quelli nuovi.
- **Risposte**: 200; 301 se lo slug è di un'altra lingua, la base è cambiata o l'elemento è stato rinominato; 404 se
  l'indirizzo non c'è o la fonte dice che l'elemento non c'è più (prima l'indice si ricostruisce una volta, al massimo
  ogni 5 minuti); 503 con `Retry-After` solo se la fonte non risponde e non c'è una copia in cache; con la copia, 200 con `X-WMWP-Stale: 1` e header no-cache (oc:8990). Un percorso si cerca
  nell'indice della lingua chiesta, poi nello storico, poi nell'indice delle altre lingue, poi con il ripiego per slug,
  che vale solo per i percorsi che lo storico non conosce. Prima di stampare si
  controlla che l'id porti ancora all'elemento chiesto: la chiave stabile, se c'è nel dettaglio e nell'indice (una
  traccia rinominata resta lei, una omonima che ha preso il suo id no); altrimenti lo slug del nome. Il dettaglio di un
  POI non ha il nome, che viene dall'indice. Il ripiego per slug (base cambiata) resta fra i tipi della base chiesta.
- **Indice**: transient `wmwp_detail_index` (2 ore, letto una volta per richiesta) più l'ultimo buono in
  `wmwp_detail_index_last`; un evento cron (`wmwp_detail_refresh_index`) lo rifà ogni ora, così di solito la
  ricostruzione non la paga un visitatore. Non si salva mai vuoto, e un tipo che cala sotto la metà si scarta per due
  volte di fila (alla terza si accetta). `pois.geojson` arriva dal bucket dello shard con la richiesta condizionale
  (copia compressa `wmwp_detail_pois_copy_v1`, oc:9128). Il JSON di ogni dettaglio resta in cache 6 ore per la
  richiesta condizionale; con il 304 non si riscrive (si riscrive solo quando alla copia resta meno di un'ora, quindi
  dopo l'ultima lettura riuscita la copia dura almeno un'ora e al massimo 6). Gli errori non entrano in cache, ma una copia già presente si serve quando lo shard non risponde
  (oc:8990).
- **Regola di rewrite**: `<base>/<slug>` tranne feed, embed, trackback e pagine dei commenti della pagina base, che
  restano a WordPress; i nomi riservati di WordPress (`feed`, `page`, `search`…) non diventano basi.
- **Indirizzo per id**: `?wmwp_detail=<track|poi>&wmwp_id=<id>` manda con un 302 (la destinazione cambia con una
  rinomina o un reset) al dettaglio nella lingua della richiesta, dopo aver controllato con la chiave stabile che l'id
  sia ancora dello stesso elemento: un id nuovo o passato a un altro elemento ricostruisce l'indice una volta; è il `link_template` predefinito della source `tracks` (`wmwp_detail_link_template()`), quindi righe,
  card e card della mappa della ricerca portano al dettaglio. Le card delle griglie hanno l'indirizzo diretto (oc:9263).
- **SEO**, con il solo core: titolo, `description`, Open Graph e canonical stampati dal plugin; con Impreza i dati
  vanno nei suoi `us_meta_tags`/`us_rel_canonical`, con Yoast o Rank Math i loro meta si tolgono sui dettagli. Con
  WPML: `hreflang` (li stampa il plugin: WPML lo fa solo per i post) e selettore di lingua sullo stesso elemento.
- **Sitemap**: provider `wmwpdetail` nella sitemap del core, sottotipi `track` e `poi`, ogni elemento in ogni lingua
  (solo con `blog_public = 1`); con le pagine delle aree anche il sottotipo `area` (oc:9120).
- **Rewrite**: regole per le sole basi in uso, quelle dell'indice e quelle dello storico (così i percorsi vecchi di una
  base rinominata arrivano ancora al plugin), rigenerate quando l'elenco delle basi cambia; una pagina vera con lo
  stesso percorso la serve WordPress.

**Elenco di termini con le icone** (oc:9237). `wmwp_term_list( $termini, $lingua, $classe, $id_titolo )` dà l'HTML di un elenco, una
riga per termine; '' senza termini. I termini sono quelli di `wmwp_detail_terms()`, e il tema può prima ritoccarne i nomi:

```php
$terms = wmwp_detail_terms( $properties, 'warnings', $lang );
echo wmwp_term_list( $terms, $lang, 'my-warnings', 'my-warnings-title' );
```

- **Markup:** `ul.wmwp-terms`, `li.wmwp-terms__item`, `span.wmwp-terms__icon` con l'SVG e `span.wmwp-terms__name`.
- **Icona:** se manca, o il set non ce l'ha, `wmwp-terms__icon` resta vuoto. Il plugin non ne sceglie un'altra.
- **Accessibilità:** l'elenco si annuncia anche senza punti, le icone sono mute, un nome che viene da un'altra lingua ha il suo
  `lang`. Il quarto argomento è l'id del titolo che dà il nome all'elenco.
- **Al tema restano** colori, misure e titolo. L'SVG non ha una misura sua: senza CSS ogni icona occupa tutta la larghezza che
  trova, quindi larghezza e altezza di `.wmwp-terms__icon svg` vanno date.
- Le due funzioni ci sono dalla 0.16.0: un tema che può trovare un plugin più vecchio controlla
  `function_exists( 'wmwp_term_list' )`.

## Traduzioni

Testi di base in inglese, traduzione italiana in `languages/`. Per rigenerarle con WP-CLI:
`wp i18n make-pot . languages/wp-package.pot --domain=wp-package --exclude=tests,map,assets/dist`, poi il `.po`,
`wp i18n make-mo languages` e `wp i18n make-json languages --no-purge` (i `.json` sono le traduzioni del JS).

## Test

`node --test tests/js/*.test.js` prova la logica pura della ricerca (slider compresi), la source `tracks`, la source delle griglie
(`source-grid-tracks.test.js`) e la source `pois` (`source-pois.test.js`; in una finestra finta, con
l'API finta), il calcolo dei punti raggruppati (`map-clusters.test.js`, su `map/src/clusters.js`), le tracce da `api/ec/track/multiple` (con un fetch finto), le tracce per la mappa, la conversione in
GPX, KML e GeoJSON, il pulsante «Credits foto» e la card della mappa delle aree (`photo-credits.test.js` e
`area-map.test.js`, sul DOM finto di `tests/js/fake-dom.js`) (Node 18 o successivo; con Node 22 `node --test tests/js/` senza `*.test.js` non trova i file).
Con WP-CLI, dalla cartella di WordPress: `wp eval-file <plugin>/tests/php/shards-fallback.php` prova la
configurazione degli shard con wm-types che non risponde, `map-tiles.php` la carta di base e i colori dei layer letti
dal `config.json` dell'app (risposte finte), `search-params.php` i nomi dei parametri e delle chiavi dei filtri che
non possono essere query var di WordPress, `detail-index.php`, `detail-base.php`, `detail-cache.php`, `detail-aws.php`, `icons.php`, `map-detail.php`, `webapp-url.php`,
`detail-route.php`, `detail-render.php`, `detail-seo.php`, `detail-sitemap.php`, `detail-history.php` le pagine di
dettaglio (slug, basi, cache dell'indice con lo shard finto, risoluzione e redirect, controllo dell'elemento, meta,
sitemap e hreflang, storico dei percorsi); `detail-data.php` le letture dei dati del dettaglio, `term-list.php`
l'elenco HTML dei termini con le icone (oc:9237), `detail-kind.php` il
tipo delle tracce dal filtro `wmwp_track_kind_taxonomy` (base e indice), `detail-status.php` percorribilità e avviso,
`status.php` il registro degli stati e le tacche, `search-pois.php` la source dei POI (copia e rotta `wmwp/v1/pois`),
`tracks-copy.php` la copia delle tracce delle griglie, `tracks-route.php` la ricerca sulla copia e la rotta
`wmwp/v1/tracks`, `grid-render.php` gli shortcode delle griglie (prima pagina dal server),
`live.php` le letture dalla pagina (una volta per richiesta, lucchetto, host che non risponde, 3 secondi in tutto per
host, richieste in parallelo vere sui file di prova serviti dal sito; oc:9128),
`app-config.php` il `config.json` letto dalla pagina con la richiesta condizionale e i box `horizontal_scroll` della
`HOME`, `app-filters.php` i
filtri dal `config.json`, `app-overlays.php`
aree degli overlay e appartenenza dei POI, `area-map-paths.php` e `area-map-render.php` la mappa delle aree, `rich-text.php` i testi scritti con l'editor del catasto, `photo-credits.php` il pulsante «Credits foto»,
`tracks-counts.php` i conteggi della copia, `poi-selections.php` i POI scelti dal tema (oc:9005), `detail-legacy.php` gli indirizzi vecchi nello storico, `detail-print.php`
l'indirizzo della scheda PDF (oc:9018), `area-pages-rows.php`, `area-pages-route.php` e `area-pages-seo.php` le pagine
delle aree (righe e pannello, indirizzi e risposte, meta, lingue e sitemap; oc:9120), con i dati di prova di
`area-pages-fixture.php`, che usa anche `grid-render.php` per la griglia fissata su un'area: girano sul sito vero,
creano una pagina base di prova e scrivono le option di `config.json`, overlay e copia delle tracce, e alla fine (anche
con un errore) cancellano la pagina e rimettono le option com'erano.
`page-cache-request.php` (richiesta e chiave), `page-cache-store.php` (copie, scadenze, pulizia, controllo dei file e del database),
`page-cache-watch.php` (cosa svuota), `page-cache-sources.php` (dati dello shard), `page-cache-http.php` (pagine vere e finte dalla
copia) e `page-cache-panel.php` (interruttore, riquadro, comando) provano la cache delle pagine (oc:9252). Gli ultimi tre fanno richieste
vere al sito e misurano dei tempi: vanno lanciati uno alla volta. `page-cache-http.php` e `page-cache-panel.php` chiedono `WP_CACHE` in
`wp-config.php`.
I test che toccano l'indice (`detail-aws`, `detail-base`, `detail-cache`, `detail-history`, `detail-index`, `detail-legacy`,
`detail-render`, `detail-route`, `detail-seo`, `detail-sitemap` e `search-pois.php`) girano sul sito vero e includono
`history-sandbox.php`, che fa usare allo storico una tabella di prova cancellata alla fine, anche se il test si
interrompe, così le righe di prova non riservano percorsi agli elementi veri. Un test che scrive option vere (copia
del `config.json`, overlay e loro validatori, stato dell'indice, conteggi delle tracce, copia di `pois.geojson`) le
rimette com'erano anche se si interrompe con un errore, con
`set_exception_handler`: con un errore fatale WordPress chiude il processo prima delle funzioni di shutdown, e il sito
resterebbe sui dati di prova (oc:9018); `detail-data.php`, `detail-kind.php` e
`detail-status.php` non la includono. Test e sorgente della mappa restano fuori dall'archivio del repo
(`.gitattributes`).
I test PHP partono solo con la variabile d'ambiente `WMWP_LOCAL_TESTS=1`, che imposta solo l'ambiente locale (per
Forestas `compose.local.yml` di wp-forestas): senza, scrivono «FAIL: test non lanciato…» ed escono con 1, così su un
server non toccano le option vere del sito (oc:9128). Un test nuovo copia il blocco iniziale di un test esistente.
`area-pages-fixture.php` e `history-sandbox.php` non sono test: lanciati da soli con `wp eval-file` si fermano, perché
scriverebbero i dati di prova senza rimetterli.
