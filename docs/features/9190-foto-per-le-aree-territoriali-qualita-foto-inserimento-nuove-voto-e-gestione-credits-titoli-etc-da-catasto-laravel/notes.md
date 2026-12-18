> Ticket: oc:9190
> Overview approvata il 2026-12-18 · impronta `876d2be27c13b98a61aff2de0d9f5e8a3ab817b5`

# Notes — Foto delle aree territoriali: card nitida e pulsante «Credits foto»

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano, task per task

### Task 1 — Traduzioni aggiunte a mano
- **Piano:** testi in `languages/` generati su una copia del plugin.
- **Fatto:** le quattro voci aggiunte a mano a `wp-package.pot` e `wp-package-it_IT.po`; il `.mo` generato
  con `wp i18n make-mo` su una copia nel container, poi tolta.
- **Perché:** `wp i18n update-po` riscriveva gli a capo di tutto il `.po`: il diff è ora di 16 righe per
  file.

### Task 2 — Foto del layer dalla miniatura, lingua della didascalia, test della rotta
- **Piano:** il media del layer è `media[0]`; test in `area-pages-rows.php`.
- **Fatto:** `wmwp_layer_media()` sceglie il media il cui id è nell'indirizzo di `feature_image`, se no il
  primo; `wmwp_media_credits()` dà anche `caption_lang`, la lingua della didascalia quando non è quella
  della pagina. Test in `area-pages-route.php` e nella sua fixture, che costruiscono già la pagina
  dell'area con la foto.
- **Perché:** vedi «Bug trovati». Per i test: `area-pages-rows.php` prova le righe pagina ↔ overlay, non i
  dati della foto.

### Task 3 — Template `area-map.php` v3, id del pulsante dalla card, lingua dell'`alt`
- **Piano:** `area-map-card.php` alla v3, pulsante con chiave `area-card`.
- **Fatto:** anche `area-map.php` alla v3 (i dati del JS hanno `srcset`, `alt`, `alt_lang`, `author`,
  `credits`); la chiave del pulsante è l'id della card (`$ids['card']`), unico anche con due mappe nella
  stessa pagina; l'immagine della card ha `lang` quando la didascalia è in un'altra lingua, anche al cambio
  di area (`setLang()` di `area-map.js`).
- **Prove** (previste dal piano), Playwright in Chromium e WebKit a 1440px e 375px, 36 controlli su 36:
  `currentSrc` sulla 1920×1080, cambio di area con e senza crediti, Invio e Spazio sul pulsante, la
  1920×1080 rotta che torna alla miniatura. Accessibilità e VoiceOver in Safari: note di `wp-forestas`,
  stessa cartella, «Prove e accessibilità».

## Bug trovati

- **2026-12-18 — Foto e crediti di un'altra foto nei layer con più foto**: la card prendeva la 1920×1080 e
  i crediti da `media[0]`, ma il layer 1 di forestas ha due foto e la miniatura (`feature_image`) è l'altra:
  in produzione `media` è [1676, 4347] con la miniatura della 4347, in locale l'ordine è il contrario (1 layer
  su 46 con foto, `config.json` di produzione del 18/12). Ora la foto è quella della miniatura.
- **2026-12-18 — Didascalia italiana letta con la voce inglese**: sulla pagina inglese l'`alt` della card
  era la didascalia italiana senza `lang`, e VoiceOver in Safari la leggeva con la voce inglese (WCAG
  3.1.2). Ora `lang="it"`, come le descrizioni di ripiego.

## Decisioni

### 2026-12-18 — `srcset` con miniatura e 1920×1080
- **Decide:** dev («se non va bene poi cambiamo con la grande fissa»)
- **Perché:** il browser sceglie la foto per lo schermo; resta la miniatura dove la conversione
  grande non c'è.
- **Scartato:** sempre la 1920×1080: pesa di più anche dove la miniatura basta. Resta la strada di
  riserva se il `srcset` non convince nella prova.

### 2026-12-18 — Pulsante «Credits foto» unico, nel plugin
- **Decide:** dev
- **Perché:** i crediti delle foto dello shard sono dati di wm-package (`ImageCredits`), quindi il
  componente sta nel plugin; «gli elementi condivisi devono essere unici e riutilizzati sempre». Lo
  usano card delle aree, testate di aree, sentieri, POI, enti e pagine; il child gli dà l'aspetto.
- **Scartato:** il pulsante del child copiato nel template della card, o agganciato con un evento:
  due pulsanti per gli stessi dati, che divergono al primo ritocco.

### 2026-12-18 — Un branch per oc:9190, oc:9195 e il timer di oc:9135
- **Decide:** dev
- **Perché:** ticket urgenti del cliente, rilasciati insieme; un commit per ticket.

## Follow-up

Nessuno.
