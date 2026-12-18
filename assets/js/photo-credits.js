/*
 * Pulsante «Credits foto» (includes/photo-credits.php, oc:9190): apre e chiude autore e crediti della foto.
 * Un solo listener sul documento per tutti i pulsanti della pagina, anche quelli aggiunti dopo.
 * `wmwpPhotoCredits.update( root, author, credits )` riscrive i valori quando la foto cambia (card delle aree).
 */
( function () {
	'use strict';

	function setOpen( root, open ) {
		root.classList.toggle( 'is-hidden', ! open );
		var button = root.querySelector( '.wmwp-credits__button' );
		if ( button ) {
			button.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		}
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest && event.target.closest( '.wmwp-credits__button' );
		if ( ! button ) {
			return;
		}
		var root = button.closest( '.wmwp-credits' );
		if ( root ) {
			setOpen( root, root.classList.contains( 'is-hidden' ) );
		}
	} );

	window.wmwpPhotoCredits = {
		/**
		 * Valori di un'altra foto: un campo vuoto si nasconde, il contenitore senza valori anche; si richiude sempre.
		 *
		 * @param {Element} root    Il contenitore `.wmwp-credits`.
		 * @param {?string} author  Autore della foto.
		 * @param {?string} credits Crediti della foto.
		 */
		update: function ( root, author, credits ) {
			if ( ! root ) {
				return;
			}
			var values = { author: author, credits: credits };
			var any = false;
			Object.keys( values ).forEach( function ( name ) {
				var value = ( values[ name ] || '' ).toString().trim();
				var field = root.querySelector( '[data-wmwp-credits="' + name + '"]' );
				if ( ! field ) {
					return;
				}
				var target = field.querySelector( '.wmwp-credits__value' );
				if ( target ) {
					target.textContent = value;
				}
				field.hidden = '' === value;
				any = any || '' !== value;
			} );
			root.hidden = ! any;
			setOpen( root, false );
		},
	};
} )();
