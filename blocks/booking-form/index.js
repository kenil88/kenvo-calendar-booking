/**
 * Kenvo Booking Calendar block – editor script.
 *
 * Plain ES5 using WordPress globals, so no build step is needed and the
 * shipped file is its own human-readable source (WordPress.org guideline 4).
 */
( function ( blocks, element, blockEditor, components, i18n, apiFetch ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;
	var InspectorControls = blockEditor.InspectorControls;
	var PanelBody = components.PanelBody;
	var TextControl = components.TextControl;
	var SelectControl = components.SelectControl;
	var ColorPalette = blockEditor.ColorPalette; // Includes the theme palette.

	var ICONS = {
		clock: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M12 7v5l3 2',
		globe: 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M3 12h18M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.500 5.600 12 3z',
		left: 'M15 5l-7 7 7 7',
		right: 'M9 5l7 7-7 7',
	};

	/**
	 * Options for the meeting type select.
	 *
	 * @param {Array}  types Active meeting types.
	 * @param {string} value Saved slug.
	 * @return {Array} Options.
	 */
	function typeOptions( types, value ) {
		var options = [ { value: '', label: __( 'Default', 'kenvo-calendar-booking' ) } ].concat(
			types.map( function ( type ) {
				return { value: type.slug, label: type.name };
			} )
		);
		if ( types.length > 1 || value === 'all' ) {
			options.push( { value: 'all', label: __( 'Let the visitor choose', 'kenvo-calendar-booking' ) } );
		}
		// Keep showing a saved type that is inactive, deleted or still loading.
		if (
			! options.some( function ( option ) {
				return option.value === value;
			} )
		) {
			options.push( { value: value, label: value } );
		}
		return options;
	}

	/**
	 * Black or white text for a hex accent. Other formats use the default, white;
	 * the front-end script measures the real colour.
	 */
	function readableOn( color ) {
		var hex = /^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})/i.exec( color || '' );
		if ( ! hex ) {
			return '#fff';
		}
		var lum = [ 0.2126, 0.7152, 0.0722 ].reduce( function ( sum, weight, i ) {
			return sum + weight * Math.pow( parseInt( hex[ i + 1 ], 16 ) / 255, 2.2 );
		}, 0 );
		return lum > 0.18 ? '#000' : '#fff';
	}

	function icon( name ) {
		return el( 'svg', { viewBox: '0 0 24 24', className: 'kenvo-cb__icon', 'aria-hidden': true }, el( 'path', { d: ICONS[ name ] } ) );
	}

	function dayClass( day ) {
		// Example availability: a few weekday columns, one selected day.
		var open = day > 6 && [ 1, 2, 3, 5 ].indexOf( day % 7 ) > -1;
		return 'kenvo-cb__day' + ( day === 16 ? ' is-available is-selected' : open ? ' is-available' : '' );
	}

	/**
	 * Static picture of the calendar step.
	 */
	function calendarMock( title, type ) {
		// 2023-01-01 was a Sunday and that month fills whole weeks from the first column.
		var weekdays = [ 1, 2, 3, 4, 5, 6, 7 ].map( function ( day ) {
			return new Intl.DateTimeFormat( undefined, { weekday: 'short', timeZone: 'UTC' } ).format( new Date( Date.UTC( 2023, 0, day, 12 ) ) );
		} );
		var weeks = [ 0, 1, 2, 3, 4 ].map( function ( week ) {
			return el(
				'div',
				{ className: 'kenvo-cb__row', key: week },
				weekdays.map( function ( name, i ) {
					var day = week * 7 + i + 1;
					return el(
						'div',
						{ className: 'kenvo-cb__cell', key: i },
						day <= 31 ? el( 'span', { className: dayClass( day ), 'aria-disabled': dayClass( day ) === 'kenvo-cb__day' ? 'true' : null }, day ) : null
					);
				} )
			);
		} );
		var month = new Intl.DateTimeFormat( undefined, { month: 'long', year: 'numeric' } ).format( new Date() );

		return el(
			'div',
			{ className: 'kenvo-cb__app' },
			el(
				'div',
				{ className: 'kenvo-cb__aside' },
				title ? el( 'h3', { className: 'kenvo-cb__title' }, title ) : null,
				el( 'h4', { className: 'kenvo-cb__name' }, type ? type.name : __( 'Meeting', 'kenvo-calendar-booking' ) ),
				type
					? el(
							'ul',
							{ className: 'kenvo-cb__meta' },
							el( 'li', null, icon( 'clock' ), i18n.sprintf( /* translators: %d: meeting length in minutes */ __( '%d min', 'kenvo-calendar-booking' ), type.duration ) )
					  )
					: null,
				type && type.description ? el( 'p', { className: 'kenvo-cb__description' }, type.description ) : null,
				el(
					'div',
					{ className: 'kenvo-cb__tz' },
					el( 'label', null, icon( 'globe' ), __( 'Timezone', 'kenvo-calendar-booking' ) ),
					el( 'div', { className: 'kenvo-cb__mock-select' }, __( 'The visitor’s timezone', 'kenvo-calendar-booking' ) )
				)
			),
			el(
				'div',
				{ className: 'kenvo-cb__main' },
				el(
					'div',
					{ className: 'kenvo-cb__pick is-open' },
					el(
						'div',
						{ className: 'kenvo-cb__calendar' },
						el(
							'div',
							{ className: 'kenvo-cb__header' },
							el( 'span', { className: 'kenvo-cb__nav' }, icon( 'left' ) ),
							el( 'h4', { className: 'kenvo-cb__month' }, month ),
							el( 'span', { className: 'kenvo-cb__nav' }, icon( 'right' ) )
						),
						el(
							'div',
							{ className: 'kenvo-cb__row' },
							weekdays.map( function ( name, i ) {
								return el( 'div', { className: 'kenvo-cb__dow', key: i }, name );
							} )
						),
						weeks
					),
					el(
						'div',
						{ className: 'kenvo-cb__times' },
						el( 'h4', { className: 'kenvo-cb__date' }, __( 'Select a time', 'kenvo-calendar-booking' ) ),
						el(
							'div',
							{ className: 'kenvo-cb__slots' },
							[ 9, 10, 11, 14 ].map( function ( hour ) {
								var time = new Intl.DateTimeFormat( undefined, { hour: 'numeric', minute: '2-digit' } ).format( new Date( 2023, 0, 1, hour ) );
								return el(
									'div',
									{ className: 'kenvo-cb__slot-row' + ( hour === 10 ? ' is-selected' : '' ), key: hour },
									el( 'span', { className: 'kenvo-cb__slot' }, time ),
									hour === 10 ? el( 'span', { className: 'kenvo-cb__next kenvo-cb__slot' }, __( 'Next', 'kenvo-calendar-booking' ) ) : null
								);
							} )
						)
					)
				)
			)
		);
	}

	/**
	 * Static picture of the meeting type cards.
	 */
	function typesMock( title, types ) {
		return el(
			'div',
			{ className: 'kenvo-cb__app is-types' },
			el(
				'div',
				{ className: 'kenvo-cb__main' },
				title ? el( 'h3', { className: 'kenvo-cb__title' }, title ) : null,
				el( 'h4', { className: 'kenvo-cb__step' }, __( 'Select a meeting type', 'kenvo-calendar-booking' ) ),
				el(
					'div',
					{ className: 'kenvo-cb__types' },
					types.map( function ( type ) {
						return el(
							'div',
							{ className: 'kenvo-cb__type', key: type.slug, style: type.color ? { '--kenvo-cb-type': type.color } : null },
							el( 'span', { className: 'kenvo-cb__type-name' }, type.name ),
							el(
								'span',
								{ className: 'kenvo-cb__type-duration' },
								icon( 'clock' ),
								i18n.sprintf( /* translators: %d: meeting length in minutes */ __( '%d min', 'kenvo-calendar-booking' ), type.duration )
							),
							type.description ? el( 'span', { className: 'kenvo-cb__type-description' }, type.description ) : null,
							el( 'span', { className: 'kenvo-cb__type-arrow' }, icon( 'right' ) )
						);
					} )
				)
			)
		);
	}

	blocks.registerBlockType( 'kenvo-calendar-booking/booking-form', {
		edit: function ( props ) {
			var title = props.attributes.title;
			var meetingType = props.attributes.meetingType;
			var accent = props.attributes.accentColor;
			var blockProps = useBlockProps( {
				className: 'kenvo-cb-booking kenvo-cb-editor',
				style: accent ? { '--kenvo-cb-accent': accent, '--kenvo-cb-on-accent': readableOn( accent ) } : undefined,
			} );
			var state = element.useState( [] );
			var types = state[ 0 ];
			var setTypes = state[ 1 ];

			element.useEffect( function () {
				var active = true;
				apiFetch( { path: '/kenvo-cb/v1/meeting-types' } )
					.then( function ( result ) {
						if ( active ) {
							setTypes( result );
						}
					} )
					.catch( function () {} ); // The select still offers the saved value.
				return function () {
					active = false;
				};
			}, [] );

			var selected = types.filter( function ( type ) {
				return type.slug === meetingType;
			} )[ 0 ];

			return el(
				element.Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Settings', 'kenvo-calendar-booking' ) },
						el( TextControl, {
							label: __( 'Heading', 'kenvo-calendar-booking' ),
							help: __( 'Optional heading shown above the calendar.', 'kenvo-calendar-booking' ),
							value: title,
							onChange: function ( value ) {
								props.setAttributes( { title: value } );
							},
							__nextHasNoMarginBottom: true,
						} ),
						el( SelectControl, {
							label: __( 'Meeting type', 'kenvo-calendar-booking' ),
							value: meetingType,
							options: typeOptions( types, meetingType ),
							onChange: function ( value ) {
								props.setAttributes( { meetingType: value } );
							},
							__nextHasNoMarginBottom: true,
						} )
					),
					el(
						PanelBody,
						{ title: __( 'Accent color', 'kenvo-calendar-booking' ) },
						el( 'p', null, __( 'Used for available days, selected times and buttons.', 'kenvo-calendar-booking' ) ),
						el( ColorPalette, {
							'aria-label': __( 'Accent color', 'kenvo-calendar-booking' ),
							value: accent || undefined,
							onChange: function ( value ) {
								props.setAttributes( { accentColor: value || '' } );
							},
						} )
					)
				),
				el(
					'div',
					blockProps,
					meetingType === 'all' && types.length > 1 ? typesMock( title, types ) : calendarMock( title, selected || types[ 0 ] )
				)
			);
		},
		save: function () {
			return null; // Rendered on the server by render.php.
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n, window.wp.apiFetch );
