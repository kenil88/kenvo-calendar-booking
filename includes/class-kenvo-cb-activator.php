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
		update_option( 'kenvo_cb_db_version', KENVO_CB_DB_VERSION );
	}

	/**
	 * Run on plugin deactivation. Data is kept; see uninstall.php.
	 */
	public static function deactivate() {
		Kenvo_CB_Google_Calendar::flush_busy_cache();
	}

	/**
	 * Re-run the schema when the DB version changes (plugin updates skip activation).
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'kenvo_cb_db_version' ) !== KENVO_CB_DB_VERSION ) {
			self::create_tables();
			update_option( 'kenvo_cb_db_version', KENVO_CB_DB_VERSION );
		}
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
				PRIMARY KEY  (id),
				KEY start_utc (start_utc),
				KEY email (email),
				KEY token (token)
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
	}
}
