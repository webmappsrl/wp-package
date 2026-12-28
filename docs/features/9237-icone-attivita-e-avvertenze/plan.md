> Ticket: oc:9237
> Stato: seguito, con 1 divergenza annotata in notes.md

# Termini con icona: piano di wp-package

> **Per chi esegue:** superpowers:executing-plans, un task alla volta. Nessun `git add`, `git commit` o `git push` durante
> l'esecuzione: il primo commit lo fa il dev. `overview.md` non si tocca: le modifiche ai requisiti vanno in `notes.md`.

**Goal:** il tema chiede al plugin i termini di una tassonomia del dettaglio e l'elenco HTML accessibile con le icone.

**Architecture:** due funzioni separate. La prima legge i termini dal JSON, la seconda fa l'HTML da un elenco di termini: fra le
due il tema può ritoccare i nomi. L'icona la disegna `wmwp_icon_svg()`, che c'è già.

**Tech Stack:** WordPress, PHP 8.3, nessuna libreria.

**Spec:** [overview.md](overview.md). Il piano del tema è in `wp-forestas`, stessa cartella: usa le due funzioni di qui.

## Global Constraints

- Identificatori in inglese; commenti e documenti in italiano, senza nomi di persone.
- Il plugin non decide colori, misure né titoli: nessun file CSS nuovo.
- Versione 0.16.0 in `index.php`, intestazione e `WMWP_VERSION`.
- Test: `docker exec -u www-data wordpress-forestas wp eval-file wp-content/plugins/wp-package/tests/php/<file>`; blocco iniziale
  copiato da `tests/php/image-framing.php`. Esito atteso: `PASS`.

## Review Focus

- Termine con un'icona che il set non ha: la riga resta, con lo spazio vuoto (Task 2).
- Nome che c'è solo in un'altra lingua: la riga porta `lang` (Task 1 e 2).
- Nome con caratteri HTML (`<b>`, `&`): esce come testo (Task 2).
- Termine scritto male nel JSON (una stringa invece di un oggetto, `icon_name` che non è una stringa): si salta o resta senza
  icona, senza avvisi PHP (Task 1).

### Task 1: i termini di una tassonomia

Requisiti: [R1](overview.md#r1), [R5](overview.md#r5)

**File:** modifica `includes/detail-data.php`; test in `tests/php/detail-data.php`.

**Interfaccia prodotta:** `wmwp_detail_terms( array $properties, string $family, string $lang ): array`, elenco di
`[ 'identifier' => string, 'name' => string, 'lang' => ?string, 'icon_name' => string ]`; `icon_name` è `''` se manca.

- [x] Test che fallisce, in `tests/php/detail-data.php`:

```php
$terms = [ 'taxonomies' => [ 'warnings' => [
	[ 'identifier' => 'ticks', 'name' => [ 'it' => 'Zecche', 'en' => 'watch out for ticks' ], 'icon_name' => 'txn-warning-ticks' ],
	[ 'identifier' => 'fog', 'name' => [ 'it' => 'Rischio nebbia' ], 'icon_name' => [ 'x' ] ],
	[ 'identifier' => 'empty', 'name' => [ 'de' => null ] ],
	'rotto',
] ] ];
$expected = [
	[ 'identifier' => 'ticks', 'name' => 'watch out for ticks', 'lang' => 'en', 'icon_name' => 'txn-warning-ticks' ],
	[ 'identifier' => 'fog', 'name' => 'Rischio nebbia', 'lang' => 'it', 'icon_name' => '' ],
];
$check( $expected === wmwp_detail_terms( $terms, 'warnings', 'en' ), 'termini: nome, lingua e icona' );
$check( [] === wmwp_detail_terms( $terms, 'activity', 'en' ) && [] === wmwp_detail_terms( [], 'warnings', 'en' ), 'termini: tassonomia che manca' );
```

- [x] Lancia `detail-data.php`: fallisce perché la funzione non esiste.
- [x] Scrivi la funzione con `wmwp_text()`, subito prima di `wmwp_detail_poi_types()`.
- [x] `wmwp_detail_poi_types()` usa la funzione nuova e toglie `icon_name` dal risultato: la lettura dei termini resta scritta una volta
  sola, e quello che restituisce non cambia (lo provano i test che ha già).
- [x] Lancia `detail-data.php`: `PASS`.

### Task 2: l'HTML dell'elenco

Requisiti: [R2](overview.md#r2), [R3](overview.md#r3), [R4](overview.md#r4), [R5](overview.md#r5)

**File:** crea `includes/term-list.php` (con il `require_once` in `index.php` dopo `includes/icons.php`) e
`tests/php/term-list.php`.

**Interfaccia prodotta:**
`wmwp_term_list( array $terms, string $lang, string $class = '', string $labelled_by = '' ): string`. `$terms` è l'elenco del
Task 1, `$lang` la lingua della pagina, `$class` le classi del tema in più, `$labelled_by` l'id del titolo del tema.

HTML di una voce, su una riga sola:

```html
<ul class="wmwp-terms my-class" role="list" aria-labelledby="my-title"><li class="wmwp-terms__item"><span class="wmwp-terms__icon" aria-hidden="true">SVG</span><span class="wmwp-terms__name" lang="en">Nome</span></li></ul>
```

`role="list"` perché VoiceOver in Safari non annuncia un elenco a cui il CSS toglie i punti. `lang` c'è solo se la lingua del nome è
diversa da quella della pagina. `aria-labelledby` c'è solo se `$labelled_by` non è vuoto.

- [x] Test che fallisce, in `tests/php/term-list.php`, con il set di icone finto già usato in `tests/php/icons.php` (il
  transient `WMWP_ICONS_CACHE_KEY` torna com'era alla fine, anche su errore):
  - elenco vuoto → `''`;
  - due voci, una con icona nel set e una senza `icon_name` → due `<li>`, il primo con `<svg`, il secondo con
    `<span class="wmwp-terms__icon" aria-hidden="true"></span>`;
  - voce con un'icona che il set non ha → stesso spazio vuoto;
  - nome `Rocce <b>&` → `Rocce &lt;b&gt;&amp;`;
  - pagina `en`, nome in `it` → `lang="it"`; pagina `it` → nessun `lang`;
  - senza `$class` e `$labelled_by` → `<ul class="wmwp-terms" role="list">`.
- [x] Lancia `term-list.php`: fallisce perché la funzione non esiste.
- [x] Scrivi la funzione.
- [x] Lancia `term-list.php`: `PASS`.

### Task 3: interfaccia pubblica e versione

Requisiti: [R6](overview.md#r6)

**File:** modifica `README.md`, `CHANGELOG.md`, `index.php`.

- [x] ⚠️ Una riga nella tabella e il paragrafo in un altro punto, vedi [notes.md](notes.md#task-3). README: due righe nella tabella delle funzioni del dettaglio, dopo `wmwp_detail_poi_types()`, e un paragrafo «Elenco di
  termini con le icone» dopo «Icone del set dello shard» con un esempio, le classi `wmwp-terms*`, cosa resta al tema e
  il controllo `function_exists( 'wmwp_term_list' )` per un tema che può trovare un plugin più vecchio.
- [x] CHANGELOG: `## 0.16.0`, sezione «Aggiunto».
- [x] `index.php`: 0.16.0 nei due posti.
- [x] ⚠️ Due test PHP falliscono in locale già con la 0.15.0, vedi [notes.md](notes.md#task-3). Lancia tutti i test in `tests/php/` e `node --test tests/js/` con Node 22: tutti verdi.
