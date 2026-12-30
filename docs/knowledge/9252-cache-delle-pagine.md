# Cache delle pagine

> Lavoro d'origine: oc:9252. Artefatti in `docs/features/9252-sito-wordpress-mettere-in-cache-le-pagine/`. L'uso (cosa serve,
> intestazioni e motivi, cosa dichiara il tema) è nel `README.md`, «Cache delle pagine». Qui ci sono i fatti che dal codice non si
> vedono subito.

## Come funziona oggi

- **Due momenti, due pezzi.** Una pagina pronta la serve `wp-content/advanced-cache.php` con il motore (`page-cache-engine.php`),
  prima che WordPress parta: lì non ci sono funzioni di WordPress né del tema. Una pagina da salvare la calcola WordPress come sempre,
  e `page-cache-watch.php` ne ricorda i dati dello shard, le impostazioni e i dati temporanei letti.
- **Cosa è cambiato lo dice la scrittura nel database**, vista con il filtro `query` di `$wpdb`, non un elenco di salvataggi. Una
  scrittura che conta cambia un numero, la «generazione», e tutte le copie di prima non valgono più.
- **Di un inserimento conta solo la tabella in cui scrive.** Un plugin può riempire una sua tabella leggendo quelle di WordPress
  (`INSERT … SELECT`): i nomi che vengono dopo sono solo letti. Se la query ha una forma che non si riconosce, si guarda tutta.
- **Una revisione o una bozza vuota che WordPress cancella si riconosce prima**, dall'hook `before_delete_post`: le query dopo hanno solo un
  numero, e sembrerebbero la cancellazione di un contenuto vero. Il numero annotato si toglie appena la cancellazione è finita, perché
  un'importazione può riusarlo.
- **Chi scrive fuori da WordPress si vede dal controllo**, al massimo una volta al minuto: una connessione propria confronta l'impronta
  delle sole tabelle e impostazioni da cui nascono le pagine. Le impostazioni che contano il plugin le impara da ciò che le pagine
  leggono.
- **I dati dello shard si controllano per impronta**: l'ETag, o il contenuto se l'ETag manca. Non contano l'ora in cui una risposta
  è stata generata né i millisecondi impiegati da Elasticsearch (`took`), diversi a ogni risposta. Un 403, 404 o 410 è una risposta: la
  pagina vale finché lo shard risponde così.
- **Chi legge un dato da una copia del sito deve dichiararlo** (`wmwp_page_cache_source()`): le richieste con `wp_remote_get()` si vedono
  da sole, una copia letta da un'impostazione no.
- **Una copia del sito più vecchia di ciò che ha visto il controllo va rinnovata nella stessa pagina**, altrimenti la pagina nasce già
  superata e si ricalcola a ogni visita. Per il `config.json` lo fa `wmwp_app_config_follow()`: ogni pagina lo legge all'avvio, prima del
  momento in cui può rinnovarlo. Un tema che tiene una sua copia usa `wmwp_page_cache_is_outdated()` o
  `wmwp_page_cache_source_state()`.
- **Una copia superata resta sul disco un giro di pulizia in più**: la riceve chi arriva mentre un'altra visita calcola quella nuova. Nel
  file del lucchetto chi calcola scrive la chiave della pagina e l'ora, e le toglie quando il risultato è scritto: dopo un calcolo
  interrotto, o una copia che non si è potuta scrivere, resta l'ora del primo, così i 10 secondi non ripartono. Il file `hide` contiene un
  segno che ogni copia porta con sé: cambiandolo, le copie di prima non si mostrano più a nessuno. Lo cambiano «Svuota la cache»,
  l'accensione e una scrittura che toglie un contenuto dal sito (`wmwp_page_cache_query_hides()`).
- **Le pagine da tenere pronte le chiede WP-Cron al server stesso**, con l'host e il protocollo della sua richiesta: la copia è quella
  che riceverà un visitatore. Da WP-CLI non si preparano, perché lì host e protocollo non ci sono.
- **Dopo l'accensione la cache può svuotarsi una volta in più**: la prima volta che un dato temporaneo usato da tutte le pagine si
  riscrive, il plugin non ne conosce ancora il valore e nel dubbio ricalcola.

## Perché così

- **Una cache nostra e non un plugin già pronto:** le pagine nascono da WordPress e dallo shard, e un plugin generico sa solo del primo.
  Con lo shard o mostrerebbe dati vecchi, o durerebbe così poco da non servire.
