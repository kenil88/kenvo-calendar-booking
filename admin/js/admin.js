/**
 * Kenvo Calendar Booking – admin helpers.
 */
( function () {
	'use strict';

	// Confirm destructive links.
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest( '[data-kenvo-confirm]' );
		if ( link && ! window.confirm( link.getAttribute( 'data-kenvo-confirm' ) ) ) {
			event.preventDefault();
		}
	} );

	// Copy buttons.
	document.querySelectorAll( '[data-kenvo-copy]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var input = document.querySelector( button.getAttribute( 'data-kenvo-copy' ) );
			if ( ! input ) {
				return;
			}
			input.select();
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( input.value );
			}
		} );
	} );

	// Grey out time inputs for days that are switched off.
	document.querySelectorAll( '[data-kenvo-day]' ).forEach( function ( row ) {
		var toggle = row.querySelector( '[data-kenvo-day-toggle]' );
		var times = row.querySelectorAll( 'input[type="time"]' );
		function sync() {
			times.forEach( function ( input ) {
				input.readOnly = ! toggle.checked;
				row.classList.toggle( 'is-off', ! toggle.checked );
			} );
		}
		toggle.addEventListener( 'change', sync );
		sync();
	} );
} )();
