<?php
/**
 * Slot generation.
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Turns weekly hours, days off, bookings and Google busy times into open slots.
 * Dates are in the site timezone; slot times are UTC timestamps.
 */
class Kenvo_CB_Availability {

	/**
	 * Dates in a month (Y-m) that have at least one open slot.
	 *
	 * @param string $month           Y-m.
	 * @param int    $meeting_type_id Optional. Meeting type ID; the default type when 0.
	 * @return string[] Y-m-d dates.
	 */
	public static function get_available_dates( $month, $meeting_type_id = 0 ) {
		$tz    = wp_timezone();
		$first = DateTimeImmutable::createFromFormat( '!Y-m', $month, $tz );
		if ( ! $first || $first->format( 'Y-m' ) !== $month ) {
			return array();
		}

		list( $min, $max ) = self::bookable_range( $meeting_type_id );
		$start             = max( $first, $min );
		$end               = min( $first->modify( 'last day of this month' ), $max );
		if ( $start > $end ) {
			return array();
		}

		// One Google request for the whole month.
		$busy  = self::get_busy_ranges( $start->getTimestamp(), $end->modify( '+1 day' )->getTimestamp() );
		$dates = array();
		for ( $day = $start; $day <= $end; $day = $day->modify( '+1 day' ) ) {
			if ( self::get_slots( $day->format( 'Y-m-d' ), $busy, $meeting_type_id ) ) {
				$dates[] = $day->format( 'Y-m-d' );
			}
		}
		return $dates;
	}

	/**
	 * Open slots for one date.
	 *
	 * The meeting type sets the length, buffer, notice, window and hours, but bookings
	 * of every type block the time.
	 *
	 * @param string     $date            Y-m-d in the site timezone.
	 * @param array|null $busy            Pre-fetched external busy ranges.
	 * @param int        $meeting_type_id Optional. Meeting type ID; the default type when 0.
	 * @return array[] Each: [ 'start' => int, 'end' => int ] UTC timestamps.
	 */
	public static function get_slots( $date, $busy = null, $meeting_type_id = 0 ) {
		$tz  = wp_timezone();
		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $tz );
		if ( ! $day || $day->format( 'Y-m-d' ) !== $date ) {
			return array();
		}

		$type = Kenvo_CB_Meeting_Types::resolve( $meeting_type_id );
		if ( ! $type ) {
			return array();
		}

		list( $min, $max ) = self::bookable_range( $meeting_type_id );
		if ( $day < $min || $day > $max || Kenvo_CB_Days_Off::is_day_off( $date ) ) {
			return array();
		}

		$weekly = is_array( $type->weekly_hours ) ? $type->weekly_hours : Kenvo_CB_Settings::get( 'weekly_hours' );
		$hours  = $weekly[ (int) $day->format( 'w' ) ];
		if ( empty( $hours['enabled'] ) ) {
			return array();
		}

		$open  = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date . ' ' . $hours['start'], $tz );
		$close = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date . ' ' . $hours['end'], $tz );
		if ( ! $open || ! $close || $close <= $open ) {
			return array();
		}

		$open_ts  = $open->getTimestamp();
		$close_ts = $close->getTimestamp();
		$duration = max( 1, (int) $type->duration ) * MINUTE_IN_SECONDS;
		$buffer   = (int) $type->buffer * MINUTE_IN_SECONDS;
		$step     = $duration + $buffer;
		$earliest = time() + (int) $type->min_notice * HOUR_IN_SECONDS;

		if ( null === $busy ) {
			$busy = self::get_busy_ranges( $open_ts, $close_ts );
		}
		$blocked = array_merge( $busy, Kenvo_CB_Bookings::get_booked_ranges( $open_ts - $buffer, $close_ts + $buffer ) );

		$slots = array();
		for ( $t = $open_ts; $t + $duration <= $close_ts; $t += $step ) {
			if ( $t < $earliest ) {
				continue;
			}
			$end = $t + $duration;
			foreach ( $blocked as $range ) {
				if ( $t < $range[1] + $buffer && $end > $range[0] - $buffer ) {
					continue 2;
				}
			}
			$slots[] = array(
				'start' => $t,
				'end'   => $end,
			);
		}

		/**
		 * Filter the open slots for a date.
		 *
		 * @since 1.0.0
		 * @since 1.1.0 Added the $meeting_type parameter.
		 *
		 * @param array  $slots        Slots, each { start, end } as UTC timestamps.
		 * @param string $date         Y-m-d in the site timezone.
		 * @param object $meeting_type Meeting type; see Kenvo_CB_Meeting_Types.
		 */
		return apply_filters( 'kenvo_cb_slots', $slots, $date, $type );
	}

	/**
	 * Find the open slot starting at a timestamp.
	 *
	 * @param int $start_ts        UTC timestamp.
	 * @param int $meeting_type_id Optional. Meeting type ID; the default type when 0.
	 * @return array|null
	 */
	public static function find_slot( $start_ts, $meeting_type_id = 0 ) {
		foreach ( self::get_slots( wp_date( 'Y-m-d', $start_ts ), null, $meeting_type_id ) as $slot ) {
			if ( (int) $slot['start'] === (int) $start_ts ) {
				return $slot;
			}
		}
		return null;
	}

	/**
	 * First and last bookable day (midnight, site timezone).
	 *
	 * @param int $meeting_type_id Optional. Meeting type ID; the default type when 0.
	 * @return DateTimeImmutable[]
	 */
	public static function bookable_range( $meeting_type_id = 0 ) {
		$today = new DateTimeImmutable( 'today', wp_timezone() );
		$type  = Kenvo_CB_Meeting_Types::resolve( $meeting_type_id );
		return array( $today, $today->modify( '+' . ( $type ? (int) $type->max_days : 0 ) . ' days' ) );
	}

	/**
	 * Busy ranges from Google Calendar, if connected and enabled.
	 *
	 * @param int $start_ts UTC timestamp.
	 * @param int $end_ts   UTC timestamp.
	 * @return array
	 */
	private static function get_busy_ranges( $start_ts, $end_ts ) {
		if ( ! Kenvo_CB_Settings::get( 'google_check_busy' ) || ! Kenvo_CB_Google_Calendar::is_connected() ) {
			return array();
		}
		return Kenvo_CB_Google_Calendar::get_busy( $start_ts, $end_ts );
	}
}
