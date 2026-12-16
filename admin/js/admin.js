/**
 * Kenvo Calendar Booking – admin helpers.
 */
( function () {
	'use strict';

	function each( selector, callback, root ) {
		( root || document ).querySelectorAll( selector ).forEach( callback );
	}

	// Confirm destructive links.
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest( '[data-kenvo-confirm]' );
		if ( link && ! window.confirm( link.getAttribute( 'data-kenvo-confirm' ) ) ) {
			event.preventDefault();
		}
	} );

	// Copy buttons.
	each( '[data-kenvo-copy]', function ( button ) {
		var label = button.textContent;
		button.addEventListener( 'click', function () {
			var input = document.querySelector( button.getAttribute( 'data-kenvo-copy' ) );
			input.select();
			// The clipboard API needs HTTPS; fall back to the older command.
			if ( navigator.clipboard ) {
				navigator.clipboard.writeText( input.value );
			} else {
				document.execCommand( 'copy' );
			}
			button.textContent = button.getAttribute( 'data-kenvo-copied' );
			window.wp.a11y.speak( button.textContent );
			setTimeout( function () {
				button.textContent = label;
			}, 2000 );
		} );
	} );

	// Remember for this user that the welcome notice was dismissed. WordPress adds the button itself.
	each( '[data-kenvo-welcome]', function ( notice ) {
		notice.addEventListener( 'click', function ( event ) {
			if ( event.target.closest( '.notice-dismiss' ) ) {
				fetch( window.ajaxurl, {
					method: 'POST',
					credentials: 'same-origin',
					body: new URLSearchParams( {
						action: 'kenvo_cb_dismiss_welcome',
						_ajax_nonce: notice.getAttribute( 'data-kenvo-welcome' ),
					} ),
				} );
			}
		} );
	} );

	/* ---------- settings tabs ---------- */

	// Without JavaScript the tabs are plain links. Switching in place keeps unsaved changes.
	each( '[data-kenvo-tabs]', function ( list ) {
		var tabs = [].slice.call( list.querySelectorAll( '[data-kenvo-tab]' ) );
		var form = document.getElementById( 'kenvo-cb-settings-form' );

		function panelOf( tab ) {
			return document.getElementById( 'kenvo-cb-panel-' + tab.getAttribute( 'data-kenvo-tab' ) );
		}

		function show( current ) {
			tabs.forEach( function ( tab ) {
				var active = tab === current;
				tab.classList.toggle( 'nav-tab-active', active );
				tab.setAttribute( 'aria-selected', String( active ) );
				tab.tabIndex = active ? 0 : -1;
				panelOf( tab ).hidden = ! active;
			} );
			window.history.replaceState( null, '', current.href );
			// options.php returns to this address after saving.
			form.elements._wp_http_referer.value = current.getAttribute( 'href' );
		}

		list.setAttribute( 'role', 'tablist' );
		tabs.forEach( function ( tab, i ) {
			var active = tab.classList.contains( 'nav-tab-active' );
			tab.setAttribute( 'role', 'tab' );
			tab.setAttribute( 'aria-controls', panelOf( tab ).id );
			tab.setAttribute( 'aria-selected', String( active ) );
			tab.removeAttribute( 'aria-current' );
			tab.tabIndex = active ? 0 : -1;
			panelOf( tab ).setAttribute( 'role', 'tabpanel' );
			panelOf( tab ).setAttribute( 'aria-labelledby', tab.id );

			tab.addEventListener( 'click', function ( event ) {
				if ( event.ctrlKey || event.metaKey || event.shiftKey ) {
					return; // Open in a new tab or window as usual.
				}
				event.preventDefault();
				show( tab );
			} );
			tab.addEventListener( 'keydown', function ( event ) {
				var step = { ArrowRight: 1, ArrowLeft: -1 }[ event.key ];
				var next;
				if ( event.key === ' ' ) {
					event.preventDefault();
					show( tab );
				}
				if ( ! step ) {
					return;
				}
				event.preventDefault();
				next = tabs[ ( i + ( document.dir === 'rtl' ? -step : step ) + tabs.length ) % tabs.length ];
				show( next );
				next.focus();
			} );
		} );

		// The browser cannot point at an invalid field on a hidden tab, so open that tab first.
		form.addEventListener(
			'invalid',
			function ( event ) {
				var panel = event.target.closest( '.kenvo-cb-panel' );
				if ( panel && panel.hidden && ! form.querySelector( '.kenvo-cb-panel:not([hidden]) :invalid' ) ) {
					show( document.getElementById( panel.getAttribute( 'aria-labelledby' ) ) );
				}
			},
			true
		);
	} );

	/* ---------- weekly hours ---------- */

	each( '.kenvo-cb-hours', function ( table ) {
		var rows = [].slice.call( table.querySelectorAll( '[data-kenvo-day]' ) );

		function parts( row ) {
			return {
				toggle: row.querySelector( '[data-kenvo-day-toggle]' ),
				start: row.querySelector( '[data-kenvo-start]' ),
				end: row.querySelector( '[data-kenvo-end]' ),
			};
		}

		function sync( row ) {
			var p = parts( row );
			var wrong = p.toggle.checked && p.start.value >= p.end.value;
			row.classList.toggle( 'is-off', ! p.toggle.checked );
			[ p.start, p.end ].forEach( function ( input ) {
				// A half-typed time in a hidden row would silently block saving.
				if ( ! p.toggle.checked && input.validity.badInput ) {
					input.value = input.defaultValue;
				}
			} );
			p.start.required = p.toggle.checked;
			p.end.required = p.toggle.checked;
			p.end.setCustomValidity( wrong ? table.getAttribute( 'data-kenvo-invalid' ) : '' );
		}

		rows.forEach( function ( row ) {
			var button = row.querySelector( '[data-kenvo-copy-hours]' );
			row.addEventListener( 'input', function () {
				sync( row );
			} );
			button.addEventListener( 'click', function () {
				var from = parts( row );
				rows.forEach( function ( other ) {
					var day = +other.getAttribute( 'data-kenvo-day' );
					var to = parts( other );
					if ( day >= 1 && day <= 5 ) {
						to.toggle.checked = true;
						to.start.value = from.start.value;
						to.end.value = from.end.value;
						sync( other );
					}
				} );
				window.wp.a11y.speak( button.textContent );
			} );
			sync( row );
		} );
	} );
} )();
