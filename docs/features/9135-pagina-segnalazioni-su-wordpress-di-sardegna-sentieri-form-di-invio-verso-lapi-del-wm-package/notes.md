> Ticket: oc:9135
> Overview approvata il 2026-12-14 · impronta `26624bcc8b49c45af8f1de23ac68769aebd9bdb4`

## Modifiche ai requisiti

### 2026-12-14 — `autocomplete` di provenienza e nickname dalle chiavi dello schema
- **Requisito:** [R4](overview.md#r4)
- **Effetto:** modificato
- **Decide:** dev
- **Perché:** il plugin è generico e non può sapere quale campo dello schema è la provenienza o il
  nickname: per l'email l'`autocomplete` viene dal tipo `email`, per gli altri campi dalla chiave
  facoltativa `autocomplete` del campo, che `ReportFormSchema` di oc:9129 non rifiuta. Il form di
  Forestas nasce in Nova quando oc:9129 arriva sullo shard dev, e lì si mettono le due chiavi
  (Follow-up); finché mancano, comune e nickname escono senza `autocomplete`.
- **Scartato:** riconoscere provenienza e nickname dal `name` del campo (`comune`, `nickname`): lega
  il plugin ai nomi di un solo sito. Aggiungere ora le chiavi su dev: lo shard dev non ha ancora
  la colonna `apps.report_form` (oc:9129 non c'è).
- **Testo nuovo:**
  > Il form segue la specifica dei moduli del wireframe oc:8783: etichette visibili con «(facoltativo)» sui campi non obbligatori (3.3.2), `autocomplete="email"` sui campi email e, sugli altri campi, il valore della chiave `autocomplete` del campo nello schema, per provenienza e nickname (1.3.5), `novalidate` con errori scritti accanto al campo e collegati con `aria-describedby` e `aria-invalid` (3.3.1, 3.3.3, 1.3.1), formati, numero e dimensione dei file scritti accanto al campo (3.3.2).

## Divergenze dal piano, task per task

### Task 1: Impostazioni delle segnalazioni nella pagina WP Package

- La riga di stato `wmwp_reports_status` si toglie anche all'eliminazione del plugin (`uninstall-cleanup.php`, con il controllo in `tests/php/uninstall.php`). Il piano non nominava la disinstallazione.

### Task 2: Schema del form e disponibilità

- Nei test il config finto si scrive nell'option della copia con l'indirizzo dell'app, come in `tests/php/app-filters.php`, invece che con il filtro `pre_option_…` del piano. Lo schema finto sta in `tests/php/reports-fixture.php`, condiviso con `reports-submit.php`.

### Task 3: Markup del form e shortcode

- I contenitori degli errori hanno l'id `wmwp-report-<name>-error`, non `<name>-error`, per non scontrarsi con altri id della pagina.
- Il pulsante di invio è `disabled` nel markup e lo abilita lo script: senza JavaScript non parte nessun invio, nemmeno con Invio da tastiera.
- `autocomplete` e `placeholder` vengono dalle chiavi facoltative del campo nello schema (vedi «Decisioni»); un `reportable` diverso da `ec_track` si salta.
- `wp_set_script_translations()` sta nella registrazione dello script (Task 7), non nello shortcode.

### Task 5: Verifica di reCAPTCHA e lasciapassare

- Le risposte delle due rotte hanno anche `status`, oltre a `code`: lo script legge un solo campo.
- Nella riga di stato vanno gli errori di configurazione di reCAPTCHA (Google irraggiungibile: codice 0; chiave segreta mancante o rifiutata: 403), non i rifiuti per punteggio.
- I transient `wmwp_report_ticket_` si tolgono all'eliminazione del plugin.

### Task 6: Invio allo shard

- Un 422 sul totale dei file (chiave `files` senza nome) si attacca al primo campo `file` del form.
- Un file oltre `upload_max_filesize` del PHP di WordPress dà `too_large` senza chiamare lo shard; gli esiti `error` rispondono con HTTP 502.

### Task 7: Script e stile del form

- Durante l'invio il pulsante ha `aria-disabled="true"` e lo script ignora i clic, invece di `disabled`: un pulsante disattivato mentre ha il focus lo perde, e [R6](overview.md#r6) chiede la conferma senza spostare il focus.
- La prova con Chrome (Step 5) si fa nella prova finale del piano di `wp-forestas` (Task 6, Step 4): servono la pagina con lo shortcode e la variabile del compose locale, che arrivano lì. Fatta il 14/12 con lo shard locale: conferma dopo il 201 e form vuoto, errori sui campi e focus, file troppo grande prima dell'invio, 422 dello shard mostrato sul campo («Controlla questo campo.») con l'avviso generale, stato «Invio in corso…» e `aria-disabled` durante l'invio.
- In più: un controllo in `tests/php/reports-form.php` che lo shortcode accoda script, stile e reCAPTCHA (e niente reCAPTCHA in locale).

### Task 9: Traduzioni, documentazione e versione

- `msgattrib --untranslated` stampa ancora sei voci, tutte di prima e uguali nelle due lingue (`WP Package`, `Webmapp`, i due indirizzi, `Shard`, `App ID`).
- Le frasi della riga di stato senza dati sono intere («Last report sent: none yet.», «Last error: none.»), perché in italiano «nessuna» e «nessuno» cambiano con il nome.

## Bug trovati

- **`tests/php/detail-render.php` fallisce già su `develop`** (fuori da questo lavoro): il controllo «ripiego: traccia, motivo del file e dell'API» si aspetta `file AWS: HTTP 404; API: HTTP 500`, mentre `includes/detail-render.php:119-120` dal commit di oc:9128 nomina i due file (`file AWS v1/8990.json: HTTP 404; file AWS tracks/8990.json: HTTP 404; API: HTTP 500`). Non toccato da oc:9135.
- **Dalla review finale del 14/12**, corretti con un test che prima falliva:
  - la regione `role="status"` vuota era `display: none`, e una regione live che compare già piena spesso non viene
    letta: «Invio in corso…» poteva non arrivare allo screen reader ([R7](overview.md#r7), 4.1.3). Ora vuota resta, con margine zero;
  - un `filter` con una tassonomia che il plugin non conosce, o con un termine che nessun percorso ha, svuotava la
    select dei percorsi: ora la select li elenca tutti e lo scrive nel log; le attività scritte come termini con
    `identifier` davano «Array to string conversion»;
  - con un 422 dello shard su un file il messaggio era il generico «Controlla questo campo.»: per un file la
    correzione è nota, e ora la scrive (formato o file danneggiato, 3.3.3);
  - i motivi della riga di stato erano in inglese anche nel pannello italiano, mentre [R9](overview.md#r9) porta
    l'esempio «401: token rifiutato dallo shard»: ora si traducono quando si mostrano, e nel log restano in inglese;
  - chiave segreta di reCAPTCHA e token dello shard restavano in `wp_options` dopo l'eliminazione del plugin: ora si
    cancellano (vedi Decisioni, «Disinstallazione»);
  - gli avvisi dello schema (campo di un tipo che il plugin non disegna, `filter` che non lascia percorsi) finivano
    nel log a ogni visita della pagina: ora una volta al giorno (`wmwp_report_log_once()`).
- **Dalla prova con VoiceOver e Safari del 14/12**, corretti con un test che prima falliva:
  - un campo obbligatorio vuoto era letto «richiesto, dati non validi» già all'apertura della pagina: con
    `novalidate` Safari espone comunque la validazione del browser quando manca `aria-invalid`. Ora ogni campo nasce
    con `aria-invalid="false"` e, tolto l'errore, torna a `"false"` invece di perdere l'attributo (4.1.2, 3.3.1);
  - con il 422 l'avviso «Alcuni campi sono da correggere.» in `role="alert"` copriva la lettura del campo che riceve
    il focus: VoiceOver leggeva solo l'avviso, non quale campo e con quale errore. Ora con errori sui campi niente
    avviso, come nel controllo prima dell'invio; l'avviso resta se nessun campo del form corrisponde ([R6](overview.md#r6),
    3.3.1).

## Decisioni

- **`autocomplete` e `placeholder` dallo schema.** Lo schema di wm-package non ha chiavi per questi due attributi, ma non rifiuta chiavi in più sui campi (`ReportFormSchema` limita solo `url`, `model` e `filter` ai loro tipi). Il plugin legge le chiavi facoltative `autocomplete` (un token HTML, per esempio `address-level2` o `nickname`) e `placeholder` (testo o oggetto per lingua) di ogni campo; il campo `email` ha sempre `autocomplete="email"`. Così [R4](overview.md#r4) si soddisfa senza che il plugin indovini quale campo è la provenienza.
- **`reportable` solo per `ec_track`.** Un campo `reportable` con un altro `model` si salta e si scrive nel log, come un tipo sconosciuto ([R2](overview.md#r2), [R3](overview.md#r3)): WordPress non ha un elenco dei POI da mettere in una select.
- **Limiti predefiniti dei file.** Senza `accept`, `max_files` o `max_size_kb` nello schema valgono gli stessi valori di `config('wm-package.reports')` dello shard: le 9 estensioni, 20480 KB per file, 5 file in tutto. Lo schema può solo restringerli, e il peso di un file non supera `upload_max_filesize` del PHP di WordPress ([R8](overview.md#r8)).
- **Senza JavaScript il pulsante resta disattivato.** Lo abilita lo script, così né il clic né l'Invio da tastiera mandano il form alla pagina stessa; il testo nel `<noscript>` spiega perché.
- **Disinstallazione.** Alla cancellazione del plugin si tolgono la riga di stato (`wmwp_reports_status`) e i due segreti, chiave segreta di reCAPTCHA e token dello shard, che altrimenti resterebbero in ogni dump del database (dalla review finale; Forestas riscrive il token a ogni avvio dal `.env`, mentre la chiave segreta, dal 15/12, si inserisce di nuovo dalla pagina). Chiave del sito e soglia sono impostazioni e restano, come shard, App e intervalli (scelta di oc:9076 in `uninstall-cleanup.php`).
- **Testo durante l'invio.** «Invio in corso… Non chiudere e non aggiornare la pagina.» («Sending your report… Do not
  close or reload the page.») invece di «Invio in corso…»: chiesto dal dev il 14/12 dopo un invio di prova con lo shard
  locale, perché con i file l'invio può durare. [R7](overview.md#r7) resta soddisfatto: lo stato è sempre annunciato. Il
  testo sta in `resultMessage()` con gli altri esiti; test in `tests/js/reports.test.js`, «invio in corso».
- **2026-12-17 — Form generico con oc:9179.** I nomi di queste note sono quelli del 14-15/12. Con oc:9179, nello
  stesso branch, il form è diventato generico: i file `reports*` sono `forms*`, lo shortcode è `[wmwp_form
  id="segnalazione"]`, le rotte sono `wmwp/v1/forms` e `wmwp/v1/forms/verify`, le classi `wmwp-form-*`, i testi di
  pulsante e conferma vengono dallo schema. Il percorso che arriva nell'indirizzo è fisso invece che preselezionato, e
  l'azione di reCAPTCHA è una per form (`form_segnalazione`). Motivi e tabella dei nomi in
  `docs/features/9179-sito-wordpress-aggiungere-le-recensioni-alla-scheda-del-sentiero/` (overview, plan e notes di
  oc:9179). I nomi e i requisiti validi sono quelli di oc:9179; nell'overview di oc:9135 sono aggiornate solo le righe
  «Verifica» e «Moduli toccati», con i file di oggi.

## Follow-up

- Errore della casella obbligatoria: oggi è il messaggio di ogni campo obbligatorio, «Questo campo è obbligatorio.»;
  il wireframe oc:8783 per la privacy chiede «Errore: devi accettare la nostra politica sulla privacy prima di
  inviare …». Posizione, `aria-describedby`, `aria-invalid` e focus sono già quelli della specifica ([R4](overview.md#r4)):
  manca un messaggio proprio per le caselle in `assets/js/reports.js`, con la sua traduzione.

- Nello schema del form di Forestas in Nova, aggiungere `"autocomplete": "address-level2"` al campo del comune e `"autocomplete": "nickname"` al campo del nickname, per [R4](overview.md#r4): quando si crea il form sullo shard dev, dopo il merge di oc:9129 (il 14/12 lo shard dev non ha ancora la colonna `apps.report_form`).

- Sempre nello schema del form di Forestas, quando si crea in Nova dopo il merge di oc:9129: la chiave `filter` sul
  campo dei sentieri, perché finché manca il form elenca tutti i percorsi ([R3](overview.md#r3)), e limiti dei file
  sotto i 64M a richiesta dello shard, perché 5 file da 20480 KB arrivano a 100 MB e oltre 64 MB lo shard risponde 413
  ([R8](overview.md#r8)). I limiti li abbassa il backend (oc:9129).
