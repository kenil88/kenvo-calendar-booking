<?php
/**
 * Bookings repository.
 *
 * Custom tables need direct queries; results that change per request are not object-cached.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * CRUD for the kenvo_cb_bookings table.
 */
class Kenvo_CB_Bookings {

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'kenvo_cb_bookings';
	}

	/**
	 * Insert a booking.
	 *
	 * @param array $data Columns.
	 * @return int|WP_Error Booking ID.
	 */
	public static function create( array $data ) {
		global $wpdb;

		$row = array(
			'name'       => $data['name'],
			'email'      => $data['email'],
			'phone'      => isset( $data['phone'] ) ? $data['phone'] : '',
			'notes'      => isset( $data['notes'] ) ? $data['notes'] : '',
			'start_utc'  => gmdate( 'Y-m-d H:i:s', $data['start_ts'] ),
			'end_utc'    => gmdate( 'Y-m-d H:i:s', $data['end_ts'] ),
			'timezone'   => isset( $data['timezone'] ) ? $data['timezone'] : '',
			'status'     => 'confirmed',
			'token'      => wp_generate_password( 32, false ),
			'created_at' => current_time( 'mysql', true ),
		);

		$ok = $wpdb->insert( self::table(), $row, array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) );
		if ( ! $ok ) {
			return new WP_Error( 'kenvo_cb_db', __( 'Could not save the booking.', 'kenvo-calendar-booking' ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Get one booking.
	 *
	 * @param int $id Booking ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ) );
	}

	/**
	 * Update columns.
	 *
	 * @param int   $id   Booking ID.
	 * @param array $data Columns => values (strings).
	 * @return bool
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		return false !== $wpdb->update( self::table(), $data, array( 'id' => (int) $id ) );
	}

	/**
	 * Delete a booking row.
	 *
	 * @param int $id Booking ID.
	 */
	public static function delete( $id ) {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Confirmed bookings overlapping a window, as [start_ts, end_ts] pairs.
	 *
	 * @param int $start_ts Window start (UTC timestamp).
	 * @param int $end_ts   Window end (UTC timestamp).
	 * @return array
	 */
	public static function get_booked_ranges( $start_ts, $end_ts ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT start_utc, end_utc FROM %i WHERE status = 'confirmed' AND start_utc < %s AND end_utc > %s",
				self::table(),
				gmdate( 'Y-m-d H:i:s', $end_ts ),
				gmdate( 'Y-m-d H:i:s', $start_ts )
			)
		);

		$ranges = array();
		foreach ( (array) $rows as $row ) {
			$ranges[] = array( strtotime( $row->start_utc . ' UTC' ), strtotime( $row->end_utc . ' UTC' ) );
		}
		return $ranges;
	}

	/**
	 * Paged list for the admin table.
	 *
	 * @param array $args view (all|upcoming|past|cancelled), paged, per_page, search.
	 * @return array { items: object[], total: int }
	 */
	public static function query( array $args ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'view'     => 'upcoming',
				'paged'    => 1,
				'per_page' => 20,
				'search'   => '',
			)
		);

		$where  = array( '1=1' );
		$params = array( self::table() );
		$now    = current_time( 'mysql', true );
		$order  = 'ASC';

		switch ( $args['view'] ) {
			case 'upcoming':
				$where[]  = "status = 'confirmed' AND start_utc >= %s";
				$params[] = $now;
				break;
			case 'past':
				$where[]  = "status = 'confirmed' AND start_utc < %s";
				$params[] = $now;
				$order    = 'DESC';
				break;
			case 'cancelled':
				$where[] = "status = 'cancelled'";
				$order   = 'DESC';
				break;
			default:
				$order = 'DESC';
		}

		if ( '' !== $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(name LIKE %s OR email LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		$where_sql = implode( ' AND ', $where );
		$offset    = ( max( 1, (int) $args['paged'] ) - 1 ) * (int) $args['per_page'];

		// $where_sql only contains placeholders and fixed SQL built above.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where_sql}", $params ) );
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE {$where_sql} ORDER BY start_utc {$order} LIMIT %d OFFSET %d",
				array_merge( $params, array( (int) $args['per_page'], $offset ) )
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array(
			'items' => (array) $items,
			'total' => $total,
		);
	}

	/**
	 * All bookings for an email (privacy tools).
	 *
	 * @param string $email Email.
	 * @return object[]
	 */
	public static function get_by_email( $email ) {
		global $wpdb;
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE email = %s', self::table(), $email ) );
	}

	/**
	 * Cancel a booking, remove the Google event and notify people.
	 *
	 * @param int    $id Booking ID.
	 * @param string $by 'customer' or 'admin'.
	 * @return bool
	 */
	public static function cancel( $id, $by = 'admin' ) {
		$booking = self::get( $id );
		if ( ! $booking || 'cancelled' === $booking->status ) {
			return false;
		}

		self::update( $id, array( 'status' => 'cancelled' ) );

		if ( $booking->google_event_id && Kenvo_CB_Google_Calendar::is_connected() ) {
			Kenvo_CB_Google_Calendar::delete_event( $booking->google_event_id );
		}
		Kenvo_CB_Google_Calendar::flush_busy_cache();

		$booking->status = 'cancelled';
		Kenvo_CB_Emails::booking_cancelled( $booking, $by );

		/**
		 * Fires after a booking is cancelled.
		 *
		 * @param object $booking Booking row.
		 * @param string $by      'customer' or 'admin'.
		 */
		do_action( 'kenvo_cb_booking_cancelled', $booking, $by );

		return true;
	}
}
