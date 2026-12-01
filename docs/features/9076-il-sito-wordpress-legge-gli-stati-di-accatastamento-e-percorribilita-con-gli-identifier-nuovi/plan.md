> Ticket: oc:9076
> Stato: approvato il 2026-12-01, eseguito il 2026-12-01 con le divergenze annotate in notes.md

# Aggiornamento dei dati dello shard dalla dashboard — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.
> Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** una sezione delle impostazioni del plugin che elenca i dati copiati dallo shard, con ultima copia buona,
prossimo giro, «ogni quanto» e «Aggiorna ora»; i temi aggiungono i loro dati con un filtro.

**Architecture:** un file nuovo, `includes/data-refresh.php`, tiene l'elenco dei dati (`wmwp_data_sources()`), gli
intervalli scelti (option `wmwp_data_intervals`), le pianificazioni WP-Cron, il blocco «uno alla volta» e l'azione
«Aggiorna ora» (`admin-post.php?action=wmwp_data_refresh`). I giri di oggi restano le stesse funzioni e gli stessi
eventi; cambia chi li pianifica, con che intervallo, e il modo forzato con l'esito. `settings.php` stampa la sezione.

**Tech Stack:** PHP 7.4+ (WordPress 6.3+), WP-Cron, Settings API; test PHP con `wp eval-file`.

**Spec:** [overview.md](overview.md)

## Global Constraints

