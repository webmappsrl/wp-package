> Ticket: oc:9179
> Stato: approvata il 2026-12-17

# Form generico dallo schema dello shard e lettura delle recensioni

Questa overview copre la parte di `wp-package`, che vale per ogni sito. Pagina, scheda del sentiero, testi e
stile di Sardegna Sentieri sono nell'overview con lo stesso nome di `wp-forestas`.

## Cosa cambia

Il form delle segnalazioni diventa un form qualsiasi che arriva dallo shard: in WordPress si scrive solo quale
form mostrare, e campi, obblighi, testi del pulsante e della conferma li decide lo schema. Segnalazioni e
recensioni sono due schemi dello stesso componente. Si aggiungono il campo voto a stelle, il contenuto
collegato fisso quando si arriva dalla sua scheda, e la lettura delle recensioni pubblicate di un percorso:
media, numero ed elenco, che il tema disegna.

## Perché

- Allo scrum del 17/12 il responsabile tecnico ha chiesto che il modello di base non si chiami
  «segnalazioni»: si costruisce un meccanismo di form che si lega a un contenuto qualsiasi, con schemi
  diversi, perché serva anche ai prossimi progetti.
- Nel dialogo del 17/12 il dev ha chiesto la stessa cosa dal lato WordPress: la regola del sentiero fisso deve
  valere per ogni form che viene dallo shard, non solo per le recensioni.
- Il form di oc:9135 non è ancora in `develop`: i nomi si cambiano adesso senza doverne mantenere due.

## Punto di partenza

- **Form.** [includes/reports.php](../../../includes/reports.php) legge `APP.report_form` dal `config.json`
  (`wmwp_report_form()`), disegna i campi (`wmwp_report_field_html()`) e registra lo shortcode
  `[wmwp_report_form id="…"]`. Accetta già qualunque `id` presente nello schema.
- **Invio.** [includes/reports-submit.php](../../../includes/reports-submit.php): rotte
  `wmwp/v1/reports/verify` e `wmwp/v1/reports`, poi `POST api/app/<app>/reports` sullo shard. L'azione di
  reCAPTCHA è fissa (`WMWP_REPORT_ACTION`).
- **Legato alle segnalazioni.** Nomi di funzioni, rotte, filter, classi CSS e oggetto JS; i testi fissi
  «Send report», «Reports are not available at the moment.» e tutti quelli di `resultMessage()` in
  [assets/js/reports.js](../../../assets/js/reports.js).
- **Percorso collegato.** Un campo `reportable` è sempre una select di tutti i percorsi ammessi, precompilata da
  `?<nome del campo>=<id>` e modificabile.
- **Voto.** Nessun tipo adatto: un tipo sconosciuto si salta e si scrive nel log. `readFields()` legge un solo
  controllo per campo, quindi non regge un gruppo di radio.
- **Recensioni.** Il plugin non le legge. Le richieste dalla pagina verso lo shard hanno 3 secondi in tutto per
  host ([includes/live.php](../../../includes/live.php), `WMWP_LIVE_TIMEOUT`).
- **Cosa dà lo shard.** Nel branch di oc:9129 lo schema di un form è controllato solo su `id` e campi
  (`ReportFormSchema`), quindi altre chiavi del form passano. Il tipo `rating` non è fra quelli ammessi: oggi Nova non
  salverebbe uno schema con le stelle. Le recensioni sono
  in lavorazione (oc:9137). Forma della lettura proposta dal backend il 17/12:

  ```json
  {
    "summary": {"count": 14, "ratings": {"overall": {"average": 4.3, "count": 9}}},
    "data": [{
      "created_at": "2026-12-10T09:12:00+01:00",
      "ratings": {"overall": 5, "hazards": null},
      "fields": {"author_name": "Nome di prova", "municipality": "Comune di prova", "text": "Testo di prova"}
    }],
    "meta": {"current_page": 1, "last_page": 2}
  }
  ```

## Requisiti

### Form generico

