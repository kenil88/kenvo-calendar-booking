<?php
/**
 * Email notifications.
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Plain-text notifications via wp_mail().
 */
class Kenvo_CB_Emails {

	/**
	 * New booking: confirm to the visitor, notify the site owner.
	 *
	 * @param object $booking Booking row.
	 */
	public static function booking_confirmed( $booking ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		/* translators: %s: site name */
		$subject = sprintf( __( 'Your booking with %s is confirmed', 'kenvo-calendar-booking' ), $site );
		$lines   = array(
			/* translators: %s: visitor name */
			sprintf( __( 'Hi %s,', 'kenvo-calendar-booking' ), $booking->name ),
			'',
			__( 'Your booking is confirmed:', 'kenvo-calendar-booking' ),
			self::when( $booking, $booking->timezone ),
			'',
			__( 'Need to cancel? Use this link:', 'kenvo-calendar-booking' ),
			self::cancel_url( $booking ),
			'',
			$site,
		);
		self::send( $booking->email, $subject, $lines );

		/* translators: %s: visitor name */
		$subject = sprintf( __( 'New booking: %s', 'kenvo-calendar-booking' ), $booking->name );
		$lines   = array(
			self::when( $booking, '' ),
			'',
			/* translators: %s: visitor name */
			sprintf( __( 'Name: %s', 'kenvo-calendar-booking' ), $booking->name ),
			/* translators: %s: visitor email */
			sprintf( __( 'Email: %s', 'kenvo-calendar-booking' ), $booking->email ),
			/* translators: %s: visitor phone */
			sprintf( __( 'Phone: %s', 'kenvo-calendar-booking' ), $booking->phone ? $booking->phone : '—' ),
			'',
			$booking->notes,
			'',
			admin_url( 'admin.php?page=kenvo-cb-bookings' ),
		);
		self::send( Kenvo_CB_Settings::get( 'notify_email' ), $subject, $lines, $booking->email );
	}

	/**
	 * Cancellation notices.
	 *
	 * @param object $booking Booking row.
	 * @param string $by      'customer' or 'admin'.
	 */
	public static function booking_cancelled( $booking, $by ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		/* translators: %s: site name */
		$subject = sprintf( __( 'Your booking with %s was cancelled', 'kenvo-calendar-booking' ), $site );
		$lines   = array(
			/* translators: %s: visitor name */
			sprintf( __( 'Hi %s,', 'kenvo-calendar-booking' ), $booking->name ),
			'',
			__( 'This booking has been cancelled:', 'kenvo-calendar-booking' ),
			self::when( $booking, $booking->timezone ),
			'',
			$site,
		);
		self::send( $booking->email, $subject, $lines );

		if ( 'customer' === $by ) {
			/* translators: %s: visitor name */
			$subject = sprintf( __( 'Booking cancelled by %s', 'kenvo-calendar-booking' ), $booking->name );
			self::send( Kenvo_CB_Settings::get( 'notify_email' ), $subject, array( self::when( $booking, '' ), $booking->email ) );
		}
	}

	/**
	 * Visitor-facing cancel link.
	 *
	 * @param object $booking Booking row.
	 * @return string
	 */
	public static function cancel_url( $booking ) {
		return add_query_arg(
			array(
				'kenvo_cb_cancel' => $booking->token,
				'booking'         => (int) $booking->id,
			),
			home_url( '/' )
		);
	}

	/**
	 * Human date/time in a timezone (site timezone when empty).
	 *
	 * @param object $booking  Booking row.
	 * @param string $timezone IANA timezone.
	 * @return string
	 */
	public static function when( $booking, $timezone ) {
		try {
			$tz = $timezone ? new DateTimeZone( $timezone ) : wp_timezone();
		} catch ( Exception $e ) {
			$tz = wp_timezone();
		}
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$start  = strtotime( $booking->start_utc . ' UTC' );
		$end    = strtotime( $booking->end_utc . ' UTC' );

		return sprintf(
			'%1$s – %2$s (%3$s)',
			wp_date( $format, $start, $tz ),
			wp_date( get_option( 'time_format' ), $end, $tz ),
			$tz->getName()
		);
	}

	/**
	 * Send a plain-text email.
	 *
	 * @param string $to       Recipient.
	 * @param string $subject  Subject.
	 * @param array  $lines    Body lines.
	 * @param string $reply_to Optional Reply-To.
	 */
	private static function send( $to, $subject, array $lines, $reply_to = '' ) {
		if ( ! is_email( $to ) ) {
			return;
		}
		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
		if ( $reply_to && is_email( $reply_to ) ) {
			$headers[] = 'Reply-To: ' . $reply_to;
		}

		/**
		 * Filter a notification before it is sent.
		 *
		 * @param array $email { to, subject, message, headers }.
		 */
		$email = apply_filters(
			'kenvo_cb_email',
			array(
				'to'      => $to,
				'subject' => $subject,
				'message' => implode( "\n", $lines ),
				'headers' => $headers,
			)
		);
		wp_mail( $email['to'], $email['subject'], $email['message'], $email['headers'] );
	}
}
