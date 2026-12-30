> Ticket: oc:9263
> Overview approvata il 2026-12-30 · impronta `4a92cce06755333343d45f3edae8f7040a0691fa`

# Notes — Griglia dei percorsi su un elenco di tracce scelto dal tema

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano, task per task

### Task 1

- Con `track_ids` l'area scritta nell'indirizzo non conta proprio: niente 404 per un'area sconosciuta, e i filtri restano. Il
  piano parlava solo delle tracce (review).
- `track_ids` null vale come elenco vuoto, non come chiave assente: un tema che non riesce a calcolare l'elenco non deve
  mostrare le tracce del layer (review).
- Dal filter `wmwp_grid_text_ids` si possono solo togliere id: uno che l'API non ha trovato non entra (review).

### Task 2

- L'indirizzo delle card non passa da `wmwp_detail_url()` ma da `wmwp_grid_detail_paths()`, che legge l'indice una volta per
  griglia con `wmwp_detail_index_stored()`, nuova, e non lo ricostruisce mai. Con l'indice scaduto `wmwp_detail_url()`
  chiamava lo shard dentro la pagina e, fra due tentativi, rileggeva l'ultimo indice per ogni card: 2 secondi per 776
  percorsi; ora circa 0,1 (review, misure del 2026-12-30 sui dati di UAT).
- «Link predefinito» vuol dire uguale a `wmwp_detail_link_template( 'track' )`, non «contiene `wmwp_detail=track`»: un tema
  che parte da quello e ci aggiunge qualcosa tiene il suo (review).
