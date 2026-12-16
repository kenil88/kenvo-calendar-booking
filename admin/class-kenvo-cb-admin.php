<?php
/**
 * Admin menus, assets, notices and form handlers. Screens are in Kenvo_CB_Admin_Pages.
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers menus, settings and admin-post handlers.
 */
class Kenvo_CB_Admin {

	const CAP = 'manage_options';

	/**
	 * User meta key: set once the user has dismissed the welcome notice.
	 */
	const WELCOME_META = 'kenvo_cb_welcome_dismissed';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'in_admin_header', array( 'Kenvo_CB_Admin_Pages', 'header' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'wp_ajax_kenvo_cb_dismiss_welcome', array( __CLASS__, 'dismiss_welcome' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( KENVO_CB_FILE ), array( __CLASS__, 'action_links' ) );

		add_action( 'admin_post_kenvo_cb_google_callback', array( 'Kenvo_CB_Google_Calendar', 'handle_callback' ) );
		add_action( 'admin_post_kenvo_cb_google_disconnect', array( __CLASS__, 'google_disconnect' ) );
		add_action( 'admin_post_kenvo_cb_add_day_off', array( __CLASS__, 'add_day_off' ) );
		add_action( 'admin_post_kenvo_cb_delete_day_off', array( __CLASS__, 'delete_day_off' ) );
		add_action( 'admin_post_kenvo_cb_cancel_booking', array( __CLASS__, 'cancel_booking' ) );
	}

	/**
	 * Menu pages.
	 */
	public static function menu() {
		add_menu_page(
			__( 'Kenvo Booking', 'kenvo-calendar-booking' ),
			__( 'Kenvo Booking', 'kenvo-calendar-booking' ),
			self::CAP,
			'kenvo-cb-bookings',
			array( 'Kenvo_CB_Admin_Pages', 'bookings' ),
			self::menu_icon(),
			26
		);
		add_submenu_page( 'kenvo-cb-bookings', __( 'Bookings', 'kenvo-calendar-booking' ), __( 'Bookings', 'kenvo-calendar-booking' ), self::CAP, 'kenvo-cb-bookings', array( 'Kenvo_CB_Admin_Pages', 'bookings' ) );
		add_submenu_page( 'kenvo-cb-bookings', __( 'Days Off', 'kenvo-calendar-booking' ), __( 'Days Off', 'kenvo-calendar-booking' ), self::CAP, 'kenvo-cb-days-off', array( 'Kenvo_CB_Admin_Pages', 'days_off' ) );
		add_submenu_page( 'kenvo-cb-bookings', __( 'Settings', 'kenvo-calendar-booking' ), __( 'Settings', 'kenvo-calendar-booking' ), self::CAP, 'kenvo-cb-settings', array( 'Kenvo_CB_Admin_Pages', 'settings' ) );

		/**
		 * Fires after the plugin's admin menu is registered.
		 *
		 * @since 1.1.0
		 *
		 * @param string $parent_slug Parent slug to pass to add_submenu_page().
		 */
		do_action( 'kenvo_cb_admin_menu', 'kenvo-cb-bookings' );
	}

	/**
	 * Menu icon as a data URI. WordPress recolours black SVG icons to match the admin colour scheme.
	 *
	 * @return string
	 */
	private static function menu_icon() {
		$file = KENVO_CB_PATH . 'admin/images/kenvo-menu-icon.svg';
		if ( ! is_readable( $file ) ) {
			return 'dashicons-calendar-alt';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- local image; WordPress needs base64 here.
		return 'data:image/svg+xml;base64,' . base64_encode( file_get_contents( $file ) );
	}

	/**
	 * Register the option with the Settings API.
	 */
	public static function register_settings() {
		register_setting(
			'kenvo_cb_settings_group',
			Kenvo_CB_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Kenvo_CB_Settings', 'sanitize' ),
			)
		);
	}

