/**
 * Kenvo Booking Calendar block – editor script.
 *
 * Plain ES5 using WordPress globals, so no build step is needed and the
 * shipped file is its own human-readable source (WordPress.org guideline 4).
 */
( function ( blocks, element, blockEditor, components, i18n ) {
	'use strict';

	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;
	var InspectorControls = blockEditor.InspectorControls;
	var PanelBody = components.PanelBody;
	var TextControl = components.TextControl;

	blocks.registerBlockType( 'kenvo-calendar-booking/booking-form', {
		edit: function ( props ) {
			var title = props.attributes.title;
			var blockProps = useBlockProps( { className: 'kenvo-cb-editor' } );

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
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n );
