> Ticket: oc:9252
> Stato: approvata il 2026-12-29, con gli aggiornamenti del controllo dei rischi confermati lo stesso giorno

# Sito WordPress: mettere in cache le pagine

Parte del plugin: il meccanismo, uguale per ogni sito. La parte di Sardegna Sentieri (parametri, option, installazione,
prove) è nell'overview con lo stesso nome in `wp-forestas`.

## Cosa cambia

Con la cache accesa una pagina pubblica si calcola una volta, si salva in un file e da lì si serve finché i suoi contenuti
non cambiano. Per una pagina già pronta WordPress e il database non lavorano.

## Perché

I crawler che non rispettano il `robots.txt` chiedono tutte le combinazioni dei filtri, e ogni richiesta costa un calcolo
completo. Il team, allo scrum del 29/12/2026, ha chiesto che le pagine diventino «letture da file», con la copia rifatta solo
quando il contenuto cambia, e che la soluzione stia nel plugin per valere su tutti i siti WordPress.

Misure del 29/12/2026 sul sito in produzione:

- il 28/12 le liste con filtri hanno avuto circa 1.070.000 richieste; il 93% degli indirizzi con risposta 200 era nuovo. Una copia
  per indirizzo avrebbe evitato il 7% dei calcoli; trattando come uguali gli stessi filtri in ordine diverso, l'81%;
- la lista «Da sapere» costa al server circa 0,26 secondi, di cui 0,13 per avviare WordPress;
- la stessa pagina, chiesta da un computer e da un telefono con lingua e cookie diversi, ha lo stesso contenuto: 47 pagine
  confrontate, di tutti i tipi della sitemap più home, liste e ricerca. Cambiano solo due cose senza effetto per chi legge: la
  scadenza del cookie della lingua di WPML e un identificativo casuale delle liste di Impreza. Nessun cookie nelle risposte.

## Punto di partenza

- Oggi non c'è nessuna cache di pagina: ogni richiesta avvia WordPress.
- `includes/live.php` (`wmwp_live_get()`, `wmwp_live_get_many()`) è il punto da cui una pagina legge i dati dello shard, con la
  richiesta condizionale (oc:9128): i dati si rileggono a ogni visita.
- `includes/data-refresh.php` tiene il pannello «Aggiornamento dei dati dello shard» in Impostazioni → WP Package, solo per chi ha
  `manage_options`, e pianifica con WP-Cron le copie di percorsi e dati dei temi. WP-Cron gira solo quando una visita avvia
  WordPress.
- `includes/detail-render.php` segnala una pagina resa da una copia vecchia con `X-WMWP-Stale: 1`; le griglie senza dati
  rispondono 200 con un messaggio, senza segnale.
- `save_post` non basta per sapere che un contenuto è cambiato: in una prova su 11 modifiche del pannello (ordine delle slide,
  footer, conteggi delle tab, campi della home, parte da vedere e crediti di una foto, nome e dati di un termine, opzioni del
  tema, menu, traduzioni di WPML) parte solo per il menu. Il filtro `query` di `$wpdb` le vede tutte e 11, e nelle 20 visite
  provate non ha visto scritture nelle tabelle dei contenuti.
- Impreza crea dei nonce a ogni richiesta anche quando non li scrive nella pagina: sapere che un nonce è stato creato non basta,
  va cercato nell'HTML finito. Provato su 25 indirizzi: trovato nell'unico che lo conteneva, nessun falso allarme.
- `includes/live.php` riceve «non è cambiato» (304) quando chiede allo shard un file che ha già: anche in quel caso l'impronta va
  scritta, altrimenti una copia rimasta senza impronta non si userebbe più. Difetto trovato e corretto nel prototipo.
- `includes/grid.php` conserva nei link di paginazione anche i parametri che non conosce.

## Requisiti