	/**
	 * Admin assets on plugin pages, and where the welcome notice is shown.
	 *
	 * @param string $hook Current screen hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'kenvo-cb' ) && ! self::show_welcome() ) {
			return;
		}
		wp_enqueue_style( 'kenvo-cb-admin', KENVO_CB_URL . 'admin/css/admin.css', array(), KENVO_CB_VERSION );
		wp_enqueue_script( 'kenvo-cb-admin', KENVO_CB_URL . 'admin/js/admin.js', array( 'wp-a11y' ), KENVO_CB_VERSION, array( 'in_footer' => true ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=kenvo-cb-settings' ) ) . '">' . esc_html__( 'Settings', 'kenvo-calendar-booking' ) . '</a>' );
		return $links;
	}

	/**
	 * Show the getting started notice? Only to administrators who have not dismissed it,
	 * on sites without bookings, and only on the Dashboard, Plugins and Kenvo screens.
	 *
	 * @return bool
	 */
	private static function show_welcome() {
		static $show = null;
		if ( null === $show ) {
			$screen = get_current_screen();
			$show   = $screen
				&& ( in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) || false !== strpos( $screen->id, 'kenvo-cb' ) )
				&& current_user_can( self::CAP )
				&& ! get_user_meta( get_current_user_id(), self::WELCOME_META, true )
				&& ! Kenvo_CB_Bookings::has_any();
		}
		return $show;
	}

	/**
	 * AJAX: remember that the user dismissed the welcome notice.
	 */
	public static function dismiss_welcome() {
		check_ajax_referer( 'kenvo_cb_dismiss_welcome' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( null, 403 );
		}
		update_user_meta( get_current_user_id(), self::WELCOME_META, 1 );
		wp_send_json_success();
	}

	/**
	 * Welcome notice, and notices after redirects (read-only display; no state change).
	 */
	public static function notices() {
		if ( self::show_welcome() ) {
			Kenvo_CB_Admin_Pages::welcome_notice();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$key = isset( $_GET['kenvo_cb_notice'] ) ? sanitize_key( wp_unslash( $_GET['kenvo_cb_notice'] ) ) : '';
		if ( '' === $key ) {
			return;
		}
		$messages = array(
			'google_connected'    => array( 'success', __( 'Google Calendar connected.', 'kenvo-calendar-booking' ) ),
			'google_disconnected' => array( 'success', __( 'Google Calendar disconnected.', 'kenvo-calendar-booking' ) ),
			'google_failed'       => array( 'error', __( 'Could not connect Google Calendar. Check your Client ID, Client Secret and redirect URI, then try again.', 'kenvo-calendar-booking' ) ),
			'day_off_added'       => array( 'success', __( 'Day off added.', 'kenvo-calendar-booking' ) ),
			'day_off_deleted'     => array( 'success', __( 'Day off removed.', 'kenvo-calendar-booking' ) ),
			'day_off_invalid'     => array( 'error', __( 'Could not add that day off. It may be invalid or already added.', 'kenvo-calendar-booking' ) ),
			'booking_cancelled'   => array( 'success', __( 'Booking cancelled and the visitor was notified.', 'kenvo-calendar-booking' ) ),
		);
		if ( ! isset( $messages[ $key ] ) ) {
			return;
		}
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $messages[ $key ][0] ),
			esc_html( $messages[ $key ][1] )
		);
	}

	/* ---------------------------------------------------------------------
	 * admin-post handlers
	 * ------------------------------------------------------------------- */

	/**
	 * Disconnect Google.
	 */
	public static function google_disconnect() {
		self::guard( 'kenvo_cb_google_disconnect' );
		Kenvo_CB_Google_Calendar::disconnect();
		self::redirect( 'kenvo-cb-settings', 'google_disconnected', array( 'tab' => 'google' ) );
	}

	/**
	 * Add a day off.
	 */
	public static function add_day_off() {
		self::guard( 'kenvo_cb_add_day_off' );
		// Nonce verified in guard().
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$date   = isset( $_POST['day_date'] ) ? sanitize_text_field( wp_unslash( $_POST['day_date'] ) ) : '';
		$reason = isset( $_POST['reason'] ) ? sanitize_text_field( wp_unslash( $_POST['reason'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$result = Kenvo_CB_Days_Off::add( $date, mb_substr( $reason, 0, 190 ) );
		self::redirect( 'kenvo-cb-days-off', is_wp_error( $result ) ? 'day_off_invalid' : 'day_off_added' );
	}

	/**
	 * Delete a day off.
	 */
	public static function delete_day_off() {
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified next line.
		self::guard( 'kenvo_cb_delete_day_off_' . $id );
		Kenvo_CB_Days_Off::delete( $id );
		self::redirect( 'kenvo-cb-days-off', 'day_off_deleted' );
	}

	/**
	 * Cancel a booking from the list table.
	 */
	public static function cancel_booking() {
		$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- verified next line.
		self::guard( 'kenvo_cb_cancel_booking_' . $id );
		Kenvo_CB_Bookings::cancel( $id, 'admin' );
		self::redirect( 'kenvo-cb-bookings', 'booking_cancelled' );
	}

	/**
	 * Capability + nonce check.
	 *
	 * @param string $action Nonce action.
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'kenvo-calendar-booking' ), 403 );
		}
		check_admin_referer( $action );
	}

	/**
	 * Redirect back to a plugin page with a notice.
	 *
	 * @param string $page   Page slug.
	 * @param string $notice Notice key.
	 * @param array  $args   Optional. More query arguments.
	 */
	private static function redirect( $page, $notice, array $args = array() ) {
		wp_safe_redirect(
			add_query_arg(
				array_merge(
					array(
						'page'            => $page,
						'kenvo_cb_notice' => $notice,
					),
					$args
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
