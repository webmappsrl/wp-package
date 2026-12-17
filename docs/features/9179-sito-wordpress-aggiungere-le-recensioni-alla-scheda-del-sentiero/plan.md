# Form generico e recensioni in wp-package — piano di implementazione

> Ticket: oc:9179
> Stato: approvato il 2026-12-17

> **Per chi esegue:** sub-skill richiesta `superpowers:executing-plans` (o `superpowers:subagent-driven-development`), un
> task alla volta. I passi usano le caselle (`- [ ]`).
> **Nessun commit, push o branch durante l'esecuzione:** le righe «Commit» sono il messaggio da usare alla chiusura.

**Obiettivo:** il form delle segnalazioni diventa un form qualsiasi dello schema dello shard, con il voto a stelle e il
percorso fisso, e il plugin dà al tema le recensioni di un percorso.

**Architettura:** i tre file `reports*.php` diventano `forms*.php`. Ciò che dipende dal backend (chiavi del `config.json`,
indirizzi, nomi dei campi) sta in un file nuovo, `includes/shard-forms.php`. La lettura delle recensioni è in
`includes/reviews.php`, sopra `wmwp_live_get()`, con una copia per percorso.

**Tecnologie:** WordPress, PHP 8, JavaScript senza framework, WP-CLI, `node --test`.

**Spec:** [overview.md](overview.md). Il piano del tema è quello con lo stesso nome in `wp-forestas` e usa i nomi decisi qui.

## Vincoli globali

- Identificatori in inglese; commenti in italiano; testi visibili in inglese con la traduzione italiana in `languages/`.
- Repo pubblico: nessun nome, email, token o indirizzo di server nei file e nei test.
- I nomi delle option nel database **non cambiano**: `wmwp_reports_token`, `wmwp_reports_status`,
  `wmwp_recaptcha_site_key`, `wmwp_recaptcha_secret_key`, `wmwp_recaptcha_threshold`.
- Versione del plugin: resta 0.13.0, che non è mai entrata in `develop`; la voce del `CHANGELOG.md` si riscrive.
- Test PHP solo nel container locale, uno alla volta:
  `docker exec wordpress-forestas wp --allow-root eval-file /opt/wp-forestas/wp-package-dev/tests/php/<file>.php` → `PASS`.
  `forms-submit.php` si lancia senza i filtri HTTP dei mu-plugin di prova:
  `docker exec wordpress-forestas wp --allow-root eval 'remove_all_filters("pre_http_request"); require "/opt/wp-forestas/wp-package-dev/tests/php/forms-submit.php";'`
- Test JS: `~/.nvm/versions/node/v22.23.1/bin/node --test tests/js/*.test.js`.

## Da confermare con il backend

Il piano usa questi valori; stanno tutti in `includes/shard-forms.php` (Task 1), quindi una risposta diversa cambia solo
quel file e i dati di prova:

| Cosa | Valore usato |
|---|---|
| Chiavi del `config.json` | `OPTIONS.reports_enabled`, `APP.report_form` (quelle di oc:9129) |
| Invio | `POST /api/app/<app>/reports` (oc:9129) |
| Lettura | `GET /api/app/<app>/reviews?track=<id>&per_page=50`, pubblica |
| Testi del form | `submit_label`, `success_message`, per lingua |
| Recensioni | `ratings.overall` voto principale, `fields.author_name`, `fields.text`, `lang` |

## Review Focus

1. **Recensione con HTML o script nel testo:** il plugin la passa com'è e lo dichiara nel docblock, il tema la mostra come
   testo → test nel Task 6 e nel piano di `wp-forestas`.
2. **Shard che risponde 200 con un JSON incompleto** (senza `summary`, o `ratings` null): nessun avviso PHP, vale come
   risposta non valida e resta l'ultima copia → Task 6.
3. **Indirizzo con un percorso non ammesso** (`?sentiero=999999`, `?sentiero=abc`, `?sentiero[]=1`): compare la select,
   nessun errore → Task 3.
