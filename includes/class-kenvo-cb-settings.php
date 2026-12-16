<?php
/**
 * Settings storage and sanitization.
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wraps the single kenvo_cb_settings option.
 */
class Kenvo_CB_Settings {

	const OPTION = 'kenvo_cb_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		$hours = array();
		for ( $day = 0; $day < 7; $day++ ) {
			$hours[ $day ] = array(
				'enabled' => ( $day >= 1 && $day <= 5 ) ? 1 : 0,
				'start'   => '09:00',
				'end'     => '17:00',
			);
		}

		return array(
			'slot_duration'          => 30,
			'buffer'                 => 0,
			'min_notice'             => 2,
			'max_days'               => 30,
			'weekly_hours'           => $hours,
			'notify_email'           => get_option( 'admin_email' ),
			/* translators: {name} is replaced with the visitor's name. Keep the braces. */
			'event_title'            => __( 'Meeting with {name}', 'kenvo-calendar-booking' ),
			'google_client_id'       => '',
			'google_client_secret'   => '',
			'google_calendar_id'     => 'primary',
			'google_check_busy'      => 1,
			'google_sync_days_off'   => 1,
			'google_invite_attendee' => 1,
			'google_meet'            => 1,
			'delete_data'            => 0,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		$saved    = get_option( self::OPTION, array() );
		$saved    = is_array( $saved ) ? $saved : array();
		$defaults = self::defaults();
		$settings = wp_parse_args( $saved, $defaults );

		$weekly = is_array( $settings['weekly_hours'] ) ? $settings['weekly_hours'] : array();
		foreach ( $defaults['weekly_hours'] as $day => $row ) {
			$weekly[ $day ] = wp_parse_args( isset( $weekly[ $day ] ) ? (array) $weekly[ $day ] : array(), $row );
		}
		$settings['weekly_hours'] = $weekly;

		return $settings;
	}

	/**
	 * Single setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( $key ) {
		$settings = self::all();
		return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
	}

	/**
	 * Sanitize callback for register_setting().
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = self::all();
		$clean   = array();

		$clean['slot_duration'] = self::bounded_int( $input, 'slot_duration', 5, 480, 30 );
		$clean['buffer']        = self::bounded_int( $input, 'buffer', 0, 240, 0 );
		$clean['min_notice']    = self::bounded_int( $input, 'min_notice', 0, 720, 2 );
		$clean['max_days']      = self::bounded_int( $input, 'max_days', 1, 365, 30 );

		$clean['weekly_hours'] = self::sanitize_weekly_hours( isset( $input['weekly_hours'] ) ? $input['weekly_hours'] : array() );

		$email                 = isset( $input['notify_email'] ) ? sanitize_email( $input['notify_email'] ) : '';
		$clean['notify_email'] = is_email( $email ) ? $email : get_option( 'admin_email' );
		$clean['event_title']  = isset( $input['event_title'] ) ? sanitize_text_field( $input['event_title'] ) : $current['event_title'];

		$clean['google_client_id'] = isset( $input['google_client_id'] ) ? sanitize_text_field( $input['google_client_id'] ) : '';

		// Password field: an empty submission keeps the stored secret.
		$secret                        = isset( $input['google_client_secret'] ) ? sanitize_text_field( $input['google_client_secret'] ) : '';
		$clean['google_client_secret'] = '' !== $secret ? $secret : $current['google_client_secret'];

		$calendar                    = isset( $input['google_calendar_id'] ) ? sanitize_text_field( $input['google_calendar_id'] ) : '';
		$clean['google_calendar_id'] = '' !== $calendar ? $calendar : 'primary';

		foreach ( array( 'google_check_busy', 'google_sync_days_off', 'google_invite_attendee', 'google_meet', 'delete_data' ) as $flag ) {
			$clean[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
		}

		Kenvo_CB_Google_Calendar::flush_busy_cache();

		return $clean;
	}

	/**
	 * Sanitize a week of opening hours. Missing days are closed.
	 *
	 * @param mixed $input Days 0 (Sunday) to 6, each { enabled, start, end }.
	 * @return array
	 */
	public static function sanitize_weekly_hours( $input ) {
		$input = is_array( $input ) ? $input : array();
		$clean = array();
		for ( $day = 0; $day < 7; $day++ ) {
			$row   = isset( $input[ $day ] ) ? (array) $input[ $day ] : array();
			$start = isset( $row['start'] ) ? self::time( $row['start'] ) : '09:00';
			$end   = isset( $row['end'] ) ? self::time( $row['end'] ) : '17:00';

			$clean[ $day ] = array(
				'enabled' => empty( $row['enabled'] ) ? 0 : 1,
				'start'   => $start,
				'end'     => ( $end > $start ) ? $end : $start,
			);
		}
		return $clean;
	}

	/**
	 * Integer within bounds.
	 *
	 * @param array  $input    Input.
	 * @param string $key      Key.
	 * @param int    $min      Minimum.
	 * @param int    $max      Maximum.
	 * @param int    $fallback Fallback.
	 * @return int
	 */
	private static function bounded_int( $input, $key, $min, $max, $fallback ) {
		if ( ! isset( $input[ $key ] ) || '' === $input[ $key ] ) {
			return $fallback;
		}
		return max( $min, min( $max, absint( $input[ $key ] ) ) );
	}

	/**
	 * HH:MM (24h) or 09:00.
	 *
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function time( $value ) {
		$value = sanitize_text_field( (string) $value );
		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : '09:00';
	}
}
