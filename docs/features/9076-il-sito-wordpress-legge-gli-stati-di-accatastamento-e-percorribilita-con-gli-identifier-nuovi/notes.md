> Ticket: oc:9076
> Overview approvata il 2026-12-01 · impronta `1715384b8c366b453173703b01dee46e237df963`

# Notes — Aggiornamento dei dati dello shard gestito dalla dashboard

## Modifiche ai requisiti

Nessuna, per ora.

## Divergenze dal piano, task per task

### Task 1: Elenco dei dati, intervalli e pianificazione

- Il codice dei Task 2 e 3 (funzioni di aggiornamento, sezione, azione) è nato nello stesso giro del Task 1, in
  `includes/data-refresh.php`; i loro test sono stati scritti dopo e sono passati subito. Il test del Task 1 è fallito
  prima del codice, come previsto.

### Task 2: I quattro dati del plugin

- La firma è `wmwp_detail_index( bool $rebuild = false, bool $skip_wait = false, bool $manual = false )`, non un solo
  `$forced`: il giro pianificato salta l'attesa dei 5 minuti ma conta gli scarti, «Aggiorna ora» salta l'attesa e non
  li conta mai, quindi servono due interruttori.
- Il nome del segno del controllo di un dettaglio sta in una funzione, `wmwp_detail_check_key()`, usata dal codice e
  dai test (`detail-render.php`, `detail-legacy.php`): alla generazione 0 è il nome di sempre, dopo un «Aggiorna ora» ha
  la generazione davanti.
- Dopo un «Aggiorna ora» riuscito della configurazione il plugin lancia l'azione `wmwp_data_config_refreshed`, con cui
  il tema rinnova quello che rinnova con il giro di WP-Cron (Forestas: la mappa route-type → layer della ricerca).
- La durata del JSON del dettaglio (`WMWP_DETAIL_JSON_TTL`, 6 ore) non cambia: con i dettagli al massimo a 15 minuti è
  sempre più lunga dell'intervallo.

## Bug trovati

- **`tests/php/detail-render.php` fallisce anche su `develop`**, prima di questo lavoro, nel WordPress di Forestas: il
  caso «ripiego: traccia, motivo del file e dell'API» si aspetta il messaggio senza il file versionato, ma il tema di
  Forestas chiede `v1/<id>.json` (`wmwp_track_json_version`, oc:8997). Non è di questo lavoro: in Follow-up.

- **Il primo `tests/php/data-refresh.php` svuotava i percorsi della mappa delle aree e i POI per layer del WordPress
  locale**: il caso della configurazione con il `config.json` finto senza overlay fa girare il rinnovo degli overlay, che
  riscrive `wmwp_area_map_paths_v1` e `wmwp_poi_layers`, e il test non li rimetteva. Il test ora salva e rimette anche
  quelle due opzioni; il WordPress locale è stato rimesso a posto riscaricando gli overlay veri.

## Decisioni

### 2026-12-01 — Nel ticket oc:9076, e uscita sul dev
- Il dev ha voluto il pannello in oc:9076 («fallo qui mi serve subito»), con il branch del plugin su `main` a lavoro
  finito e la versione nuova portata nel sito dallo stesso ticket; a lavoro finito si va sul dev, non su UAT per ora
  («Finito tutto andiamo su dev non su uat intanto»).
- **Scartato:** un ticket a parte (proposto); il passaggio della versione del plugin con un ticket piccolo a parte.

### 2026-12-01 — All'eliminazione del plugin restano gli intervalli scelti
- Prima della PR mancavano la voce 0.9.0 del `CHANGELOG.md` e la pulizia delle option nuove: ora l'eliminazione cancella
  data ed esito dell'ultimo indice accettato (`wmwp_data_tracks_at`, `wmwp_data_tracks_result`), che dopo una
  reinstallazione il pannello mostrerebbe senza la copia. Gli intervalli (`wmwp_data_intervals`) restano, come le altre
  impostazioni del plugin; la generazione dei controlli e i transient di blocco e avviso scadono da soli o non danno
  dati vecchi.
- **Scartato:** cancellare anche gli intervalli, che il plugin non fa con nessuna impostazione.

### 2026-12-01 — Accorgimenti della challenge
- Intervalli ammessi per dato (percorsi da 15 minuti, dettagli al massimo 15 minuti), esito vero del pulsante, lista a
  metà mai accettata per un clic, un aggiornamento per dato alla volta, cache lunghe almeno quanto l'intervallo, icone
  nel pannello, aree aggiornate con la configurazione: già nell'overview approvata.

## Follow-up

- `tests/php/detail-render.php`, caso del ripiego della traccia: rendere il test indipendente dalla versione del file
  della traccia che il tema sceglie.
