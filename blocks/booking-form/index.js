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

	blocks.registerBlockType( 'kenvo-calendar-booking/booking-form', {
		edit: function ( props ) {
			var title = props.attributes.title;
			var meetingType = props.attributes.meetingType;
			var blockProps = useBlockProps( { className: 'kenvo-cb-editor' } );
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
					)
				),
				el(
					'div',
					blockProps,
					title ? el( 'h3', { className: 'kenvo-cb-editor__title' }, title ) : null,
					el(
						'div',
						{ className: 'kenvo-cb-editor__placeholder' },
						el( 'span', { className: 'dashicons dashicons-calendar-alt', 'aria-hidden': 'true' } ),
						el( 'strong', null, __( 'Kenvo Booking Calendar', 'kenvo-calendar-booking' ) ),
						el(
							'p',
							null,
							__( 'Visitors will see your available dates and times here. Set your hours under Kenvo Booking → Settings.', 'kenvo-calendar-booking' )
						)
					)
				)
			);
		},
		save: function () {
			return null; // Rendered on the server by render.php.
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n, window.wp.apiFetch );
