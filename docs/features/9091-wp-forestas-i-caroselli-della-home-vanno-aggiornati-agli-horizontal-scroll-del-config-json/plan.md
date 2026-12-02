> Ticket: oc:9091
> Stato: seguito senza divergenze · approvato il 2026-12-02

# Box `horizontal_scroll` della HOME dal config.json — piano del plugin

> **Per chi esegue:** sub-skill `superpowers:executing-plans`; i passi usano le caselle (`- [ ]`). Nessun commit
> durante l'esecuzione: le righe «Commit» sono il testo da usare quando il dev lo chiede.

**Obiettivo:** il plugin dà ai temi i box `horizontal_scroll` della `HOME` del `config.json` dell'app, tutti in ordine
o il primo con un `item_type`.

**Architettura:** due funzioni in `includes/app-config.php` che leggono la copia già scaricata (`wmwp_app_config()`):
nessuna richiesta allo shard, nessuna cache nuova. La lettura normalizza la forma (elementi senza `res` scartati,
`items` sempre una lista) e non conosce gli `item_type`.

**Stack:** WordPress, PHP 8.3; test con `wp eval-file`.

**Spec:** [overview.md](overview.md). Il child che usa queste funzioni ha il suo piano in
`wp-forestas/docs/features/<stesso slug>/plan.md`.

## Vincoli globali

- Una pagina non chiama mai lo shard: si legge solo la copia (`wmwp_app_config()`).
- Identificatori in inglese, commenti e documentazione in italiano.
- Versione del plugin: da `0.9.0` a `0.10.0`, in `index.php` (intestazione `Version:` e `WMWP_VERSION`) e in
  `CHANGELOG.md`.
- Test del plugin: `docker exec -u www-data wordpress-forestas wp --path=/var/www/html eval-file
  wp-content/plugins/wp-package/tests/php/app-config.php` → `PASS`.

## Punti da guardare in review

- `HOME` che non è una lista, o un box che non è un array: nessun warning, il box si salta.
- `items` assente o non lista: il box c'è, con `items` vuoto (il tema decide se mostrarlo).
- Elemento senza `res` o con `res` non stringa: scartato, gli altri restano nell'ordine.
- `title` stringa invece che oggetto per lingua: passa così com'è (il tema lo legge con `wmwp_text()`, che accetta
  tutte e due le forme).
- Più box con lo stesso `item_type`: `wmwp_app_home_scroll()` dà il primo, come la webapp.

---

### Task 1: lettura dei box della HOME ([R1](overview.md#r1), [R2](overview.md#r2), [R3](overview.md#r3))

**File:**
- Modifica: `includes/app-config.php` (in fondo)
- Modifica: `index.php:6` e `index.php:20` (versione)
- Modifica: `CHANGELOG.md` (voce `0.10.0`)
- Modifica: `README.md`, sezione «Conteggi della copia e POI scelti dal tema» (un paragrafo sui box della home) e
  l'elenco dei test (`app-config.php` legge anche i box della `HOME`)
- Test: `tests/php/app-config.php`

**Interfacce:**
- Usa: `wmwp_app_config(): ?array`.
- Produce:
  - `wmwp_app_home_scrolls(): array` — `list<array{item_type: string, title: mixed, items: list<array{res: string,
    title: mixed, image_url: string}>}>`, i box `horizontal_scroll` della `HOME` nell'ordine; `[]` senza copia o senza
    `HOME`.
  - `wmwp_app_home_scroll( string $item_type ): ?array` — il primo box di `wmwp_app_home_scrolls()` con quell'`item_type`,
    `null` se non c'è.

