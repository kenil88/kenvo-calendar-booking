<?php
/**
 * Admin screens: Bookings, Days Off, Settings.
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
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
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
			array( __CLASS__, 'page_bookings' ),
			'dashicons-calendar-alt',
			26
		);
		add_submenu_page( 'kenvo-cb-bookings', __( 'Bookings', 'kenvo-calendar-booking' ), __( 'Bookings', 'kenvo-calendar-booking' ), self::CAP, 'kenvo-cb-bookings', array( __CLASS__, 'page_bookings' ) );
		add_submenu_page( 'kenvo-cb-bookings', __( 'Days Off', 'kenvo-calendar-booking' ), __( 'Days Off', 'kenvo-calendar-booking' ), self::CAP, 'kenvo-cb-days-off', array( __CLASS__, 'page_days_off' ) );
		add_submenu_page( 'kenvo-cb-bookings', __( 'Settings', 'kenvo-calendar-booking' ), __( 'Settings', 'kenvo-calendar-booking' ), self::CAP, 'kenvo-cb-settings', array( __CLASS__, 'page_settings' ) );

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
	 * Admin assets on plugin pages only.
	 *
	 * @param string $hook Current screen hook.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( $hook, 'kenvo-cb' ) ) {
			return;
		}
		wp_enqueue_style( 'kenvo-cb-admin', KENVO_CB_URL . 'admin/css/admin.css', array(), KENVO_CB_VERSION );
		wp_enqueue_script( 'kenvo-cb-admin', KENVO_CB_URL . 'admin/js/admin.js', array(), KENVO_CB_VERSION, array( 'in_footer' => true ) );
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
	 * Notices after redirects (read-only display; no state change).
	 */
	public static function notices() {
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
	 * Pages
	 * ------------------------------------------------------------------- */

	/**
	 * Bookings list.
	 */
	public static function page_bookings() {
		$table = new Kenvo_CB_Bookings_Table();
		$table->prepare_items();
		?>
		<div class="wrap kenvo-cb-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Bookings', 'kenvo-calendar-booking' ); ?></h1>
			<hr class="wp-header-end">
			<?php $table->views(); ?>
			<form method="get">
				<input type="hidden" name="page" value="kenvo-cb-bookings">
				<?php
				$table->search_box( __( 'Search bookings', 'kenvo-calendar-booking' ), 'kenvo-cb-search' );
				$table->display();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Days off.
	 */
	public static function page_days_off() {
		$days = Kenvo_CB_Days_Off::upcoming();
		?>
		<div class="wrap kenvo-cb-wrap">
			<h1><?php esc_html_e( 'Days Off', 'kenvo-calendar-booking' ); ?></h1>
			<p><?php esc_html_e( 'Visitors cannot book on these dates. If Google Calendar is connected and day-off sync is on, an all-day event is added to your calendar too.', 'kenvo-calendar-booking' ); ?></p>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kenvo-cb-card">
				<input type="hidden" name="action" value="kenvo_cb_add_day_off">
				<?php wp_nonce_field( 'kenvo_cb_add_day_off' ); ?>
				<p>
					<label for="kenvo-cb-day"><?php esc_html_e( 'Date', 'kenvo-calendar-booking' ); ?></label><br>
					<input type="date" id="kenvo-cb-day" name="day_date" required min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
				</p>
				<p>
					<label for="kenvo-cb-reason"><?php esc_html_e( 'Reason (optional)', 'kenvo-calendar-booking' ); ?></label><br>
					<input type="text" id="kenvo-cb-reason" name="reason" class="regular-text" maxlength="190">
				</p>
				<?php submit_button( __( 'Add day off', 'kenvo-calendar-booking' ), 'primary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Upcoming days off', 'kenvo-calendar-booking' ); ?></h2>
			<table class="widefat striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date', 'kenvo-calendar-booking' ); ?></th>
						<th><?php esc_html_e( 'Reason', 'kenvo-calendar-booking' ); ?></th>
						<th><?php esc_html_e( 'Google Calendar', 'kenvo-calendar-booking' ); ?></th>
						<th></th>
					</tr>
				</thead>
				<tbody>
				<?php if ( ! $days ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'No upcoming days off.', 'kenvo-calendar-booking' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $days as $day ) : ?>
					<tr>
						<td><?php echo esc_html( wp_date( get_option( 'date_format' ), strtotime( $day->day_date . ' 12:00:00' ) ) ); ?></td>
						<td><?php echo esc_html( $day->reason ); ?></td>
						<td><?php echo $day->google_event_id ? esc_html__( 'Synced', 'kenvo-calendar-booking' ) : '—'; ?></td>
						<td>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="kenvo_cb_delete_day_off">
								<input type="hidden" name="id" value="<?php echo esc_attr( $day->id ); ?>">
								<?php wp_nonce_field( 'kenvo_cb_delete_day_off_' . $day->id ); ?>
								<button type="submit" class="button-link button-link-delete"><?php esc_html_e( 'Remove', 'kenvo-calendar-booking' ); ?></button>
							</form>
						</td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Settings page.
	 */
	public static function page_settings() {
		// "Booking rules" edit the default meeting type.
		$s      = array_merge( Kenvo_CB_Settings::all(), Kenvo_CB_Meeting_Types::default_rules() );
		$name   = Kenvo_CB_Settings::OPTION;
		$days   = array(
			0 => __( 'Sunday', 'kenvo-calendar-booking' ),
			1 => __( 'Monday', 'kenvo-calendar-booking' ),
			2 => __( 'Tuesday', 'kenvo-calendar-booking' ),
			3 => __( 'Wednesday', 'kenvo-calendar-booking' ),
			4 => __( 'Thursday', 'kenvo-calendar-booking' ),
			5 => __( 'Friday', 'kenvo-calendar-booking' ),
			6 => __( 'Saturday', 'kenvo-calendar-booking' ),
		);
		$start  = (int) get_option( 'start_of_week', 1 );
		$order  = array_merge( range( $start, 6 ), $start > 0 ? range( 0, $start - 1 ) : array() );
		$tz_url = admin_url( 'options-general.php' );
		?>
		<div class="wrap kenvo-cb-wrap">
			<h1><?php esc_html_e( 'Kenvo Booking Settings', 'kenvo-calendar-booking' ); ?></h1>

			<form method="post" action="options.php">
				<?php settings_fields( 'kenvo_cb_settings_group' ); ?>

				<h2><?php esc_html_e( 'Booking rules', 'kenvo-calendar-booking' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="kenvo-cb-duration"><?php esc_html_e( 'Meeting length', 'kenvo-calendar-booking' ); ?></label></th>
						<td><input type="number" id="kenvo-cb-duration" name="<?php echo esc_attr( $name ); ?>[slot_duration]" value="<?php echo esc_attr( $s['slot_duration'] ); ?>" min="5" max="480" step="5" class="small-text"> <?php esc_html_e( 'minutes', 'kenvo-calendar-booking' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="kenvo-cb-buffer"><?php esc_html_e( 'Buffer between meetings', 'kenvo-calendar-booking' ); ?></label></th>
						<td><input type="number" id="kenvo-cb-buffer" name="<?php echo esc_attr( $name ); ?>[buffer]" value="<?php echo esc_attr( $s['buffer'] ); ?>" min="0" max="240" step="5" class="small-text"> <?php esc_html_e( 'minutes', 'kenvo-calendar-booking' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="kenvo-cb-notice"><?php esc_html_e( 'Minimum notice', 'kenvo-calendar-booking' ); ?></label></th>
						<td><input type="number" id="kenvo-cb-notice" name="<?php echo esc_attr( $name ); ?>[min_notice]" value="<?php echo esc_attr( $s['min_notice'] ); ?>" min="0" max="720" class="small-text"> <?php esc_html_e( 'hours', 'kenvo-calendar-booking' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="kenvo-cb-max"><?php esc_html_e( 'Booking window', 'kenvo-calendar-booking' ); ?></label></th>
						<td><input type="number" id="kenvo-cb-max" name="<?php echo esc_attr( $name ); ?>[max_days]" value="<?php echo esc_attr( $s['max_days'] ); ?>" min="1" max="365" class="small-text"> <?php esc_html_e( 'days ahead', 'kenvo-calendar-booking' ); ?></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Weekly hours', 'kenvo-calendar-booking' ); ?></h2>
				<p class="description">
					<?php
					printf(
						/* translators: 1: timezone name, 2: link to General Settings */
						esc_html__( 'Hours use the site timezone (%1$s). Change it in %2$s.', 'kenvo-calendar-booking' ),
						'<strong>' . esc_html( wp_timezone_string() ) . '</strong>',
						'<a href="' . esc_url( $tz_url ) . '">' . esc_html__( 'Settings → General', 'kenvo-calendar-booking' ) . '</a>'
					);
					?>
				</p>
				<table class="widefat kenvo-cb-hours">
					<tbody>
					<?php foreach ( $order as $d ) : ?>
						<?php $row = $s['weekly_hours'][ $d ]; ?>
						<tr data-kenvo-day>
							<th scope="row">
								<label>
									<input type="checkbox" data-kenvo-day-toggle name="<?php echo esc_attr( $name ); ?>[weekly_hours][<?php echo esc_attr( $d ); ?>][enabled]" value="1" <?php checked( $row['enabled'] ); ?>>
									<?php echo esc_html( $days[ $d ] ); ?>
								</label>
							</th>
							<td>
								<input type="time" aria-label="<?php esc_attr_e( 'Start time', 'kenvo-calendar-booking' ); ?>" name="<?php echo esc_attr( $name ); ?>[weekly_hours][<?php echo esc_attr( $d ); ?>][start]" value="<?php echo esc_attr( $row['start'] ); ?>">
								–
								<input type="time" aria-label="<?php esc_attr_e( 'End time', 'kenvo-calendar-booking' ); ?>" name="<?php echo esc_attr( $name ); ?>[weekly_hours][<?php echo esc_attr( $d ); ?>][end]" value="<?php echo esc_attr( $row['end'] ); ?>">
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Notifications', 'kenvo-calendar-booking' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="kenvo-cb-email"><?php esc_html_e( 'Send new bookings to', 'kenvo-calendar-booking' ); ?></label></th>
						<td><input type="email" id="kenvo-cb-email" name="<?php echo esc_attr( $name ); ?>[notify_email]" value="<?php echo esc_attr( $s['notify_email'] ); ?>" class="regular-text"></td>
					</tr>
					<tr>
						<th scope="row"><label for="kenvo-cb-title"><?php esc_html_e( 'Event title', 'kenvo-calendar-booking' ); ?></label></th>
						<td>
							<input type="text" id="kenvo-cb-title" name="<?php echo esc_attr( $name ); ?>[event_title]" value="<?php echo esc_attr( $s['event_title'] ); ?>" class="regular-text">
							<p class="description"><?php esc_html_e( 'Used for Google Calendar events. {name} is replaced with the visitor\'s name.', 'kenvo-calendar-booking' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Google Calendar', 'kenvo-calendar-booking' ); ?></h2>
				<?php self::google_status(); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="kenvo-cb-redirect"><?php esc_html_e( 'Authorized redirect URI', 'kenvo-calendar-booking' ); ?></label></th>
						<td>
							<input type="text" id="kenvo-cb-redirect" class="large-text code" readonly value="<?php echo esc_attr( Kenvo_CB_Google_Calendar::redirect_uri() ); ?>">
							<button type="button" class="button" data-kenvo-copy="#kenvo-cb-redirect"><?php esc_html_e( 'Copy', 'kenvo-calendar-booking' ); ?></button>
							<p class="description"><?php esc_html_e( 'In Google Cloud Console, create an OAuth client (Web application), enable the Google Calendar API and paste this URI under Authorized redirect URIs.', 'kenvo-calendar-booking' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="kenvo-cb-client-id"><?php esc_html_e( 'Client ID', 'kenvo-calendar-booking' ); ?></label></th>
						<td><input type="text" id="kenvo-cb-client-id" name="<?php echo esc_attr( $name ); ?>[google_client_id]" value="<?php echo esc_attr( $s['google_client_id'] ); ?>" class="large-text code" autocomplete="off"></td>
					</tr>
					<tr>
						<th scope="row"><label for="kenvo-cb-client-secret"><?php esc_html_e( 'Client Secret', 'kenvo-calendar-booking' ); ?></label></th>
						<td>
							<input type="password" id="kenvo-cb-client-secret" name="<?php echo esc_attr( $name ); ?>[google_client_secret]" value="" class="regular-text code" autocomplete="new-password" placeholder="<?php echo $s['google_client_secret'] ? esc_attr__( 'Saved – leave blank to keep', 'kenvo-calendar-booking' ) : ''; ?>">
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="kenvo-cb-calendar"><?php esc_html_e( 'Calendar ID', 'kenvo-calendar-booking' ); ?></label></th>
						<td>
							<input type="text" id="kenvo-cb-calendar" name="<?php echo esc_attr( $name ); ?>[google_calendar_id]" value="<?php echo esc_attr( $s['google_calendar_id'] ); ?>" class="regular-text code">
							<p class="description"><?php esc_html_e( 'Use "primary" for your main calendar, or a calendar ID from its Google Calendar settings.', 'kenvo-calendar-booking' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Sync options', 'kenvo-calendar-booking' ); ?></th>
						<td>
							<fieldset>
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[google_check_busy]" value="1" <?php checked( $s['google_check_busy'] ); ?>> <?php esc_html_e( 'Hide times when I am busy in Google Calendar', 'kenvo-calendar-booking' ); ?></label><br>
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[google_sync_days_off]" value="1" <?php checked( $s['google_sync_days_off'] ); ?>> <?php esc_html_e( 'Add days off to Google Calendar as all-day events', 'kenvo-calendar-booking' ); ?></label><br>
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[google_invite_attendee]" value="1" <?php checked( $s['google_invite_attendee'] ); ?>> <?php esc_html_e( 'Add the visitor as a guest (Google emails them an invitation)', 'kenvo-calendar-booking' ); ?></label><br>
								<label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[google_meet]" value="1" <?php checked( $s['google_meet'] ); ?>> <?php esc_html_e( 'Add a Google Meet link', 'kenvo-calendar-booking' ); ?></label>
							</fieldset>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Advanced', 'kenvo-calendar-booking' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Uninstall', 'kenvo-calendar-booking' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $name ); ?>[delete_data]" value="1" <?php checked( $s['delete_data'] ); ?>> <?php esc_html_e( 'Delete all bookings, days off and settings when the plugin is deleted', 'kenvo-calendar-booking' ); ?></label></td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Add the booking calendar to a page', 'kenvo-calendar-booking' ); ?></h2>
			<p><?php esc_html_e( 'In the block editor, add the "Kenvo Booking Calendar" block. In other editors, use the shortcode:', 'kenvo-calendar-booking' ); ?> <code>[kenvo_booking title="Book a call"]</code></p>
		</div>
		<?php
	}

	/**
	 * Connection status box with connect / disconnect.
	 */
	private static function google_status() {
		echo '<div class="kenvo-cb-card kenvo-cb-google">';
		if ( Kenvo_CB_Google_Calendar::is_connected() ) {
			echo '<p><span class="kenvo-cb-dot is-on"></span>' . esc_html__( 'Connected to Google Calendar.', 'kenvo-calendar-booking' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			echo '<input type="hidden" name="action" value="kenvo_cb_google_disconnect">';
			wp_nonce_field( 'kenvo_cb_google_disconnect' );
			echo '<button type="submit" class="button">' . esc_html__( 'Disconnect', 'kenvo-calendar-booking' ) . '</button>';
			echo '</form>';
		} elseif ( Kenvo_CB_Google_Calendar::has_credentials() ) {
			echo '<p><span class="kenvo-cb-dot"></span>' . esc_html__( 'Not connected yet.', 'kenvo-calendar-booking' ) . '</p>';
			echo '<p><a class="button button-primary" href="' . esc_url( Kenvo_CB_Google_Calendar::get_auth_url() ) . '">' . esc_html__( 'Connect Google Calendar', 'kenvo-calendar-booking' ) . '</a></p>';
		} else {
			echo '<p><span class="kenvo-cb-dot"></span>' . esc_html__( 'Optional. Save a Client ID and Client Secret below, then connect your account.', 'kenvo-calendar-booking' ) . '</p>';
		}
		echo '</div>';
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
		self::redirect( 'kenvo-cb-settings', 'google_disconnected' );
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
	 */
	private static function redirect( $page, $notice ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'            => $page,
					'kenvo_cb_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}
}
