> Ticket: oc:9252
> Overview approvata il 2026-12-29 · impronta `db1b5fa22ae97f52e2eb893dcd4f236d3555bfc4`

# Cache delle pagine: note

## Modifiche ai requisiti

Il dev, il 30/12/2026, ha chiesto di riprendere tre idee dai plugin di cache più diffusi prima di aprire la PR. Le idee sono state
riscritte da zero: nessuna riga viene dal loro codice.

### 2026-12-30 — la durata massima di una copia si sceglie, di base 60 minuti

Deciso dopo lo scrum del 30/12/2026: il team vuole che una copia scada comunque dopo un'ora, come rete di sicurezza. Il dev ha chiesto di
poterla cambiare dal pannello, senza un rilascio.

- **Requisito:** [R7](overview.md#r7)
- **Effetto:** modificato
- **Decide:** dev
- **Testo nuovo:**
  > Una copia non dura mai più della durata massima e scade comunque alla mezzanotte del sito, anche se nessun controllo
  > ha trovato differenze: se una modifica sfuggisse ai controlli, la pagina vecchia non durerebbe di più. La durata si
  > sceglie nel riquadro fra 1, 8 e 24 ore: di base 1. Vale da subito, senza svuotare la cache. Una copia
  > scaduta non conta più fra quelle del riquadro di [R10](overview.md#r10) e la pulizia la toglie. Vale anche con lo shard
  > fermo: la copia di [R6](overview.md#r6) resta fino alla sua durata massima, poi la pagina si ricalcola con i dati che il sito ha già.

### 2026-12-30 — la copia di prima mentre si calcola quella nuova

- **Requisito:** [R22](overview.md#r22)
- **Effetto:** aggiunto
- **Decide:** dev
- **Testo nuovo:**
  > Mentre una visita ricalcola una pagina, le altre ricevono subito la copia di prima, per 10 secondi al massimo
  > dall'inizio del calcolo; poi aspettano come in [R18](overview.md#r18). Non succede quando la copia di prima non si deve
  > più vedere: contenuto cancellato, non più pubblico o protetto da una password, «Svuota la cache», cache appena accesa,
  > file del sito cambiati, copia di un altro giorno, pagina che non si può più salvare. L'intestazione di
  > [R1](overview.md#r1) lo dice.

### 2026-12-30 — una pagina non cambiata non si riscarica

- **Requisito:** [R23](overview.md#r23)
- **Effetto:** aggiunto
- **Decide:** dev
- **Testo nuovo:**
  > Chi riapre una pagina che ha già scaricato riceve solo la conferma che non è cambiata (304), senza la pagina. Il browser
  > chiede conferma a ogni apertura: non mostra mai da solo una pagina vecchia.

### 2026-12-30 — le pagine principali si preparano da sole

- **Requisito:** [R24](overview.md#r24)
- **Effetto:** aggiunto
- **Decide:** dev
- **Testo nuovo:**
  > Il sito dichiara poche pagine, 10 al massimo, che il plugin tiene pronte senza aspettare che qualcuno le apra: poco dopo
  > uno svuotamento, al massimo una volta al minuto, e comunque ogni 5 minuti, quindi anche dopo la mezzanotte. Le fa
  > WP-Cron, che parte con una visita qualunque. Si calcolano una alla volta, con una pausa, e ci si ferma se il
  > server è lento. Una pagina ancora valida non si ricalcola. Se il sito non dichiara niente si prepara solo la home.

### 2026-12-30 — quante volte si svuota, e perché

- **Requisito:** [R25](overview.md#r25)
- **Effetto:** aggiunto
- **Decide:** dev
- **Testo nuovo:**
  > Il riquadro di [R10](overview.md#r10) dice quante volte la cache si è svuotata nell'ultima ora, contate per motivo, e
  > a richiesta elenca le ultime 20 con ora e motivo. Così si vede subito se qualcosa la svuota di continuo, e che cosa.

### 2026-12-30 — eccezione durante il ricalcolo

- **Requisito:** [R4](overview.md#r4)
- **Effetto:** modificato
- **Decide:** dev
- **Testo nuovo:**
  > Quando in WordPress cambia un contenuto, un termine, un menu, una traduzione o un'impostazione, la visita successiva di
  > chiunque mostra la modifica. Fa eccezione, per pochi secondi, chi arriva mentre la pagina nuova si sta calcolando
  > ([R22](overview.md#r22)). Lo decide la scrittura nel database, da qualunque codice arrivi, e non un elenco di salvataggi
  > da tenere aggiornato. Ciò che non cambia le pagine non svuota la cache: aprire un contenuto e restarci, i salvataggi
  > automatici, gli accessi degli utenti, i dati temporanei, gli appunti interni di WordPress e WPML, le date e gli esiti
  > dei controlli dello shard. Un'impostazione conta se almeno una pagina la legge, e il plugin lo impara da solo, o se
  > WordPress la carica a ogni visita, perché un tema può leggerla senza chiederla per nome. Le impostazioni di servizio che
  > cambiano di continuo si escludono per nome, in un elenco che un sito può allungare. Per tutto il resto, nel dubbio la
  > cache si svuota, e il riquadro di [R10](overview.md#r10) dice per quale scrittura.

### 2026-12-30 — chi aspetta il calcolo riceve la copia di prima, se c'è

- **Requisito:** [R18](overview.md#r18)
- **Effetto:** modificato
- **Decide:** dev
- **Testo nuovo:**
  > Per una pagina senza copia parte un calcolo per volta e le altre richieste aspettano quel risultato, per un tempo
  > massimo. Se c'è una copia di prima ricevono quella ([R22](overview.md#r22)). Se la pagina non si può salvare, o il
  > calcolo si interrompe, le altre non si mettono in fila.

## Divergenze dal piano, task per task

I passi «Commit» dei singoli task sono diventati un commit solo, fatto quando l'ha chiesto il dev.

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

### Task 7

La versione è la 0.18.0 e non la 0.17.0: quel numero, e la 0.17.1, sono andati a oc:9263 e oc:9266, entrati prima in `develop`.

### Task 8

Tre test del plugin non passano: `detail-aws`, `detail-print` e `detail-render`. Danno gli stessi errori anche con il codice di
`develop` sulla stessa copia di prova, quindi non dipendono dalla cache. Tutti gli altri test PHP e i 157 JavaScript passano.

### Task 9

- **Chi arriva durante il calcolo prova prima la copia di prima, poi aspetta:** aspettare anche solo 25 ms non serviva.
- **Il segno `hide` vale per tutte le copie insieme**, non per la pagina del contenuto tolto: quel contenuto può comparire in elenchi, home e
  menu, e quali pagine lo mostrano non si sa.

### Task 11

- **`index.php` carica la cache se ci sono tutti i suoi file, senza contarli:** il numero scritto a mano era rimasto tre.
- **Prova nella copia locale:** lì l'indirizzo pubblico del sito non risponde dall'interno del contenitore, quindi WP-Cron va mandato al
  server stesso. Su dev, UAT e in produzione WP-Cron parte già da solo (visto nei log del 30/12/2026).

## Bug trovati

- **Cartella delle copie ricreata dopo lo spegnimento:** una richiesta ancora in corso la rifaceva da sola. Ora la crea solo chi accende
  la cache.
- **Cache appena accesa cancellata da una visita già partita** (30/12/2026): aveva in memoria l'interruttore spento, e toglieva i file. Prima di
  creare o togliere i file ora si rilegge l'interruttore dal database. Vale anche al contrario, appena spenta.
- **Ferma dal server e riaccesa dal pannello** (30/12/2026): con il file `off` ogni visita rifaceva l'accensione e scriveva uno svuotamento
  finto. Ora parte una volta sola, quando il file viene tolto.
- **Pagina nuova detta `stale`** (30/12/2026): chi arrivava nell'istante in cui era appena stata scritta riceveva quella giusta, ma
  l'intestazione la chiamava copia di prima. Cambiava solo i conteggi del registro.
- **Una lettura del database in più per ogni pagina calcolata** (30/12/2026), finché nessuno sceglieva la durata: un'impostazione che non
  c'è si cerca ogni volta. Ora si scrive all'accensione e si carica insieme alle altre.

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

Trovato rileggendo le aggiunte del 30/12/2026:

- **Pagina calcolata nell'istante in cui un contenuto si cancella:** nasceva con il contenuto ancora dentro e con il segno già nuovo, quindi
  poteva essere mostrata come copia di prima per qualche secondo. Ora il segno cambia anche alla fine della richiesta che cancella.

Trovati dalla review del 30/12/2026, riprodotti con un test prima di correggerli:

- **Scheda di un dato tolto dallo shard:** la pagina diventava 404, ma chi arrivava durante un calcolo riceveva ancora quella di prima, per
  tutto il tempo in cui c'erano visite: 10 su 12 nella prova. La copia si toglieva solo se la cache era stata svuotata, e i 10
  secondi ripartivano a ogni calcolo. Ora la copia si toglie appena la pagina risulta non salvabile, e i 10 secondi contano dal primo
  calcolo, anche se quello non arriva in fondo.
- **Cache ferma con il file `off`:** WP-Cron continuava a calcolare le pagine principali senza poterle salvare. Ora non lo fa.
- **Dopo l'accensione** le pagine principali aspettavano la prima pulizia, 5 minuti. Ora si preparano subito.
- **Una pagina da preparare con caratteri da codificare** non si preparava mai: si chiedeva l'indirizzo com'era scritto.
- **Una copia senza l'impronta per il browser** (scritta da una versione precedente) dava un errore. Ora non vale.
- **Il motivo di un controllo del database fallito si perdeva.** Ora è nel log di PHP.
- **Una copia nuova che non si può scrivere** (cartella non scrivibile) lasciava sul disco quella di prima e i 10 secondi ripartivano a
  ogni calcolo. Ora il conteggio riparte solo quando la copia, o il motivo per cui non si salva, è scritta davvero.
- **Pagina con titolo o indirizzo «revision» o «auto-draft»:** metterle una password o toglierla dal sito non svuotava la cache, e la
  copia si vedeva ancora fino a un minuto. Ora conta la colonna, non il testo.
- **Contenuto protetto da una password:** WordPress chiede di non conservarne la pagina solo dalla versione 6.8. Con quelle prima il plugin
  salvava la pagina che chiede la password: senza danni, ma [R8](overview.md#r8) dice che non si salva. Ora non si salva mai.
- **`X-Forwarded-Proto` scritto in modo strano** arrivava alla pagina. Ora la pagina legge solo il valore che sta nella chiave.
- **Un indirizzo IPv6 finto e cortissimo in `X-Forwarded-For`** (`a::b`) si trovava per caso nel CSS, e la pagina non si salvava.
- **I lucchetti dei dati dello shard non si toglievano mai.** Ora se ne vanno con lo stato del dato, dopo una settimana senza usarlo.
- **Una modifica trovata dai controlli non si vedeva nel riquadro.** Ora c'è la data dell'ultima, per il database e per i file.
- **Proxy che scrive `X-Forwarded-Proto: HTTPS` in maiuscolo:** le pagine pronte in anticipo finivano sotto una chiave che nessun
  visitatore chiede. Ora la richiesta che il server fa a sé stesso porta il valore com'è arrivato.
- **Due richieste che svuotano insieme** perdevano voci dello storico e del conto di oggi: 58 su 80 con quattro processi. Ora un
  lucchetto le mette in fila.
- **`wp wmwp page-cache status`** mostrava come numeri le date delle modifiche trovate dai controlli.
- **`page-cache-panel` falliva a volte:** leggeva un elenco dei lavori programmati già cambiato da una richiesta vera.
- **`page-cache-http` falliva a volte a plugin spento** (30/12/2026): la sua pagina finta sta in `advanced-cache.php`, che la prima visita
  toglie, e con il computer carico una visita tardiva riceveva il 404 di WordPress. Il comportamento è giusto; ora la prova ne fa
  apposta una che arriva dopo, e controlla che nessuno riceva un errore o una pagina a metà.
- **Le ricerche a testo si ricalcolavano ogni minuto** (30/12/2026, trovato su un server di sviluppo): Elasticsearch scrive in ogni
  risposta i millisecondi impiegati (`took`), e la cache lo leggeva come un risultato cambiato. Ora quel numero non conta; se cambiano i
  risultati la pagina si ricalcola come prima. Nessuna pagina era sbagliata: si perdeva solo tempo. In `page-cache-sources`.
- **Scrivere in un contenuto già pubblicato poteva svuotare la cache prima di salvare** (30/12/2026, trovato su un server di sviluppo): il
  salvataggio automatico sta in una revisione, e contavano i suoi dati e la sua cancellazione, che WordPress fa da solo quando il testo
  torna uguale o si riapre la schermata. Lo stesso per le bozze vuote che butta ogni giorno. Ora non contano; una bozza vuota con dei file
  sì, perché il loro indirizzo cambia. In `page-cache-watch`.
- **Un plugin che riempie una sua tabella leggendo gli utenti** (`INSERT … SELECT`) svuotava la cache (30/12/2026). Ora di chi inserisce
  conta solo la tabella in cui scrive.

## Decisioni

- **Una modifica normale lascia vedere la copia di prima per pochi secondi, togliere un contenuto no:** è l'unico caso in cui una pagina
  vecchia può fare un danno. Vale per le scritture di WordPress; un contenuto tolto nello shard può restare visibile, a chi arriva
  durante il calcolo, per quei 10 secondi.
- **Le intestazioni per il browser ci sono solo sulle copie**, non sulle pagine appena calcolate: se la pagina non si salva, non c'è
  un'impronta con cui confrontarla.
- **Una pagina che dice già quanto dura (`Cache-Control`) resta com'è.**
- **La preparazione conta come una visita qualunque:** se trova la pagina già in calcolo riceve la copia di prima e non insiste.

- **Il protocollo fa parte della chiave**, con `HTTPS` e `X-Forwarded-Proto` separati: un'intestazione scritta in modo strano non sporca
  la copia buona.
- **Il motivo dello svuotamento si scrive una volta per richiesta**, la prima; la generazione cambia a ogni scrittura.
- **Un dato temporaneo conosciuto ma mai visto prima svuota la cache:** nel dubbio si ricalcola.
- **Le fonti si raccolgono solo mentre si calcola una pagina**, non in WP-Cron né in WP-CLI.
- **Dopo l'attivazione o la disattivazione di un plugin la cache si può svuotare una volta in più**, alla prima richiesta al pannello: WPML
  riscrive i suoi dati interni. Le richieste dopo non svuotano, nemmeno quelle di chi non è collegato.
- **Pulizia e conteggi trattano come scadute anche le copie di ieri**, che non valgono più dalla mezzanotte, e quelle oltre la durata massima.
- **Una copia con la data nel futuro non vale**: la scrive un orologio avanti, corretto dopo, e durerebbe più del dovuto.
- **Di una bozza contano solo indirizzo e titolo, se ha già un indirizzo:** possono stare nelle pagine figlie e nei menu. Il resto non lo
  guardano né le scritture di WordPress né il controllo del database. Resta fuori un caso raro: il titolo di una pagina madre mai
  pubblicata, e quindi senza indirizzo, che compare in una figlia pubblicata. Si aggiorna alla prossima modifica o quando la copia scade.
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

Fatte in locale il 29 e il 30/12/2026, su una copia con le stesse versioni e gli stessi contenuti della produzione. Lo shard delle prove è
una copia dei dati veri, che si può fermare, rallentare o modificare. I test `page-cache-*` e `uninstall` passano sul codice finale del
30/12/2026, unito a `develop` fino alla 0.17.1; i 185 JavaScript passano, e gli altri test PHP danno gli stessi esiti di prima (Task 8 in
«Divergenze dal piano»).

- **Velocità:** una pagina pronta arriva in 42 ms (mediana), senza avviare WordPress. 60 richieste insieme della stessa pagina fanno un
  calcolo solo e sono servite in 1 secondo; senza cache servono 60 calcoli e 7,8 secondi.
- **Pagina uguale per tutti:** 80 indirizzi con filtri, testo e seconda pagina, in italiano e in inglese, danno lo stesso HTML con la
  cache spenta e accesa. 44 indirizzi manomessi e i dati personali messi in ogni intestazione non entrano mai in una copia.
- **Pagina mai vecchia:** titolo, categoria, impostazione, contenuto tolto e sei dati dello shard cambiati si vedono da soli, anche se
  scritti nel database da fuori WordPress o caricati con un dump. 15 modifiche arrivate durante il calcolo non sono mai state perse.
- **Nessuno svuotamento senza motivo:** 4 giri di aggiornamento con dati uguali, 160 visite e una news aperta nel pannello.
- **Shard fermo, lento o che perde richieste, database che non risponde:** le pagine continuano ad arrivare dalla copia.
- **Shard fermo da più di un'ora** (30/12/2026): home, elenchi, enti, avvisi, news e pagina di un'area si ricalcolano una volta, uguali a
  prima, e tornano dalla copia. Le schede di un sentiero e di un POI già aperte escono uguali in 0,3 secondi, ma si calcolano a ogni visita.
  Una scheda mai aperta prima, o con la copia dei dati scaduta (da 1 a 6 ore dall'ultima lettura riuscita), dà 503, come senza cache.
- **Riavvio del server web con la cache accesa:** le 16 copie si usano ancora. Nessuna pagina chiede file di `/wp-content/cache/`, e dal
  browser quella cartella risponde 403.
- **Alla fine** 16 copie su 16 sono uguali alla pagina calcolata in quel momento.
- **Modifica con 12 visite insieme alla home** (30/12/2026): una la calcola in 0,5 secondi, le altre 11 ricevono la copia di prima in meno
  di 0,08 secondi.
- **Pagina già vista:** la home scarica 0 byte invece di 64 KB.
- **Copia di 61 minuti con 8 visite insieme:** una la ricalcola, le altre 7 ricevono la copia scaduta, poi tutti quella nuova. A 58 minuti
  la copia vale ancora. Nel riquadro le copie scadute non si contano.
- **Durata cambiata a cache accesa** (30/12/2026): passando da 1 a 8 ore le copie già fatte restano e la visita dopo le riceve ancora.
- **Griglia su un elenco di tracce del tema** (oc:9263, 30/12/2026): ricerca, seconda pagina e vista «Mappa» arrivano dalla copia, uguali a
  quelle con la cache spenta. Il nome di una traccia cambiato nella copia, e il suo indirizzo nell'indice dei dettagli, si vedono subito.
- **Pagine pronte in anticipo:** dopo una modifica home, news e sentieri, in italiano e in inglese, tornano pronte da sole in 30-70
  secondi, e la prima visita le riceve dalla copia in circa 0,04 secondi.
- **Storico degli svuotamenti:** con un'impostazione riscritta cinque volte il riquadro dice «6 nell'ultima ora», 5 per quell'impostazione, e
  la nomina. Con quattro processi che svuotano insieme non manca nessuna voce.
- **Con uno shard di sviluppo vero**, modificato dal suo pannello: un avviso, un punto di interesse, un ente e il `config.json` si vedono da
  soli in 25-79 secondi, e dopo ogni modifica le pagine tornano dalla copia. Senza modifiche, un minuto di visite non svuota niente. Le
  pagine uscite incomplete perché lo shard non ha risposto per qualche secondo non si sono salvate.
- **Su un server di sviluppo vero** (30/12/2026), con le modifiche fatte dal pannello mentre 24 visitatori finti ricaricavano le pagine:
  - appena una pagina nuova è pronta, nessuno riceve più quella di prima; durante il calcolo le altre visite ricevono la copia di prima;
  - 1.200 visite, 50 insieme, tutte dalla copia; 100 visite insieme alla stessa pagina servite in 0,14 secondi al massimo;
  - i pulsanti del riquadro (svuota, durata, spegni, accendi) fanno quello che dicono; a cache spenta le risposte tornano senza le intestazioni della cache;
  - senza modifiche la cache non si è svuotata, con 150 pagine pronte.
- **75 schermate del pannello aperte una per una, senza salvare** (30/12/2026): elenchi, contenuti, menu, immagini e opzioni del tema del
  sito non svuotano niente. Alcune schermate dei plugin, che vede solo un amministratore, scrivono le loro impostazioni alla prima
  apertura; «Plugin» lo fa ogni volta, perché WPML rifà il controllo dei suoi componenti. Resta così: è una scrittura vera.
- **Il primo salvataggio di una bozza nuova svuota la cache una volta**, perché WordPress le assegna la categoria (30/12/2026). I salvataggi
  dopo no. Resta così: nessuna pagina è sbagliata, e chi visita riceve la copia di prima mentre si rifà.

## Follow-up

- **Titolo di una pagina madre mai pubblicata**, mostrato nel percorso di una figlia pubblicata: se cambia, si vede alla modifica
  successiva, o quando la copia scade.
- **Pagina nuova con titolo o indirizzo esattamente «revision»:** non svuota la cache, si vede con il controllo del database, entro un
  minuto. Una pagina che già esiste la svuota come le altre.
- **Indirizzi IPv6 finti di 7 caratteri o più** in `X-Forwarded-For`, come `feed::a`, si possono trovare per caso nel CSS: la pagina
  calcolata da quella visita non si salva, le altre sì.
- **I lucchetti delle pagine usano 3 caratteri della chiave:** due pagine diverse possono aspettarsi a vicenda, per poco e di rado.
