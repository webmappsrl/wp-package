> Ticket: oc:9215
> Stato: seguito, con divergenze nel Task 1 annotate in notes.md · approvato il 2026-12-23

# Card della ricerca, parte della foto da tenere: piano di wp-package

> **Per chi esegue:** superpowers:executing-plans, un task alla volta. Nessun `git add`, `git commit` o `git push` durante
> l'esecuzione: il primo commit lo fa il dev. `overview.md` non si tocca: le modifiche ai requisiti vanno in `notes.md`.

**Goal:** la foto di una card accetta il campo facoltativo `framing`, uguale nella griglia PHP e nei risultati JavaScript.

**Architecture:** una funzione PHP e una JavaScript trasformano `{ x, y, zoom }` nello stesso `style` in linea sull'`<img>`.
La funzione PHP è pubblica: la usa anche il tema del sito, così la regola è scritta una volta sola.

**Tech Stack:** PHP 8.3, JavaScript senza build, `node --test` con Node 22, test PHP con `wp eval-file` in locale.

**Spec:** [overview.md](overview.md)

## Global Constraints

- Identificatori in inglese; commenti e documenti in italiano, senza nomi di persone né dati personali.
- `image.framing = { x, y, zoom }`: `x` e `y` da 0 a 100, `zoom` da 1 a 4. Fuori da questi valori, o se manca un numero, vale
  come assente.
- Lo `style` è sempre scritto così: `object-position:30% 10%;transform-origin:30% 10%;scale:1.5`. Con `zoom` 1 manca `scale`;
  con `50, 50, 1` è vuoto. Si usa la proprietà CSS `scale` e non `transform`, che le card usano già al passaggio del mouse.

## Review Focus

- `zoom` presente e `x` mancante, o numeri scritti come testo non numerico: card al centro, nessun errore (Task 1).
- Decimali: `33.3` esce con il punto, mai con la virgola, anche con WordPress in italiano (Task 1).

### Task 1: `framing` nella foto della card

⚠️ Il codice finale differisce da questo task: vedi [notes.md](notes.md#task-1).

Requisiti: [R1](overview.md#r1), [R2](overview.md#r2), [R3](overview.md#r3)

**File:** crea `includes/image-framing.php` e `tests/php/image-framing.php`; modifica `index.php` (carica il file, versione da
0.14.0 a 0.15.0), `includes/grid.php:798`, `assets/js/search-logic.js`, `assets/js/search.js:462`,
`tests/js/search-logic.test.js`, `README.md`, `CHANGELOG.md`.

**Interfacce prodotte:**
- PHP: `wmwp_image_framing_style( mixed $framing ): string`
- JS: `imageFramingStyle(framing)` in `search-logic.js`, accanto a `langFor`

- [x] Scrivi `tests/php/image-framing.php`:
  - `[ 'x' => 30, 'y' => 10, 'zoom' => 1.5 ]` → `object-position:30% 10%;transform-origin:30% 10%;scale:1.5`
  - `[ 'x' => 33.3, 'y' => 0, 'zoom' => 1 ]` → `object-position:33.3% 0%;transform-origin:33.3% 0%`
  - `[ 'x' => 50, 'y' => 50, 'zoom' => 1 ]`, `null`, `'x'`, `[]`, `x` mancante, `x` 101, `y` -1, `zoom` 0.5, `zoom` 5, `x` `'a'` → `''`
  - `wmwp_grid_card_html()` con `framing` ha quello `style` sull'`<img>`; senza, l'HTML è uguale a quello di prima della modifica
- [x] Scrivi gli stessi casi per `imageFramingStyle` in `tests/js/search-logic.test.js`.
- [x] Lancia i due test: falliscono perché le funzioni non esistono.
- [x] Scrivi le due funzioni e usale in `grid.php` e `search.js`: `style` si mette solo se non è vuoto.
- [x] Rilancia i due test, poi tutti quelli del plugin: `PASS` ovunque, 0 test JS falliti.
- [x] README, «Interfaccia pubblica»: `image: { src, alt, framing? }`, i valori ammessi, la funzione PHP, e che il riquadro
  della foto deve avere `overflow: hidden` se si ingrandisce. Voce 0.15.0 nel CHANGELOG.
