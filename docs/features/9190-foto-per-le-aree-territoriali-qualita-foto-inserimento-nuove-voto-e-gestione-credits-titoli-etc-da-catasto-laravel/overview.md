> Ticket: oc:9190
> Stato: approvata il 2026-12-18

# Foto delle aree territoriali: card nitida e pulsante «Credits foto»

Parte del plugin. I campi in Nova sono in `wm-package`, l'aspetto del pulsante e il suo uso nelle
pagine del sito in `wp-forestas`, con lo stesso slug.

## Cosa cambia

- La foto della card della mappa delle aree si carica con `srcset`: la miniatura 400×200 e la
  conversione 1920×1080, anche quando si sceglie un'altra area.
- Il plugin ha il pulsante «Credits foto», unico per tutto il sito: mostra e nasconde autore e
  crediti di una foto. La card delle aree lo usa e lo aggiorna con l'area scelta.
- I dati di ogni area della mappa e la foto della pagina dell'area portano didascalia, autore e
  crediti della foto.
- Il testo alternativo della foto della card è la didascalia, quando c'è.

## Perché

Il cliente segnala che le foto delle aree territoriali nella home sono «spixelate» e che non si
vedono titolo e crediti delle foto. La card usa la miniatura 400×200 e la mostra a 816×492 su desktop
e a 351×176 su telefono. Il 18/12 il dev ha scelto il `srcset` («se non va bene poi cambiamo con la
grande fissa») e i crediti con il pulsante «Credits foto» che il sito ha già. Lo stesso giorno ha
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
- Il pulsante «Credits foto» oggi è del child di forestas (`forestas_credits_immagine()` e
  `credits-foto.js`), con testi in italiano e in inglese scritti nel child.

## Requisiti

- <a id="r1"></a>**R1** — La foto della card delle aree ha `srcset` con la miniatura 400×200 e la
  conversione 1920×1080, e `sizes` sulla larghezza della card. Senza la conversione 1920×1080 la
  card ha la sola miniatura, come oggi. Gli indirizzi nel `srcset` hanno le virgole codificate. Se
  la foto scelta dal browser non si carica, la card torna alla miniatura.
- <a id="r2"></a>**R2** — Scegliendo un'altra area sulla mappa, la card cambia foto, `srcset` (tolto
  se la nuova area non ha la conversione), testo alternativo e pulsante «Credits foto» con l'area;
  il pulsante torna chiuso.
- <a id="r3"></a>**R3** — I dati di ogni area della mappa, per il template e per il JS, e la foto
  della pagina dell'area (`wmwp_area_photo()`) portano didascalia, autore e crediti presi da
  `media[0].custom_properties`, vuoti quando mancano.
- <a id="r4"></a>**R4** — Il testo alternativo della foto della card è la didascalia nella lingua
  della pagina, poi in italiano; senza didascalia resta vuoto, come una foto decorativa.
- <a id="r5"></a>**R5** — Il plugin ha un solo pulsante «Credits foto»: una funzione che riceve
  autore e crediti e restituisce il pulsante che li mostra e nasconde, nascosti all'apertura, e
  niente quando mancano tutti e due; il suo JS e i testi «Credits foto», «Autore foto», «Credits
  immagine» e «Mostra/nascondi credits foto» tradotti con il plugin. Autore e crediti sono sempre
  scritti come testo. Il pulsante si usa da tastiera e con lo screen reader (`aria-expanded`
  aggiornato, `aria-controls` verso un id unico nella pagina).
- <a id="r6"></a>**R6** — La card delle aree mostra il pulsante di [R5](#r5) sulla foto, con autore e
  crediti dell'area scelta.

## Rischi

- **Peso della foto.** Quasi tutti i telefoni hanno uno schermo a densità 2 o 3 e con `sizes`
  scaricano la 1920×1080 come il desktop: in produzione pesa in media 221 KB, contro 12-20 KB della
  miniatura. In 35 aree su 46 pesa più dell'originale, perché ingrandisce una foto piccola. La card
  ne carica una sola alla volta, in lazy loading, ed è comunque meno della «grande fissa».
- **Rilascio.** Il branch di oc:9135 ha già preso la versione 0.13.0: la versione di questo lavoro si
  decide al rilascio, e l'altro branch si allinea. Il child passa al pulsante del plugin solo con la
  versione del plugin che lo contiene (`WP_PACKAGE_REF`).

## Out of scope

- Le foto stesse (aree senza foto, originali di 880×480): sono dati, nella risposta al cliente.
- La foto grande fissa al posto del `srcset`: solo se il `srcset` non convince nella prova.
- L'aspetto del pulsante come sul sito Drupal: lo dà il child.

## Moduli toccati

`wp-package`:

- `includes/photo-credits.php` (nuovo) — il pulsante «Credits foto» e il suo script;
- `assets/js/photo-credits.js` (nuovo) — apre e chiude il pulsante;
- `includes/area-map.php` — foto con `srcset`, didascalia, autore e crediti nei dati dell'area;
- `includes/area-pages.php` — `wmwp_area_photo()` con didascalia, autore e crediti;
- `templates/area-map-card.php` — `srcset`, `sizes`, testo alternativo, pulsante;
- `assets/js/area-map.js` — foto, `srcset`, testo alternativo e pulsante al cambio di area;
- `languages/` — testi del pulsante in italiano;
- test in `tests/php/` e `tests/js/`, README, CHANGELOG.
