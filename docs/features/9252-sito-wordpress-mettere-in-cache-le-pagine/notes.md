> Ticket: oc:9252
> Overview approvata il 2026-12-29 · impronta `db1b5fa22ae97f52e2eb893dcd4f236d3555bfc4`

# Cache delle pagine: note

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano, task per task

### Task 3

La configurazione ha una chiave in più, `tables`: le tabelle dell'elenco che esistono davvero. Senza WPML mancano le tabelle
`icl_*`, e il controllo del database fallirebbe sempre.

### Task 4

- **403, 404 e 410 dello shard sono una risposta**, non un dato mancante: l'impronta è `status-<n>`. Alcuni file, come la traccia
  «con versione», mancano per molte tracce: quelle pagine non si sarebbero mai salvate. Se il file compare, la copia cade al
  controllo dopo.
- **Impronta dall'`ETag` senza `W/` e senza `-gzip`:** un server che comprime cambia l'`ETag` dello stesso file.
- **`wmwp_detail_index` è fra i dati temporanei conosciuti**, confrontati per valore, e non solo fra quelli seguiti.

### Task 5

- **Il file `advanced-cache.php` cancella la generazione anche con il file `off` e con un errore del motore**, non solo a plugin
  tolto: in quel tempo nessuno segue le modifiche, quindi le copie di prima non sono più sicure.
- **I dati temporanei letti da una pagina si riconoscono anche dal filtro `pre_option`:** se WordPress ha già caricato le
  impostazioni, `get_transient()` non fa nessuna query.
- **WP-Cron si chiama sull'indirizzo del server con la porta che dichiara, poi sulla 80:** con una porta non standard Apache
  dichiara quella dell'indirizzo pubblico, dove in locale non risponde nessuno.
- **Un motivo in più, `disk`:** la copia non è stata scritta.

### Task 6

- **Un file in più, `includes/page-cache-api.php`:** le funzioni usate dal resto del plugin e dal tema, che devono esserci anche a cache
  rotta o spenta. La rimozione della cache sta in `page-cache-watch.php`, perché serve anche a plugin non attivo.
- **Con una object cache persistente la cache non si accende**, e il pannello lo dice: i dati temporanei non passerebbero dal
  database e la cache non li vedrebbe cambiare.
- **La configurazione si rifà anche quando cambia il `config.json` dell'app**, da cui vengono i filtri, e mai da un comando che non
  carica il tema: mancherebbero i suoi parametri.
- **I motivi delle pagine che non si salvano stanno in un file a parte** (`<chiave>.no`, tolto dopo un minuto): così il riquadro conta
  solo le pagine salvate.
- **Spegnendo, la cartella prima cambia nome e poi si cancella:** le richieste in corso non ci scrivono dentro.
- **Il riquadro non è stato provato con VoiceOver**, ma da tastiera, con l'albero di accessibilità e a 1280 e 390 px. Regola del dev
  del 21/12/2026: VoiceOver si usa solo sulle pagine pubbliche.

### Task 8

Tre test del plugin non passano: `detail-aws`, `detail-print` e `detail-render`. Danno gli stessi errori anche con il codice di
`develop` sulla stessa copia di prova, quindi non dipendono dalla cache. Tutti gli altri test PHP e i 157 JavaScript passano.

## Bug trovati

- **Cartella delle copie ricreata dopo lo spegnimento:** una richiesta ancora in corso la rifaceva da sola. Ora la crea solo chi accende
  la cache.

- **La cache si svuotava a ogni giro di aggiornamento dei dati**, anche con dati uguali: il plugin riscrive la data dell'ultimo giro in
  impostazioni che le pagine leggono. Trovato nella prova completa: 4 giri, 4 svuotamenti. Ora sei impostazioni con date ed esiti non
  contano. Non contano nemmeno i conteggi delle tracce, che hanno dentro una data: chi li legge dichiara che dipende dalla copia delle
  tracce, con `wmwp_page_cache_depends_on_option()`. Lo prova `page-cache-panel.php`.
- **Due test fallivano se la cache era già accesa sul sito di prova:** le reti erano registrate con la configurazione del sito. Ora le
  tolgono prima di cominciare.

Trovati dalla review del 29/12/2026, tutti riprodotti con un test prima di correggerli:

- **Plugin non caricato ma con i file ancora lì** (disattivato durante un aggiornamento o dal database): la cache restava accesa, e una
  pagina che chiedeva un dato allo shard dava errore 500. Ora la prima pagina calcolata toglie la cache da sola, e le funzioni usate dal
  tema stanno in un file a parte, `page-cache-api.php`, che non dipende dal pannello.
