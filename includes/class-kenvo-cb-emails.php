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
		);
		if ( $booking->meeting_url ) {
			$lines[] = __( 'Join the meeting:', 'kenvo-calendar-booking' );
			$lines[] = esc_url_raw( $booking->meeting_url );
			$lines[] = '';
		}
		array_push(
			$lines,
			__( 'Need to cancel? Use this link:', 'kenvo-calendar-booking' ),
			self::cancel_url( $booking ),
			'',
			$site
		);

		$ics = self::should_attach_ics( $booking ) ? Kenvo_CB_ICS::write_temp_file( $booking ) : '';
		try {
			self::send( $booking->email, $subject, $lines, '', $ics ? array( 'booking.ics' => $ics ) : array() );
		} finally {
			if ( $ics ) {
				wp_delete_file( $ics );
			}
		}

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
		);
		foreach ( Kenvo_CB_Form_Fields::describe( $booking ) as $field ) {
			$lines[] = $field['label'] . ': ' . $field['value'];
		}
		$type = Kenvo_CB_Meeting_Types::get( $booking->meeting_type_id );
		if ( $type && Kenvo_CB_Meeting_Types::default_id() !== $type->id ) {
			/* translators: %s: meeting type name */
			$lines[] = sprintf( __( 'Meeting type: %s', 'kenvo-calendar-booking' ), $type->name );
		}
		if ( $booking->meeting_url ) {
			/* translators: %s: video meeting link */
			$lines[] = sprintf( __( 'Meeting link: %s', 'kenvo-calendar-booking' ), esc_url_raw( $booking->meeting_url ) );
		}
		array_push( $lines, '', $booking->notes, '', admin_url( 'admin.php?page=kenvo-cb-bookings' ) );
		self::send( Kenvo_CB_Settings::get( 'notify_email' ), $subject, $lines, $booking->email );
	}

	/**
	 * Should the visitor's confirmation email include the calendar file?
	 *
	 * Not when Google has already invited the visitor, because the invitation puts the
	 * meeting in their calendar and the file would add it a second time.
	 *
	 * @param object $booking Booking row, after the Google event was attempted.
	 * @return bool
	 */
	private static function should_attach_ics( $booking ) {
		$invited = Kenvo_CB_Google_Calendar::is_connected()
			&& Kenvo_CB_Settings::get( 'google_invite_attendee' )
			&& $booking->google_event_id;

		/**
		 * Filter whether booking.ics is attached to the visitor's confirmation email.
		 *
		 * @since 1.1.0
		 *
		 * @param bool   $attach  False when Google has sent the visitor an invitation, otherwise true.
		 * @param object $booking Booking row.
		 */
		return (bool) apply_filters( 'kenvo_cb_attach_ics', ! $invited, $booking );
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
	 * @param string $to          Recipient.
	 * @param string $subject     Subject.
	 * @param array  $lines       Body lines.
	 * @param string $reply_to    Optional Reply-To.
	 * @param array  $attachments Optional. File name => path.
	 */
	private static function send( $to, $subject, array $lines, $reply_to = '', array $attachments = array() ) {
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
		 * @since 1.0.0
		 * @since 1.1.0 Added attachments (file name => path).
		 *
		 * @param array $email { to, subject, message, headers, attachments }.
		 */
		$email = apply_filters(
			'kenvo_cb_email',
			array(
				'to'          => $to,
				'subject'     => $subject,
				'message'     => implode( "\n", $lines ),
				'headers'     => $headers,
				'attachments' => $attachments,
			)
		);
		wp_mail( $email['to'], $email['subject'], $email['message'], $email['headers'], isset( $email['attachments'] ) ? $email['attachments'] : array() );
	}
}
