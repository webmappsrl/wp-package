# Aggiornamento dei dati dello shard

> Lavoro d'origine: oc:9076; letture dalla pagina senza timer: oc:9128. Artefatti in
> `docs/features/9076-il-sito-wordpress-legge-gli-stati-di-accatastamento-e-percorribilita-con-gli-identifier-nuovi/` e
> `docs/features/9128-il-sito-wordpress-di-forestas-legge-i-dati-dello-shard-con-if-modified-since-come-le-app-senza-timer/`.
> L'uso (tabella dei dati, intervalli, filtri `wmwp_data_sources` e `wmwp_live_requests`, azione
> `wmwp_data_config_refreshed`) è nel `README.md`, «Aggiornamento dei dati dello shard». Qui ci sono i fatti che dal
> codice non si vedono subito.

## Come funziona oggi

- **Un pannello per i dati copiati dallo shard con un timer** (`includes/data-refresh.php`), in Impostazioni → WP
  Package: per ogni dato l'ultima copia buona, il prossimo giro, «ogni quanto» e «Aggiorna ora». Del plugin resta la
  lista di percorsi e punti di interesse (`tracks`); un tema aggiunge i suoi dati con il filtro `wmwp_data_sources`
  (Forestas: gli enti). Gli eventi WP-Cron (`hook`) li pianifica il plugin su `init` con la ricorrenza
  `wmwp_every_<secondi>`.
- **Il resto lo legge la pagina, senza timer** (oc:9128, `includes/live.php`). `config.json`, geojson degli overlay e
  set delle icone si controllano sul bucket dello shard nella prima pagina del front-end che li usa, una volta per
  richiesta, con la richiesta condizionale: con il 304 nessuna scrittura nel database. Il dettaglio di una traccia o di
  un POI si legge a ogni visita. Ogni richiesta aspetta al più 3 secondi, ogni host ha 3 secondi in tutto nella pagina
  (anche per i dettagli), i geojson degli overlay si chiedono tutti insieme in parallelo e un host che non ha risposto non si richiama nella stessa pagina; una pagina alla volta rinnova la copia (lucchetto `wmwp_live_lock`). I POI del giro delle
  tracce arrivano da `pois.geojson` sul bucket, con la richiesta condizionale e una copia compressa; quella lettura ha
  il timeout del giro delle tracce (10 secondi) anche quando la fa una pagina, fuori dai 3 secondi per host, perché un
  file di 5 MB non sta nel tempo che resta all'host dopo il dettaglio (review interna).
- **Con la cache delle pagine accesa** (oc:9252) una pagina pronta non legge niente: i suoi dati li controlla la cache, al massimo una
  volta al minuto, e se uno è cambiato la pagina si ricalcola con le letture di sopra. Il `config.json` nuovo lo rinnova anche una pagina
  che non lo mostra. Vedi [9252](9252-cache-delle-pagine.md).
- **WP-Cron gira solo con le visite**, anche quelle a pagine pronte: la cache lo fa partire almeno una volta al minuto
  (oc:9252). Con poco traffico (dev, UAT) «ogni quanto» è un minimo, non un ritmo: il
  pannello mostra il prossimo giro, e «Aggiorna ora» resta la strada diretta. Il pulsante copia quello che lo shard ha
  già pubblicato: file e indice li scrivono le code dello shard dopo il salvataggio in Nova.
- **Percorsi da 1 minuto a 24 ore** (oc:9135). Lo scarto delle liste a metà conta i giri: una lista con un tipo sotto
  la metà di prima si scarta, e dopo `WMWP_DETAIL_MAX_REJECTS` (2) scarti di fila la volta dopo si accetta, perché il
  calo può essere vero. Con giri da 1 minuto un calo vero arriva sul sito al terzo giro, dopo circa 3 minuti.