- **Dato che lo shard non ha più, mentre il sito tiene la sua copia:** la pagina non risultava mai valida e si ricalcolava a ogni
  visita. Ora vale finché lo shard risponde allo stesso modo.
- **Un file della cache mancante o con un errore fermava tutto il sito.** Ora finisce nel log e il sito continua senza cache.
- **Cartella che non si legge durante un rilascio:** contava come vuota. Ora le copie non si usano finché non si rilegge.
- **Pagina interrotta a metà del footer:** si salvava. Ora serve anche `</html>`.
- **Pagina calcolata nei secondi dopo un rilascio:** PHP può usare ancora i file compilati di prima. Ora non si salva (`new-code`).
- **Tabella bloccata da un altro programma, per esempio un dump:** il controllo aspettava senza limite. Ora rinuncia dopo 5 secondi.
- **Impostazione letta per la prima volta e cambiata dal database prima del primo controllo:** la modifica non si vedeva.
- **Dato chiesto con una chiave:** il controllo lo richiedeva senza. Ora la pagina non si salva (`credentials`).
- **WordPress in una sottocartella:** i suoi servizi non erano esclusi.
- **Disco pieno o cartella che non si legge: le visite alla stessa pagina si mettevano in fila**, 8 insieme in 8 secondi. Ora si
  calcolano tutte insieme, come a cache spenta; il riquadro mostra anche il controllo dei file del sito.
- **Modifiche continue, per esempio un'importazione:** ogni copia nasceva superata e le visite si calcolavano una alla volta. Ora dopo 2
  secondi non si aspetta più il turno.
- **Più visite insieme che toglievano la cache** di un plugin non attivo: qualcuna dava errore 500, perché le altre cancellavano le
  stesse cartelle.
- **La pulizia alla disattivazione arrivava prima che WordPress scrivesse l'elenco dei plugin.** Ora arriva dopo.
- **Database che non risponde al primo controllo**, per esempio cache accesa durante un dump: le visite aspettavano una dietro l'altra,
  6 insieme in 60 secondi. Ora aspettano insieme un controllo solo, poi le pagine si calcolano come a cache spenta e si riprova ogni
  minuto.
- **Impedimento arrivato a cache accesa** (per esempio una object cache persistente): le copie restavano ferme mentre il pannello diceva
  che la cache non funzionava. Ora la prima pagina calcolata le toglie.
- **Una bozza svuotava tutta la cache a ogni salvataggio automatico**, circa una volta al minuto mentre un redattore scrive un contenuto
  nuovo: WordPress in quel caso riscrive la bozza, non una revisione. Ora una bozza che resta bozza non conta.
- **Shard fermo:** nei primi 2 secondi aspettavano tutte le visite a pagine diverse. Ora una sola per host.
- **I redirect del sito perdevano i parametri delle campagne** (`utm_…`): le statistiche contavano la visita senza la campagna.
- **«Cache svuotata» anche quando la cartella non era scrivibile.** Ora pulsante e comando lo dicono.
- **Una cartella illeggibile fra le copie** fermava la pulizia e la pagina delle impostazioni.
- **`X-Real-IP` e `CF-Connecting-IP`** non arrivavano ai plugin che limitano le visite; in `X-Forwarded-For` ora restano solo indirizzi.
- **`DONOTCACHEPAGE`** era ignorata.
- **`config.json` cambiato: quasi tutte le pagine si ricalcolavano a ogni visita**, finché qualcuno non apriva una pagina che lo mostra,
  come la home. Ogni pagina lo legge all'avvio, per le basi degli indirizzi, ma lo rinnovava solo chi lo usa. Ora lo rinnova la prima
  pagina aperta. Trovato nelle prove sul sito, perché una serie falliva una volta sì e una no.
- **Un dato nuovo che il sito scarta** (per esempio un `config.json` rotto) lasciava le pagine mai valide. Ora valgono finché lo shard
  risponde allo stesso modo.
- **Il titolo di una pagina tornata in bozza** può restare in un menu o nel percorso delle pagine figlie: cambiarlo non svuotava la cache.

## Decisioni

- **Il protocollo fa parte della chiave**, con `HTTPS` e `X-Forwarded-Proto` separati: un'intestazione scritta in modo strano non sporca
  la copia buona.
