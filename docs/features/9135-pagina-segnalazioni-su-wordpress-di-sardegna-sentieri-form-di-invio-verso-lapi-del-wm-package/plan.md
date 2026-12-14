# Form delle segnalazioni dallo schema dello shard — piano di implementazione

> Ticket: oc:9135
> Stato: seguito, con le divergenze di 7 task annotate in notes.md

> **Per chi esegue:** sub-skill richiesta `superpowers:subagent-driven-development` (consigliata) o
> `superpowers:executing-plans`, un task alla volta. I passi usano le caselle (`- [ ]`).
> **Nessun commit e nessun branch durante l'esecuzione:** le righe «Commit» sono il messaggio da
> usare alla chiusura, non un comando da lanciare.

**Obiettivo:** uno shortcode che costruisce il form delle segnalazioni dallo schema del `config.json`
e lo invia allo shard dal server WordPress, dopo la verifica di reCAPTCHA v3 in due passi.

**Architettura:** tre file nuovi in `includes/`: impostazioni (`reports-settings.php`), schema e
markup del form (`reports.php`), rotte REST di verifica e di invio (`reports-submit.php`). Uno
script senza dipendenze (`assets/js/reports.js`) controlla i campi, chiede il biglietto, fa i due
passi e mostra gli esiti; la logica pura sta in funzioni esportate per `node --test`. La chiamata
allo shard passa da una funzione nuova di `includes/http.php`.

**Tecnologie:** WordPress (REST API, Settings API, transient, `wp_remote_post`), PHP 8, JS vanilla,
reCAPTCHA v3, `node:test`.

**Spec:** [overview.md](overview.md), approvata il 2026-12-14 dopo la challenge.

## Vincoli globali

