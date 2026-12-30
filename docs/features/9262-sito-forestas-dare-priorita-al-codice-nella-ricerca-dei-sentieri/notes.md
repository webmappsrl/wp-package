> Ticket: oc:9262
> Overview approvata il 2026-12-30 · impronta `d92f75b1df9635dce9e226e28b1b134e2c455af4`

# Notes — Sito Forestas: dare priorità al codice nella ricerca dei sentieri

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano, task per task

### Task 6 — Rilascio
In `wp-forestas` non cambia solo la versione del plugin: le card mostrano anche il codice del sentiero, con overview, piano e note
in quel repo.

## Bug trovati

- Due numeri vicini nel testo cercato («1 10») valevano come un codice solo (110): trovato in review e corretto prima del merge.

## Decisioni

### 2026-12-30 — L'ordine si fa nel sito e non in Elastic
- **Decide:** dev
- **Perché:** l'API ordina per nome e il plugin riordina comunque i risultati, quindi un ordine diverso in Elastic non si
  vedrebbe sul sito.
- **Scartato:** ordinare per attinenza in Elastic, che varrebbe anche per l'app: va cambiata la ricerca del `wm-package`,
  esclusa allo scrum del 30/12/2026, e il plugin andrebbe modificato lo stesso per non riordinare.

### 2026-12-30 — «sentiero 100» vale come «100»
- **Decide:** dev
- **Perché:** il cliente chiede prima numero e nome del sentiero, poi il contenuto.
- **Scartato:** riconoscere il codice solo quando è tutto il testo cercato: G-100 resterebbe 25° su 30.

### 2026-12-30 — La regola resta in due posti, con le stesse prove
- **Decide:** dev
- **Perché:** la pagina di ricerca ordina nel browser e gli elenchi sul server: JavaScript e PHP non possono usare la stessa
  funzione, e il plugin fa già così per i filtri.
- **Scartato:** un posto solo in Elastic (dipende da oc:9253, da riprendere se serve lo stesso ordine nell'app); un posto
  solo sul server (va rifatta la pagina di ricerca con filtri, mappa e scarico).

### 2026-12-30 — Il numero fra altre parole passa davanti alle parole sparse nel nome
- **Decide:** dev, con l'ordine approvato in [R1](overview.md#r1)
- **Perché:** con «strada 125» il sentiero G-125 viene prima di «Caserma Sa Pruna, SS 125»; «SS 125» non cambia, perché
  tutto il testo è nel nome.

### 2026-12-30 — Due numeri vicini non fanno un codice
- **Decide:** agente, dalla review
- **Perché:** «G-100» diventa «g» e «100» e va riunito, ma «1 10» veniva letto come 110 e portava in cima D-110
  ([R3](overview.md#r3)).

### 2026-12-30 — Il codice anche sulle card
- **Decide:** dev
- **Perché:** nella scheda «Tutti» e negli elenchi il risultato giusto era fra i primi ma non si riconosceva.
- **Dove:** nel tema, `wp-forestas`, stesso ticket: qui non cambia niente, `fill()` e `wmwp_grid_card_html()` riempiono già
  `data-wmwp="code"`.

## Follow-up
- Quattro test PHP falliscono allo stesso modo senza questa modifica, nell'ambiente di prova con i dati di produzione:
  `area-pages-route`, `area-pages-seo`, `detail-render`, `grid-render`. `poi-selections` è fallito solo nel primo giro, anche
  senza la modifica, poi è sempre passato.
- oc:9253: con «486» l'API non restituisce B-486B, B-486C e B-486D, con «100» non restituisce G-100A.
