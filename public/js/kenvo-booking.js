/**
 * Kenvo Calendar Booking – front-end widget.
 *
 * Vanilla JS, no dependencies. Calendar dates are in the site timezone; slot times
 * arrive as UTC timestamps and are shown in the timezone the visitor picks.
 */
( function () {
	'use strict';

	var cfg = window.kenvoCB;
	if ( ! cfg ) {
		return;
	}

	// Fallbacks for pages cached before these strings existed. Current pages send translated ones.
	var t = Object.assign(
		{
			next: 'Next',
			retry: 'Try again',
			pickAnother: 'Pick another time',
			timezone: 'Timezone',
			videoCall: 'Video call',
			unavailable: 'Unavailable',
			timesFound: 'Available times: %1$d. %2$s',
			addToCalendar: 'Add to calendar',
			minutes: '%d min',
			eventTitle: '%1$s with %2$s',
			eventDescription: 'Your booking with %s.',
			joinLabel: 'Join the meeting:',
		},
		cfg.i18n
	);
	var CORE_FIELDS = [ 'name', 'email', 'phone', 'notes' ];
	var LONG_DATE = { weekday: 'long', month: 'long', day: 'numeric', year: 'numeric' };
	var SVG_NS = 'http://www.w3.org/2000/svg';

	// 24 x 24 stroke icons.
	var ICONS = {
		clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M12 7v5l3 2',
		video: 'M4 6h10a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1M15 10.5l6-3.5v10l-6-3.5',
		globe: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.500 5.600 12 3z',
		calendar: 'M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1M4 10h16M8 3v4M16 3v4',
		left: 'M15 5l-7 7 7 7',
		right: 'M9 5l7 7-7 7',
		check: 'M5 12.500l4.500 4.500L19 7.500',
		alert: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M12 8v5M12 16v.1',
	};

	// Browsers still report some retired timezone names, which PHP does not accept.
	var TZ_ALIASES = {
		'Africa/Asmera': 'Africa/Asmara',
		'America/Buenos_Aires': 'America/Argentina/Buenos_Aires',
		'America/Catamarca': 'America/Argentina/Catamarca',
		'America/Coral_Harbour': 'America/Atikokan',
		'America/Cordoba': 'America/Argentina/Cordoba',
		'America/Godthab': 'America/Nuuk',
		'America/Indianapolis': 'America/Indiana/Indianapolis',
		'America/Jujuy': 'America/Argentina/Jujuy',
		'America/Louisville': 'America/Kentucky/Louisville',
		'America/Mendoza': 'America/Argentina/Mendoza',
		'Asia/Calcutta': 'Asia/Kolkata',
		'Asia/Katmandu': 'Asia/Kathmandu',
		'Asia/Rangoon': 'Asia/Yangon',
		'Asia/Saigon': 'Asia/Ho_Chi_Minh',
		'Atlantic/Faeroe': 'Atlantic/Faroe',
		'Etc/UTC': 'UTC',
		'Etc/GMT': 'UTC',
		GMT: 'UTC',
		'Pacific/Ponape': 'Pacific/Pohnpei',
		'Pacific/Truk': 'Pacific/Chuuk',
	};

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

	function icon( name ) {
		var svg = document.createElementNS( SVG_NS, 'svg' );
		var path = document.createElementNS( SVG_NS, 'path' );
		svg.setAttribute( 'viewBox', '0 0 24 24' );
		svg.setAttribute( 'class', 'kenvo-cb__icon' );
		svg.setAttribute( 'aria-hidden', 'true' );
		svg.setAttribute( 'focusable', 'false' );
		path.setAttribute( 'd', ICONS[ name ] );
		svg.appendChild( path );
		return svg;
	}

	// Fill in %s, %d, %1$s... in order. Functions, because "$" is special in a replacement string.
	function sprintf( text ) {
		var args = [].slice.call( arguments, 1 );
		return args.reduce( function ( out, arg, i ) {
			return out.replace( new RegExp( '%(?:' + ( i + 1 ) + '\\$)?[sd]' ), function () {
				return arg;
			} );
		}, text );
	}

	// Bring a new step into view if it starts off screen.
	function reveal( node ) {
		var top = node.getBoundingClientRect().top;
		if ( top < 0 || top > window.innerHeight * 0.6 ) {
			node.scrollIntoView( {
				block: 'start',
				behavior: window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches ? 'auto' : 'smooth',
			} );
		}
	}

	function uid( name ) {
		return 'kenvo-cb-' + name + '-' + Math.random().toString( 36 ).slice( 2, 8 );
	}

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	function ymd( y, m, d ) {
		return y + '-' + pad( m ) + '-' + pad( d );
	}

	function addDays( dateStr, count ) {
		var date = new Date( dateStr + 'T12:00:00Z' );
		date.setUTCDate( date.getUTCDate() + count );
		return date.toISOString().slice( 0, 10 );
	}

	// Same day in another month, or that month's last day.
	function addMonths( dateStr, count ) {
		var p = dateStr.split( '-' );
		var last = new Date( Date.UTC( +p[ 0 ], +p[ 1 ] + count, 0 ) );
		return ymd( last.getUTCFullYear(), last.getUTCMonth() + 1, Math.min( +p[ 2 ], last.getUTCDate() ) );
	}

	function apiError( message, code ) {
		var error = new Error( message || t.error );
		error.code = code;
		return error;
	}

	function api( path, options ) {
		options = options || {};
		options.headers = Object.assign( { 'X-WP-Nonce': cfg.nonce }, options.headers || {} );
		// With plain permalinks the REST URL already has a query string (?rest_route=...).
		if ( cfg.restUrl.indexOf( '?' ) > -1 ) {
			path = path.replace( '?', '&' );
		}
		return fetch( cfg.restUrl + path, options ).then(
			function ( res ) {
				return res.json().then(
					function ( body ) {
						if ( ! res.ok ) {
							throw apiError( body && body.message, body && body.code );
						}
						return body;
					},
					function () {
						throw apiError();
					}
				);
			},
			function () {
				throw apiError(); // Offline: the browser's own message is not helpful.
			}
		);
	}

	function fmt( options, value ) {
		try {
			return new Intl.DateTimeFormat( cfg.locale, options ).format( value );
		} catch ( e ) {
			return new Intl.DateTimeFormat( undefined, options ).format( value );
		}
	}

	function formatTime( ts, tz ) {
		return fmt( { hour: 'numeric', minute: '2-digit', timeZone: tz }, new Date( ts * 1000 ) );
	}

	// The date of a moment in a timezone.
	function formatDateIn( ts, tz ) {
		return fmt( Object.assign( { timeZone: tz }, LONG_DATE ), new Date( ts * 1000 ) );
	}

	// A calendar date. Noon UTC keeps it stable when formatted in UTC.
	function formatLongDate( dateStr ) {
		return formatDateIn( Date.parse( dateStr + 'T12:00:00Z' ) / 1000, 'UTC' );
	}

	function formatMinutes( type ) {
		var minutes = sprintf( t.minutes, type.duration );
		// Add-ons can set price_label with the kenvo_cb_frontend_config filter.
		return type.price_label ? type.price_label + ' · ' + minutes : minutes;
	}

	function currentTimezone( fallback ) {
		var tz = '';
		try {
			tz = Intl.DateTimeFormat().resolvedOptions().timeZone;
		} catch ( e ) {}
		return TZ_ALIASES[ tz ] || tz || fallback;
	}

	/**
	 * Timezones by region: { Europe: [ 'Europe/Berlin', ... ], ... }.
	 */
	function timezoneGroups( selected ) {
		var zones = [];
		try {
			zones = Intl.supportedValuesOf( 'timeZone' );
		} catch ( e ) {} // Older browsers offer the detected timezone and UTC only.
		var groups = {};
		zones
			.map( function ( zone ) {
				return TZ_ALIASES[ zone ] || zone;
			} )
			.concat( selected, 'UTC' )
			.sort()
			.forEach( function ( zone, i, all ) {
				var region = zone.indexOf( '/' ) > -1 ? zone.split( '/' )[ 0 ] : 'UTC';
				if ( all.indexOf( zone ) === i ) {
					( groups[ region ] = groups[ region ] || [] ).push( zone );
				}
			} );
		return groups;
	}

	function zoneLabel( zone ) {
		return zone.replace( /_/g, ' ' );
	}

	/**
	 * Black or white, whichever is easier to read on a CSS colour.
	 */
	function readableOn( color ) {
		try {
			var ctx = h( 'canvas', { width: 1, height: 1 } ).getContext( '2d', { willReadFrequently: true } );
			ctx.fillStyle = color;
			ctx.fillRect( 0, 0, 1, 1 );
			var rgb = ctx.getImageData( 0, 0, 1, 1 ).data;
			var lum = [ 0.2126, 0.7152, 0.0722 ].reduce( function ( sum, weight, i ) {
				var c = rgb[ i ] / 255;
				return sum + weight * ( c <= 0.04045 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 ) );
			}, 0 );
			return 1.05 / ( lum + 0.05 ) >= ( lum + 0.05 ) / 0.05 ? '#fff' : '#000';
		} catch ( e ) {
			return '#fff';
		}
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

	/* ---------- calendar file (RFC 5545; mirrors class-kenvo-cb-ics.php) ---------- */

	function icsEscape( text ) {
		return String( text )
			.replace( /\\/g, '\\\\' )
			.replace( /([;,])/g, '\\$1' )
			.replace( /\r\n|\r|\n/g, '\\n' );
	}

	function icsDate( ms ) {
		return new Date( ms ).toISOString().replace( /[-:]|\.\d+/g, '' );
	}

	// At most 75 octets per line, without splitting a character.
	function icsFold( line ) {
		var out = '';
		var length = 0;
		Array.from( line ).forEach( function ( char ) {
			var code = char.codePointAt( 0 );
			var size = code < 0x80 ? 1 : code < 0x800 ? 2 : code < 0x10000 ? 3 : 4;
			if ( length + size > 75 ) {
				out += '\r\n ';
				length = 1;
			}
			out += char;
			length += size;
		} );
		return out;
	}

	function buildIcs( booking, type ) {
		var site = cfg.siteName || document.title;
		var description = sprintf( t.eventDescription, site );
		if ( booking.meeting_url ) {
			description += '\n' + t.joinLabel + ' ' + booking.meeting_url;
		}
		var lines = [
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Kenvo Calendar Booking//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'BEGIN:VEVENT',
			// Same UID as the emailed file, so importing both does not add the meeting twice.
			'UID:kenvo-cb-' + booking.id + '@' + ( cfg.siteHost || window.location.hostname ),
			'DTSTAMP:' + icsDate( Date.now() ),
			'DTSTART:' + icsDate( booking.start * 1000 ),
			'DTEND:' + icsDate( booking.end * 1000 ),
			'SUMMARY:' + icsEscape( type.name ? sprintf( t.eventTitle, type.name, site ) : site ),
			'DESCRIPTION:' + icsEscape( description ),
		];
		if ( booking.meeting_url ) {
			lines.push( 'URL:' + booking.meeting_url );
		}
		return lines.concat( 'END:VEVENT', 'END:VCALENDAR', '' ).map( icsFold ).join( '\r\n' );
	}

	/* ---------- widget ---------- */

	function Widget( root ) {
		var types = getTypes();
		var slug = root.getAttribute( 'data-kenvo-cb-type' ) || '';
		var title = root.querySelector( '.kenvo-cb__title' );

		this.root = root.querySelector( '.kenvo-cb__app' );
		this.title = title ? title.textContent : '';
		if ( title ) {
			title.remove(); // Shown inside the card instead.
		}
		this.tz = currentTimezone( 'UTC' );
		this.request = 0;

		// Step changes are announced here; a live region around the whole widget would read everything.
		this.root.removeAttribute( 'aria-live' );
		this.live = h( 'div', { className: 'kenvo-cb__sr', role: 'status', 'aria-live': 'polite' } );
		root.appendChild( this.live );

		var probe = h( 'span', { className: 'kenvo-cb__probe' } );
		this.root.appendChild( probe );
		this.root.style.setProperty( '--kenvo-cb-on-accent', readableOn( window.getComputedStyle( probe ).backgroundColor ) );

		this.choices = slug === 'all' && types.length > 1 ? types : null;
		this.start( this.choices ? null : findType( types, slug ) || findType( types, cfg.defaultType ) || types[ 0 ], false );
	}

	/**
	 * Begin a booking: with the calendar of a type, or with the list of types.
	 *
	 * @param {Object|null} type      Meeting type.
	 * @param {boolean}     moveFocus Whether the visitor caused this, so focus should follow.
	 */
	Widget.prototype.start = function ( type, moveFocus ) {
		this.type = type;
		this.date = null;
		this.slot = null;
		this.slots = null;
		this.loaded = null;
		this.cursor = null;
		this.month = cfg.today.slice( 0, 7 );
		this.request++;

		this.root.textContent = '';
		if ( type ) {
			this.renderShell();
			this.renderPick();
		} else {
			this.renderTypes();
		}
		if ( moveFocus ) {
			this.focusHeading( this.root );
			reveal( this.root );
			this.announce( type ? t.selectDate : t.selectType );
		}
	};

	Widget.prototype.announce = function ( text ) {
		this.live.textContent = text;
	};

	Widget.prototype.focusHeading = function ( container ) {
		var heading = container.querySelector( '[data-focus]' );
		if ( heading ) {
			heading.focus( { preventScroll: true } );
		}
	};

	Widget.prototype.typeQuery = function () {
		return this.type.slug ? '&meeting_type=' + encodeURIComponent( this.type.slug ) : '';
	};

	/**
	 * Notice with an optional action button.
	 */
	Widget.prototype.status = function ( text, isError, label, action ) {
		return h( 'div', { className: 'kenvo-cb__status' + ( isError ? ' is-error' : '' ), role: isError ? 'alert' : null }, [
			isError ? icon( 'alert' ) : null,
			h( 'span', { text: text } ),
			action ? h( 'button', { type: 'button', className: 'kenvo-cb__retry', onClick: action, text: label } ) : null,
		] );
	};

	Widget.prototype.backButton = function ( handler ) {
		return h( 'button', { type: 'button', className: 'kenvo-cb__back', onClick: handler }, [ icon( 'left' ), t.back ] );
	};

	/* ---------- meeting type cards ---------- */

	Widget.prototype.renderTypes = function () {
		var self = this;
		this.root.className = 'kenvo-cb__app is-types';
		this.root.appendChild(
			h( 'div', { className: 'kenvo-cb__main' }, [
				this.title ? h( 'h3', { className: 'kenvo-cb__title', text: this.title } ) : null,
				h( 'h4', { className: 'kenvo-cb__step', tabindex: '-1', 'data-focus': true, text: t.selectType } ),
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
									self.start( type, true );
								},
							},
							[
								h( 'span', { className: 'kenvo-cb__type-name', text: type.name } ),
								h( 'span', { className: 'kenvo-cb__type-duration' }, [ icon( 'clock' ), formatMinutes( type ) ] ),
								type.description ? h( 'span', { className: 'kenvo-cb__type-description', text: type.description } ) : null,
								h( 'span', { className: 'kenvo-cb__type-arrow' }, [ icon( 'right' ) ] ),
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

	/* ---------- two-panel shell ---------- */

	Widget.prototype.renderShell = function () {
		var self = this;
		var type = this.type;

		this.main = h( 'div', { className: 'kenvo-cb__main' } );
		this.root.className = 'kenvo-cb__app';
		this.root.appendChild(
			h( 'div', { className: 'kenvo-cb__aside' }, [
				this.choices
					? this.backButton( function () {
							self.start( null, true );
					  } )
					: null,
				this.title ? h( 'h3', { className: 'kenvo-cb__title', text: this.title } ) : null,
				type.name ? h( 'h4', { className: 'kenvo-cb__name', tabindex: '-1', 'data-focus': true, text: type.name } ) : null,
				type.duration || cfg.meet
					? h( 'ul', { className: 'kenvo-cb__meta' }, [
							type.duration ? h( 'li', {}, [ icon( 'clock' ), formatMinutes( type ) ] ) : null,
							cfg.meet ? h( 'li', {}, [ icon( 'video' ), h( 'span', { className: 'kenvo-cb__badge', text: t.videoCall } ) ] ) : null,
					  ] )
					: null,
				type.description ? h( 'p', { className: 'kenvo-cb__description', text: type.description } ) : null,
				this.timezoneField(),
			] )
		);
		this.root.appendChild( this.main );
	};

	Widget.prototype.timezoneField = function () {
		var self = this;
		var id = uid( 'tz' );
		var groups = timezoneGroups( this.tz );
		var select = h(
			'select',
			{
				id: id,
				onChange: function () {
					self.tz = select.value;
					if ( self.onTimezone ) {
						self.onTimezone();
					}
				},
			},
			Object.keys( groups ).map( function ( region ) {
				return h(
					'optgroup',
					{ label: region },
					groups[ region ].map( function ( zone ) {
						return h( 'option', { value: zone, text: zoneLabel( zone ) } );
					} )
				);
			} )
		);
		select.value = this.tz;
		return h( 'div', { className: 'kenvo-cb__tz' }, [ h( 'label', { for: id }, [ icon( 'globe' ), t.timezone ] ), select ] );
	};

	/* ---------- step 1: date and time ---------- */

	Widget.prototype.renderPick = function ( moveFocus ) {
		var self = this;
		var labelId = uid( 'month' );

		function nav( delta, label, iconName ) {
			return h(
				'button',
				{
					type: 'button',
					className: 'kenvo-cb__nav',
					'aria-label': label,
					onClick: function ( ev ) {
						if ( ev.currentTarget.getAttribute( 'aria-disabled' ) !== 'true' ) {
							self.loadMonth( addMonths( self.month + '-01', delta ).slice( 0, 7 ) );
						}
					},
				},
				[ icon( iconName ) ]
			);
		}

		this.prev = nav( -1, t.prevMonth, 'left' );
		this.next = nav( 1, t.nextMonth, 'right' );
		this.monthLabel = h( 'h4', { className: 'kenvo-cb__month', id: labelId, 'aria-live': 'polite' } );
		this.grid = h( 'div', {
			className: 'kenvo-cb__grid',
			role: 'grid',
			tabindex: '-1',
			'aria-labelledby': labelId,
			onKeydown: function ( ev ) {
				self.onGridKey( ev );
			},
		} );
		this.calendarNote = h( 'div' );
		this.times = h( 'div', { className: 'kenvo-cb__times' } );
		this.pick = h( 'div', { className: 'kenvo-cb__pick' }, [
			h( 'div', { className: 'kenvo-cb__calendar' }, [
				h( 'div', { className: 'kenvo-cb__header' }, [ this.prev, this.monthLabel, this.next ] ),
				this.grid,
				this.calendarNote,
			] ),
			this.times,
		] );

		this.main.textContent = '';
		this.main.appendChild( this.pick );
		this.onTimezone = function () {
			if ( self.slots ) {
				self.renderSlots();
			}
		};

		this.loadMonth( this.month, moveFocus ? this.date : null );
		if ( this.date ) {
			this.loadSlots();
		}
	};

	/**
	 * Show a month, fetching its open dates if needed.
	 *
	 * @param {string} month     Y-m.
	 * @param {string} focusDate Optional. Date to focus once the days are shown.
	 */
	Widget.prototype.loadMonth = function ( month, focusDate ) {
		var self = this;
		var request = ++this.request;

		this.month = month;
		this.monthLabel.textContent = fmt( { month: 'long', year: 'numeric', timeZone: 'UTC' }, new Date( month + '-15T12:00:00Z' ) );
		// Not "disabled", which would drop keyboard focus when the last month is reached.
		this.prev.setAttribute( 'aria-disabled', String( month <= cfg.today.slice( 0, 7 ) ) );
		this.next.setAttribute( 'aria-disabled', String( month >= this.type.maxDate.slice( 0, 7 ) ) );
		this.calendarNote.textContent = '';

		if ( this.loaded && this.loaded.month === month ) {
			this.renderDays( focusDate );
			return;
		}
		if ( focusDate ) {
			this.grid.focus(); // Keeps focus in the calendar while the day buttons are replaced.
		}
		this.renderDays( null, true );

		api( 'availability?month=' + month + this.typeQuery() )
			.then( function ( res ) {
				if ( request !== self.request ) {
					return; // The visitor has moved on.
				}
				var dates = {};
				( res.dates || [] ).forEach( function ( date ) {
					dates[ date ] = true;
				} );
				self.loaded = { month: month, dates: dates };
				self.renderDays( focusDate );
				if ( ! Object.keys( dates ).length ) {
					self.calendarNote.appendChild( self.status( t.noDates ) );
					self.announce( t.noDates );
				}
			} )
			.catch( function ( err ) {
				if ( request !== self.request ) {
					return;
				}
				self.grid.textContent = '';
				self.calendarNote.appendChild(
					self.status( err.message, true, t.retry, function () {
						self.grid.focus();
						self.loadMonth( month, focusDate );
					} )
				);
			} );
	};

	/**
	 * Fill the grid with the days of the month, or with placeholders while loading.
	 */
	Widget.prototype.renderDays = function ( focusDate, loading ) {
		var self = this;
		var p = this.month.split( '-' );
		var count = new Date( Date.UTC( +p[ 0 ], +p[ 1 ], 0 ) ).getUTCDate();
		var blanks = ( new Date( this.month + '-01T12:00:00Z' ).getUTCDay() - cfg.startOfWeek + 7 ) % 7;
		var dates = loading ? {} : this.loaded.dates;
		var available = Object.keys( dates ).sort();
		var row;
		var i;

		function addCell( child, selected ) {
			if ( ! row || row.children.length === 7 ) {
				row = h( 'div', { className: 'kenvo-cb__row', role: 'row' } );
				self.grid.appendChild( row );
			}
			row.appendChild( h( 'div', { role: 'gridcell', className: 'kenvo-cb__cell', 'aria-selected': selected ? 'true' : null }, [ child ] ) );
		}

		this.grid.textContent = '';
		this.grid.setAttribute( 'aria-busy', String( !! loading ) );
		this.days = {};

		this.grid.appendChild(
			h(
				'div',
				{ className: 'kenvo-cb__row', role: 'row' },
				[ 0, 1, 2, 3, 4, 5, 6 ].map( function ( n ) {
					// 2023-01-01 was a Sunday.
					var day = new Date( Date.UTC( 2023, 0, 1 + ( ( cfg.startOfWeek + n ) % 7 ), 12 ) );
					return h( 'div', {
						className: 'kenvo-cb__dow',
						role: 'columnheader',
						'aria-label': fmt( { weekday: 'long', timeZone: 'UTC' }, day ),
						text: fmt( { weekday: 'short', timeZone: 'UTC' }, day ),
					} );
				} )
			)
		);

		// One day is in the tab order; the arrow keys move between the rest.
		this.cursor = focusDate;
		if ( ! this.cursor ) {
			this.cursor =
				this.date && this.date.slice( 0, 7 ) === this.month
					? this.date
					: available[ 0 ] || ( cfg.today.slice( 0, 7 ) === this.month ? cfg.today : this.month + '-01' );
		}

		for ( i = 0; i < blanks; i++ ) {
			addCell( null );
		}
		for ( i = 1; i <= count; i++ ) {
			if ( loading ) {
				addCell( h( 'span', { className: 'kenvo-cb__day kenvo-cb__skeleton' } ) );
			} else {
				addCell( this.dayButton( this.month + '-' + pad( i ), dates ), this.date === this.month + '-' + pad( i ) );
			}
		}
		while ( row.children.length < 7 ) {
			addCell( null );
		}

		if ( focusDate && ! loading ) {
			this.days[ focusDate ].focus();
		}
	};

	Widget.prototype.dayButton = function ( date, dates ) {
		var self = this;
		var open = !! dates[ date ];
		var button = h( 'button', {
			type: 'button',
			className:
				'kenvo-cb__day' + ( open ? ' is-available' : '' ) + ( date === cfg.today ? ' is-today' : '' ) + ( date === this.date ? ' is-selected' : '' ),
			tabindex: date === this.cursor ? '0' : '-1',
			'data-date': date,
			'aria-label': formatLongDate( date ) + ( open ? '' : ', ' + t.unavailable ),
			'aria-disabled': open ? null : 'true',
			'aria-current': date === cfg.today ? 'date' : null,
			text: String( +date.slice( 8 ) ),
			onClick: function () {
				self.moveCursor( date );
				if ( open ) {
					self.selectDate( date );
				}
			},
		} );
		this.days[ date ] = button;
		return button;
	};

	Widget.prototype.moveCursor = function ( date ) {
		if ( this.days[ this.cursor ] ) {
			this.days[ this.cursor ].tabIndex = -1;
		}
		this.cursor = date;
		this.days[ date ].tabIndex = 0;
		this.days[ date ].focus();
	};

	Widget.prototype.onGridKey = function ( ev ) {
		var date = ev.target.getAttribute( 'data-date' );
		if ( ! date || ev.altKey || ev.ctrlKey || ev.metaKey ) {
			return;
		}
		var rtl = window.getComputedStyle( this.grid ).direction === 'rtl';
		var column = ( new Date( date + 'T12:00:00Z' ).getUTCDay() - cfg.startOfWeek + 7 ) % 7;
		var target = {
			ArrowLeft: addDays( date, rtl ? 1 : -1 ),
			ArrowRight: addDays( date, rtl ? -1 : 1 ),
			ArrowUp: addDays( date, -7 ),
			ArrowDown: addDays( date, 7 ),
			Home: addDays( date, -column ),
			End: addDays( date, 6 - column ),
			PageUp: addMonths( date, -1 ),
			PageDown: addMonths( date, 1 ),
		}[ ev.key ];
		if ( ! target ) {
			return;
		}
		ev.preventDefault();

		var month = target.slice( 0, 7 );
		if ( month === this.month ) {
			this.moveCursor( target );
		} else if ( month >= cfg.today.slice( 0, 7 ) && month <= this.type.maxDate.slice( 0, 7 ) ) {
			this.loadMonth( month, target );
		}
	};

	Widget.prototype.selectDate = function ( date ) {
		var old = this.days[ this.date ];
		if ( old ) {
			old.classList.remove( 'is-selected' );
			old.parentNode.removeAttribute( 'aria-selected' );
		}
		this.days[ date ].classList.add( 'is-selected' );
		this.days[ date ].parentNode.setAttribute( 'aria-selected', 'true' );
		this.date = date;
		this.slot = null;
		this.loadSlots();
	};

	Widget.prototype.loadSlots = function () {
		var self = this;
		var date = this.date;
		var list = h( 'div', { className: 'kenvo-cb__slots' } );

		for ( var i = 0; i < 6; i++ ) {
			list.appendChild( h( 'span', { className: 'kenvo-cb__slot kenvo-cb__skeleton' } ) );
		}
		this.slots = null;
		this.times.textContent = '';
		this.times.appendChild( h( 'h4', { className: 'kenvo-cb__date', text: formatLongDate( date ) } ) );
		this.times.appendChild( list );
		this.pick.classList.add( 'is-open' );
		// Below the calendar the times may be off screen.
		if ( this.times.offsetTop >= this.grid.offsetTop + this.grid.offsetHeight ) {
			reveal( this.times );
		}

		function current() {
			return self.date === date && self.times.contains( list );
		}

		api( 'slots?date=' + date + this.typeQuery() )
			.then( function ( res ) {
				if ( ! current() ) {
					return;
				}
				self.slots = res.slots || [];
				self.renderSlots();
				self.announce(
					self.slots.length ? sprintf( t.timesFound, self.slots.length, formatLongDate( date ) ) : t.noSlots
				);
			} )
			.catch( function ( err ) {
				if ( ! current() ) {
					return;
				}
				list.textContent = '';
				list.appendChild(
					self.status( err.message, true, t.retry, function () {
						self.loadSlots();
					} )
				);
			} );
	};

	Widget.prototype.renderSlots = function () {
		var self = this;
		var list = this.times.querySelector( '.kenvo-cb__slots' );
		var heading = formatLongDate( this.date );
		var shown = heading;

		list.textContent = '';
		if ( ! this.slots.length ) {
			list.appendChild( this.status( t.noSlots ) );
			return;
		}
		this.slots.forEach( function ( slot ) {
			// In a distant timezone part of the day falls on another date, so say which.
			var local = formatDateIn( slot.start, self.tz );
			if ( local !== shown ) {
				shown = local;
				list.appendChild( h( 'p', { className: 'kenvo-cb__slot-date', text: local } ) );
			}
			var row = h( 'div', { className: 'kenvo-cb__slot-row' }, [
				h( 'button', {
					type: 'button',
					className: 'kenvo-cb__slot',
					'aria-pressed': 'false',
					text: formatTime( slot.start, self.tz ),
					onClick: function () {
						self.selectSlot( slot, row ).focus();
					},
				} ),
			] );
			list.appendChild( row );
			if ( self.slot && self.slot.start === slot.start ) {
				self.selectSlot( slot, row );
			}
		} );
	};

	/**
	 * Mark a time as chosen and reveal its Next button.
	 *
	 * @return {Element} The Next button.
	 */
	Widget.prototype.selectSlot = function ( slot, row ) {
		var self = this;
		var old = this.times.querySelector( '.kenvo-cb__slot-row.is-selected' );
		if ( old ) {
			old.classList.remove( 'is-selected' );
			old.firstChild.setAttribute( 'aria-pressed', 'false' );
			old.removeChild( old.lastChild );
		}
		this.slot = slot;
		row.classList.add( 'is-selected' );
		row.firstChild.setAttribute( 'aria-pressed', 'true' );
		return row.appendChild(
			h( 'button', {
				type: 'button',
				className: 'kenvo-cb__next',
				'aria-label': t.next + ', ' + formatTime( slot.start, this.tz ),
				text: t.next,
				onClick: function () {
					self.renderForm();
				},
			} )
		);
	};

	/* ---------- step 2: details ---------- */

	/**
	 * Render one field as defined in PHP (see the kenvo_cb_form_fields filter).
	 */
	Widget.prototype.field = function ( field ) {
		var id = uid( field.name );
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
			timezone: this.tz,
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

	/**
	 * Date, time and timezone of the chosen slot. Follows the timezone menu.
	 */
	Widget.prototype.summary = function () {
		var self = this;
		var date = h( 'strong' );
		var time = h( 'span' );
		function update() {
			date.textContent = formatDateIn( self.slot.start, self.tz );
			time.textContent = formatTime( self.slot.start, self.tz ) + ' – ' + formatTime( self.slot.end, self.tz ) + ' · ' + zoneLabel( self.tz );
		}
		update();
		this.onTimezone = update;
		return h( 'div', { className: 'kenvo-cb__summary' }, [ icon( 'calendar' ), h( 'div', {}, [ date, time ] ) ] );
	};

	Widget.prototype.renderForm = function () {
		var self = this;
		var error = h( 'div', { className: 'kenvo-cb__error' } );
		var submit = h( 'button', { type: 'submit', className: 'kenvo-cb__submit', text: t.confirm } );

		function back() {
			self.month = self.date.slice( 0, 7 );
			self.renderPick( true );
			self.announce( t.selectTime );
		}

		// Honeypot: hidden from people and assistive tech; bots tend to fill it.
		var trap = h( 'div', { className: 'kenvo-cb__hp', 'aria-hidden': 'true' }, [
			h( 'label', { text: 'Website' }, [ h( 'input', { type: 'text', name: 'website', tabindex: '-1', autocomplete: 'off' } ) ] ),
		] );

		var form = h(
			'form',
			{
				className: 'kenvo-cb__form',
				onSubmit: function ( ev ) {
					ev.preventDefault();
					if ( submit.disabled ) {
						return;
					}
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
							var taken = err.code === 'kenvo_cb_unavailable';
							submit.disabled = false;
							submit.textContent = t.confirm;
							error.appendChild(
								self.status(
									err.message,
									true,
									t.pickAnother,
									taken
										? function () {
												self.slot = null;
												self.loaded = null;
												back();
										  }
										: null
								)
							);
						} );
				},
			},
			this.type.fields.map( this.field, this ).concat( [ trap, error, submit ] )
		);

		this.request++;
		this.main.textContent = '';
		this.main.appendChild(
			h( 'div', { className: 'kenvo-cb__panel' }, [
				this.backButton( back ),
				h( 'h4', { className: 'kenvo-cb__step', text: t.yourDetails } ),
				this.summary(),
				form,
			] )
		);
		reveal( this.main );
		form.querySelector( 'input, select, textarea' ).focus( { preventScroll: true } );
		this.announce( t.yourDetails );
	};

	/* ---------- step 3: confirmation ---------- */

	Widget.prototype.renderDone = function ( booking ) {
		var self = this;
		var confirmed = ! booking.status || booking.status === 'confirmed';
		var title = confirmed ? t.booked : t.received;

		this.main.textContent = '';
		this.main.appendChild(
			h( 'div', { className: 'kenvo-cb__panel kenvo-cb__done' }, [
				h( 'div', { className: 'kenvo-cb__check' }, [ icon( confirmed ? 'check' : 'clock' ) ] ),
				h( 'h4', { className: 'kenvo-cb__done-title', tabindex: '-1', 'data-focus': true, text: title } ),
				h( 'p', { className: 'kenvo-cb__done-text', text: confirmed ? t.bookedMsg : t.receivedMsg } ),
				this.summary(),
				confirmed
					? h( 'div', { className: 'kenvo-cb__actions' }, [
							booking.meeting_url
								? h( 'a', { className: 'kenvo-cb__join', href: booking.meeting_url, target: '_blank', rel: 'noopener noreferrer' }, [
										icon( 'video' ),
										t.joinMeeting,
								  ] )
								: null,
							h(
								'a',
								{
									className: 'kenvo-cb__ics',
									download: 'booking.ics',
									href: URL.createObjectURL( new Blob( [ buildIcs( booking, this.type ) ], { type: 'text/calendar;charset=utf-8' } ) ),
								},
								[ icon( 'calendar' ), t.addToCalendar ]
							),
					  ] )
					: null,
				h( 'button', {
					type: 'button',
					className: 'kenvo-cb__again',
					onClick: function () {
						self.start( self.choices ? null : self.type, true );
					},
					text: t.bookAnother,
				} ),
			] )
		);
		reveal( this.main );
		this.focusHeading( this.main );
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