4. **Schema senza testi in inglese:** la pagina inglese ha pulsante e conferma neutri in inglese → Task 2.
5. **Form svuotato dopo l'invio:** le stelle scelte si spengono e «Togli il voto» sparisce → Task 5.

---

### Task 1: Nomi generici e punto unico del backend

Realizza [R1](overview.md#r1), [R2](overview.md#r2), [R3](overview.md#r3), [R7](overview.md#r7).

**File:**
- Create: `includes/shard-forms.php`
- Rename: `includes/reports.php` → `forms.php`, `includes/reports-submit.php` → `forms-submit.php`, `includes/reports-settings.php` → `forms-settings.php`, `assets/js/reports.js` → `forms.js`, `assets/css/reports.css` → `forms.css`, `tests/php/reports-*.php` → `forms-*.php`, `tests/js/reports.test.js` → `forms.test.js`
- Modify: `index.php:38,50,51`, `includes/settings.php:357`, `uninstall-cleanup.php:64`, `tests/php/uninstall.php`, `tests/php/http-post.php`

**Interfacce prodotte:**

| Prima | Dopo |
|---|---|
| `wmwp_report_form( string $form_id ): ?array` | `wmwp_form( string $form_id ): ?array` |
| `wmwp_reports_available()` | `wmwp_form_available( string $form_id ): bool` |
| `wmwp_report_label()` | `wmwp_form_label( $value, string $lang ): string` |
| `wmwp_report_tracks_options()` | `wmwp_form_tracks_options( array $field, string $lang ): array` |
| `wmwp_report_reportable_field()` | `wmwp_form_related_field( array $form ): ?array` |
| `wmwp_report_prefill_url()` | `wmwp_form_prefill_url( string $page_url, string $form_id, int $id ): string` |
| `wmwp_report_form_html()` e il filter | `wmwp_form_html( string $form_id ): string`, filter `wmwp_form_html` |
| altre `wmwp_report_*`, `wmwp_reports_*` | `wmwp_form_*`, `wmwp_forms_*` |
| costanti `WMWP_REPORT_*`, `WMWP_OPTION_REPORTS_TOKEN`, `WMWP_REPORTS_STATUS_OPTION` | `WMWP_FORM_*`, `WMWP_OPTION_FORMS_TOKEN`, `WMWP_FORMS_STATUS_OPTION` (stessi valori) |
| shortcode `[wmwp_report_form id="…"]` | `[wmwp_form id="…"]` |
| rotte `wmwp/v1/reports/verify`, `wmwp/v1/reports` | `wmwp/v1/forms/verify`, `wmwp/v1/forms` |
| classi `wmwp-report`, `wmwp-report-form`, `wmwp-report-<x>` | `wmwp-form`, `wmwp-form-body`, `wmwp-form-<x>` |
| handle `wmwp-reports`, oggetto `wmWpReports` | `wmwp-forms`, `wmWpForms` |
| transient `wmwp_report_ticket_`, `wmwp_report_logged_` | `wmwp_form_ticket_`, `wmwp_form_logged_` |

In `includes/shard-forms.php`: `wmwp_shard_forms(): array` (lista dei form, vuota se spenti o assenti),
`wmwp_shard_form_submit_url( int $app_id ): string`, `wmwp_shard_reviews_url( int $app_id, int $track_id ): string`,
`WMWP_SHARD_FORM_TEXT_KEYS = [ 'submit' => 'submit_label', 'sent' => 'success_message' ]`,
`WMWP_SHARD_REVIEW_KEYS = [ 'main' => 'overall', 'author' => 'author_name', 'text' => 'text', 'lang' => 'lang' ]`.
In `forms-submit.php`: `wmwp_form_action( string $form_id ): string`.

- [x] **Step 1:** rinomina i file di test e i nomi dentro i test, e aggiungi in `forms-submit.php`:
  `wmwp_form_action( 'segnalazione' ) === 'form_segnalazione'`; `wmwp_form_action( 'valutazione-sentiero' ) === 'form_valutazione_sentiero'`;
  una risposta di Google con `action: form_altro` per il form `segnalazione` è rifiutata; in `forms-form.php`
  `data-recaptcha-action="form_segnalazione"` sul form; token salvato in `wmwp_reports_token` → form disponibile.
- [x] **Step 2:** lancia i test: `FAIL` («wmwp_form non esiste»).
- [x] **Step 3:** rinomina codice, classi, handle, rotte e transient secondo la tabella; sposta in `shard-forms.php` la lettura di `OPTIONS` e `APP` e gli indirizzi; `wmwp_recaptcha_check( array $google, string $host, string $form_id ): bool`; il JS legge l'azione da `data-recaptcha-action`.
- [x] **Step 4:** i test PHP del form e `node --test` `PASS`. Controllo: `grep -rniE "report" includes assets/js/forms.js assets/css/forms.css index.php` trova solo i nomi delle option, le chiavi e l'indirizzo in `shard-forms.php`, e i testi che cambia il Task 2.
- [x] **Step 5:** commit `refactor(oc:9135): generic form from the shard schema`.

### Task 2: Testi dal form e stato per form

Realizza [R5](overview.md#r5) e l'ultima frase di [R2](overview.md#r2).

**File:** Modify `includes/forms.php`, `includes/forms-settings.php`, `includes/forms-submit.php`, `assets/js/forms.js`; test `forms-form.php`, `forms-settings.php`, `forms.test.js`.

**Interfacce prodotte:** `wmwp_form_text( array $form, string $key, string $lang ): string` (`submit` o `sent`; testo dello schema solo nella lingua chiesta, altrimenti quello neutro); `wmwp_forms_status_record( int $code, string $reason, string $form_id ): void`; in JS `resultMessage( response, sentText )`.

- [x] **Step 1: test che falliscono:**
  - schema con `submit_label: {it: "Invia la segnalazione", en: "Send report"}` → pulsante nella lingua della pagina;
  - schema con il solo italiano, pagina inglese → «Send» e «Thank you, the form has been sent.», mai il testo italiano (Review Focus 4);
  - senza le due chiavi → «Invia» e «Grazie, il modulo è stato inviato.»;
  - `data-sent-text` sul form; in JS `resultMessage( { status: 'sent' }, 'Grazie!' ).text === 'Grazie!'`;
  - nessun testo del plugin contiene «report» o «segnalazion»: controllo su `languages/wp-package-it_IT.po` per le voci di `forms*.php` e `forms.js`, esclusi i motivi dell'API;
  - dopo un errore del form `recensione` la riga di stato contiene `recensione`.
- [x] **Step 2:** `FAIL`.
- [x] **Step 3:** implementa. Testi neutri: «Send», «Thank you, the form has been sent.», «Sending… Do not close or reload the page.», «Too many submissions right now. Try again in %d seconds.», «We could not verify the submission. Please try again shortly.», «The form could not be sent. Please try again later.», «This form is not available at the moment.», «JavaScript is required to send this form.». La sezione delle impostazioni si chiama «Forms».
- [x] **Step 4:** `PASS`.
- [x] **Step 5:** commit `feat(oc:9135): form texts from the schema`.

### Task 3: Percorso fisso

Realizza [R4](overview.md#r4).

**File:** Modify `includes/forms.php` (ramo `reportable` di `wmwp_form_field_html()`), `assets/js/forms.js`, `assets/css/forms.css`; test `forms-form.php`, `forms.test.js`.

**Interfacce prodotte:** markup del campo fisso: `div.wmwp-form-field--fixed` con `<span class="wmwp-form-fixed-label">`, `<span class="wmwp-form-fixed-value">` e `<input type="hidden" name="data[<campo>]" value="<id>">`.

- [x] **Step 1: test che falliscono:**
  - `?sentiero=<id ammesso>` → nome del percorso come testo, `input hidden` con l'id, nessuna `<select>`;
  - senza parametro, con `999999`, con `abc`, con un array e con l'id di un percorso che il `filter` esclude → la select, senza avvisi PHP (Review Focus 3);
  - nella pagina inglese il nome è quello inglese, l'italiano se manca;
  - un 422 sul campo fisso mostra l'avviso generale e non cerca di dare il focus al campo nascosto.
- [x] **Step 2:** `FAIL`. **Step 3:** implementa; l'id si cerca fra le voci di `wmwp_form_tracks_options()`, quindi «ammesso» vuol dire «presente nella select».
- [x] **Step 4:** `PASS`.
- [x] **Step 5:** commit `feat(oc:9135): fixed related track when the page has its id`.

### Task 4: Id per form e segno di obbligatorio

Realizza [R8](overview.md#r8).

**File:** Modify `includes/forms.php`, `assets/js/forms.js`; test `forms-form.php`.

**Interfacce prodotte:** id `wmwp-form-<form>-<campo>` (errore `…-error`, aiuto `…-help`); dopo il testo dell'etichetta di un campo obbligatorio `<span class="wmwp-form-required" aria-hidden="true"></span>`, vuoto, che il tema riempie dal CSS; filter `wmwp_form_before_submit` (`string $html = '', string $form_id`), stampato prima del pulsante.

- [x] **Step 1: test che falliscono:** due form nella stessa pagina → nessun id ripetuto (conta degli `id="…"`) e ogni `for` trova il suo id; campo obbligatorio → uno `span.wmwp-form-required`, facoltativo → nessuno; il filter compare prima di `p.wmwp-form-actions`.
- [x] **Step 2:** `FAIL`. **Step 3:** implementa. **Step 4:** `PASS`.
- [x] **Step 5:** commit `feat(oc:9135): per-form ids and required marker for the theme`.

### Task 5: Voto a stelle

Realizza [R6](overview.md#r6).

**File:** Modify `includes/forms.php`, `includes/forms-submit.php`, `assets/js/forms.js`, `assets/css/forms.css`; test `forms-form.php`, `forms-submit.php`, `forms.test.js`, `forms-fixture.php` (form `recensione` con quattro voti, sentiero obbligatorio, testo, nome, email, privacy).

**Interfacce prodotte:** `wmwp_form_rating_max( array $field ): int` (5 se manca o non è fra 2 e 10). Markup:
`<fieldset class="wmwp-form-field wmwp-form-field--rating" id="…" role="radiogroup" aria-labelledby="…-legend" aria-invalid="false">`, `legend`, per ogni valore `input[type=radio]` con `label` che contiene `span.wmwp-form-star[aria-hidden]` «★» e `span.screen-reader-text` «1 star» / «N stars», e per i voti facoltativi `button[type=button].wmwp-form-rating-clear[hidden]` «Remove rating», con nome accessibile «Remove rating: <legenda>». Il JS dà `is-on` alle etichette fino al valore scelto.

- [x] **Step 1: test che falliscono:**
  - PHP: cinque radio con valori 1–5 e un solo `name`; `max: 3` → tre; obbligatorio → `aria-required="true"` sul gruppo, un solo segno di obbligatorio e niente «Remove rating»; legenda nella lingua della pagina;
  - invio: voto `4` inoltrato come `data[overall]=4`; `0`, `6`, `4.5` e `abc` non inoltrati; voto mancante → chiave assente;
  - JS: `validateField( { type: 'rating', required: true }, '' ) === 'required'`, facoltativo vuoto → `null`, `'3'` → `null`;
  - JS: con un voto obbligatorio mancante l'errore è sul gruppo (`aria-invalid` sul fieldset) e il focus sul primo radio; dopo lo svuotamento del form nessuna etichetta ha `is-on` e «Remove rating» è nascosto (Review Focus 5).
- [x] **Step 2:** `FAIL`. **Step 3:** implementa; `readFields()` legge il valore da `:checked` e per i voti `control` è il fieldset, `focusTarget` il primo radio. «Remove rating» toglie la scelta, si nasconde e riporta il focus sul primo radio.
- [x] **Step 4:** `PASS`.
- [x] **Step 5:** commit `feat(oc:9179): star rating field`.

### Task 6: Lettura delle recensioni

> ⚠️ Fatto in parte in modo diverso: [notes.md](notes.md#task-6-lettura-delle-recensioni).

Realizza [R9](overview.md#r9) e [R10](overview.md#r10).

**File:**
- Create: `includes/reviews.php`, `tests/php/reviews.php`, `tests/php/reviews-fixture.php`
- Modify: `index.php`, `uninstall-cleanup.php` (option con prefisso `wmwp_reviews_`, transient `wmwp_reviews_down`), `tests/php/uninstall.php`

**Interfacce prodotte:**

```php
/** Recensioni pubblicate di un percorso; null = non disponibili (lo shard non risponde e non c'è copia). */
function wmwp_reviews( int $track_id, string $form_id ): ?array;
// [
//   'count'   => 14,
//   'main'    => 'overall',
//   'ratings' => [ 'overall' => [ 'label' => [ 'it' => …, 'en' => … ], 'average' => 4.3, 'count' => 9 ], … ], // average null se count 0
//   'items'   => [ [ 'date' => '2026-12-10T09:12:00+01:00', 'author' => 'Nome di prova', 'ratings' => [ 'overall' => 5 ], 'text' => '…', 'lang' => 'it' ], … ], // lang null se manca
// ]
```

Costanti `WMWP_REVIEWS_TTL = 300`, `WMWP_REVIEWS_PAUSE = 60`, `WMWP_REVIEWS_LIMIT = 50`. Copia in `wmwp_reviews_<track_id>` (non autoload) con `at`, `url` e `data`; una copia di un altro indirizzo (shard o app cambiati) non vale.

- [x] **Step 1: test che falliscono**, con lo shard finto via `pre_http_request`:
  - risposta valida → i valori sopra, `items` dal più recente; 60 recensioni → 50 in `items` e `count` 60;
  - nella copia salvata non compaiono `municipality`, `email` né i loro valori (controllo sul testo di `get_option`);
  - seconda chiamata entro 5 minuti → nessuna richiesta; dopo → una;
  - timeout con copia scaduta → la copia; senza copia → `null`; dopo un timeout un **altro** percorso non chiama lo shard per 60 secondi;
  - 404 → `null` senza fermare gli altri percorsi; 200 con JSON incompleto → resta la copia, nessun avviso PHP (Review Focus 2);
  - zero recensioni → `count` 0 e `items` vuoto, diverso da `null`;
  - form tolto dallo schema dopo la prima lettura → le etichette restano quelle della copia;
  - manca `fields.text` in tutte le recensioni → una riga nel log;
  - testo con `<script>` restituito com'è (Review Focus 1);
  - in WP-Cron, REST e wp-admin nessuna richiesta, solo la copia.
- [x] **Step 2:** `FAIL`. **Step 3:** implementa sopra `wmwp_live_get()`. **Step 4:** `reviews.php` e `uninstall.php` `PASS`.
- [x] **Step 5:** commit `feat(oc:9179): published reviews of a track`.

### Task 7: Traduzioni e documentazione

Realizza [R11](overview.md#r11).

**File:** `languages/*`, `README.md` (§ Segnalazioni, hook, § Test), `CHANGELOG.md` (0.13.0), `docs/knowledge/9135-form-delle-segnalazioni.md` (nomi nuovi), `docs/knowledge/9179-recensioni-dei-percorsi.md` (nuova), `docs/features/9135-…/notes.md` (percorso fisso, testi e nomi cambiati da oc:9179).

- [x] **Step 1:** rigenera `.pot`, `.po`, `.mo` e JSON come dice il README; cancella il JSON del vecchio `reports.js`. Controllo: nessuna voce di `forms*.php`, `forms.js` e `reviews.php` senza traduzione.
- [x] **Step 2:** aggiorna i documenti. Controllo: `grep -rnE "wmwp_report_|wmwp-report|wmwp/v1/reports|wmwp_report_form" README.md docs/knowledge` non trova niente.
- [x] **Step 3:** tutta la suite: i file PHP del plugin uno alla volta e `node --test`: `PASS`.
- [x] **Step 4:** commit `docs(oc:9179): generic forms and reviews`.
