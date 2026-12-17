# Form dello shard: segnalazioni, recensioni e gli altri

> Lavoro d'origine: oc:9135, reso generico con oc:9179. Artefatti in
> `docs/features/9135-pagina-segnalazioni-su-wordpress-di-sardegna-sentieri-form-di-invio-verso-lapi-del-wm-package/`
> e `docs/features/9179-sito-wordpress-aggiungere-le-recensioni-alla-scheda-del-sentiero/`.
> Come si usa (shortcode, tipi di campo, invio in due passi, impostazioni, `wmwp_form_available()`) è nel
> `README.md`, «Form dello shard»: qui restano i motivi delle scelte e le trappole.

## Scelte e motivi

- **Il form è dello shard, non del sito.** Lo schema arriva con il `config.json` (`APP.report_form`, pubblicato solo
  con `OPTIONS.reports_enabled`): un campo cambiato in Nova arriva sul sito dopo che lo shard ha riscritto il file,
  senza codice. Allo scrum dell'11/12 si è deciso così perché lo stesso schema serva, in
  prospettiva, anche all'app, e perché la logica stia nel plugin e il prossimo sito la trovi pronta.
- **Un codice solo per tutti i form** (oc:9179). Segnalazioni e recensioni sono due voci dello stesso schema, con lo stesso
  invio: nel plugin non c'è il nome di nessuno dei due. Le chiavi del database restano `wmwp_reports_token` e
  `wmwp_reports_status`, perché sui siti erano già salvate.
- **Testi dallo schema.** «Grazie, la tua segnalazione è stata inviata» non va bene per una recensione: pulsante e
  conferma sono chiavi del form (`submit_label`, `success_message`), con un testo neutro quando mancano.
- **Percorso fisso, non preselezionato.** Chi arriva dalla scheda di un percorso parla di quello: con centinaia di voci
  nella select cambiarlo per sbaglio è facile e non si nota. Senza percorso nell'indirizzo, o con uno che l'elenco non
  ha, resta la select.
- **Voto con radio native.** Tastiera e screen reader funzionano da soli; «Remove rating» c'è solo sui voti facoltativi,
  perché una radio scelta non si può togliere. Il valore minimo è 1: nessuna scelta vuol dire nessun voto, mai 0.
- **Un'azione di reCAPTCHA per form** (`form_<id>`): le chiavi sono le stesse per tutti, ma nella console di Google i
  punteggi si leggono divisi, e il biglietto di un form non vale per un altro.
- **L'invio passa dal server di WordPress.** Il token dello shard non deve arrivare al browser, e la documentazione
  dell'API dello shard (citata nell'overview di oc:9135) prevede che il client verifichi il CAPTCHA e poi chiami l'API con
  il suo token.
- **Due passi, verifica e invio.** Il biglietto di reCAPTCHA v3 dura due minuti e vale una volta: si chiede solo al
  clic, si verifica prima di caricare i file, e il lasciapassare di 15 minuti copre un invio lento con file grandi.
- **`reportable` solo per `ec_track`.** WordPress ha la copia delle tracce ma non un elenco dei POI da mettere in una
  select: un altro `model` si salta e si scrive nel log.
- **Limiti predefiniti dei file presi da `config('wm-package.reports')` dello shard**, così un file accettato dal form
  non viene rifiutato dall'API.
- **Pulsante disattivato senza JavaScript**: così né il clic né l'Invio da tastiera mandano il form alla pagina stessa,
  senza biglietto, dopo che l'utente ha scritto tutto.
- **Alla cancellazione del plugin si tolgono chiave segreta e token**, che altrimenti resterebbero in ogni dump del
  database. Chiave del sito e soglia restano, come le altre impostazioni.

## Trappole

- **reCAPTCHA può non rispondere mai.** Il primo script di Google definisce subito `grecaptcha.ready`, che accoda soltanto:
  con il secondo bloccato (rete, estensioni contro i tracciatori) la callback non parte. `forms.js` rinuncia dopo 15
  secondi; senza, il form resterebbe su «Invio in corso…».
- **Un allegato perso dal server ferma l'invio.** Disco pieno, cartella temporanea assente o invio interrotto: l'utente
  legge l'errore, il codice va nel log e il motivo nella riga di stato delle impostazioni. Saltare il file direbbe «Grazie» a chi crede di avere mandato una foto.
- **L'errore di un campo sparisce appena il valore è giusto**, uno nuovo compare solo all'invio: un errore rimasto su una
  casella spuntata si leggeva «dati non validi».
- **Gli id del markup hanno un punto** (`wmwp-form-1-foto.error`): nei nomi dello schema non è ammesso, quindi nessun campo
  può avere l'id di un altro elemento. In un selettore CSS il punto va preceduto da `\`; lo script usa le classi.
- **`required` si legge come lo shard**, con `! empty()`: un `1` o un `"true"` nello schema è un campo obbligatorio.
- **Un solo IP per lo shard, e un solo contatore.** L'API ha `throttle:30,1` per IP senza prefisso: tutte le chiamate
  del sito (form, recensioni ed enti) arrivano dal server di WordPress e si contano insieme, 30 al minuto in tutto. Oltre,
  l'utente vede il messaggio del 429 con i secondi di attesa. Un prefisso sulla rotta si chiede al backend.
- **Oltre 64 MB a richiesta lo shard risponde 413**, mentre i limiti predefiniti arrivano a 100 MB (5 × 20480 KB): lo
  schema del sito va tenuto sotto, con `max_files` o `max_size_kb`.
- **`WMWP_LOCAL_SKIP_RECAPTCHA=1` salta solo la verifica**: gli invii vanno comunque allo shard configurato, che in
  locale può essere quello di dev.
- **Il dominio del biglietto deve essere quello del sito.** Se `hostname` non coincide con il dominio di `home_url()`,
  ogni invio è rifiutato («Non siamo riusciti a verificare l'invio»): il log riporta `success`, punteggio, azione e
  `hostname` visti da Google. È il primo controllo quando il rifiuto compare su dev o UAT.
