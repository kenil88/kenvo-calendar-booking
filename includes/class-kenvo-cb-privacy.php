<?php
/**
 * Privacy: policy text, personal data exporter and eraser.
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Integrates with Tools → Export/Erase Personal Data.
 */
class Kenvo_CB_Privacy {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
	}

	/**
	 * Suggested privacy policy text.
	 */
	public static function policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<p>' . esc_html__( 'When you book an appointment we store your name, email address, optional phone number, notes, answers to any extra form questions, the time you booked and your timezone. We use this to manage the appointment and email you about it.', 'kenvo-calendar-booking' ) . '</p>'
			. '<p>' . esc_html__( 'If this site is connected to Google Calendar, your booking details are sent to Google to create a calendar event, and Google may email you an invitation. See Google\'s privacy policy: https://policies.google.com/privacy', 'kenvo-calendar-booking' ) . '</p>';

		wp_add_privacy_policy_content( 'Kenvo Calendar Booking', wp_kses_post( $content ) );
	}

	/**
	 * Register exporter.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function register_exporter( $exporters ) {
		$exporters['kenvo-calendar-booking'] = array(
			'exporter_friendly_name' => __( 'Kenvo Calendar Booking', 'kenvo-calendar-booking' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Register eraser.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function register_eraser( $erasers ) {
		$erasers['kenvo-calendar-booking'] = array(
			'eraser_friendly_name' => __( 'Kenvo Calendar Booking', 'kenvo-calendar-booking' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Export bookings for an email.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function export( $email ) {
		$data = array();
		foreach ( Kenvo_CB_Bookings::get_by_email( $email ) as $booking ) {
			$extra = array();
			if ( $booking->meeting_url ) {
				$extra[] = array(
					'name'  => __( 'Meeting link', 'kenvo-calendar-booking' ),
					'value' => $booking->meeting_url,
				);
			}
			foreach ( Kenvo_CB_Form_Fields::describe( $booking ) as $field ) {
				$extra[] = array(
					'name'  => $field['label'],
					'value' => $field['value'],
				);
			}
			$data[] = array(
				'group_id'    => 'kenvo-cb-bookings',
				'group_label' => __( 'Bookings', 'kenvo-calendar-booking' ),
				'item_id'     => 'kenvo-cb-booking-' . $booking->id,
				'data'        => array_merge(
					array(
						array(
							'name'  => __( 'Name', 'kenvo-calendar-booking' ),
							'value' => $booking->name,
						),
						array(
							'name'  => __( 'Email', 'kenvo-calendar-booking' ),
							'value' => $booking->email,
						),
						array(
							'name'  => __( 'Phone', 'kenvo-calendar-booking' ),
							'value' => $booking->phone,
						),
						array(
							'name'  => __( 'Notes', 'kenvo-calendar-booking' ),
							'value' => $booking->notes,
						),
						array(
							'name'  => __( 'Time', 'kenvo-calendar-booking' ),
							'value' => Kenvo_CB_Emails::when( $booking, $booking->timezone ),
						),
						array(
							'name'  => __( 'Status', 'kenvo-calendar-booking' ),
							'value' => $booking->status,
						),
					),
					$extra
				),
			);
		}
		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Erase bookings for an email.
	 *
	 * @param string $email Email.
	 * @return array
	 */
	public static function erase( $email ) {
		$bookings = Kenvo_CB_Bookings::get_by_email( $email );
		foreach ( $bookings as $booking ) {
			Kenvo_CB_Bookings::delete( $booking->id );
		}
		return array(
			'items_removed'  => count( $bookings ) > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}
}
