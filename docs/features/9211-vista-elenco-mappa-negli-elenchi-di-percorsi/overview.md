> Ticket: oc:9211
> Stato: approvata il 2026-12-22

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
- <a id="r2"></a>**R2** — La mappa mostra tutti i percorsi trovati, di tutte le pagine dell'elenco: il numero dei risultati è lo stesso nelle due viste. I percorsi senza tracciato sono dichiarati nella nota sotto la mappa, come nella ricerca.
- <a id="r3"></a>**R3** — Testo cercato e filtri valgono per le due viste: cambiandoli in vista Mappa la mappa si aggiorna, e tornando all'elenco si trovano gli stessi risultati.
- <a id="r4"></a>**R4** — La vista sta nell'indirizzo (`?view=map`), come nella ricerca: ricaricare la pagina, aprire un link condiviso e il tasto Indietro mostrano la vista scritta nell'indirizzo.
- <a id="r5"></a>**R5** — Il clic su un percorso della mappa apre la sua card, uguale a quella dell'elenco, con il link al dettaglio.
- <a id="r6"></a>**R6** — Nelle griglie non ci sono caselle, barra della selezione né scarico dei file.
- <a id="r7"></a>**R7** — La vista mappa è un solo componente per ricerca e griglie: nessuna copia del codice.
- <a id="r8"></a>**R8** — [UX] Il selettore si usa da tastiera e lo screen reader dice quale vista è attiva (WCAG 2.2 AA).
- <a id="r9"></a>**R9** — Il file della mappa (800 KB), i tracciati e i dati di tutti i percorsi si scaricano solo aprendo la mappa. Tornare a una vista già aperta con gli stessi filtri non richiede di nuovo i dati.

## Rischi
- **Elenchi grandi:** la pagina Sentieri ha 617 percorsi, cioè 62 richieste allo shard per i tracciati. Sono circa 17 MB non compressi, stimati dai 3 MB misurati per i 109 percorsi di Supramontes. È il comportamento della ricerca, che ne carica 776: la mappa li disegna mentre arrivano e dice a che punto è.
- **Card di tutti i percorsi sul server:** `wmwp_grid_track_card()` rilegge la configurazione delle source a ogni card. Per centinaia di card va letta una volta sola.
- **Regressioni nella ricerca:** il codice condiviso cambia posto; i test JS non coprono `search.js`, quindi mappa, selezione e scarico della ricerca si riprovano nel browser prima del rilascio.
- **Numeri diversi dalla ricerca:** la griglia legge la copia delle tracce del sito, la ricerca lo shard dal vivo. Dopo una modifica in Nova i totali possono differire fino al rinnovo della copia, come già succede per gli elenchi.

## Out of scope
- Griglia dei punti di interesse `[wmwp_pois_grid]`.
- Selezione e scarico fuori dalla ricerca.
- Perimetro dell'area sulla mappa.

## Moduli toccati
`includes/grid.php`, `assets/js/source-grid-tracks.js`, `assets/js/source-tracks.js`, `assets/js/track-map.js`,
`assets/js/search.js`, `includes/search.php` (dipendenze degli script), test in `tests/js` e `tests/php`, README e versione.
