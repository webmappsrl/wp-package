> Ticket: oc:9263
> Stato: chiusa il 2026-12-30 · approvata il 2026-12-30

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
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `elenco del tema: pagine sul solo elenco`
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `elenco del tema con un testo: solo le sue tracce fra quelle trovate`
  - Verifica: [grid-render.php](../../../tests/php/grid-render.php) › `elenco del tema senza layer: la griglia con le sue tracce`
  - Verifica: a mano — agente, 2026-12-30: elenco e mappa di un ente da 138 sentieri, con ricerca e cambio di pagina, su una copia del sito con i dati di UAT
- <a id="r2"></a>**R2** — Un elenco vuoto dà zero percorsi, mai tutti. Un id che non è nella copia delle tracce si ignora.
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `elenco del tema vuoto: nessuna traccia, mai tutte`
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `elenco del tema non calcolato (null): nessuna traccia, non quelle del layer`
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `elenco del tema: solo quelle tracce`
- <a id="r3"></a>**R3** — L'elenco lo dà solo il tema, dal nome della griglia: un visitatore non può scegliere gli id dall'indirizzo, e `track_ids` vince su `layer` e `grid_area`.
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `elenco del tema: un visitatore non lo cambia dall`
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `elenco del tema: vince su`
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `elenco del tema: con un`
- <a id="r4"></a>**R4** — Dopo una ricerca, il tema può togliere risultati con un filter, che riceve il testo cercato, la configurazione e le tracce della griglia. Senza un filter agganciato non cambia nulla.
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `filter dopo la ricerca: id trovati, testo, configurazione e tracce della griglia`
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `filter dopo la ricerca: può solo togliere, non aggiungere`
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `filter dopo la ricerca: senza un testo non parte`
- <a id="r5"></a>**R5** — In tutte le griglie dei percorsi la card porta all'indirizzo della pagina nella lingua del visitatore, senza redirect. Se l'indice non ha il percorso, la card usa l'indirizzo per id, come adesso.
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `indirizzo della card: la pagina del percorso`
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `indirizzo della card in inglese: la pagina inglese`
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `indirizzo della card: per id se l`
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `indice scaduto: nessuna richiesta allo shard dalla griglia`
- <a id="r6"></a>**R6** — Le griglie con `layer` o con un'area danno gli stessi percorsi di prima. La ricerca unica e la griglia dei punti di interesse non cambiano.
  - Verifica: a mano — agente, 2026-12-30: Sentieri, Itinerari, Cammini e l'area Supramontes con gli stessi conteggi, Punti di interesse e ricerca come prima; tutti i test lanciati anche sul codice di partenza, nessun fallimento nuovo
- <a id="r7"></a>**R7** — Il plugin non nomina gli enti: chiavi e filter valgono per qualsiasi elenco di tracce.
  - Verifica: [grid.php](../../../includes/grid.php) › `wmwp_grid_config_tracks`
  - Verifica: a mano — agente, 2026-12-30: nessun riferimento agli enti nel codice aggiunto

## Rischi
Nessuno aperto. Quelli previsti sono coperti da [R2](#r2) e [R5](#r5), con i test. Tempi misurati sui dati di UAT: gli indirizzi
di 776 percorsi costano circa 0,1 secondi, anche con l'indice scaduto.

## Out of scope
- Un ordine scelto dal tema.
- Più griglie nella stessa pagina.
- L'indirizzo delle card nella ricerca unica, che resta quello per id.

## Moduli toccati
- `includes/grid.php`, `includes/detail-index.php`, `includes/detail-route.php`, `assets/js/source-grid-tracks.js` (commento)
- `tests/php/tracks-route.php`, `tests/php/grid-render.php`
- `index.php` (versione 0.17.0), `CHANGELOG.md`, `README.md`, `docs/knowledge/9003-griglie-dei-percorsi-e-slider.md`
