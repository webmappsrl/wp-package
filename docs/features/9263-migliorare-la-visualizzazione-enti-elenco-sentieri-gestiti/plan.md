> Ticket: oc:9263
> Stato: seguito, con 5 divergenze annotate in notes.md · approvato il 2026-12-30

# Piano — griglia dei percorsi su un elenco di tracce scelto dal tema

**Obiettivo:** `[wmwp_tracks_grid]` mostra un elenco preciso di tracce dato dal tema, e le card delle griglie portano
direttamente alla pagina del percorso. Requisiti: [overview.md](overview.md).

**Come si lavora:** un task alla volta nella sessione principale, prima il test e poi il codice. Nessun commit durante
l'esecuzione: il primo lo fa il dev. Questo repo viene prima di `wp-forestas`, che usa i nomi definiti qui.

**Test PHP:** nella copia di prova isolata (`WMWP_LOCAL_TESTS=1`), mai sul WordPress locale né sui server:
`wp eval-file <plugin>/tests/php/<file>.php` stampa `PASS`. **Test JS:** `node --test tests/js/` con Node 22.

## Casi da non dimenticare
- Elenco vuoto: zero percorsi, non tutti (task 1).
- `?grid_area=` aggiunto a mano: resta l'elenco del tema (task 1).
- Un filter che restituisce qualcosa che non è un elenco: si ignora (task 1).
- Percorso non ancora nell'indice: la card usa l'indirizzo per id (task 2).
- Tema con un `link_template` suo: resta quello (task 2).

## Task 1 — Elenco di tracce e filter dopo la ricerca
> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-1).
**File:** `includes/grid.php`; test in `tests/php/tracks-route.php` e `tests/php/grid-render.php`.

**Nomi:**
- `wmwp_grid_config_tracks( array $copy, array $config ): array` — le tracce della griglia: con `track_ids` quelle con quegli
  id, nell'ordine della copia; altrimenti quelle di `layer`; senza nessuno dei due, `[]`.
- `wmwp_tracks_query( array $copy, ?int $layer, … )` — con `$layer` null usa `$copy` così com'è. Le chiamate di oggi non cambiano.
- filter `wmwp_grid_text_ids` — `( list<int> $text_ids, string $raw, array $config, list $tracks )`, solo con un testo cercato.

- [x] Test, che devono fallire: `track_ids` `[3, 1, 999]` dà gli id `[1, 3]` e totale 2; `[]` dà 0; `track_ids` con `layer` e
  `area` dà solo l'elenco; con un testo restano solo le tracce dell'elenco trovate; con `map=1` arrivano tutte
  ([R1](overview.md#r1), [R2](overview.md#r2), [R3](overview.md#r3)).
- [x] Test del filter: riceve testo, configurazione e tracce della griglia; se toglie un id, conteggio e pagine lo seguono; un
  valore che non è un array si ignora; senza testo non viene chiamato ([R4](overview.md#r4)).
- [x] Test dello shortcode: con `track_ids` e senza `layer` esce la griglia; senza tutti e due, il messaggio di adesso.
- [x] Codice in `wmwp_grid_tracks_result()` e `wmwp_render_tracks_grid()`, e docblock di `wmwp_grid_config()` con la chiave nuova.
- [x] `tracks-route.php` e `grid-render.php` danno `PASS`, casi vecchi compresi ([R6](overview.md#r6)).

## Task 2 — Indirizzo diretto delle card
> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-2).
**File:** `includes/grid.php`, `wmwp_grid_track_card()`; test in `tests/php/tracks-route.php`.

- [x] Test, che devono fallire: con l'indice che ha il percorso, `url` è l'indirizzo della pagina, in italiano e in inglese
  con WPML su `en-us`; senza il percorso nell'indice è quello per id; con un `link_template` del tema è quello del tema
  ([R5](overview.md#r5)).
- [x] Codice: `wmwp_detail_url( 'track', $id, wmwp_detail_language_code( $lang ) )` solo se il `link_template` è quello
  predefinito (contiene `wmwp_detail=track`); se torna vuoto resta l'indirizzo per id. `search.php` e la griglia dei POI non
  si toccano ([R6](overview.md#r6)).
- [x] `tracks-route.php`, `grid-render.php` e `detail-route.php` danno `PASS`.

## Task 3 — Suite, documenti e versione
- [x] Tutti i test PHP e JS, confrontati con un giro fatto prima delle modifiche: nessun fallimento nuovo.
- [x] `grep -rn -i "ente\b\|enti\b" includes templates assets/js`: nessun riferimento nuovo agli enti ([R7](overview.md#r7)).
- [x] Versione 0.17.0 in `index.php`, `CHANGELOG.md`, `README.md` (chiave `track_ids`, filter) e
  `docs/knowledge/9003-griglie-dei-percorsi-e-slider.md`.
- [x] Review di un agente senza contesto; si corregge e si ripete finché non restano problemi bloccanti.

## Task 4 — Rilascio
- [x] Riallineamento a `develop`, primo commit del dev, chiusura dei documenti, PR verso `develop` (squash), poi `main` con un
  merge commit. L'hash di `main` serve al task 4 di `wp-forestas`.
