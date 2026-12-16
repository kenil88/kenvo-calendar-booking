<?php
/**
 * Calendar (.ics) file for a booking, following RFC 5545.
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the calendar file attached to the visitor's confirmation email.
 */
class Kenvo_CB_ICS {

	/**
	 * Calendar file content.
	 *
	 * @param object $booking Booking row.
	 * @return string
	 */
	public static function build( $booking ) {
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$type = Kenvo_CB_Meeting_Types::get( $booking->meeting_type_id );
		$type = $type ? $type : Kenvo_CB_Meeting_Types::get_default();

		/* translators: 1: meeting type name, 2: site name */
		$summary = sprintf( __( '%1$s with %2$s', 'kenvo-calendar-booking' ), $type->name, $site );
		/* translators: %s: site name */
		$description = sprintf( __( 'Your booking with %s.', 'kenvo-calendar-booking' ), $site );
		if ( $booking->meeting_url ) {
			$description .= "\n" . __( 'Join the meeting:', 'kenvo-calendar-booking' ) . ' ' . $booking->meeting_url;
		}

		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Kenvo Calendar Booking//' . KENVO_CB_VERSION . '//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'BEGIN:VEVENT',
			'UID:kenvo-cb-' . (int) $booking->id . '@' . wp_parse_url( home_url(), PHP_URL_HOST ),
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			'DTSTART:' . self::utc( $booking->start_utc ),
			'DTEND:' . self::utc( $booking->end_utc ),
			'SUMMARY:' . self::escape( $summary ),
			'DESCRIPTION:' . self::escape( $description ),
		);
		if ( $booking->meeting_url ) {
			$lines[] = 'URL:' . esc_url_raw( $booking->meeting_url );
		}
		$lines[] = 'END:VEVENT';
		$lines[] = 'END:VCALENDAR';

		return implode( "\r\n", array_map( array( __CLASS__, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * Write the calendar file to a temporary file. The caller deletes it.
	 *
	 * @param object $booking Booking row.
	 * @return string Path, or an empty string on failure.
	 */
	public static function write_temp_file( $booking ) {
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$temp = wp_tempnam( 'kenvo-cb-booking' );
		if ( ! $temp ) {
			return '';
		}

		// The mailer takes the MIME type (text/calendar) from the extension, and wp_tempnam() always uses .tmp.
		$path = preg_replace( '/\.tmp$/', '', $temp ) . '.ics';

		// WP_Filesystem may need FTP credentials; this is a private file in the system temp directory.
		// phpcs:disable WordPress.WP.AlternativeFunctions
		if ( false === file_put_contents( $temp, self::build( $booking ) ) || ! rename( $temp, $path ) ) {
			wp_delete_file( $temp );
			return '';
		}
		// phpcs:enable WordPress.WP.AlternativeFunctions

		return $path;
	}

	/**
	 * MySQL UTC datetime to iCalendar UTC form.
	 *
	 * @param string $datetime Y-m-d H:i:s.
	 * @return string
	 */
	private static function utc( $datetime ) {
		return gmdate( 'Ymd\THis\Z', strtotime( $datetime . ' UTC' ) );
	}

	/**
	 * Escape a TEXT value.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function escape( $text ) {
		$text = str_replace( array( '\\', ';', ',' ), array( '\\\\', '\;', '\,' ), $text );
		return str_replace( array( "\r\n", "\r", "\n" ), '\n', $text );
	}

	/**
	 * Fold a line to at most 75 octets without splitting a UTF-8 character.
	 *
	 * @param string $line Content line.
	 * @return string
	 */
	private static function fold( $line ) {
		$chars = preg_split( '//u', $line, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $chars ) {
			return $line;
		}
		$out    = '';
		$length = 0;
		foreach ( $chars as $char ) {
			if ( $length + strlen( $char ) > 75 ) {
				$out   .= "\r\n ";
				$length = 1;
			}
			$out    .= $char;
			$length += strlen( $char );
		}
		return $out;
	}
}