- Identificatori in inglese; prosa e commenti in italiano.
- Testi del plugin in inglese con `__( …, 'wp-package' )`, traduzione italiana in `languages/` ([R11](overview.md#r11)).
- Rotte nel namespace `wmwp/v1`, come `wmwp/v1/pois`.
- Token dello shard e chiave segreta di reCAPTCHA mai nel markup, nelle risposte REST, nel JS o nei log ([R5](overview.md#r5)).
- Test PHP solo nel container locale (`WMWP_LOCAL_TESTS=1`), uno alla volta:
  `docker exec wordpress-forestas wp --allow-root --path=/var/www/html eval-file wp-content/plugins/wp-package/tests/php/<file>.php`.
  Stampano `PASS` o `FAIL: …`.
- Test JS: `node --test tests/js/reports.test.js` dalla cartella del plugin.
- Lo shard non si chiama mai davvero nei test: `pre_http_request` finto, come in `tests/php/http-json.php`.
- Valori fissati dalla spec: biglietto reCAPTCHA 2 minuti, lasciapassare 900 secondi, soglia predefinita
  `0.5`, testi fino a 255 caratteri e `textarea` fino a 10000, intervalli delle tracce
  `[ 60, 300, 900, 1800, 3600, 7200, 21600, 43200, 86400 ]` con predefinito 3600.

## Cosa può andare storto (Review Focus)

1. **Visitatore senza JavaScript:** vede il form e la frase «JavaScript is required to send a report.»,
   e il pulsante non manda niente al server → test nel Task 3.
2. **Schema assente o rovinato** (`APP.report_form` mancante, form senza `fields`, campo senza `name`):
   testo «non disponibili» o campo saltato, nessun avviso PHP → test nel Task 2 e nel Task 3.
3. **File oltre i limiti o totale oltre `post_max_size`:** fermati nel browser; se arrivano comunque,
   la rotta risponde con il codice dei file troppo grandi, non con l'errore di reCAPTCHA → test nel Task 6 e nel Task 7.
4. **Id da precompilare che non è nella select** (filtrato o inesistente): select vuota, nessun errore → test nel Task 3.
5. **Shard irraggiungibile o in timeout:** testo generico, riga di stato aggiornata, dati nel form → test nel Task 6.

---

### Task 1: Impostazioni delle segnalazioni nella pagina WP Package

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-1-impostazioni-delle-segnalazioni-nella-pagina-wp-package)

Realizza [R9](overview.md#r9).

**File:**
- Create: `includes/reports-settings.php`
- Modify: `includes/settings.php` (in `wmwp_render_settings_page()`, prima di `wmwp_data_settings_html()`), `index.php` (require)
- Test: `tests/php/reports-settings.php`

**Interfacce:**
- Produce: costanti `WMWP_OPTION_RECAPTCHA_SITE_KEY = 'wmwp_recaptcha_site_key'`,
  `WMWP_OPTION_RECAPTCHA_SECRET = 'wmwp_recaptcha_secret_key'`, `WMWP_OPTION_REPORTS_TOKEN = 'wmwp_reports_token'`,
  `WMWP_OPTION_RECAPTCHA_THRESHOLD = 'wmwp_recaptcha_threshold'`, `WMWP_REPORTS_STATUS_OPTION = 'wmwp_reports_status'`,
  `WMWP_RECAPTCHA_DEFAULT_THRESHOLD = 0.5`.
- Produce: `wmwp_reports_settings_html(): string`, `wmwp_reports_keep_secret( string $option ): callable`
  (sanitize: valore vuoto → valore salvato), `wmwp_recaptcha_threshold(): float` (fra 0 e 1, predefinito 0.5),
  `wmwp_reports_local_skip(): bool` (vero con `getenv( 'WMWP_LOCAL_SKIP_RECAPTCHA' ) === '1'`),
  `wmwp_reports_configured(): bool` (token presente, e chiavi presenti oppure `wmwp_reports_local_skip()`),
  `wmwp_reports_status_record( int $code, string $reason ): void` (201 → `last_success_at`; altro → `last_error`
  con `code`, `at`, `reason`), `wmwp_reports_status(): array`.

- [ ] **Step 1: test che falliscono** in `tests/php/reports-settings.php`:
  - `wmwp_reports_keep_secret( WMWP_OPTION_REPORTS_TOKEN )( '' )` restituisce il token salvato prima; con `'nuovo'` restituisce `'nuovo'`.
  - `wmwp_recaptcha_threshold()` vale `0.5` senza option, `0.3` con `'0.3'`, `0.5` con `'abc'` o `'1.7'`.
  - `wmwp_reports_configured()` falso senza token; falso con token e senza chiavi; vero con token e chiavi; vero con token, senza chiavi e `putenv( 'WMWP_LOCAL_SKIP_RECAPTCHA=1' )`.
  - `wmwp_reports_status_record( 401, 'token rejected by the shard' )` poi `wmwp_reports_status()['last_error']['code'] === 401`; poi `( 201, '' )` riempie `last_success_at` e lascia `last_error`.
  - `wmwp_reports_settings_html()` contiene `type="password"` due volte, non contiene il valore del token né della chiave segreta, contiene `0.5` e la frase «By default, you can use a threshold of 0.5», contiene le date di stato.
- [ ] **Step 2:** lancia il test: `FAIL` per funzioni non definite.
- [ ] **Step 3:** implementa in `includes/reports-settings.php`: `register_setting( 'wmwp_settings', … )` per le quattro option in un `admin_init` (come `data-refresh.php`), i due campi segreti con `wmwp_reports_keep_secret()`, il markup con le classi della pagina (`form-table`, `description`) e la riga di stato sotto i campi («Last report sent: …», «Last error: 401 at … — …», «none yet»). La nota della soglia cita Google con il link a `https://developers.google.com/recaptcha/docs/v3`.
- [ ] **Step 4:** test `PASS`.
- [ ] **Step 5:** commit `feat(oc:9135): report settings in the WP Package page`.

### Task 2: Schema del form e disponibilità

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-2-schema-del-form-e-disponibilità)

Realizza [R1](overview.md#r1).

**File:**
- Create: `includes/reports.php`
- Modify: `index.php` (require, dopo `app-config.php` e `tracks-copy.php`)
- Test: `tests/php/reports-form.php` (prima parte)

**Interfacce:**
- Consuma: `wmwp_app_config(): ?array` (`includes/app-config.php:43`), `wmwp_reports_configured()` (Task 1).
- Produce: `wmwp_report_form( string $form_id ): ?array` (il form con quell'`id` da `APP.report_form`, null se
  `OPTIONS.reports_enabled` non è vero o il form manca), `wmwp_reports_available( string $form_id ): bool`
  (form presente e `wmwp_reports_configured()`), `wmwp_report_label( $value, string $lang ): string`
  (lingua chiesta → `it` → prima disponibile; una stringa si usa com'è).

- [ ] **Step 1: test che falliscono** con il config finto sul filtro `pre_option_wmwp_app_config_v2`:
  - `reports_enabled: false` con un form → `wmwp_report_form( 'segnalazione' ) === null`.
  - `reports_enabled: true` senza `APP.report_form` → null; con il form → l'array con `fields`.
  - `wmwp_reports_available( 'segnalazione' )` falso senza token, vero con token e chiavi.
  - `wmwp_report_label( [ 'it' => 'Sentiero' ], 'en' ) === 'Sentiero'`; `( [ 'fr' => 'Sentier' ], 'en' ) === 'Sentier'`; `( 'Testo', 'en' ) === 'Testo'`; `( null, 'it' ) === ''`.
  - Form senza `fields` o con `fields` non lista → null, nessun avviso PHP (Review Focus 2).
- [ ] **Step 2:** `FAIL`.
- [ ] **Step 3:** implementa le tre funzioni.
- [ ] **Step 4:** `PASS`.
- [ ] **Step 5:** commit `feat(oc:9135): read the report form from the app config`.

### Task 3: Markup del form e shortcode

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-3-markup-del-form-e-shortcode)

Realizza [R1](overview.md#r1), [R2](overview.md#r2), [R3](overview.md#r3), [R4](overview.md#r4) e la parte di markup di [R8](overview.md#r8).

**File:**
- Modify: `includes/reports.php`
- Test: `tests/php/reports-form.php` (seconda parte)

**Interfacce:**
- Consuma: `wmwp_report_form()`, `wmwp_reports_available()`, `wmwp_report_label()` (Task 2), `wmwp_tracks_copy(): ?array`
  (`includes/tracks-copy.php:254`; voci con `id`, `name` per lingua, `terms[<taxonomy>][]['identifier']`),
  `wmwp_current_lang(): string` (`includes/search.php:207`).
- Produce: shortcode `wmwp_report_form` (attributo `id`, il `form_id`), `wmwp_report_form_html( string $form_id ): string`,
  `wmwp_report_tracks_options( array $field, string $lang ): list<array{value:int,label:string}>`,
  `wmwp_report_prefill_url( string $page_url, string $form_id, int $id ): string` (aggiunge `?<name del campo reportable>=<id>`;
  `$page_url` invariato se il form non ha un campo `reportable`), filtro `wmwp_report_form_html` sul markup finale.

- [ ] **Step 1: test che falliscono:**
  - Form non disponibile → il markup contiene `wmwp-report-unavailable` e «Reports are not available at the moment.», e niente `<form`.
  - Un controllo per tipo: `text` con `maxlength="255"`, `textarea` con `maxlength="10000"`, `email` con `type="email"` e `autocomplete="email"`, `select` con le voci di `values` (`value` e `label`), `checkbox` con il link di `url` nella lingua, `file` con `multiple` (se `max_files` > 1), `accept=".jpg,.png,…"` e la riga dei limiti collegata con `aria-describedby`.
  - Campo non obbligatorio → etichetta con «(optional)»; obbligatorio → `required` e `aria-required="true"`.
  - Tipo sconosciuto (`"type": "rating"`) → saltato; `error_log` ne scrive il nome; nessun avviso PHP.
  - `reportable` con `model: ec_track` e `filter: { taxonomy: route-type, terms: [ route-type-trail ] }` → solo le tracce con quel termine; senza `filter` tutte; ordine per nome mostrato (`en` nella pagina inglese, `it` se manca).
  - `$_GET[<name>] = '376'` → `<option value="376" selected>`; `'99999'` o `'abc'` → nessuna voce scelta (Review Focus 4).
  - `wmwp_report_prefill_url( 'https://site/segnalazioni/', 'segnalazione', 376 ) === 'https://site/segnalazioni/?sentiero=376'` con il campo `reportable` chiamato `sentiero`.
  - Il markup ha `novalidate`, un `<noscript>` con «JavaScript is required to send a report.» e il pulsante `type="submit"` dentro il form (Review Focus 1).
  - Il markup non contiene il token né la chiave segreta; contiene la chiave del sito in `data-site-key`.
- [ ] **Step 2:** `FAIL`.
- [ ] **Step 3:** implementa il markup: ogni campo in un `<div class="wmwp-report-field">` con etichetta visibile, contenitore dell'errore (`id="<name>-error"`, vuoto) e, per i file, la riga dei limiti. Il `<form>` porta `data-form-id`, `data-site-key`, `data-max-post` (`wp_convert_hr_to_bytes( ini_get( 'post_max_size' ) )`) e gli indirizzi delle due rotte del Task 5 e del Task 6. Lo shortcode accoda `wmwp-reports` (Task 7), lo script di Google `https://www.google.com/recaptcha/api.js?render=<site key>` (non con `wmwp_reports_local_skip()`) e `wp_set_script_translations( 'wmwp-reports', 'wp-package', WMWP_PATH . 'languages' )`.
- [ ] **Step 4:** `PASS`.
- [ ] **Step 5:** commit `feat(oc:9135): report form shortcode built from the schema`.

### Task 4: POST multipart allo shard

Prepara [R5](overview.md#r5).

**File:**
- Modify: `includes/http.php`
- Test: `tests/php/http-post.php`

**Interfacce:**
- Produce: `wmwp_http_post_multipart( string $url, array $fields, array $files, string $bearer, int $timeout ): array{code:int, data:array|null, headers:array<string,string>, error:string}`;
  `$fields` è `name => scalar`, `$files` è `name => list<array{path:string, name:string, type:string}>` e diventa `files[<name>][]`.

- [ ] **Step 1: test che falliscono** con `pre_http_request` che salva gli argomenti:
  - Il corpo contiene `name="form_id"`, `name="data[email]"`, `name="files[foto][]"; filename="a.jpg"` e il contenuto del file; l'intestazione `Content-Type` è `multipart/form-data; boundary=…` e `Authorization` è `Bearer tok`.
  - Risposta 201 `{"id":5}` → `code 201`, `data['id'] === 5`; 422 con JSON → `data` con `errors`; 429 con `Retry-After: 40` → `headers['retry-after'] === '40'`.
  - `WP_Error` → `code 0` ed `error` non vuoto.
- [ ] **Step 2:** `FAIL`.
- [ ] **Step 3:** implementa con `wp_remote_post()` e corpo multipart costruito a mano (boundary con `wp_generate_password( 24, false )`); `data` decodificato per ogni codice, non solo 200.
- [ ] **Step 4:** `PASS`.
- [ ] **Step 5:** commit `feat(oc:9135): multipart POST to the shard`.

### Task 5: Verifica di reCAPTCHA e lasciapassare

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-5-verifica-di-recaptcha-e-lasciapassare)

Realizza la prima metà di [R5](overview.md#r5) e l'eccezione locale di [R9](overview.md#r9).

**File:**
- Create: `includes/reports-submit.php`
- Modify: `index.php` (require)
- Test: `tests/php/reports-submit.php` (prima parte)

**Interfacce:**
- Consuma: `wmwp_recaptcha_threshold()`, `wmwp_reports_local_skip()` (Task 1), `wmwp_reports_available()` (Task 2).
- Produce: rotta `POST wmwp/v1/reports/verify` (parametri `form_id`, `token`) → `200 {ticket}` oppure
  `403 {code: "wmwp_report_captcha"}`; costanti `WMWP_REPORT_ACTION = 'report'`, `WMWP_REPORT_TICKET_TTL = 900`;
  `wmwp_recaptcha_check( array $google, string $host ): bool`;
  `wmwp_report_ticket_issue( string $form_id ): string`, `wmwp_report_ticket_take( string $ticket, string $form_id ): bool`
  (vero una volta sola: cancella il transient `wmwp_report_ticket_<sha1>`).

- [ ] **Step 1: test che falliscono:**
  - `wmwp_recaptcha_check()` vero con `success: true, score: 0.9, action: report, hostname: <host>`; falso con score `0.3` (soglia 0.5), con action `login`, con un altro hostname, con `success: false`.
  - Con Google finto (`pre_http_request` su `https://www.google.com/recaptcha/api/siteverify`) che risponde valido → 200 con `ticket` di 32 caratteri; con score `0.2` → 403 `wmwp_report_captcha`, e `error_log` scrive score e action senza l'IP.
  - `wmwp_report_ticket_take( $t, 'segnalazione' )` vero la prima volta, falso la seconda; falso con un altro `form_id`.
  - Con `WMWP_LOCAL_SKIP_RECAPTCHA=1` la rotta dà il `ticket` senza chiamare Google.
  - Form non disponibile → 404 `wmwp_report_unavailable`.
- [ ] **Step 2:** `FAIL`.
- [ ] **Step 3:** implementa la rotta (`permission_callback` `__return_true`); `siteverify` con `wp_remote_post` (`secret`, `response`), timeout 10.
- [ ] **Step 4:** `PASS`.
- [ ] **Step 5:** commit `feat(oc:9135): reCAPTCHA check and one-time ticket`.

### Task 6: Invio allo shard

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-6-invio-allo-shard)

Realizza la seconda metà di [R5](overview.md#r5), il lato server di [R6](overview.md#r6) e di [R8](overview.md#r8), e la riga di stato di [R9](overview.md#r9).

**File:**
- Modify: `includes/reports-submit.php`
- Test: `tests/php/reports-submit.php` (seconda parte)

**Interfacce:**
- Consuma: `wmwp_report_ticket_take()` (Task 5), `wmwp_http_post_multipart()` (Task 4), `wmwp_reports_status_record()` (Task 1),
  `wmwp_server_url()` e `wmwp_configured_api_urls()` (`includes/settings.php`).
- Produce: rotta `POST wmwp/v1/reports` (multipart: `form_id`, `ticket`, `data[…]`, `files[…][]`) che risponde con
  `{status, errors?, retry_after?}`: `status` è `sent` (201), `invalid` (422, `errors` con chiave = `name` del campo),
  `too_large` (413 dello shard, o richiesta oltre `post_max_size`), `captcha` (lasciapassare mancante o già usato),
  `busy` (429, `retry_after` in secondi da `Retry-After`, 60 se manca), `error` (ogni altro caso).
  `wmwp_report_shard_url( int $app_id ): string` → `<origin del server>/api/app/<app>/reports`.

- [ ] **Step 1: test che falliscono** con lo shard finto:
  - 201 → `status: sent`; `wmwp_reports_status()['last_success_at']` aggiornato; il lasciapassare non vale più.
  - 422 con `errors: { "data.messaggio": ["…"] }` → `status: invalid`, `errors: { "messaggio": true }` (la chiave dell'API diventa il `name`; il testo dell'API non passa).
  - 422 con `errors: { "data.campo_nuovo": … }` (campo che il form non ha) → `status: error` e `wmwp_app_config_sync()` chiamata (Review Focus del rischio sullo schema).
  - 429 con `Retry-After: 37` → `status: busy`, `retry_after: 37`; 413 → `too_large`; 401 → `error` e `last_error.code === 401` con «token rejected by the shard».
  - Timeout (`WP_Error`) → `status: error`, `last_error.code === 0` (Review Focus 5).
  - Richiesta senza corpo e con `CONTENT_LENGTH` sopra `post_max_size` → `too_large`, non `captcha` (Review Focus 3).
  - Senza lasciapassare o con uno già usato → `captcha`, lo shard non viene chiamato.
  - L'intestazione `Authorization` inviata contiene il token; la risposta REST e il log no.
- [ ] **Step 2:** `FAIL`.
- [ ] **Step 3:** implementa: prima il controllo di `CONTENT_LENGTH`, poi il lasciapassare, poi l'inoltro di `form_id`, `data` e dei file di `$_FILES` (`tmp_name`, `name`, `type`); timeout 60. Un motivo breve per ogni codice nella riga di stato.
- [ ] **Step 4:** `PASS`.
- [ ] **Step 5:** commit `feat(oc:9135): send reports to the shard`.

### Task 7: Script e stile del form

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-7-script-e-stile-del-form)

Realizza [R6](overview.md#r6), [R7](overview.md#r7), [R8](overview.md#r8) e il comportamento di [R4](overview.md#r4) nel browser.

**File:**
- Create: `assets/js/reports.js`, `assets/css/reports.css`
- Modify: `includes/reports.php` (`wp_register_script( 'wmwp-reports', … )` con `wmwp_asset_version()`, dipendenza `wp-i18n`; `wp_register_style( 'wmwp-reports', … )`)
- Test: `tests/js/reports.test.js`

**Interfacce:**
- Consuma: il markup del Task 3 (`data-*`, `id="<name>-error"`), le risposte del Task 5 e del Task 6.
- Produce (esportate con `module.exports` quando c'è `module`, come `track-api.js`):
  `validateField(field, value): string|null` (codice dell'errore: `required`, `email`, `too_long`),
  `validateFiles(files, limits, maxPost): string|null` (`too_many`, `too_big`, `type`, `total`),
  `errorMessage(code, field): string` (testi tradotti con `wp.i18n.__`),
  `resultMessage(response): {kind:'status'|'alert', text:string, retryAfter?:number}`.

- [ ] **Step 1: test che falliscono** in `tests/js/reports.test.js`:
  - `validateField({type:'text', required:true}, '')` → `required`; 256 caratteri in `text` → `too_long`; 10000 in `textarea` → null; `'a@b'` in `email` → `email`.
  - `validateFiles` con 6 file e `max_files: 5` → `too_many`; un file da 10241 KB e `max_size_kb: 10240` → `too_big`; `x.exe` con `accept: ['jpg']` → `type`; totale sopra `maxPost` → `total` (Review Focus 3).
  - `resultMessage({status:'sent'})` → `kind: 'status'`, «Thank you, your report has been sent.»; `{status:'busy', retry_after:37}` → testo con `37` e `retryAfter: 37`; `{status:'captcha'}` → «We could not verify your report. Please try again shortly.»; `{status:'too_large'}` → testo dei file troppo grandi; `{status:'error'}` → testo generico.
- [ ] **Step 2:** `node --test tests/js/reports.test.js`: FAIL.
- [ ] **Step 3:** implementa il flusso: all'invio controlli locali (errori accanto ai campi con `aria-invalid="true"` e `aria-describedby`, focus al primo campo sbagliato); pulsante disattivato e «Sending…» annunciato in una regione `aria-live="polite"`; `grecaptcha.execute(siteKey, {action:'report'})` solo al clic; `POST` alla rotta del Task 5, poi `FormData` alla rotta del Task 6 con il `ticket`. Con `sent` conferma in `role="status"` senza spostare il focus e form vuoto; con `busy` pulsante riattivato dopo `retryAfter` secondi; negli altri errori i dati restano. Lo stile di base usa solo classi `wmwp-report-*`: aspetto e colori li dà il tema.
- [ ] **Step 4:** `node --test tests/js/reports.test.js`: PASS; poi `node --test tests/js/*.test.js` tutti verdi.
- [ ] **Step 5:** prova nel sito locale con Chrome (Claude): invio con e senza sentiero, errore di un campo, file troppo grande, conferma; con lo shard locale e `WMWP_LOCAL_SKIP_RECAPTCHA=1`.
- [ ] **Step 6:** commit `feat(oc:9135): report form script and base style`.

### Task 8: Tracce anche a 1 e 5 minuti

Realizza [R10](overview.md#r10).

**File:**
- Modify: `includes/data-refresh.php:49-51` (intervalli e commento), `tests/php/data-refresh.php:75` e seguenti

**Interfacce:** nessuna nuova.

- [ ] **Step 1:** in `tests/php/data-refresh.php` l'atteso di `$sources['tracks']['intervals']` diventa `[ 60, 300, 900, 1800, 3600, 7200, 21600, 43200, 86400 ]`, e il predefinito resta `3600`. I controlli sul tema finto (`900` a righe 83-104) restano come sono.
- [ ] **Step 2:** `FAIL` sul nuovo elenco.
- [ ] **Step 3:** `intervals` della voce `tracks` come sopra; tolto il commento «Non meno di 15 minuti…».
- [ ] **Step 4:** `PASS`.
- [ ] **Step 5:** commit `feat(oc:9135): tracks refresh from 1 minute`.

### Task 9: Traduzioni, documentazione e versione

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-9-traduzioni-documentazione-e-versione)

Realizza [R11](overview.md#r11) e chiude «Moduli toccati».

**File:**
- Modify: `languages/wp-package.pot`, `languages/wp-package-it_IT.po`, `.mo`, `.json`; `README.md` (sezione «Segnalazioni» e righe 34 e 78 sui 15 minuti); `docs/knowledge/9076-aggiornamento-dei-dati-dello-shard.md` (riga 28); `CHANGELOG.md`; `index.php` (`WMWP_VERSION` `0.13.0`)

- [ ] **Step 1:** `wp i18n make-pot . languages/wp-package.pot --domain=wp-package --exclude=tests,map,assets/dist`, poi il `.po` italiano (es. «Thank you, your report has been sent.» → «Grazie, la tua segnalazione è stata inviata.», «(optional)» → «(facoltativo)», «We could not verify your report. Please try again shortly.» → «Non siamo riusciti a verificare l'invio. Riprova fra poco.»), `wp i18n make-mo languages`, `wp i18n make-json languages --no-purge`.
- [ ] **Step 2:** `msgattrib --untranslated languages/wp-package-it_IT.po` non stampa nulla.
- [ ] **Step 3:** README: shortcode e attributo, `wmwp_reports_available()`, `wmwp_report_prefill_url()`, impostazioni, rotte, variabile `WMWP_LOCAL_SKIP_RECAPTCHA`, riga di stato; tracce da 1 minuto in README e knowledge 9076.
- [ ] **Step 4:** tutti i test PHP del Task 1-8 e `node --test tests/js/*.test.js` di nuovo verdi.
- [ ] **Step 5:** commit `feat(oc:9135): translations, docs and version 0.13.0`.
