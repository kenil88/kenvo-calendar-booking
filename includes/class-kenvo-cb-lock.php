<?php
/**
 * Booking lock.
 *
 * A lock has to be read and written in the database itself, never through a cache.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Lets one request at a time check that a time is free and save a booking.
 *
 * Uses a MySQL named lock, or a row in the options table on databases without them.
 *
 * @since 1.1.1
 */
class Kenvo_CB_Lock {

	/**
	 * Seconds to wait for the lock.
	 */
	const WAIT = 5;

	/**
	 * Seconds after which a fallback lock was left behind by a request that died.
	 */
	const EXPIRY = 10;

	/**
	 * Run a callback while holding the lock. Keep slow work, such as emails, out of it.
	 *
	 * @param callable $callback Callback.
	 * @return mixed|WP_Error The callback's return value, or a kenvo_cb_busy error if the lock is taken.
	 */
	public static function run( callable $callback ) {
		$token  = '';
		$locked = self::get_named_lock();
		if ( null === $locked ) {
			$token  = self::get_option_lock();
			$locked = '' !== $token;
		}
		if ( ! $locked ) {
			return new WP_Error( 'kenvo_cb_busy', __( 'Another booking is being saved right now. Please try again.', 'kenvo-calendar-booking' ) );
		}

		try {
			return $callback();
		} finally {
			if ( '' === $token ) {
				self::release_named_lock();
			} else {
				self::delete_option_lock( $token );
			}
		}
	}

	/**
	 * Name of the MySQL lock, and of the option that holds the fallback lock.
	 *
	 * MySQL shares named locks between all databases on a server, so the name is different
	 * for every site. It may have up to 64 characters.
	 *
	 * @return string
	 */
	public static function key() {
		global $wpdb;
		return 'kenvo_cb_' . substr( md5( DB_NAME . '|' . $wpdb->prefix . '|' . get_current_blog_id() ), 0, 16 );
	}

	/**
	 * Wait for the MySQL named lock.
	 *
	 * @return bool|null Whether we have the lock, or null if the database has no named locks.
	 */
	private static function get_named_lock() {
		global $wpdb;

		$suppress = $wpdb->suppress_errors();
		$result   = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', self::key(), self::WAIT ) );
		$wpdb->suppress_errors( $suppress );

		// Compare exactly: the SQLite drop-in has a GET_LOCK() that locks nothing and returns "1=1".
		if ( '1' === (string) $result ) {
			return true;
		}
		return '0' === (string) $result ? false : null;
	}

	/**
	 * Release the MySQL named lock.
	 */
	private static function release_named_lock() {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', self::key() ) );
	}

	/**
	 * Wait for the fallback lock: an option with the value "{timestamp}.{random}".
	 *
	 * Not add_option(): it overwrites a row that another request has just added, so both
	 * would get the lock. INSERT IGNORE lets only one succeed, as in WP_Upgrader::create_lock().
	 *
	 * @return string Token to release the lock with, or an empty string if it is taken.
	 */
	private static function get_option_lock() {
		global $wpdb;

		$give_up = microtime( true ) + self::WAIT;
		do {
			$token = time() . '.' . wp_generate_password( 12, false );
			$added = $wpdb->query(
				$wpdb->prepare( "INSERT IGNORE INTO %i ( option_name, option_value, autoload ) VALUES ( %s, %s, 'no' )", $wpdb->options, self::key(), $token )
			);
			if ( $added ) {
				return $token;
			}

			$holder = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, self::key() ) );
			if ( '' !== $holder && (int) $holder < time() - self::EXPIRY ) {
				self::delete_option_lock( $holder );
				continue;
			}
			usleep( 100000 );
		} while ( microtime( true ) < $give_up );

		return '';
	}

	/**
	 * Delete the fallback lock, unless another request holds it by now.
	 *
	 * @param string $token Token the lock was taken with.
	 */
	private static function delete_option_lock( $token ) {
		global $wpdb;
		$wpdb->delete(
			$wpdb->options,
			array(
				'option_name'  => self::key(),
				'option_value' => $token,
			),
			array( '%s', '%s' )
		);
	}
}
