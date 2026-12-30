> Ticket: oc:9262
> Stato: chiusa il 2026-12-30 · approvata il 2026-12-30

# Sito Forestas: dare priorità al codice nella ricerca dei sentieri

## Cosa cambia
Chi cerca il numero di un sentiero lo trova in cima. Con «100» i primi risultati sono B-100, D-100 e G-100, poi i sentieri
con il testo nel nome, poi gli altri. Vale per la pagina di ricerca e per gli elenchi dei sentieri.

## Perché
La richiesta parte dal ticket oc:9253 del cliente: dare priorità a nome e numero del sentiero e mettere dopo i risultati
trovati nel contenuto. oc:9253 copre la parte Elastic, questo ticket la parte WordPress (deciso allo scrum del
30/12/2026). Elastic decide quali sentieri si trovano, il sito in che ordine si vedono.

## Punto di partenza
L'API dello shard restituisce i risultati in ordine alfabetico. Il plugin li riordina con una regola scritta in due copie,
`rankByText()` in `assets/js/search-logic.js` (pagina di ricerca) e `wmwp_grid_rank_by_text()` in `includes/grid.php`
(elenchi): guarda solo il nome. I nomi dei sentieri di Forestas non contengono il codice, che sta in `ref`, quindi oggi
con «100» G-100 è 27° su 31 (produzione, 30/12/2026).

## Requisiti
- <a id="r1"></a>**R1** — Con un testo cercato i sentieri sono in quest'ordine: (1) il codice cercato, intero o solo il
  numero («G-100», «100»); (2) lo stesso codice con una lettera in più (G-100A); (3) tutto il testo nel nome; (4) il codice
  o il numero scritto fra altre parole («sentiero 100»), con lo stesso criterio dei primi due; (5) tutte le parole nel
  nome, in ordine sparso; (6) gli altri. A parità resta l'ordine ricevuto e nessun risultato sparisce.
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `ordine: casi condivisi letti`
  - Verifica: [search-logic.test.js](../../../tests/js/search-logic.test.js) › `lo stesso di wmwp_grid_rank_by_text()`
  - Verifica: a mano — agente, 2026-12-30: con «100» B-100, D-100 e G-100 sono i primi tre nella ricerca e in Sentieri, in italiano e in inglese
- <a id="r2"></a>**R2** — L'ordine è lo stesso nella pagina di ricerca e negli elenchi dei sentieri.
  - Verifica: [rank-parity.json](../../../tests/fixtures/rank-parity.json) › `casi comuni a rankByText()`
  - Verifica: a mano — agente, 2026-12-30: oltre 8.000 confronti fra JavaScript e PHP sui 777 percorsi, diversa solo «ß 100», come prima
- <a id="r3"></a>**R3** — Nessuna ricerca peggiora: senza testo, o con un testo che non contiene il codice di un sentiero
  trovato, l'ordine resta identico. Un numero incompleto («10») non è un codice.
  - Verifica: [rank-parity.json](../../../tests/fixtures/rank-parity.json) › `sentiero 1 00`
  - Verifica: a mano — agente, 2026-12-30: 15 ricerche senza un codice con i dati di produzione, ordine identico a prima
- <a id="r4"></a>**R4** — La regola usa solo `ref` e `name` dei risultati, quindi vale prima e dopo oc:9253.
  - Verifica: a mano — agente, 2026-12-30: stesso ordine in cima simulando i risultati ridotti di oc:9253

## Rischi
- Conflitto con oc:9252, che tocca `includes/grid.php` in un altro punto, CHANGELOG e versione: si risolve al merge di oc:9252.

## Out of scope
- «G100» senza trattino (nessun risultato) e le varianti con la lettera che l'API non restituisce cercando il solo numero
  (G-100A con «100»): si trovano solo cambiando Elastic, oc:9253.
- L'ordine nell'app.
- Punti di interesse, contenuti redazionali ed enti: chi ha il testo nel titolo viene già prima.

## Moduli toccati
- `assets/js/search-logic.js`, `assets/js/source-tracks.js` (commento), `includes/grid.php`
- `tests/fixtures/rank-parity.json`, `tests/js/search-logic.test.js`, `tests/php/tracks-route.php`
- `README.md`, `CHANGELOG.md`, `index.php` (versione 0.16.2), `docs/knowledge/9003-griglie-dei-percorsi-e-slider.md`
- In wp-forestas, stesso ticket: card dei risultati e versione del plugin da installare
