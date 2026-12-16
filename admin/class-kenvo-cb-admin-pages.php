<?php
/**
 * Admin screen markup: header bar, Bookings, Days Off, Settings and the welcome notice.
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the admin screens. Menus and form handlers are in Kenvo_CB_Admin.
 */
class Kenvo_CB_Admin_Pages {

	const DOCS_URL = 'https://wordpress.org/plugins/kenvo-calendar-booking/';

	/**
	 * Settings tabs.
	 *
	 * @return array Tab key => label.
	 */
	public static function tabs() {
		return array(
			'general'       => __( 'General', 'kenvo-calendar-booking' ),
			'availability'  => __( 'Availability', 'kenvo-calendar-booking' ),
			'notifications' => __( 'Notifications', 'kenvo-calendar-booking' ),
			'google'        => __( 'Google Calendar', 'kenvo-calendar-booking' ),
			'advanced'      => __( 'Advanced', 'kenvo-calendar-booking' ),
		);
	}

	/**
	 * URL of a settings tab.
	 *
	 * @param string $tab Tab key.
	 * @return string
	 */
	public static function settings_url( $tab = 'general' ) {
		return add_query_arg(
			array(
				'page' => 'kenvo-cb-settings',
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Header bar on every Kenvo screen, including those added by add-ons.
	 */
	public static function header() {
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( $screen->id, 'kenvo-cb' ) ) {
			return;
		}
		$links = array(
			'kenvo-cb-bookings' => __( 'Bookings', 'kenvo-calendar-booking' ),
			'kenvo-cb-days-off' => __( 'Days Off', 'kenvo-calendar-booking' ),
			'kenvo-cb-settings' => __( 'Settings', 'kenvo-calendar-booking' ),
		);
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only used to highlight the current link.
		$current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		?>
		<div class="kenvo-cb-bar">
			<span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span>
			<strong class="kenvo-cb-bar__name"><?php esc_html_e( 'Kenvo Calendar Booking', 'kenvo-calendar-booking' ); ?></strong>
			<span class="kenvo-cb-bar__version">
				<?php
				/* translators: %s: plugin version */
				echo esc_html( sprintf( __( 'Version %s', 'kenvo-calendar-booking' ), KENVO_CB_VERSION ) );
				?>
			</span>
			<nav class="kenvo-cb-bar__nav" aria-label="<?php esc_attr_e( 'Kenvo Calendar Booking', 'kenvo-calendar-booking' ); ?>">
				<?php foreach ( $links as $page => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $page ) ); ?>"<?php echo $page === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
				<a href="<?php echo esc_url( self::DOCS_URL ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Docs', 'kenvo-calendar-booking' ); ?>
					<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'kenvo-calendar-booking' ); ?></span>
					<span class="dashicons dashicons-external" aria-hidden="true"></span>
				</a>
			</nav>
		</div>
		<?php
	}

