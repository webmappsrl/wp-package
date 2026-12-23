> Ticket: oc:9215
> Overview approvata il 2026-12-23 · impronta `ebc02cf886eb32239a1db2d533c10a2368c6dc38`

# Notes — Card della ricerca: parte della foto da tenere

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano, task per task

<a id="task-1"></a>
### Task 1

- **Il README chiede `overflow: clip`, non `hidden`.** Provando la foto ingrandita nel browser, con `hidden` il riquadro
  scorre dentro quando la foto viene portata in vista, e il punto scelto si sposta.
- **Nessun CSS toccato nel plugin**, anche se l'overview lo prevedeva: il plugin non ha uno stile per le card, il riquadro
  della foto lo dà il tema.

## Bug trovati

## Decisioni

- 2026-12-23 — **Firma senza `mixed`.** Il plugin dichiara PHP 7.4: `wmwp_image_framing_style( $framing )` ha il tipo solo
  nel commento.
- 2026-12-23 — **Solo numeri.** `'30'` scritto come testo vale come assente, uguale in PHP e in JavaScript. Scartato
  accettarlo: in JavaScript una stringa vuota diventerebbe 0.
- 2026-12-23 — **Al massimo due decimali**, con lo stesso conto in PHP e in JavaScript: i due linguaggi scrivono in modo diverso
  i numeri molto piccoli, e PHP anche quelli normali con certi `php.ini`. Stesso stile su 4.000 valori a caso.
- 2026-12-23 — **Due test che falliscono anche senza questa modifica.** `detail-print.php` e `detail-render.php` falliscono in
  locale anche con il codice della 0.14.0.

## Follow-up