- Nessun commit durante l'esecuzione: i commit li fa il dev; a lavoro finito il branch va su `main`.
- Predefiniti uguali a oggi ([R2](overview.md#r2)): percorsi 3600, configurazione 3600, dettagli 60, icone 86400.
- Intervalli (secondi) per dato: percorsi `900, 1800, 3600, 7200, 21600, 43200, 86400`; configurazione
  `300, 900, 1800, 3600, 7200, 21600, 43200, 86400`; dettagli `60, 300, 900`; icone `3600, 7200, 21600, 43200, 86400`.
- Identificatori in inglese; testi in inglese con `__( …, 'wp-package' )` e traduzione in `languages/wp-package-it_IT.po`.
- Test: `docker exec wordpress-forestas wp --allow-root eval-file wp-content/plugins/wp-package/tests/php/<file>.php`
  (il clone è montato in sola lettura nel container: i file si scrivono sull'host).
- `WMWP_VERSION` e l'header `Version` passano a `0.9.0`.

## Review Focus

- Intervallo salvato fuori dagli ammessi (form manomesso, predefinito del tema fuori elenco): il più vicino ammesso.
- Evento già pianificato con `hourly` da una versione vecchia, ed eventi singoli sullo stesso hook: si riallinea solo
  l'evento ricorrente, una volta, senza toccare i singoli.
- «Aggiorna ora» con lo shard giù o con una lista a metà: avviso d'errore, la copia di prima resta, il clic non conta
  fra gli scarti della lista a metà.
- Intervallo più lungo della durata dell'indice in cache (2 h) o del JSON del dettaglio (6 h).
- Utente senza `manage_options` o nonce sbagliato: niente aggiornamento.

---

### Task 1: Elenco dei dati, intervalli e pianificazione

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-1-elenco-dei-dati-intervalli-e-pianificazione)

Realizza [R3](overview.md#r3) e [R5](overview.md#r5).

**Files:** Create `includes/data-refresh.php`, `tests/php/data-refresh.php`; Modify `index.php` (require dopo
`app-overlays.php`), `includes/detail-index.php` e `includes/app-config.php` (tolta la pianificazione oraria su
`init`, ora centrale).

**Interfaces — Produces:**
- `const WMWP_DATA_INTERVALS_OPTION = 'wmwp_data_intervals';`
- `wmwp_data_sources(): array` — `id => [ 'label', 'description', 'hook' (?string), 'default' (int), 'intervals'
  (list<int>), 'refresh' (callable(): array{status: 'ok'|'busy'|'error', message: string}), 'last' (callable(): ?int) ]`,
  filtro `wmwp_data_sources`; voci del plugin `tracks`, `config`, `details`, `icons` (`hook` null per gli ultimi due).
- `wmwp_data_interval( string $id ): int` — salvato e ammesso, altrimenti il più vicino ammesso; predefinito se manca.
- `wmwp_data_schedule_name( int $seconds ): string` — `wmwp_every_<seconds>`, registrati in `cron_schedules`.
- `wmwp_data_schedule(): void` — su `init`: per ogni dato con `hook`, se l'evento ricorrente manca o ha un'altra
  ricorrenza, toglie solo quello (`wp_unschedule_event` sull'evento ricorrente) e lo ripianifica.
- `wmwp_data_run( string $id ): array{status, message}` — blocco per dato (transient `wmwp_data_lock_<id>`, 10 minuti),
  poi `refresh`; `busy` se il blocco c'è.

- [x] **Step 1: Test** — voci e predefiniti; voce aggiunta dal filtro; `wmwp_data_interval()` con valore ammesso, fuori
  elenco (il più vicino) e mancante; `wmwp_data_schedule()` porta `wmwp_detail_refresh_index` da `hourly` a
  `wmwp_every_900` dopo aver salvato 900, lascia un evento singolo dello stesso hook, un secondo giro non cambia nulla;
  `wmwp_data_run()` con il blocco preso dà `busy`. Ripristino di option ed eventi con `set_exception_handler`.
- [x] **Step 2: Lancia** → `FAIL`. **Step 3: Implementa.** **Step 4: Lancia** → `PASS`.

### Task 2: I quattro dati del plugin

> ⚠️ L'implementazione ha deviato da questo task: [notes.md](notes.md#task-2-i-quattro-dati-del-plugin)

Realizza [R2](overview.md#r2), [R4](overview.md#r4) e [R7](overview.md#r7).

**Files:** Modify `includes/detail-index.php` (`wmwp_detail_index( bool $rebuild = false, bool $forced = false )`:
`$forced` salta l'attesa dei 5 minuti e un indice scartato non conta fra gli scarti; esito letto da un'option
`wmwp_data_tracks_result` scritta da `wmwp_detail_index_rebuild()` — `accepted` con l'ora, o il motivo dello scarto;
cache dell'indice `max( WMWP_DETAIL_INDEX_TTL, 2 × intervallo )`; il giro pianificato chiama con `$forced = true` solo per
l'attesa, non per gli scarti), `includes/app-config.php` + `includes/app-overlays.php` (refresh della configurazione =
`wmwp_app_config_refresh()` poi `wmwp_app_overlays_refresh()`, esito di tutti e due), `includes/detail-render.php`
(`wmwp_detail_cache_ttl` predefinito = intervallo di `details`; chiave del controllo con la generazione
`wmwp_detail_check_generation`, che «Aggiorna ora» incrementa: funziona anche con una object cache; JSON in cache
`max( WMWP_DETAIL_JSON_TTL, intervallo )`), `includes/icons.php` (durata dall'intervallo di `icons`; refresh = cancella
`WMWP_ICONS_CACHE_KEY` e la copia del set).

- [x] **Step 1: Test** — `config` con lo shard finto (`pre_http_request`): `ok` e `last` aggiornato; con errore `error`
  e copia invariata. `tracks` con liste finte: `ok`; con lista a metà `error` e scarti invariati. `details`: la
  generazione cresce. `icons`: cache vuota dopo il refresh. Durate delle cache dagli intervalli.
- [x] **Step 2: Lancia** → `FAIL`. **Step 3: Implementa.** **Step 4: Lancia** → `PASS`, e i test esistenti del plugin
  restano `PASS`.

### Task 3: Sezione nelle impostazioni e «Aggiorna ora»

Realizza [R1](overview.md#r1), [R4](overview.md#r4) e [R6](overview.md#r6).

**Files:** Modify `includes/settings.php` (sezione dopo «Detail pages», dentro il form per le `select`; pulsanti in form
separati dopo il form delle impostazioni, collegati con l'attributo `form`; `register_setting` di
`wmwp_data_intervals` con sanitize sugli ammessi), `includes/data-refresh.php` (`admin_post_wmwp_data_refresh`:
`manage_options`, nonce `wmwp_data_refresh_<id>`, `wmwp_data_run()`, esito in un transient dell'utente mostrato con
`admin_notices`), `languages/wp-package-it_IT.po` / `.mo`, `README.md` (filtro, `wmwp_data_interval()`, rollback).

- [x] **Step 1: Test** — sezione con una riga per dato, `<label for>` sulla `select`, solo gli intervalli ammessi,
  pulsanti con nonce fuori dal form delle impostazioni; senza `manage_options` niente sezione; nonce sbagliato: nessun
  refresh.
- [x] **Step 2: Lancia** → `FAIL`. **Step 3: Implementa.** **Step 4: Lancia** → `PASS`.
- [x] **Step 5:** `index.php` a `0.9.0`; `msgfmt` per il `.mo`.

### Task 4: Verifica

- [x] Tutti i test PHP del plugin e quelli JS (`node --test`, Node 22) → `PASS`.
- [x] Nel pannello in locale: «Percorsi» a 15 minuti e `wp cron event list`; «Aggiorna ora» su ogni riga con l'esito;
  controllo WCAG 2.2 AA della sezione (etichette, focus, avvisi letti dallo screen reader).
