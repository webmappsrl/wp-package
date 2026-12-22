> Ticket: oc:9211
> Overview approvata il 2026-12-22 · impronta `83fd43b660f3e27dfcdcd4b8dada1dc143db5920`

# Notes — Vista Elenco | Mappa negli elenchi di percorsi

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano, task per task

Nessuna nei Task 1-4. Le dipendenze di `wmwp-source-grid-tracks` in `includes/search.php` sono state aggiunte insieme al
Task 1, perché il test sta in `tests/php/grid-render.php`.

## Bug trovati

- `tests/php/detail-print.php` e `tests/php/detail-render.php` falliscono nell'ambiente locale anche sul codice di `develop`:
  lo shard locale risponde 500 e il file locale che gli dà l'indirizzo lo tiene sempre configurato. Non dipendono da
  questo lavoro.
- **Stile delle linee perso nelle griglie** (trovato nel riepilogo del diff): `source-grid-tracks.js` leggeva `map_style`, ma
  `wmwp_render_tracks_grid()` non lo passava. Ora prende quello della source `tracks`; prova in `grid-render.php`. Su Forestas
  non si vedeva, perché il tema non usa `map_style`.
- **Pagina di conoscenza di oc:9003:** diceva che nella griglia il campo di testo è nascosto, invece si vede. Corretta.

## Decisioni

- **Review:** due agenti senza contesto in momenti diversi, nessun punto bloccante. Il secondo ha chiesto tre pulizie: source
  rilette solo con la mappa accesa, un test sulle richieste annullate che non provava ciò che diceva, un commento
  impreciso. Dopo le correzioni ha ricontrollato: nessun bloccante e nessuna pulizia.
- **Due script piccoli anche con la mappa spenta:** `track-api.js` e `track-map.js` (19 KB non compressi) sono dipendenze
  fisse della griglia dei percorsi. Il file grande della mappa si carica solo aprendola.
- **Prova nel browser** con lo shard locale fermo: tracciati e ricerca per testo letti dallo shard di dev, in sola lettura,
  con un file temporaneo attivo solo per il browser di prova. Gli id locali e quelli di dev non coincidono sempre, quindi
  in quella prova alcune linee stanno fuori dalla loro area: il dato giusto si vede su dev dopo il rilascio.
- **Accessibilità:** axe (WCAG 2.2 A e AA) senza violazioni in elenco e in mappa, a 1440, 1024 e 390px, in italiano e
  inglese. Da tastiera il selettore si raggiunge dopo «Cerca», Invio apre la mappa e il focus resta sul pulsante.
- **VoiceOver in Safari** (da AppleScript, `move right` e `content of last phrase`): «170 sentieri», «Vista dei risultati
  gruppo», «Elenco selezionato pulsante», «Mappa pulsante», azione → «selezionato», poi «Mappa dei risultati zona», i
  comandi della mappa, la nota e il testo con «link Vai alla ricerca». Nessuna correzione necessaria.

## Follow-up

Nessuno.
