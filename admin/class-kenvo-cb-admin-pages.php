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
			'kenvo-cb-bookings' => array(
				'label' => __( 'Bookings', 'kenvo-calendar-booking' ),
				'url'   => admin_url( 'admin.php?page=kenvo-cb-bookings' ),
			),
			'kenvo-cb-days-off' => array(
				'label' => __( 'Days Off', 'kenvo-calendar-booking' ),
				'url'   => admin_url( 'admin.php?page=kenvo-cb-days-off' ),
			),
			'kenvo-cb-settings' => array(
				'label' => __( 'Settings', 'kenvo-calendar-booking' ),
				'url'   => admin_url( 'admin.php?page=kenvo-cb-settings' ),
			),
		);

		/**
		 * Filter the links in the header bar of the Kenvo screens.
		 *
		 * @since 1.1.1
		 *
		 * @param array $links Page slug => { label, url }, both unescaped. The link whose key is the
		 *                     current page is highlighted. Links without a label or URL are skipped.
		 */
		$links = array_filter( (array) apply_filters( 'kenvo_cb_admin_header_links', $links ), array( __CLASS__, 'is_link' ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only used to highlight the current link.
		$current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		?>
		<div class="kenvo-cb-admin kenvo-cb-bar">
			<img class="kenvo-cb-bar__logo" src="<?php echo esc_url( KENVO_CB_URL . 'admin/images/kenvo-logo.png' ); ?>" width="32" height="32" alt="">
			<strong class="kenvo-cb-bar__name"><?php esc_html_e( 'Kenvo Booking', 'kenvo-calendar-booking' ); ?></strong>
			<span class="kenvo-cb-bar__version">
				<?php
				/* translators: %s: plugin version */
				echo esc_html( sprintf( __( 'Version %s', 'kenvo-calendar-booking' ), KENVO_CB_VERSION ) );
				?>
			</span>
			<nav class="kenvo-cb-bar__nav" aria-label="<?php esc_attr_e( 'Kenvo Booking', 'kenvo-calendar-booking' ); ?>">
				<?php foreach ( $links as $page => $link ) : ?>
					<a href="<?php echo esc_url( $link['url'] ); ?>"<?php echo $page === $current ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $link['label'] ); ?></a>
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
	 * Does a header link have a label and a usable URL?
	 *
	 * @param mixed $link Link from the kenvo_cb_admin_header_links filter.
	 * @return bool
	 */
	private static function is_link( $link ) {
		return is_array( $link )
			&& isset( $link['label'], $link['url'] )
			&& is_string( $link['label'] ) && '' !== trim( $link['label'] )
			&& is_string( $link['url'] ) && '' !== esc_url( $link['url'] );
	}

	/**
	 * Getting started notice.
	 */
	public static function welcome_notice() {
		?>
		<div class="notice notice-info is-dismissible kenvo-cb-admin kenvo-cb-welcome" data-kenvo-welcome="<?php echo esc_attr( wp_create_nonce( 'kenvo_cb_dismiss_welcome' ) ); ?>">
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

		$counts = Kenvo_CB_Bookings::summary( $table->query_args() );
		$cards  = array(
			'today'     => array( __( 'Today', 'kenvo-calendar-booking' ), __( 'Confirmed bookings today', 'kenvo-calendar-booking' ) ),
			'upcoming'  => array( __( 'Upcoming', 'kenvo-calendar-booking' ), __( 'Confirmed, from now on', 'kenvo-calendar-booking' ) ),
			'week'      => array( __( 'This week', 'kenvo-calendar-booking' ), __( 'Confirmed bookings this week', 'kenvo-calendar-booking' ) ),
			'cancelled' => array( __( 'Cancelled this month', 'kenvo-calendar-booking' ), __( 'By the date they were booked for', 'kenvo-calendar-booking' ) ),
		);
		?>
		<div class="wrap kenvo-cb-admin kenvo-cb-wrap">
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
		<div class="wrap kenvo-cb-admin kenvo-cb-wrap">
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
		<div class="wrap kenvo-cb-admin kenvo-cb-wrap">
			<h1><?php esc_html_e( 'Settings', 'kenvo-calendar-booking' ); ?></h1>
			<hr class="wp-header-end">
			<?php self::saved_message(); ?>

			<div class="kenvo-cb-layout">
				<nav class="kenvo-cb-nav" data-kenvo-tabs aria-label="<?php esc_attr_e( 'Settings sections', 'kenvo-calendar-booking' ); ?>">
					<?php foreach ( $tabs as $key => $label ) : ?>
						<a href="<?php echo esc_url( self::settings_url( $key ) ); ?>" id="kenvo-cb-tab-<?php echo esc_attr( $key ); ?>" data-kenvo-tab="<?php echo esc_attr( $key ); ?>" class="kenvo-cb-nav__item<?php echo $key === $current ? ' is-active' : ''; ?>"<?php echo $key === $current ? ' aria-current="page"' : ''; ?>>
							<?php self::icon( $key ); ?>
							<?php echo esc_html( $label ); ?>
						</a>
					<?php endforeach; ?>
				</nav>

				<?php // Autocomplete is off so that a reload never restores edits that would look saved. ?>
				<form method="post" action="options.php" id="kenvo-cb-settings-form" class="kenvo-cb-form" autocomplete="off">
					<?php settings_fields( 'kenvo_cb_settings_group' ); ?>
					<div class="kenvo-cb-panels">
						<?php foreach ( array_keys( $tabs ) as $key ) : ?>
							<div class="kenvo-cb-panel" id="kenvo-cb-panel-<?php echo esc_attr( $key ); ?>"<?php echo $key === $current ? '' : ' hidden'; ?>>
								<?php call_user_func( array( __CLASS__, 'tab_' . $key ), $s ); ?>
							</div>
						<?php endforeach; ?>
					</div>
					<?php self::preview(); ?>
					<div class="kenvo-cb-savebar">
						<span class="kenvo-cb-savebar__text" role="status" data-kenvo-clean="<?php esc_attr_e( 'All changes saved', 'kenvo-calendar-booking' ); ?>" data-kenvo-dirty="<?php esc_attr_e( 'You have unsaved changes', 'kenvo-calendar-booking' ); ?>"></span>
						<span class="spinner"></span>
						<?php submit_button( '', 'primary', 'submit', false ); ?>
					</div>
				</form>
			</div>

			<?php // Outside the settings form, because forms cannot be nested. The Disconnect button points here. ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="kenvo-cb-disconnect-form">
				<input type="hidden" name="action" value="kenvo_cb_google_disconnect">
				<?php wp_nonce_field( 'kenvo_cb_google_disconnect', '_wpnonce', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Toast after saving. Anything other than plain success is shown as a normal notice.
	 */
	private static function saved_message() {
		$problems = wp_list_filter( get_settings_errors(), array( 'type' => 'success' ), 'NOT' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows a message.
		if ( $problems || empty( $_GET['settings-updated'] ) ) {
			settings_errors();
			return;
		}
		?>
		<div class="kenvo-cb-toast" data-kenvo-toast>
			<?php self::icon( 'check' ); ?>
			<?php esc_html_e( 'Settings saved.', 'kenvo-calendar-booking' ); ?>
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
	 * Card heading with a one-line description.
	 *
	 * @param string $title       Title.
	 * @param string $description Description.
	 */
	private static function card_head( $title, $description ) {
		?>
		<div class="kenvo-cb-card__head">
			<h2><?php echo esc_html( $title ); ?></h2>
			<p class="description"><?php echo esc_html( $description ); ?></p>
		</div>
		<?php
	}

	/**
	 * Open a field row: label and help on the left. Print the control, then call field_close().
	 *
	 * @param string $id    ID of the control. The help text gets the ID "{$id}-help".
	 * @param string $label Label.
	 * @param string $help  Optional. Help text.
	 */
	private static function field_open( $id, $label, $help = '' ) {
		?>
		<div class="kenvo-cb-field">
			<div class="kenvo-cb-field__text">
				<label for="<?php echo esc_attr( $id ); ?>" id="<?php echo esc_attr( $id ); ?>-label"><?php echo esc_html( $label ); ?></label>
				<?php if ( $help ) : ?>
					<p class="description" id="<?php echo esc_attr( $id ); ?>-help"><?php echo esc_html( $help ); ?></p>
				<?php endif; ?>
			</div>
			<div class="kenvo-cb-field__control">
		<?php
	}

	/**
	 * Close a field row.
	 */
	private static function field_close() {
		echo '</div></div>';
	}

	/**
	 * Number input with a unit and +/- buttons. The buttons are for the mouse only, as the
	 * arrow keys already do the same in a number input.
	 *
	 * @param string $key   Setting key.
	 * @param string $id    Input ID.
	 * @param int    $value Value.
	 * @param string $unit  Unit.
	 * @param int[]  $range Minimum, maximum and the step of the buttons.
	 */
	private static function number( $key, $id, $value, $unit, array $range ) {
		list( $min, $max, $step ) = $range;
		?>
		<div class="kenvo-cb-number">
			<button type="button" tabindex="-1" aria-hidden="true" data-kenvo-step="<?php echo esc_attr( -$step ); ?>">−</button>
			<input type="number" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="<?php echo esc_attr( $value ); ?>" min="<?php echo esc_attr( $min ); ?>" max="<?php echo esc_attr( $max ); ?>" required aria-describedby="<?php echo esc_attr( $id ); ?>-unit <?php echo esc_attr( $id ); ?>-help">
			<span class="kenvo-cb-number__unit" id="<?php echo esc_attr( $id ); ?>-unit"><?php echo esc_html( $unit ); ?></span>
			<button type="button" tabindex="-1" aria-hidden="true" data-kenvo-step="<?php echo esc_attr( $step ); ?>">+</button>
		</div>
		<?php
	}

	/**
	 * Checkbox shown as a switch, with its label and help.
	 *
	 * @param string $key   Setting key.
	 * @param bool   $on    Whether it is on.
	 * @param string $label Label.
	 * @param string $help  Optional. Help text.
	 */
	private static function toggle( $key, $on, $label, $help = '' ) {
		$id = 'kenvo-cb-' . str_replace( '_', '-', $key );
		?>
		<div class="kenvo-cb-toggle">
			<div>
				<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
				<?php if ( $help ) : ?>
					<p class="description" id="<?php echo esc_attr( $id ); ?>-help"><?php echo esc_html( $help ); ?></p>
				<?php endif; ?>
			</div>
			<input type="checkbox" role="switch" class="kenvo-cb-switch" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::name( $key ) ); ?>" value="1" aria-checked="<?php echo $on ? 'true' : 'false'; ?>"<?php echo $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : ''; ?> <?php checked( (bool) $on ); ?>>
		</div>
		<?php
	}

	/**
	 * General tab: booking rules.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_general( array $s ) {
		$lengths = array( 15, 30, 45, 60 );
		$length  = (int) $s['slot_duration'];
		$custom  = ! in_array( $length, $lengths, true );
		?>
		<section class="kenvo-cb-card">
			<?php
			self::card_head( __( 'Booking rules', 'kenvo-calendar-booking' ), __( 'How long meetings are, and how early or late people can book.', 'kenvo-calendar-booking' ) );
			self::field_open( 'kenvo-cb-duration', __( 'Meeting length', 'kenvo-calendar-booking' ), __( 'How long each booking lasts.', 'kenvo-calendar-booking' ) );
			?>
			<div class="kenvo-cb-length<?php echo $custom ? ' is-custom' : ''; ?>" data-kenvo-length>
				<?php // The number input below is the setting; these buttons only fill it in. ?>
				<div class="kenvo-cb-segments" role="radiogroup" aria-labelledby="kenvo-cb-duration-label" aria-describedby="kenvo-cb-duration-help">
					<?php foreach ( $lengths as $minutes ) : ?>
						<label>
							<input type="radio" name="kenvo_cb_length" value="<?php echo esc_attr( $minutes ); ?>" <?php checked( $length, $minutes ); ?>>
							<span>
								<?php echo esc_html( number_format_i18n( $minutes ) ); ?>
								<span class="screen-reader-text"><?php esc_html_e( 'minutes', 'kenvo-calendar-booking' ); ?></span>
							</span>
						</label>
					<?php endforeach; ?>
					<label>
						<input type="radio" name="kenvo_cb_length" value="custom" <?php checked( $custom ); ?>>
						<span><?php esc_html_e( 'Custom', 'kenvo-calendar-booking' ); ?></span>
					</label>
				</div>
				<?php self::number( 'slot_duration', 'kenvo-cb-duration', $length, __( 'min', 'kenvo-calendar-booking' ), array( 5, 480, 5 ) ); ?>
			</div>
			<?php
			self::field_close();

			self::field_open( 'kenvo-cb-buffer', __( 'Buffer between meetings', 'kenvo-calendar-booking' ), __( 'Free time kept before and after every booking.', 'kenvo-calendar-booking' ) );
			self::number( 'buffer', 'kenvo-cb-buffer', $s['buffer'], __( 'min', 'kenvo-calendar-booking' ), array( 0, 240, 5 ) );
			self::field_close();

			self::field_open( 'kenvo-cb-notice', __( 'Minimum notice', 'kenvo-calendar-booking' ), __( 'Visitors cannot book a time that starts sooner than this.', 'kenvo-calendar-booking' ) );
			self::number( 'min_notice', 'kenvo-cb-notice', $s['min_notice'], __( 'hours', 'kenvo-calendar-booking' ), array( 0, 720, 1 ) );
			self::field_close();

			self::field_open( 'kenvo-cb-max', __( 'Booking window', 'kenvo-calendar-booking' ), __( 'How many days ahead visitors can book.', 'kenvo-calendar-booking' ) );
			self::number( 'max_days', 'kenvo-cb-max', $s['max_days'], __( 'days', 'kenvo-calendar-booking' ), array( 1, 365, 1 ) );
			self::field_close();
			?>
		</section>

		<section class="kenvo-cb-card">
			<?php
			self::card_head( __( 'Add the booking calendar to a page', 'kenvo-calendar-booking' ), __( 'In the block editor, add the "Kenvo Booking Calendar" block. In other editors, use the shortcode:', 'kenvo-calendar-booking' ) );
			self::copy_field( 'kenvo-cb-shortcode', __( 'Shortcode', 'kenvo-calendar-booking' ), '[kenvo_booking title="Book a call"]' );
			?>
		</section>
		<?php
	}

	/**
	 * Availability tab: weekly hours.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_availability( array $s ) {
		global $wp_locale;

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
		$order = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$order[] = ( $first + $i ) % 7;
		}
		?>
		<section class="kenvo-cb-card">
			<?php self::card_head( __( 'Weekly hours', 'kenvo-calendar-booking' ), __( 'The days and times when people can book you.', 'kenvo-calendar-booking' ) ); ?>

			<?php // Drawn by the script. The rows below hold the same information as text. ?>
			<?php /* translators: %s: number of open hours in a day, such as 7.5. "h" stands for hours. */ ?>
			<div class="kenvo-cb-week" aria-hidden="true" data-kenvo-hours-label="<?php esc_attr_e( '%s h', 'kenvo-calendar-booking' ); ?>">
				<?php foreach ( $order as $d ) : ?>
					<div data-kenvo-week="<?php echo esc_attr( $d ); ?>">
						<span class="kenvo-cb-week__hours"></span>
						<span class="kenvo-cb-week__track"><span></span></span>
						<span><?php echo esc_html( $wp_locale->get_weekday_abbrev( $wp_locale->get_weekday( $d ) ) ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>

			<div class="kenvo-cb-hours" data-kenvo-invalid="<?php esc_attr_e( 'The end time must be after the start time.', 'kenvo-calendar-booking' ); ?>" data-kenvo-copied="<?php esc_attr_e( 'Hours copied.', 'kenvo-calendar-booking' ); ?>">
				<?php foreach ( $order as $d ) : ?>
					<?php
					$row  = $s['weekly_hours'][ $d ];
					$base = self::name( 'weekly_hours' ) . '[' . $d . ']';
					$id   = 'kenvo-cb-day-' . $d;
					?>
					<div class="kenvo-cb-hours__row<?php echo $row['enabled'] ? '' : ' is-off'; ?>" data-kenvo-day="<?php echo esc_attr( $d ); ?>" role="group" aria-label="<?php echo esc_attr( $days[ $d ] ); ?>">
						<div class="kenvo-cb-hours__day">
							<input type="checkbox" role="switch" class="kenvo-cb-switch" id="<?php echo esc_attr( $id ); ?>" data-kenvo-day-toggle name="<?php echo esc_attr( $base ); ?>[enabled]" value="1" aria-checked="<?php echo $row['enabled'] ? 'true' : 'false'; ?>" <?php checked( (bool) $row['enabled'] ); ?>>
							<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $days[ $d ] ); ?></label>
						</div>
						<div class="kenvo-cb-hours__times">
							<?php /* translators: %s: day of the week */ ?>
							<input type="time" data-kenvo-start aria-label="<?php echo esc_attr( sprintf( __( '%s start time', 'kenvo-calendar-booking' ), $days[ $d ] ) ); ?>" name="<?php echo esc_attr( $base ); ?>[start]" value="<?php echo esc_attr( $row['start'] ); ?>">
							<span aria-hidden="true">–</span>
							<?php /* translators: %s: day of the week */ ?>
							<input type="time" data-kenvo-end aria-label="<?php echo esc_attr( sprintf( __( '%s end time', 'kenvo-calendar-booking' ), $days[ $d ] ) ); ?>" name="<?php echo esc_attr( $base ); ?>[end]" value="<?php echo esc_attr( $row['end'] ); ?>">
							<span class="kenvo-cb-hours__copy">
								<button type="button" data-kenvo-copy-hours="weekdays"><?php esc_html_e( 'Copy to weekdays', 'kenvo-calendar-booking' ); ?></button>
								<button type="button" data-kenvo-copy-hours="all"><?php esc_html_e( 'Copy to all', 'kenvo-calendar-booking' ); ?></button>
							</span>
						</div>
						<span class="kenvo-cb-hours__closed"><?php esc_html_e( 'Unavailable', 'kenvo-calendar-booking' ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>

			<p class="description">
				<?php
				printf(
					/* translators: 1: timezone name, 2: link to General Settings */
					esc_html__( 'Hours use the site timezone (%1$s). Change it in %2$s.', 'kenvo-calendar-booking' ),
					'<strong>' . esc_html( wp_timezone_string() ) . '</strong>',
					'<a href="' . esc_url( admin_url( 'options-general.php' ) ) . '">' . esc_html__( 'Settings → General', 'kenvo-calendar-booking' ) . '</a>'
				);
				echo ' ';
				printf(
					/* translators: %s: link to the Days Off screen */
					esc_html__( 'Taking a holiday? Add single dates under %s.', 'kenvo-calendar-booking' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=kenvo-cb-days-off' ) ) . '">' . esc_html__( 'Days Off', 'kenvo-calendar-booking' ) . '</a>'
				);
				?>
			</p>
		</section>
		<?php
	}

	/**
	 * Notifications tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_notifications( array $s ) {
		?>
		<section class="kenvo-cb-card">
			<?php
			self::card_head( __( 'Notifications', 'kenvo-calendar-booking' ), __( 'Visitors always get their own confirmation email.', 'kenvo-calendar-booking' ) );
			self::field_open( 'kenvo-cb-email', __( 'Send new bookings to', 'kenvo-calendar-booking' ), __( 'You get an email here for each new booking and when a visitor cancels.', 'kenvo-calendar-booking' ) );
			?>
			<div class="kenvo-cb-affix">
				<?php self::icon( 'email' ); ?>
				<input type="email" id="kenvo-cb-email" name="<?php echo esc_attr( self::name( 'notify_email' ) ); ?>" value="<?php echo esc_attr( $s['notify_email'] ); ?>" aria-describedby="kenvo-cb-email-help">
			</div>
			<?php
			self::field_close();
			self::field_open( 'kenvo-cb-title', __( 'Event title', 'kenvo-calendar-booking' ), __( 'Used for Google Calendar events. {name} is replaced with the visitor\'s name.', 'kenvo-calendar-booking' ) );
			?>
			<input type="text" id="kenvo-cb-title" name="<?php echo esc_attr( self::name( 'event_title' ) ); ?>" value="<?php echo esc_attr( $s['event_title'] ); ?>" aria-describedby="kenvo-cb-title-help">
			<button type="button" class="kenvo-cb-chip" data-kenvo-token="{name}" data-kenvo-target="kenvo-cb-title">
				<span aria-hidden="true">+</span>
				<span class="screen-reader-text"><?php esc_html_e( 'Insert', 'kenvo-calendar-booking' ); ?></span>
				<code>{name}</code>
			</button>
			<?php self::field_close(); ?>
		</section>
		<?php
	}

	/**
	 * Google Calendar tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_google( array $s ) {
		self::google_status( Kenvo_CB_Google_Calendar::is_connected(), $s['google_calendar_id'] );
		?>
		<section class="kenvo-cb-card">
			<?php self::card_head( __( 'Setup guide', 'kenvo-calendar-booking' ), __( 'You only need to do this once.', 'kenvo-calendar-booking' ) ); ?>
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
					<p><?php esc_html_e( 'Copy the Client ID and Client Secret from Google into the fields below.', 'kenvo-calendar-booking' ); ?></p>
				</li>
				<li>
					<strong><?php esc_html_e( 'Connect your account', 'kenvo-calendar-booking' ); ?></strong>
					<p><?php esc_html_e( 'After saving, click "Connect Google Calendar" at the top of this tab and approve access.', 'kenvo-calendar-booking' ); ?></p>
				</li>
			</ol>
		</section>

		<section class="kenvo-cb-card">
			<?php
			self::card_head( __( 'Connection details', 'kenvo-calendar-booking' ), __( 'From your OAuth client in the Google Cloud Console.', 'kenvo-calendar-booking' ) );
			self::field_open( 'kenvo-cb-client-id', __( 'Client ID', 'kenvo-calendar-booking' ) );
			?>
			<input type="text" id="kenvo-cb-client-id" name="<?php echo esc_attr( self::name( 'google_client_id' ) ); ?>" value="<?php echo esc_attr( $s['google_client_id'] ); ?>" class="code" autocomplete="off">
			<?php
			self::field_close();
			self::field_open( 'kenvo-cb-client-secret', __( 'Client Secret', 'kenvo-calendar-booking' ) );
			?>
			<input type="password" id="kenvo-cb-client-secret" name="<?php echo esc_attr( self::name( 'google_client_secret' ) ); ?>" value="" class="code" autocomplete="new-password" placeholder="<?php echo $s['google_client_secret'] ? esc_attr__( 'Saved – leave blank to keep', 'kenvo-calendar-booking' ) : ''; ?>">
			<?php
			self::field_close();
			self::field_open( 'kenvo-cb-calendar', __( 'Calendar ID', 'kenvo-calendar-booking' ), __( 'Use "primary" for your main calendar, or a calendar ID from its Google Calendar settings.', 'kenvo-calendar-booking' ) );
			?>
			<input type="text" id="kenvo-cb-calendar" name="<?php echo esc_attr( self::name( 'google_calendar_id' ) ); ?>" value="<?php echo esc_attr( $s['google_calendar_id'] ); ?>" class="code" aria-describedby="kenvo-cb-calendar-help">
			<?php self::field_close(); ?>

			<h3><?php esc_html_e( 'Sync options', 'kenvo-calendar-booking' ); ?></h3>
			<?php
			self::toggle( 'google_check_busy', $s['google_check_busy'], __( 'Hide times when I am busy in Google Calendar', 'kenvo-calendar-booking' ) );
			self::toggle( 'google_sync_days_off', $s['google_sync_days_off'], __( 'Add days off to Google Calendar as all-day events', 'kenvo-calendar-booking' ) );
			self::toggle( 'google_invite_attendee', $s['google_invite_attendee'], __( 'Add the visitor as a guest (Google emails them an invitation)', 'kenvo-calendar-booking' ), __( 'When this is off, visitors get a calendar file with their confirmation email instead.', 'kenvo-calendar-booking' ) );
			self::toggle( 'google_meet', $s['google_meet'], __( 'Add a Google Meet link', 'kenvo-calendar-booking' ), __( 'Each booking gets its own video call link.', 'kenvo-calendar-booking' ) );
			?>
		</section>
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
		<section class="kenvo-cb-card kenvo-cb-google">
			<span class="kenvo-cb-dot<?php echo $connected ? ' is-on' : ''; ?>" aria-hidden="true"></span>
			<div>
				<h2><?php echo $connected ? esc_html__( 'Connected', 'kenvo-calendar-booking' ) : esc_html__( 'Not connected', 'kenvo-calendar-booking' ); ?></h2>
				<p class="description">
					<?php if ( $connected ) : ?>
						<?php esc_html_e( 'Calendar:', 'kenvo-calendar-booking' ); ?>
						<code><?php echo esc_html( $calendar_id ); ?></code>
					<?php elseif ( Kenvo_CB_Google_Calendar::has_credentials() ) : ?>
						<?php esc_html_e( 'Your client details are saved. Connect your account to finish.', 'kenvo-calendar-booking' ); ?>
					<?php else : ?>
						<?php esc_html_e( 'Optional. Follow the setup guide below to connect your account.', 'kenvo-calendar-booking' ); ?>
					<?php endif; ?>
				</p>
			</div>
			<?php if ( $connected ) : ?>
				<button type="submit" class="button" form="kenvo-cb-disconnect-form"><?php esc_html_e( 'Disconnect', 'kenvo-calendar-booking' ); ?></button>
			<?php elseif ( Kenvo_CB_Google_Calendar::has_credentials() ) : ?>
				<a class="button button-primary" href="<?php echo esc_url( Kenvo_CB_Google_Calendar::get_auth_url() ); ?>"><?php esc_html_e( 'Connect Google Calendar', 'kenvo-calendar-booking' ); ?></a>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Advanced tab.
	 *
	 * @param array $s Settings.
	 */
	private static function tab_advanced( array $s ) {
		?>
		<section class="kenvo-cb-card is-danger">
			<?php
			self::card_head( __( 'Danger zone', 'kenvo-calendar-booking' ), __( 'This cannot be undone. Deactivating the plugin never deletes anything.', 'kenvo-calendar-booking' ) );
			self::toggle( 'delete_data', $s['delete_data'], __( 'Delete all data on uninstall', 'kenvo-calendar-booking' ), __( 'Removes all bookings, days off, meeting types and settings when the plugin is deleted.', 'kenvo-calendar-booking' ) );
			?>
		</section>
		<?php
	}

	/**
	 * Small picture of the booking widget beside the General and Availability tabs. Filled in
	 * by the script from the form, so it shows unsaved changes too.
	 */
	private static function preview() {
		?>
		<aside class="kenvo-cb-card kenvo-cb-preview" data-kenvo-preview="general availability" data-kenvo-week-start="<?php echo esc_attr( (int) get_option( 'start_of_week', 1 ) ); ?>" data-kenvo-locale="<?php echo esc_attr( str_replace( '_', '-', get_locale() ) ); ?>" data-kenvo-today="<?php echo esc_attr( wp_date( 'Y-m-d' ) ); ?>" hidden>
			<?php self::card_head( __( 'Live preview', 'kenvo-calendar-booking' ), __( 'A simplified picture of your booking calendar.', 'kenvo-calendar-booking' ) ); ?>
			<div class="kenvo-cb-mock" aria-hidden="true">
				<strong><?php echo esc_html( Kenvo_CB_Meeting_Types::get_default()->name ); ?></strong>
				<span class="kenvo-cb-mock__meta">
					<?php self::icon( 'availability' ); ?>
					<?php /* translators: %d: meeting length in minutes */ ?>
					<span data-kenvo-mock-length="<?php esc_attr_e( '%d min', 'kenvo-calendar-booking' ); ?>"></span>
				</span>
				<span class="kenvo-cb-mock__month"></span>
				<div class="kenvo-cb-mock__days"></div>
				<div class="kenvo-cb-mock__times"></div>
				<span class="kenvo-cb-mock__empty" hidden><?php esc_html_e( 'No times available', 'kenvo-calendar-booking' ); ?></span>
			</div>
			<div class="kenvo-cb-preview__color">
				<?php // No name attribute: this is never saved. ?>
				<input type="color" id="kenvo-cb-preview-color" value="#2563eb" aria-describedby="kenvo-cb-preview-color-help">
				<div>
					<label for="kenvo-cb-preview-color"><?php esc_html_e( 'Try an accent color', 'kenvo-calendar-booking' ); ?></label>
					<p class="description" id="kenvo-cb-preview-color-help"><?php esc_html_e( 'Preview only. Set the real color in the block\'s settings.', 'kenvo-calendar-booking' ); ?></p>
				</div>
			</div>
		</aside>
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
			<button type="button" class="button" data-kenvo-copy="#<?php echo esc_attr( $id ); ?>" data-kenvo-copied="<?php esc_attr_e( 'Copied!', 'kenvo-calendar-booking' ); ?>"><?php esc_html_e( 'Copy', 'kenvo-calendar-booking' ); ?></button>
		</div>
		<?php
	}

	/**
	 * Print a decorative icon.
	 *
	 * @param string $name Icon name.
	 */
	private static function icon( $name ) {
		// 24 x 24 stroke paths.
		$paths = array(
			'general'       => 'M4 7h9M19 7h1M4 17h1M11 17h9M16 4.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M8 14.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5',
			'availability'  => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M12 7v5l3 2',
			'notifications' => 'M6 10a6 6 0 1 1 12 0c0 5 2 6 2 6H4s2-1 2-6M10 20h4',
			'google'        => 'M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1M4 10h16M8 3v4M16 3v4',
			'advanced'      => 'M8 7l-5 5 5 5M16 7l5 5-5 5M13.5 4l-3 16',
			'email'         => 'M4 5h16a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1M3.5 6.5L12 13l8.5-6.5',
			'check'         => 'M5 12.5l4.5 4.5L19 7.5',
		);
		printf( '<svg class="kenvo-cb-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="%s"/></svg>', esc_attr( $paths[ $name ] ) );
	}
}
