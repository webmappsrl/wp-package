> Ticket: oc:9215
> Stato: chiusa il 2026-12-23 · approvata il 2026-12-23

# Card della ricerca: parte della foto da tenere

## Cosa cambia

Una source della ricerca o di una griglia può dire, per la foto di una card, quale parte tenere quando il riquadro la
taglia, e quanto ingrandirla. La card la mostra così, sia nella pagina che arriva dal server sia nei risultati disegnati
dal JavaScript.

## Perché

Un sito che usa il plugin fa scegliere alla redazione la parte da tenere di ogni foto. Nelle pagine del tema la scelta la
applica il tema; le card della ricerca però le riempie il plugin, e lì la stessa foto resterebbe tagliata al centro.

## Punto di partenza

La foto di una card è `image: { src, alt } | null`. La riempiono `includes/grid.php` nelle griglie stampate dal server e
`assets/js/search.js` nei risultati; il ritaglio lo fa il CSS, al centro.

## Requisiti

- <a id="r1"></a>**R1** — La foto di una card accetta un campo facoltativo con il punto da tenere, orizzontale e verticale in
  percentuale, e l'ingrandimento. La card mostra quella parte, uguale nella griglia stampata dal server e nei risultati
  disegnati dal JavaScript.
  - Verifica: [image-framing.php](../../../tests/php/image-framing.php) › `card con framing: style «`
  - Verifica: [search-logic.test.js](../../../tests/js/search-logic.test.js) › `imageFramingStyle dà lo stile della foto`
- <a id="r2"></a>**R2** — Senza il campo la card esce identica a prima, e un valore non valido vale come nessun valore.
  - Verifica: [image-framing.php](../../../tests/php/image-framing.php) › `card senza framing: lo style non deve esserci`
  - Verifica: [image-framing.php](../../../tests/php/image-framing.php) › `card con framing non valido: diversa da quella senza`
- <a id="r3"></a>**R3** — Il campo è descritto nel README, nell'interfaccia pubblica.
  - Verifica: [README.md](../../../README.md) › `Parte di una foto da tenere`

## Rischi

Nessuno aperto. Il riquadro che non nasconde la foto ingrandita è spiegato nel README, accanto al campo.

## Out of scope

- La scelta della parte da tenere: la fa il sito, il plugin la mostra.
- Le foto dei percorsi, dei punti di interesse e delle aree.

## Moduli toccati

- `includes/image-framing.php`: lo stile della foto, usato anche dal tema;
- `includes/grid.php`, `assets/js/search.js`, `assets/js/search-logic.js`: la foto delle card;
- `index.php` (0.15.0), `README.md`, `CHANGELOG.md`;
- `tests/php/image-framing.php`, `tests/js/search-logic.test.js`.
