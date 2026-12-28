> Ticket: oc:9237
> Stato: chiusa il 2026-12-28 · approvata il 2026-12-28

# Termini di una tassonomia del dettaglio, con la loro icona

## Cosa cambia

Un tema può mostrare i termini di una tassonomia di un percorso, per esempio le attività o le avvertenze, come un elenco con
un'icona e un nome per riga. Il plugin legge i termini dal JSON del dettaglio e prepara l'HTML dell'elenco; colori, misure e
titoli li decide il tema.

## Perché

Il sito di uno shard vuole le attività e le avvertenze con le icone. Termini, nomi e icone sono dati del wm-package, uguali per
tutti gli shard: li legge il plugin, così ogni tema ha lo stesso elenco accessibile senza riscriverlo.

## Punto di partenza

- `properties.taxonomies.<famiglia>` nel JSON del dettaglio è l'elenco dei termini: `identifier`, `name` per lingua e
  `icon_name`, che c'è solo se in Nova il termine ha un'icona.
- `wmwp_icon_svg()` in `includes/icons.php` dà l'SVG di un'icona dal suo nome.
- `includes/detail-data.php` ha funzioni pronte per le zone (`wmwp_detail_places()`) e per i tipi di POI
  (`wmwp_detail_poi_types()`), non per le altre tassonomie. Nessuna dà il nome dell'icona.

## Requisiti

- <a id="r1"></a>**R1** — Il tema chiede i termini di una tassonomia di un percorso o di un punto di interesse e riceve, nell'ordine
  del JSON, il nome nella lingua della pagina, la lingua da cui viene il nome e il nome dell'icona. Un termine senza nome non
  compare; una tassonomia che manca dà un elenco vuoto. Il nome è quello del JSON, senza ritocchi.
  - Verifica: [detail-data.php](../../../tests/php/detail-data.php) › `termini: nome, lingua e icona`
  - Verifica: [detail-data.php](../../../tests/php/detail-data.php) › `termini: tassonomia che manca`
- <a id="r2"></a>**R2** — Da un elenco di termini, che il tema può prima ritoccare (per esempio la maiuscola iniziale), il plugin dà l'HTML:
  una riga per termine, con lo spazio dell'icona e il nome. Un elenco vuoto non stampa niente.
  - Verifica: [term-list.php](../../../tests/php/term-list.php) › `elenco vuoto: niente`
  - Verifica: [term-list.php](../../../tests/php/term-list.php) › `nessuno stile nel markup`
- <a id="r3"></a>**R3** — Un termine senza icona, o con un'icona che il set non ha, tiene la sua riga con lo spazio dell'icona vuoto. Il
  plugin non sceglie un'icona al suo posto.
  - Verifica: [term-list.php](../../../tests/php/term-list.php) › `icona che il set non ha: spazio vuoto`
- <a id="r4"></a>**R4** — L'elenco è accessibile (WCAG 2.2 AA): lo screen reader annuncia un elenco con il numero delle voci anche quando
  il tema toglie i punti, legge solo i nomi e non le icone, e pronuncia nella lingua giusta un nome che viene da un'altra
  lingua.
  - Verifica: [term-list.php](../../../tests/php/term-list.php) › `prima voce con il disegno, senza classi né titolo del tema`
  - Verifica: a mano — agente, 2026-12-28: VoiceOver in Safari sul sito che lo usa, in italiano e in inglese: elenco, numero delle voci e nomi, icone mute
- <a id="r5"></a>**R5** — Il plugin non decide colori, misure né titoli, e le pagine di chi non usa l'elenco restano identiche.
  - Verifica: [term-list.php](../../../tests/php/term-list.php) › `nessuno stile nel markup`
  - Verifica: a mano — agente, 2026-12-28: i template di base del plugin non chiamano le funzioni nuove
- <a id="r6"></a>**R6** — Le funzioni sono descritte nel README, nell'interfaccia pubblica.
  - Verifica: [README.md](../../../README.md) › `wmwp_term_list`

## Rischi

- **Set di icone che non risponde:** le righe restano con lo spazio dell'icona vuoto ([R3](#r3)) e i nomi si leggono; la pagina si
  sistema alla visita dopo.
- **Tema aggiornato prima del plugin:** il tema controlla che la funzione esista prima di usarla. Lo dice il README ([R6](#r6)).

## Out of scope

- L'elenco nei template di base del plugin (`templates/track.php`, `templates/poi.php`).
- L'assegnazione delle icone ai termini: si fa in Nova.

## Moduli toccati

- `includes/detail-data.php`: i termini di una tassonomia;
- `includes/term-list.php`: l'HTML dell'elenco;
- `index.php` (0.16.0), `README.md`, `CHANGELOG.md`;
- `tests/php/detail-data.php`, `tests/php/term-list.php`;
- `docs/knowledge/8969-pagine-di-dettaglio-di-percorsi-e-punti-di-interesse-sul-sito-wordpress.md`.