- **«Aggiorna ora» non accetta mai una lista a metà.** Per un clic lo scarto vale sempre e non conta fra gli scarti di
  fila (`wmwp_detail_index_rebuild( …, $manual = true )`), e l'attesa di 5 minuti fra due ricostruzioni non vale. Un
  dato si aggiorna una volta alla volta: un secondo clic, o un giro di WP-Cron in corso, risponde «già in corso».
- **Cache lunghe almeno due giri.** L'indice dei dettagli dura `max(2 ore, 2 × intervallo dei percorsi)`
  (`wmwp_detail_index_ttl()`). Un tema che tiene dati legati a un intervallo fa lo stesso (Forestas: la soglia del
  rinnovo degli enti per due giri dei suoi). Il JSON del dettaglio (`WMWP_DETAIL_JSON_TTL`, 6 ore) serve alla richiesta
  condizionale e alla copia quando lo shard non risponde.
- **I temi si agganciano a `wmwp_data_config_refreshed`.** Il plugin la lancia quando la pagina trova un `config.json`
  nuovo, dopo il controllo degli overlay. Con il 304 non parte: chi la ascolta rinnova i suoi dati solo quando la
  configurazione cambia davvero. Un tema agganciato a `wmwp_app_config_refresh` non si rinnova più: quell'evento non
  esiste dalla 0.12.0.
- **Alla disattivazione il plugin toglie gli eventi di tutti i dati**, anche quelli dei temi: il tema li ripianifica da
  sé solo se il plugin non ha il pannello (`function_exists( 'wmwp_data_sources' )`).

## Perché così

- **Un posto solo** (oc:9076): il dev vuole decidere da una pagina ogni quanto si aggiornano tutti i dati dello shard e
  aggiornarli subito quando serve («fallo qui mi serve subito»). Prima ogni dato aveva il suo tempo scritto nel codice e
  nessun pulsante.
- **Predefiniti = i tempi di prima**: il plugin è condiviso fra shard, e un sito che non tocca il pannello si comporta
  come prima.
- **Esito vero del pulsante**: un «fatto» detto dopo una lista scartata farebbe credere che il sito abbia i dati nuovi.
- **Niente timer dove lo shard pubblica un file con i validatori** (oc:9128): allo scrum dell'11/12 si è deciso che il
  sito faccia come la web app, chiedendo il file quando serve con If-Modified-Since. La lista delle tracce resta con il
  suo evento perché la lista di Elasticsearch non ha un ETag; il dettaglio del POI e la lista ne avranno uno solo con
  una modifica allo shard, fuori da questo lavoro.

## Come ci siamo arrivati

- **Tempi fissi nel codice, eventi pianificati da ogni file** (fino a oc:9076, superati): indice e configurazione ogni
  ora (`hourly`), dettagli ogni minuto, icone una volta al giorno, enti di Forestas ogni 15 minuti dal tema. Oggi la
  pianificazione è una sola, in `data-refresh.php`, e un evento con la ricorrenza di prima si ripianifica da sé.
- **Righe `config`, `details` e `icons` del pannello** (da oc:9076 a oc:9128, tolte): il `config.json` con gli
  overlay ogni ora da WP-Cron, il dettaglio con una cache breve di 60 secondi (e una generazione dei controlli,
  `wmwp_detail_check_generation`, che «Aggiorna ora» faceva crescere), le icone con una cache di un giorno per nome.
  La 0.12.0 toglie da sé l'evento `wmwp_app_config_refresh` e quell'option al primo caricamento.
- **Percorsi al minimo ogni 15 minuti** (da oc:9076 a oc:9135, superato): il minimo allungava il tempo dopo cui una
  lista a metà passa gli scarti di fila. Da oc:9135 i percorsi ammettono anche 1 e 5 minuti, perché un percorso nuovo
  compaia presto nelle liste e nella select delle segnalazioni.
- **Tornare a una versione del plugin di prima** lascia l'evento delle tracce con l'intervallo scelto: `wp cron event
  delete wmwp_detail_refresh_index`, e la versione di prima lo ripianifica ogni ora insieme a quello del `config.json`
  (README).
