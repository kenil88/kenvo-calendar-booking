<?php
/**
 * Activation, deactivation and database schema.
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Creates and upgrades the plugin tables.
 */
class Kenvo_CB_Activator {

	/**
	 * Run on plugin activation.
	 */
	public static function activate() {
		self::create_tables();
		if ( false === get_option( Kenvo_CB_Settings::OPTION ) ) {
			add_option( Kenvo_CB_Settings::OPTION, Kenvo_CB_Settings::defaults() );
		}
		self::migrate();
	}

	/**
	 * Run on plugin deactivation. Data is kept; see uninstall.php.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( Kenvo_CB_Plugin::CLEANUP_HOOK );
		Kenvo_CB_Google_Calendar::flush_busy_cache();
	}

	/**
	 * Re-run the schema when the DB version changes (plugin updates skip activation).
	 */
	public static function maybe_upgrade() {
		global $wpdb;

		if ( get_option( 'kenvo_cb_db_version' ) === KENVO_CB_DB_VERSION ) {
			return;
		}

		// On a busy site several requests arrive here at once. Let one do the work while the
		// others wait, then check the stored version again (get_option() would return a cached one).
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$lock = 'kenvo_cb_upgrade_' . md5( DB_NAME . $wpdb->prefix );
		$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 15 )', $lock ) );
		$version = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, 'kenvo_cb_db_version' ) );

		if ( KENVO_CB_DB_VERSION !== $version ) {
			self::create_tables();
			self::migrate();
		}
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Seed the default meeting type, link older bookings to it and record the DB version.
	 *
	 * Safe to run repeatedly. The version is only recorded once a default type exists,
	 * so an interrupted upgrade is retried on the next request.
	 */
	private static function migrate() {
		$type_id = Kenvo_CB_Meeting_Types::seed_default();
		if ( ! $type_id ) {
			return;
		}
		Kenvo_CB_Bookings::backfill_meeting_type( $type_id );
		update_option( 'kenvo_cb_db_version', KENVO_CB_DB_VERSION );
	}

	/**
	 * Create or update tables with dbDelta.
	 */
	public static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset  = $wpdb->get_charset_collate();
		$bookings = $wpdb->prefix . 'kenvo_cb_bookings';
		$days_off = $wpdb->prefix . 'kenvo_cb_days_off';
		$types    = $wpdb->prefix . 'kenvo_cb_meeting_types';

		dbDelta(
			"CREATE TABLE {$bookings} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(190) NOT NULL,
				email varchar(190) NOT NULL,
				phone varchar(50) NOT NULL DEFAULT '',
				notes text NULL,
				start_utc datetime NOT NULL,
				end_utc datetime NOT NULL,
				timezone varchar(64) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'confirmed',
				google_event_id varchar(255) NOT NULL DEFAULT '',
				token varchar(64) NOT NULL,
				created_at datetime NOT NULL,
				meeting_type_id bigint(20) unsigned NOT NULL DEFAULT 0,
				meeting_url varchar(255) NOT NULL DEFAULT '',
				booking_meta longtext NULL,
				PRIMARY KEY  (id),
				KEY start_utc (start_utc),
				KEY email (email),
				KEY token (token),
				KEY meeting_type_id (meeting_type_id)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$days_off} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				day_date date NOT NULL,
				reason varchar(190) NOT NULL DEFAULT '',
				google_event_id varchar(255) NOT NULL DEFAULT '',
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY day_date (day_date)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$types} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(190) NOT NULL,
				slug varchar(190) NOT NULL,
				description text NULL,
				duration int(10) unsigned NOT NULL DEFAULT 30,
				buffer int(10) unsigned NOT NULL DEFAULT 0,
				min_notice int(10) unsigned NOT NULL DEFAULT 2,
				max_days int(10) unsigned NOT NULL DEFAULT 30,
				weekly_hours longtext NULL,
				color varchar(20) NOT NULL DEFAULT '',
				status varchar(20) NOT NULL DEFAULT 'active',
				sort_order int(11) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY slug (slug)
			) {$charset};"
		);
	}
}
