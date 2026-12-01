> Ticket: oc:9076
> Stato: chiusa il 2026-12-01 · approvata il 2026-12-01 (dopo la challenge)

# Aggiornamento dei dati dello shard gestito dalla dashboard

Overview del plugin `wp-package`. La parte del tema di Forestas (gli enti nello stesso pannello) sta in
`wp-forestas/docs/features/<stesso slug>/`, insieme al resto di oc:9076.

## Cosa cambia

In **Impostazioni › WP Package** compare una sezione «Aggiornamento dei dati dello shard»: per ogni dato che il sito
copia dallo shard si vede quando è stato aggiornato l'ultima volta, si sceglie ogni quanto si aggiorna e c'è un
pulsante «Aggiorna ora». Un tema aggiunge i suoi dati allo stesso elenco.

## Perché

Il dev, 01/12: «per i dettagli ricerca ed elenchi e tutto quello che serve dei dati dallo shard su wordpress voglio che
questo sia unificato e gestibile anche dalla dashboard del plugin con possibilità di impostare sia ogni quanto questi si
aggiornano sia un tasto che li aggiorna subito se serve». Oggi i tempi sono scritti nel codice, ognuno nel suo file, e per
aggiornare subito serve WP-CLI (in locale WP-Cron non parte).

## Punto di partenza

- `includes/detail-index.php`: l'evento `wmwp_detail_refresh_index` (ogni ora, `wp_schedule_event( …, 'hourly', … )` su
  `init`) rifà indice dei dettagli, copia delle tracce, copia dei POI e conteggi (`wmwp_detail_index( true )`); l'ultima
  ricostruzione è in `wmwp_detail_index_rebuilt_at`.
- `includes/app-config.php`: l'evento `wmwp_app_config_refresh` (ogni ora) scarica `config.json`, overlay e aree
  (`wmwp_app_config_refresh()`); la data dell'ultima copia è in `fetched_at` della copia.
- `includes/detail-render.php`: il JSON di un dettaglio si ricontrolla dopo `wmwp_detail_cache_ttl` (60 s).
- `includes/settings.php`: la pagina `options-general.php?page=wp-package` con shard, app, webapp e basi dei dettagli.

## Requisiti

- <a id="r1"></a>**R1** — La pagina delle impostazioni del plugin ha una sezione «Aggiornamento dei dati dello shard» con
  una riga per dato: nome e cosa riguarda, data e ora dell'ultima copia buona, prossimo giro, «ogni quanto» da scegliere
  in un elenco, pulsante «Aggiorna ora». Una riga spiega che il pulsante copia sul sito quello che lo shard ha già
  pubblicato: una modifica appena salvata in Nova può non esserci ancora.
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `dettagli: solo i tre intervalli ammessi`
  - Verifica: a mano — agente, 2026-12-01: sezione nella dashboard locale a 1280 e 375px, sei righe con ultima copia buona e prossimo giro
- <a id="r2"></a>**R2** — I dati del plugin, con i tempi di oggi come predefiniti e gli intervalli ammessi:
  «Percorsi e punti di interesse» (elenchi, ricerca, indirizzi dei dettagli, conteggi della home; 1 ora; da 15 minuti a
  24 ore), «Configurazione dell'app» (filtri, layer, mappa e aree; 1 ora; da 5 minuti a 24 ore), «Pagine di dettaglio»
  (ogni quanto si ricontrolla il dettaglio di una traccia o di un POI; 1 minuto; da 1 a 15 minuti), «Icone» (1 giorno;
  da 1 a 24 ore).
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `intervalli ammessi di percorsi e dettagli`
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `eventi dei dati del plugin`
- <a id="r3"></a>**R3** — «Ogni quanto» cambia davvero il giro: salvato il valore, l'evento WP-Cron di quel dato gira con
  il nuovo intervallo, e le cache del sito durano almeno quanto serve perché nessun visitatore paghi una ricostruzione
  prima del giro successivo. Per i dati letti a ogni visita (dettagli, icone) l'intervallo è la durata della cache.
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `secondo giro: nessuna modifica`
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `indice in cache per due giri da 24 ore`
- <a id="r4"></a>**R4** — «Aggiorna ora» aggiorna subito quel dato, senza aspettare WP-Cron, e la pagina dice com'è
  andata: riuscito (i dati nuovi sono stati accettati), già in corso, o errore con il motivo; la copia di prima resta
  se l'aggiornamento non riesce. Per i dati letti a ogni visita svuota la cache, così la visita dopo rilegge lo shard.
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `configurazione con lo shard giù: errore, copia di prima`
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `dettagli: generazione nuova`
  - Verifica: a mano — agente, 2026-12-01: «Aggiorna ora» delle pagine di dettaglio nella dashboard locale, avviso «aggiornato alle 16:37»
