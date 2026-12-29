/**
 * Mappa delle aree di un overlay (oc:9005): scelta di un'area con clic, Invio o Spazio, mai al passaggio del mouse.
 * Aggiorna `aria-pressed` delle aree, la card e il messaggio di stato, con `textContent`: i testi vengono dai layer dello
 * shard e non sono HTML fidato. Solo la descrizione è HTML, già pulito dal server (`description_html`, oc:9257). I testi tradotti (numero di percorsi, messaggio di stato) arrivano già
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
		// Un template del tema più vecchio mette nei dati la sola `description`, che resta testo
		function setDescription( item ) {
			var el = field( 'description' );
			if ( 'string' !== typeof item.description_html ) {
				setText( 'description', item.description || '', item.description_lang );
			} else if ( el ) {
				el.innerHTML = item.description_html;
				setLang( el, item.description_lang );
			}
		}
		var image = field( 'image' );
		var credits = card.querySelector( '.wmwp-credits' );
		// L'originale non si carica (oc:9190): la card torna alla miniatura 400×200 di `data-wmwp-fallback`
		function useFallback() {
			var fallback = image && image.getAttribute( 'data-wmwp-fallback' );
			if ( fallback && image.getAttribute( 'src' ) !== fallback ) {
				image.src = fallback;
			}
		}
		if ( image ) {
			image.addEventListener( 'error', useFallback );
			// Errore arrivato prima dello script (`defer`)
			if ( image.complete && 0 === image.naturalWidth && image.currentSrc ) {
				useFallback();
			}
		}
		function select( el ) {
			var item = data[ el.getAttribute( 'data-wmwp-area' ) ];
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
			setDescription( item );
			if ( image ) {
				// La riserva prima di `src`: se l'originale fallisce subito, l'errore trova già quella giusta
				if ( item.image && item.fallback ) {
					image.setAttribute( 'data-wmwp-fallback', item.fallback );
				} else {
					image.removeAttribute( 'data-wmwp-fallback' );
				}
				if ( item.image ) {
					image.src = item.image;
				} else {
					image.removeAttribute( 'src' );
				}
				image.alt = item.alt || '';
				// Didascalia in un'altra lingua (il campo unico di Nova, in italiano, su una pagina inglese)
				setLang( image, item.alt ? item.alt_lang : null );
				image.hidden = ! item.image;
			}
			if ( credits && window.wmwpPhotoCredits ) {
				window.wmwpPhotoCredits.update( credits, item.author, item.credits );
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
