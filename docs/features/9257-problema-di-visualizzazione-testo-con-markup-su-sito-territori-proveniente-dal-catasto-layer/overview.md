> Ticket: oc:9257
> Stato: chiusa il 2026-12-29 · approvata il 2026-12-29

# Testo con markup sul sito (territori) proveniente dal catasto (layer) — wp-package

## Cosa cambia
La descrizione di un layer scritta con l'editor del catasto (Nova) arriva sul sito con la sua formattazione: grassetti,
corsivi, sottolineati, elenchi. La card della mappa delle aree non mostra più i tag HTML come testo, e la pagina di
un'area non perde più la formattazione. Vale per ogni sito che usa il plugin.

## Perché
Il referente della redazione ha scritto una traduzione inglese con grassetti e corsivi, e la card della mappa ne mostra i
tag. Il dev ha deciso che home, pagina delle aree e pagina dell'area mostrano ciò che si vede nell'editor (WYSIWYG).

## Punto di partenza
- `wmwp_area_map()` (`includes/area-map.php`) passa la descrizione così com'è; `templates/area-map-card.php` la scrive con
  `esc_html()` e `assets/js/area-map.js` con `textContent`: i tag si leggono.
- `wmwp_area_build()` (`includes/area-pages.php`) toglie tutti i tag con `wp_strip_all_tags()`: la formattazione si perde.
- Editor della descrizione dei layer: `PropertiesPanel::tiptapButtons()` di `wm-package` — titoli, grassetto, corsivo,
  sottolineato, elenchi, link, immagine, allineamento, linea orizzontale, modifica dell'HTML.
- Dati di produzione al 29/12: 51 layer, 11 testi con tag; 4 sono di aree dell'overlay (3 in inglese, 1 in italiano), e 2 di
  questi hanno scritte bianche su sfondo quasi nero, incollate insieme al testo.

## Requisiti
- <a id="r1"></a>**R1** — Una sola funzione del plugin prepara un testo ricco dello shard per la pagina: tiene la formattazione
  dell'editor e l'allineamento, toglie colori, sfondi e caratteri incollati, script e ogni attributo che può eseguire codice.
  Un'immagine senza testo alternativo esce con `alt=""`.
  - Verifica: [rich-text.php](../../../tests/php/rich-text.php) › `completo: allineamento sì, colori, caratteri, classi e id no`
  - Verifica: [rich-text.php](../../../tests/php/rich-text.php) › `completo: titoli, link, sottolineati, linee ed elenchi`
  - Verifica: [rich-text.php](../../../tests/php/rich-text.php) › `chiusure di troppo`
  - Verifica: [rich-text.php](../../../tests/php/rich-text.php) › `immagine senza alt: alt vuoto`
- <a id="r2"></a>**R2** — La card della mappa delle aree mostra grassetti, corsivi, sottolineati, paragrafi ed elenchi, sia
  all'apertura sia dopo la scelta di un'altra area. I titoli diventano grassetto, i link testo; immagini, linee, tabelle e
  righe vuote non ci sono: nessun link nascosto dal limite di righe riceve il focus. Il contenitore è un `div`, perché
  paragrafi ed elenchi non possono stare in un `p`.
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `descrizione formattata nei dati del JS`
  - Verifica: [rich-text.php](../../../tests/php/rich-text.php) › `anteprima: grassetto e corsivo, niente colori`
  - Verifica: [area-map.test.js](../../../tests/js/area-map.test.js) › `la descrizione di un`
  - Verifica: a mano — agente, 2026-12-29: VoiceOver in Safari legge la descrizione come una frase sola dopo il cambio di area
- <a id="r3"></a>**R3** — I dati della pagina di un'area hanno anche la descrizione formattata, completa di titoli, link e
  immagini; il template di base del plugin la usa.
  - Verifica: [area-pages-route.php](../../../tests/php/area-pages-route.php) › `descrizione completa senza colori`
  - Verifica: [area.php](../../../templates/area.php) › `description_html`
- <a id="r4"></a>**R4** — `description` è testo semplice, nei dati della pagina e in quelli della card: meta description, Open Graph
  e i template dei temi già scritti non mostrano tag né entità (`&amp;`). Fra paragrafi, a capo, voci di elenco e titoli c'è
  uno spazio: le parole non si incollano.
  - Verifica: [rich-text.php](../../../tests/php/rich-text.php) › `semplice: spazi fra i blocchi`
  - Verifica: [rich-text.php](../../../tests/php/rich-text.php) › `semplice: entità decodificate`
  - Verifica: [area-pages-seo.php](../../../tests/php/area-pages-seo.php) › `meta description: `
  - Verifica: [area-map.test.js](../../../tests/js/area-map.test.js) › `dati di un template del tema più vecchio`
- <a id="r5"></a>**R5** — Una descrizione senza testo né immagini (per esempio `<p></p>`, che l'editor lascia quando si
  cancella tutto) vale come vuota: si usa la lingua di ripiego, con il suo `lang`.
  - Verifica: [rich-text.php](../../../tests/php/rich-text.php) › `inglese vuoto (`
  - Verifica: [area-pages-route.php](../../../tests/php/area-pages-route.php) › `inglese vuoto: testo italiano semplice`
- <a id="r6"></a>**R6** — Una descrizione senza tag si vede come prima: è un paragrafo.
  - Verifica: [rich-text.php](../../../tests/php/rich-text.php) › `testo semplice: un paragrafo`
  - Verifica: [area-map-render.php](../../../tests/php/area-map-render.php) › `descrizione senza tag: un paragrafo`

## Rischi
- **Un tema che sostituisce i template della mappa** alla v3: con il solo `area-map.php` vecchio la descrizione è formattata
  all'apertura e diventa testo semplice quando si sceglie un'area. Scritto nel `CHANGELOG.md` e in
  `docs/knowledge/9190-foto-delle-aree-e-pulsante-credits-foto.md`. Forestas sostituisce solo `area.php`.
- **Altro ticket in corso sullo stesso repo** (oc:9252, cache delle pagine): lavora su altri file; entra per secondo in
  `develop`, quindi aggiorna numero di versione e changelog.
- **Tornare indietro**: nessuna migrazione e nessun dato scritto. Se nel frattempo è entrato un altro ticket, non si riporta indietro
  il puntatore: si fa un revert del solo commit di questo ticket.

## Out of scope
- Togliere i colori incollati dai testi salvati nel catasto: il sito li ignora, il dato non si tocca.
- Percorsi, punti di interesse ed enti: il sito li mostra già formattati e non si toccano (nessun testo ha colori incollati: 777
  percorsi e 954 punti controllati).

## Moduli toccati
- `includes/rich-text.php` (nuovo), `includes/area-map.php`, `includes/area-pages.php`, `includes/detail-seo.php`, `index.php`
- `templates/area-map.php`, `templates/area-map-card.php`, `templates/area.php`, `assets/js/area-map.js`
- `tests/php/rich-text.php` (nuovo), `tests/php/area-map-render.php`, `tests/php/area-pages-route.php`,
  `tests/php/area-pages-seo.php`, `tests/js/area-map.test.js`, `tests/js/fake-dom.js`
- `README.md`, `CHANGELOG.md`, `docs/knowledge/` (9005, 9120, 9190)
