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
					'month'        => array(
						'required' => true,
						'type'     => 'string',
						'pattern'  => '^\d{4}-\d{2}$',
					),
					'meeting_type' => array(
						'description' => __( 'Meeting type slug. Uses the default type when empty.', 'kenvo-calendar-booking' ),
						'type'        => 'string',
						'default'     => '',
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
					'date'         => array(
						'required' => true,
						'type'     => 'string',
						'pattern'  => '^\d{4}-\d{2}-\d{2}$',
					),
					'meeting_type' => array(
						'description' => __( 'Meeting type slug. Uses the default type when empty.', 'kenvo-calendar-booking' ),
						'type'        => 'string',
						'default'     => '',
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/meeting-types',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_meeting_types' ),
				'permission_callback' => '__return_true',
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
					'name'         => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'email'        => array(
						'required'          => true,
						'type'              => 'string',
						'format'            => 'email',
						'sanitize_callback' => 'sanitize_email',
					),
					'phone'        => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'notes'        => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'start'        => array(
						'required' => true,
						'type'     => 'integer',
					),
					'timezone'     => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'website'      => array(
						'type'    => 'string',
						'default' => '',
					),
					'meeting_type' => array(
						'description' => __( 'Meeting type slug. Uses the default type when empty.', 'kenvo-calendar-booking' ),
						'type'        => 'string',
						'default'     => '',
					),
					// Extra form fields; sanitized per field type in Kenvo_CB_Form_Fields::collect().
					'fields'       => array(
						'type'    => 'object',
						'default' => array(),
					),
				),
			)
		);

		/**
		 * Fires after the plugin's REST routes are registered.
		 *
		 * @since 1.1.0
		 *
		 * @param string $namespace REST namespace to register more routes under.
		 */
		do_action( 'kenvo_cb_rest_init', self::NAMESPACE_V1 );
	}

	/**
	 * GET /meeting-types
	 *
	 * @return WP_REST_Response Active types, public fields only.
	 */
	public static function get_meeting_types() {
		return rest_ensure_response(
			array_map( array( 'Kenvo_CB_Meeting_Types', 'public_data' ), Kenvo_CB_Meeting_Types::get_all( 'active' ) )
		);
	}

	/**
	 * Meeting type named in a request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return object|WP_Error The default type when the parameter is empty.
	 */
	private static function requested_type( WP_REST_Request $request ) {
		$slug = trim( (string) $request['meeting_type'] );
		if ( '' === $slug ) {
			return Kenvo_CB_Meeting_Types::get_default();
		}
		$type = Kenvo_CB_Meeting_Types::get_by_slug( sanitize_title( $slug ) );
		if ( ! $type || 'active' !== $type->status ) {
			return new WP_Error( 'kenvo_cb_bad_meeting_type', __( 'This meeting type is not available.', 'kenvo-calendar-booking' ), array( 'status' => 400 ) );
		}
		return $type;
	}

	/**
	 * GET /availability?month=Y-m&meeting_type=slug
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_availability( WP_REST_Request $request ) {
		$type = self::requested_type( $request );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		return rest_ensure_response(
			array( 'dates' => Kenvo_CB_Availability::get_available_dates( $request['month'], $type->id ) )
		);
	}

	/**
	 * GET /slots?date=Y-m-d&meeting_type=slug
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function get_slots( WP_REST_Request $request ) {
		$type = self::requested_type( $request );
		if ( is_wp_error( $type ) ) {
			return $type;
		}
		$slots = array();
		foreach ( Kenvo_CB_Availability::get_slots( $request['date'], null, $type->id ) as $slot ) {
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

		$type = self::requested_type( $request );
		if ( is_wp_error( $type ) ) {
			return $type;
		}

		$values = Kenvo_CB_Form_Fields::collect( Kenvo_CB_Form_Fields::get( $type ), $request );
		if ( is_wp_error( $values ) ) {
			return $values;
		}

		$slot = Kenvo_CB_Availability::find_slot( (int) $request['start'], $type->id );
		if ( ! $slot ) {
			return self::slot_taken();
		}

		$timezone = (string) $request['timezone'];
		if ( ! in_array( $timezone, timezone_identifiers_list(), true ) ) {
			$timezone = '';
		}

		$data = array(
			'name'            => mb_substr( $name, 0, 190 ),
			'email'           => $email,
			'phone'           => mb_substr( $values['core']['phone'], 0, 50 ),
			'notes'           => mb_substr( $values['core']['notes'], 0, 2000 ),
			'start_ts'        => (int) $slot['start'],
			'end_ts'          => (int) $slot['end'],
			'timezone'        => $timezone,
			'meeting_type_id' => (int) $type->id,
			'meta'            => $values['meta'],
		);

		/**
		 * Filter a validated booking before it is saved.
		 *
		 * Return a WP_Error to refuse the booking with that error; include a "status" in
		 * the error data to set the HTTP code (400 by default). Return an array to change
		 * how it is saved: "status" sets the booking status (confirmed, pending_payment or
		 * cancelled) and every other key is added to the REST response. If the response has
		 * a "redirect_url", the booking widget sends the visitor there.
		 *
		 * Only confirmed bookings create a Google event and send emails. For the rest, call
		 * Kenvo_CB_Bookings::set_status( $id, 'confirmed' ) later. Pending bookings
		 * hold their time for 30 minutes.
		 *
		 * @since 1.1.0
		 *
		 * @param null|array|WP_Error $pre     Null to save a confirmed booking.
		 * @param array               $data    Sanitized booking: name, email, phone, notes, start_ts, end_ts, timezone, meeting_type_id, meta.
		 * @param WP_REST_Request     $request Request.
		 */
		$pre = apply_filters( 'kenvo_cb_pre_create_booking', null, $data, $request );
		if ( is_wp_error( $pre ) ) {
			$error_data = $pre->get_error_data();
			if ( ! is_array( $error_data ) || ! isset( $error_data['status'] ) ) {
				$pre->add_data( array( 'status' => 400 ) );
			}
			return $pre;
		}

		$response       = is_array( $pre ) ? $pre : array();
		$data['status'] = isset( $response['status'] ) ? $response['status'] : 'confirmed';
		if ( isset( $response['redirect_url'] ) ) {
			$response['redirect_url'] = esc_url_raw( (string) $response['redirect_url'], array( 'http', 'https' ) );
		}

		// Someone else may have booked the time since it was checked above.
		$id = Kenvo_CB_Bookings::create_if_free( $data );
		if ( is_wp_error( $id ) ) {
			if ( in_array( $id->get_error_code(), array( 'kenvo_cb_unavailable', 'kenvo_cb_busy' ), true ) ) {
				// The booking widget offers other times when it gets this error code.
				return new WP_Error( 'kenvo_cb_unavailable', __( 'That time was just taken, please pick another.', 'kenvo-calendar-booking' ), array( 'status' => 409 ) );
			}
			$id->add_data( array( 'status' => 500 ) );
			return $id;
		}

		$booking = Kenvo_CB_Bookings::get( $id );

		if ( 'confirmed' === $booking->status ) {
			Kenvo_CB_Bookings::complete( $booking );
		}

		/**
		 * Fires after a booking is created.
		 *
		 * @since 1.0.0
		 * @since 1.1.0 The booking may not be confirmed yet; check $booking->status.
		 *
		 * @param object $booking Booking row.
		 */
		do_action( 'kenvo_cb_booking_created', $booking );

		return new WP_REST_Response(
			array_merge(
				$response,
				array(
					'id'          => (int) $id,
					'start'       => $data['start_ts'],
					'end'         => $data['end_ts'],
					'status'      => $booking->status,
					'meeting_url' => esc_url_raw( (string) $booking->meeting_url ),
				)
			),
			201
		);
	}

	/**
	 * Error for a time that is no longer open.
	 *
	 * @return WP_Error
	 */
	private static function slot_taken() {
		return new WP_Error( 'kenvo_cb_unavailable', __( 'Sorry, that time is no longer available. Please pick another.', 'kenvo-calendar-booking' ), array( 'status' => 409 ) );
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
