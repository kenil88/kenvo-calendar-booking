/**
 * Kenvo Calendar Booking – front-end widget.
 *
 * Vanilla JS, no dependencies. Dates are in the site timezone; slot times
 * arrive as UTC timestamps and are shown in the visitor's own timezone.
 */
( function () {
	'use strict';

	var cfg = window.kenvoCB;
	if ( ! cfg ) {
		return;
	}
	var t = cfg.i18n;
	var visitorTz = 'UTC';
	try {
		visitorTz = Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
	} catch ( e ) {}

	/* ---------- helpers ---------- */

	function h( tag, attrs, children ) {
		var node = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( key ) {
			var value = attrs[ key ];
			if ( value === null || value === undefined || value === false ) {
				return;
			}
			if ( key === 'className' ) {
				node.className = value;
			} else if ( key === 'text' ) {
				node.textContent = value;
			} else if ( key.indexOf( 'on' ) === 0 ) {
				node.addEventListener( key.slice( 2 ).toLowerCase(), value );
			} else {
				node.setAttribute( key, value === true ? '' : value );
			}
		} );
		( children || [] ).forEach( function ( child ) {
			if ( child ) {
				node.appendChild( typeof child === 'string' ? document.createTextNode( child ) : child );
			}
		} );
		return node;
	}

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	function ymd( y, m, d ) {
		return y + '-' + pad( m ) + '-' + pad( d );
	}

	function api( path, options ) {
		options = options || {};
		options.headers = Object.assign( { 'X-WP-Nonce': cfg.nonce }, options.headers || {} );
		return fetch( cfg.restUrl + path, options ).then( function ( res ) {
			return res.json().then( function ( body ) {
				if ( ! res.ok ) {
					throw new Error( ( body && body.message ) || t.error );
				}
				return body;
			} );
		} );
	}

	function fmt( options, value ) {
		try {
			return new Intl.DateTimeFormat( cfg.locale, options ).format( value );
		} catch ( e ) {
			return new Intl.DateTimeFormat( undefined, options ).format( value );
		}
	}

	function formatTime( ts ) {
		return fmt( { hour: 'numeric', minute: '2-digit', timeZone: visitorTz }, new Date( ts * 1000 ) );
	}

	function formatLongDate( dateStr ) {
		var p = dateStr.split( '-' );
		// Noon UTC keeps the calendar date stable when formatted in UTC.
		return fmt(
			{ weekday: 'long', month: 'long', day: 'numeric', year: 'numeric', timeZone: 'UTC' },
			new Date( Date.UTC( +p[ 0 ], +p[ 1 ] - 1, +p[ 2 ], 12 ) )
		);
	}

	/* ---------- widget ---------- */

	function Widget( root ) {
		var today = cfg.today.split( '-' );
		this.root = root.querySelector( '.kenvo-cb__app' );
		this.year = +today[ 0 ];
		this.month = +today[ 1 ];
		this.date = null;
		this.slot = null;
		this.renderCalendar();
	}

	Widget.prototype.clear = function () {
		this.root.textContent = '';
	};

	Widget.prototype.status = function ( text, isError ) {
		return h( 'p', { className: 'kenvo-cb__status' + ( isError ? ' is-error' : '' ), role: isError ? 'alert' : null, text: text } );
	};

	Widget.prototype.monthKey = function ( y, m ) {
		return y + '-' + pad( m );
	};

	Widget.prototype.renderCalendar = function () {
		var self = this;
		var minKey = cfg.today.slice( 0, 7 );
		var maxKey = cfg.maxDate.slice( 0, 7 );
		var key = this.monthKey( this.year, this.month );

		this.clear();

		var label = fmt( { month: 'long', year: 'numeric', timeZone: 'UTC' }, new Date( Date.UTC( this.year, this.month - 1, 15 ) ) );
		var header = h( 'div', { className: 'kenvo-cb__header' }, [
			h( 'button', {
				type: 'button',
				className: 'kenvo-cb__nav',
				'aria-label': t.prevMonth,
				disabled: key <= minKey,
				onClick: function () {
					self.shift( -1 );
				},
				text: '‹',
			} ),
			h( 'h4', { className: 'kenvo-cb__month', text: label } ),
			h( 'button', {
				type: 'button',
				className: 'kenvo-cb__nav',
				'aria-label': t.nextMonth,
				disabled: key >= maxKey,
				onClick: function () {
					self.shift( 1 );
				},
				text: '›',
			} ),
		] );

		var grid = h( 'div', { className: 'kenvo-cb__grid', role: 'grid' } );
		var body = h( 'div', { className: 'kenvo-cb__body' }, [ h( 'p', { className: 'kenvo-cb__step', text: t.selectDate } ), header, grid ] );
		this.root.appendChild( body );
		this.root.appendChild( h( 'p', { className: 'kenvo-cb__tz', text: t.timezoneNote.replace( '%s', visitorTz ) } ) );

		// Weekday headings.
		for ( var i = 0; i < 7; i++ ) {
			var dow = ( cfg.startOfWeek + i ) % 7;
			// 2023-01-01 was a Sunday.
			grid.appendChild(
				h( 'span', { className: 'kenvo-cb__dow', 'aria-hidden': 'true', text: fmt( { weekday: 'short', timeZone: 'UTC' }, new Date( Date.UTC( 2023, 0, 1 + dow, 12 ) ) ) } )
			);
		}

		var loading = this.status( t.loading );
		body.appendChild( loading );

		api( 'availability?month=' + key )
			.then( function ( res ) {
				loading.remove();
				var available = {};
				( res.dates || [] ).forEach( function ( d ) {
					available[ d ] = true;
				} );

				var first = new Date( self.year, self.month - 1, 1 ).getDay();
				var blanks = ( first - cfg.startOfWeek + 7 ) % 7;
				var days = new Date( self.year, self.month, 0 ).getDate();

				for ( var b = 0; b < blanks; b++ ) {
					grid.appendChild( h( 'span', { className: 'kenvo-cb__day is-empty' } ) );
				}
				for ( var d = 1; d <= days; d++ ) {
					var dateStr = ymd( self.year, self.month, d );
					if ( available[ dateStr ] ) {
						grid.appendChild(
							h( 'button', {
								type: 'button',
								className: 'kenvo-cb__day is-available',
								'aria-label': formatLongDate( dateStr ),
								'data-date': dateStr,
								onClick: function ( ev ) {
									self.date = ev.currentTarget.getAttribute( 'data-date' );
									self.renderSlots();
								},
								text: String( d ),
							} )
						);
					} else {
						grid.appendChild( h( 'span', { className: 'kenvo-cb__day', 'aria-disabled': 'true', text: String( d ) } ) );
					}
				}
				if ( ! res.dates || ! res.dates.length ) {
					body.appendChild( self.status( t.noDates ) );
				}
			} )
			.catch( function ( err ) {
				loading.remove();
				body.appendChild( self.status( err.message, true ) );
			} );
	};

	Widget.prototype.shift = function ( delta ) {
		this.month += delta;
		if ( this.month < 1 ) {
			this.month = 12;
			this.year--;
		} else if ( this.month > 12 ) {
			this.month = 1;
			this.year++;
		}
		this.renderCalendar();
	};

	Widget.prototype.backButton = function ( handler ) {
		return h( 'button', { type: 'button', className: 'kenvo-cb__back', onClick: handler, text: '← ' + t.back } );
	};

	Widget.prototype.renderSlots = function () {
		var self = this;
		this.clear();

		var list = h( 'div', { className: 'kenvo-cb__slots' } );
		var wrap = h( 'div', { className: 'kenvo-cb__body' }, [
			this.backButton( function () {
				self.renderCalendar();
			} ),
			h( 'p', { className: 'kenvo-cb__step', text: t.selectTime } ),
			h( 'h4', { className: 'kenvo-cb__date', text: formatLongDate( this.date ) } ),
			list,
		] );
		this.root.appendChild( wrap );
		this.root.appendChild( h( 'p', { className: 'kenvo-cb__tz', text: t.timezoneNote.replace( '%s', visitorTz ) } ) );

		var loading = this.status( t.loading );
		wrap.appendChild( loading );

		api( 'slots?date=' + this.date )
			.then( function ( res ) {
				loading.remove();
				if ( ! res.slots || ! res.slots.length ) {
					wrap.appendChild( self.status( t.noSlots ) );
					return;
				}
				res.slots.forEach( function ( slot ) {
					list.appendChild(
						h( 'button', {
							type: 'button',
							className: 'kenvo-cb__slot',
							onClick: function () {
								self.slot = slot;
								self.renderForm();
							},
							text: formatTime( slot.start ),
						} )
					);
				} );
			} )
			.catch( function ( err ) {
				loading.remove();
				wrap.appendChild( self.status( err.message, true ) );
			} );
	};

	Widget.prototype.field = function ( name, label, type, required ) {
		var id = 'kenvo-cb-' + name + '-' + Math.random().toString( 36 ).slice( 2, 8 );
		var input =
			type === 'textarea'
				? h( 'textarea', { id: id, name: name, rows: '3', maxlength: '2000' } )
				: h( 'input', { id: id, name: name, type: type, required: required, autocomplete: name === 'phone' ? 'tel' : name } );
		return h( 'p', { className: 'kenvo-cb__field' }, [ h( 'label', { for: id, text: label + ( required ? ' *' : '' ) } ), input ] );
	};

	Widget.prototype.renderForm = function () {
		var self = this;
		var slot = this.slot;
		this.clear();

		var error = h( 'div', { className: 'kenvo-cb__error' } );
		var submit = h( 'button', { type: 'submit', className: 'kenvo-cb__submit', text: t.confirm } );

		// Honeypot: hidden from people and assistive tech; bots tend to fill it.
		var trap = h( 'div', { className: 'kenvo-cb__hp', 'aria-hidden': 'true' }, [
			h( 'label', { text: 'Website' }, [ h( 'input', { type: 'text', name: 'website', tabindex: '-1', autocomplete: 'off' } ) ] ),
		] );

		var form = h(
			'form',
			{
				className: 'kenvo-cb__form',
				novalidate: false,
				onSubmit: function ( ev ) {
					ev.preventDefault();
					var data = new FormData( form );
					error.textContent = '';
					submit.disabled = true;
					submit.textContent = t.submitting;

					api( 'bookings', {
						method: 'POST',
						headers: { 'Content-Type': 'application/json' },
						body: JSON.stringify( {
							name: data.get( 'name' ),
							email: data.get( 'email' ),
							phone: data.get( 'phone' ) || '',
							notes: data.get( 'notes' ) || '',
							website: data.get( 'website' ) || '',
							start: slot.start,
							timezone: visitorTz,
						} ),
					} )
						.then( function () {
							self.renderDone();
						} )
						.catch( function ( err ) {
							submit.disabled = false;
							submit.textContent = t.confirm;
							error.textContent = '';
							error.appendChild( self.status( err.message, true ) );
						} );
				},
			},
			[
				this.field( 'name', t.name, 'text', true ),
				this.field( 'email', t.email, 'email', true ),
				this.field( 'phone', t.phone, 'tel', false ),
				this.field( 'notes', t.notes, 'textarea', false ),
				trap,
				error,
				submit,
			]
		);

		this.root.appendChild(
			h( 'div', { className: 'kenvo-cb__body' }, [
				this.backButton( function () {
					self.renderSlots();
				} ),
				h( 'p', { className: 'kenvo-cb__step', text: t.yourDetails } ),
				h( 'h4', { className: 'kenvo-cb__date', text: formatLongDate( this.date ) + ' · ' + formatTime( slot.start ) + ' – ' + formatTime( slot.end ) } ),
				form,
			] )
		);
		form.querySelector( 'input' ).focus();
	};

	Widget.prototype.renderDone = function () {
		var self = this;
		this.clear();
		this.root.appendChild(
			h( 'div', { className: 'kenvo-cb__body kenvo-cb__done' }, [
				h( 'div', { className: 'kenvo-cb__check', 'aria-hidden': 'true', text: '✓' } ),
				h( 'h4', { text: t.booked } ),
				h( 'p', { text: formatLongDate( this.date ) + ' · ' + formatTime( this.slot.start ) + ' – ' + formatTime( this.slot.end ) } ),
				h( 'p', { text: t.bookedMsg } ),
				h( 'button', {
					type: 'button',
					className: 'kenvo-cb__back',
					onClick: function () {
						self.date = null;
						self.slot = null;
						self.renderCalendar();
					},
					text: t.bookAnother,
				} ),
			] )
		);
	};

	function boot() {
		document.querySelectorAll( '[data-kenvo-cb]' ).forEach( function ( root ) {
			if ( ! root.kenvoCB ) {
				root.kenvoCB = new Widget( root );
			}
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}
} )();