- **Il motivo dello svuotamento si scrive una volta per richiesta**, la prima; la generazione cambia a ogni scrittura.
- **Un dato temporaneo conosciuto ma mai visto prima svuota la cache:** nel dubbio si ricalcola.
- **Le fonti si raccolgono solo mentre si calcola una pagina**, non in WP-Cron né in WP-CLI.
- **Pulizia e conteggi trattano come scadute anche le copie di ieri**, che non valgono più dalla mezzanotte.
- **Di una bozza contano solo indirizzo e titolo, se ha già un indirizzo:** possono stare nelle pagine figlie e nei menu. Il resto non lo
  guardano né le scritture di WordPress né il controllo del database. Resta fuori un caso raro: il titolo di una pagina madre mai
  pubblicata, e quindi senza indirizzo, che compare in una figlia pubblicata. Si aggiorna alla prossima modifica o a mezzanotte.
- **I controlli sullo stesso host vanno uno per volta**, e chi non prende il turno in 0,3 secondi usa la copia. Con uno shard lento e tante
  pagine diverse chieste insieme, un controllo può slittare alla visita dopo: una modifica si vede allora un po' dopo il minuto di
  [R5](overview.md#r5).
- **Con un impedimento la cache si toglie solo da una visita vera**, non da WP-CLI: lì può mancare un'estensione PHP che il sito ha.
- **Le pagine si calcolano con uno user agent uguale per tutti**, non con quello di chi visita: con quello vero un plugin può scrivere
  HTML diverso per i bot, e la copia di un bot andrebbe a tutti. I blocchi per indirizzo o per user agent che un plugin di sicurezza fa
  prima di WordPress restano; dentro WordPress resta il limite per indirizzo, che conta solo le pagine calcolate.
- **Nei link di una copia i parametri dei filtri sono in ordine alfabetico**, e i filtri scelti seguono lo stesso ordine: la pagina è
  una sola per tutti gli ordini. I risultati sono gli stessi.
- **Un parametro si può togliere da alcune pagine sole** (`ignore_on`): due liste dello stesso sito possono usare lo stesso nome.
- **`page-cache-api.php` è parte del plugin**, non della cache: se manca, il sito si ferma come per ogni altro file del plugin.
- **Un errore in un file della cache non deve fermare il sito, un errore in un altro file del plugin sì**, come prima di questo lavoro.

## Esiti delle prove

Fatte in locale il 29/12/2026, sul codice finale, su una copia con le stesse versioni e gli stessi contenuti della produzione. Lo shard
delle prove è una copia dei dati veri, che si può fermare, rallentare o modificare.

- **Velocità:** una pagina pronta arriva in 42 ms (mediana), senza avviare WordPress. 60 richieste insieme della stessa pagina fanno un
  calcolo solo e sono servite in 1 secondo; senza cache servono 60 calcoli e 7,8 secondi.
- **Pagina uguale per tutti:** 80 indirizzi con filtri, testo e seconda pagina, in italiano e in inglese, danno lo stesso HTML con la
  cache spenta e accesa. 44 indirizzi manomessi e i dati personali messi in ogni intestazione non entrano mai in una copia.
- **Pagina mai vecchia:** titolo, categoria, impostazione, contenuto tolto e sei dati dello shard cambiati si vedono da soli, anche se
  scritti nel database da fuori WordPress o caricati con un dump. 15 modifiche arrivate durante il calcolo non sono mai state perse.
- **Nessuno svuotamento senza motivo:** 4 giri di aggiornamento con dati uguali, 160 visite e una news aperta nel pannello.
- **Shard fermo, lento o che perde richieste, database che non risponde:** le pagine continuano ad arrivare dalla copia.
- **Riavvio del server web con la cache accesa:** le 16 copie si usano ancora. Nessuna pagina chiede file di `/wp-content/cache/`, e dal
  browser quella cartella risponde 403.
- **Alla fine** 16 copie su 16 sono uguali alla pagina calcolata in quel momento.
- **Con uno shard di sviluppo vero**, modificato dal suo pannello: un avviso, un punto di interesse, un ente e il `config.json` si vedono da
  soli in 25-79 secondi, e dopo ogni modifica le pagine tornano dalla copia. Senza modifiche, un minuto di visite non svuota niente. Le
  pagine uscite incomplete perché lo shard non ha risposto per qualche secondo non si sono salvate.

## Follow-up

- **Titolo di una pagina madre mai pubblicata**, mostrato nel percorso di una figlia pubblicata: se cambia, si vede alla modifica
  successiva o dalla mezzanotte.
- **Titolo o indirizzo che diventano esattamente «revision»** con una scrittura fuori da WordPress: stesso ritardo.
- **I lucchetti delle pagine usano 3 caratteri della chiave:** due pagine diverse possono aspettarsi a vicenda, per poco e di rado.
