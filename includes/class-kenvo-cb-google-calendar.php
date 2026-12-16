<?php
/**
 * Google Calendar integration (OAuth 2.0 + Calendar API v3), using the WordPress HTTP API.
 *
 * The site owner supplies their own Google Cloud OAuth client; no data passes through
 * any server other than this site and Google.
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * Thin Google Calendar client.
 */
class Kenvo_CB_Google_Calendar {

	const TOKEN_OPTION = 'kenvo_cb_google_tokens';
	const AUTH_URL     = 'https://accounts.google.com/o/oauth2/v2/auth';
	const TOKEN_URL    = 'https://oauth2.googleapis.com/token';
	const REVOKE_URL   = 'https://oauth2.googleapis.com/revoke';
	const API_URL      = 'https://www.googleapis.com/calendar/v3';
	const SCOPES       = 'https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.freebusy';

	/**
	 * OAuth redirect URI to register in Google Cloud.
	 *
	 * @return string
	 */
	public static function redirect_uri() {
		return admin_url( 'admin-post.php?action=kenvo_cb_google_callback' );
	}

	/**
	 * Are client ID and secret saved?
	 *
	 * @return bool
	 */
	public static function has_credentials() {
		return '' !== Kenvo_CB_Settings::get( 'google_client_id' ) && '' !== Kenvo_CB_Settings::get( 'google_client_secret' );
	}

	/**
	 * Is an account connected?
	 *
	 * @return bool
	 */
	public static function is_connected() {
		$tokens = get_option( self::TOKEN_OPTION, array() );
		return self::has_credentials() && ! empty( $tokens['refresh_token'] );
	}

