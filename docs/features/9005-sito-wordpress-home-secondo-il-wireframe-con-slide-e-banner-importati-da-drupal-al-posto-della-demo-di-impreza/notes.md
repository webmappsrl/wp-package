> Ticket: oc:9005
> Overview approvata il 2026-11-27 · impronta `365987c5fbd090c638dfbb6affbfb537a26531e7`

# Notes — Mappa delle aree, conteggi della copia delle tracce e POI scelti dal tema

## Modifiche ai requisiti

### 2026-11-27 — Numeri dentro le aree e card della mappa come la tavola del tema
- **Requisito:** [R1](overview.md#r1)
- **Effetto:** modificato
- **Decide:** Rubens («nel wireframe sono mostrati numeri all'interno di ognuna», «tutta la sezione di aree territoriali
  ha uno stile diverso dal wireframe»)
- **Perché:** la tavola del sito Forestas ha il numero di percorsi dentro ogni area, la voce «area selezionata» nella
  legenda, l'area con più percorsi scelta all'inizio e nella card un'etichetta e una riga dopo il numero; sono parti
  generiche della mappa (il numero, la legenda, la scelta iniziale) o testi che il tema dà (`card_tag`, `count_detail`,
  `list_help` del filter `wmwp_area_map_config`). Il punto del numero è il polo di inaccessibilità dell'area più grande
  (`wmwp_area_map_pole()`), calcolato dal cron con i path: il centro del riquadro cade fuori dalle aree concave.
- **Scartato:** il centro del riquadro dell'area come punto del numero.
- **Testo nuovo:**
  > Il tema mostra la mappa delle aree di un overlay del `config.json` con una funzione e uno shortcode del plugin;
  > l'overlay lo indica il tema, e senza indicazione vale il primo overlay con aree. L'SVG ha le aree disegnate dalle
  > loro geometrie, senza nessuna geometria scritta nel codice: proiettate quando l'overlay si rinnova, con la
  > correzione per la latitudine, e senza semplificare un'area per conto suo, così due aree vicine hanno lo stesso
  > confine, senza fessure né sovrapposizioni. Ogni area ha il colore della sua fascia di numero di percorsi; fasce e
  > colori li dà il tema; sotto c'è la legenda scritta, con anche l'area scelta. Il numero di percorsi di ogni area
  > sta dentro l'area, nel suo punto più lontano dai bordi (calcolato con le geometrie), all'inizio è scelta l'area
  > con più percorsi, e il tema può dare un'etichetta della card, una riga dopo il numero di percorsi e un testo
  > d'aiuto dell'elenco.

### 2026-11-27 — Categoria dei POI scelti dal tema
- **Requisito:** [R5](overview.md#r5)
- **Effetto:** modificato
- **Decide:** Rubens («la sezione punti di interesse ha uno stile diverso dal wireframe»)
- **Perché:** la tavola del tema mostra la categoria del POI come etichetta di ogni card; la copia dei POI ha già i tipi.
- **Scartato:** leggere la copia dei POI dal tema.
- **Testo nuovo:**
  > Il plugin dà i primi N POI della copia dei POI filtrati da un campo e ordinati da un altro, entrambi indicati dal
  > tema fra le proprietà del `pois.geojson`, nella lingua chiesta, con nome, estratto, immagine, categoria (il primo
  > tipo, nella lingua o in quella di ripiego) e indirizzo del dettaglio; il tema può chiedere solo i POI con
  > immagine. La copia conserva i campi che il tema indica, e la scelta si calcola quando la copia si salva.

### 2026-11-30 — POI scelti dalla redazione in testa alla selezione
- **Requisito:** [R5](overview.md#r5)
- **Effetto:** modificato
- **Decide:** Rubens («si può fare lo stesso anche per i punti di interesse come fanno loro su Drupal, cioè per quelli
  in evidenza?»; scelta diretta, «ok best»)
- **Perché:** il tema lascia scegliere alla redazione i POI in evidenza della home; il plugin calcola la selezione, e i
  POI scelti devono entrare lì, prima della regola, anche senza immagine o senza traduzione.
- **Scartato:** leggere la copia dei POI dal tema e comporre la lista lì.
- **Testo nuovo:**
  > Il plugin dà i primi N POI della copia dei POI: prima quelli scelti dal tema (`pinned`), nell'ordine dato, in ogni
  > lingua e senza filtro né obbligo di immagine (un POI scelto senza traduzione ha nome ed estratto in italiano,
  > con la lingua indicata); poi quelli filtrati da un campo e ordinati da un altro, entrambi indicati dal tema fra
  > le proprietà del `pois.geojson`, senza doppioni. Ogni POI nella lingua chiesta, con nome, estratto, immagine,
  > categoria (il primo tipo, nella lingua o in quella di ripiego) e indirizzo del dettaglio; il tema può chiedere
  > solo i POI con immagine. La copia conserva i campi che il tema indica, e la scelta si calcola quando la copia si
  > salva o quando il tema lo chiede (`wmwp_poi_selections_refresh()`).

### 2026-11-27 — Km per termine e per attività nei conteggi
- **Requisito:** [R4](overview.md#r4)
- **Effetto:** modificato
- **Decide:** Rubens («i km cmq non devono essere valori finti hardcoded»)
- **Perché:** le card del catasto e del catalogo nella home del child mostravano un valore finto fisso per i km. I km si
  sommano dalla copia delle tracce, che ha già `distance`, nello stesso giro dei conteggi; un termine senza km non ha
  la voce, così il tema sa quando non mostrarli. Il 27/11 l'indice dello shard dà 0 per tutte le tracce, su dev e UAT
  (cause nelle note di wp-forestas, Follow-up).
- **Scartato:** un valore finto nel tema.
- **Testo nuovo:**
  > Il plugin dà, calcolati quando la copia delle tracce si salva: quante tracce ha ogni termine di una tassonomia,
  > attività comprese, e quanti km (somma della lunghezza delle tracce; un termine senza km non ha la voce); quante ne
  > ha ogni layer, anche per termine (per esempio i sentieri di un'area); gli stessi conteggi per tipo di percorso; quante ne ha ogni gruppo di una regola del tema che mette ogni traccia in un gruppo solo (per esempio
  > i colori di un semaforo); la data in cui la copia è stata accettata. Senza copia restituiscono «nessun dato», mai
  > zero.

## Divergenze dal piano, task per task

### Task 2: POI scelti dal tema

Il filter `wmwp_poi_selections` accetta anche `pinned`, gli id scelti dalla redazione, in testa alla selezione; le voci
hanno `name_lang` per un POI scelto senza traduzione, e `wmwp_poi_selections_refresh()` ricalcola le selezioni quando
le scelte del tema cambiano, non solo quando si scrive la copia. Vedi «Modifiche ai requisiti», [R5](overview.md#r5).

### Task 4: Mappa delle aree, card ed elenco

I template partono dalla versione 2 (`/* wp-package area-map v2 */`): la prima versione è cambiata durante il lavoro (i
numeri nelle aree e la card della tavola del tema), prima di qualunque rilascio, e il commento di versione serve a chi
sovrascrive i template. Gli altri template del plugin non hanno la versione: va introdotta qui perché la mappa è la prima
con un markup che il JS legge. L'elenco è in ordine alfabetico (senza badare a maiuscole e accenti), non geografico come
le aree: è l'alternativa testuale, e in un elenco di 39 nomi si cerca per nome. Prova del JS nel browser (passo 4): il
30/11, con Claude in Chrome sulla home locale di Forestas, scelta di «Romangia e Nurra»: `aria-pressed`, card (nome, «21
percorsi», link `/mappa-interattiva/?layer=42`) e messaggio di stato aggiornati; prima, il 27/11, la scelta con Invio e
Spazio da tastiera con Playwright.

### Task 3: Path SVG delle aree preparati dal cron

Il piano diceva coordinate arrotondate a un decimale e path assoluti (`M … L … Z`). Con i dati del dev (27/11)
l'overlay «Aree geografiche», 39 aree, dava 172 kB di path (57 kB compressi): troppo per la pagina più visitata. Ora le
coordinate sono intere (un pixel su 800) e i path usano gli spostamenti relativi (`M x,y l dx,dy … z`): 70 kB, 16 kB
compressi; «Aree Catastali», 7 aree, 21 kB. Il confine condiviso resta identico perché gli spostamenti partono da
coordinate già arrotondate: lo verifica `tests/php/area-map-paths.php`. Il view box ha l'altezza arrotondata come i
punti, così il bordo sud cade sul bordo del view box.
*Scartato:* semplificare i confini condivisi una volta sola (più codice, non serve con questi pesi).

## Bug trovati

- **2026-11-27 — Conteggi indietro rispetto alla copia**: il Task 1 scriveva i conteggi solo nel commit del rebuild;
  una copia scritta in un altro modo (comando `wp wmwp tracks-copy load`, un test) lasciava i conteggi vecchi, e la
  mappa delle aree del locale mostrava «0 percorsi» ovunque. Ora conteggi e selezioni dei POI si riscrivono con l'hook
  di scrittura dell'option della copia; il commit aggiorna solo la data di accettazione. Test: `tracks-counts.php` e
  `poi-selections.php`, caso «copia scritta senza commit».
- **2026-11-27 — Il test degli overlay sporcava il sito locale**: `tests/php/app-overlays.php` lancia l'aggiornamento
  degli overlay, che ora scrive anche i path della mappa; il test non salvava quell'option e lasciava sul sito i path
  della fixture. Aggiunta all'elenco delle option salvate e ripristinate.
- **2026-11-27 — POI scelti con il codice WPML della lingua** (review dell'intero branch): con `en-us`, il codice di
  WPML della home inglese, `wmwp_poi_selection()` non trovava la selezione inglese. Ora la selezione si cerca con le
  prime due lettere e l'indirizzo del dettaglio con il codice intero. Test: `poi-selections.php`, caso «codice en-us».
- **2026-11-27 — Log dell'overlay sparito a ogni richiesta** (review): se l'overlay scelto dal tema non era più nel
  `config.json`, la riga di log si scriveva a ogni visita della home. Ora una volta al giorno per overlay. Test:
  `area-map-render.php`.
- **2026-11-27 — Ordine di ripristino nei test** (review): i test ripristinavano i conteggi prima della copia, e
  l'hook di scrittura della copia li ricalcolava sopra quelli salvati. Ora la copia si ripristina per prima.

## Decisioni

- **2026-11-30 — Data della copia solo al commit** (review interna, C1): `wmwp_tracks_counts_build()` non mette più
  `accepted_at`; la scrive solo `wmwp_tracks_copy_commit()`, come diceva il piano, e gli altri ricalcoli (copia scritta
  dal comando `load`, regole del tema cambiate, `wmwp_tracks_counts_refresh()`) conservano quella che c'era. Prima ogni
  ricalcolo segnava la copia come accettata in quel momento, e la home di Forestas mostrava come «Dati del catasto al»
  il giorno di un deploy. I conteggi senza un commit non hanno la data, e il tema non la mostra. Conteggi e selezioni
  si ricalcolano da soli quando il tema dichiara una regola o una selezione che non c'è nei dati salvati: il tema non
  cancella più le option del plugin. *Scartato:* un hash della configurazione del tema (le regole sono callable).
- **2026-11-30 — Il tema non legge la copia dei POI** (review interna di wp-forestas, C3): `wmwp_poi_names()` dà i nomi
  dei POI scelti dalla redazione, e null senza copia, così il tema non cancella la scelta quando la copia manca.

- **2026-11-30 — La webapp con un layer aperto**: `wmwp_webapp_url( 'layer', $id )` dà `#/map?layer=<id>`, il
  parametro che l'url-handler di wm-core legge (provato su `https://1.forestasdev.webmapp.it/#/map?layer=17`, Alta
  Gallura). Serve al tema per aprire la mappa interattiva sull'area scelta nella home (Rubens: «puoi farlo aprire
  nella pagina della mappa interattiva con il layer selezionato?»). Test in `tests/php/webapp-url.php`. *Scartato:*
  comporre l'indirizzo nel tema.

- **2026-11-27 — Conteggi con nomi dei termini e icone**: la home di Forestas mostra i tipi di itinerario per nome e le
  attività con l'icona del set dello shard, che stanno solo nella copia delle tracce; i conteggi portano anche `names`
  (nomi dei termini per lingua) e `icons` (da `taxonomyIcons`), 7 kB in tutto sul dev. *Scartato:* far leggere la copia
  alla home per i nomi.

- **2026-11-27 — Conteggi e selezioni leggono prima l'option piccola**: `wmwp_tracks_counts()` e
  `wmwp_poi_selection()` leggono la copia (1,4 e 1,8 MB) solo se l'option piccola manca, cioè dopo l'aggiornamento da
  una versione che non la scriveva, e la calcolano una volta. Cancellare la copia cancella anche conteggi e selezioni.
  *Scartato:* controllare a ogni richiesta che la copia esista, che costava la lettura della copia intera.
- **2026-11-27 — Testi del JS tradotti dal server**: numero di percorsi e messaggio di stato di ogni area arrivano già
  tradotti nei dati JSON della mappa, invece di passare dai file JSON delle traduzioni del JS (legati all'hash del
  percorso dello script). *Scartato:* `wp_set_script_translations()`, un file in più da rigenerare per due stringhe.
- **2026-11-27 — Traduzioni aggiunte in fondo al `.po`**: le 9 voci nuove sono in coda al file, senza il riordino di
  `msgmerge` (530 righe di differenza, quasi tutte spostamenti): meno conflitti con gli altri branch al merge. Il `.pot`
  è rigenerato con il comando del README.

- **2026-11-27 — Esecuzione nella sessione principale** (Rubens): piano eseguito task per task dalla sessione, con una
  review dell'intero branch alla fine. *Scartato:* un subagente per task con revisore, proposto per le interfacce fra
  repo.

## Follow-up

- **Funzioni lunghe** (review interna, C9): `wmwp_area_map()` (circa 100 righe) e `wmwp_tracks_counts_build()` (circa
  80) restano come sono: dividerle è un refactor senza cambi di comportamento, da fare in un lavoro a sé con i test di
  oggi come rete.
- **Chiave stabile degli overlay nel `config.json`**: oggi un overlay ha solo etichetta, indirizzo (diverso fra
  ambienti) e posizione; il tema lo sceglie per indirizzo, salvato sul sito. Miglioria dello shard da valutare a fine
  lavoro.
- **`tests/php/detail-render.php` fallisce sul WordPress locale di Forestas** (27/11, non dipende da questo lavoro): si
  aspetta nel log «file AWS: HTTP 404», ma il child di Forestas attiva i file `v1` dei dettagli
  (`wmwp_track_json_version`, oc:8997) e il messaggio diventa «file AWS v1/8990.json: HTTP 404; file AWS
  tracks/8990.json: HTTP 404». Senza quel filtro il test passa. Il test andrebbe reso indipendente dal tema attivo.
