# Foto delle aree e pulsante «Credits foto»

> Lavoro d'origine: oc:9190. Artefatti in `docs/features/9190-foto-per-le-aree-territoriali-qualita-foto-inserimento-nuove-voto-e-gestione-credits-titoli-etc-da-catasto-laravel/`. Come si usano funzioni, markup e script è nel
> `README.md`, «Mappa delle aree» e «Pulsante «Credits foto»»: qui restano i motivi delle scelte e le trappole.

## Scelte e motivi

- **La card delle aree mostra l'originale caricato in Nova**, con la miniatura 400×200 di riserva
  (`data-wmwp-fallback`) se l'originale non si carica. La miniatura, ingrandita a 816×492 su desktop, era la foto
  sgranata segnalata dal cliente. Un `srcset` con la conversione 1920×1080 è stato provato e sostituito: dopo la prova
  con le foto di produzione il dev ha scelto l'originale, più definito (18/12/2026). Il costo è il peso: le 49 foto dei
  layer di produzione sono 17,9 MB in tutto, in media circa 366 KB e fino a 3,6 MB, contro 12-20 KB della miniatura; la
  card ne carica una alla volta, in lazy loading.
- **La foto di un layer è il media della miniatura**, quello il cui id è nell'indirizzo di `feature_image`, se no il
  primo (`wmwp_layer_media()`), per la card e per la pagina dell'area. Il layer 1 di Forestas ha due foto e la
  miniatura è della seconda: con `media[0]` la card avrebbe mostrato la foto e i crediti di un'altra.
- **Un solo pulsante «Credits foto», nel plugin.** Lo usano la card e i template del tema, anche per le immagini di
  WordPress: mostra dati che vengono dallo shard, quindi sta nel plugin, e il tema gli dà solo aspetto e posizione
  (decisione del dev, 18/12/2026).
- **Il nome del pulsante è il testo che si vede**, «Credits foto», senza `aria-label`: aperto o chiuso lo dice
  `aria-expanded` (WCAG 2.5.3, scelta del dev in oc:9135).
- **La didascalia è il testo alternativo**, con `lang` quando è in un'altra lingua: sulla pagina inglese VoiceOver in
  Safari leggeva la didascalia italiana con la voce inglese (WCAG 3.1.2).

## Trappole

- **Un override del tema di `area-map-card.php` va portato alla versione del plugin (v4 da oc:9257)**: senza
  `data-wmwp-fallback` la card non torna alla miniatura, e senza il contenitore del pulsante (`wmwp_photo_credits_html()` con `$always`) il JS non ha dove
  scrivere i crediti dell'area scelta.
- **Nella card il contenitore del pulsante c'è sempre**, con `hidden` quando l'area non ha autore né crediti: lo
  script lo riempie e lo mostra quando si sceglie un'altra area. Fuori dalla card, senza valori la funzione non scrive
  niente.
- **I test JS girano su un DOM finto** (`tests/js/fake-dom.js`) che conosce solo i selettori usati dagli script
  (`.classe`, `[attr]`, `[attr="v"]`): uno script che ne usa altri va provato estendendo il DOM finto.
