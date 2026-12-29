# Mappa delle aree, conteggi della copia e POI scelti dal tema

> Lavoro d'origine: oc:9005. Artefatti in
> `docs/features/9005-sito-wordpress-home-secondo-il-wireframe-con-slide-e-banner-importati-da-drupal-al-posto-della-demo-di-impreza/`.
> L'uso (shortcode, funzioni, filter, template) è nel `README.md`, «Mappa delle aree» e «Conteggi della copia e POI
> scelti dal tema».

## Come funziona oggi

- **Mappa delle aree** (`includes/area-map.php`): un SVG delle aree di un overlay del `config.json`, per scegliere
  un'area, non una mappa da navigare. Le geometrie si leggono solo quando un geojson degli overlay cambia (lo vede la
  pagina con la richiesta condizionale, oc:9128): dopo il salvataggio degli overlay (azione `wmwp_app_overlays_saved`) `wmwp_area_map_paths_update()` proietta le aree con la correzione per la
  latitudine, coordinate intere e spostamenti relativi, senza semplificare un'area per conto suo (i confini condivisi
  restano identici), e calcola il punto del numero di ogni area (polo di inaccessibilità del poligono più grande).
  Option `wmwp_area_map_paths_v1`; sulle 39 aree di Forestas 70 kB, 16 kB compressi. Prima che una pagina abbia letto
  gli overlay la mappa non c'è.
- **Aree come pulsanti**: link con `role="button"` e `aria-pressed`, all'inizio l'area con più percorsi; il JS aggiorna
  la card con `textContent`, tranne la descrizione (sotto), e annuncia la scelta con un messaggio di stato («Area selezionata: Mejlogu, 15 percorsi»,
  provato con VoiceOver in Safari). Senza copia delle tracce niente numeri né legenda, e la card e l'elenco dicono
  «nessun dato». Più mappe nella stessa pagina hanno prefissi diversi. Link e immagine passano da `esc_url_raw()` una
  volta, per il template e per i dati del JS.
- **Template** `area-map.php`, `area-map-card.php`, `area-map-list.php` con il commento di versione
  (`/* wp-package area-map v4 */`; `area-map.php` e `area-map-card.php` alla v4 da oc:9257, `area-map-list.php` alla
  v2): un override del tema con un'altra versione va riallineato; il JS controlla che gli elementi della card ci siano.
- **Descrizione della card** (oc:9257): l'anteprima HTML di `wmwp_rich_text_preview()`, l'unico campo che il JS scrive con
  `innerHTML`. È sicuro perché la pulizia la fa il server, prima di scrivere i dati nella pagina: un codice che aggiunge un campo
  HTML ai dati della mappa deve passare dalla stessa funzione. Il blocco con il limite di righe e l'elemento con il testo sono due
  `div` separati: `lang` e contenuto cambiano dentro, il limite resta fuori.
- **Foto della card** (oc:9190): l'originale del media della miniatura, con la miniatura di riserva, la didascalia
  come `alt` e il pulsante «Credits foto»; motivi e trappole in [9190-foto-delle-aree-e-pulsante-credits-foto.md](9190-foto-delle-aree-e-pulsante-credits-foto.md).
- **Conteggi della copia delle tracce** (`includes/tracks-copy.php`, `wmwp_tracks_counts()`): tracce per termine, per
  attività, per layer (anche per termine), per tipo di percorso, km per termine e attività, gruppi delle regole del
  tema, nomi e icone. Si riscrivono a ogni scrittura della copia; la data di accettazione (`accepted_at`) la scrive solo
  il commit del rebuild, gli altri ricalcoli la conservano. Se il tema dichiara una regola che i conteggi salvati non
  hanno, si ricalcolano alla prima lettura (`wmwp_tracks_counts_refresh()`). Senza copia: null, mai zero.
- **POI scelti dal tema** (`includes/search-pois.php`, `wmwp_poi_selection()`): prima i POI scelti dalla redazione
  (`pinned`), poi la regola del tema (campo vero, ordine, limite, immagine), senza doppioni; un POI scelto senza
  traduzione ha nome ed estratto in italiano con `name_lang`. Si ricalcolano alla scrittura della copia, con
  `wmwp_poi_selections_refresh()` o alla prima lettura di una selezione dichiarata e non salvata. `wmwp_poi_names()` dà
  al tema i nomi dei POI per id, null senza copia.
- **Webapp con un layer aperto**: `wmwp_webapp_url( 'layer', $id )` dà `#/map?layer=<id>`, il parametro che
  l'url-handler di wm-core legge.
- **Eliminazione del plugin**: `uninstall-cleanup.php` elenca option e prefissi dei transient da cancellare, compresi
  path della mappa, conteggi e selezioni; il test lo controlla senza lanciare l'eliminazione, che cancella anche lo
  storico dei percorsi.
- **Da sapere**: su dev e UAT, durante il reset notturno, la copia può rinnovarsi a metà import, e per un'ora le aree
  possono avere numeri parziali. In produzione non c'è il reset.

## Perché così

- **Path preparati al rinnovo degli overlay, non a ogni pagina** (oc:9005): le geometrie dell'overlay pesano circa
  720 kB; proiettarle a ogni visita costerebbe troppo, e il rinnovo le legge già (fino a oc:9128 era il cron, oggi la
  pagina che trova un geojson cambiato).
- **Testi del JS tradotti dal server** (oc:9005): numero di percorsi e messaggio di stato arrivano tradotti nei dati
  JSON della mappa, senza i file JSON delle traduzioni del JS legati all'hash dello script.
- **Conteggi e selezioni in option piccole** (oc:9005): `wmwp_tracks_counts()` e `wmwp_poi_selection()` leggono la copia
  (1,4 e 1,8 MB) solo quando l'option piccola manca; cancellare la copia cancella anche conteggi e selezioni.
- **Nomi e icone nei conteggi** (oc:9005): la home mostra i tipi per nome e le attività con l'icona del set dello
  shard, che stanno solo nella copia delle tracce (7 kB in più).
- **Data della copia solo al commit** (oc:9005): un ricalcolo non è un'accettazione; prima la data diventava quella di
  ogni ricalcolo, per esempio di un deploy.
- **Ricalcolo da solo quando il tema cambia** (oc:9005): il tema non deve cancellare le option del plugin per far
  ricalcolare conteggi e selezioni.
- **Il tema non legge la copia dei POI** (oc:9005): usa `wmwp_poi_names()`, così una copia assente non fa perdere la
  scelta della redazione.

## Come ci siamo arrivati

- **Path con coordinate al decimo di pixel e assoluti** (oc:9005, superata): 172 kB per 39 aree; coordinate intere e
  spostamenti relativi danno 70 kB con gli stessi confini.
- **Semplificare i confini condivisi una volta sola** (oc:9005, scartata): più codice, e con i pesi di oggi non serve.
- **Centro del riquadro dell'area come punto del numero** (oc:9005, superata): nelle aree concave il numero finiva
  fuori dall'area.
- **Il tema che compone l'indirizzo della webapp o legge la copia dei POI** (oc:9005, scartata): le stesse regole in
  due posti; restano nel plugin (`wmwp_webapp_url()`, `wmwp_poi_names()`).
- **Un hash della configurazione del tema per sapere quando ricalcolare** (oc:9005, scartata): le regole sono callable;
  basta controllare che le chiavi dichiarate ci siano.