- **Il filtro `query` e non gli hook dei salvataggi:** su undici modifiche provate dal pannello (ordine delle slide, footer, opzioni del
  tema, traduzioni…) `save_post` parte per una sola. Il filtro le vede tutte, anche quelle di un plugin aggiunto domani.
- **Nel dubbio si svuota:** una pagina calcolata in più costa meno di una pagina vecchia. Le eccezioni sono scritte per nome, e il
  riquadro del pannello dice quale scrittura ha svuotato la cache, e quante volte nell'ultima ora. Restano così anche due casi che
  svuotano senza che una pagina cambi: la categoria assegnata a una bozza nuova, e le schermate di amministrazione in cui un plugin
  riscrive le sue impostazioni appena si aprono.
- **Le visite non si contano nel plugin:** sarebbe una scrittura per ogni pagina servita. Le conta il registro del server web, con le
  intestazioni `X-WMWP-Cache` (README).
- **Con lo shard fermo le copie restano, fino alla loro durata massima:** aspetta una visita sola per host, 2 secondi al massimo. Dopo, le
  pagine si ricalcolano con le copie dei dati che il sito tiene per conto suo: gli elenchi si salvano di nuovo; le schede di sentieri e POI
  già aperte escono uguali ma si calcolano a ogni visita, finché dura la copia dei loro dati (da 1 a 6 ore dall'ultima lettura riuscita).
  Poi danno 503, come quelle mai aperte e come senza cache.
- **Una pagina a cui manca un dato non si salva:** altrimenti un errore di un momento resterebbe per tutti.
- **Una durata massima, di base un'ora, anche se niente è cambiato:** è la rete sotto ai controlli. Se uno non vedesse una modifica, la
  pagina vecchia durerebbe un'ora e non un giorno. Si sceglie nel riquadro perché dipende da quanto ci si fida dei controlli, e si può
  allungare quando hanno dato prova di sé. Non la decide il tema: il pannello direbbe una cosa e il sito ne farebbe un'altra. Il prezzo è
  qualche calcolo in più: su un giorno di visite vere di un sito con migliaia di indirizzi, quasi tutti aperti di rado, la stima è del 24%
  di visite dalla copia, contro il 50% con 8 ore e il 52% con 24 (simulazione sul registro del server, senza gli svuotamenti). Chi arriva
  durante il ricalcolo riceve la copia scaduta, e le pagine principali si rifanno da sole.
- **Mezzanotte come limite:** ciò che dipende dalla data di oggi non lo dice nessuna scrittura.
- **La copia di prima per 10 secondi e non di più:** oltre, o chi calcola si è interrotto o il server è lento, e un dato vecchio
  resterebbe in giro senza limite.
- **Solo `ETag`, mai `Last-Modified`:** con una data i browser tengono la pagina per un po' senza chiedere, e una modifica non si vedrebbe.
- **Poche pagine in anticipo e non tutto il sito:** ogni modifica della redazione svuota tutto, e ricalcolare centinaia di pagine ogni
  volta peserebbe più delle visite.
- **L'interruttore si rilegge dal database prima di creare o togliere i file:** una visita partita prima che qualcuno accendesse o spegnesse
  ha in memoria il valore vecchio, e cancellerebbe la cache appena accesa. Si rilegge solo lì, non a ogni visita.
- **Un errore in un file della cache non ferma il sito:** il file fuori dal plugin gira a ogni richiesta, anche durante un rilascio.

## Come ci siamo arrivati

- **Gli ETag confrontati così come arrivano** (superato durante oc:9252): un server che comprime cambia l'ETag dello stesso file, e le
  copie cadevano a ogni controllo. Ora si tolgono `W/` e `-gzip`.
- **Copie valide fino a mezzanotte** (superato durante oc:9252): 24 ore al massimo erano troppe per una modifica sfuggita ai controlli.
  Ora sono una scelta, e di base vale un'ora.
- **Un nonce creato durante il calcolo** (scartato come segnale): il tema ne crea a ogni richiesta anche senza scriverli.
  Si cerca nell'HTML finito.
- **Il `config.json` rinnovato solo da chi lo mostra** (superato durante oc:9252): dopo una modifica quasi tutte le pagine si
  ricalcolavano a ogni visita, finché qualcuno non apriva la home.