- [x] **Passo 1: test che fallisce.** In `tests/php/app-config.php`, dopo il punto 7 e prima del ripristino, un punto
  «8. Box horizontal_scroll della HOME (oc:9091)». Scrive direttamente l'option con una copia finta e controlla:

  ```php
  $home_fixture = $fixture + [
  	'HOME' => [
  		[ 'box_type' => 'title', 'title' => 'Titolo' ],
  		[ 'box_type' => 'horizontal_scroll', 'item_type' => 'activities', 'title' => [ 'it' => 'Attività' ], 'items' => [
  			[ 'res' => 'hiking', 'title' => [ 'it' => 'Escursionismo', 'en' => 'Hiking' ], 'image_url' => 'https://x.test/h.jpg' ],
  			'non un elemento',
  			[ 'title' => [ 'it' => 'senza res' ] ],
  			[ 'res' => 'mtb', 'title' => 'Mountain Bike' ],
  		] ],
  		[ 'box_type' => 'horizontal_scroll', 'item_type' => 'family-new', 'items' => 'non una lista' ],
  		'non un box',
  		[ 'box_type' => 'horizontal_scroll', 'item_type' => 'activities', 'items' => [ [ 'res' => 'horse' ] ] ],
  	],
  ];
  update_option( WMWP_APP_CONFIG_OPTION, [ 'url' => wmwp_app_config_url(), 'config' => $home_fixture ], false );
  $calls  = 0;
  $scrolls = wmwp_app_home_scrolls();
  ```

  - `[ 'activities', 'family-new', 'activities' ] === array_column( $scrolls, 'item_type' )` — «box nell'ordine della
    HOME, solo horizontal_scroll»;
  - `[ [ 'res' => 'hiking', 'title' => [ 'it' => 'Escursionismo', 'en' => 'Hiking' ], 'image_url' => 'https://x.test/h.jpg' ],
    [ 'res' => 'mtb', 'title' => 'Mountain Bike', 'image_url' => '' ] ] === $scrolls[0]['items']` — «elementi senza res
    scartati, image_url sempre stringa»;
  - `[] === $scrolls[1]['items']` — «items non lista: box vuoto»;
  - `'hiking' === ( wmwp_app_home_scroll( 'activities' )['items'][0]['res'] ?? '' )` — «il primo box con l'item_type»;
  - `[] === wmwp_app_home_scroll( 'family-new' )['items']` — «un item_type qualsiasi» ([R2](overview.md#r2));
  - `null === wmwp_app_home_scroll( 'itinerary-type' )` — «nessun box: null»;
  - copia senza `HOME` (`$fixture`) → `[] === wmwp_app_home_scrolls()` e `null === wmwp_app_home_scroll( 'activities' )`;
  - `delete_option( WMWP_APP_CONFIG_OPTION )` → `[] === wmwp_app_home_scrolls()`;
  - `0 === $calls` — «la lettura non chiama lo shard»;
  - `version_compare( WMWP_VERSION, '0.10.0', '>=' )` — «versione del plugin con i box della home»
    ([R3](overview.md#r3)).

  Ripulire il cron che `wmwp_app_config()` pianifica senza copia, come fanno i punti prima
  (`wp_clear_scheduled_hook( WMWP_APP_CONFIG_CRON_HOOK )`); il ripristino finale resta quello del blocco iniziale.

- [x] **Passo 2: lanciare il test.** Comando dei vincoli globali → `FAIL: errore nel test: Call to undefined function
  wmwp_app_home_scrolls()`.

- [x] **Passo 3: le due funzioni** in fondo a `includes/app-config.php`, con il docblock in italiano (fonte: la `HOME`
  del config.json, la stessa dei caroselli di webmapp-app e wm-webapp; oc:9091). Un box è valido se è un array con
  `box_type` `horizontal_scroll`; `item_type` e `image_url` diventano stringhe, `title` resta com'è (stringa o array,
  altrimenti `''`), un elemento resta se è un array con `res` stringa non vuota.

- [x] **Passo 4: versione.** `index.php`: `Version: 0.10.0` e `define( 'WMWP_VERSION', '0.10.0' );`. `CHANGELOG.md`:
  sezione `## 0.10.0 — <data>` con «Aggiunto: `wmwp_app_home_scrolls()` e `wmwp_app_home_scroll()`, i box
  `horizontal_scroll` della `HOME` del `config.json` dell'app (oc:9091)».

- [x] **Passo 5: README.** Nella sezione «Conteggi della copia e POI scelti dal tema», un paragrafo «**Box della home
  dell'app** (oc:9091)»: cosa restituiscono le due funzioni, che leggono la copia del cron e che il tema decide come
  disegnarli. Nell'elenco dei test, `app-config.php` copre anche i box della `HOME`.

- [x] **Passo 6: lanciare il test.** Stesso comando → `PASS`. Poi `php -l includes/app-config.php` → `No syntax
  errors`.

- [x] **Passo 7: commit** (solo quando il dev lo chiede)

  ```bash
  git add includes/app-config.php index.php CHANGELOG.md README.md tests/php/app-config.php docs/features/9091-*/
  git commit -m "feat(oc:9091): i box horizontal_scroll della HOME del config.json per i temi"
  ```

### Task 2: rilascio del plugin per il child

Il child lo prende dal commit fisso `WP_PACKAGE_REF` di `wp-forestas`: senza un hash su `main` del plugin il dev e UAT
restano sulla `0.9.0` e le due sezioni della home spariscono (il child controlla `function_exists`).

- [ ] **Passo 1:** PR `feature/oc-9091-…` → `develop` (squash and merge), poi `develop` → `main` con merge commit, come
  da regola del team. Lo fa il dev: questo passo si segnala, non si esegue.
- [ ] **Passo 2:** l'hash del merge su `main` (`git rev-parse origin/main`) va in `WP_PACKAGE_REF` del child: è il Task 4
  del piano di `wp-forestas`.
