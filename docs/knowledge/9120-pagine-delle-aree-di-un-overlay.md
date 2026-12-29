# Pagine delle aree di un overlay

> Lavoro d'origine: oc:9120. Artefatti in `docs/features/9120-sito-wordpress-pagine-delle-carte/`. Come funziona e come
> si usa (righe, filter, risposte, template, SEO, sitemap) è nel `README.md`, «Pagine delle aree» e «Griglie»: qui
> restano i motivi delle scelte e le trappole.

## Scelte e motivi

- **Nessun indice per le aree.** Le aree si cercano al volo nella copia del `config.json` e degli overlay che il plugin
  ha già (`wmwp_app_overlays()`; su Forestas le 39 aree geografiche di un overlay). Un terzo tipo nell'indice dei
  dettagli avrebbe portato le aree dentro i controlli di plausibilità e lo storico dei percorsi, pensati per tracce e
  POI.
- **Slug doppi con `<slug>-<layer id>`**, non `-2`, `-3` in ordine: il suffisso con l'id non cambia quando arriva o se
  ne va un'area omonima, quindi l'indirizzo di un'area resta lo stesso.
- **Lo slug viene dall'etichetta dell'overlay** (`name ?? title` del layer), il nome mostrato nella pagina da
  `title ?? name`, come la card della mappa delle aree: nei dati di Forestas coincidono.
- **Descrizione in due forme** (oc:9257): `description` è testo semplice, per i meta tag e per i template che la scrivono con
  `esc_html()`; `description_html` ha la formattazione dell'editor del catasto. Due chiavi e non una, così un tema scritto prima
  della 0.16.1 non mostra tag.
- **I colori incollati si tolgono sempre** (oc:9257): l'editor del catasto non ha un pulsante per i colori: quelli nei
  testi arrivano di norma incollati da un'altra pagina. Due aree di Forestas avevano scritte bianche su fondo quasi nero.
- **Elenco chiuso di tag, non `wp_kses_post()`** (oc:9257): quello lascia passare moduli, video e gli attributi `data-wmwp-*` con
  cui il plugin riconosce i suoi elementi. Un pulsante nuovo nell'editor del catasto che scrive un altro tag non si vede sul sito
  finché il tag non entra in `wmwp_rich_text()`, e nella card finché non entra in `wmwp_rich_text_preview()`.
- **Foto per la testata**: il media della miniatura del layer (quello il cui id è nell'indirizzo di `feature_image`,
  se no il primo: [oc:9190](9190-foto-delle-aree-e-pulsante-credits-foto.md)), con didascalia, autore e crediti. `large` è la conversione 1440×500 se lo
  shard l'ha generata (stesso percorso dell'originale, cartella `conversions`, come la scrive Spatie Media Library),
  altrimenti l'originale; senza `media`, la miniatura `feature_image` (400×200) come ripiego. Il tema di Forestas usa
  l'originale (`url`).
- **Sitemap**: si toglie solo un'area con 0 percorsi certi, perché nessun link del sito la raggiunge; senza copia delle
  tracce il numero manca (null, mai zero) e l'area resta.
- **La griglia toglie la faccetta dell'overlay dell'area**: filtrare per un'altra area dello stesso overlay darebbe
  sempre zero risultati; le faccette degli altri overlay restano.

## Trappole

- **L'HTML di un testo si chiude sempre** (oc:9257): un `</div>` di troppo scritto nel catasto uscirebbe dal suo blocco e
  cambierebbe il resto della pagina. `force_balance_tags()` va chiamata dopo `wp_kses()`, che può lasciare tag aperti.
- **Un testo già semplice non si ripulisce dai tag** (oc:9257): `wmwp_detail_meta_text()` taglierebbe «quota <500 m» a «quota».
  Per i meta di un testo semplice c'è `wmwp_detail_meta_cut()`.
- **Rinominare un'area cambia l'indirizzo**: il nome viene da `MAP.layers` dello shard, e il vecchio indirizzo risponde
  404. Le aree non hanno lo storico dei percorsi dei dettagli, quindi niente 301.
- **Un overlay tolto dal `config.json`** fa rispondere 404 a tutte le sue aree, anche se la riga resta nel pannello
  (che lo segnala).
- **Una pagina base non pubblicata** (bozza, programmata, privata, nel cestino) rende la riga inattiva: le sue aree
  rispondono 404 finché la pagina non si pubblica. La riga resta nel pannello con un avviso, e il salvataggio la tiene
  (`wmwp_area_inactive_rows()`).
- **La lingua in due lettere non basta a WPML**: «en» non trova la pagina base tradotta né il prefisso `/en/`, che
  vogliono il codice di WPML («en-us»). Le funzioni delle aree convertono con `wmwp_detail_language_code()`: una
  funzione nuova che costruisce indirizzi di pagine tradotte fa lo stesso.
- **Gli slug delle aree restano in memoria per la richiesta** (`wmwp_area_slugs()`): si svuotano da soli quando si
  scrivono config.json, overlay, shard o app con `update_option()`; un codice che cambia quei dati in un altro modo
  chiama `wmwp_area_slugs_reset()`.
- **Un tema con il filter `wmwp_area_page_rows` entra anche nei test del plugin**, che girano sul sito vero: i test
  delle aree tolgono i filter del tema e li rimettono alla fine, da una copia dell'oggetto `WP_Hook` (`clone`:
  `remove_all_filters()` svuota quello salvato). Un test nuovo sulle righe fa lo stesso; un test del tema che usa
  `area-pages-fixture.php` rimette i suoi filter con `theme_rows`.
- **Le regole di rewrite si rigenerano da sole** quando cambiano le basi (firma in `wmwp_area_rules_signature`): non
  serve salvare i permalink dopo aver aggiunto una riga o rinominato la pagina base.
