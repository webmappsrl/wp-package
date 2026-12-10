> Ticket: oc:9120
> Overview approvata il 2026-12-10 · impronta `f6850a6ab8f8b88838e17db1af86f5c3dea6b4c1`

# Notes — Pagine delle aree di un overlay, sotto una pagina base

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano, task per task

- **Task 1**: nel pannello, sotto le righe in uso, una riga vuota con il titolo «Nuova riga», e per le righe salvate il
  testo «Per togliere la riga, scegli «— Scegli —».»: il piano non diceva come si toglie una riga.
- **Task 2**: funzione interna in più, `wmwp_area_overlay( $row, $lang )` (overlay della riga, null senza copia, `[]`
  se l'overlay non c'è più), usata da slug e dati. I test chiamano gli handler per nome
  (`wmwp_area_template_redirect()`, `wmwp_area_template_include()`, `wmwp_area_request_vars()`) invece di lanciare
  `template_redirect`, dove il redirect canonico del core può chiudere il processo.
- **Task 3**: i dati di prova delle aree stanno in `tests/php/area-pages-fixture.php`, usato dai test delle aree e da
  `grid-render.php`. La canonical di Impreza (`us_rel_canonical`) usa l'url dei meta, filtrabile, come la canonical
  stampata dal plugin.
- **Task 5**: funzione interna in più, `wmwp_grid_tracks_facets( $config, $lang )`, così pagina e rotta tolgono la
  stessa faccetta.
- **Task 6**: aggiunta la voce 0.11.0 del `CHANGELOG.md`, che il piano non nominava. La pagina di conoscenza tiene solo
  motivi e trappole; l'uso sta nel `README.md` (controllo di forma: la prima stesura lo ripeteva).

## Bug trovati

Dalla review finale (10/12):

- **Card della mappa verso la base sbagliata sulle pagine inglesi**: la mappa passa la lingua in due lettere («en»,
  `wmwp_current_lang()`), mentre WPML trova la pagina tradotta e il suo prefisso solo con il suo codice («en-us»). Con
  una base tradotta («Maps» invece di «Carte») le card portavano alla base italiana, e l'indirizzo rispondeva 404. Su
  Forestas non si vedeva, perché la pagina inglese ha lo stesso slug. Ora `wmwp_area_base()` e `wmwp_area_url()`
  convertono la lingua con `wmwp_detail_language_code()`; test in `area-map-render.php` («pagina inglese: card verso la
  base tradotta»).
- **Slug delle aree ricalcolati per ogni card**: `wmwp_area_slugs()` rileggeva config.json e overlay a ogni indirizzo,
  circa 28 ms in più sulla home con 39 aree. Ora restano in memoria per la richiesta, per overlay e lingua, e si
  svuotano quando si scrivono config.json, overlay, shard o app; test in `area-map-render.php` (una lettura degli
  overlay in 5 indirizzi, slug nuovi dopo un config.json cambiato).
- **Riga con la pagina non pubblicata persa al salvataggio** (review interna, 10/12): il pannello mostrava solo le righe
  in uso, quindi una riga salvata con la pagina in bozza non veniva rimandata e al primo «Salva» spariva; ripubblicata la
  pagina, le aree rispondevano 404 finché qualcuno non rifaceva la riga. Ora il pannello la mostra inattiva, con la sua
  pagina fra le scelte e l'avviso «The page is not published: the row is inactive until it is.», e il salvataggio la
  tiene (`wmwp_area_inactive_rows()`); test in `area-pages-rows.php` («riga salvata con la pagina in bozza: nel
  pannello, inattiva, con la sua pagina»), rosso prima, verde dopo. Supera la scelta del Task 1 annotata fra le
  divergenze. Nello stesso giro, tre funzioni al posto del codice ripetuto: `wmwp_area_original_page()` (la pagina
  nella lingua predefinita, prima ricavata con un overlay finto), `wmwp_area_page_in()` (la pagina della riga in una
  lingua, ora col codice di WPML anche nei dati del template) e `wmwp_area_urls()` (gli indirizzi per lingua).
- **Test delle aree che dipendevano dal tema attivo**: con il child di Forestas la riga della pagina «Carte» prende il
  primo overlay con aree, che nei test è quello di prova; `area-map-render`, `area-pages-rows`, `area-pages-route`,
  `area-pages-seo` e `detail-sitemap` fallivano per i link e i sottotipi della riga del tema. Ora i test tolgono i
  filter del tema su `wmwp_area_page_rows` e li rimettono nel ripristino, da una copia dell'oggetto `WP_Hook`
  (`remove_all_filters()` svuota quello che resta in `$wp_filter`). La fixture ha `theme_rows`, che rimette i filter
  del tema per i test che li provano (`tests/carte.php` del child).

## Decisioni

- **Nessun indice per le aree** (piano approvato dal dev, 10/12): le aree si cercano al volo nella copia del
  `config.json` e degli overlay, che il plugin ha già; sono poche decine per overlay. Scartato: un terzo tipo
  nell'indice dei dettagli, che avrebbe portato le aree dentro i controlli di plausibilità e lo storico pensati per
  tracce e POI.
- **Slug doppi nello stesso overlay** (piano, 10/12): la prima area per layer id tiene lo slug, le altre prendono
  `<slug>-<layer id>`, che non cambia quando cambiano le altre aree. Oggi su dev e UAT non ci sono doppioni. Scartato:
  `-2`, `-3` in ordine, che cambierebbe con l'arrivo o la partenza di un'area omonima.
