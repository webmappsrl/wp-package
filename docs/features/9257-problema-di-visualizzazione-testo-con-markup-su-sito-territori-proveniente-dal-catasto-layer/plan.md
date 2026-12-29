> Ticket: oc:9257
> Stato: seguito, con 2 divergenze annotate in notes.md · approvato il 2026-12-29

# Descrizione formattata delle aree: piano di wp-package

> **Per chi esegue:** superpowers:executing-plans, un task alla volta. Nessun `git add`, `git commit` o `git push` durante
> l'esecuzione: il primo commit lo fa il dev. `overview.md` non si tocca: le modifiche ai requisiti vanno in `notes.md`.

**Goal:** la descrizione di un'area esce con la formattazione dell'editor del catasto, pulita da colori e codice.

**Architecture:** un file nuovo prepara il testo in tre forme (completo, anteprima, semplice) e sceglie la lingua. Mappa delle aree e
pagina dell'area lo usano; il JavaScript della card riceve l'anteprima già pulita dal server.

**Tech Stack:** PHP 7.4+, WordPress 6.3+ (`wp_kses`, `WP_HTML_Tag_Processor`), JavaScript senza librerie, test `wp eval-file` e
`node --test` (Node 22).

**Spec:** [overview.md](overview.md)

## Global Constraints
- Identificatori in inglese, commenti in italiano con `oc:9257`; niente funzioni solo di PHP 8.
- `description` resta testo semplice ovunque: la formattazione viaggia in `description_html`.
- Ogni prova gira sulla copia isolata `lab9257-wp` (porta 8097), mai sul WordPress locale usato dagli altri.
- Versione `0.16.1`. Se prima entra oc:9252, il numero segue il suo.

## Review Focus
- `<p>a</p><p>b</p>`, `a<br>b`, `<li>a</li><li>b</li>`: nel testo semplice le parole restano separate (Task 1).
- `<p></p>`, `<p>&nbsp;</p>`, `<p><br></p>` in inglese: si vede l'italiano con `lang="it"` (Task 1, Task 2).
- Testo semplice con `<` o `&` (`quota < 500 m`, `A & B`): resta leggibile e non diventa un tag (Task 1).
- Commento HTML e contenuto di `script` e `style`: non lasciano testo sulla pagina (Task 1).
- Dopo un clic, da un'area formattata a una senza descrizione: il testo di prima sparisce (Task 2).

---

### Task 1: funzioni del testo ricco

