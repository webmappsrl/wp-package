<?php
/**
 * Parte di una foto da tenere quando il riquadro la taglia (oc:9215): un punto e un ingrandimento, scelti dal sito. Lo usano
 * le card del plugin (`image.framing`) e il tema per le sue foto, così la regola CSS è scritta una volta sola.
 *
 * @package wp-package
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stile in linea di un'immagine con `object-fit: cover`, che mostra la parte scelta. Con una posizione in percentuale il punto
 * al 30% della foto sta al 30% del riquadro, quindi si vede a ogni larghezza; l'ingrandimento parte da lì. Si usa la proprietà
 * `scale` e non `transform`, che le card usano già al passaggio del mouse. La copia JavaScript è `imageFramingStyle()` di
 * `assets/js/search-logic.js`.
 *
 * @param mixed $framing `[ 'x' => 0-100, 'y' => 0-100, 'zoom' => 1-4 ]`, numeri; con un valore mancante o fuori misura vale come assente.
 * @return string '' al centro senza ingrandimento, che è già quello che fa il CSS.
 */
function wmwp_image_framing_style( $framing ): string {
	$values = [];
	foreach ( [ 'x' => [ 0, 100 ], 'y' => [ 0, 100 ], 'zoom' => [ 1, 4 ] ] as $key => [ $min, $max ] ) {
		$value = is_array( $framing ) ? ( $framing[ $key ] ?? null ) : null;
		// Scritto con >= e <=: NAN non passa
		if ( ! ( ( is_int( $value ) || is_float( $value ) ) && $value >= $min && $value <= $max ) ) {
			return '';
		}
		// Al massimo due decimali e sempre con il punto, qualunque siano la lingua e il php.ini del server: «33.33», «1.5», «0»
		$values[ $key ] = rtrim( rtrim( number_format( floor( $value * 100 + 0.5 ) / 100, 2, '.', '' ), '0' ), '.' );
	}
	[ 'x' => $x, 'y' => $y, 'zoom' => $zoom ] = $values;
	if ( '50' === $x && '50' === $y && '1' === $zoom ) {
		return '';
	}
	return "object-position:$x% $y%;transform-origin:$x% $y%" . ( '1' === $zoom ? '' : ";scale:$zoom" );
}
