> Ticket: oc:9262
> Stato: seguito, con 1 divergenza annotata in notes.md · approvato il 2026-12-30

# Piano — priorità al codice nella ricerca dei sentieri

Repo: `wp-package`, salvo il task 6. Nessun commit durante l'esecuzione: il primo lo fa il dev.

## Task 1 — Casi di prova comuni
- `tests/fixtures/rank-parity.json`: percorsi e casi (`text`, `ids` attesi) per [R1](overview.md#r1) e [R3](overview.md#r3).
- `tests/js/search-logic.test.js` e `tests/php/tracks-route.php` li leggono tutti e due ([R2](overview.md#r2)).
- Si lanciano e devono fallire sui casi con un codice.

## Task 2 — Pagina di ricerca
- `assets/js/search-logic.js`: `codeForms( ref )` (codice intero e numero, con e senza la lettera finale) e
  `codeRank( forms, terms )`; `rankByText()` usa i sei gradini di [R1](overview.md#r1) e solo `ref` e `name`
  ([R4](overview.md#r4)).

## Task 3 — Elenchi dei sentieri
- `includes/grid.php`: `wmwp_grid_code_forms()`, `wmwp_grid_code_rank()` e gli stessi gradini in `wmwp_grid_rank_by_text()`
  ([R2](overview.md#r2)).

## Task 4 — Verifica
- Tutti i test JS (Node 22) e PHP in un container a parte; prova nel browser di ricerca ed elenco Sentieri, in italiano e
  in inglese, e confronto con i dati di produzione.

## Task 5 — Documenti
- README, CHANGELOG, versione 0.16.2, `docs/knowledge/9003-griglie-dei-percorsi-e-slider.md`.

## Task 6 — Rilascio
> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-6--rilascio)

- PR verso `develop`; poi in `wp-forestas` la versione del plugin in `docker/scripts/init-wordpress.sh`. Dev, UAT e
  produzione quando lo dice il dev.
