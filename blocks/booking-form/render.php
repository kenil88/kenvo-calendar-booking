<?php
/**
 * Server render for the Kenvo Booking Calendar block.
 *
 * @package KenvoCalendarBooking
 *
 * @var array $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

$kenvo_cb_accent  = Kenvo_CB_Frontend::sanitize_color( isset( $attributes['accentColor'] ) ? $attributes['accentColor'] : '' );
$kenvo_cb_wrapper = array( 'class' => 'kenvo-cb-booking' );
if ( '' !== $kenvo_cb_accent ) {
	$kenvo_cb_wrapper['style'] = '--kenvo-cb-accent:' . $kenvo_cb_accent . ';';
}

// Kenvo_CB_Frontend::render() escapes its own output; wrapper attributes come pre-escaped from core.
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
echo Kenvo_CB_Frontend::render(
	array(
		'title' => isset( $attributes['title'] ) ? $attributes['title'] : '',
		'type'  => isset( $attributes['meetingType'] ) ? $attributes['meetingType'] : '',
	),
	get_block_wrapper_attributes( $kenvo_cb_wrapper )
);
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