> ⚠️ Fatto in modo diverso in qualche punto: vedi [notes.md](notes.md#divergenze-dal-piano-task-per-task).

Realizza [R1](overview.md#r1), [R4](overview.md#r4), [R5](overview.md#r5), [R6](overview.md#r6).

**Files:** Create `includes/rich-text.php`, `tests/php/rich-text.php`; Modify `index.php` (require prima di `area-map.php`).

**Interfaces — Produces:**
- `wmwp_rich_text( string $html ): string` — testo completo.
- `wmwp_rich_text_preview( string $html ): string` — anteprima senza link, immagini, titoli, linee, tabelle e paragrafi vuoti.
- `wmwp_rich_text_plain( string $html ): string` — testo semplice, entità decodificate, spazi uniti.
- `wmwp_rich_text_pick( $value, string $lang ): array` — `[ 'text' => string, 'lang' => ?string ]` come `wmwp_app_label()`, ma salta
  le lingue senza testo né immagini.

- [x] **Step 1: test che fallisce** in `tests/php/rich-text.php`, con l'intestazione e la guardia `WMWP_LOCAL_TESTS` degli altri test:

```php
$dark = '<p style="text-align: left;"><span style="color: rgba(255, 255, 255, 0.93); background-color: rgb(31, 31, 31);">South by the <strong><em>Campidano plain</em></strong></span></p>';
// completo: grassetto e corsivo sì, nessun colore
false !== strpos( wmwp_rich_text( $dark ), '<strong><em>Campidano plain</em></strong>' ) && ! preg_match( '/style=|color|background/', wmwp_rich_text( $dark ) );
false !== strpos( wmwp_rich_text( '<p style="text-align: center; color: #fff">x</p>' ), 'text-align: center' );
'<p>quota &lt; 500 m, A &amp; B</p>' === wmwp_rich_text( 'quota < 500 m, A & B' );
false !== strpos( wmwp_rich_text( '<p><img src="https://x.test/a.jpg"></p>' ), 'alt=""' );
// malevolo: niente di eseguibile e nessun resto di script, stile o commento, in tutte e tre le forme
$evil = '<p>a<img src=x onerror=alert(1)><a href="javascript:alert(1)" onclick=x>l</a></p><script>alert(2)</script><iframe src=//e></iframe><svg onload=alert(3)></svg><style>p{}</style><!--<script>-->';
! preg_match( '/script|onerror|onclick|onload|iframe|svg|alert\(2\)|p\{\}|&lt;!--/i', $form );
// anteprima
'<p><strong>Titolo</strong></p><p>vai qui</p><ul><li>uno</li></ul>' === wmwp_rich_text_preview( '<h2>Titolo</h2><p>vai <a href="https://x.test">qui</a></p><p></p><hr><ul><li>uno</li></ul>' );
// semplice
'uno riga due tre Titolo testo' === wmwp_rich_text_plain( '<p>uno<br>riga</p><ul><li>due</li><li>tre</li></ul><h2>Titolo</h2><p>testo</p>' );
'A & B' === wmwp_rich_text_plain( '<p>A &amp; B</p>' );
// lingua
foreach ( [ '', '<p></p>', '<p>&nbsp;</p>', '<p><br></p>' ] as $empty ) { [ 'text' => 'Testo', 'lang' => 'it' ] === wmwp_rich_text_pick( [ 'en' => $empty, 'it' => 'Testo' ], 'en' ); }
null === wmwp_rich_text_pick( [ 'en' => '<p><img src="https://x.test/a.jpg"></p>', 'it' => 'Testo' ], 'en' )['lang'];
[ 'text' => '', 'lang' => null ] === wmwp_rich_text_pick( null, 'it' );
```

- [x] **Step 2:** `docker exec lab9257-wp wp --allow-root eval-file wp-content/plugins/wp-package/tests/php/rich-text.php` → FAIL,
  funzioni non definite.
- [x] **Step 3: scrivere le funzioni.** Nell'ordine: via commenti, `script` e `style` con il contenuto; `wp_kses_post()` per il
  completo, un elenco chiuso di tag per l'anteprima (`p br strong b em i u ul ol li`), dopo aver cambiato i titoli in
  `<p><strong>`; `WP_HTML_Tag_Processor` toglie `class`, `id`, `color`, `bgcolor`, `face` e lascia di `style` il solo
  `text-align` `center`, `right` o `justify`. Un testo senza tag di blocco va in un `<p>`.
- [x] **Step 4:** stesso comando → `PASS`.

### Task 2: card della mappa delle aree

Realizza [R2](overview.md#r2), [R4](overview.md#r4), [R5](overview.md#r5).

**Files:** Modify `includes/area-map.php`, `templates/area-map.php` (v4), `templates/area-map-card.php` (v4), `assets/js/area-map.js`;
Test `tests/php/area-map-render.php`, `tests/js/area-map.test.js`.

**Interfaces — Consumes:** le funzioni del Task 1. **Produces:** `$areas[]['description']` semplice, `$areas[]['description_html']`
anteprima; markup `<div class="wmwp-area-map__card-description"><div data-wmwp-area-card="description" lang="…">…</div></div>`; nel
JSON c'è `description_html` al posto di `description`.

- [x] **Step 1: test che falliscono.** PHP, con `'description' => [ 'it' => 'Monti <b>alti</b>', 'en' => '<p></p>' ]` nella
  fixture: la card inglese ha `lang="it"` e `<p>Monti <b>alti</b></p>`, il JSON ha `description_html` e non `description`,
  `&lt;b&gt;alti` non c'è. JS: dopo il clic `innerHTML` del campo è `<p>Monti <strong>alti</strong></p>`; passando a un'area con
  `description_html: ''` è vuoto; con dati vecchi (solo `description`) il testo va in `textContent`.
- [x] **Step 2:** `… eval-file wp-content/plugins/wp-package/tests/php/area-map-render.php` e
  `~/.nvm/versions/node/v22.23.1/bin/node --test tests/js/area-map.test.js` → FAIL.
- [x] **Step 3: codice.** Il commento in testa ad `area-map.js` dice che solo la descrizione è HTML, già pulito dal server.
- [x] **Step 4:** stessi comandi → PASS.

### Task 3: pagina di un'area

> ⚠️ Fatto in modo diverso in qualche punto: vedi [notes.md](notes.md#divergenze-dal-piano-task-per-task).

Realizza [R3](overview.md#r3), [R4](overview.md#r4), [R5](overview.md#r5).

**Files:** Modify `includes/area-pages.php` (`wmwp_area_build()` e docblock), `templates/area.php`; Test
`tests/php/area-pages-route.php`, `tests/php/area-pages-seo.php`.

**Interfaces — Consumes:** Task 1. **Produces:** `wmwp_area_current()['description_html']` (string, '' senza descrizione).

- [x] **Step 1: test che falliscono:** `'<p>Altopiani <b>calcarei</b>...</p>' === $area['description_html']`; `description` resta
  `Altopiani calcarei...`; la meta description di `<p>uno</p><p>due</p>` è `uno due`.
- [x] **Step 2:** i due test → FAIL.
- [x] **Step 3: codice.** Il template di base scrive `description_html` in un `div` con la classe di oggi.
- [x] **Step 4:** i due test → PASS.

### Task 4: documenti e suite completa

**Files:** `index.php` (0.16.1), `CHANGELOG.md`, `README.md` («Mappa delle aree», «Pagine delle aree»),
`docs/knowledge/9005-…md`, `docs/knowledge/9120-…md`.

- [x] **Step 1:** changelog «Corretto», README con le funzioni nuove e `description_html`, pagine di conoscenza dove dicono
  «testo» e «senza tag», template alla v4.
- [x] **Step 2:** tutti i test PHP e JS del plugin, in parallelo dove non scrivono le stesse option → tutti PASS.