- <a id="r1"></a>**R1** — Con la cache accesa, la seconda richiesta della stessa pagina arriva dalla copia salvata, senza
  avviare WordPress né interrogare il database. Fanno eccezione i controlli di [R5](#r5) e [R19](#r19), che toccano al
  massimo a una visita al minuto. Un'intestazione della risposta dice se la pagina viene dalla copia, è stata calcolata o
  è esclusa.
- <a id="r2"></a>**R2** — Gli stessi filtri in un altro ordine sono la stessa pagina: non conta l'ordine dei parametri
  nell'indirizzo né quello dei valori dentro un filtro. Il testo cercato non si riordina.
- <a id="r3"></a>**R3** — Il sito dichiara due elenchi: i parametri che legge, che fanno parte della copia, e quelli che
  non legge più, che si ignorano insieme a quelli delle campagne (`utm_…`, `fbclid`, `gclid`). Un parametro ignorato non
  crea una copia in più e non finisce nella pagina salvata: la pagina si calcola con l'indirizzo già ripulito. Con
  qualunque altro parametro la pagina si calcola come oggi e non si salva: i vecchi link, i parametri di WordPress e
  quelli degli altri plugin continuano a funzionare.
- <a id="r4"></a>**R4** — Quando in WordPress cambia un contenuto, un termine, un menu, una traduzione o un'impostazione,
  la visita successiva di chiunque mostra la modifica. Lo decide la scrittura nel database, da qualunque codice arrivi, e
  non un elenco di salvataggi da tenere aggiornato. Ciò che non cambia le pagine non svuota la cache: aprire un contenuto
  e restarci, i salvataggi automatici, gli accessi degli utenti, i dati temporanei, gli appunti interni di WordPress e
  WPML, le date e gli esiti dei controlli dello shard. Un'impostazione conta se almeno una pagina la legge, e il plugin lo
  impara da solo, o se WordPress la carica a ogni visita, perché un tema può leggerla senza chiederla per nome. Le
  impostazioni di servizio che cambiano di continuo si escludono per nome, in un elenco che un sito può allungare. Per
  tutto il resto, nel dubbio la cache si svuota, e il riquadro di [R10](#r10) dice per quale scrittura.
- <a id="r5"></a>**R5** — Ogni copia sa quali dati dello shard ha usato. Quando qualcuno apre la pagina, al massimo una volta al
  minuto per dato, il sito controlla se quei dati sono diversi, con l'impronta del file o confrontando il contenuto. Se lo sono,
  la pagina si ricalcola subito. Il dato lo dichiara chi legge la copia locale, non solo chi fa la richiesta, e l'ora in cui una
  risposta è stata generata non conta come differenza. Una modifica si vede entro un minuto da quando lo shard la pubblica; per
  gli elenchi che il sito copia a intervalli vale, come oggi, l'intervallo scelto nel pannello.
- <a id="r6"></a>**R6** — Se lo shard non risponde al controllo, la copia continua a essere servita. Se è lento, aspetta
  al massimo una visita al minuto e non oltre 2 secondi, qualunque sia il numero dei dati da controllare. Una pagina
  calcolata con un dato mancante non si salva. Se di quel dato il sito ha già una copia, la pagina si salva, e si rifà
  quando lo shard torna e il dato è diverso. Le schede di sentieri e POI fatte con una copia vecchia non si salvano,
  perché già oggi lo chiedono nella risposta.
- <a id="r7"></a>**R7** — Una copia non dura mai più di 24 ore e scade comunque alla mezzanotte del sito, anche se nessun
  controllo ha trovato differenze: così ciò che dipende dalla data di oggi, o che scade dopo un giorno, non resta vecchio.
- <a id="r8"></a>**R8** — Una pagina da salvare si calcola senza cookie e senza dati di chi la chiede. L'indirizzo di rete
  di chi visita resta leggibile per i plugin di sicurezza, che continuano a bloccare e rallentare come oggi: una pagina
  che lo contiene non si salva. Non si salvano e non arrivano mai dalla copia: le pagine per chi è collegato, le
  anteprime, i contenuti protetti da password, gli invii dei moduli, `wp-admin`, `wp-login.php`, `wp-cron.php`, REST,
  AJAX, feed, sitemap e `robots.txt`, le risposte diverse da 200, quelle che impostano un cookie o che chiedono di non
  essere conservate, le pagine che contengono un nonce (per esempio un modulo di Impreza aggiunto più avanti). Una
  richiesta `HEAD` non crea copie. Le righe che un plugin aggiunge per una visita sola si tolgono dalla copia. Il motivo
  di un'esclusione si legge nell'intestazione di [R1](#r1).
- <a id="r9"></a>**R9** — In Impostazioni → WP Package c'è un interruttore, solo per gli amministratori. La cache nasce spenta.
  Accenderla o spegnerla vale dalla richiesta successiva, senza un rilascio; spenta, il sito risponde come prima. Se non si può
  accendere, il pannello dice perché.
- <a id="r10"></a>**R10** — Accanto all'interruttore c'è il pulsante «Svuota la cache», solo per gli amministratori. Il
  riquadro mostra quante pagine sono salvate, quanto spazio occupano, quando e perché la cache è stata svuotata l'ultima
  volta, l'ultimo controllo riuscito dello shard e del database e quelli falliti.
- <a id="r11"></a>**R11** — Lo spazio su disco ha un massimo, 1 GB se il sito non lo cambia: oltre quello si tolgono le copie più
  vecchie. Le copie di prima dell'ultimo svuotamento si cancellano entro pochi minuti. La pulizia non la fa una visita. Le copie
  stanno su disco compresse. Se una copia non si può scrivere, la pagina arriva lo stesso, calcolata.
- <a id="r12"></a>**R12** — Dopo un aggiornamento di WordPress, del plugin, del tema, di un altro plugin o delle
  traduzioni le copie fatte prima non si usano più. Lo dicono le date dei file, non un numero di versione che qualcuno
  deve alzare.
- <a id="r13"></a>**R13** — Tutti i lavori programmati di WordPress continuano a girare anche quando tutte le pagine
  arrivano dalla copia: gli aggiornamenti dei dati dello shard, ma anche una news con la pubblicazione programmata.
- <a id="r14"></a>**R14** — Una pagina pronta costa al server meno di 0,05 secondi, quando non è il momento del controllo di
  [R5](#r5).
- <a id="r15"></a>**R15** — Il meccanismo sta nel plugin e non contiene nomi di Sardegna Sentieri: parametri, impostazioni e dati
  propri di un sito li dichiara il tema, con filtri descritti nel `README.md`.
- <a id="r16"></a>**R16** — Disattivando il plugin spariscono le copie e ciò che la cache ha aggiunto fuori dalla sua
  cartella. Se il plugin viene tolto o riportato a una versione senza cache, o se il codice della cache ha un errore, il
  file rimasto non fa niente: sito e pannello funzionano come prima. Quando il plugin torna, le copie di prima non si
  usano.
- <a id="r17"></a>**R17** — Se un contenuto o un dato cambia mentre una pagina si sta calcolando, quella pagina non resta
  come copia valida. Una pagina che usa un dato temporaneo scade insieme a quel dato, se il plugin non ne conosce la
  fonte; se la conosce, conta che il dato cambi, non che scada.
- <a id="r18"></a>**R18** — Per una pagina senza copia parte un calcolo per volta e le altre richieste aspettano quel risultato,
  per un tempo massimo. Se la pagina non si può salvare, o il calcolo si interrompe, le altre non si mettono in fila.
- <a id="r19"></a>**R19** — Una modifica fatta nel database senza passare da WordPress (client MySQL, dump caricato,
  script) si vede entro un minuto, senza premere il pulsante. Al massimo una volta al minuto il plugin confronta
  l'impronta delle sole tabelle da cui nascono le pagine; le tabelle degli altri plugin non contano. Le tabelle e le
  impostazioni che contano sono in un elenco solo, lo stesso di [R4](#r4). Se il database non risponde, le copie
  continuano a essere servite. Una modifica fatta da WordPress non fa ricalcolare la pagina due volte.
- <a id="r20"></a>**R20** — I parametri dichiarati dal sito fanno parte della copia: quando l'elenco cambia, le copie fatte con
  l'elenco di prima non si usano più.
- <a id="r21"></a>**R21** — Una copia che non si è potuta controllare per un problema del server, per esempio un file con
  i permessi sbagliati, non si usa: la pagina si calcola. I comandi lanciati come `root` non lasciano file che il sito non
  può aggiornare.

## Rischi

Tutti risolti prima di partire. Le soluzioni sono state provate il 29/12/2026 con un prototipo usa e getta, fuori dai
repo, su una copia isolata del sito con le stesse versioni di WordPress, PHP, database, server web e plugin della
produzione, e con un finto shard modificabile: 16 pagine di tutti i tipi.

- **Una pagina vecchia passa per attuale.** Soluzione: [R4](#r4), [R5](#r5) e [R17](#r17). Prova: 6 dati cambiati nello
  shard (sentiero, POI, configurazione, avviso, elenco dei sentieri, ente) si vedono da soli; alla fine le 16 copie sono
  uguali alla pagina calcolata in quel momento; 15 modifiche arrivate durante il calcolo di una pagina non hanno mai
  lasciato una copia vecchia. Un'impostazione che il tema legge in blocco, senza chiederla per nome, si vede alla visita
  dopo.
- **La pagina di una persona arriva a un'altra.** Soluzione: [R8](#r8), una pagina da salvare si calcola senza cookie e
  senza dati di chi la chiede. Prova: 16 pagine chieste con un segno di riconoscimento in ogni intestazione, il segno non
  compare in nessuna copia; la barra di chi è collegato non arriva a un visitatore; l'indirizzo di rete di chi visita non
  finisce in nessuna copia.
- **La cache si svuota troppo spesso.** Il rischio era reale: i controlli dello shard scrivono ogni minuto la data dell'ultimo
  giro, e WordPress e WPML scrivono i loro appunti interni. Soluzione: [R4](#r4) e [R5](#r5). Prova: 4 giri di aggiornamento con
  dati uguali, 160 visite e un redattore con una news aperta non svuotano niente e non fanno ricalcolare nessuna pagina.
- **Molte richieste insieme dopo uno svuotamento.** Soluzione: [R18](#r18). Prova: 60 richieste insieme della stessa
  pagina fanno un solo calcolo e finiscono in 1 secondo, contro 60 calcoli e 8 secondi senza cache. Per pagine diverse il
  costo è quello di oggi, mai di più.
- **Un indirizzo costruito apposta sporca la copia, o uno buono smette di funzionare.** Il rischio era reale: oggi un
  parametro inventato finisce nei link della pagina. Soluzione: [R3](#r3). Prova: 44 indirizzi manomessi, più
  intestazioni, host e percorsi, non sporcano nessuna copia; 14 indirizzi con parametri di WordPress, vecchi link, mappa e
  sblocco del plugin di sicurezza rispondono come senza cache.
- **Le copie riempiono il disco.** Soluzione: [R11](#r11). Prova: con 70.000 copie la pulizia ne toglie 26.000, le più
  vecchie, in 1,3 secondi e con 29 MB di memoria. Una copia compressa pesa in media 27 KB: in 1 GB ne stanno circa 37.000.
  Rigiocando le 997.000 pagine servite il 28/12, con quel massimo il 76% arriva dalla copia.
- **Una modifica fatta fuori da WordPress non si vede.** Soluzione: [R19](#r19). Prova: titolo di una news, nome di una
  categoria, un'impostazione e una news tolta, cambiati con un client MySQL, e un dump caricato mentre il sito riceveva
  visite: tutto si vede da solo, e alla fine le 16 copie sono uguali alla pagina calcolata. Il controllo costa circa 0,03
  secondi in locale e meno di 0,1 in produzione.
- **Un altro plugin scrive nel database di continuo e svuota la cache.** Il rischio era reale: in produzione, in 23 minuti
  di confronto in sola lettura, 11 impostazioni sono cambiate senza che nessuno toccasse i contenuti, e il plugin di
  sicurezza ne scrive altre durante le visite, decine di volte al giorno. Soluzione: [R4](#r4). Prova: con gli stessi
  plugin della produzione, 4 giri di aggiornamento, 160 visite e un redattore nel pannello, nessuno svuotamento e nessun
  ricalcolo; un'impostazione cambiata 20 volte mentre una pagina la leggeva per la prima volta si è sempre vista alla
  visita dopo. Se uno sfugge, la cache si svuota più spesso ma nessuna pagina resta vecchia, e il riquadro di [R10](#r10)
  ne dice il nome.
- **Un dato temporaneo che scade rifà tutta la cache.** Il rischio era reale: tutte le pagine leggono l'elenco degli
  shard, che il plugin tiene per un giorno, o per un'ora quando la sua fonte non risponde; alla scadenza si ricalcolavano
  tutte insieme. Soluzione: [R17](#r17). Prova: l'elenco scade o si rilegge uguale e le pagine restano pronte; cambia
  davvero e si ricalcolano.
- **Un dato dello shard che cambia svuota tutto.** Gli elenchi che il sito copia a intervalli stanno nelle impostazioni:
  quando cambiano davvero, si svuotano tutte le copie e non una sola. Prova, rigiocando le visite del 28/12 con uno
  svuotamento ogni 5 minuti per tutto il giorno: il 58% delle pagine arriva comunque dalla copia, il 98% quando i filtri
  delle liste passano in POST.
- **La cache toglie lavoro al plugin di sicurezza.** Il rischio era reale: nascondendo l'indirizzo di chi visita, i
  blocchi non valevano più. Soluzione: [R8](#r8). Prova, con la protezione che parte prima di WordPress come in
  produzione: un visitatore bloccato e un programma bloccato per nome sono fermati anche quando la copia è pronta, un
  blocco nuovo entro circa 4 secondi; chi chiede troppe pagine da calcolare è rallentato come oggi.
- **Un rilascio non si vede.** Soluzione: [R12](#r12). Prova: cambiato un solo file PHP del tema, senza toccare la
  versione, le copie di prima non si usano più; lo stesso aggiornando un altro plugin. Il controllo guarda circa 300 file
  in 3 millesimi di secondo in produzione.
- **Lo shard è lento e tiene fermo il sito.** Soluzione: [R6](#r6). Prova, con uno shard che non risponde per 20 secondi:
  15 pagine pronte arrivano tutte dalla copia, una sola visita aspetta 2 secondi e le altre 0,04; 120 visite insieme
  finiscono in meno di un secondo.
- **Lo shard risponde a singhiozzo.** Una connessione persa ogni tanto bastava a non salvare le pagine che leggono molti
  dati, come la home. Soluzione: [R6](#r6). Prova, con uno shard finto che perde una richiesta su cinque: tutte le liste,
  la home e le aree si salvano in 2 giri di visite e sono uguali a quelle calcolate con lo shard sano; senza nessuna copia
  di un dato la pagina non si salva.
- **Un guasto della cache ferma il sito.** Il file che risponde prima di WordPress si carica anche nel pannello.
  Soluzione: [R16](#r16) e [R21](#r21). Prova: con un errore di sintassi messo apposta nel codice della cache, o senza il
  plugin, sito e pannello rispondono; con i file di controllo resi illeggibili, la pagina si calcola; un comando lanciato
  come `root` non blocca niente.

## Out of scope

- Cambiare i filtri delle liste e il blocco dei crawler sul server: il team li segue a parte.
- Un avviso mandato dallo shard al sito quando un dato cambia.
- La cache delle risposte delle API dello shard e di Elasticsearch.

## Moduli toccati

Previsti, tutti in `wp-package`:

- `includes/page-cache.php` (nuovo): interruttore, salvataggio, svuotamento, filtri per i temi;
- `includes/page-cache-dropin.php` (nuovo): il file che risponde prima di WordPress, copiato in `wp-content/advanced-cache.php`;
- `includes/live.php`, `includes/data-refresh.php`, `includes/settings.php`, `includes/grid.php`, `includes/detail-render.php`;
- `index.php`, `uninstall-cleanup.php`, `README.md`, `CHANGELOG.md`, `languages/`, `tests/php/`.
