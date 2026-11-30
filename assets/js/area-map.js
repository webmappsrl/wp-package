/**
 * Mappa delle aree di un overlay (oc:9005): scelta di un'area con clic, Invio o Spazio, mai al passaggio del mouse.
 * Aggiorna `aria-pressed` delle aree, la card e il messaggio di stato, sempre con `textContent`: i testi vengono dai
 * layer dello shard e non sono HTML fidato. I testi tradotti (numero di percorsi, messaggio di stato) arrivano già
 * pronti dal server, nei dati JSON della mappa.
 */
( function () {
	'use strict';

	function setLang( el, lang ) {
		if ( lang ) {
			el.setAttribute( 'lang', lang );
		} else {
			el.removeAttribute( 'lang' );
		}
	}

	function init( root ) {
		var dataEl = root.querySelector( '.wmwp-area-map__data' );
		var card = root.querySelector( '.wmwp-area-map__card' );
		var status = root.querySelector( '.wmwp-area-map__status' );
		var areas = Array.prototype.slice.call( root.querySelectorAll( '[data-wmwp-area]' ) );
		var data;
		if ( ! dataEl || ! card || ! status ) {
			return;
		}
		try {
			data = JSON.parse( dataEl.textContent );
		} catch ( e ) {
			return;
		}
		function field( name ) {
			return card.querySelector( '[data-wmwp-area-card="' + name + '"]' );
		}
		// Testo in un elemento della card, se c'è: un template del tema può toglierne qualcuno
		function setText( name, text, lang ) {
			var el = field( name );
			if ( el ) {
				el.textContent = text;
				if ( undefined !== lang ) {
					setLang( el, lang );
				}
			}
		}
		function select( el ) {
			var item = data[ el.getAttribute( 'data-wmwp-area' ) ];
			var image = field( 'image' );
			var noImage = field( 'noimage' );
			var link = field( 'link' );
			if ( ! item ) {
				return;
			}
			areas.forEach( function ( area ) {
				area.setAttribute( 'aria-pressed', area === el ? 'true' : 'false' );
			} );
			setText( 'title', item.title, item.title_lang );
			setText( 'number', item.number );
			setText( 'word', item.word );
			setText( 'detail', item.detail );
			setText( 'description', item.description, item.description_lang );
			if ( image ) {
				if ( item.image ) {
					image.src = item.image;
				} else {
					image.removeAttribute( 'src' );
				}
				image.hidden = ! item.image;
			}
			if ( noImage ) {
				noImage.hidden = !! item.image;
			}
			if ( link ) {
				if ( item.link ) {
					link.href = item.link;
				} else {
					link.removeAttribute( 'href' );
				}
				link.hidden = ! item.link;
			}
			// Un solo annuncio: il nome e il numero di percorsi dell'area scelta
			status.textContent = item.status;
		}
		areas.forEach( function ( area ) {
			area.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				select( area );
			} );
			// Invio arriva come clic; Spazio no, perché l'area è un link con il ruolo di pulsante
			area.addEventListener( 'keydown', function ( event ) {
				if ( ' ' === event.key || 'Spacebar' === event.key ) {
					event.preventDefault();
					select( area );
				}
			} );
		} );
	}

	Array.prototype.forEach.call( document.querySelectorAll( '[data-wmwp-area-map]' ), init );
}() );
