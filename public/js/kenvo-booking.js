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
	var CORE_FIELDS = [ 'name', 'email', 'phone', 'notes' ];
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
		// With plain permalinks the REST URL already has a query string (?rest_route=...).
		if ( cfg.restUrl.indexOf( '?' ) > -1 ) {
			path = path.replace( '?', '&' );
		}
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

	/**
	 * Active meeting types. A page cached before version 1.1.0 has no types in its
	 * config, so describe the single type it was printed for.
	 */
	function getTypes() {
		if ( cfg.types && cfg.types.length ) {
			return cfg.types;
		}
		return [
			{
				slug: '',
				maxDate: cfg.maxDate,
				fields: [
					{ name: 'name', type: 'text', label: t.name, required: true, autocomplete: 'name' },
					{ name: 'email', type: 'email', label: t.email, required: true, autocomplete: 'email' },
					{ name: 'phone', type: 'tel', label: t.phone, autocomplete: 'tel' },
					{ name: 'notes', type: 'textarea', label: t.notes, maxlength: 2000 },
				],
			},
		];
	}

	function findType( types, slug ) {
		return types.filter( function ( type ) {
			return type.slug === slug;
		} )[ 0 ];
	}

	/* ---------- widget ---------- */

	function Widget( root ) {
		var types = getTypes();
		var slug = root.getAttribute( 'data-kenvo-cb-type' ) || '';

		this.root = root.querySelector( '.kenvo-cb__app' );
		this.choices = slug === 'all' && types.length > 1 ? types : null;
		this.start( this.choices ? null : findType( types, slug ) || findType( types, cfg.defaultType ) || types[ 0 ] );
	}

	/**
	 * Begin a booking: with the calendar of a type, or with the list of types.
	 */
	Widget.prototype.start = function ( type ) {
		var today = cfg.today.split( '-' );
		this.type = type;
		this.year = +today[ 0 ];
		this.month = +today[ 1 ];
		this.date = null;
		this.slot = null;
		if ( type ) {
			this.renderCalendar();
		} else {
			this.renderTypes();
		}
	};

	Widget.prototype.typeQuery = function () {
		return this.type.slug ? '&meeting_type=' + encodeURIComponent( this.type.slug ) : '';
	};

	Widget.prototype.renderTypes = function () {
		var self = this;
		this.clear();
		this.root.appendChild(
			h( 'div', { className: 'kenvo-cb__body' }, [
				h( 'p', { className: 'kenvo-cb__step', text: t.selectType } ),
				h(
					'div',
					{ className: 'kenvo-cb__types' },
					this.choices.map( function ( type ) {
						var card = h(
							'button',
							{
								type: 'button',
								className: 'kenvo-cb__type',
								onClick: function () {
									self.start( type );
								},
							},
							[
								h( 'span', { className: 'kenvo-cb__type-name', text: type.name } ),
								h( 'span', { className: 'kenvo-cb__type-duration', text: t.minutes.replace( '%d', type.duration ) } ),
								type.description ? h( 'span', { className: 'kenvo-cb__type-description', text: type.description } ) : null,
							]
						);
						if ( type.color ) {
							card.style.setProperty( '--kenvo-cb-type', type.color );
						}
						return card;
					} )
				),
			] )
		);
	};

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
		var maxKey = this.type.maxDate.slice( 0, 7 );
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
		var body = h( 'div', { className: 'kenvo-cb__body' }, [
			this.choices
				? this.backButton( function () {
						self.start( null );
				  } )
				: null,
			this.choices ? h( 'h4', { className: 'kenvo-cb__date', text: this.type.name } ) : null,
			h( 'p', { className: 'kenvo-cb__step', text: t.selectDate } ),
			header,
			grid,
		] );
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

		api( 'availability?month=' + key + this.typeQuery() )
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

		api( 'slots?date=' + this.date + this.typeQuery() )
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

	/**
	 * Render one field as defined in PHP (see the kenvo_cb_form_fields filter).
	 */
	Widget.prototype.field = function ( field ) {
		var id = 'kenvo-cb-' + field.name + '-' + Math.random().toString( 36 ).slice( 2, 8 );
		var label = h( 'label', { for: id, text: field.label + ( field.required ? ' *' : '' ) } );
		var attrs = {
			id: id,
			name: field.name,
			required: !! field.required,
			autocomplete: field.autocomplete || null,
		};

		if ( field.type === 'checkbox' ) {
			attrs.type = 'checkbox';
			attrs.value = '1';
			return h( 'p', { className: 'kenvo-cb__field is-checkbox' }, [ h( 'input', attrs ), label ] );
		}

		if ( field.type === 'select' ) {
			var options = [ h( 'option', { value: '', text: field.placeholder || t.choose } ) ].concat(
				( field.options || [] ).map( function ( option ) {
					return h( 'option', { value: option.value, text: option.label } );
				} )
			);
			return h( 'p', { className: 'kenvo-cb__field' }, [ label, h( 'select', attrs, options ) ] );
		}

		attrs.placeholder = field.placeholder || null;
		attrs.maxlength = field.maxlength || null;
		if ( field.type === 'textarea' ) {
			attrs.rows = '3';
			return h( 'p', { className: 'kenvo-cb__field' }, [ label, h( 'textarea', attrs ) ] );
		}
		attrs.type = field.type;
		return h( 'p', { className: 'kenvo-cb__field' }, [ label, h( 'input', attrs ) ] );
	};

	/**
	 * Request body: core fields at the top level, added fields under "fields".
	 */
	Widget.prototype.payload = function ( form ) {
		var data = new FormData( form );
		var body = {
			website: data.get( 'website' ) || '',
			start: this.slot.start,
			timezone: visitorTz,
			fields: {},
		};
		if ( this.type.slug ) {
			body.meeting_type = this.type.slug;
		}
		this.type.fields.forEach( function ( field ) {
			var value = data.get( field.name ) || '';
			if ( CORE_FIELDS.indexOf( field.name ) > -1 ) {
				body[ field.name ] = value;
			} else {
				body.fields[ field.name ] = field.type === 'checkbox' ? !! value : value;
			}
		} );
		return body;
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
					error.textContent = '';
					submit.disabled = true;
					submit.textContent = t.submitting;

					api( 'bookings', {
						method: 'POST',
						headers: { 'Content-Type': 'application/json' },
						body: JSON.stringify( self.payload( form ) ),
					} )
						.then( function ( booking ) {
							// An add-on can send the visitor elsewhere, such as to a payment page.
							if ( booking.redirect_url ) {
								submit.textContent = t.redirecting;
								window.location.assign( booking.redirect_url );
								return;
							}
							self.renderDone( booking );
						} )
						.catch( function ( err ) {
							submit.disabled = false;
							submit.textContent = t.confirm;
							error.textContent = '';
							error.appendChild( self.status( err.message, true ) );
						} );
				},
			},
			this.type.fields.map( this.field, this ).concat( [ trap, error, submit ] )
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
		form.querySelector( 'input, select, textarea' ).focus();
	};

	Widget.prototype.renderDone = function ( booking ) {
		var self = this;
		var confirmed = ! booking.status || booking.status === 'confirmed';
		this.clear();
		this.root.appendChild(
			h( 'div', { className: 'kenvo-cb__body kenvo-cb__done' }, [
				h( 'div', { className: 'kenvo-cb__check', 'aria-hidden': 'true', text: '✓' } ),
				h( 'h4', { text: confirmed ? t.booked : t.received } ),
				h( 'p', { text: formatLongDate( this.date ) + ' · ' + formatTime( this.slot.start ) + ' – ' + formatTime( this.slot.end ) } ),
				h( 'p', { text: confirmed ? t.bookedMsg : t.receivedMsg } ),
				confirmed && booking.meeting_url
					? h( 'p', {}, [
							h( 'a', { className: 'kenvo-cb__join', href: booking.meeting_url, target: '_blank', rel: 'noopener noreferrer', text: t.joinMeeting } ),
					  ] )
					: null,
				h( 'button', {
					type: 'button',
					className: 'kenvo-cb__back',
					onClick: function () {
						self.start( self.choices ? null : self.type );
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
