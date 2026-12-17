<?php
/**
 * Uninstall: remove data only if the site owner opted in (Settings → Advanced).
 *
 * @package KenvoCalendarBooking
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-kenvo-cb-lock.php';

// The scheduled event and the booking lock are not user data, so they always go.
wp_clear_scheduled_hook( 'kenvo_cb_cleanup_pending' );
delete_option( Kenvo_CB_Lock::key() );

$kenvo_cb_settings = get_option( 'kenvo_cb_settings', array() );

if ( empty( $kenvo_cb_settings['delete_data'] ) ) {
	return;
}

// Revoke Google access before forgetting the token.
$kenvo_cb_tokens = get_option( 'kenvo_cb_google_tokens', array() );
if ( ! empty( $kenvo_cb_tokens['refresh_token'] ) ) {
	wp_remote_post(
		'https://oauth2.googleapis.com/revoke',
		array(
			'timeout' => 10,
			'body'    => array( 'token' => $kenvo_cb_tokens['refresh_token'] ),
		)
	);
}

global $wpdb;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'kenvo_cb_bookings' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'kenvo_cb_days_off' ) );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'kenvo_cb_meeting_types' ) );
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_kenvo_cb_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_kenvo_cb_' ) . '%'
	)
);
// phpcs:enable

delete_metadata( 'user', 0, 'kenvo_cb_welcome_dismissed', '', true );

foreach ( array( 'kenvo_cb_settings', 'kenvo_cb_google_tokens', 'kenvo_cb_db_version', 'kenvo_cb_busy_version', 'kenvo_cb_default_meeting_type' ) as $kenvo_cb_option ) {
	delete_option( $kenvo_cb_option );
}
