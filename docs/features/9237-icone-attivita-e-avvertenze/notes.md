> Ticket: oc:9237
> Overview approvata il 2026-12-28 · impronta `7a1c9f162f23ace2b251ba70e992c9d77a63a969`

# Notes — Icone di attività e avvertenze

## Modifiche ai requisiti

## Divergenze dal piano, task per task

### Task 3
- Nella tabella del README c'è solo `wmwp_detail_terms()`: la tabella elenca funzioni che danno dati e mai markup, e `wmwp_term_list()`
  dà HTML. Sta nel paragrafo «Elenco di termini con le icone».
- Il paragrafo è in fondo alla sezione e non subito dopo «Icone del set dello shard»: lì spezzava l'elenco su basi e slug.
- `detail-print.php` e `detail-render.php` non sono verdi in locale: è nei «Bug trovati», non dipende da questo lavoro.

## Bug trovati

### 2026-12-28 — due test falliscono già con la 0.15.0
`detail-print.php` («senza shard: vuoto») e `detail-render.php` («ripiego: traccia, motivo del file e dell'API») falliscono nel
container locale. Lanciati contro la 0.15.0 falliscono allo stesso modo: non dipendono da questo lavoro. Gli altri 40 test PHP e i
155 JavaScript sono verdi.

## Decisioni

### 2026-12-28 — dalla revisione
- Un `identifier` che non è un testo né un numero diventa '' senza avvisi PHP. Vale anche per `wmwp_detail_poi_types()`, che prima
  dava «Array» e un avviso: è l'unico caso in cui il suo risultato cambia.
- README: senza CSS le icone occupano tutta la larghezza disponibile, non hanno una misura loro.

## Follow-up
