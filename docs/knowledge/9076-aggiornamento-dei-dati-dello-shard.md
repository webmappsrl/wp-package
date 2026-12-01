# Aggiornamento dei dati dello shard

> Lavoro d'origine: oc:9076. Artefatti in
> `docs/features/9076-il-sito-wordpress-legge-gli-stati-di-accatastamento-e-percorribilita-con-gli-identifier-nuovi/`.
> L'uso (tabella dei dati, intervalli, filtro `wmwp_data_sources`, azione `wmwp_data_config_refreshed`) è nel
> `README.md`, «Aggiornamento dei dati dello shard». Qui ci sono i fatti che dal codice non si vedono subito.

## Come funziona oggi

- **Un pannello per tutti i dati copiati dallo shard** (`includes/data-refresh.php`), in Impostazioni → WP Package:
  per ogni dato l'ultima copia buona, il prossimo giro, «ogni quanto» e «Aggiorna ora». I dati del plugin sono
  percorsi e punti di interesse (`tracks`), configurazione (`config`), pagine di dettaglio (`details`) e icone
  (`icons`); un tema aggiunge i suoi con il filtro `wmwp_data_sources` (Forestas: gli enti).
- **Due tipi di dato.** Quelli con un evento WP-Cron (`hook`: percorsi, configurazione, i dati dei temi) li pianifica il
  plugin su `init` con la ricorrenza `wmwp_every_<secondi>`; per quelli letti a ogni visita (dettagli, icone)
  l'intervallo è la durata della cache.
- **WP-Cron gira solo con le visite.** Con poco traffico (dev, UAT) «ogni quanto» è un minimo, non un ritmo: il
  pannello mostra il prossimo giro, e «Aggiorna ora» resta la strada diretta. Il pulsante copia quello che lo shard ha
  già pubblicato: file e indice li scrivono le code dello shard dopo il salvataggio in Nova.
- **Percorsi al minimo ogni 15 minuti.** Lo scarto delle liste a metà conta i giri: una lista con un tipo sotto la metà
  di prima si scarta, e dopo `WMWP_DETAIL_MAX_REJECTS` (2) scarti di fila la volta dopo si accetta, perché il calo può
  essere vero. Con giri da 5 minuti, durante il reset notturno dello shard una lista a metà passerebbe in un quarto
  d'ora.
- **«Aggiorna ora» non accetta mai una lista a metà.** Per un clic lo scarto vale sempre e non conta fra gli scarti di
  fila (`wmwp_detail_index_rebuild( …, $manual = true )`), e l'attesa di 5 minuti fra due ricostruzioni non vale. Un
  dato si aggiorna una volta alla volta: un secondo clic, o un giro di WP-Cron in corso, risponde «già in corso».
- **Il pulsante dei dettagli cambia generazione.** Il controllo «il dettaglio è cambiato?» sta in un transient il cui
  nome porta la generazione (`wmwp_detail_check_key()`, option `wmwp_detail_check_generation`): «Aggiorna ora» la fa
  crescere e la visita dopo rilegge lo shard. Cancellare i transient per prefisso non basterebbe con una object cache,
  dove i transient non stanno nella tabella delle option e non si elencano. Alla generazione 0 il nome è quello delle
  versioni di prima, così un aggiornamento del plugin non svuota la cache.
- **Cache lunghe almeno due giri.** L'indice dei dettagli dura `max(2 ore, 2 × intervallo dei percorsi)`
  (`wmwp_detail_index_ttl()`), la cache delle icone quanto l'intervallo delle icone, il controllo del dettaglio quanto
  l'intervallo dei dettagli. Un tema che tiene dati legati a un intervallo fa lo stesso (Forestas: la mappa route-type →
  layer per due giri della configurazione, la soglia del rinnovo degli enti per due giri dei suoi). Il JSON del
  dettaglio (`WMWP_DETAIL_JSON_TTL`, 6 ore) non dipende dall'intervallo: con i dettagli al massimo a 15 minuti resta
  sempre più lungo.
- **I temi si agganciano a `wmwp_data_config_refreshed`.** Il plugin la lancia alla fine di ogni rinnovo della
  configurazione (config, poi overlay e aree), dal giro di WP-Cron o da «Aggiorna ora». Dal giro parte anche se lo
  scarico non è riuscito, come prima l'aggancio al giro: chi la ascolta sostituisce i suoi dati solo se lo shard
  risponde. Un tema agganciato a `wmwp_app_config_refresh` non si rinnoverebbe con «Aggiorna ora».
- **Alla disattivazione il plugin toglie gli eventi di tutti i dati**, anche quelli dei temi: il tema li ripianifica da
  sé solo se il plugin non ha il pannello (`function_exists( 'wmwp_data_sources' )`).

## Perché così

- **Un posto solo** (oc:9076): il dev vuole decidere da una pagina ogni quanto si aggiornano tutti i dati dello shard e
  aggiornarli subito quando serve («fallo qui mi serve subito»). Prima ogni dato aveva il suo tempo scritto nel codice e
  nessun pulsante.
- **Predefiniti = i tempi di prima**: il plugin è condiviso fra shard, e un sito che non tocca il pannello si comporta
  come prima.
- **Esito vero del pulsante**: un «fatto» detto dopo una lista scartata farebbe credere che il sito abbia i dati nuovi.

## Come ci siamo arrivati

- **Tempi fissi nel codice, eventi pianificati da ogni file** (fino a oc:9076, superati): indice e configurazione ogni
  ora (`hourly`), dettagli ogni minuto, icone una volta al giorno, enti di Forestas ogni 15 minuti dal tema. Oggi la
  pianificazione è una sola, in `data-refresh.php`, e un evento con la ricorrenza di prima si ripianifica da sé.
- **Tornare a una versione del plugin di prima** lascia gli eventi con l'intervallo scelto: `wp cron event delete
  wmwp_detail_refresh_index wmwp_app_config_refresh`, e la versione di prima li ripianifica ogni ora (README).
