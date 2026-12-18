> Ticket: oc:9190
> Stato: seguito con divergenze (vedi notes.md) · approvato il 2026-12-18

# Piano — Foto delle aree territoriali: card nitida e pulsante «Credits foto»

Repo `wp-package`, branch `feature/oc-9190-9195-foto-aree-e-risultati-di-ricerca`, con il timer di
oc:9135: un commit per ticket. Test PHP con `docker exec wordpress-forestas wp eval-file … --allow-root`
nel WordPress locale; verifica nel browser con Playwright su `http://localhost:8090`.

Prima del Task 1, le schermate «prima» di `wp-forestas` (Task 1 del suo piano): il plugin in locale è
un link simbolico, e da qui in poi il sito cambia.

## Task 1 — Il pulsante «Credits foto» del plugin

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-1--traduzioni-aggiunte-a-mano)

Realizza [R5](overview.md#r5).

- `includes/photo-credits.php` (nuovo, incluso da `index.php`):
  `wmwp_photo_credits_html( ?string $author, ?string $credits, string $key, bool $always = false )`.
  - Markup: contenitore `wmwp-credits is-hidden`, pulsante con `aria-expanded="false"`,
    `aria-controls`, `aria-label` «Show/hide photo credits», icona, «Photo credits», icone
    mostra/nascondi (`span` vuoti con classi, che il tema disegna); testo con «Photo author» e
    «Image credits», ognuno in un elemento `data-wmwp-credits="author|credits"`.
  - Niente autore né crediti → `''`, oppure con `$always` il contenitore con `hidden`, che il JS
    riempie.
  - Valori sempre con `esc_html`; id `wmwp-credits-<key>`.
  - Accoda lo script `wmwp-photo-credits`.
- `assets/js/photo-credits.js` (nuovo): un solo listener sul documento che apre e chiude il pulsante
  e aggiorna `aria-expanded`; `window.wmwpPhotoCredits.update( root, author, credits )` riscrive i
  valori con `textContent`, nasconde i campi vuoti e il contenitore se mancano tutti e due, e lo
  richiude.
- `assets/css/photo-credits.css` (nuovo): solo struttura (testo nascosto con `is-hidden`, icona
  mostra/nascondi secondo lo stato); aspetto e icone li dà il tema.
- Testi in `languages/` (`.pot`, `.po` e `.mo` italiani), generati su una copia del plugin: in
  locale la cartella del plugin è montata in sola lettura.
- Test `tests/php/photo-credits.php`: vuoto → `''`; `$always` → `hidden`; HTML nei crediti scritto
  come testo; `aria-controls` uguale all'id del testo; testi in italiano.

## Task 2 — Dati dell'area: foto grande, didascalia, autore e crediti

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-2--foto-del-layer-dalla-miniatura-lingua-della-didascalia-test-della-rotta)

Realizza [R3](overview.md#r3) e [R4](overview.md#r4).

- `includes/area-pages.php` o un file comune: `wmwp_media_conversion_url( array $media, string $name )`,
  la composizione dell'indirizzo che oggi `wmwp_area_photo()` fa per la 1440×500, usata da tutti e due;
  `null` se `generated_conversions[ $name ]` non è vero.
- `wmwp_media_credits( array $media, string $lang )`: `caption`, `author`, `credits` da
  `custom_properties`; la didascalia testo o oggetto con le lingue (lingua della pagina, poi `it`).
- `includes/area-map.php`: ogni area ha `srcset` (miniatura `400w`, 1920×1080 `1920w`, virgole
  codificate in `%2C`, `null` senza la conversione), `alt`, `author`, `credits`.
- `wmwp_area_photo()`: aggiunge `caption`, `author`, `credits`.
- Test in `tests/php/area-map-render.php` e `tests/php/area-pages-rows.php`: indirizzo della
  1920×1080 con la virgola dell'area 49 di produzione; senza conversione niente `srcset`; didascalia
  testo e per lingua; crediti vuoti → `null`.

## Task 3 — Card delle aree: `srcset` e pulsante

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-3--template-area-mapphp-v3-id-del-pulsante-dalla-card-lingua-dellalt)

Realizza [R1](overview.md#r1), [R2](overview.md#r2), [R6](overview.md#r6).

- `templates/area-map-card.php` (versione `v3`): `<img>` con `srcset`, `sizes="(max-width: 1024px)
  100vw, 40vw"` e `alt`; dentro `wmwp-area-map__card-media` il pulsante di
  `wmwp_photo_credits_html( …, 'area-card', true )`.
- `assets/css/area-map.css`: `wmwp-area-map__card-media` con `position: relative`.
- `assets/js/area-map.js`, `select()`: `srcset` e `sizes` impostati o tolti, poi `src`, `alt`, e
  `wmwpPhotoCredits.update()`; su `error` della foto grande toglie `srcset` e torna alla miniatura.
  Lo script dipende da `wmwp-photo-credits`.
- Playwright, home locale, desktop e 375px: foto caricata (`currentSrc`), cambio di area con e
  senza crediti, pulsante che si apre e si chiude da tastiera, foto rotta simulata che torna alla
  miniatura.

## Task 4 — Documentazione

- `README.md`: il pulsante «Credits foto» (funzione, script, classi per il tema) e la foto della
  card.
- `CHANGELOG.md`, `## Non rilasciato`. La versione si decide al rilascio, con oc:9135 che ha già
  preso la 0.13.0.
