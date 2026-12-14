> Ticket: oc:9135
> Stato: chiusa il 2026-12-14 · approvata il 2026-12-14

# Pagina Segnalazioni su WordPress di Sardegna Sentieri: form di invio verso l'API del wm-package

Questa overview copre la parte generica, nel plugin: il form costruito dallo schema e l'invio. La
pagina, il menu, il link «Segnala» nel dettaglio e lo stile di Sardegna Sentieri sono nell'overview con lo
stesso nome in `wp-forestas`.

## Cosa cambia

Il plugin sa mostrare il form delle segnalazioni dell'App configurata, costruito dallo schema
`APP.report_form` del `config.json`, e sa inviarlo all'API delle segnalazioni dello shard
(`POST api/app/{app}/reports`, oc:9129). L'invio passa dal server di WordPress, che prima verifica
reCAPTCHA v3 e poi chiama l'API con il token del sito. Il tema decide in quale pagina mettere il
form, con quale aspetto, e può portarci con un percorso già scelto. Se lo schema cambia nello shard,
sul sito non serve codice.

In più, fra gli intervalli di aggiornamento di «Tracks and points of interest» del pannello
«Aggiornamento dei dati dello shard» si possono scegliere anche 1 e 5 minuti.

## Perché

- Il form di segnalazione del sito Drupal di Sardegna Sentieri va sostituito prima che il Drupal si
  spenga, e le segnalazioni ora si salvano nello shard (oc:9129).
- Allo scrum dell'11/12 il responsabile tecnico ha deciso che questa logica va nel plugin generico e
  non nel tema di Sardegna, così il prossimo sito la trova già pronta, e che il form si costruisce da
  uno schema ricevuto. Il form descritto dallo schema è lo stesso per il sito e, in prospettiva, per
  l'app.
- Il CAPTCHA l'ha chiesto il responsabile tecnico allo scrum dell'11/12; il tipo (reCAPTCHA v3)
  l'ha scelto il dev il 14/12. La documentazione dell'API prevede che il server WordPress verifichi
  il CAPTCHA e poi chiami l'API con il token del client.
- Il minuto fra gli intervalli è la richiesta dello scrum del 14/12: ogni timer del pannello deve
  poter scendere a 1 minuto.

## Punto di partenza

- La copia del `config.json` (`wmwp_app_config()`, `includes/app-config.php`) conserva il file
  intero, quindi conterrà anche `APP.report_form` e `OPTIONS.reports_enabled` quando lo shard li
  pubblica.
- La copia delle tracce (`wmwp_tracks_copy`, `includes/tracks-copy.php`) ha per ogni percorso l'`id`
  dello shard, il `name` e i `terms` (fra cui `route-type`).
- Il plugin non ha nessun form, nessun CAPTCHA e nessuna chiamata `POST` allo shard:
  `wmwp_http_json()` (`includes/http.php`) fa solo `GET`. Non legge nessun token: oggi il token del
  sito lo usa solo il tema di Forestas, per gli enti.
- La pagina «Impostazioni › WP Package» (`wmwp_render_settings_page()`, `includes/settings.php`)
  salva come option di WordPress shard, id dell'App, webapp e pagine dei dettagli. Un sito in Docker
  può scriverle dal suo ambiente all'avvio, come fa `wp-forestas` per shard e App.
- Ci sono già rotte REST del plugin (`includes/search-pois.php`, `includes/grid.php`) e shortcode
  (`wmwp_tracks_grid`, `wmwp_pois_grid`, la ricerca, la mappa).
- In `wmwp_data_sources()` (`includes/data-refresh.php`) la voce `tracks` ammette gli intervalli da
  15 minuti a 24 ore (`[ 900, 1800, 3600, 7200, 21600, 43200, 86400 ]`), con 1 ora come predefinito.
  `WMWP_DATA_ALL_INTERVALS` comincia già da 60.