- <a id="r5"></a>**R5** — Un tema aggiunge un suo dato all'elenco con il filtro `wmwp_data_sources` (nome, descrizione,
  evento, predefinito, intervalli ammessi, funzione di aggiornamento con esito, data dell'ultima copia buona) e legge
  l'intervallo scelto con `wmwp_data_interval()`; il plugin lo pianifica e lo mostra come i suoi.
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `voce aggiunta dal tema`
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `predefinito del tema fuori elenco: il più vicino ammesso`
- <a id="r6"></a>**R6** — Solo chi può gestire le impostazioni (`manage_options`) vede la sezione e usa il pulsante, con
  nonce; i pulsanti non interferiscono con il form delle impostazioni; testi in inglese con la traduzione italiana del
  plugin; la sezione segue la pagina esistente (tabella `form-table`, etichette legate ai campi, esito annunciato con
  un avviso di WordPress).
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `senza manage_options: niente sezione`
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `nonce sbagliato: nessun aggiornamento`
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `avviso di errore annunciato`
- <a id="r7"></a>**R7** — L'aggiornamento non peggiora la protezione dei dati di oggi: una lista a metà (durante il reset
  notturno dello shard) non si accetta per un clic su «Aggiorna ora», e due aggiornamenti dello stesso dato non girano
  insieme.
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `scarti non contati per un clic`
  - Verifica: [data-refresh.php](../../../tests/php/data-refresh.php) › `blocco preso: già in corso`

## Rischi

- **«Aggiorna ora» di «Percorsi e punti di interesse» e di «Configurazione» scarica dallo shard mentre l'amministratore
  aspetta** (qualche secondo; gli overlay grandi fino a 30 s): accettato, è lo stesso lavoro del giro orario.
- **WP-Cron gira solo quando qualcuno visita il sito**: con poco traffico (dev, UAT) «ogni quanto» è un minimo, non un
  ritmo; il pannello mostra il prossimo giro e la data dell'ultima copia buona, e il pulsante resta la strada diretta.
- **Il plugin è condiviso fra shard**: i predefiniti restano i tempi di oggi, quindi un sito che non tocca la sezione
  si comporta come prima.
- **Tornare a una versione vecchia del plugin dopo aver cambiato un intervallo** lascia gli eventi con quell'intervallo:
  si rimettono con `wp cron event delete wmwp_detail_refresh_index wmwp_app_config_refresh` (li ripianifica la
  versione vecchia, ogni ora). Scritto nel README.

## Out of scope

- Aggiornare un solo percorso o un solo POI.
- Tempi dello shard (code di Horizon, file su AWS): restano come sono.

## Moduli toccati

- `includes/data-refresh.php` (nuovo) — elenco dei dati, intervalli, pianificazione, blocco, «Aggiorna ora», sezione
- `includes/settings.php` — sezione e form dei pulsanti nella pagina delle impostazioni
- `includes/detail-index.php` — ricostruzione con `$skip_wait` e `$manual`, esito, cache dall'intervallo, pianificazione
  tolta da `init`
- `includes/detail-render.php` — cache breve dall'intervallo, `wmwp_detail_check_key()` con la generazione
- `includes/app-config.php` — pianificazione tolta da `init`
- `includes/icons.php` — durata dall'intervallo
- `index.php` — caricamento, versione `0.9.0`, eventi di tutti i dati tolti alla disattivazione
- `languages/wp-package-it_IT.po` / `.mo`, `languages/wp-package.pot`
- `uninstall-cleanup.php` — data ed esito dell'ultimo indice accettato cancellati all'eliminazione
- `README.md`, `CHANGELOG.md` (0.9.0), `docs/knowledge/`
- `tests/php/data-refresh.php` (nuovo), `tests/php/detail-render.php`, `tests/php/detail-legacy.php`,
  `tests/php/uninstall.php`
