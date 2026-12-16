<?php
/**
 * Days off repository.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * CRUD for the kenvo_cb_days_off table.
 */
class Kenvo_CB_Days_Off {

	/**
	 * Per-request cache of Y-m-d strings.
	 *
	 * @var array|null
	 */
	private static $dates = null;

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'kenvo_cb_days_off';
	}

	/**
	 * Add a day off (and mirror it to Google Calendar if enabled).
	 *
	 * @param string $date   Y-m-d.
	 * @param string $reason Optional reason.
	 * @return int|WP_Error
	 */
	public static function add( $date, $reason = '' ) {
		global $wpdb;

		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		if ( ! $parsed || $parsed->format( 'Y-m-d' ) !== $date ) {
			return new WP_Error( 'kenvo_cb_bad_date', __( 'Please choose a valid date.', 'kenvo-calendar-booking' ) );
		}
		if ( self::is_day_off( $date ) ) {
			return new WP_Error( 'kenvo_cb_exists', __( 'That date is already a day off.', 'kenvo-calendar-booking' ) );
		}

		$ok = $wpdb->insert(
			self::table(),
			array(
				'day_date'   => $date,
				'reason'     => $reason,
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s' )
		);
		if ( ! $ok ) {
			return new WP_Error( 'kenvo_cb_db', __( 'Could not save the day off.', 'kenvo-calendar-booking' ) );
		}

		$id          = (int) $wpdb->insert_id;
		self::$dates = null;

		if ( Kenvo_CB_Settings::get( 'google_sync_days_off' ) && Kenvo_CB_Google_Calendar::is_connected() ) {
			$event_id = Kenvo_CB_Google_Calendar::create_day_off_event( $date, $reason );
			if ( ! is_wp_error( $event_id ) ) {
				$wpdb->update( self::table(), array( 'google_event_id' => $event_id ), array( 'id' => $id ) );
			}
		}
		Kenvo_CB_Google_Calendar::flush_busy_cache();

		return $id;
	}

	/**
	 * Delete a day off (and its Google event).
	 *
	 * @param int $id Row ID.
	 */
	public static function delete( $id ) {
		global $wpdb;

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ) );
		if ( ! $row ) {
			return;
		}
		if ( $row->google_event_id && Kenvo_CB_Google_Calendar::is_connected() ) {
			Kenvo_CB_Google_Calendar::delete_event( $row->google_event_id, false );
		}
		$wpdb->delete( self::table(), array( 'id' => (int) $id ), array( '%d' ) );
		self::$dates = null;
		Kenvo_CB_Google_Calendar::flush_busy_cache();
	}

	/**
	 * Upcoming days off for the admin list.
	 *
	 * @return object[]
	 */
	public static function upcoming() {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE day_date >= %s ORDER BY day_date ASC', self::table(), wp_date( 'Y-m-d' ) )
		);
	}

	/**
	 * The most recent past days off for the admin list.
	 *
	 * @return object[]
	 */
	public static function past() {
		global $wpdb;
		return (array) $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE day_date < %s ORDER BY day_date DESC LIMIT 50', self::table(), wp_date( 'Y-m-d' ) )
		);
	}

	/**
	 * Is this date a day off?
	 *
	 * @param string $date Y-m-d.
	 * @return bool
	 */
	public static function is_day_off( $date ) {
		global $wpdb;
		if ( null === self::$dates ) {
			self::$dates = array_flip( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT day_date FROM %i', self::table() ) ) );
		}
		return isset( self::$dates[ $date ] );
	}
}
