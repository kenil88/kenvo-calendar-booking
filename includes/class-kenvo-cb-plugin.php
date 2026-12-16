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
		Kenvo_CB_Frontend::init();
		Kenvo_CB_Rest::init();
		Kenvo_CB_Privacy::init();

		add_action( 'init', array( $this, 'register_blocks' ) );

		if ( is_admin() ) {
			Kenvo_CB_Admin::init();
		}
	}

	/**
	 * Register the booking block from its block.json.
	 */
	public function register_blocks() {
		register_block_type( KENVO_CB_PATH . 'blocks/booking-form' );
	}
}
