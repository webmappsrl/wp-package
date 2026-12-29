> Ticket: oc:9257
> Stato: approvata il 2026-12-29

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
- <a id="r2"></a>**R2** — La card della mappa delle aree mostra grassetti, corsivi, sottolineati, paragrafi ed elenchi, sia
  all'apertura sia dopo la scelta di un'altra area. I titoli diventano grassetto, i link testo; immagini, linee, tabelle e
  righe vuote non ci sono: nessun link nascosto dal limite di righe riceve il focus. Il contenitore è un `div`, perché
  paragrafi ed elenchi non possono stare in un `p`.
- <a id="r3"></a>**R3** — I dati della pagina di un'area hanno anche la descrizione formattata, completa di titoli, link e
  immagini; il template di base del plugin la usa.
- <a id="r4"></a>**R4** — `description` è testo semplice, nei dati della pagina e in quelli della card: meta description, Open Graph
  e i template dei temi già scritti non mostrano tag né entità (`&amp;`). Fra paragrafi, a capo, voci di elenco e titoli c'è
  uno spazio: le parole non si incollano.
- <a id="r5"></a>**R5** — Una descrizione senza testo né immagini (per esempio `<p></p>`, che l'editor lascia quando si
  cancella tutto) vale come vuota: si usa la lingua di ripiego, con il suo `lang`.
- <a id="r6"></a>**R6** — Una descrizione senza tag si vede come prima: è un paragrafo.

## Rischi
- **Codice malevolo nel testo** (`innerHTML` nella card al posto di `textContent`): il testo è pulito dal server prima di
  arrivare alla pagina e al JSON. Provato con script, `onerror`, `javascript:`, `iframe` e `svg`: non resta niente di
  eseguibile; la stessa prova diventa un test.
- **Ciò che oggi si vede bene peggiora**: la pulizia vale solo per la descrizione delle aree; percorsi, punti di interesse ed enti
  non la usano. Sulle 37 descrizioni vere delle aree senza formattazione il testo è identico a quello di oggi, e su nessuna
  descrizione si perde una parola.
- **Un tema che sostituisce i template della mappa** con quelli vecchi: legge `description`, ora sempre testo semplice, e il
  JavaScript ripiega su quella. Le versioni nei commenti dei template si alzano. Forestas sostituisce solo `area.php`.
- **Altro ticket in corso sullo stesso repo** (oc:9252, cache delle pagine): lavora su altri file; chi entra per secondo in
  `develop` aggiorna numero di versione e changelog.
- **Tornare indietro**: nessuna migrazione e nessun dato scritto. Se nel frattempo è entrato un altro ticket, non si riporta indietro
  il puntatore: si fa un revert del solo commit di questo ticket.

## Out of scope
- Togliere i colori incollati dai testi salvati nel catasto: il sito li ignora, il dato non si tocca.
- Percorsi, punti di interesse ed enti: il sito li mostra già formattati e non si toccano (nessun testo ha colori incollati: 777
  percorsi e 954 punti controllati).

## Moduli toccati
- `includes/rich-text.php` (nuovo), `includes/area-map.php`, `includes/area-pages.php`, `index.php`
- `templates/area-map.php`, `templates/area-map-card.php`, `templates/area.php`, `assets/js/area-map.js`
- `tests/php/rich-text.php` (nuovo), `tests/php/area-map-render.php`, `tests/php/area-pages-route.php`, `tests/js/area-map.test.js`
- `README.md`, `CHANGELOG.md`, `docs/knowledge/`
