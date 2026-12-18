> Ticket: oc:9190
> Overview approvata il 2026-12-18 · impronta `876d2be27c13b98a61aff2de0d9f5e8a3ab817b5`

# Notes — Foto delle aree territoriali: card nitida e pulsante «Credits foto»

## Modifiche ai requisiti

### 2026-12-18 — la card mostra l'originale, con la miniatura di riserva
- **Requisito:** [R1](overview.md#r1)
- **Effetto:** modificato
- **Decide:** dev
- **Testo nuovo:**
  > La foto della card delle aree è l'originale caricato in Nova (`original_url` del media del layer),
  > senza `srcset`. Senza media la card ha la sola miniatura, come prima. Se l'originale non si carica,
  > la card torna alla miniatura 400×200 (`data-wmwp-fallback`).

  Con le due foto caricate dal cliente in produzione il 17/12, guardate sul sito locale collegato allo
  shard di produzione, il dev ha trovato l'originale più definito della 1920×1080 («usa quella
  originale»): le conversioni ricomprimono la foto, e quella del Flumendosa, larga 1.600 pixel, la
  1920×1080 la ingrandiva. È la «grande fissa» che l'overview teneva di riserva, con l'originale al
  posto della conversione. `wmwp_srcset_url()` non serve più ed è tolta.

### 2026-12-18 — crediti dal media della miniatura, non dal primo
- **Requisito:** [R3](overview.md#r3)
- **Effetto:** modificato
- **Decide:** agente
- **Testo nuovo:**
  > I dati di ogni area della mappa, per il template e per il JS, e la foto della pagina dell'area
  > (`wmwp_area_photo()`) portano didascalia, autore e crediti del media della foto del layer:
  > quello il cui id è nell'indirizzo di `feature_image`, se no il primo; vuoti quando mancano.

  Correzione del bug «Foto e crediti di un'altra foto nei layer con più foto» (sotto, «Bug
  trovati»): con `media[0]`, come diceva il requisito, il layer 1 di forestas avrebbe mostrato i
  crediti di un'altra foto.

### 2026-12-18 — pulsante «Credits foto» senza la descrizione nascosta
- **Requisito:** [R5](overview.md#r5)
- **Effetto:** modificato
- **Decide:** dev
- **Testo nuovo:**
  > Il plugin ha un solo pulsante «Credits foto»: una funzione che riceve autore e crediti e
  > restituisce il pulsante che li mostra e nasconde, nascosti all'apertura, e niente quando mancano
  > tutti e due; il suo JS e i testi «Credits foto», «Autore foto» e «Credits immagine» tradotti con il
  > plugin. Il nome del pulsante è il testo che si vede, senza `aria-label`. Autore e crediti sono
  > sempre scritti come testo. Il pulsante si usa da tastiera e con lo screen reader (`aria-expanded`
  > aggiornato, `aria-controls` verso un id unico nella pagina).

  Il 14/12, dopo il giro con VoiceOver di oc:9135, il dev ha scelto che il pulsante dei crediti del
  child avesse come nome il testo che si vede, «Credits foto» (WCAG 2.5.3): la descrizione
  «Mostra/nascondi credits foto» ripeteva lo stato, che dice già `aria-expanded`. La scelta stava
  solo nel branch di oc:9135, sul pulsante del child che qui è diventato quello del plugin; il
  18/12 il dev l'ha fatta portare qui. Tolta anche la traduzione di «Show/hide photo credits».

### 2026-12-18 — al cambio di area cambia la riserva, non il `srcset`
- **Requisito:** [R2](overview.md#r2)
- **Effetto:** modificato
- **Decide:** dev
- **Testo nuovo:**
  > Scegliendo un'altra area sulla mappa, la card cambia foto, miniatura di riserva (tolta se la nuova
  > area non ha il media), testo alternativo e pulsante «Credits foto» con l'area; il pulsante torna
  > chiuso.

  Segue dalla modifica di [R1](overview.md#r1): senza `srcset`, al cambio di area si aggiorna
  `data-wmwp-fallback`.

## Divergenze dal piano, task per task

### Task 1 — Traduzioni aggiunte a mano
- **Piano:** testi in `languages/` generati su una copia del plugin.
- **Fatto:** le voci del pulsante aggiunte a mano a `wp-package.pot` e `wp-package-it_IT.po` (a fine
  lavoro tre: «Photo credits», «Photo author», «Image credits»; la quarta è tolta il 18/12, sotto); il `.mo` generato
  con `wp i18n make-mo` su una copia nel container, poi tolta.
- **Perché:** `wp i18n update-po` riscriveva gli a capo di tutto il `.po`: il diff è ora di 16 righe per
  file.
- **2026-12-18, dopo la modifica di [R5](overview.md#r5):** tolta a mano la voce «Show/hide photo
  credits» da `.pot` e `.po`, `.mo` rigenerato allo stesso modo; `msgunfmt` del vecchio e del nuovo
  `.mo` differisce solo per quella voce.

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
- **Fatto:** anche `area-map.php` alla v3 (a fine lavoro i dati del JS hanno `image`, `fallback`, `alt`,
  `alt_lang`, `author`, `credits`; nella prima versione `srcset` al posto di `fallback`); la chiave del pulsante è l'id della card (`$ids['card']`), unico anche con due mappe nella
  stessa pagina; l'immagine della card ha `lang` quando la didascalia è in un'altra lingua, anche al cambio
  di area (`setLang()` di `area-map.js`).
- **Prove della prima versione, con il `srcset`** (previste dal piano), Playwright in Chromium e WebKit a 1440px e 375px, 36 controlli su 36:
  `currentSrc` sulla 1920×1080, cambio di area con e senza crediti, Invio e Spazio sul pulsante, la
  1920×1080 rotta che torna alla miniatura. Accessibilità e VoiceOver in Safari: note di `wp-forestas`,
  stessa cartella, «Prove e accessibilità».
- **2026-12-18, dopo la modifica di [R1](overview.md#r1):** i dati del JS hanno `fallback` al posto di
  `srcset`, e `area-map-card.php` resta alla v3 (non ancora rilasciata). Prove con le foto di produzione
  nelle note di `wp-forestas`.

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
- **Superata** il 18/12 dalla modifica di [R1](overview.md#r1): la card mostra l'originale.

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
