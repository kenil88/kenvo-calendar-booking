<?php
/**
 * Plugin Name:       Kenvo Calendar Booking
 * Description:       Simple appointment booking with weekly availability, days off and optional Google Calendar sync. Add it with a block or the [kenvo_booking] shortcode.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Kenil Shah
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       kenvo-calendar-booking
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

define( 'KENVO_CB_VERSION', '1.0.0' );
define( 'KENVO_CB_DB_VERSION', '1' );
define( 'KENVO_CB_FILE', __FILE__ );
define( 'KENVO_CB_PATH', plugin_dir_path( __FILE__ ) );
define( 'KENVO_CB_URL', plugin_dir_url( __FILE__ ) );

/**
 * Autoload plugin classes: Kenvo_CB_Foo_Bar => class-kenvo-cb-foo-bar.php.
 */
spl_autoload_register(
	static function ( $class_name ) {
		if ( 0 !== strpos( $class_name, 'Kenvo_CB_' ) ) {
			return;
		}
		$file = 'class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';
		foreach ( array( 'includes/', 'admin/' ) as $dir ) {
			if ( file_exists( KENVO_CB_PATH . $dir . $file ) ) {
				require_once KENVO_CB_PATH . $dir . $file;
				return;
			}
		}
	}
);

register_activation_hook( __FILE__, array( 'Kenvo_CB_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Kenvo_CB_Activator', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Kenvo_CB_Plugin', 'instance' ) );
