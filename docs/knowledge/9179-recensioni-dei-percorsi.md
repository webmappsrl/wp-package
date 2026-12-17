# Recensioni dei percorsi

> Lavoro d'origine: oc:9179. Artefatti in
> `docs/features/9179-sito-wordpress-aggiungere-le-recensioni-alla-scheda-del-sentiero/`.
> Come si usa (`wmwp_reviews()`, forma dei dati) è nel `README.md`, «Recensioni dei percorsi»: qui restano i motivi
> delle scelte e le trappole.

## Scelte e motivi

- **Una recensione si scrive con un form qualsiasi dello schema.** Non c'è codice per le recensioni nell'invio: è il form
  generico (pagina [9135](9135-form-delle-segnalazioni.md)) con i campi `rating`. Qui c'è solo la lettura.
- **I dati al plugin, il markup al tema.** Quali stelle, quali testi e dove metterli cambia da sito a sito.
- **Lettura separata dal dettaglio del percorso.** Il dettaglio è un file su AWS che cambia quando cambia il percorso; una
  recensione approvata deve vedersi senza riscriverlo.
- **`null` non è «nessuna recensione».** Con lo shard giù e senza copia il tema non deve scrivere «Ancora nessuna
  recensione» a chi ne ha scritta una.
- **Si conservano solo data, autore, voti, testo e lingua.** Se lo shard manda anche email o comune, non arrivano né nel
  database di WordPress né nella pagina.
- **Copia di 5 minuti e pausa di un minuto dopo un errore.** La pausa vale per tutti i percorsi: con lo shard giù aspetta
  una visita al minuto, non ogni pagina. Un 404 invece riguarda quel percorso e non ferma gli altri.
- **Si accende dallo schema.** Senza il form delle recensioni nel `config.json` lo shard non si chiama, tranne per i
  percorsi che hanno già una copia: così il plugin si può aggiornare prima che lo shard abbia le recensioni.
- **Cinquanta recensioni, non tutte.** `count` dice quante sono in tutto, `items` ha le più recenti. La media la calcola
  lo shard su tutte, e non si ricalcola da `items`.

## Trappole

- **`count` del percorso e `count` di un voto sono diversi.** Una recensione può non avere la valutazione generale: il
  numero accanto alla media è quello dei voti, non quello delle recensioni.
- **`author` e `text` possono contenere HTML**, perché il plugin li passa come sono scritti: il tema li stampa sempre con
  `esc_html()`.
- **La forma della risposta dello shard è solo in `includes/shard-forms.php`** (`wmwp_shard_reviews_url()`,
  `wmwp_shard_reviews_parse()` e le costanti `WMWP_SHARD_REVIEW_*`): il resto del plugin usa i nomi suoi. Se lo shard
  cambia un nome si cambia lì e in `tests/php/reviews-fixture.php`; l'indirizzo è controllato in `tests/php/reviews.php`.
- **Un nome cambiato non dà errori, solo dati che spariscono.** Se nella risposta mancano `created_at`, `fields`,
  `author_name`, `text` o il voto `overall` il log lo dice, una volta al giorno per nome. Una recensione con `fields`
  vuoto è lecita: ha solo il voto.
- **Le letture si contano nel limite dello shard** insieme a invii ed enti, tutte dallo stesso IP (vedi la pagina 9135):
  con un limite basso e tanti percorsi visitati insieme alcune letture falliscono e parte la pausa.