	/**
	 * Getting started notice.
	 */
	public static function welcome_notice() {
		?>
		<div class="notice notice-info is-dismissible kenvo-cb-welcome" data-kenvo-welcome="<?php echo esc_attr( wp_create_nonce( 'kenvo_cb_dismiss_welcome' ) ); ?>">
			<h2><?php esc_html_e( 'Start taking bookings in three steps', 'kenvo-calendar-booking' ); ?></h2>
			<ol>
				<li>
					<strong><?php esc_html_e( 'Set your hours', 'kenvo-calendar-booking' ); ?></strong>
					<p><?php esc_html_e( 'Choose the days and times when people can book you.', 'kenvo-calendar-booking' ); ?></p>
					<a class="button button-primary" href="<?php echo esc_url( self::settings_url( 'availability' ) ); ?>"><?php esc_html_e( 'Set weekly hours', 'kenvo-calendar-booking' ); ?></a>
				</li>
				<li>
					<strong><?php esc_html_e( 'Add the calendar to a page', 'kenvo-calendar-booking' ); ?></strong>
					<p>
						<?php
						printf(
							/* translators: %s: shortcode */
							esc_html__( 'Use the "Kenvo Booking Calendar" block, or the shortcode %s.', 'kenvo-calendar-booking' ),
							'<code>[kenvo_booking]</code>'
						);
						?>
					</p>
					<a class="button" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=page' ) ); ?>"><?php esc_html_e( 'Create a page', 'kenvo-calendar-booking' ); ?></a>
				</li>
				<li>
					<strong><?php esc_html_e( 'Connect Google Calendar (optional)', 'kenvo-calendar-booking' ); ?></strong>
					<p><?php esc_html_e( 'Hide times when you are busy and add Google Meet links.', 'kenvo-calendar-booking' ); ?></p>
					<a class="button" href="<?php echo esc_url( self::settings_url( 'google' ) ); ?>"><?php esc_html_e( 'Connect Google', 'kenvo-calendar-booking' ); ?></a>
				</li>
			</ol>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Bookings
	 * ------------------------------------------------------------------- */

	/**
	 * Bookings list.
	 */
	public static function bookings() {
		$table = new Kenvo_CB_Bookings_Table();
		$table->prepare_items();

		$counts = Kenvo_CB_Bookings::summary();
		$cards  = array(
			'today'     => array( __( 'Today', 'kenvo-calendar-booking' ), __( 'Confirmed bookings today', 'kenvo-calendar-booking' ) ),
			'upcoming'  => array( __( 'Upcoming', 'kenvo-calendar-booking' ), __( 'Confirmed, from now on', 'kenvo-calendar-booking' ) ),
			'week'      => array( __( 'This week', 'kenvo-calendar-booking' ), __( 'Confirmed bookings this week', 'kenvo-calendar-booking' ) ),
			'cancelled' => array( __( 'Cancelled this month', 'kenvo-calendar-booking' ), __( 'By the date they were booked for', 'kenvo-calendar-booking' ) ),
		);
		?>
		<div class="wrap kenvo-cb-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Bookings', 'kenvo-calendar-booking' ); ?></h1>
			<hr class="wp-header-end">

			<ul class="kenvo-cb-stats">
				<?php foreach ( $cards as $key => $card ) : ?>
					<li class="kenvo-cb-card">
						<span class="kenvo-cb-stats__label"><?php echo esc_html( $card[0] ); ?></span>
						<strong class="kenvo-cb-stats__number"><?php echo esc_html( number_format_i18n( $counts[ $key ] ) ); ?></strong>
						<span class="description"><?php echo esc_html( $card[1] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>

			<?php $table->views(); ?>
			<form method="get">
				<input type="hidden" name="page" value="kenvo-cb-bookings">
				<input type="hidden" name="view" value="<?php echo esc_attr( $table->current_view() ); ?>">
				<?php
				$table->search_box( __( 'Search bookings', 'kenvo-calendar-booking' ), 'kenvo-cb-search' );
				$table->display();
				?>
			</form>
			<p class="description">
				<?php
				/* translators: %s: site timezone */
				echo esc_html( sprintf( __( 'Times are in the site timezone (%s).', 'kenvo-calendar-booking' ), wp_timezone_string() ) );
				?>
			</p>
		</div>
		<?php
	}

	/* ---------------------------------------------------------------------
	 * Days off
	 * ------------------------------------------------------------------- */

	/**
	 * Days off.
	 */
	public static function days_off() {
		$days = Kenvo_CB_Days_Off::upcoming();
		$past = Kenvo_CB_Days_Off::past();
		?>
		<div class="wrap kenvo-cb-wrap">
			<h1><?php esc_html_e( 'Days Off', 'kenvo-calendar-booking' ); ?></h1>
			<hr class="wp-header-end">
			<p><?php esc_html_e( 'Visitors cannot book on these dates. If Google Calendar is connected and day-off sync is on, an all-day event is added to your calendar too.', 'kenvo-calendar-booking' ); ?></p>

			<div class="kenvo-cb-columns">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kenvo-cb-card">
					<h2><?php esc_html_e( 'Add a day off', 'kenvo-calendar-booking' ); ?></h2>
					<input type="hidden" name="action" value="kenvo_cb_add_day_off">
					<?php wp_nonce_field( 'kenvo_cb_add_day_off' ); ?>
					<p>
						<label for="kenvo-cb-day"><?php esc_html_e( 'Date', 'kenvo-calendar-booking' ); ?></label>
						<input type="date" id="kenvo-cb-day" name="day_date" required min="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>">
					</p>
					<p>
						<label for="kenvo-cb-reason"><?php esc_html_e( 'Reason (optional)', 'kenvo-calendar-booking' ); ?></label>
						<input type="text" id="kenvo-cb-reason" name="reason" maxlength="190" aria-describedby="kenvo-cb-reason-help">
						<span class="description" id="kenvo-cb-reason-help"><?php esc_html_e( 'Only you see this. Visitors just see the date as unavailable.', 'kenvo-calendar-booking' ); ?></span>
					</p>
					<?php submit_button( __( 'Add day off', 'kenvo-calendar-booking' ), 'primary', 'submit', false ); ?>
				</form>

				<div class="kenvo-cb-card">
					<h2><?php esc_html_e( 'Upcoming days off', 'kenvo-calendar-booking' ); ?></h2>
					<?php if ( $days ) : ?>
						<?php self::day_list( $days ); ?>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'No upcoming days off.', 'kenvo-calendar-booking' ); ?></p>
					<?php endif; ?>

					<?php if ( $past ) : ?>
						<details class="kenvo-cb-past">
							<summary>
								<?php
								/* translators: %s: number of days */
								echo esc_html( sprintf( __( 'Past days off (%s)', 'kenvo-calendar-booking' ), number_format_i18n( count( $past ) ) ) );
								?>
							</summary>
							<?php self::day_list( $past ); ?>
						</details>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * List of days off with remove buttons.
	 *
	 * @param object[] $days Rows.
	 */
	private static function day_list( array $days ) {
		echo '<ul class="kenvo-cb-days">';
		foreach ( $days as $day ) {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $day->day_date, wp_timezone() );
			$text = $date ? wp_date( 'l, ' . get_option( 'date_format' ), $date->getTimestamp() ) : $day->day_date;
			?>
			<li>
				<div>
					<strong><?php echo esc_html( $text ); ?></strong>
					<?php if ( $day->google_event_id ) : ?>
						<span class="kenvo-cb-status is-confirmed"><?php esc_html_e( 'In Google Calendar', 'kenvo-calendar-booking' ); ?></span>
					<?php endif; ?>
					<?php if ( $day->reason ) : ?>
						<span class="description"><?php echo esc_html( $day->reason ); ?></span>
					<?php endif; ?>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="kenvo_cb_delete_day_off">
					<input type="hidden" name="id" value="<?php echo esc_attr( $day->id ); ?>">
					<?php wp_nonce_field( 'kenvo_cb_delete_day_off_' . $day->id, '_wpnonce', true, true ); ?>
					<button type="submit" class="button-link button-link-delete">
						<?php esc_html_e( 'Remove', 'kenvo-calendar-booking' ); ?>
						<span class="screen-reader-text"><?php echo esc_html( $text ); ?></span>
					</button>
				</form>
			</li>
			<?php
		}
		echo '</ul>';
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------- */

	/**
	 * Settings page. Every tab is part of one form, so saving always sends all settings.
	 */
	public static function settings() {
		// "Booking rules" edit the default meeting type.
		$s    = array_merge( Kenvo_CB_Settings::all(), Kenvo_CB_Meeting_Types::default_rules() );
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only selects the visible tab.
		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		$current = isset( $tabs[ $current ] ) ? $current : 'general';
		?>
		<div class="wrap kenvo-cb-wrap">
			<h1><?php esc_html_e( 'Settings', 'kenvo-calendar-booking' ); ?></h1>
			<hr class="wp-header-end">
			<?php settings_errors(); ?>

			<nav class="nav-tab-wrapper" data-kenvo-tabs aria-label="<?php esc_attr_e( 'Settings sections', 'kenvo-calendar-booking' ); ?>">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::settings_url( $key ) ); ?>" id="kenvo-cb-tab-<?php echo esc_attr( $key ); ?>" data-kenvo-tab="<?php echo esc_attr( $key ); ?>" class="nav-tab<?php echo $key === $current ? ' nav-tab-active' : ''; ?>"<?php echo $key === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<form method="post" action="options.php" id="kenvo-cb-settings-form">
				<?php settings_fields( 'kenvo_cb_settings_group' ); ?>
				<?php foreach ( array_keys( $tabs ) as $key ) : ?>
					<div class="kenvo-cb-panel" id="kenvo-cb-panel-<?php echo esc_attr( $key ); ?>"<?php echo $key === $current ? '' : ' hidden'; ?>>
						<?php call_user_func( array( __CLASS__, 'tab_' . $key ), $s ); ?>
					</div>
				<?php endforeach; ?>
				<?php submit_button(); ?>
			</form>

			<?php // Outside the settings form, because forms cannot be nested. The Disconnect button points here. ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="kenvo-cb-disconnect-form">
				<input type="hidden" name="action" value="kenvo_cb_google_disconnect">
				<?php wp_nonce_field( 'kenvo_cb_google_disconnect', '_wpnonce', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Form name of a setting.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function name( $key ) {
		return Kenvo_CB_Settings::OPTION . '[' . $key . ']';
	}

	/**
	 * General tab: booking rules.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_general( array $s ) {
		$fields = array(
			'slot_duration' => array( 'duration', __( 'Meeting length', 'kenvo-calendar-booking' ), __( 'minutes', 'kenvo-calendar-booking' ), 5, 480, 5, __( 'How long each booking lasts.', 'kenvo-calendar-booking' ) ),
			'buffer'        => array( 'buffer', __( 'Buffer between meetings', 'kenvo-calendar-booking' ), __( 'minutes', 'kenvo-calendar-booking' ), 0, 240, 5, __( 'Free time kept before and after every booking.', 'kenvo-calendar-booking' ) ),
			'min_notice'    => array( 'notice', __( 'Minimum notice', 'kenvo-calendar-booking' ), __( 'hours', 'kenvo-calendar-booking' ), 0, 720, 1, __( 'Visitors cannot book a time that starts sooner than this.', 'kenvo-calendar-booking' ) ),
			'max_days'      => array( 'max', __( 'Booking window', 'kenvo-calendar-booking' ), __( 'days ahead', 'kenvo-calendar-booking' ), 1, 365, 1, __( 'How far into the future visitors can book.', 'kenvo-calendar-booking' ) ),
		);
		?>
		<h2><?php esc_html_e( 'Booking rules', 'kenvo-calendar-booking' ); ?></h2>
		<table class="form-table" role="presentation">
			<?php foreach ( $fields as $key => list( $id, $label, $unit, $min, $max, $step, $help ) ) : ?>
				<tr>
					<th scope="row"><label for="kenvo-cb-<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label></th>
					<td>
						<input type="number" class="small-text" id="kenvo-cb-<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="<?php echo esc_attr( $s[ $key ] ); ?>" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" step="<?php echo esc_attr( $step ); ?>" aria-describedby="kenvo-cb-<?php echo esc_attr( $id ); ?>-help">
						<?php echo esc_html( $unit ); ?>
						<p class="description" id="kenvo-cb-<?php echo esc_attr( $id ); ?>-help"><?php echo esc_html( $help ); ?></p>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>

		<div class="kenvo-cb-card">
			<h3><?php esc_html_e( 'Add the booking calendar to a page', 'kenvo-calendar-booking' ); ?></h3>
			<p><?php esc_html_e( 'In the block editor, add the "Kenvo Booking Calendar" block. In other editors, use the shortcode:', 'kenvo-calendar-booking' ); ?></p>
			<?php self::copy_field( 'kenvo-cb-shortcode', __( 'Shortcode', 'kenvo-calendar-booking' ), '[kenvo_booking title="Book a call"]' ); ?>
		</div>
		<?php
	}

	/**
	 * Availability tab: weekly hours.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_availability( array $s ) {
		$days  = array(
			__( 'Sunday', 'kenvo-calendar-booking' ),
			__( 'Monday', 'kenvo-calendar-booking' ),
			__( 'Tuesday', 'kenvo-calendar-booking' ),
			__( 'Wednesday', 'kenvo-calendar-booking' ),
			__( 'Thursday', 'kenvo-calendar-booking' ),
			__( 'Friday', 'kenvo-calendar-booking' ),
			__( 'Saturday', 'kenvo-calendar-booking' ),
		);
		$first = (int) get_option( 'start_of_week', 1 );
		?>
		<h2><?php esc_html_e( 'Weekly hours', 'kenvo-calendar-booking' ); ?></h2>
		<p class="description">
			<?php
			printf(
				/* translators: 1: timezone name, 2: link to General Settings */
				esc_html__( 'Hours use the site timezone (%1$s). Change it in %2$s.', 'kenvo-calendar-booking' ),
				'<strong>' . esc_html( wp_timezone_string() ) . '</strong>',
				'<a href="' . esc_url( admin_url( 'options-general.php' ) ) . '">' . esc_html__( 'Settings → General', 'kenvo-calendar-booking' ) . '</a>'
			);
			?>
		</p>
		<div class="kenvo-cb-hours" data-kenvo-invalid="<?php esc_attr_e( 'The end time must be after the start time.', 'kenvo-calendar-booking' ); ?>">
			<?php for ( $i = 0; $i < 7; $i++ ) : ?>
				<?php
				$d    = ( $first + $i ) % 7;
				$row  = $s['weekly_hours'][ $d ];
				$base = self::name( 'weekly_hours' ) . '[' . $d . ']';
				?>
				<div class="kenvo-cb-hours__row" data-kenvo-day="<?php echo esc_attr( $d ); ?>">
					<label class="kenvo-cb-switch">
						<input type="checkbox" data-kenvo-day-toggle name="<?php echo esc_attr( $base ); ?>[enabled]" value="1" <?php checked( $row['enabled'] ); ?>>
						<span class="kenvo-cb-switch__track" aria-hidden="true"></span>
						<?php echo esc_html( $days[ $d ] ); ?>
					</label>
					<div class="kenvo-cb-hours__times">
						<?php /* translators: %s: day of the week */ ?>
						<input type="time" data-kenvo-start aria-label="<?php echo esc_attr( sprintf( __( '%s start time', 'kenvo-calendar-booking' ), $days[ $d ] ) ); ?>" name="<?php echo esc_attr( $base ); ?>[start]" value="<?php echo esc_attr( $row['start'] ); ?>">
						<span aria-hidden="true">–</span>
						<?php /* translators: %s: day of the week */ ?>
						<input type="time" data-kenvo-end aria-label="<?php echo esc_attr( sprintf( __( '%s end time', 'kenvo-calendar-booking' ), $days[ $d ] ) ); ?>" name="<?php echo esc_attr( $base ); ?>[end]" value="<?php echo esc_attr( $row['end'] ); ?>">
						<button type="button" class="button-link" data-kenvo-copy-hours>
							<?php esc_html_e( 'Copy to all weekdays', 'kenvo-calendar-booking' ); ?>
							<span class="screen-reader-text">(<?php echo esc_html( $days[ $d ] ); ?>)</span>
						</button>
					</div>
					<span class="kenvo-cb-hours__closed description"><?php esc_html_e( 'Not available', 'kenvo-calendar-booking' ); ?></span>
				</div>
			<?php endfor; ?>
		</div>
		<p class="description">
			<?php
			printf(
				/* translators: %s: link to the Days Off screen */
				esc_html__( 'Taking a holiday? Add single dates under %s.', 'kenvo-calendar-booking' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=kenvo-cb-days-off' ) ) . '">' . esc_html__( 'Days Off', 'kenvo-calendar-booking' ) . '</a>'
			);
			?>
		</p>
		<?php
	}

	/**
	 * Notifications tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_notifications( array $s ) {
		?>
		<h2><?php esc_html_e( 'Notifications', 'kenvo-calendar-booking' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="kenvo-cb-email"><?php esc_html_e( 'Send new bookings to', 'kenvo-calendar-booking' ); ?></label></th>
				<td>
					<input type="email" id="kenvo-cb-email" name="<?php echo esc_attr( self::name( 'notify_email' ) ); ?>" value="<?php echo esc_attr( $s['notify_email'] ); ?>" class="regular-text" aria-describedby="kenvo-cb-email-help">
					<p class="description" id="kenvo-cb-email-help"><?php esc_html_e( 'You get an email here for each new booking and when a visitor cancels. Visitors always get their own confirmation.', 'kenvo-calendar-booking' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="kenvo-cb-title"><?php esc_html_e( 'Event title', 'kenvo-calendar-booking' ); ?></label></th>
				<td>
					<input type="text" id="kenvo-cb-title" name="<?php echo esc_attr( self::name( 'event_title' ) ); ?>" value="<?php echo esc_attr( $s['event_title'] ); ?>" class="regular-text" aria-describedby="kenvo-cb-title-help">
					<p class="description" id="kenvo-cb-title-help"><?php esc_html_e( 'Used for Google Calendar events. {name} is replaced with the visitor\'s name.', 'kenvo-calendar-booking' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Google Calendar tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_google( array $s ) {
		$connected = Kenvo_CB_Google_Calendar::is_connected();
		$options   = array(
			'google_check_busy'      => array( __( 'Hide times when I am busy in Google Calendar', 'kenvo-calendar-booking' ), '' ),
			'google_sync_days_off'   => array( __( 'Add days off to Google Calendar as all-day events', 'kenvo-calendar-booking' ), '' ),
			'google_invite_attendee' => array( __( 'Add the visitor as a guest (Google emails them an invitation)', 'kenvo-calendar-booking' ), __( 'When this is off, visitors get a calendar file with their confirmation email instead.', 'kenvo-calendar-booking' ) ),
			'google_meet'            => array( __( 'Add a Google Meet link', 'kenvo-calendar-booking' ), __( 'Each booking gets its own video call link.', 'kenvo-calendar-booking' ) ),
		);
		self::google_status( $connected, $s['google_calendar_id'] );
		?>
		<h2><?php esc_html_e( 'Sync options', 'kenvo-calendar-booking' ); ?></h2>
		<fieldset class="kenvo-cb-options">
			<legend class="screen-reader-text"><?php esc_html_e( 'Sync options', 'kenvo-calendar-booking' ); ?></legend>
			<?php foreach ( $options as $key => list( $label, $help ) ) : ?>
				<label class="kenvo-cb-switch">
					<input type="checkbox" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="1" <?php checked( $s[ $key ] ); ?>>
					<span class="kenvo-cb-switch__track" aria-hidden="true"></span>
					<span>
						<?php echo esc_html( $label ); ?>
						<?php if ( $help ) : ?>
							<span class="description"><?php echo esc_html( $help ); ?></span>
						<?php endif; ?>
					</span>
				</label>
			<?php endforeach; ?>
		</fieldset>

		<h2><?php esc_html_e( 'Setup guide', 'kenvo-calendar-booking' ); ?></h2>
		<ol class="kenvo-cb-steps">
			<li>
				<strong><?php esc_html_e( 'Create a Google Cloud project', 'kenvo-calendar-booking' ); ?></strong>
				<p>
					<?php
					printf(
						/* translators: %s: link to Google Cloud Console */
						esc_html__( 'In the %s, create a project and enable the Google Calendar API.', 'kenvo-calendar-booking' ),
						'<a href="https://console.cloud.google.com/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Google Cloud Console', 'kenvo-calendar-booking' ) . '</a>'
					);
					?>
				</p>
			</li>
			<li>
				<strong><?php esc_html_e( 'Create an OAuth client', 'kenvo-calendar-booking' ); ?></strong>
				<p><?php esc_html_e( 'Set up the OAuth consent screen, then create an OAuth client ID of type "Web application". Paste this address under Authorized redirect URIs:', 'kenvo-calendar-booking' ); ?></p>
				<?php self::copy_field( 'kenvo-cb-redirect', __( 'Authorized redirect URI', 'kenvo-calendar-booking' ), Kenvo_CB_Google_Calendar::redirect_uri() ); ?>
			</li>
			<li>
				<strong><?php esc_html_e( 'Paste your client details and save', 'kenvo-calendar-booking' ); ?></strong>
				<p>
					<label for="kenvo-cb-client-id"><?php esc_html_e( 'Client ID', 'kenvo-calendar-booking' ); ?></label>
					<input type="text" id="kenvo-cb-client-id" name="<?php echo esc_attr( self::name( 'google_client_id' ) ); ?>" value="<?php echo esc_attr( $s['google_client_id'] ); ?>" class="code" autocomplete="off">
				</p>
				<p>
					<label for="kenvo-cb-client-secret"><?php esc_html_e( 'Client Secret', 'kenvo-calendar-booking' ); ?></label>
					<input type="password" id="kenvo-cb-client-secret" name="<?php echo esc_attr( self::name( 'google_client_secret' ) ); ?>" value="" class="code" autocomplete="new-password" placeholder="<?php echo $s['google_client_secret'] ? esc_attr__( 'Saved – leave blank to keep', 'kenvo-calendar-booking' ) : ''; ?>">
				</p>
				<p>
					<label for="kenvo-cb-calendar"><?php esc_html_e( 'Calendar ID', 'kenvo-calendar-booking' ); ?></label>
					<input type="text" id="kenvo-cb-calendar" name="<?php echo esc_attr( self::name( 'google_calendar_id' ) ); ?>" value="<?php echo esc_attr( $s['google_calendar_id'] ); ?>" class="code" aria-describedby="kenvo-cb-calendar-help">
					<span class="description" id="kenvo-cb-calendar-help"><?php esc_html_e( 'Use "primary" for your main calendar, or a calendar ID from its Google Calendar settings.', 'kenvo-calendar-booking' ); ?></span>
				</p>
			</li>
			<li>
				<strong><?php esc_html_e( 'Connect your account', 'kenvo-calendar-booking' ); ?></strong>
				<p><?php esc_html_e( 'After saving, click "Connect Google Calendar" at the top of this tab and approve access.', 'kenvo-calendar-booking' ); ?></p>
			</li>
		</ol>
		<?php
	}

	/**
	 * Connection status card with connect / disconnect.
	 *
	 * @param bool   $connected   Whether an account is connected.
	 * @param string $calendar_id Calendar ID.
	 */
	private static function google_status( $connected, $calendar_id ) {
		?>
		<div class="kenvo-cb-card kenvo-cb-google">
			<span class="kenvo-cb-dot<?php echo $connected ? ' is-on' : ''; ?>" aria-hidden="true"></span>
			<div>
				<strong><?php echo $connected ? esc_html__( 'Connected', 'kenvo-calendar-booking' ) : esc_html__( 'Not connected', 'kenvo-calendar-booking' ); ?></strong>
				<?php if ( $connected ) : ?>
					<span class="description">
						<?php esc_html_e( 'Calendar:', 'kenvo-calendar-booking' ); ?>
						<code><?php echo esc_html( $calendar_id ); ?></code>
					</span>
				<?php elseif ( Kenvo_CB_Google_Calendar::has_credentials() ) : ?>
					<span class="description"><?php esc_html_e( 'Your client details are saved. Connect your account to finish.', 'kenvo-calendar-booking' ); ?></span>
				<?php else : ?>
					<span class="description"><?php esc_html_e( 'Optional. Follow the setup guide below to connect your account.', 'kenvo-calendar-booking' ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( $connected ) : ?>
				<button type="submit" class="button" form="kenvo-cb-disconnect-form"><?php esc_html_e( 'Disconnect', 'kenvo-calendar-booking' ); ?></button>
			<?php elseif ( Kenvo_CB_Google_Calendar::has_credentials() ) : ?>
				<a class="button button-primary" href="<?php echo esc_url( Kenvo_CB_Google_Calendar::get_auth_url() ); ?>"><?php esc_html_e( 'Connect Google Calendar', 'kenvo-calendar-booking' ); ?></a>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Advanced tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_advanced( array $s ) {
		?>
		<h2><?php esc_html_e( 'Uninstall', 'kenvo-calendar-booking' ); ?></h2>
		<fieldset class="kenvo-cb-options">
			<legend class="screen-reader-text"><?php esc_html_e( 'Uninstall', 'kenvo-calendar-booking' ); ?></legend>
			<label class="kenvo-cb-switch">
				<input type="checkbox" name="<?php echo esc_attr( self::name( 'delete_data' ) ); ?>" value="1" <?php checked( $s['delete_data'] ); ?>>
				<span class="kenvo-cb-switch__track" aria-hidden="true"></span>
				<span>
					<?php esc_html_e( 'Delete all bookings, days off and settings when the plugin is deleted', 'kenvo-calendar-booking' ); ?>
					<span class="description"><?php esc_html_e( 'This cannot be undone. Deactivating the plugin never deletes anything.', 'kenvo-calendar-booking' ); ?></span>
				</span>
			</label>
		</fieldset>
		<?php
	}

	/**
	 * Read-only text with a Copy button.
	 *
	 * @param string $id    Input ID.
	 * @param string $label Accessible label.
	 * @param string $value Text to copy.
	 */
	private static function copy_field( $id, $label, $value ) {
		?>
		<div class="kenvo-cb-copy">
			<input type="text" id="<?php echo esc_attr( $id ); ?>" class="code" readonly aria-label="<?php echo esc_attr( $label ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<button type="button" class="button" data-kenvo-copy="#<?php echo esc_attr( $id ); ?>" data-kenvo-copied="<?php esc_attr_e( 'Copied', 'kenvo-calendar-booking' ); ?>"><?php esc_html_e( 'Copy', 'kenvo-calendar-booking' ); ?></button>
		</div>
		<?php
	}
}
