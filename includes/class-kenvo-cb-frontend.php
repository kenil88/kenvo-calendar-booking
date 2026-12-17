<?php
/**
 * Front-end output: shortcode, assets and the visitor cancel page.
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the booking widget container and handles cancel links.
 */
class Kenvo_CB_Frontend {

	/**
	 * Whether the config script has been printed.
	 *
	 * @var bool
	 */
	private static $configured = false;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'init', array( __CLASS__, 'register_shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_cancel' ) );
	}

	/**
	 * Register (not enqueue) front-end assets.
	 */
	public static function register_assets() {
		wp_register_style( 'kenvo-cb-frontend', KENVO_CB_URL . 'public/css/kenvo-booking.css', array(), KENVO_CB_VERSION );
		wp_register_script(
			'kenvo-cb-frontend',
			KENVO_CB_URL . 'public/js/kenvo-booking.js',
			array(),
			KENVO_CB_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Register [kenvo_booking].
	 */
	public static function register_shortcode() {
		add_shortcode( 'kenvo_booking', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Shortcode callback: [kenvo_booking title="Book a call" type="slug"].
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'title' => '',
				'type'  => '',
			),
			$atts,
			'kenvo_booking'
		);
		return self::render( $atts, 'class="kenvo-cb-booking"' );
	}

	/**
	 * Widget container markup (JS builds the UI inside it).
	 *
	 * @param array  $atts          Attributes: title, type (slug, "all", or empty for the default type).
	 * @param string $wrapper_attrs Pre-escaped wrapper attributes (from get_block_wrapper_attributes()).
	 * @return string
	 */
	public static function render( array $atts, $wrapper_attrs ) {
		$title = isset( $atts['title'] ) ? trim( (string) $atts['title'] ) : '';
		$slug  = isset( $atts['type'] ) ? sanitize_title( (string) $atts['type'] ) : '';

		if ( '' !== $slug && Kenvo_CB_Meeting_Types::SLUG_ALL !== $slug ) {
			$type = Kenvo_CB_Meeting_Types::get_by_slug( $slug );
			if ( ! $type || 'active' !== $type->status ) {
				return '<div ' . $wrapper_attrs . '><p>' . esc_html__( 'This meeting type is not available.', 'kenvo-calendar-booking' ) . '</p></div>';
			}
		}

		self::enqueue();

		$html  = '<div ' . $wrapper_attrs . ' data-kenvo-cb data-kenvo-cb-type="' . esc_attr( $slug ) . '">';
		$html .= '<div class="kenvo-cb__app"><div class="kenvo-cb__aside">';
		if ( '' !== $title ) {
			$html .= '<h3 class="kenvo-cb__title">' . esc_html( $title ) . '</h3>';
		}
		$html .= self::skeleton();
		$html .= '<noscript><p>' . esc_html__( 'Please enable JavaScript to book an appointment.', 'kenvo-calendar-booking' ) . '</p></noscript>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Loading state shown until the script runs: closes the left panel and fills the right one.
	 *
	 * @return string
	 */
	private static function skeleton() {
		$html  = '<span class="kenvo-cb__skeleton kenvo-cb__line" style="width:60%"></span>';
		$html .= '<span class="kenvo-cb__skeleton kenvo-cb__line" style="width:40%"></span></div>';
		$html .= '<div class="kenvo-cb__main"><span class="kenvo-cb__sr">' . esc_html__( 'Loading calendar…', 'kenvo-calendar-booking' ) . '</span>';
		$html .= '<div class="kenvo-cb__calendar" aria-hidden="true"><div class="kenvo-cb__header"><span class="kenvo-cb__skeleton kenvo-cb__line" style="width:50%;margin:13px auto"></span></div>';
		for ( $row = 0; $row < 5; $row++ ) {
			$html .= '<div class="kenvo-cb__row">' . str_repeat( '<span class="kenvo-cb__cell"><span class="kenvo-cb__day kenvo-cb__skeleton"></span></span>', 7 ) . '</div>';
		}
		return $html . '</div></div></div>';
	}

	/**
	 * Allow only plain colour values and theme palette variables in inline CSS.
	 *
	 * @param string $color Colour chosen in the block editor.
	 * @return string The colour, or an empty string.
	 */
	public static function sanitize_color( $color ) {
		$color = trim( (string) $color );
		$valid = '/^(?:#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|(?:rgba?|hsla?|oklch|oklab|lch|lab)\([0-9a-z.,%\/\s+-]+\)|var\(--wp--preset--color--[a-z0-9-]+\))$/i';
		return preg_match( $valid, $color ) ? $color : '';
	}

	/**
	 * Enqueue assets and print config once.
	 */
	public static function enqueue() {
		wp_enqueue_style( 'kenvo-cb-frontend' );
		wp_enqueue_script( 'kenvo-cb-frontend' );

		if ( self::$configured ) {
			return;
		}
		self::$configured = true;

		list( $min, $max ) = Kenvo_CB_Availability::bookable_range();

		$config = array(
			'restUrl'     => esc_url_raw( rest_url( Kenvo_CB_Rest::NAMESPACE_V1 . '/' ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'today'       => $min->format( 'Y-m-d' ),
			'maxDate'     => $max->format( 'Y-m-d' ),
			'types'       => array_map( array( __CLASS__, 'type_config' ), Kenvo_CB_Meeting_Types::get_all( 'active' ) ),
			'defaultType' => Kenvo_CB_Meeting_Types::get_default()->slug,
			'meet'        => Kenvo_CB_Settings::get( 'google_meet' ) && Kenvo_CB_Google_Calendar::is_connected(),
			'siteName'    => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'siteHost'    => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'startOfWeek' => (int) get_option( 'start_of_week', 0 ),
			'locale'      => str_replace( '_', '-', get_locale() ),
			'i18n'        => array(
				'selectType'       => __( 'Select a meeting type', 'kenvo-calendar-booking' ),
				/* translators: %d: meeting length in minutes */
				'minutes'          => __( '%d min', 'kenvo-calendar-booking' ),
				'selectDate'       => __( 'Select a date', 'kenvo-calendar-booking' ),
				'selectTime'       => __( 'Select a time', 'kenvo-calendar-booking' ),
				'noDates'          => __( 'No available dates this month.', 'kenvo-calendar-booking' ),
				'noSlots'          => __( 'No times left on this day.', 'kenvo-calendar-booking' ),
				/* translators: 1: number of times, 2: date */
				'timesFound'       => __( 'Available times: %1$d. %2$s', 'kenvo-calendar-booking' ),
				'unavailable'      => __( 'Unavailable', 'kenvo-calendar-booking' ),
				'timezone'         => __( 'Timezone', 'kenvo-calendar-booking' ),
				'videoCall'        => __( 'Video call', 'kenvo-calendar-booking' ),
				'next'             => __( 'Next', 'kenvo-calendar-booking' ),
				'retry'            => __( 'Try again', 'kenvo-calendar-booking' ),
				'pickAnother'      => __( 'Pick another time', 'kenvo-calendar-booking' ),
				'prevMonth'        => __( 'Previous month', 'kenvo-calendar-booking' ),
				'nextMonth'        => __( 'Next month', 'kenvo-calendar-booking' ),
				'back'             => __( 'Back', 'kenvo-calendar-booking' ),
				'yourDetails'      => __( 'Your details', 'kenvo-calendar-booking' ),
				'choose'           => __( 'Choose an option', 'kenvo-calendar-booking' ),
				'confirm'          => __( 'Confirm booking', 'kenvo-calendar-booking' ),
				'submitting'       => __( 'Booking…', 'kenvo-calendar-booking' ),
				'booked'           => __( 'You are booked!', 'kenvo-calendar-booking' ),
				'bookedMsg'        => __( 'A confirmation email is on its way.', 'kenvo-calendar-booking' ),
				'joinMeeting'      => __( 'Join the meeting', 'kenvo-calendar-booking' ),
				'received'         => __( 'Booking received', 'kenvo-calendar-booking' ),
				'receivedMsg'      => __( 'We will email you when it is confirmed.', 'kenvo-calendar-booking' ),
				'redirecting'      => __( 'Redirecting…', 'kenvo-calendar-booking' ),
				'bookAnother'      => __( 'Book another time', 'kenvo-calendar-booking' ),
				'error'            => __( 'Something went wrong. Please try again.', 'kenvo-calendar-booking' ),
				'addToCalendar'    => __( 'Add to calendar', 'kenvo-calendar-booking' ),
				/* translators: 1: meeting type name, 2: site name */
				'eventTitle'       => __( '%1$s with %2$s', 'kenvo-calendar-booking' ),
				/* translators: %s: site name */
				'eventDescription' => __( 'Your booking with %s.', 'kenvo-calendar-booking' ),
				'joinLabel'        => __( 'Join the meeting:', 'kenvo-calendar-booking' ),
			),
		);

		/**
		 * Filter the configuration passed to the booking widget as window.kenvoCB.
		 *
		 * It is printed in the page source, so do not add anything private.
		 *
		 * @since 1.1.0
		 *
		 * @param array $config Configuration.
		 */
		$config = apply_filters( 'kenvo_cb_frontend_config', $config );

		wp_add_inline_script( 'kenvo-cb-frontend', 'window.kenvoCB = ' . wp_json_encode( $config, JSON_HEX_TAG ) . ';', 'before' );
	}

	/**
	 * Widget configuration of one meeting type.
	 *
	 * @param object $type Meeting type.
	 * @return array
	 */
	private static function type_config( $type ) {
		list( , $max ) = Kenvo_CB_Availability::bookable_range( $type->id );

		$config            = Kenvo_CB_Meeting_Types::public_data( $type );
		$config['maxDate'] = $max->format( 'Y-m-d' );
		$config['fields']  = array_values( Kenvo_CB_Form_Fields::get( $type ) );
		return $config;
	}

	/**
	 * Visitor cancel link: GET shows a confirmation, POST cancels.
	 * A two-step flow stops email link scanners from cancelling bookings.
	 */
	public static function handle_cancel() {
		// The secret token in the link authorises the request; visitors have no account for a nonce.
		// phpcs:disable WordPress.Security.NonceVerification
		if ( empty( $_REQUEST['kenvo_cb_cancel'] ) || empty( $_REQUEST['booking'] ) ) {
			return;
		}
		$token = sanitize_text_field( wp_unslash( $_REQUEST['kenvo_cb_cancel'] ) );
		$id    = absint( $_REQUEST['booking'] );
		// phpcs:enable WordPress.Security.NonceVerification

		$booking = Kenvo_CB_Bookings::get( $id );
		$title   = __( 'Cancel booking', 'kenvo-calendar-booking' );

		if ( ! $booking || ! hash_equals( (string) $booking->token, $token ) ) {
			wp_die( esc_html__( 'This cancellation link is not valid.', 'kenvo-calendar-booking' ), esc_html( $title ), array( 'response' => 404 ) );
		}
		if ( 'cancelled' === $booking->status ) {
			wp_die( esc_html__( 'This booking has already been cancelled.', 'kenvo-calendar-booking' ), esc_html( $title ), array( 'response' => 200 ) );
		}
		if ( strtotime( $booking->start_utc . ' UTC' ) < time() ) {
			wp_die( esc_html__( 'This booking has already taken place.', 'kenvo-calendar-booking' ), esc_html( $title ), array( 'response' => 200 ) );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		if ( 'POST' === $method ) {
			Kenvo_CB_Bookings::cancel( $id, 'customer' );
			wp_die(
				esc_html__( 'Your booking has been cancelled. A confirmation email has been sent.', 'kenvo-calendar-booking' ),
				esc_html( $title ),
				array(
					'response'  => 200,
					'link_url'  => esc_url( home_url( '/' ) ),
					'link_text' => esc_html__( 'Back to the site', 'kenvo-calendar-booking' ),
				)
			);
		}

		$message  = '<h1>' . esc_html( $title ) . '</h1>';
		$message .= '<p>' . esc_html( Kenvo_CB_Emails::when( $booking, $booking->timezone ) ) . '</p>';
		$message .= '<form method="post" action="' . esc_url( Kenvo_CB_Emails::cancel_url( $booking ) ) . '">';
		$message .= '<p><button type="submit" class="button">' . esc_html__( 'Yes, cancel this booking', 'kenvo-calendar-booking' ) . '</button></p>';
		$message .= '</form>';

		// wp_kses_post() removes forms.
		$allowed         = wp_kses_allowed_html( 'post' );
		$allowed['form'] = array(
			'method' => true,
			'action' => true,
		);
		wp_die( wp_kses( $message, $allowed ), esc_html( $title ), array( 'response' => 200 ) );
	}
}
