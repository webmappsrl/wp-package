> Ticket: oc:9179
> Overview approvata il 2026-12-17 · impronta `a47c468fa98d7ece4952c25166c68048f9bd6bec`

# Note di lavorazione

## Modifiche ai requisiti

Nessuna.

## Divergenze dal piano, task per task

Un solo commit per repo al posto di uno per task: il lavoro è stato rivisto e provato tutto insieme prima del commit.

### Task 6: Lettura delle recensioni

- Senza il form delle recensioni nello schema e senza una copia `wmwp_reviews()` non chiama lo shard: il plugin si può
  aggiornare prima che lo shard abbia le recensioni, senza una chiamata a vuoto per ogni scheda.
- Un 404 riguarda solo quel percorso: non mette in pausa le letture degli altri e si ripete dopo 5 minuti.
- All'eliminazione del plugin si tolgono anche le copie `wmwp_reviews_<id>`: `uninstall-cleanup.php` ha ora i prefissi
  delle option, oltre a quelli dei transient.

## Bug trovati

- **`tests/php/detail-render.php`, controllo «traccia, motivo del file e dell'API»:** fallisce con il tema di Forestas
  attivo, perché il tema sceglie la versione `v1` dei file delle tracce e il messaggio del log nomina due file. Non
  dipende da oc:9179 (file non toccati) e con `--skip-themes` passa. Resta com'è.

Trovati dalla review interna del 17/12 e corretti, ognuno con un test che prima falliva:

- **reCAPTCHA bloccato:** il form restava per sempre su «Invio in corso…». Dopo 15 secondi dà errore e si riprova.
- **Allegato perso dal server:** l'invio partiva senza, con «Grazie». Ora si ferma, e il motivo è nella riga di stato.
- **Percorso fisso rifiutato dallo shard:** l'errore non aveva un posto. Ora ha il messaggio e un link al form con l'elenco.
- **Stelle senza contorno di focus** con un tema che non lo aggiunge.
- **Id doppi** con lo stesso form due volte nella pagina, o con campi come `foto` e `foto-error`.
- **Link della casella che spariva** quando l'host non si risolveva nel DNS del server.
- **Nomi cambiati nella risposta delle recensioni** senza una riga di log.
- **Testi che ripiegano sull'italiano** senza `lang` nella pagina inglese.

Trovato con VoiceOver il 17/12 e corretto, anche lui con un test che prima falliva:

- **Errore che restava sul campo corretto:** spuntata la casella della privacy, «Questo campo è obbligatorio» e «dati non
  validi» restavano fino al nuovo invio. Ora spariscono appena il valore è giusto, come già con le stelle.

## Decisioni

- **2026-12-17 — Un branch per due ticket.** Segnalazioni (oc:9135) e recensioni (oc:9179) stanno nello stesso branch,
  `feature/oc-9135-9179-segnalazioni-e-recensioni`, in `wp-package` e in `wp-forestas`: si mostrano insieme, e il form è
  lo stesso. I commit portano il numero del ticket a cui appartengono.
- **2026-12-17 — Analisi dei rischi.** 30 rischi distinti, 20 reali. Quattro decisi dal dev: nome o nickname visibile come su
  Drupal, rilascio solo con la parte dello shard completa, testo che annuncia l'approvazione, «Mostra tutte» al posto del
  caricamento a gruppi. Gli altri sono nei requisiti e nei rischi dell'overview.
- **2026-12-17 — Recensioni oltre le 50.** `count` dice il totale e `items` le 50 più recenti: il tema scrive quante ne
  mostra.

## Follow-up

- Da confermare con il backend, tutto in `includes/shard-forms.php`: id del form `recensione`, indirizzo di lettura
  pubblico, forma della risposta (`summary`, `data`, `fields`, `created_at`, `lang`), nomi `overall`, `author_name` e `text`, chiavi `submit_label` e `success_message`, e un
  limite di chiamate proprio per la lettura (oggi 30 al minuto per IP, insieme a invii ed enti).
- Alla chiusura: nel «Punto di partenza» dell'overview i link ai file rinominati (`reports.php`, `reports-submit.php`, `reports.js`).
