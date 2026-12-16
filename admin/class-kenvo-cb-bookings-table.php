<?php
/**
 * Bookings list table.
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * WP_List_Table for bookings.
 */
class Kenvo_CB_Bookings_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'booking',
				'plural'   => 'bookings',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Current view.
	 *
	 * @return string
	 */
	public function current_view() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : 'upcoming';
		return in_array( $view, array( 'upcoming', 'past', 'cancelled', 'all' ), true ) ? $view : 'upcoming';
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'when'    => __( 'When', 'kenvo-calendar-booking' ),
			'name'    => __( 'Visitor', 'kenvo-calendar-booking' ),
			'type'    => __( 'Meeting type', 'kenvo-calendar-booking' ),
			'notes'   => __( 'Notes', 'kenvo-calendar-booking' ),
			'status'  => __( 'Status', 'kenvo-calendar-booking' ),
			'google'  => __( 'Google', 'kenvo-calendar-booking' ),
			'meeting' => __( 'Meeting link', 'kenvo-calendar-booking' ),
		);
	}

	/**
	 * Views (Upcoming | Past | Cancelled | All).
	 *
	 * @return array
	 */
	protected function get_views() {
		$labels  = array(
			'upcoming'  => __( 'Upcoming', 'kenvo-calendar-booking' ),
			'past'      => __( 'Past', 'kenvo-calendar-booking' ),
			'cancelled' => __( 'Cancelled', 'kenvo-calendar-booking' ),
			'all'       => __( 'All', 'kenvo-calendar-booking' ),
		);
		$current = $this->current_view();
		$views   = array();
		foreach ( $labels as $key => $label ) {
			$url           = add_query_arg(
				array(
					'page' => 'kenvo-cb-bookings',
					'view' => $key,
				),
				admin_url( 'admin.php' )
			);
			$views[ $key ] = sprintf(
				'<a href="%1$s"%2$s>%3$s</a>',
				esc_url( $url ),
				$current === $key ? ' class="current" aria-current="page"' : '',
				esc_html( $label )
			);
		}
		return $views;
	}

	/**
	 * Load items.
	 */
	public function prepare_items() {
		$per_page = 20;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

		$result = Kenvo_CB_Bookings::query(
			array(
				'view'     => $this->current_view(),
				'paged'    => $this->get_pagenum(),
				'per_page' => $per_page,
				'search'   => $search,
			)
		);

		$this->_column_headers = array( $this->get_columns(), array(), array(), 'when' );
		$this->items           = $result['items'];
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Empty state.
	 */
	public function no_items() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only search.
		if ( ! empty( $_GET['s'] ) ) {
			esc_html_e( 'No bookings match your search.', 'kenvo-calendar-booking' );
			return;
		}

		$view     = $this->current_view();
		$messages = array(
			'upcoming'  => array( __( 'No upcoming bookings yet', 'kenvo-calendar-booking' ), __( 'When someone books a time with you, it shows up here. Check that your hours are right and that the booking calendar is on a page.', 'kenvo-calendar-booking' ) ),
			'past'      => array( __( 'No past bookings', 'kenvo-calendar-booking' ), __( 'Bookings move here once their time has passed.', 'kenvo-calendar-booking' ) ),
			'cancelled' => array( __( 'No cancelled bookings', 'kenvo-calendar-booking' ), __( 'Bookings that you or a visitor cancel are listed here.', 'kenvo-calendar-booking' ) ),
			'all'       => array( __( 'No bookings yet', 'kenvo-calendar-booking' ), __( 'When someone books a time with you, it shows up here. Check that your hours are right and that the booking calendar is on a page.', 'kenvo-calendar-booking' ) ),
		);
		echo '<div class="kenvo-cb-empty"><strong>' . esc_html( $messages[ $view ][0] ) . '</strong><p>' . esc_html( $messages[ $view ][1] ) . '</p>';
		if ( in_array( $view, array( 'upcoming', 'all' ), true ) ) {
			echo '<a class="button" href="' . esc_url( Kenvo_CB_Admin_Pages::settings_url() ) . '">' . esc_html__( 'Go to Settings', 'kenvo-calendar-booking' ) . '</a>';
		}
		echo '</div>';
	}

	/**
	 * "When" column: date, time and relative time.
	 *
	 * @param object $item Booking.
	 * @return string
	 */
	protected function column_when( $item ) {
		$start = strtotime( $item->start_utc . ' UTC' );
		$end   = strtotime( $item->end_utc . ' UTC' );
		$time  = get_option( 'time_format' );
		$diff  = human_time_diff( $start );
		if ( $start > time() ) {
			/* translators: %s: time difference, such as "2 days" */
			$relative = sprintf( __( 'in %s', 'kenvo-calendar-booking' ), $diff );
		} else {
			/* translators: %s: time difference, such as "2 days" */
			$relative = sprintf( __( '%s ago', 'kenvo-calendar-booking' ), $diff );
		}

		$out  = '<strong>' . esc_html( wp_date( get_option( 'date_format' ), $start ) ) . '</strong>';
		$out .= '<span class="kenvo-cb-line">' . esc_html( wp_date( $time, $start ) . ' – ' . wp_date( $time, $end ) ) . '</span>';
		$out .= '<span class="kenvo-cb-line description">' . esc_html( $relative ) . '</span>';
		return $out;
	}

	/**
	 * Cancel link under the date. Replaces the parent's method, which adds the "Show more
	 * details" button on small screens, as row_actions() adds that button too.
	 *
	 * @param object $item        Booking.
	 * @param string $column_name Current column.
	 * @param string $primary     Primary column.
	 * @return string
	 */
	protected function handle_row_actions( $item, $column_name, $primary ) {
		if ( $column_name === $primary && 'cancelled' !== $item->status && strtotime( $item->start_utc . ' UTC' ) > time() ) {
			$url = wp_nonce_url(
				add_query_arg(
					array(
						'action' => 'kenvo_cb_cancel_booking',
						'id'     => (int) $item->id,
					),
					admin_url( 'admin-post.php' )
				),
				'kenvo_cb_cancel_booking_' . $item->id
			);
			return $this->row_actions(
				array(
					'cancel' => sprintf(
						'<a href="%1$s" class="submitdelete" data-kenvo-confirm="%2$s">%3$s</a>',
						esc_url( $url ),
						esc_attr__( 'Cancel this booking and email the visitor?', 'kenvo-calendar-booking' ),
						esc_html__( 'Cancel booking', 'kenvo-calendar-booking' )
					),
				)
			);
		}
		return parent::handle_row_actions( $item, $column_name, $primary );
	}

	/**
	 * Default columns.
	 *
	 * @param object $item        Booking.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		switch ( $column_name ) {
			case 'name':
				return '<strong>' . esc_html( $item->name ) . '</strong>'
					. '<a class="kenvo-cb-line" href="' . esc_url( 'mailto:' . $item->email ) . '">' . esc_html( $item->email ) . '</a>'
					. ( $item->phone ? '<span class="kenvo-cb-line">' . esc_html( $item->phone ) . '</span>' : '' );
			case 'type':
				$type = Kenvo_CB_Meeting_Types::get( $item->meeting_type_id );
				return $type ? esc_html( $type->name ) : '—';
			case 'notes':
				return $item->notes ? esc_html( wp_trim_words( $item->notes, 15 ) ) : '—';
			case 'status':
				if ( 'cancelled' === $item->status ) {
					return '<span class="kenvo-cb-status is-cancelled">' . esc_html__( 'Cancelled', 'kenvo-calendar-booking' ) . '</span>';
				}
				if ( 'pending_payment' === $item->status ) {
					return '<span class="kenvo-cb-status is-pending">' . esc_html__( 'Pending payment', 'kenvo-calendar-booking' ) . '</span>';
				}
				return '<span class="kenvo-cb-status is-confirmed">' . esc_html__( 'Confirmed', 'kenvo-calendar-booking' ) . '</span>';
			case 'google':
				return $item->google_event_id ? esc_html__( 'Synced', 'kenvo-calendar-booking' ) : '—';
			case 'meeting':
				return $item->meeting_url
					? '<a href="' . esc_url( $item->meeting_url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Join', 'kenvo-calendar-booking' ) . '</a>'
					: '—';
		}
		return '';
	}
}
