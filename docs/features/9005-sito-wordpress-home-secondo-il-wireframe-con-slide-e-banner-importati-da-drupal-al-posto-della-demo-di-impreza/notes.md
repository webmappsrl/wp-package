> Ticket: oc:9005
> Overview approvata il 2026-11-27 · impronta `365987c5fbd090c638dfbb6affbfb537a26531e7`

# Notes — Mappa delle aree, conteggi della copia delle tracce e POI scelti dal tema

## Modifiche ai requisiti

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
  > ha ogni layer; quante ne ha ogni gruppo di una regola del tema che mette ogni traccia in un gruppo solo (per esempio
  > i colori di un semaforo); la data in cui la copia è stata accettata. Senza copia restituiscono «nessun dato», mai
  > zero.

## Divergenze dal piano, task per task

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

- **Chiave stabile degli overlay nel `config.json`**: oggi un overlay ha solo etichetta, indirizzo (diverso fra
  ambienti) e posizione; il tema lo sceglie per indirizzo, salvato sul sito. Miglioria dello shard da valutare a fine
  lavoro.
- **`tests/php/detail-render.php` fallisce sul WordPress locale di Forestas** (27/11, non dipende da questo lavoro): si
  aspetta nel log «file AWS: HTTP 404», ma il child di Forestas attiva i file `v1` dei dettagli
  (`wmwp_track_json_version`, oc:8997) e il messaggio diventa «file AWS v1/8990.json: HTTP 404; file AWS
  tracks/8990.json: HTTP 404». Senza quel filtro il test passa. Il test andrebbe reso indipendente dal tema attivo.
