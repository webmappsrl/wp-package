> Ticket: oc:9257
> Overview approvata il 2026-12-29 · impronta `3814b25374cb4112b3beeccebf221ee127fadc33`

# Notes — Descrizione formattata delle aree

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano, task per task

- **Task 1** — Il testo completo usa un elenco chiuso di tag e attributi, non `wp_kses_post()`: quello lascia passare moduli,
  video e gli attributi `data-wmwp-*` con cui il plugin riconosce i suoi elementi. In più `force_balance_tags()` sul risultato:
  un tag chiuso di troppo nel catasto uscirebbe dal blocco e cambierebbe il resto della pagina. Trovato in review.
- **Task 3** — La meta description delle aree passa da `wmwp_detail_meta_cut()`, che taglia senza togliere di nuovo i tag: il
  testo è già semplice, e «quota <500 m» si fermava a «quota». I dettagli di percorsi e punti di interesse non cambiano.
- **Task 2** — Accessibilità provata insieme al sito (axe, tastiera, VoiceOver in Safari), senza difetti: l'esito è nelle note di
  `wp-forestas`.

## Bug trovati

- `tests/php/detail-render.php` fallisce nella copia di prova anche sul codice di partenza: due indirizzi AWS nel messaggio invece
  di uno. Non dipende da questo lavoro.
- `tests/php/live.php` confronta l'ora al secondo: ogni tanto fallisce se il secondo cambia durante la prova.

## Decisioni

- 2026-12-29 — Percorsi, punti di interesse ed enti restano fuori dal lavoro (dev): il sito li mostra già bene e non devono
  cambiare. **Scartato:** farli passare dalla pulizia nuova per avere una regola sola.

## Follow-up
