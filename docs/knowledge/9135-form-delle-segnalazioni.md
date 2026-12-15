# Form delle segnalazioni

> Lavoro d'origine: oc:9135. Artefatti in
> `docs/features/9135-pagina-segnalazioni-su-wordpress-di-sardegna-sentieri-form-di-invio-verso-lapi-del-wm-package/`.
> Come si usa (shortcode, tipi di campo, invio in due passi, impostazioni, `wmwp_reports_available()`) è nel
> `README.md`, «Segnalazioni»: qui restano i motivi delle scelte e le trappole.

## Scelte e motivi

- **Il form è dello shard, non del sito.** Lo schema arriva con il `config.json` (`APP.report_form`, pubblicato solo
  con `OPTIONS.reports_enabled`): un campo cambiato in Nova arriva sul sito dopo che lo shard ha riscritto il file,
  senza codice. Allo scrum dell'11/12 si è deciso così perché lo stesso schema serva, in
  prospettiva, anche all'app, e perché la logica stia nel plugin e il prossimo sito la trovi pronta.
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

- **Un solo IP per lo shard, e un solo contatore.** L'API ha `throttle:30,1` per IP senza prefisso: tutte le chiamate
  del sito (segnalazioni ed enti) arrivano dal server di WordPress e si contano insieme, 30 al minuto in tutto. Oltre,
  l'utente vede il messaggio del 429 con i secondi di attesa. Un prefisso sulla rotta si chiede al backend.
- **Oltre 64 MB a richiesta lo shard risponde 413**, mentre i limiti predefiniti arrivano a 100 MB (5 × 20480 KB): lo
  schema del sito va tenuto sotto, con `max_files` o `max_size_kb`.
- **`WMWP_LOCAL_SKIP_RECAPTCHA=1` salta solo la verifica**: gli invii vanno comunque allo shard configurato, che in
  locale può essere quello di dev.
- **Il dominio del biglietto deve essere quello del sito.** Se `hostname` non coincide con il dominio di `home_url()`,
  ogni invio è rifiutato («Non siamo riusciti a verificare l'invio»): il log riporta `success`, punteggio, azione e
  `hostname` visti da Google. È il primo controllo quando il rifiuto compare su dev o UAT.
