> Ticket: oc:9262
> Stato: approvata il 2026-12-30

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
- <a id="r2"></a>**R2** — L'ordine è lo stesso nella pagina di ricerca e negli elenchi dei sentieri.
- <a id="r3"></a>**R3** — Nessuna ricerca peggiora: senza testo, o con un testo che non contiene il codice di un sentiero
  trovato, l'ordine resta identico. Un numero incompleto («10») non è un codice.
- <a id="r4"></a>**R4** — La regola usa solo `ref` e `name` dei risultati, quindi vale prima e dopo oc:9253.

## Rischi
- Ricerche che peggiorano: provate 40 con i dati di produzione. Le 30 senza codice restano identiche; delle 10 con un numero
  9 migliorano e una era già giusta.
- La regola sta in due posti, perché la pagina di ricerca ordina nel browser (JavaScript) e gli elenchi sul server (PHP): un
  solo elenco di prove vale per entrambi e fallisce se diventano diversi.
- Conflitto con oc:9252, che tocca `includes/grid.php` in un altro punto, CHANGELOG e versione: si risolve al merge.

## Out of scope
- «G100» senza trattino (nessun risultato) e le varianti con la lettera che l'API non restituisce cercando il solo numero
  (G-100A con «100»): si trovano solo cambiando Elastic, oc:9253.
- L'ordine nell'app.
- Punti di interesse, contenuti redazionali ed enti: chi ha il testo nel titolo viene già prima.

## Moduli toccati
- `assets/js/search-logic.js`, `includes/grid.php`
- `tests/fixtures/rank-parity.json`, `tests/js/search-logic.test.js`, `tests/php/tracks-route.php`
- `README.md`, `CHANGELOG.md`, `index.php` (versione), `docs/knowledge/9003-griglie-dei-percorsi-e-slider.md`
- In wp-forestas: `docker/scripts/init-wordpress.sh`, solo la versione del plugin da installare