	/**
	 * Google consent screen URL (stores a one-time state value).
	 *
	 * @return string
	 */
	public static function get_auth_url() {
		$state = wp_generate_password( 32, false );
		set_transient( 'kenvo_cb_oauth_state_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS );

		$params = array(
			'client_id'              => Kenvo_CB_Settings::get( 'google_client_id' ),
			'redirect_uri'           => self::redirect_uri(),
			'response_type'          => 'code',
			'scope'                  => self::SCOPES,
			'access_type'            => 'offline',
			'prompt'                 => 'consent',
			'include_granted_scopes' => 'true',
			'state'                  => $state,
		);
		return add_query_arg( array_map( 'rawurlencode', $params ), self::AUTH_URL );
	}

	/**
	 * Handle the OAuth redirect (admin-post.php?action=kenvo_cb_google_callback).
	 */
	public static function handle_callback() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'kenvo-calendar-booking' ), 403 );
		}

		$settings_url = admin_url( 'admin.php?page=kenvo-cb-settings&tab=google' );
		$key          = 'kenvo_cb_oauth_state_' . get_current_user_id();
		$expected     = get_transient( $key );
		delete_transient( $key );

		// The state value is our CSRF check for this request; there is no WP nonce on an OAuth redirect.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! $expected || ! hash_equals( (string) $expected, $state ) || '' === $code ) {
			wp_safe_redirect( add_query_arg( 'kenvo_cb_notice', 'google_failed', $settings_url ) );
			exit;
		}

		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 15,
				'body'    => array(
					'code'          => $code,
					'client_id'     => Kenvo_CB_Settings::get( 'google_client_id' ),
					'client_secret' => Kenvo_CB_Settings::get( 'google_client_secret' ),
					'redirect_uri'  => self::redirect_uri(),
					'grant_type'    => 'authorization_code',
				),
			)
		);
		$body = is_wp_error( $response ) ? array() : json_decode( wp_remote_retrieve_body( $response ), true );

		if ( empty( $body['access_token'] ) || empty( $body['refresh_token'] ) ) {
			wp_safe_redirect( add_query_arg( 'kenvo_cb_notice', 'google_failed', $settings_url ) );
			exit;
		}

		update_option(
			self::TOKEN_OPTION,
			array(
				'access_token'  => $body['access_token'],
				'refresh_token' => $body['refresh_token'],
				'expires_at'    => time() + (int) $body['expires_in'] - 60,
			),
			false
		);
		self::flush_busy_cache();

		wp_safe_redirect( add_query_arg( 'kenvo_cb_notice', 'google_connected', $settings_url ) );
		exit;
	}

	/**
	 * Revoke and forget the tokens.
	 */
	public static function disconnect() {
		$tokens = get_option( self::TOKEN_OPTION, array() );
		if ( ! empty( $tokens['refresh_token'] ) ) {
			wp_remote_post(
				self::REVOKE_URL,
				array(
					'timeout' => 10,
					'body'    => array( 'token' => $tokens['refresh_token'] ),
				)
			);
		}
		delete_option( self::TOKEN_OPTION );
		self::flush_busy_cache();
	}

	/**
	 * Busy ranges for the configured calendar, cached for five minutes.
	 *
	 * @param int $start_ts UTC timestamp.
	 * @param int $end_ts   UTC timestamp.
	 * @return array [start_ts, end_ts] pairs. Empty on error (fails open).
	 */
	public static function get_busy( $start_ts, $end_ts ) {
		$cache_key = 'kenvo_cb_busy_' . md5( (int) get_option( 'kenvo_cb_busy_version', 1 ) . '|' . $start_ts . '|' . $end_ts );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$calendar = Kenvo_CB_Settings::get( 'google_calendar_id' );
		$result   = self::request(
			'POST',
			'/freeBusy',
			array(
				'timeMin' => gmdate( 'c', $start_ts ),
				'timeMax' => gmdate( 'c', $end_ts ),
				'items'   => array( array( 'id' => $calendar ) ),
			)
		);
		if ( is_wp_error( $result ) ) {
			return array();
		}

		$ranges = array();
		if ( ! empty( $result['calendars'][ $calendar ]['busy'] ) ) {
			foreach ( $result['calendars'][ $calendar ]['busy'] as $busy ) {
				$ranges[] = array( strtotime( $busy['start'] ), strtotime( $busy['end'] ) );
			}
		}

		set_transient( $cache_key, $ranges, 5 * MINUTE_IN_SECONDS );
		return $ranges;
	}

	/**
	 * Create the calendar event for a booking, with a Google Meet link if enabled.
	 *
	 * @param object $booking Booking row.
	 * @return array|WP_Error { id: string, meeting_url: string }. The URL is empty without Meet.
	 */
	public static function create_booking_event( $booking ) {
		$title = str_replace( '{name}', $booking->name, (string) Kenvo_CB_Settings::get( 'event_title' ) );

		$description = array(
			/* translators: %s: visitor email */
			sprintf( __( 'Email: %s', 'kenvo-calendar-booking' ), $booking->email ),
		);
		if ( $booking->phone ) {
			/* translators: %s: visitor phone number */
			$description[] = sprintf( __( 'Phone: %s', 'kenvo-calendar-booking' ), $booking->phone );
		}
		if ( $booking->notes ) {
			$description[] = '';
			$description[] = $booking->notes;
		}

		$event = array(
			'summary'     => $title,
			'description' => implode( "\n", $description ),
			'start'       => array( 'dateTime' => gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $booking->start_utc . ' UTC' ) ) ),
			'end'         => array( 'dateTime' => gmdate( 'Y-m-d\TH:i:s\Z', strtotime( $booking->end_utc . ' UTC' ) ) ),
		);

		$query = array();
		if ( Kenvo_CB_Settings::get( 'google_invite_attendee' ) ) {
			$event['attendees'] = array(
				array(
					'email'       => $booking->email,
					'displayName' => $booking->name,
				),
			);

			$query['sendUpdates'] = 'all';
		}
		if ( Kenvo_CB_Settings::get( 'google_meet' ) ) {
			$event['conferenceData'] = array(
				'createRequest' => array(
					'requestId'             => wp_generate_uuid4(),
					'conferenceSolutionKey' => array( 'type' => 'hangoutsMeet' ),
				),
			);
		}

		/**
		 * Filter the Google Calendar event body before it is created.
		 *
		 * @param array  $event   Event resource.
		 * @param object $booking Booking row.
		 */
		$event = apply_filters( 'kenvo_cb_google_event', $event, $booking );

		// Without this parameter Google ignores conferenceData.
		if ( isset( $event['conferenceData'] ) ) {
			$query['conferenceDataVersion'] = 1;
		}

		$result = self::request( 'POST', self::events_path( $query ), $event );

		// Some calendars do not allow Meet. A booking without a link is better than no event.
		if ( is_wp_error( $result ) && isset( $event['conferenceData'] ) ) {
			$error = $result->get_error_data();
			if ( isset( $error['status'] ) && 400 === $error['status'] ) {
				unset( $event['conferenceData'], $query['conferenceDataVersion'] );
				$result = self::request( 'POST', self::events_path( $query ), $event );
			}
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		self::flush_busy_cache();
		if ( empty( $result['id'] ) ) {
			return new WP_Error( 'kenvo_cb_google', 'No event ID returned.' );
		}

		// Meet links are created asynchronously; if it was not ready yet, look once more.
		if ( isset( $event['conferenceData'] ) && empty( $result['hangoutLink'] ) ) {
			$latest = self::request( 'GET', self::calendar_path() . '/events/' . rawurlencode( $result['id'] ) );
			if ( ! is_wp_error( $latest ) && ! empty( $latest['hangoutLink'] ) ) {
				$result['hangoutLink'] = $latest['hangoutLink'];
			}
		}

		return array(
			'id'          => (string) $result['id'],
			'meeting_url' => empty( $result['hangoutLink'] ) ? '' : esc_url_raw( $result['hangoutLink'], array( 'https' ) ),
		);
	}

	/**
	 * Create an all-day "day off" event.
	 *
	 * @param string $date   Y-m-d.
	 * @param string $reason Optional reason.
	 * @return string|WP_Error Event ID.
	 */
	public static function create_day_off_event( $date, $reason = '' ) {
		$next    = gmdate( 'Y-m-d', strtotime( $date . ' +1 day' ) );
		$summary = __( 'Day off', 'kenvo-calendar-booking' ) . ( $reason ? ' – ' . $reason : '' );

		$result = self::request(
			'POST',
			self::calendar_path() . '/events',
			array(
				'summary'      => $summary,
				'start'        => array( 'date' => $date ),
				'end'          => array( 'date' => $next ),
				'transparency' => 'opaque',
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return isset( $result['id'] ) ? (string) $result['id'] : new WP_Error( 'kenvo_cb_google', 'No event ID returned.' );
	}

	/**
	 * Delete an event.
	 *
	 * @param string $event_id      Event ID.
	 * @param bool   $notify_guests Email attendees about the cancellation.
	 * @return true|WP_Error
	 */
	public static function delete_event( $event_id, $notify_guests = true ) {
		$query  = $notify_guests ? '?sendUpdates=all' : '';
		$result = self::request( 'DELETE', self::calendar_path() . '/events/' . rawurlencode( $event_id ) . $query );
		self::flush_busy_cache();
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Invalidate cached busy ranges.
	 */
	public static function flush_busy_cache() {
		update_option( 'kenvo_cb_busy_version', (int) get_option( 'kenvo_cb_busy_version', 1 ) + 1, false );
	}

	/**
	 * /calendars/{id} path.
	 *
	 * @return string
	 */
	private static function calendar_path() {
		return '/calendars/' . rawurlencode( Kenvo_CB_Settings::get( 'google_calendar_id' ) );
	}

	/**
	 * /calendars/{id}/events path with a query string.
	 *
	 * @param array $query Query parameters.
	 * @return string
	 */
	private static function events_path( array $query ) {
		return self::calendar_path() . '/events' . ( $query ? '?' . http_build_query( $query, '', '&' ) : '' );
	}

	/**
	 * Valid access token, refreshing when needed.
	 *
	 * @return string|WP_Error
	 */
	private static function get_access_token() {
		$tokens = get_option( self::TOKEN_OPTION, array() );
		if ( empty( $tokens['refresh_token'] ) ) {
			return new WP_Error( 'kenvo_cb_google_disconnected', __( 'Google Calendar is not connected.', 'kenvo-calendar-booking' ) );
		}
		if ( ! empty( $tokens['access_token'] ) && ! empty( $tokens['expires_at'] ) && $tokens['expires_at'] > time() ) {
			return $tokens['access_token'];
		}

		$response = wp_remote_post(
			self::TOKEN_URL,
			array(
				'timeout' => 15,
				'body'    => array(
					'client_id'     => Kenvo_CB_Settings::get( 'google_client_id' ),
					'client_secret' => Kenvo_CB_Settings::get( 'google_client_secret' ),
					'refresh_token' => $tokens['refresh_token'],
					'grant_type'    => 'refresh_token',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( empty( $body['access_token'] ) ) {
			if ( isset( $body['error'] ) && 'invalid_grant' === $body['error'] ) {
				delete_option( self::TOKEN_OPTION ); // Access was revoked in Google.
			}
			return new WP_Error( 'kenvo_cb_google_refresh', __( 'Could not refresh the Google access token.', 'kenvo-calendar-booking' ) );
		}

		$tokens['access_token'] = $body['access_token'];
		$tokens['expires_at']   = time() + (int) $body['expires_in'] - 60;
		update_option( self::TOKEN_OPTION, $tokens, false );

		return $tokens['access_token'];
	}

	/**
	 * Authenticated Calendar API request.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path after /calendar/v3.
	 * @param array|null $body   JSON body.
	 * @return array|WP_Error Decoded response.
	 */
	private static function request( $method, $path, $body = null ) {
		$token = self::get_access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$args = array(
			'method'  => $method,
			'timeout' => 15,
			'headers' => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( self::API_URL . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code >= 400 ) {
			$message = isset( $decoded['error']['message'] ) ? $decoded['error']['message'] : 'HTTP ' . $code;
			return new WP_Error( 'kenvo_cb_google_api', $message, array( 'status' => $code ) );
		}
		return is_array( $decoded ) ? $decoded : array();
	}
}
