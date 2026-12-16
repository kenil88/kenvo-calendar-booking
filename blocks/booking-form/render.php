<?php
/**
 * Server render for the Kenvo Booking Calendar block.
 *
 * @package KenvoCalendarBooking
 *
 * @var array $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

// Kenvo_CB_Frontend::render() escapes its own output; wrapper attributes come pre-escaped from core.
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
echo Kenvo_CB_Frontend::render(
	array(
		'title' => isset( $attributes['title'] ) ? $attributes['title'] : '',
		'type'  => isset( $attributes['meetingType'] ) ? $attributes['meetingType'] : '',
	),
	get_block_wrapper_attributes( array( 'class' => 'kenvo-cb-booking' ) )
);
// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