- <a id="r1"></a>**R1** — Ogni form dello schema dello shard si mostra con `[wmwp_form id="<id del form>"]`. Un form nuovo, fatto con i tipi di campo che il plugin conosce, funziona senza scrivere codice; il suo id ha solo minuscole, cifre, `-` e `_`. Nessun nome pubblico del plugin (shortcode, rotte REST, filter, funzioni per il tema, classi CSS) parla di segnalazioni.
- <a id="r2"></a>**R2** — Le segnalazioni continuano a funzionare come descritto nell'[overview di oc:9135](../9135-pagina-segnalazioni-su-wordpress-di-sardegna-sentieri-form-di-invio-verso-lapi-del-wm-package/overview.md), con i nomi nuovi: campi, invio in due passi, esiti, limiti dei file, impostazioni. Cambiano solo il percorso collegato ([R4](#r4)) e l'origine dei testi ([R5](#r5)). Le chiavi di reCAPTCHA e il token già salvati restano validi: i nomi delle impostazioni nel database non cambiano. L'ultimo errore nella pagina delle impostazioni dice di quale form è.
- <a id="r3"></a>**R3** — Chiavi del `config.json`, indirizzi dell'API e nomi dei campi della risposta che dipendono dal backend stanno in un solo punto del plugin: se il backend li cambia, si corregge lì e in nessun altro file.
- <a id="r4"></a>**R4** — In ogni form con un contenuto collegato: se l'indirizzo della pagina porta l'id di un contenuto ammesso dallo schema, il form ne mostra il nome come testo, non offre modo di cambiarlo e lo invia; senza id, o con un id che non esiste o che lo schema non ammette, il contenuto si sceglie dalla select. Allo shard arriva lo stesso dato nei due casi.
- <a id="r5"></a>**R5** — Testo del pulsante e conferma dopo l'invio li dà lo schema del form, per lingua. Se nella lingua della pagina mancano si usano testi neutri in quella lingua («Invia», «Grazie, il modulo è stato inviato.»), mai quelli di un'altra lingua. Attesa, errori e «non disponibile» sono testi neutri per tutti i form: nessuno nomina le segnalazioni.
- <a id="r6"></a>**R6** — Il tipo `rating` è un voto da 1 al massimo dello schema (5 se manca), con un nome di gruppo e una voce «N stelle» per ogni valore, usabile con il mouse, con il dito e da tastiera (WCAG 1.3.1, 2.1.1, 4.1.2). Un voto facoltativo non dato non viene inviato, mai come 0; uno dato per sbaglio si toglie con il pulsante «Togli il voto», che compare dopo la scelta. L'errore su un voto obbligatorio è del gruppo, non della singola stella, e porta il focus sulla prima (3.3.1). Il server del sito non inoltra un voto fuori da 1–massimo.
- <a id="r7"></a>**R7** — Una sola coppia di chiavi di reCAPTCHA vale per tutti i form del sito. L'azione mandata a Google è diversa per ogni form e si ricava dal suo id (il trattino, che Google non ammette, diventa `_`); il server accetta solo quella del form che si sta inviando.
- <a id="r8"></a>**R8** — Due form nella stessa pagina non hanno id doppi, e ogni etichetta, aiuto ed errore resta collegato al campo del suo form (4.1.2). Ogni campo obbligatorio, e ogni gruppo di stelle una volta sola, è segnato in modo che il tema ci metta il proprio asterisco senza riscrivere l'HTML del plugin.

### Recensioni

- <a id="r9"></a>**R9** — Per un percorso il plugin dà al tema il numero delle recensioni pubblicate, media e numero di ogni voto, e le recensioni dalla più recente, fino a 50. Le etichette dei voti vengono dai campi `rating` dello schema e restano nella copia anche se il form viene spento. Di una recensione si tengono solo nome o nickname, data, voti, testo e lingua: ogni altro campo mandato dallo shard, come email e comune, si toglie prima di salvare la copia, quindi non arriva né al database di WordPress né alla pagina. Il testo è sempre testo semplice: l'HTML scritto in una recensione non viene interpretato. Se nella risposta mancano i campi attesi, il log lo dice.
- <a id="r10"></a>**R10** — La risposta dello shard vale 5 minuti per percorso, poi si rilegge. Se lo shard non risponde si usa l'ultima copia buona; se non c'è nessuna copia il tema riceve «non disponibili», che è diverso da «nessuna recensione». Dopo una lettura fallita nessuna scheda richiama lo shard per un minuto: solo la prima visita aspetta, al massimo i 3 secondi già in uso per le letture dalla pagina.
- <a id="r11"></a>**R11** — I testi del plugin sono in inglese con la traduzione italiana in `languages/`, compresi quelli dello script.

## Rischi

- **I nomi del backend possono cambiare.** Il modello unico dei form è stato deciso il 17/12 e non è ancora in un branch:
  chiave dello schema, indirizzo di invio e di lettura, nomi dei voti. Mitigazione: [R3](#r3), e prove con dati
  finti nella forma proposta.
- **Limite di 30 chiamate al minuto.** In Laravel un `throttle` senza prefisso conta per indirizzo IP, non per rotta
  (`ThrottleRequests::resolveRequestSignature`), e tutte le chiamate del sito partono dallo stesso IP: enti, segnalazioni e
  recensioni userebbero un contatore solo. Con 31 sentieri diversi aperti in un minuto gli invii riceverebbero 429, anche se
  la lettura avesse un limite più alto. La copia di 5 minuti ([R10](#r10)) non basta, perché i sentieri sono diversi. Al
  backend si chiede un contatore con prefisso proprio per l'invio e nessun limite condiviso per la lettura.
- **Una recensione tolta in Nova resta visibile fino a 5 minuti**, e più a lungo se lo shard non risponde, perché vale
  l'ultima copia buona. Lo stesso ritardo vale per una recensione appena accettata.
- **Il tipo voto manca nel backend.** Servono due cose: `rating` fra i tipi ammessi dallo schema, altrimenti Nova non lo
  salva, e il controllo da 1 a massimo nelle regole dell'API, altrimenti passa qualunque testo. Il plugin manda solo valori
  ammessi ([R6](#r6)), ma l'API si può chiamare anche da altri.
- **I nomi dei campi si scelgono in Nova.** Il plugin deve sapere quale campo è il nome, quale il testo e quale il voto
  principale. Se nello schema cambiano, le recensioni escono senza autore o senza testo. Al backend si chiedono nomi fissi
  nella risposta di lettura; il plugin li ha in un punto solo ([R3](#r3)) e scrive nel log se mancano ([R9](#r9)).
- **Testi delle segnalazioni.** Finché lo schema non porta pulsante e conferma, anche le segnalazioni mostrano i testi
  neutri di [R5](#r5).
- [UX] **Quattro gruppi di stelle uno sotto l'altro** sono 20 radio: da tastiera ogni gruppo è una sola fermata del
  Tab e si sceglie con le frecce, come un gruppo di radio nativo. Ogni stella è grande almeno 24 × 24 px (2.5.8).

## Out of scope

- L'aspetto delle recensioni e dell'elenco: li disegna il tema. Il plugin non ha una rotta per caricarne altre.
- Schema, validazione, accettazione e API delle recensioni nello shard (oc:9137), e l'import di quelle di Drupal.
- I form di acquisizione delle app.
- Contenuti collegati diversi dai percorsi: il campo resta quello di oc:9135, `model: ec_track`.

## Moduli toccati

Previsti:

- `includes/reports.php`, `includes/reports-submit.php`, `includes/reports-settings.php` → `includes/forms.php`,
  `includes/forms-submit.php`, `includes/forms-settings.php`.
- `includes/reviews.php` (nuovo) — lettura, copia, dati per il tema.
- `assets/js/reports.js`, `assets/css/reports.css` → `assets/js/forms.js`, `assets/css/forms.css`.
- `includes/settings.php`, `index.php`, `uninstall-cleanup.php`, `languages/`.
- `tests/php/` e `tests/js/`: quelli delle segnalazioni con i nomi nuovi, più quelli di voto, contenuto fisso e recensioni.
- `README.md`, `CHANGELOG.md`, `docs/knowledge/`.
