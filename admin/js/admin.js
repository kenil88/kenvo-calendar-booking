/**
 * Kenvo Calendar Booking – admin helpers.
 */
( function () {
	'use strict';

	function each( selector, callback, root ) {
		( root || document ).querySelectorAll( selector ).forEach( callback );
	}

	function speak( text ) {
		window.wp.a11y.speak( text );
	}

	// Scripts do not trigger "input" by changing a value, but the rest of this file relies on it.
	function setValue( input, value ) {
		input.value = value;
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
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
			speak( button.textContent );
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

	/* ---------- settings ---------- */

	var form = document.getElementById( 'kenvo-cb-settings-form' );
	if ( ! form ) {
		return;
	}
	var preview = form.querySelector( '[data-kenvo-preview]' );
	var rows = [].slice.call( form.querySelectorAll( '[data-kenvo-day]' ) );

	each( '[data-kenvo-toast]', function ( toast ) {
		speak( toast.textContent.trim() );
		setTimeout( function () {
			toast.remove();
		}, 5000 );
	} );

	/* ---------- tabs ---------- */

	// Without JavaScript the tabs are plain links. Switching in place keeps unsaved changes.
	each( '[data-kenvo-tabs]', function ( list ) {
		var tabs = [].slice.call( list.querySelectorAll( '[data-kenvo-tab]' ) );
		var narrow = window.matchMedia( '(max-width: 959px)' );

		function panelOf( tab ) {
			return document.getElementById( 'kenvo-cb-panel-' + tab.getAttribute( 'data-kenvo-tab' ) );
		}

		function activate( current ) {
			tabs.forEach( function ( tab ) {
				var active = tab === current;
				tab.classList.toggle( 'is-active', active );
				tab.setAttribute( 'aria-selected', String( active ) );
				tab.tabIndex = active ? 0 : -1;
				panelOf( tab ).hidden = ! active;
			} );
			preview.hidden = preview.getAttribute( 'data-kenvo-preview' ).split( ' ' ).indexOf( current.getAttribute( 'data-kenvo-tab' ) ) < 0;
			// Keep the active tab in view when the bar scrolls sideways.
			list.scrollLeft += current.getBoundingClientRect().left - list.getBoundingClientRect().left - 16;
		}

		function show( tab ) {
			activate( tab );
			window.history.replaceState( null, '', tab.href );
			// options.php returns to this address after saving.
			form.elements._wp_http_referer.value = tab.getAttribute( 'href' );
		}

		function orient() {
			list.setAttribute( 'aria-orientation', narrow.matches ? 'horizontal' : 'vertical' );
		}

		list.setAttribute( 'role', 'tablist' );
		narrow.addEventListener( 'change', orient );
		orient();

		tabs.forEach( function ( tab, i ) {
			var panel = panelOf( tab );
			tab.setAttribute( 'role', 'tab' );
			tab.setAttribute( 'aria-controls', panel.id );
			tab.removeAttribute( 'aria-current' );
			panel.setAttribute( 'role', 'tabpanel' );
			panel.setAttribute( 'aria-labelledby', tab.id );

			tab.addEventListener( 'click', function ( event ) {
				if ( event.ctrlKey || event.metaKey || event.shiftKey ) {
					return; // Open in a new tab or window as usual.
				}
				event.preventDefault();
				show( tab );
			} );
			tab.addEventListener( 'keydown', function ( event ) {
				var side = document.dir === 'rtl' ? -1 : 1;
				var next = {
					ArrowDown: i + 1,
					ArrowUp: i - 1,
					ArrowRight: i + side,
					ArrowLeft: i - side,
					Home: 0,
					End: tabs.length - 1,
					' ': i,
				}[ event.key ];
				if ( next === undefined ) {
					return;
				}
				event.preventDefault();
				next = tabs[ ( next + tabs.length ) % tabs.length ];
				show( next );
				next.focus();
			} );
		} );
		activate( list.querySelector( '.is-active' ) );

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

	/* ---------- controls ---------- */

	each( '[data-kenvo-step]', function ( button ) {
		button.addEventListener( 'click', function () {
			var input = button.parentNode.querySelector( 'input' );
			var value = ( parseInt( input.value, 10 ) || 0 ) + +button.getAttribute( 'data-kenvo-step' );
			setValue( input, Math.min( +input.max, Math.max( +input.min, value ) ) );
		} );
	} );

	// The number input is the setting. Choosing a preset fills it in.
	each( '[data-kenvo-length]', function ( group ) {
		var input = group.querySelector( 'input[type="number"]' );
		group.addEventListener( 'change', function ( event ) {
			if ( event.target.type !== 'radio' ) {
				return;
			}
			var custom = event.target.value === 'custom';
			group.classList.toggle( 'is-custom', custom );
			if ( ! custom ) {
				setValue( input, event.target.value );
			}
		} );
	} );

	each( '[data-kenvo-token]', function ( chip ) {
		chip.addEventListener( 'click', function () {
			var input = document.getElementById( chip.getAttribute( 'data-kenvo-target' ) );
			input.setRangeText( chip.getAttribute( 'data-kenvo-token' ), input.selectionStart, input.selectionEnd, 'end' );
			input.focus();
			setValue( input, input.value );
		} );
	} );

	/* ---------- weekly hours ---------- */

	function parts( row ) {
		return {
			toggle: row.querySelector( '[data-kenvo-day-toggle]' ),
			start: row.querySelector( '[data-kenvo-start]' ),
			end: row.querySelector( '[data-kenvo-end]' ),
		};
	}

	function minutes( time ) {
		var p = time.split( ':' );
		return p[ 0 ] * 60 + +p[ 1 ];
	}

	/**
	 * Open hours in minutes after midnight, by day of the week. Closed days are missing.
	 */
	function openHours() {
		var open = {};
		rows.forEach( function ( row ) {
			var p = parts( row );
			if ( p.toggle.checked && p.start.value && p.end.value > p.start.value ) {
				open[ row.getAttribute( 'data-kenvo-day' ) ] = [ minutes( p.start.value ), minutes( p.end.value ) ];
			}
		} );
		return open;
	}

	function syncRow( row ) {
		var p = parts( row );
		var on = p.toggle.checked;
		row.classList.toggle( 'is-off', ! on );
		[ p.start, p.end ].forEach( function ( input ) {
			// A half-typed time in a hidden row would silently block saving.
			if ( ! on && input.validity.badInput ) {
				input.value = input.defaultValue;
			}
			input.required = on;
		} );
		p.end.setCustomValidity( on && p.start.value >= p.end.value ? row.parentNode.getAttribute( 'data-kenvo-invalid' ) : '' );
	}

	rows.forEach( function ( row ) {
		each(
			'[data-kenvo-copy-hours]',
			function ( button ) {
				button.addEventListener( 'click', function () {
					var from = parts( row );
					var all = button.getAttribute( 'data-kenvo-copy-hours' ) === 'all';
					rows.forEach( function ( other ) {
						var day = +other.getAttribute( 'data-kenvo-day' );
						var to = parts( other );
						if ( all || ( day >= 1 && day <= 5 ) ) {
							to.toggle.checked = true;
							to.start.value = from.start.value;
							to.end.value = from.end.value;
						}
					} );
					refresh();
					speak( row.parentNode.getAttribute( 'data-kenvo-copied' ) );
				} );
			},
			row
		);
	} );

	function renderWeek( open ) {
		each( '[data-kenvo-week]', function ( day ) {
			var hours = open[ day.getAttribute( 'data-kenvo-week' ) ];
			var bar = day.querySelector( '.kenvo-cb-week__track span' );
			bar.style.top = hours ? hours[ 0 ] / 14.4 + '%' : '';
			bar.style.height = hours ? ( hours[ 1 ] - hours[ 0 ] ) / 14.4 + '%' : '0';
			day.querySelector( '.kenvo-cb-week__hours' ).textContent = hours
				? day.parentNode.getAttribute( 'data-kenvo-hours-label' ).replace( '%s', function () {
						return number( Math.round( ( hours[ 1 ] - hours[ 0 ] ) / 6 ) / 10 );
				  } )
				: '–';
		} );
	}

	/* ---------- preview ---------- */

	var DAY = 86400000;
	var lang = document.documentElement.lang || undefined;
	var color = document.getElementById( 'kenvo-cb-preview-color' );

	function number( value ) {
		return new Intl.NumberFormat( lang ).format( value );
	}

	// Dates and times in the site's language, like the booking calendar, not the user's.
	function siteFormat( options, date ) {
		options.timeZone = 'UTC';
		try {
			return new Intl.DateTimeFormat( preview.getAttribute( 'data-kenvo-locale' ), options ).format( date );
		} catch ( e ) {
			return new Intl.DateTimeFormat( undefined, options ).format( date ); // Some WordPress locales are not valid here.
		}
	}

	// Black or white, whichever is easier to read on the colour.
	function readableOn( hex ) {
		var lum = [ 0.2126, 0.7152, 0.0722 ].reduce( function ( sum, weight, i ) {
			return sum + weight * Math.pow( parseInt( hex.substr( 1 + i * 2, 2 ), 16 ) / 255, 2.2 );
		}, 0 );
		return lum > 0.18 ? '#000' : '#fff';
	}

	function add( parent, className, text ) {
		var node = document.createElement( 'span' );
		node.className = className;
		node.textContent = text;
		parent.appendChild( node );
	}

	// Short names, or one-letter names in languages whose short names are too wide for the columns.
	function weekdayNames( weekStart ) {
		var pen = document.createElement( 'canvas' ).getContext( '2d' );
		var names = [ 'short', 'narrow' ].map( function ( style ) {
			return [ 0, 1, 2, 3, 4, 5, 6 ].map( function ( i ) {
				// 2023-01-01 was a Sunday.
				return siteFormat( { weekday: style }, new Date( Date.UTC( 2023, 0, 1 + ( ( weekStart + i ) % 7 ) ) ) );
			} );
		} );
		pen.font = '500 10px ' + window.getComputedStyle( preview ).fontFamily;
		return names[ 0 ].some( function ( name ) {
			return pen.measureText( name ).width > 27;
		} ) ? names[ 1 ] : names[ 0 ];
	}

	function renderPreview( open ) {
		var length = Math.max( 1, +document.getElementById( 'kenvo-cb-duration' ).value || 0 );
		var step = length + ( +document.getElementById( 'kenvo-cb-buffer' ).value || 0 );
		var weekStart = +preview.getAttribute( 'data-kenvo-week-start' );
		var label = preview.querySelector( '[data-kenvo-mock-length]' );
		var days = preview.querySelector( '.kenvo-cb-mock__days' );
		var times = preview.querySelector( '.kenvo-cb-mock__times' );
		// Days from today that can be booked. Today itself is left out, as it may be partly over.
		var today = new Date( preview.getAttribute( 'data-kenvo-today' ) + 'T00:00:00Z' );
		var todayDay = today.getUTCDay();
		var first = Math.max( 1, Math.ceil( ( +document.getElementById( 'kenvo-cb-notice' ).value || 0 ) / 24 ) );
		var last = Math.min( 365, +document.getElementById( 'kenvo-cb-max' ).value || 0 );
		var selected;
		var hours;
		var monthStart;
		var date;
		var offset;
		var i;

		preview.style.setProperty( '--kenvo-mock-accent', color.value );
		preview.style.setProperty( '--kenvo-mock-on-accent', readableOn( color.value ) );
		label.textContent = label.getAttribute( 'data-kenvo-mock-length' ).replace( '%d', number( length ) );

		// The first day that could be booked decides which month is shown.
		i = first;
		while ( i <= last && ! open[ ( todayDay + i ) % 7 ] ) {
			i++;
		}
		if ( i <= last ) {
			selected = i;
		}
		date = new Date( today.getTime() + ( selected || 0 ) * DAY );
		monthStart = new Date( Date.UTC( date.getUTCFullYear(), date.getUTCMonth(), 1 ) );
		preview.querySelector( '.kenvo-cb-mock__month' ).textContent = siteFormat( { month: 'long', year: 'numeric' }, monthStart );

		days.textContent = '';
		weekdayNames( weekStart ).forEach( function ( name ) {
			add( days, 'kenvo-cb-mock__dow', name );
		} );
		for ( i = ( monthStart.getUTCDay() - weekStart + 7 ) % 7; i > 0; i-- ) {
			add( days, '', '' );
		}
		for ( date = monthStart; date.getUTCMonth() === monthStart.getUTCMonth(); date = new Date( date.getTime() + DAY ) ) {
			offset = Math.round( ( date - today ) / DAY );
			if ( offset === selected ) {
				add( days, 'is-selected', date.getUTCDate() );
			} else {
				add( days, offset >= first && offset <= last && open[ date.getUTCDay() ] ? 'is-open' : '', date.getUTCDate() );
			}
		}

		// Same spacing as the real calendar: one start time every length + buffer.
		times.textContent = '';
		if ( selected !== undefined ) {
			hours = open[ ( todayDay + selected ) % 7 ];
			for ( i = hours[ 0 ]; i + length <= hours[ 1 ] && times.children.length < 4; i += step ) {
				add( times, times.children.length === 1 ? 'is-selected' : '', siteFormat( { hour: 'numeric', minute: '2-digit' }, new Date( i * 60000 ) ) );
			}
		}
		preview.querySelector( '.kenvo-cb-mock__empty' ).hidden = !! times.children.length;
	}

	/* ---------- unsaved changes ---------- */

	var bar = form.querySelector( '.kenvo-cb-savebar' );
	var message = bar.querySelector( '[role="status"]' );
	var submit = bar.querySelector( '[type="submit"]' );
	var saving = false;
	var saved;

	// Only the settings themselves, not the nonce or the address to return to.
	function state() {
		var out = [];
		new FormData( form ).forEach( function ( value, name ) {
			if ( name.indexOf( 'kenvo_cb_settings[' ) === 0 ) {
				out.push( name + '=' + value );
			}
		} );
		return out.join( '\n' );
	}

	function isDirty() {
		return state() !== saved;
	}

	function refresh() {
		rows.forEach( syncRow );
		each(
			'[role="switch"]',
			function ( input ) {
				input.setAttribute( 'aria-checked', String( input.checked ) );
			},
			form
		);
		var open = openHours();
		renderWeek( open );
		renderPreview( open );

		if ( saved === undefined ) {
			saved = state();
		}
		var dirty = isDirty();
		var text = message.getAttribute( dirty ? 'data-kenvo-dirty' : 'data-kenvo-clean' );
		bar.classList.toggle( 'is-dirty', dirty );
		if ( message.textContent !== text ) {
			message.textContent = text;
		}
	}

	function setSaving( on ) {
		saving = on;
		submit.disabled = on;
		bar.querySelector( '.spinner' ).classList.toggle( 'is-active', on );
	}

	form.addEventListener( 'input', refresh );
	form.addEventListener( 'change', refresh );
	form.addEventListener( 'submit', function () {
		setSaving( true );
	} );
	// The Back button can bring back the page as it was while saving.
	window.addEventListener( 'pageshow', function ( event ) {
		if ( event.persisted ) {
			setSaving( false );
		}
	} );
	window.addEventListener( 'beforeunload', function ( event ) {
		if ( ! saving && isDirty() ) {
			event.preventDefault();
			event.returnValue = ''; // Some browsers need this.
		}
	} );
	refresh();
} )();
