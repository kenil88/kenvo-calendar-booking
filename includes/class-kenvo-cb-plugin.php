<?php
/**
 * Main plugin bootstrap.
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Wires every component together.
 */
final class Kenvo_CB_Plugin {

	const CLEANUP_HOOK     = 'kenvo_cb_cleanup_pending';
	const CLEANUP_SCHEDULE = 'kenvo_cb_twice_hourly';

	/**
	 * Singleton instance.
	 *
	 * @var Kenvo_CB_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Get (and boot) the plugin.
	 *
	 * @return Kenvo_CB_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->init();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	private function init() {
		Kenvo_CB_Activator::maybe_upgrade();
		Kenvo_CB_Meeting_Types::init();
		Kenvo_CB_Frontend::init();
		Kenvo_CB_Rest::init();
		Kenvo_CB_Privacy::init();

		add_action( 'init', array( $this, 'register_blocks' ) );
		add_action( 'init', array( $this, 'schedule_cleanup' ) );
		add_action( self::CLEANUP_HOOK, array( 'Kenvo_CB_Bookings', 'expire_pending' ) );
		// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- 30 minutes matches the pending booking lifetime.
		add_filter( 'cron_schedules', array( $this, 'cron_schedules' ) );

		if ( is_admin() ) {
			Kenvo_CB_Admin::init();
		}

		/**
		 * Fires once the plugin has booted and its classes are available.
		 *
		 * Runs during `plugins_loaded`, so add the listener when your plugin file
		 * loads, not from your own `plugins_loaded` callback.
		 *
		 * @since 1.1.0
		 */
		do_action( 'kenvo_cb_loaded' );
	}

	/**
	 * Add a twice-hourly cron interval.
	 *
	 * The label is not translated because this filter can run before `init`,
	 * when loading translations is too early.
	 *
	 * @param array $schedules Cron schedules.
	 * @return array
	 */
	public function cron_schedules( $schedules ) {
		$schedules[ self::CLEANUP_SCHEDULE ] = array(
			'interval' => 30 * MINUTE_IN_SECONDS,
			'display'  => 'Twice Hourly (Kenvo Calendar Booking)',
		);
		return $schedules;
	}

	/**
	 * Schedule the pending bookings cleanup. Checked on every load because plugin
	 * updates do not run the activation hook.
	 */
	public function schedule_cleanup() {
		if ( ! wp_next_scheduled( self::CLEANUP_HOOK ) ) {
			wp_schedule_event( time() + 30 * MINUTE_IN_SECONDS, self::CLEANUP_SCHEDULE, self::CLEANUP_HOOK );
		}
	}

	/**
	 * Register the booking block from its block.json.
	 */
	public function register_blocks() {
		register_block_type( KENVO_CB_PATH . 'blocks/booking-form' );
	}
}
