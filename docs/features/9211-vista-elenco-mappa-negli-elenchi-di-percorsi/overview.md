> Ticket: oc:9211
> Stato: chiusa il 2026-12-22 · approvata il 2026-12-22

# Vista Elenco | Mappa nelle griglie di percorsi

## Cosa cambia
Lo shortcode `[wmwp_tracks_grid]` mostra il selettore «Elenco | Mappa» della ricerca `[wmwp_search]`. In vista Mappa si
vedono tutti i percorsi della griglia con i filtri scelti, non solo quelli della pagina corrente.

## Perché
La redazione del cliente ha chiesto, nella formazione del 21/12/2026 e nel ticket, di vedere sulla mappa anche i percorsi
di un'area e degli altri elenchi, come già succede nella ricerca.

## Punto di partenza
La griglia usa già `assets/js/search.js` e `templates/search.php`, che contengono selettore e mappa. Oggi il selettore
resta nascosto perché la source `grid` (`assets/js/source-grid-tracks.js`) non registra `map`, e la rotta
`wmwp/v1/tracks` (`includes/grid.php`) restituisce solo i percorsi della pagina corrente, senza l'elenco completo degli id.

## Requisiti
- <a id="r1"></a>**R1** — Una griglia `[wmwp_tracks_grid]`, anche fissata su un'area, ha il selettore «Elenco | Mappa» se il tema lo accende nella sua configurazione (filter `wmwp_grid_config`). Si apre sull'elenco, che resta com'è. Senza accenderlo la griglia è quella di prima.
  - Verifica: [grid-render.php](../../../tests/php/grid-render.php) › `mappa spenta di base (oc:9211): nessun indirizzo delle tracce`
  - Verifica: [grid-render.php](../../../tests/php/grid-render.php) › `mappa accesa: indirizzo delle tracce nella source`
- <a id="r2"></a>**R2** — La mappa mostra tutti i percorsi trovati, di tutte le pagine dell'elenco: il numero dei risultati è lo stesso nelle due viste. I percorsi senza tracciato sono dichiarati nella nota sotto la mappa, come nella ricerca.
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `mappa: tutti i percorsi, non solo quelli della pagina`
  - Verifica: a mano — sviluppo, 2026-12-22: nel browser in locale stesso numero nelle due viste, 170 percorsi in Sentieri e 14 in Supramontes
- <a id="r3"></a>**R3** — Testo cercato e filtri valgono per le due viste: cambiandoli in vista Mappa la mappa si aggiorna, e tornando all'elenco si trovano gli stessi risultati.
  - Verifica: [tracks-route.php](../../../tests/php/tracks-route.php) › `rotta con map=1 e un filtro: tutti quelli del filtro`
  - Verifica: a mano — sviluppo, 2026-12-22: nel browser in locale, filtro e testo cambiati in mappa e in elenco, stessi risultati (63 e 63 con un filtro)
- <a id="r4"></a>**R4** — La vista sta nell'indirizzo (`?view=map`), come nella ricerca: ricaricare la pagina, aprire un link condiviso e il tasto Indietro mostrano la vista scritta nell'indirizzo.
  - Verifica: [source-grid-tracks.test.js](../../../tests/js/source-grid-tracks.test.js) › `pagina aperta con ?view=map: il risultato del server è di una pagina sola, i percorsi si chiedono tutti`
  - Verifica: a mano — sviluppo, 2026-12-22: nel browser in locale, pagina ricaricata e tasto Indietro con `?view=map`
- <a id="r5"></a>**R5** — Il clic su un percorso della mappa apre la sua card, uguale a quella dell'elenco, con il link al dettaglio.
  - Verifica: [source-grid-tracks.test.js](../../../tests/js/source-grid-tracks.test.js) › `mappa: nome, codice e indirizzo dalle card della rotta; il riquadro al clic mostra la stessa card`
- <a id="r6"></a>**R6** — Nelle griglie non ci sono caselle, barra della selezione né scarico dei file.
  - Verifica: [grid-render.php](../../../tests/php/grid-render.php) › `mappa accesa: nessun indirizzo per lo scarico`
  - Verifica: [grid-render.php](../../../tests/php/grid-render.php) › `script della griglia: mappa sì, scarico no`
- <a id="r7"></a>**R7** — La vista mappa è un solo componente per ricerca e griglie: nessuna copia del codice.
  - Verifica: [track-map.js](../../../assets/js/track-map.js) › `source`
  - Verifica: [track-map.test.js](../../../tests/js/track-map.test.js) › `source(): tracce con nome, codice, indirizzo e colore del layer; quelle senza geometria in missing`
- <a id="r8"></a>**R8** — [UX] Il selettore si usa da tastiera e lo screen reader dice quale vista è attiva (WCAG 2.2 AA).
  - Verifica: a mano — sviluppo, 2026-12-22: in locale, tastiera, axe (WCAG 2.2 A e AA) senza violazioni e VoiceOver in Safari, che legge «Elenco selezionato pulsante»
- <a id="r9"></a>**R9** — Il file della mappa (800 KB), i tracciati e i dati di tutti i percorsi si scaricano solo aprendo la mappa. Tornare a una vista già aperta con gli stessi filtri non richiede di nuovo i dati.
  - Verifica: [source-grid-tracks.test.js](../../../tests/js/source-grid-tracks.test.js) › `elenco, mappa, elenco, mappa con gli stessi filtri: una richiesta sola oltre alla pagina del server`
  - Verifica: a mano — sviluppo, 2026-12-22: nel browser in locale, in elenco nessuna richiesta del file della mappa né dei tracciati

## Rischi
Superati: la configurazione delle source si legge una volta sola per tutte le card, e nella ricerca mappa, selezione e
scarico sono stati riprovati nel browser. Restano aperti, spiegati nella
[pagina di conoscenza](../../knowledge/9003-griglie-dei-percorsi-e-slider.md): il peso degli elenchi grandi, da misurare
con i dati veri dopo il rilascio, e i totali che possono differire dalla ricerca fino al rinnovo della copia.

## Out of scope
- Griglia dei punti di interesse `[wmwp_pois_grid]`.
- Selezione e scarico fuori dalla ricerca.
- Perimetro dell'area sulla mappa.

## Moduli toccati
`includes/grid.php`, `includes/search.php`, `assets/js/search.js`, `assets/js/source-grid-tracks.js`,
`assets/js/source-tracks.js`, `assets/js/track-map.js`, `index.php` (versione 0.14.0), test in `tests/js` e `tests/php`,
`README.md`, `CHANGELOG.md`, `docs/knowledge/9003-griglie-dei-percorsi-e-slider.md`.