- L'API (branch `feature/oc-9129-segnalazioni-nel-wm-package-da-sardegna-sentieri` di wm-package,
  `docs/resources/Reports.md`) accetta `multipart/form-data` con `form_id`, `data[<name>]` e
  `files[<name>][]`; risponde 201, 401, 404, 422 o 429 (`throttle:30,1` per IP: tutte le richieste
  dal server WordPress contano come un solo IP). Per le richieste web lo shard accetta 32M a file e
  64M a richiesta (pool php-fpm, `docker/configs/phpfpm/www.conf` di forestas); oltre i 64M Laravel
  risponde 413.

## Requisiti

- <a id="r1"></a>**R1** — Il form compare solo se nella copia del `config.json` `OPTIONS.reports_enabled` è vero e `APP.report_form` contiene il form richiesto, e il sito ha chiavi di reCAPTCHA e token ([R9](#r9)). Altrimenti al suo posto c'è un testo che dice che le segnalazioni non sono disponibili, e il tema può sapere che il form non c'è per nascondere i suoi punti di ingresso.
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `segnalazioni spente: nessun form`
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `token e chiavi: disponibile`
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `non disponibile: testo e nessun form`
- <a id="r2"></a>**R2** — Ogni campo dello schema diventa il controllo del suo tipo (`text`, `textarea`, `email`, `select`, `reportable`, `file`, `checkbox`), con etichetta, `placeholder`, voci e link della privacy nella lingua della pagina (italiano o inglese; senza quella lingua l'italiano, poi la prima disponibile), e obbligatorio quando lo schema dice `required`. Le lunghezze massime sono quelle che l'API controlla (`ReportFormRules`: 255 caratteri per i campi di testo, 10000 per `textarea`), così un testo troppo lungo si ferma prima dell'invio. Un tipo che il plugin non conosce non rompe il form: si salta e si scrive nel log.
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `etichetta: lingua chiesta`
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `textarea obbligatoria con maxlength 10000`
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `tipo sconosciuto saltato e scritto nel log una volta sola`
- <a id="r3"></a>**R3** — Il campo `reportable` con `model: ec_track` è una select nativa dei percorsi della copia delle tracce, in ordine alfabetico del nome mostrato (quello inglese nella pagina inglese, l'italiano quando manca), con l'`id` dello shard come valore. Con la chiave `filter` (`taxonomy` e `terms`) elenca solo i percorsi con uno di quei termini. Si precompila dall'indirizzo della pagina, e il tema può costruire quell'indirizzo per un percorso (per esempio dal suo dettaglio).
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `select: solo i sentieri, in ordine di nome senza accenti né apostrofi iniziali`
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `select inglese: nome inglese, italiano quando manca`
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `filter sulle attività: taxonomyActivities`
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `indirizzo di precompilazione`
- <a id="r4"></a>**R4** — Il form segue la specifica dei moduli del wireframe oc:8783: etichette visibili con «(facoltativo)» sui campi non obbligatori (3.3.2), `autocomplete="email"` sui campi email e, sugli altri campi, il valore della chiave `autocomplete` del campo nello schema, per provenienza e nickname (1.3.5), `novalidate` con errori scritti accanto al campo e collegati con `aria-describedby` e `aria-invalid` (3.3.1, 3.3.3, 1.3.1), formati, numero e dimensione dei file scritti accanto al campo (3.3.2).
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `form con novalidate`
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `email con autocomplete`
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `autocomplete dalla chiave dello schema`
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `«(optional)» solo sui campi non obbligatori`
  - Verifica: [reports-form.php](../../../tests/php/reports-form.php) › `riga dei limiti dei file collegata`
  - Verifica: [reports.test.js](../../../tests/js/reports.test.js) › `errore tolto: aria-invalid torna "false", non sparisce`
- <a id="r5"></a>**R5** — L'invio passa dal server di WordPress in due passi. Prima una richiesta senza file porta il biglietto di reCAPTCHA v3, che WordPress verifica subito con Google e scambia con un lasciapassare monouso valido circa 15 minuti; poi la richiesta con i file porta il lasciapassare, che WordPress controlla e consuma prima di chiamare l'API con il token del sito. Così un upload lungo non fa scadere il biglietto, che vale 2 minuti. Una verifica è valida se Google risponde `success`, il punteggio è almeno la soglia ([R9](#r9)), l'azione è quella del form e `hostname` è il dominio del sito. Ogni rifiuto scrive nel log punteggio e azione, senza dati del visitatore. Senza una verifica valida l'API non si chiama. Il token e la chiave segreta di reCAPTCHA non arrivano mai al browser né ai log.
  - Verifica: [reports-submit.php](../../../tests/php/reports-submit.php) › `verifica valida: lasciapassare di 32 caratteri`
  - Verifica: [reports-submit.php](../../../tests/php/reports-submit.php) › `punteggio sotto la soglia 0.5`
  - Verifica: [reports-submit.php](../../../tests/php/reports-submit.php) › `lasciapassare già usato: rifiutato`
  - Verifica: [reports-submit.php](../../../tests/php/reports-submit.php) › `il log non ha dati del visitatore né segreti`
  - Verifica: [reports-submit.php](../../../tests/php/reports-submit.php) › `la risposta non contiene il token`
- <a id="r6"></a>**R6** — Dopo l'invio il visitatore vede l'esito senza lasciare la pagina: con 201 la conferma «Grazie, la tua segnalazione è stata inviata.» in `role="status"`, senza spostare il focus (4.1.3), e il form vuoto; con 422 gli errori sui campi, scritti dal plugin nella lingua della pagina e non presi dal testo dell'API (un 422 su un campo che il form non ha dà il testo generico e fa rileggere lo schema); con 413, o con un invio oltre il limite del PHP di WordPress, un testo che dice che i file sono troppo grandi; con la verifica di reCAPTCHA rifiutata «Non siamo riusciti a verificare l'invio. Riprova fra poco.»; con 429 un testo con i secondi di attesa letti da `Retry-After` della risposta dello shard, e il pulsante che si riattiva dopo quel tempo; con ogni altro errore un testo generico. In tutti i casi di errore i dati compilati restano, e il focus va al primo campo sbagliato o al messaggio.
  - Verifica: [reports-submit.php](../../../tests/php/reports-submit.php) › `201 dello shard: inviata`
  - Verifica: [reports-submit.php](../../../tests/php/reports-submit.php) › `422 su un campo che il form non ha: errore e config.json riletto`
  - Verifica: [reports-submit.php](../../../tests/php/reports-submit.php) › `429: occupato con Retry-After`
  - Verifica: [reports-submit.php](../../../tests/php/reports-submit.php) › `413: file troppo grandi`
  - Verifica: [reports.test.js](../../../tests/js/reports.test.js) › `esiti delle rotte`
  - Verifica: a mano — agente, 2026-12-14: Chrome sul sito locale con lo shard locale, un invio riuscito e uno rifiutato da reCAPTCHA (soglia portata a 1), con i dati rimasti nel form e il focus sul messaggio
- <a id="r7"></a>**R7** — Durante l'invio il pulsante non si può premere una seconda volta, e lo stato «Invio in corso» è annunciato (4.1.3).
  - Verifica: [reports.test.js](../../../tests/js/reports.test.js) › `invio in corso: non chiudere e non aggiornare la pagina, anche in italiano`
- <a id="r8"></a>**R8** — Numero, dimensione ed estensioni dei file si controllano prima dell'invio con i limiti dello schema (`max_files`, `max_size_kb`, `accept`), e il totale con il limite di invio del PHP del sito WordPress, da cui i file passano; l'errore compare sul campo. Un invio che si sa già rifiutato per i file non parte.
  - Verifica: [reports.test.js](../../../tests/js/reports.test.js) › `file: numero, peso, formato, totale`
  - Verifica: [reports-submit.php](../../../tests/php/reports-submit.php) › `oltre post_max_size: too_large, shard non chiamato`
- <a id="r9"></a>**R9** — Chiave del sito e chiave segreta di reCAPTCHA e token dello shard si impostano nella pagina «Impostazioni › WP Package», accanto a shard e App; i due campi segreti non mostrano mai il valore salvato, e lasciati vuoti conservano quello salvato. Nella stessa pagina c'è la soglia del punteggio di reCAPTCHA, predefinita a 0,5, con accanto la nota che 0,5 è il valore predefinito suggerito da Google («By default, you can use a threshold of 0.5», documentazione di reCAPTCHA v3). Sotto le chiavi una riga di stato delle segnalazioni mostra l'ultimo invio riuscito (data e ora) e l'ultimo errore (codice, data e ora, motivo breve, per esempio «401: token rifiutato dallo shard»), aggiornati a ogni invio e senza dati del visitatore. Senza chiavi o senza token il form non è disponibile ([R1](#r1)). Fa eccezione l'ambiente locale, riconosciuto da una variabile d'ambiente che imposta solo il compose locale (stesso schema di `WMWP_LOCAL_TESTS`): lì la verifica di reCAPTCHA si salta e serve solo il token. `wp_get_environment_type()` non serve allo scopo, perché in locale, su dev e su UAT vale `production`.
  - Verifica: [reports-settings.php](../../../tests/php/reports-settings.php) › `due campi segreti come password`
  - Verifica: [reports-settings.php](../../../tests/php/reports-settings.php) › `i valori segreti non escono`
  - Verifica: [reports-settings.php](../../../tests/php/reports-settings.php) › `soglia predefinita 0.5`
  - Verifica: [reports-settings.php](../../../tests/php/reports-settings.php) › `soglia con la nota di Google`
  - Verifica: [reports-settings.php](../../../tests/php/reports-settings.php) › `errore 401 registrato con ora e motivo`
  - Verifica: [reports-settings.php](../../../tests/php/reports-settings.php) › `in locale basta il token`
- <a id="r10"></a>**R10** — Nel pannello «Aggiornamento dei dati dello shard» la voce «Tracks and points of interest» ammette anche 1 e 5 minuti; il predefinito resta 1 ora.
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `intervalli ammessi dei percorsi`
- <a id="r11"></a>**R11** — I testi del plugin sono in inglese, con la traduzione italiana nei file di `languages/`, come gli altri testi del plugin.
  - Verifica: [reports.test.js](../../../tests/js/reports.test.js) › `invio in corso: non chiudere e non aggiornare la pagina, anche in italiano`
  - Verifica: [reports-settings.php](../../../tests/php/reports-settings.php) › `motivo tradotto:`

## Rischi

Ancora aperto, in [notes.md](notes.md#follow-up):

- **Lo schema di Forestas nasce in Nova dopo il merge di oc:9129.** La chiave `filter` ora c'è nel branch di
  oc:9129 e [R3](#r3) la legge, ma finché lo schema di Forestas non la ha il form elenca tutti i percorsi (776 su
  dev: 616 sentieri, 108 itinerari, 52 cammini). Nello stesso schema i file vanno tenuti sotto i 64M a richiesta
  dello shard: con 5 file da 20480 KB un invio oltre 64 MB riceve 413, che [R8](#r8) blocca prima dell'invio e
  [R6](#r6) traduce.

Accettati, restano così:

- **Senza JavaScript non si invia.** Il biglietto di reCAPTCHA lo produce uno script di Google nel
  browser: con JavaScript spento il biglietto manca e il server rifiuta l'invio. Al visitatore lo
  dice una frase («Per inviare la segnalazione serve JavaScript attivo nel browser»). Lo script di
  Google si scarica solo nelle pagine con il form, non nel resto del sito.
- **Il contatore del throttle è in comune con gli enti.** La rotta delle segnalazioni ha
  `throttle:30,1` senza prefisso, e Laravel conta per `sha1(dominio|IP)`: lo stesso contatore di
  `api/v1/entes` e `api/v1/entes/search` di forestas, e tutte le chiamate del sito arrivano dallo
  stesso IP. Nei minuti in cui il sito fa circa 30 chiamate agli enti le segnalazioni ricevono 429;
  il 14/12, nei log di dev e UAT, il picco era di 2 chiamate al minuto. Il blocco finisce al massimo 60
  secondi dopo la prima chiamata del minuto, e i tentativi rifiutati non lo allungano. Rischio noto
  (dev, 14/12): il prefisso sulla rotta, per esempio `throttle:30,1,reports` come in
  `routes/print.php`, si chiede al backend quando capita. Mitigazione: [R6](#r6) mostra l'attesa
  esatta e i dati restano nel form.
- **Chiave segreta e token stanno nel database** (`wp_options`), con le altre impostazioni del
  plugin: li vede chi è amministratore e chi ha un dump del database. Scelta del dev del 14/12, per
  configurare ogni sito dal pannello come shard e App. Mitigazione: i campi non stampano mai il
  valore, e il token non arriva mai al browser né ai log ([R5](#r5)).
- [UX] **Select lunga.** I sentieri sono 616 e molti nomi cominciano allo stesso modo (54 con «Sa»
  su dev); il codice di catasto, in 432 nomi, sta in fondo. Su computer con la tastiera si salta
  digitando le prime lettere; su telefono si apre l'elenco di sistema e si scorre. È la stessa
  select di Drupal (`webform_entity_select`, senza ricerca). Lo screen reader la annuncia senza ARIA
  aggiunta (4.1.2), mentre una combobox fatta a mano dovrebbe riprodurre tutto il pattern ARIA, ed è
  il punto dove i form diventano inaccessibili. Chi arriva dal dettaglio di un sentiero lo trova già
  scelto.
- [UX] **File grandi da telefono.** Fino a 5 file sulla rete mobile possono richiedere minuti:
  [R7](#r7) tiene visibile lo stato, e un errore di rete non perde i dati compilati ([R6](#r6)).
- **Lo schema arriva dalla copia del `config.json` su AWS:** il salvataggio dell'App in Nova riscrive subito il
  file su AWS (`AppObserver::saved` del wm-package), e la pagina successiva del sito lo rinnova. Provato in locale il
  14/12 cambiando un'etichetta, con lo schema letto dallo shard locale invece che da AWS.

## Out of scope

- La chiave `filter` e i limiti di upload nello shard: sono lavoro del backend (oc:9129).
- Le recensioni, l'import delle segnalazioni di Drupal e le notifiche delle segnalazioni.
- La pagina, il menu, il link «Segnala» nel dettaglio e lo stile di Sardegna Sentieri: overview di
  `wp-forestas`.
- I campi `reportable` con `model: ec_poi`: il form di Forestas non li ha. Il plugin li tratta come
  un tipo sconosciuto ([R2](#r2)).

## Moduli toccati

- `includes/reports.php` (nuovo) — lettura dello schema, disponibilità, markup del form, shortcode `wmwp_report_form`,
  precompilazione del percorso.
- `includes/reports-submit.php` (nuovo) — rotte REST di verifica di reCAPTCHA e di invio, lasciapassare, chiamata
  all'API, esiti.
- `includes/reports-settings.php` (nuovo) — chiavi di reCAPTCHA, token, soglia, riga di stato, salto della verifica in
  locale.
- `includes/http.php` — richiesta `POST` multipart allo shard.
- `includes/settings.php` — sezione delle segnalazioni nella pagina WP Package.
- `includes/data-refresh.php` — intervalli da 1 e 5 minuti per «Tracks and points of interest».
- `assets/js/reports.js`, `assets/css/reports.css` (nuovi) — invio dal browser, controllo dei file, errori e stati.
- `index.php` — caricamento dei file nuovi e versione 0.13.0; `uninstall-cleanup.php` — option e transient delle
  segnalazioni tolti alla disinstallazione.
- `languages/` — testi nuovi e traduzione italiana (`.pot`, `.po`, `.mo` e JSON degli script).
- `README.md`, `CHANGELOG.md`, `docs/knowledge/9076-aggiornamento-dei-dati-dello-shard.md`.
- `tests/php/` (`reports-form.php`, `reports-settings.php`, `reports-submit.php`, `reports-fixture.php`,
  `http-post.php`, `data-refresh.php`, `uninstall.php`) e `tests/js/reports.test.js`.
