> Ticket: oc:9211
> Overview approvata il 2026-12-22 · impronta `83fd43b660f3e27dfcdcd4b8dada1dc143db5920`

# Notes — Vista Elenco | Mappa negli elenchi di percorsi

## Modifiche ai requisiti

### 2026-12-23 — Mappa dei punti di interesse
- **Requisito:** [R10](overview.md#r10)
- **Effetto:** aggiunto
- **Decide:** dev
- **Perché:** i punti di interesse hanno la stessa vista dei percorsi, nella griglia e nella ricerca. Supera la voce «Griglia dei punti di interesse» di «Out of scope».
- **Testo nuovo:**
  > La griglia `[wmwp_pois_grid]` e la scheda dei punti di interesse della ricerca hanno il selettore «Elenco | Mappa» se il tema lo accende. Si aprono sull'elenco. Senza accenderlo restano com'erano. La scheda «Tutti» non ha la mappa. Per i punti di interesse non ci sono selezione né scarico.

### 2026-12-23 — Stessi punti in elenco e in mappa
- **Requisito:** [R11](overview.md#r11)
- **Effetto:** aggiunto
- **Decide:** dev
- **Perché:** come per i percorsi.
- **Testo nuovo:**
  > La mappa mostra tutti i punti di interesse trovati, di tutte le pagine: il totale è lo stesso nelle due viste, e quelli senza posizione sono dichiarati nella nota. Testo, filtri e indirizzo (`?view=map`) valgono come per i percorsi.

### 2026-12-23 — Punti vicini raggruppati
- **Requisito:** [R12](overview.md#r12)
- **Effetto:** aggiunto
- **Decide:** dev
- **Perché:** 954 punti sulla Sardegna intera si coprono; le app li raggruppano già.
- **Scartato:** i punti senza raggruppamento, illeggibili da lontano.
- **Testo nuovo:**
  > I punti vicini diventano un cerchio con il loro numero, alla stessa distanza usata dalle app. Ingrandendo il cerchio si divide. Il clic su un cerchio avvicina la mappa a quei punti.

### 2026-12-23 — Card al clic
- **Requisito:** [R13](overview.md#r13)
- **Effetto:** aggiunto
- **Decide:** dev
- **Perché:** come per i percorsi.
- **Scartato:** l'apertura a ventaglio delle app, che da telefono si legge peggio.
- **Testo nuovo:**
  > Il clic su un punto apre la sua card, con il link alla scheda. Se i punti di un cerchio non si dividono nemmeno al massimo ingrandimento, il clic apre le loro card una sotto l'altra.

### 2026-12-23 — Le altre mappe non cambiano
- **Requisito:** [R14](overview.md#r14)
- **Effetto:** aggiunto
- **Decide:** dev
- **Perché:** la mappa è una sola per tutto il sito.
- **Testo nuovo:**
  > Si raggruppano solo i punti dei risultati: le mappe dei percorsi e quelle delle schede restano come sono.

### 2026-12-23 — Dati dei punti solo a mappa aperta
- **Requisito:** [R15](overview.md#r15)
- **Effetto:** aggiunto
- **Decide:** dev
- **Perché:** l'elenco non deve pesare di più.
- **Testo nuovo:**
  > Le posizioni e le card di tutti i punti di interesse si chiedono solo aprendo la mappa.

## Divergenze dal piano, task per task

Nessuna nei Task 1-4. Le dipendenze di `wmwp-source-grid-tracks` in `includes/search.php` sono state aggiunte insieme al
Task 1, perché il test sta in `tests/php/grid-render.php`.

- **Task 7 e 8, in più:** opzione `bounds` della mappa, `framed()` in `clusters.js` e `wmwp_parse_map_bounds()` in
  `includes/map.php`, con le loro prove. Il motivo è il punto con le coordinate scambiate, sotto «Bug trovati».
- **Task 7:** il clic su un gruppo apre le card anche quando la mappa è già al massimo ingrandimento, non solo quando lo dice
  `staysTogether()`. OpenLayers misura la distanza dal primo punto del gruppo, quindi due punti ai lati opposti possono
  distare fino al doppio e restare insieme.

## Bug trovati

- `tests/php/detail-print.php` e `tests/php/detail-render.php` falliscono nell'ambiente locale anche sul codice di `develop`:
  lo shard locale risponde 500 e il file locale che gli dà l'indirizzo lo tiene sempre configurato. Non dipendono da
  questo lavoro.
- **Stile delle linee perso nelle griglie** (trovato nel riepilogo del diff): `source-grid-tracks.js` leggeva `map_style`, ma
  `wmwp_render_tracks_grid()` non lo passava. Ora prende quello della source `tracks`; prova in `grid-render.php`. Su Forestas
  non si vedeva, perché il tema non usa `map_style`.
- **Un punto dello shard ha latitudine e longitudine scambiate:** «Luogosanto, arrivo SI Z02» (id 624 su UAT, 623 in
  produzione) ha `[41.050692, 9.205741]` e cade in Etiopia. La mappa dei punti si apriva su mezza Africa. Ora si inquadra
  sui punti dentro il riquadro dell'app (`MAP.bbox`), come le app. Il dato resta da correggere, vedi «Follow-up».
- **Pagina di conoscenza di oc:9003:** diceva che nella griglia il campo di testo è nascosto, invece si vede. Corretta.

## Decisioni

- **Review della mappa dei punti** (2026-12-23): un agente senza contesto per repo, nessun punto bloccante. Corretti i
  quattro punti di `wp-package`: la nota diceva che si vedevano tutti i risultati anche con un punto fuori dalla vista;
  cambiando scheda restava per qualche secondo la mappa di quella di prima, che continuava a scaricare; tornando alla
  mappa i punti si richiedevano; un test della griglia passava anche senza card. Provato nel browser: al cambio di scheda
  la mappa sparisce subito e i tracciati si fermano, e fra mappa, elenco e mappa la richiesta dei punti è una sola.
- **Review:** due agenti senza contesto in momenti diversi, nessun punto bloccante. Il secondo ha chiesto tre pulizie: source
  rilette solo con la mappa accesa, un test sulle richieste annullate che non provava ciò che diceva, un commento
  impreciso. Dopo le correzioni ha ricontrollato: nessun bloccante e nessuna pulizia.
- **Due script piccoli anche con la mappa spenta:** `track-api.js` e `track-map.js` (19 KB non compressi) sono dipendenze
  fisse della griglia dei percorsi. Il file grande della mappa si carica solo aprendola.
- **Prova nel browser** con lo shard locale fermo: tracciati e ricerca per testo letti dallo shard di dev, in sola lettura,
  con un file temporaneo attivo solo per il browser di prova. Gli id locali e quelli di dev non coincidono sempre, quindi
  in quella prova alcune linee stanno fuori dalla loro area: il dato giusto si vede su dev dopo il rilascio.
- **2026-12-23, prova con i dati di UAT** (supera la voce sopra): WordPress locale collegato in sola lettura allo shard di
  UAT. Totali uguali in elenco e in mappa, e uguali al sito di UAT. Tempi da un computer in ufficio, dal clic su «Mappa»:

  | Pagina | Percorsi | Richieste | Tracciati | Mappa completa |
  |---|---|---|---|---|
  | Sentieri | 616 | 62 | 13,6 MB | 8,7 s |
  | Itinerari | 108 | 11 | 5,0 MB | 2,3 s |
  | Cammini | 52 | 6 | 4,3 MB | 1,9 s |
  | Area Supramontes | 109 | 11 | 3,0 MB | 2,1 s |
  | Ricerca unica | 776 | 78 | 22,9 MB | 13,1 s |

  La mappa compare in meno di mezzo secondo (1,4 s nella ricerca) e le linee si aggiungono mentre arrivano.
- **Accessibilità:** axe (WCAG 2.2 A e AA) senza violazioni in elenco e in mappa, a 1440, 1024 e 390px, in italiano e
  inglese. Da tastiera il selettore si raggiunge dopo «Cerca», Invio apre la mappa e il focus resta sul pulsante.
- **VoiceOver in Safari** (da AppleScript, `move right` e `content of last phrase`): «170 sentieri», «Vista dei risultati
  gruppo», «Elenco selezionato pulsante», «Mappa pulsante», azione → «selezionato», poi «Mappa dei risultati zona», i
  comandi della mappa, la nota e il testo con «link Vai alla ricerca». Nessuna correzione necessaria.

- **Mappa dei punti, prova con i dati di UAT** (2026-12-23): 955 punti in elenco e 955 sulla mappa, nella pagina e nella
  scheda della ricerca, in italiano e in inglese, a 1440, 1024 e 390px. Provati filtri, testo, `?view=map`, Indietro, cambio
  di scheda, clic su un cerchio, su un punto e su tre punti nello stesso posto (tre card). In elenco nessuna richiesta
  della mappa.
- **Le altre mappe non cambiano** (2026-12-23): la mappa di Supramontes e quelle di tre schede (sentiero, itinerario, punto di
  interesse) disegnate con il file di prima e con quello nuovo sono identiche, zero pixel diversi. Selezione e scarico nella
  ricerca provati.
- **Accessibilità della mappa dei punti** (2026-12-23): axe (WCAG 2.2 A e AA) senza violazioni con la mappa e con il riquadro
  aperto; tastiera; VoiceOver in Safari legge numero, selettore, mappa, comandi e nota. Nessuna correzione necessaria.
- **Peso:** il file della mappa cresce di 4 KB; i dati di tutti i punti sono circa 490 KB, 86 compressi, e si chiedono solo
  aprendo la mappa.

## Follow-up

- **Punto con le coordinate scambiate:** «Luogosanto, arrivo SI Z02» va corretto in Nova su UAT (624) e in produzione (623):
  latitudine 41.050692, longitudine 9.205741.
- **Lo shard non comprime i tracciati:** `api/ec/track/multiple` risponde senza gzip su UAT e in produzione. Dieci
  tracciati di produzione pesano 295 KB e compressi sarebbero 84. Riguarda la configurazione dello shard e
  alleggerirebbe anche la ricerca di oggi.
