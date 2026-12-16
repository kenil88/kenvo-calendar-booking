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
	private function current_view() {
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
			'name'    => __( 'Name', 'kenvo-calendar-booking' ),
			'email'   => __( 'Email', 'kenvo-calendar-booking' ),
			'phone'   => __( 'Phone', 'kenvo-calendar-booking' ),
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

		$this->_column_headers = array( $this->get_columns(), array(), array() );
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
		esc_html_e( 'No bookings found.', 'kenvo-calendar-booking' );
	}

	/**
	 * "When" column with row actions.
	 *
	 * @param object $item Booking.
	 * @return string
	 */
	protected function column_when( $item ) {
		$out = '<strong>' . esc_html( Kenvo_CB_Emails::when( $item, '' ) ) . '</strong>';

		if ( 'cancelled' !== $item->status && strtotime( $item->start_utc . ' UTC' ) > time() ) {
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
			$out .= $this->row_actions(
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
		return $out;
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
				return esc_html( $item->name );
			case 'email':
				return '<a href="' . esc_url( 'mailto:' . $item->email ) . '">' . esc_html( $item->email ) . '</a>';
			case 'phone':
				return $item->phone ? esc_html( $item->phone ) : '—';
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
