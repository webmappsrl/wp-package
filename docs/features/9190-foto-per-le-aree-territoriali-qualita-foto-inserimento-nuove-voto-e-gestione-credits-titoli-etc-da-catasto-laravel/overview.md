> Ticket: oc:9190
> Stato: chiusa il 2026-12-18 · approvata il 2026-12-18

# Foto delle aree territoriali: card nitida e pulsante «Credits foto»

Parte del plugin. I campi in Nova sono in `wm-package`, l'aspetto del pulsante e il suo uso nelle
pagine del sito in `wp-forestas`, con lo stesso slug.

## Cosa cambia

- La foto della card della mappa delle aree è l'originale caricato in Nova, con la miniatura 400×200
  di riserva se l'originale non si carica, anche quando si sceglie un'altra area.
  Fino al 18/12 era un `srcset` con la miniatura e la conversione 1920×1080
  ([notes.md](notes.md#2026-12-18--srcset-con-miniatura-e-19201080)).
- Il plugin ha il pulsante «Credits foto», unico per tutto il sito: mostra e nasconde autore e
  crediti di una foto. La card delle aree lo usa e lo aggiorna con l'area scelta.
- I dati di ogni area della mappa e la foto della pagina dell'area portano didascalia, autore e
  crediti della foto della miniatura del layer.
- Il testo alternativo della foto della card è la didascalia, quando c'è.

## Perché

Il cliente segnala che le foto delle aree territoriali nella home sono «spixelate» e che non si
vedono titolo e crediti delle foto. La card usa la miniatura 400×200 e la mostra a 816×492 su desktop
e a 351×176 su telefono. Il 18/12 il dev ha scelto il `srcset` («se non va bene poi cambiamo con la
grande fissa») e i crediti con il pulsante «Credits foto» che il sito ha già; dopo la prova con le
foto di produzione ha scelto l'originale, che vedeva più definito. Lo stesso giorno ha
chiesto che il pulsante, che mostra dati di wm-package, stia nel plugin e sia uno solo per tutto il
sito: «gli elementi condivisi devono essere unici e riutilizzati sempre».

## Punto di partenza

- `includes/area-map.php`, `wmwp_area_map()`: la foto dell'area è `feature_image` del layer nel
  `config.json`, la miniatura 400×200; i dati dell'area per template e JS non hanno didascalia,
  autore e crediti.
- `templates/area-map-card.php`: `<img … alt="">` con il solo `src`.
- `assets/js/area-map.js`, `select()`: cambiando area aggiorna solo `image.src`.
- `includes/area-pages.php`, `wmwp_area_photo()`: per la pagina dell'area compone l'indirizzo della
  conversione 1440×500 da `media[0]` (`original_url`, `file_name`, `generated_conversions`) e dà
  `url`, `large`, `thumbnail`, senza crediti.
- Nel `config.json` di produzione le 46 aree con una foto hanno la conversione `thumbnail_1920_1080`,
  e l'indirizzo composto come per la 1440×500 risponde per tutte (prova del 18/12). Il nome del file
  dell'area 49 contiene una virgola. Le `custom_properties` sono vuote; le chiavi sono quelle di
  `ImageCredits` di wm-package: `caption` (testo o oggetto con le lingue), `author`, `credits`.
- Il pulsante «Credits foto» era del child di forestas (`forestas_credits_immagine()` e
  `credits-foto.js`), con testi in italiano e in inglese scritti nel child.

## Requisiti

- <a id="r1"></a>**R1** — La foto della card delle aree è l'originale caricato in Nova
  (`original_url` del media del layer), senza `srcset`. Senza media la card ha la sola miniatura,
  come prima. Se l'originale non si carica, la card torna alla miniatura 400×200
  (`data-wmwp-fallback`).
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `originale in src, miniatura di riserva`
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `niente srcset né conversione 1920×1080`
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `senza media: miniatura in src, nessuna riserva`
  - Verifica: [area-map.test.js](../../../tests/js/area-map.test.js) › `la card torna alla miniatura una volta sola`
  - Verifica: [area-map.test.js](../../../tests/js/area-map.test.js) › `porta subito alla miniatura`
  - Verifica: a mano — agente, 2026-12-18: Playwright sul sito locale con le foto di produzione, Chromium e WebKit a
    1440px (densità 1 e 2) e a 375px (densità 3), 26 controlli: card con l'originale, e con l'originale bloccato la
    miniatura (note di `wp-forestas`, stessa cartella, «Prove e accessibilità»)
- <a id="r2"></a>**R2** — Scegliendo un'altra area sulla mappa, la card cambia foto, miniatura di
  riserva (tolta se la nuova area non ha il media), testo alternativo e pulsante «Credits foto» con
  l'area; il pulsante torna chiuso.
  - Verifica: [area-map.test.js](../../../tests/js/area-map.test.js) › `con la miniatura di riserva, alt e lingua`
  - Verifica: [area-map.test.js](../../../tests/js/area-map.test.js) › `area senza foto: niente src, niente riserva, immagine nascosta e crediti nascosti`
  - Verifica: [area-map.test.js](../../../tests/js/area-map.test.js) › `area con la sola miniatura: nessuna riserva`
  - Verifica: [area-map.test.js](../../../tests/js/area-map.test.js) › `prende i crediti nuovi e si richiude`
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `area senza foto: niente riserva né crediti`
- <a id="r3"></a>**R3** — I dati di ogni area della mappa, per il template e per il JS, e la foto
  della pagina dell'area (`wmwp_area_photo()`) portano didascalia, autore e crediti del media della
  foto del layer: quello il cui id è nell'indirizzo di `feature_image`, se no il primo; vuoti
  quando mancano.
  - Verifica: [area-pages-route.php](../../../tests/php/area-pages-route.php) › `didascalia, autore e crediti della foto`
  - Verifica: [area-pages-route.php](../../../tests/php/area-pages-route.php) › `più foto: quella della miniatura`
  - Verifica: [area-pages-route.php](../../../tests/php/area-pages-route.php) › `senza corrispondenza la prima, senza media nessuna`
  - Verifica: [area-pages-route.php](../../../tests/php/area-pages-route.php) › `custom properties come lista vuota: tutto null`
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `foto e crediti nei dati del JS`
- <a id="r4"></a>**R4** — Il testo alternativo della foto della card è la didascalia nella lingua
  della pagina, poi in italiano; senza didascalia resta vuoto, come una foto decorativa.
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `alt dalla didascalia inglese, come testo, senza lang`
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `didascalia italiana su pagina inglese: lang="it" nella card e nei dati del JS`
  - Verifica: [area-pages-route.php](../../../tests/php/area-pages-route.php) › `didascalia inglese vuota: quella italiana`
  - Verifica: [area-pages-route.php](../../../tests/php/area-pages-route.php) › `senza didascalia: nessuna lingua`
- <a id="r5"></a>**R5** — Il plugin ha un solo pulsante «Credits foto»: una funzione che riceve
  autore e crediti e restituisce il pulsante che li mostra e nasconde, nascosti all'apertura, e
  niente quando mancano tutti e due; il suo JS e i testi «Credits foto», «Autore foto» e «Credits
  immagine» tradotti con il plugin. Il nome del pulsante è il testo che si vede, senza
  `aria-label`. Autore e crediti sono sempre scritti come testo. Il pulsante si usa da tastiera e
  con lo screen reader (`aria-expanded` aggiornato, `aria-controls` verso un id unico nella pagina).
  - Verifica: [photo-credits.php](../../../tests/php/photo-credits.php) › `senza valori: stringa vuota`
  - Verifica: [photo-credits.php](../../../tests/php/photo-credits.php) › `autore scritto come testo`
  - Verifica: [photo-credits.php](../../../tests/php/photo-credits.php) › `nome del pulsante dal testo, senza aria-label`
  - Verifica: [photo-credits.php](../../../tests/php/photo-credits.php) › `niente «Mostra/nascondi credits foto»`
  - Verifica: [photo-credits.php](../../../tests/php/photo-credits.php) › `tre icone nascoste allo screen reader`
  - Verifica: [photo-credits.test.js](../../../tests/js/photo-credits.test.js) › `un clic sul pulsante apre e richiude i crediti, con aria-expanded`
  - Verifica: [photo-credits.test.js](../../../tests/js/photo-credits.test.js) › `senza autore né crediti nasconde tutto il contenitore`
  - Verifica: a mano — agente, 2026-12-18: Playwright in Chromium e WebKit a 1440px e 375px, Invio e Spazio aprono e
    chiudono il pulsante della card (Task 3 delle note)
- <a id="r6"></a>**R6** — La card delle aree mostra il pulsante di [R5](#r5) sulla foto, con autore e
  crediti dell'area scelta.
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `crediti vuoti nascosti nella card`
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `foto e crediti nei dati del JS`
  - Verifica: [area-map.test.js](../../../tests/js/area-map.test.js) › `prende i crediti nuovi e si richiude`

## Rischi

- **Peso della foto.** L'originale si scarica uguale su desktop e telefono: le 49 foto dei layer di
  produzione pesano 17,9 MB in tutto, in media circa 366 KB, fino a 3,6 MB (Gutturu Mannu), contro i
  12-20 KB della miniatura. La card ne carica una sola alla volta, quella dell'area scelta, in lazy loading.
- **Rilascio.** Il branch di oc:9135 ha già preso la versione 0.13.0: la versione di questo lavoro si
  decide al rilascio, e l'altro branch si allinea. Il child passa al pulsante del plugin solo con la
  versione del plugin che lo contiene (`WP_PACKAGE_REF`).

## Out of scope

- Le foto stesse (aree senza foto, originali di 880×480): sono dati, nella risposta al cliente.
- Una conversione più leggera dell'originale per i telefoni: nessuna è stata chiesta, e il
  `srcset` con la 1920×1080 è stato provato e sostituito dall'originale.
- L'aspetto del pulsante come sul sito Drupal: lo dà il child.

## Moduli toccati

`wp-package`:

- `includes/photo-credits.php` (nuovo) — il pulsante «Credits foto» e il suo script;
- `assets/js/photo-credits.js` (nuovo) — apre e chiude il pulsante;
- `includes/area-map.php` — foto originale con la miniatura di riserva, didascalia, autore e crediti
  nei dati dell'area;
- `includes/area-pages.php` — `wmwp_area_photo()` con didascalia, autore e crediti del media della
  miniatura;
- `templates/area-map-card.php` — originale, miniatura di riserva (`data-wmwp-fallback`), testo
  alternativo, pulsante;
- `assets/js/area-map.js` — foto, riserva, testo alternativo e pulsante al cambio di area;
- `languages/` — testi del pulsante in italiano;
- test in `tests/php/` e `tests/js/` (con il DOM finto `fake-dom.js`), README, CHANGELOG;
- `docs/knowledge/` — pagina nuova `9190-foto-delle-aree-e-pulsante-credits-foto.md`, e le pagine 9005 e 9120.