- **Sitemap con le aree senza numero** (piano, 10/12): senza copia delle tracce il numero manca e l'area resta nella
  sitemap; si toglie solo un'area con 0 percorsi certi.

## Test

- Suite PHP: 36 file su 38 passano. `detail-print.php` («senza shard: vuoto») e `detail-render.php` («ripiego:
  traccia, motivo del file e dell'API», HTTP 500 dall'API locale) erano rossi già prima del lavoro, sullo stesso sito
  locale, e non toccano codice di questo ticket.
- Dopo le correzioni della review finale e della review interna (10/12, sito locale collegato al dev): 37 file su 38. Resta rosso
  `detail-render.php` per lo stesso motivo (con il dev: HTTP 404 dei file v1 della traccia di prova); `detail-print.php`
  ora passa. Test JS: 116 su 116.
- Test JS: 116 su 116 (Node 22).

## Prove nel browser e di accessibilità (10/12)

Fatte una volta sola per plugin e child insieme, sul WordPress locale con la copia dello shard locale (171 tracce: 24
aree su 39 hanno percorsi). Il sito non è stato spostato sui dati del dev: il passaggio cancella e ricostruisce l'indice
dei dettagli (trappola del `CLAUDE.md` di wp-forestas); la prova sui dati veri si fa su dev e UAT alla messa in opera.

**Indirizzi e collegamenti**

- Home, `/carte/` e il link dell'elenco portano a `/carte/<area>/`, in inglese a `/en/carte/<area>/`.
- `/carte/nessuna/` risponde 404.
- Sarcidano: 7 percorsi nella griglia e 7 nella card della home.
- Coros e Parteolla (0 percorsi): la pagina ha il messaggio e il link a tutte le aree, la card non ha il pulsante,
  l'indirizzo non è in `wmwp_area_sitemap_urls()` (Sarcidano sì).
- Pannello: la riga di Carte è disattivata, con «Impostato dal tema: le modifiche qui non hanno effetto.».
- Il menu principale ha le stesse sette voci.

**Plugin di `develop`** (0.10.0, senza questo lavoro, collegato al posto del clone e poi rimesso):

- la home e `/carte/` portano alla mappa interattiva (`/mappa-interattiva/?layer=…`, in inglese `/en/interactive-map/`);
- `/carte/sarcidano/` risponde 404;
- nessun errore PHP nel log.

Tornando al plugin del branch le regole di rewrite si rigenerano da sole (firma) e le aree rispondono di nuovo.

**Accessibilità, WCAG 2.2 AA**

| Prova | Chromium | Firefox | WebKit |
|---|---|---|---|
| Un solo `<h1>` su `/carte/`, `/en/carte/`, `/carte/sarcidano/`, `/en/carte/sarcidano/`, `/carte/coros/` | ✅ | ✅ | ✅ |
| Breadcrumb `navigation` «Briciole di pane» / «Breadcrumb» con `aria-current="page"` sull'area | ✅ | ✅ | ✅ |
| Descrizione italiana con `lang="it"` sulla pagina inglese, nessun `lang` su quella italiana | ✅ | ✅ | ✅ |
| Foto della testata decorativa (`alt=""`, 1440×500) | ✅ | ✅ | ✅ |
| 1440 e 375 px, anche da loggato con la barra di amministrazione: nessuno scorrimento orizzontale | ✅ | ✅ | ✅ |
| Tastiera dalla breadcrumb: filtri, campo, «Cerca», card in ordine, focus visibile su ognuno | ✅ | ✅ | — |
| Area vuota: dalla breadcrumb a «Vedi tutte le aree», poi il footer | ✅ | ✅ | — |

- WebKit headless col Tab raggiunge solo i campi dei moduli, come Safari con le impostazioni di serie: la prova da
  tastiera vale per Chromium e Firefox.
- CLS della pagina dell'area: 0,0037 (Chromium), sotto lo 0,1 di Core Web Vitals: la testata ha altezza fissa e la foto
  `width` e `height`.

**VoiceOver in Safari** (comandato da AppleScript, `move right` e `content of last phrase`):

- `/en/carte/sarcidano/`: «livello intestazione 1 Sarcidano», «Breadcrumb navigazione», «link Territories of
  Sardinia», «Sarcidano Pagina attuale», poi la descrizione;
- `/carte/coros/`: la descrizione, «In quest'area non ci sono ancora percorsi.», «link Vedi tutte le aree».

La mappa di `/carte/` è la sezione della home, già provata in oc:9005: link «Salta la mappa delle aree» e aree come
pulsanti con il numero dei percorsi.

Difetti trovati: nessuno. In locale la foto della testata non si carica (MinIO locale spento, il mu-plugin del sito
locale riscrive l'indirizzo verso il dev, dove quell'id di media non c'è): la foto si guarda su dev e UAT.

## Follow-up

Minori della review interna del 10/12, rimandati (anche nella pagina «Lacune WordPress», voce 19):

- **Il menu delle pagine di una riga inattiva** elenca tutte le pagine con lo stato della sua (per una bozza, tutte le
  bozze), non solo la sua.
- **Una pagina nel cestino** rende la riga inattiva invece di toglierla, e il menu mostra anche le pagine nel cestino.
