> Ticket: oc:9211
> Stato: chiusa il 2026-12-23 · approvata il 2026-12-22, con [requisiti aggiunti](notes.md#modifiche-ai-requisiti) il 2026-12-23

# Vista Elenco | Mappa nelle griglie di percorsi

## Cosa cambia
Lo shortcode `[wmwp_tracks_grid]` mostra il selettore «Elenco | Mappa» della ricerca `[wmwp_search]`. In vista Mappa si
vedono tutti i percorsi della griglia con i filtri scelti, non solo quelli della pagina corrente. Lo stesso selettore c'è per
i punti di interesse, nella griglia `[wmwp_pois_grid]` e nella ricerca, con i punti vicini raggruppati in un cerchio.

## Perché
La redazione del cliente ha chiesto, nella formazione del 21/12/2026 e nel ticket, di vedere sulla mappa anche i percorsi
di un'area e degli altri elenchi, come già succede nella ricerca.

## Punto di partenza
La griglia usa già `assets/js/search.js` e `templates/search.php`, che contengono selettore e mappa. Oggi il selettore
resta nascosto perché la source `grid` (`assets/js/source-grid-tracks.js`) non registra `map`, e la rotta
`wmwp/v1/tracks` (`includes/grid.php`) restituisce solo i percorsi della pagina corrente, senza l'elenco completo degli id.

## Requisiti
- <a id="r1"></a>**R1** — Una griglia `[wmwp_tracks_grid]`, anche fissata su un'area, ha il selettore «Elenco | Mappa» se il tema lo accende nella sua configurazione (filter `wmwp_grid_config`). Si apre sull'elenco, che resta com'è. Senza accenderlo la griglia è quella di prima.
  - Verifica: [grid-render.php](../../../tests/php/grid-render.php) › `mappa spenta di base (oc:9211): nessun indirizzo delle tracce`
  - Verifica: [grid-render.php](../../../tests/php/grid-render.php) › `mappa accesa: indirizzo delle tracce nella source`
- <a id="r2"></a>**R2** — La mappa mostra tutti i percorsi trovati, di tutte le pagine dell'elenco: il numero dei risultati è lo stesso nelle due viste. I percorsi senza tracciato sono dichiarati nella nota sotto la mappa, come nella ricerca.
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `mappa: tutti i percorsi, non solo quelli della pagina`
  - Verifica: a mano — sviluppo, 2026-12-22: nel browser in locale stesso numero nelle due viste, 170 percorsi in Sentieri e 14 in Supramontes
- <a id="r3"></a>**R3** — Testo cercato e filtri valgono per le due viste: cambiandoli in vista Mappa la mappa si aggiorna, e tornando all'elenco si trovano gli stessi risultati.
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `rotta con map=1 e un filtro: tutti quelli del filtro`
  - Verifica: a mano — sviluppo, 2026-12-22: nel browser in locale, filtro e testo cambiati in mappa e in elenco, stessi risultati (63 e 63 con un filtro)
- <a id="r4"></a>**R4** — La vista sta nell'indirizzo (`?view=map`), come nella ricerca: ricaricare la pagina, aprire un link condiviso e il tasto Indietro mostrano la vista scritta nell'indirizzo.
  - Verifica: [source-grid-tracks.test.js](../../../tests/js/source-grid-tracks.test.js) › `pagina aperta con ?view=map: il risultato del server è di una pagina sola, i percorsi si chiedono tutti`
  - Verifica: a mano — sviluppo, 2026-12-22: nel browser in locale, pagina ricaricata e tasto Indietro con `?view=map`
- <a id="r5"></a>**R5** — Il clic su un percorso della mappa apre la sua card, uguale a quella dell'elenco, con il link al dettaglio.
  - Verifica: [source-grid-tracks.test.js](../../../tests/js/source-grid-tracks.test.js) › `mappa: nome, codice e indirizzo dalle card della rotta; il riquadro al clic mostra la stessa card`
- <a id="r6"></a>**R6** — Nelle griglie non ci sono caselle, barra della selezione né scarico dei file.
  - Verifica: [grid-render.php](../../../tests/php/grid-render.php) › `mappa accesa: nessun indirizzo per lo scarico`
  - Verifica: [grid-render.php](../../../tests/php/grid-render.php) › `script della griglia: mappa sì, scarico no`
- <a id="r7"></a>**R7** — La vista mappa è un solo componente per ricerca e griglie: nessuna copia del codice.
  - Verifica: [track-map.js](../../../assets/js/track-map.js) › `source`
  - Verifica: [track-map.test.js](../../../tests/js/track-map.test.js) › `source(): tracce con nome, codice, indirizzo e colore del layer; quelle senza geometria in missing`
- <a id="r8"></a>**R8** — [UX] Il selettore si usa da tastiera e lo screen reader dice quale vista è attiva (WCAG 2.2 AA).
  - Verifica: a mano — sviluppo, 2026-12-22: in locale, tastiera, axe (WCAG 2.2 A e AA) senza violazioni e VoiceOver in Safari, che legge «Elenco selezionato pulsante»
- <a id="r9"></a>**R9** — Il file della mappa (800 KB), i tracciati e i dati di tutti i percorsi si scaricano solo aprendo la mappa. Tornare a una vista già aperta con gli stessi filtri non richiede di nuovo i dati.
  - Verifica: [source-grid-tracks.test.js](../../../tests/js/source-grid-tracks.test.js) › `elenco, mappa, elenco, mappa con gli stessi filtri: una richiesta sola oltre alla pagina del server`
  - Verifica: a mano — sviluppo, 2026-12-22: nel browser in locale, in elenco nessuna richiesta del file della mappa né dei tracciati
- <a id="r10"></a>**R10** — La griglia `[wmwp_pois_grid]` e la scheda dei punti di interesse della ricerca hanno il selettore «Elenco | Mappa» se il tema lo accende. Si aprono sull'elenco. Senza accenderlo restano com'erano. La scheda «Tutti» non ha la mappa. Per i punti di interesse non ci sono selezione né scarico.
  - Verifica: [grid-render.php](../../../tests/php/grid-render.php) › `griglia dei POI: mappa ' . ( $map ? 'accesa' : 'spenta' ) . ' come nella source`
  - Verifica: [source-pois.test.js](../../../tests/js/source-pois.test.js) › `mappa spenta nella source: nessuna mappa registrata`
  - Verifica: a mano — sviluppo, 2026-12-23: nel browser, in «Tutti» niente mappa, e nessuna casella né scarico per i punti
- <a id="r11"></a>**R11** — La mappa mostra tutti i punti di interesse trovati, di tutte le pagine: il totale è lo stesso nelle due viste, e quelli senza posizione sono dichiarati nella nota. Testo, filtri e indirizzo (`?view=map`) valgono come per i percorsi.
  - Verifica: [search-pois.php](../../../tests/php/search-pois.php) › `mappa accesa: con map=1 tutti i punti, qualunque pagina`
  - Verifica: [search-pois.php](../../../tests/php/search-pois.php) › `mappa con un filtro: tutti quelli del filtro`
  - Verifica: [source-pois.test.js](../../../tests/js/source-pois.test.js) › `mappa: un punto raggruppabile per POI, con nome e colore del tema; quelli senza posizione in missing`
  - Verifica: a mano — sviluppo, 2026-12-23: in locale con i dati di UAT, 955 punti in elenco e 955 sulla mappa; filtro, testo, `?view=map` e Indietro; nella ricerca, cambiando scheda durante il caricamento, la mappa di prima sparisce subito
- <a id="r12"></a>**R12** — I punti vicini diventano un cerchio con il loro numero, alla stessa distanza usata dalle app. Ingrandendo il cerchio si divide. Il clic su un cerchio avvicina la mappa a quei punti.
  - Verifica: [map-clusters.test.js](../../../tests/js/map-clusters.test.js) › `staysTogether(): vero se al massimo ingrandimento i punti stanno ancora entro la distanza dei gruppi`
  - Verifica: a mano — sviluppo, 2026-12-23: nel browser, il clic su un cerchio da 144 punti porta lo zoom da 8,3 a 11,9 e il cerchio si divide
- <a id="r13"></a>**R13** — Il clic su un punto apre la sua card, con il link alla scheda. Se i punti di un cerchio non si dividono nemmeno al massimo ingrandimento, il clic apre le loro card una sotto l'altra.
  - Verifica: [source-pois.test.js](../../../tests/js/source-pois.test.js) › `mappa: un punto raggruppabile per POI, con nome e colore del tema; quelli senza posizione in missing`
  - Verifica: a mano — sviluppo, 2026-12-23: nel browser, un punto apre la sua card; tre punti nello stesso posto aprono tre card, anche a 390px
- <a id="r14"></a>**R14** — Si raggruppano solo i punti dei risultati: le mappe dei percorsi e quelle delle schede restano come sono.
  - Verifica: [map-clusters.test.js](../../../tests/js/map-clusters.test.js) › `splitClustered(): senza punti da raggruppare la mappa riceve lo stesso GeoJSON di prima`
  - Verifica: a mano — sviluppo, 2026-12-23: mappa di un'area e di tre schede disegnate con il file di prima e con quello nuovo, zero pixel diversi
- <a id="r15"></a>**R15** — Le posizioni e le card di tutti i punti di interesse si chiedono solo aprendo la mappa.
  - Verifica: [source-pois.test.js](../../../tests/js/source-pois.test.js) › `elenco: niente map=1 né id, anche con la mappa accesa nella source`
  - Verifica: a mano — sviluppo, 2026-12-23: nel browser, in elenco nessuna richiesta della mappa

## Rischi
Superati: la configurazione delle source si legge una volta sola per tutte le card, e nella ricerca mappa, selezione e
scarico sono stati riprovati nel browser. Il peso degli elenchi grandi è stato misurato con i dati di UAT
([numeri nelle note](notes.md#decisioni)): i 616 sentieri sono completi in circa 9 secondi e si vedono mentre arrivano.
Resta aperto, spiegato nella [pagina di conoscenza](../../knowledge/9003-griglie-dei-percorsi-e-slider.md), che i totali
possono differire dalla ricerca fino al rinnovo della copia. Un punto di interesse dello shard ha le coordinate scambiate:
non guasta più la mappa, ma va corretto in Nova ([follow-up](notes.md#follow-up)).

## Out of scope
- Selezione e scarico fuori dalla ricerca.
- Perimetro dell'area sulla mappa.

## Moduli toccati
`includes/grid.php`, `includes/search.php`, `includes/search-pois.php`, `includes/map.php`, `assets/js/search.js`,
`assets/js/source-grid-tracks.js`, `assets/js/source-tracks.js`, `assets/js/source-pois.js`, `assets/js/track-map.js`,
`map/src` e il compilato in `assets/dist`, `languages`, `index.php` (versione 0.14.0), test in `tests/js` e `tests/php`,
`README.md`, `map/README.md`, `CHANGELOG.md`, `docs/knowledge/9003-griglie-dei-percorsi-e-slider.md` e il rimando nella
pagina 9000.
