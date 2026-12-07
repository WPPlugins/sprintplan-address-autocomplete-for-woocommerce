( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		const countrySelect = document.getElementById( 'aafw-allowed-countries' );
		const clearButton = document.getElementById( 'aafw-clear-countries' );

		if ( ! countrySelect || ! clearButton ) {
			return;
		}

		clearButton.addEventListener( 'click', function () {
			Array.from( countrySelect.options ).forEach( function ( option ) {
				option.selected = false;
			} );
			countrySelect.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			countrySelect.focus();
		} );
	} );
} )();
