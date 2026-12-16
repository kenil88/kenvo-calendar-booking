<?php
/**
 * Public REST API used by the booking widget.
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Routes under /wp-json/kenvo-cb/v1.
 */
class Kenvo_CB_Rest {

	const NAMESPACE_V1 = 'kenvo-cb/v1';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register routes. They are public by design (visitors book without an account);
	 * the booking route is protected by slot re-validation, a honeypot and rate limiting.
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/availability',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_availability' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'month' => array(
						'required' => true,
						'type'     => 'string',
						'pattern'  => '^\d{4}-\d{2}$',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/slots',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_slots' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'date' => array(
						'required' => true,
						'type'     => 'string',
						'pattern'  => '^\d{4}-\d{2}-\d{2}$',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/bookings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create_booking' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'name'     => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'email'    => array(
						'required'          => true,
						'type'              => 'string',
						'format'            => 'email',
						'sanitize_callback' => 'sanitize_email',
					),
					'phone'    => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'notes'    => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'start'    => array(
						'required' => true,
						'type'     => 'integer',
					),
					'timezone' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'website'  => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * GET /availability?month=Y-m
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_availability( WP_REST_Request $request ) {
		return rest_ensure_response(
			array( 'dates' => Kenvo_CB_Availability::get_available_dates( $request['month'] ) )
		);
	}

	/**
	 * GET /slots?date=Y-m-d
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function get_slots( WP_REST_Request $request ) {
		$slots = array();
		foreach ( Kenvo_CB_Availability::get_slots( $request['date'] ) as $slot ) {
			$slots[] = array(
				'start' => (int) $slot['start'],
				'end'   => (int) $slot['end'],
			);
		}
		return rest_ensure_response( array( 'slots' => $slots ) );
	}

	/**
	 * POST /bookings
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_booking( WP_REST_Request $request ) {
		// Honeypot: real visitors never see this field.
		if ( '' !== trim( (string) $request['website'] ) ) {
			return new WP_Error( 'kenvo_cb_spam', __( 'Your booking could not be submitted.', 'kenvo-calendar-booking' ), array( 'status' => 400 ) );
		}

		if ( self::rate_limited() ) {
			return new WP_Error( 'kenvo_cb_rate_limited', __( 'Too many attempts. Please try again in a few minutes.', 'kenvo-calendar-booking' ), array( 'status' => 429 ) );
		}

		$name  = trim( (string) $request['name'] );
		$email = (string) $request['email'];
		if ( '' === $name || ! is_email( $email ) ) {
			return new WP_Error( 'kenvo_cb_invalid', __( 'Please enter your name and a valid email address.', 'kenvo-calendar-booking' ), array( 'status' => 400 ) );
		}

		$slot = Kenvo_CB_Availability::find_slot( (int) $request['start'] );
		if ( ! $slot ) {
			return new WP_Error( 'kenvo_cb_unavailable', __( 'Sorry, that time is no longer available. Please pick another.', 'kenvo-calendar-booking' ), array( 'status' => 409 ) );
		}

		$timezone = (string) $request['timezone'];
		if ( ! in_array( $timezone, timezone_identifiers_list(), true ) ) {
			$timezone = '';
		}

		$id = Kenvo_CB_Bookings::create(
			array(
				'name'     => mb_substr( $name, 0, 190 ),
				'email'    => $email,
				'phone'    => mb_substr( (string) $request['phone'], 0, 50 ),
				'notes'    => mb_substr( (string) $request['notes'], 0, 2000 ),
				'start_ts' => $slot['start'],
				'end_ts'   => $slot['end'],
				'timezone' => $timezone,
			)
		);
		if ( is_wp_error( $id ) ) {
			$id->add_data( array( 'status' => 500 ) );
			return $id;
		}

		$booking = Kenvo_CB_Bookings::get( $id );

		if ( Kenvo_CB_Google_Calendar::is_connected() ) {
			$event_id = Kenvo_CB_Google_Calendar::create_booking_event( $booking );
			if ( ! is_wp_error( $event_id ) ) {
				Kenvo_CB_Bookings::update( $id, array( 'google_event_id' => $event_id ) );
				$booking->google_event_id = $event_id;
			}
		}

		Kenvo_CB_Emails::booking_confirmed( $booking );

		/**
		 * Fires after a booking is created.
		 *
		 * @param object $booking Booking row.
		 */
		do_action( 'kenvo_cb_booking_created', $booking );

		return new WP_REST_Response(
			array(
				'id'    => (int) $id,
				'start' => (int) $slot['start'],
				'end'   => (int) $slot['end'],
			),
			201
		);
	}

	/**
	 * Allow 5 booking attempts per IP per 10 minutes.
	 *
	 * @return bool
	 */
	private static function rate_limited() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( '' === $ip ) {
			return false;
		}
		$key   = 'kenvo_cb_rl_' . md5( $ip . wp_salt( 'nonce' ) );
		$count = (int) get_transient( $key );

		/** This filter sets the maximum booking attempts per IP per 10 minutes. */
		if ( $count >= (int) apply_filters( 'kenvo_cb_rate_limit', 5 ) ) {
			return true;
		}
		set_transient( $key, $count + 1, 10 * MINUTE_IN_SECONDS );
		return false;
	}
}
