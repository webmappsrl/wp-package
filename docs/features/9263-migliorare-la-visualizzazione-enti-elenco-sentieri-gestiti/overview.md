> Ticket: oc:9263
> Stato: approvata il 2026-12-30

# Griglia dei percorsi su un elenco di tracce scelto dal tema

## Cosa cambia
`[wmwp_tracks_grid]` può mostrare un elenco preciso di tracce, dato dal tema, invece dei percorsi di un layer. Ricerca,
conteggio, pagine e mappa funzionano come nelle altre griglie. In tutte le griglie dei percorsi la card porta direttamente
alla pagina del percorso.

## Perché
Un tema può avere un elenco di percorsi che non è un layer: in Forestas i sentieri gestiti da un ente. Senza questa opzione
servirebbe una seconda griglia con lo stesso aspetto.

## Punto di partenza
`wmwp_render_tracks_grid()` e la rotta `wmwp/v1/tracks` (`includes/grid.php`) leggono oggi la configurazione del tema dal
filter `wmwp_grid_config` e scelgono i percorsi in `wmwp_tracks_query()` con `layer`. Senza un layer la griglia mostra il
messaggio di dati non disponibili.

Le card usano l'indirizzo per id (`?wmwp_detail=track&wmwp_id=<id>`), che risponde con un 302. È nato con oc:8969 per la
ricerca unica: lì il browser legge Elasticsearch, che dà l'id e non lo slug. Le griglie lo hanno ereditato con oc:9003, ma il
server ha già l'indice con gli indirizzi.

## Requisiti
- <a id="r1"></a>**R1** — Con la chiave `track_ids` nella configurazione, la griglia mostra solo le tracce con quegli id, nell'ordine delle altre griglie. Testo cercato, conteggio, pagine e vista mappa lavorano solo su quelle.
- <a id="r2"></a>**R2** — Un elenco vuoto dà zero percorsi, mai tutti. Un id che non è nella copia delle tracce si ignora.
- <a id="r3"></a>**R3** — L'elenco lo dà solo il tema, dal nome della griglia: un visitatore non può scegliere gli id dall'indirizzo, e `track_ids` vince su `layer` e `grid_area`.
- <a id="r4"></a>**R4** — Dopo una ricerca, il tema può togliere risultati con un filter, che riceve il testo cercato, la configurazione e le tracce della griglia. Senza un filter agganciato non cambia nulla.
- <a id="r5"></a>**R5** — In tutte le griglie dei percorsi la card porta all'indirizzo della pagina nella lingua del visitatore, senza redirect. Se l'indice non ha il percorso, la card usa l'indirizzo per id, come adesso.
- <a id="r6"></a>**R6** — Le griglie con `layer` o con un'area danno gli stessi percorsi di prima. La ricerca unica e la griglia dei punti di interesse non cambiano.
- <a id="r7"></a>**R7** — Il plugin non nomina gli enti: chiavi e filter valgono per qualsiasi elenco di tracce.

## Rischi
Provati il 30/12/2026 con un prototipo fuori dai repo, su una copia isolata del sito.
- **Con un elenco vuoto o sbagliato escono tutti i percorsi.** Lo coprono [R2](#r2) e un test per l'elenco vuoto.
- **L'indirizzo diretto non c'è per un percorso appena aggiunto.** Lo copre [R5](#r5), con un test. Un percorso che cambia nome resta raggiungibile: l'indirizzo vecchio manda al nuovo (oc:8983).
- **In inglese le card restano con l'indirizzo per id.** L'indice chiama l'inglese `en-us`, il codice di WPML, e la griglia `en`: senza convertirlo l'indirizzo inglese non si trova. È successo nel prototipo ed è corretto. Prova: 138 card di un elenco e 616 di Sentieri, in italiano e in inglese, tutte con l'indirizzo diretto; una pagina aperta per lingua risponde 200.
- **Calcolare gli indirizzi rallenta la mappa.** Prova: 776 indirizzi in 69 ms.
- **Una griglia senza filtri lascia vuota la colonna a sinistra.** Prova: senza faccette la colonna e il pulsante «Filtri» non compaiono, a 1440, 1024 e 390px.

## Out of scope
- Un ordine scelto dal tema.
- Più griglie nella stessa pagina.
- L'indirizzo delle card nella ricerca unica, che resta quello per id.

## Moduli toccati
Previsti: `includes/grid.php`, `tests/php/tracks-route.php`, `tests/php/grid-render.php`, `index.php` (versione),
`CHANGELOG.md`, `README.md`, `docs/knowledge/9003-griglie-dei-percorsi-e-slider.md`.
