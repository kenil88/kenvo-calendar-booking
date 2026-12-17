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

	const STATUSES = array( 'confirmed', 'pending_payment', 'cancelled' );

	/**
	 * Seconds an unpaid booking holds its time.
	 */
	const PENDING_LIFETIME = 1800;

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
	 * @param array $data Columns. "meta" is an array of extra form field values.
	 * @return int|WP_Error Booking ID.
	 */
	public static function create( array $data ) {
		global $wpdb;

		$status = isset( $data['status'] ) ? $data['status'] : 'confirmed';
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return new WP_Error( 'kenvo_cb_bad_status', __( 'Unknown booking status.', 'kenvo-calendar-booking' ) );
		}

		$row = array(
			'name'            => $data['name'],
			'email'           => $data['email'],
			'phone'           => isset( $data['phone'] ) ? $data['phone'] : '',
			'notes'           => isset( $data['notes'] ) ? $data['notes'] : '',
			'start_utc'       => gmdate( 'Y-m-d H:i:s', $data['start_ts'] ),
			'end_utc'         => gmdate( 'Y-m-d H:i:s', $data['end_ts'] ),
			'timezone'        => isset( $data['timezone'] ) ? $data['timezone'] : '',
			'status'          => $status,
			'token'           => wp_generate_password( 32, false ),
			'created_at'      => current_time( 'mysql', true ),
			'meeting_type_id' => ! empty( $data['meeting_type_id'] ) ? (int) $data['meeting_type_id'] : Kenvo_CB_Meeting_Types::default_id(),
			'booking_meta'    => ! empty( $data['meta'] ) ? wp_json_encode( $data['meta'] ) : null,
		);

		$ok = $wpdb->insert( self::table(), $row, array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s' ) );
		if ( ! $ok ) {
			return new WP_Error( 'kenvo_cb_db', __( 'Could not save the booking.', 'kenvo-calendar-booking' ) );
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * Insert a booking if its time is still free. Nobody else can take the time in between.
	 *
	 * @since 1.1.1
	 *
	 * @param array $data Columns; see create().
	 * @return int|WP_Error Booking ID, or a kenvo_cb_unavailable or kenvo_cb_busy error.
	 */
	public static function create_if_free( array $data ) {
		return Kenvo_CB_Lock::run(
			static function () use ( $data ) {
				$holds_time = ! isset( $data['status'] ) || 'cancelled' !== $data['status'];
				if ( $holds_time && self::has_conflict( $data['start_ts'], $data['end_ts'] ) ) {
					return self::time_taken();
				}
				return self::create( $data );
			}
		);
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
	 * Bookings of any meeting type that hold time in a window, as [start_ts, end_ts] pairs.
	 * Confirmed bookings always count; pending ones count until they expire.
	 *
	 * @param int $start_ts   Window start (UTC timestamp).
	 * @param int $end_ts     Window end (UTC timestamp).
	 * @param int $exclude_id Booking to ignore.
	 * @return array
	 */
	public static function get_booked_ranges( $start_ts, $end_ts, $exclude_id = 0 ) {
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT start_utc, end_utc FROM %i WHERE ( status = 'confirmed' OR ( status = 'pending_payment' AND created_at >= %s ) ) AND start_utc < %s AND end_utc > %s AND id <> %d",
				self::table(),
				self::pending_cutoff(),
				gmdate( 'Y-m-d H:i:s', $end_ts ),
				gmdate( 'Y-m-d H:i:s', $start_ts ),
				$exclude_id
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
	 * @since 1.1.1 Added meeting_type_id.
	 *
	 * @param array $args view (all|upcoming|past|cancelled), paged, per_page, search, meeting_type_id (0 for all).
	 * @return array { items: object[], total: int }
	 */
	public static function query( array $args ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'view'            => 'upcoming',
				'paged'           => 1,
				'per_page'        => 20,
				'search'          => '',
				'meeting_type_id' => 0,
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

		if ( (int) $args['meeting_type_id'] ) {
			$where[]  = 'meeting_type_id = %d';
			$params[] = (int) $args['meeting_type_id'];
		}

		if ( '' !== $args['search'] ) {
			$like     = '%' . $wpdb->esc_like( $args['search'] ) . '%';
			$where[]  = '(name LIKE %s OR email LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		/**
		 * Filter the conditions of the bookings list query.
		 *
		 * Append a condition with placeholders to "where", and its values to "params" in the
		 * same order. Never put values in the SQL itself.
		 *
		 * @since 1.1.1
		 *
		 * @param array $clauses { where: string[] joined with AND, params: array }.
		 * @param array $args    Query arguments, including keys added with kenvo_cb_bookings_query_args.
		 */
		$clauses = (array) apply_filters( 'kenvo_cb_bookings_query_clauses', compact( 'where', 'params' ), $args );
		if ( isset( $clauses['where'], $clauses['params'] ) ) {
			$where  = (array) $clauses['where'];
			$params = (array) $clauses['params'];
		}

		$where_sql = implode( ' AND ', $where );
		$offset    = ( max( 1, (int) $args['paged'] ) - 1 ) * (int) $args['per_page'];

		// $where_sql only contains placeholders and fixed SQL built above or by add-ons.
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
	 * Counts for the cards above the bookings list. Days start at midnight in the site timezone.
	 *
	 * @since 1.1.1 Added the $args parameter.
	 *
	 * @param array $args Optional. meeting_type_id: only count this type. Other keys are ignored.
	 * @return int[] { today, upcoming, week, cancelled }. Cancelled counts bookings dated this
	 *               month, because the date of the cancellation is not stored.
	 */
	public static function summary( array $args = array() ) {
		global $wpdb;

		$type   = isset( $args['meeting_type_id'] ) ? (int) $args['meeting_type_id'] : 0;
		$today  = new DateTimeImmutable( 'today', wp_timezone() );
		$offset = ( (int) $today->format( 'w' ) - (int) get_option( 'start_of_week', 1 ) + 7 ) % 7;
		$week   = $today->modify( "-{$offset} days" );
		$month  = $today->modify( 'first day of this month' );
		$utc    = static function ( DateTimeImmutable $date ) {
			return gmdate( 'Y-m-d H:i:s', $date->getTimestamp() );
		};

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					SUM( status = 'confirmed' AND start_utc >= %s AND start_utc < %s ) AS today,
					SUM( status = 'confirmed' AND start_utc >= %s ) AS upcoming,
					SUM( status = 'confirmed' AND start_utc >= %s AND start_utc < %s ) AS week,
					SUM( status = 'cancelled' AND start_utc >= %s AND start_utc < %s ) AS cancelled
				FROM %i
				WHERE %d = 0 OR meeting_type_id = %d",
				$utc( $today ),
				$utc( $today->modify( '+1 day' ) ),
				current_time( 'mysql', true ),
				$utc( $week ),
				$utc( $week->modify( '+7 days' ) ),
				$utc( $month ),
				$utc( $month->modify( '+1 month' ) ),
				self::table(),
				$type,
				$type
			),
			ARRAY_A
		);
		return array_map( 'intval', wp_parse_args( (array) $row, array_fill_keys( array( 'today', 'upcoming', 'week', 'cancelled' ), 0 ) ) );
	}

	/**
	 * Has the site ever had a booking?
	 *
	 * @return bool
	 */
	public static function has_any() {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i LIMIT 1', self::table() ) );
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
		return true === self::set_status( $id, 'cancelled', $by );
	}

	/**
	 * Change a booking's status and do everything that goes with it.
	 *
	 * - To "confirmed": checks the time is still free, then creates the Google event and
	 *   sends the confirmation emails.
	 * - To "cancelled": removes the Google event and, unless $by is "system", emails
	 *   the visitor.
	 *
	 * Setting the current status again does nothing and returns true, so payment
	 * webhooks can safely be delivered more than once.
	 *
	 * @since 1.1.0
	 * @since 1.1.1 Returns a kenvo_cb_busy error, which is worth retrying, if other bookings are being saved.
	 *
	 * @param int    $id     Booking ID.
	 * @param string $status New status: confirmed, pending_payment or cancelled.
	 * @param string $by     Who made the change: 'admin', 'customer' or 'system' (no cancellation emails).
	 * @return true|WP_Error
	 */
	public static function set_status( $id, $status, $by = 'admin' ) {
		$id = (int) $id;
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return new WP_Error( 'kenvo_cb_bad_status', __( 'Unknown booking status.', 'kenvo-calendar-booking' ) );
		}
		$booking = self::get( $id );
		if ( ! $booking ) {
			return new WP_Error( 'kenvo_cb_not_found', __( 'Booking not found.', 'kenvo-calendar-booking' ) );
		}
		$old = $booking->status;
		if ( $old === $status ) {
			return true;
		}

		if ( 'cancelled' === $status ) {
			$changed = self::swap_status( $id, $old, $status );
		} else {
			// An expired or cancelled booking no longer holds its time, so someone else may have it now.
			$changed = Kenvo_CB_Lock::run(
				static function () use ( $booking, $id, $old, $status ) {
					if ( self::has_conflict( strtotime( $booking->start_utc . ' UTC' ), strtotime( $booking->end_utc . ' UTC' ), $id ) ) {
						return self::time_taken();
					}
					return self::swap_status( $id, $old, $status );
				}
			);
			if ( is_wp_error( $changed ) ) {
				return $changed;
			}
		}
		if ( ! $changed ) {
			$latest = self::get( $id );
			return $latest && $latest->status === $status
				? true
				: new WP_Error( 'kenvo_cb_db', __( 'Could not update the booking.', 'kenvo-calendar-booking' ) );
		}
		$booking->status = $status;

		if ( 'confirmed' === $status ) {
			self::complete( $booking );
		} elseif ( 'cancelled' === $status ) {
			if ( $booking->google_event_id && Kenvo_CB_Google_Calendar::is_connected() ) {
				Kenvo_CB_Google_Calendar::delete_event( $booking->google_event_id );
			}
			Kenvo_CB_Google_Calendar::flush_busy_cache();

			if ( 'system' !== $by ) {
				Kenvo_CB_Emails::booking_cancelled( $booking, $by );
			}

			/**
			 * Fires after a booking is cancelled.
			 *
			 * @since 1.0.0
			 * @since 1.1.0 $by can be 'system', for example when an unpaid booking expires.
			 *
			 * @param object $booking Booking row.
			 * @param string $by      'customer', 'admin' or 'system'.
			 */
			do_action( 'kenvo_cb_booking_cancelled', $booking, $by );
		}

		/**
		 * Fires after the status of an existing booking changes.
		 *
		 * It does not fire when a booking is first created; see kenvo_cb_booking_created.
		 *
		 * @since 1.1.0
		 *
		 * @param object $booking Booking row with the new status.
		 * @param string $old     Previous status.
		 * @param string $status  New status.
		 */
		do_action( 'kenvo_cb_booking_status_changed', $booking, $old, $status );

		return true;
	}

	/**
	 * Write a new status, unless another request has changed it first. Simultaneous
	 * requests therefore cannot both run the side effects.
	 *
	 * @param int    $id     Booking ID.
	 * @param string $old    Status the booking must still have.
	 * @param string $status New status.
	 * @return bool Whether the row was changed.
	 */
	private static function swap_status( $id, $old, $status ) {
		global $wpdb;
		return (bool) $wpdb->update(
			self::table(),
			array( 'status' => $status ),
			array(
				'id'     => $id,
				'status' => $old,
			)
		);
	}

	/**
	 * Error for a time that another booking holds.
	 *
	 * @return WP_Error
	 */
	private static function time_taken() {
		return new WP_Error( 'kenvo_cb_unavailable', __( 'That time has been booked by someone else.', 'kenvo-calendar-booking' ) );
	}

	/**
	 * Finish a confirmed booking: create the Google event and send the emails.
	 *
	 * @param object $booking Booking row; google_event_id and meeting_url are updated on it.
	 */
	public static function complete( $booking ) {
		// A booking confirmed again after a cancellation still has the ID of its deleted event.
		if ( $booking->google_event_id ) {
			self::update( $booking->id, array( 'google_event_id' => '' ) );
			$booking->google_event_id = '';
		}

		if ( Kenvo_CB_Google_Calendar::is_connected() ) {
			$event = Kenvo_CB_Google_Calendar::create_booking_event( $booking );
			if ( ! is_wp_error( $event ) ) {
				$columns = array( 'google_event_id' => $event['id'] );
				if ( '' !== $event['meeting_url'] ) {
					$columns['meeting_url'] = $event['meeting_url'];
				}
				self::update( $booking->id, $columns );
				foreach ( $columns as $column => $value ) {
					$booking->$column = $value;
				}
			}
		}
		Kenvo_CB_Emails::booking_confirmed( $booking );
	}

	/**
	 * Cron: cancel bookings whose payment was not completed in time.
	 */
	public static function expire_pending() {
		global $wpdb;
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE status = 'pending_payment' AND created_at < %s ORDER BY id ASC LIMIT 200",
				self::table(),
				self::pending_cutoff()
			)
		);
		foreach ( (array) $ids as $id ) {
			self::set_status( (int) $id, 'cancelled', 'system' );
		}
	}

	/**
	 * Is the time taken by another booking?
	 *
	 * @param int $start_ts   Start (UTC timestamp).
	 * @param int $end_ts     End (UTC timestamp).
	 * @param int $exclude_id Booking to ignore.
	 * @return bool
	 */
	public static function has_conflict( $start_ts, $end_ts, $exclude_id = 0 ) {
		return (bool) self::get_booked_ranges( $start_ts, $end_ts, $exclude_id );
	}

	/**
	 * Does a meeting type have upcoming bookings (confirmed or awaiting payment)?
	 *
	 * @param int $meeting_type_id Meeting type ID.
	 * @return bool
	 */
	public static function has_future_for_type( $meeting_type_id ) {
		global $wpdb;
		return (bool) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE meeting_type_id = %d AND end_utc >= %s AND ( status = 'confirmed' OR ( status = 'pending_payment' AND created_at >= %s ) ) LIMIT 1",
				self::table(),
				$meeting_type_id,
				current_time( 'mysql', true ),
				self::pending_cutoff()
			)
		);
	}

	/**
	 * Link bookings made before meeting types existed to a type.
	 *
	 * @param int $meeting_type_id Meeting type ID.
	 */
	public static function backfill_meeting_type( $meeting_type_id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET meeting_type_id = %d WHERE meeting_type_id = 0', self::table(), $meeting_type_id ) );
	}

	/**
	 * Extra form field values saved with a booking.
	 *
	 * @param object $booking Booking row.
	 * @return array Field name => value.
	 */
	public static function get_meta( $booking ) {
		$meta = empty( $booking->booking_meta ) ? array() : json_decode( $booking->booking_meta, true );
		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * Pending bookings created before this moment have expired.
	 *
	 * @return string UTC MySQL datetime.
	 */
	private static function pending_cutoff() {
		return gmdate( 'Y-m-d H:i:s', time() - self::PENDING_LIFETIME );
	}
}
