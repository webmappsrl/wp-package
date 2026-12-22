> Ticket: oc:9211
> Stato: seguito senza divergenze · approvato il 2026-12-22

# Vista Elenco | Mappa nelle griglie: piano di wp-package

> **Per chi esegue:** superpowers:executing-plans, un task alla volta. Nessun `git add`, `git commit` o `git push` durante
> l'esecuzione: il primo commit lo fa il dev. `overview.md` non si tocca: le modifiche ai requisiti vanno in `notes.md`.

**Goal:** `[wmwp_tracks_grid]` ha la vista mappa della ricerca, con tutti i percorsi trovati.

**Architecture:** la griglia gira già su `search.js`, che mostra il selettore quando la source registra `map`. La parte
mappa di `source-tracks.js` passa in `track-map.js` e la usano le due source. La rotta `wmwp/v1/tracks` dà tutti i
percorsi solo quando la mappa è aperta.

**Tech Stack:** PHP 8.3, JavaScript senza build, `node --test` con Node 22, test PHP con `wp eval-file` in locale.

**Spec:** [overview.md](overview.md)

## Global Constraints
- Identificatori in inglese; commenti e documenti in italiano, senza nomi di persone.
- Nessuna stringa nuova: selettore e note della mappa sono già tradotti.
- La source `grid` non registra mai `selection` ([R6](overview.md#r6)).

## Review Focus
- Pagina aperta con `?view=map`: mappa subito, non l'elenco disegnato dal server (Task 3).
- Filtro senza risultati in vista mappa: messaggio «nessun risultato», non una mappa vuota (Task 5).
- Cambi rapidi di vista o filtro: una richiesta annullata non resta in memoria (Task 3).
- `?map=1` aggiunto a mano all'indirizzo della pagina: l'HTML resta di una pagina sola (Task 1).
- Percorsi senza tracciato: contati nella nota (Task 2).

---

### Task 1: la rotta dà tutti i percorsi per la mappa

**Files:** Modify `includes/grid.php`; Test `tests/php/tracks-route.php`, `tests/php/grid-render.php`

**Interfaces:**
- `wmwp_tracks_query( …, string $raw_text = '', bool $all = false ): array` — con `$all`, `items` è l'intero elenco trovato.
- `wmwp_grid_tracks_result( array $config, array $params, string $lang, bool $all = false )`
- `wmwp_grid_track_card( array $track, string $lang, ?array $source = null ): array` — `$source` letta una volta per tutte le card.
- Chiave `map` (bool, predefinita `false`) in `wmwp_grid_config`; argomento `map` (boolean) della rotta.
- La source JS riceve `tracks_url`: `wmwp_tracks_download_url()` con `map` acceso, `''` altrimenti.

- [x] Test in `tracks-route.php`: `$all` con 9 per pagina e 2 per pagina dà gli stessi id e `total`; con un filtro `mtb` sul layer 11 dà `[1, 4]`; rotta con `map=1` e griglia accesa dà `count(items) === total`; con griglia spenta dà una pagina sola.
- [x] Test in `grid-render.php`: con `map` acceso `"tracks_url"` non è vuoto e la source non contiene `download_url`; senza, è `''`; con `$_GET['map'] = '1'` le card nell'HTML restano quelle di una pagina.
- [x] Lanciarli e vederli fallire.
- [x] Implementare. `$all` lo decide solo `wmwp_grid_tracks_rest()` (`map` richiesto e acceso), mai lo shortcode ([R1](overview.md#r1), [R2](overview.md#r2)).
- [x] Rilanciarli: `PASS`.

### Task 2: un solo codice per la mappa

**Files:** Modify `assets/js/track-map.js`, `assets/js/source-tracks.js`; Test `tests/js/track-map.test.js`, `tests/js/source-tracks.test.js`

**Interfaces:**
- Produces: `wmWpTrackMap.source({ api, style, layerColors, info, card })` → `{ collection(ids, lang, signal, onProgress, selected), card(id, lang) }`, dove `api` è un `wmWpTrackApi`, `info(id, lang)` → `{ name, code, url }` o `null`, `card(id, lang)` → `Card` o `null`.

- [x] Test in `track-map.test.js`: `collection()` dà le feature con nome, codice e colore del layer; un id senza geometria sta in `missing`; `onProgress` riceve `partial()` con le tracce già arrivate; `card()` passa id e lingua.
- [x] Vederlo fallire, poi spostare in `track-map.js` la logica di `map`, `mapInfo` e `mapStyle` di `source-tracks.js`, che ora chiama `M.source(…)` ([R7](overview.md#r7)).
- [x] `node --test tests/js/*.test.js` con Node 22: tutti verdi, `source-tracks.test.js` senza modifiche alle attese.

### Task 3: la griglia registra la mappa

**Files:** Modify `assets/js/source-grid-tracks.js`, `assets/js/search.js`, `includes/search.php`; Test `tests/js/source-grid-tracks.test.js`

**Interfaces:**
- Consumes: `wmWpTrackMap.source(…)` (Task 2), `source.tracks_url` e `map=1` (Task 1).
- Produces: `query.map` (bool) nel contratto di `search(query, signal)`: vero solo per il tab aperto, in vista mappa, con una source che ha la mappa. Va descritto nel commento in testa a `search.js`; le altre source lo ignorano.

- [x] Test: con `tracks_url` la source ha `map` e non ha `selection`; senza, `map` è `null`.
- [x] Test: con `query.map` la richiesta ha `map=1` e non ha `pg`, e il risultato ha `ids` come stringhe; senza, `ids` non c'è.
- [x] Test: con `initial` e prima ricerca `map: true` la rotta viene chiamata ([R4](overview.md#r4)).
- [x] Test: elenco, mappa, elenco con gli stessi filtri fa una sola richiesta in tutto quando `initial` c'è; una richiesta annullata o fallita si rifà ([R9](overview.md#r9)). Aggiornare il test esistente di `initial`, che si aspettava una chiamata alla seconda ricerca uguale.
- [x] Test: `map.card(id)` dà la card ricevuta dalla rotta ([R5](overview.md#r5)).
- [x] Vederli fallire, poi implementare: memoria delle risposte per indirizzo della richiesta, al massimo 6, con lo schema di `hitsFor()`; `initial` entra in memoria come risposta della prima ricerca in elenco. Dipendenze di `wmwp-source-grid-tracks`: `wmwp-track-api` e `wmwp-track-map`, non `wmwp-track-export`.
- [x] `node --test tests/js/*.test.js`: tutti verdi.

### Task 4: documenti e versione

**Files:** Modify `README.md`, `CHANGELOG.md`, `index.php` (0.14.0), `docs/knowledge/9003-griglie-dei-percorsi-e-slider.md`

- [x] README: chiave `map` di `wmwp_grid_config` e argomento `map` della rotta. CHANGELOG: voce 0.14.0. Conoscenza: come la griglia usa la mappa e perché è spenta di base.

### Task 5: prova nel browser, in locale

Dopo il piano di `wp-forestas`, con il plugin collegato al sito locale.

- [x] Supramontes, Sentieri, Itinerari, Cammini, in italiano e inglese: stesso numero nelle due viste ([R2](overview.md#r2)); filtro, slider e testo cambiati in vista mappa ([R3](overview.md#r3)); zero risultati; clic su un percorso.
- [x] `?view=map` ricaricato, tasto Indietro, cambi rapidi di vista.
- [x] Rete: in elenco nessuna richiesta di `wp-package-map.js` né di `track/multiple`.
- [x] Ricerca unica: mappa, selezione dal riquadro, «Seleziona tutti», scarico GPX, KML e GeoJSON come prima.
- [x] Tastiera, telefono (390px) e VoiceOver in Safari ([R8](overview.md#r8)).
