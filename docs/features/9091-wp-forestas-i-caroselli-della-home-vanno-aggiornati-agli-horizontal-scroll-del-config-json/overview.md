> Ticket: oc:9091
> Stato: chiusa il 2026-12-02 · approvata il 2026-12-02

# wp-forestas: i caroselli della home vanno aggiornati agli horizontal_scroll del config.json

Overview del plugin `wp-package`. L'uso nella home di Forestas sta nel child: overview in
`wp-forestas/docs/features/<stesso slug>/`.

## Cosa cambia

Il plugin dà ai temi i box `horizontal_scroll` della `HOME` del `config.json` dell'app configurata, la stessa
fonte dei caroselli della home di webmapp-app e wm-webapp: tutti, nell'ordine della `HOME`, oppure il primo con un
dato `item_type` (`activities`, `poi_types`, l'identifier di una famiglia di tassonomia).

## Perché

Il sito è un frontend come la webapp: i caroselli si configurano in Nova e il sito li legge (Giuseppe, scrum del
02/12 ore 11:32: «ti prendi il config, ti prendi l'home e filtri tutti i contenuti per box type uguale orizzontal
scroll»). La `HOME` è un dato di wm-package, quindi la sua lettura sta nel plugin e serve a ogni sito montato su
di esso.

## Punto di partenza

- `includes/app-config.php` › `wmwp_app_config()`: la copia del `config.json` dell'app, che il plugin rinnova
  all'intervallo impostato o con «Aggiorna ora». Nessuna funzione del plugin legge la `HOME`.
- Un box `horizontal_scroll` nel `config.json` ha la forma `{box_type, item_type, title, items: [{title, res,
  image_url}]}`; `image_url` può essere `""`.

## Requisiti

- <a id="r1"></a>**R1** — Il plugin restituisce i box `horizontal_scroll` della `HOME` del `config.json`,
  nell'ordine in cui stanno, e il primo con un `item_type` dato; senza `config.json`, senza `HOME` o senza quel
  box restituisce un elenco vuoto o nessun box, senza errori.
  - Verifica: [app-config.php](../../../tests/php/app-config.php) › `nessun box: null`
  - Verifica: [app-config.php](../../../tests/php/app-config.php) › `copia senza HOME: nessun box`
- <a id="r2"></a>**R2** — La lettura non conosce Forestas né gli `item_type`: vale per qualunque box
  `horizontal_scroll`, anche di una famiglia accesa domani.
  - Verifica: [app-config.php](../../../tests/php/app-config.php) › `un item_type qualsiasi`
- <a id="r3"></a>**R3** — La versione del plugin sale, così un tema può dichiarare la versione minima che ha
  questa lettura.
  - Verifica: [app-config.php](../../../tests/php/app-config.php) › `versione del plugin con i box della home`

## Rischi

- Il child ne ha bisogno sul dev e su UAT: il commit nuovo del plugin entra con `WP_PACKAGE_REF` di
  `wp-forestas` e `scripts/wordpress-up.sh` di forestas. Resta aperto: Task 4 e 5 del piano di `wp-forestas`
  (`docs/features/<stesso slug>/plan.md`).

## Out of scope

- Il filtro di una famiglia di tassonomia in `MAP.filters` (lato shard).

## Moduli toccati

In `wp-package` (`git diff --name-only` dal punto di partenza del branch):

- `includes/app-config.php`
- `tests/php/app-config.php`
- `index.php` (versione)
- `README.md`
- `CHANGELOG.md`
- `docs/features/9091-wp-forestas-i-caroselli-della-home-vanno-aggiornati-agli-horizontal-scroll-del-config-json/`
