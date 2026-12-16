<?php
/**
 * Meeting types repository.
 *
 * Custom tables need direct queries; rows are cached per request in a static property.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * CRUD for the kenvo_cb_meeting_types table.
 *
 * A meeting type is an object with: id, name, slug, description, duration (minutes),
 * buffer (minutes), min_notice (hours), max_days, weekly_hours (array, or null for the
 * global hours), color, status (active|inactive), sort_order and created_at.
 *
 * The "Booking rules" in Settings and the default meeting type always hold the same
 * values: saving either one updates the other.
 */
class Kenvo_CB_Meeting_Types {

	const DEFAULT_OPTION = 'kenvo_cb_default_meeting_type';

	/**
	 * Slug with a special meaning in the block and shortcode.
	 */
	const SLUG_ALL = 'all';

	/**
	 * Settings key => meeting type column, for the default type.
	 */
	const SETTINGS_MAP = array(
		'slot_duration' => 'duration',
		'buffer'        => 'buffer',
		'min_notice'    => 'min_notice',
		'max_days'      => 'max_days',
	);

	/**
	 * Numeric columns: [ minimum, maximum, default ]. Same limits as the Settings screen.
	 */
	const LIMITS = array(
		'duration'   => array( 5, 480, 30 ),
		'buffer'     => array( 0, 240, 0 ),
		'min_notice' => array( 0, 720, 2 ),
		'max_days'   => array( 1, 365, 30 ),
	);

	/**
	 * Per-request cache of stored types.
	 *
	 * @var object[]|null
	 */
	private static $rows = null;

	/**
	 * True while the default type and the settings are being synced, to stop recursion.
	 *
	 * @var bool
	 */
	private static $syncing = false;

	/**
	 * Hook in.
	 */
	public static function init() {
		// Not update_option_{option}: that is skipped when the saved value has not changed.
		add_filter( 'pre_update_option_' . Kenvo_CB_Settings::OPTION, array( __CLASS__, 'sync_from_settings' ) );
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'kenvo_cb_meeting_types';
	}

	/**
	 * All meeting types, in display order.
	 *
	 * @param string $status Optional. Only return types with this status (active|inactive).
	 * @return object[]
	 */
	public static function get_all( $status = '' ) {
		/**
		 * Filter the meeting types. get(), get_by_slug() and get_default() use the same list.
		 *
		 * @since 1.1.0
		 *
		 * @param object[] $types Meeting types (active and inactive), in display order.
		 */
		$types = apply_filters( 'kenvo_cb_meeting_types', array_map( array( __CLASS__, 'copy' ), self::rows() ) );
		$types = array_filter( (array) $types, 'is_object' );

		if ( '' !== $status ) {
			$types = array_filter(
				$types,
				static function ( $type ) use ( $status ) {
					return $status === $type->status;
				}
			);
		}
		return array_values( $types );
	}

	/**
	 * Get a meeting type by ID.
	 *
	 * @param int $id Meeting type ID.
	 * @return object|null
	 */
	public static function get( $id ) {
		return self::find( self::get_all(), 'id', (int) $id );
	}

	/**
	 * Get a meeting type by slug.
	 *
	 * @param string $slug Slug.
	 * @return object|null
	 */
	public static function get_by_slug( $slug ) {
		return self::find( self::get_all(), 'slug', (string) $slug );
	}

	/**
	 * The default meeting type, edited under Settings → Booking rules. Never null.
	 *
	 * @return object
	 */
	public static function get_default() {
		$id   = self::default_id();
		$type = self::get( $id );
		if ( ! $type ) {
			$type = self::find( self::rows(), 'id', $id );
		}
		if ( $type ) {
			return $type;
		}

		// The table is missing or empty (a failed upgrade): fall back to the saved settings.
		$settings = Kenvo_CB_Settings::all();
		return self::prepare(
			(object) array(
				'id'         => 0,
				'name'       => __( 'Meeting', 'kenvo-calendar-booking' ),
				'slug'       => 'default',
				'duration'   => $settings['slot_duration'],
				'buffer'     => $settings['buffer'],
				'min_notice' => $settings['min_notice'],
				'max_days'   => $settings['max_days'],
			)
		);
	}

	/**
	 * Resolve an optional ID to a type.
	 *
	 * @param int $id Meeting type ID, or 0 for the default type.
	 * @return object|null Null when the ID does not exist.
	 */
	public static function resolve( $id = 0 ) {
		return (int) $id ? self::get( $id ) : self::get_default();
	}

	/**
	 * ID of the default type.
	 *
	 * @return int 0 if there are no types.
	 */
	public static function default_id() {
		$id   = (int) get_option( self::DEFAULT_OPTION, 0 );
		$rows = self::rows();
		if ( self::find( $rows, 'id', $id ) ) {
			return $id;
		}
		$ids = wp_list_pluck( $rows, 'id' );
		return $ids ? min( $ids ) : 0;
	}

	/**
	 * Create a meeting type.
	 *
	 * @param array $data Columns. Only name is required; the slug is generated when empty.
	 * @return int|WP_Error Meeting type ID.
	 */
	public static function create( array $data ) {
		global $wpdb;

		$row = self::sanitize( $data, null );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$row['created_at'] = current_time( 'mysql', true );

		if ( ! $wpdb->insert( self::table(), $row ) ) {
			return new WP_Error( 'kenvo_cb_db', __( 'Could not save the meeting type.', 'kenvo-calendar-booking' ) );
		}
		$id         = (int) $wpdb->insert_id;
		self::$rows = null;
		return $id;
	}

	/**
	 * Update a meeting type. Columns that are not passed keep their value.
	 *
	 * @param int   $id   Meeting type ID.
	 * @param array $data Columns to change.
	 * @return true|WP_Error
	 */
	public static function update( $id, array $data ) {
		global $wpdb;

		$id      = (int) $id;
		$current = self::find( self::rows(), 'id', $id );
		if ( ! $current ) {
			return self::not_found();
		}

		$row = self::sanitize( $data, $current );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		$is_default = self::default_id() === $id;
		if ( $is_default && isset( $row['status'] ) && 'active' !== $row['status'] ) {
			return new WP_Error( 'kenvo_cb_default_type', __( 'The default meeting type cannot be deactivated.', 'kenvo-calendar-booking' ) );
		}
		if ( ! $row ) {
			return true;
		}

		if ( false === $wpdb->update( self::table(), $row, array( 'id' => $id ) ) ) {
			return new WP_Error( 'kenvo_cb_db', __( 'Could not save the meeting type.', 'kenvo-calendar-booking' ) );
		}
		self::$rows = null;

		if ( $is_default ) {
			self::sync_to_settings( $row );
		}
		return true;
	}

	/**
	 * Delete a meeting type. Refused for the default type and for types with upcoming bookings.
	 *
	 * @param int $id Meeting type ID.
	 * @return true|WP_Error
	 */
	public static function delete( $id ) {
		global $wpdb;

		$id = (int) $id;
		if ( ! self::find( self::rows(), 'id', $id ) ) {
			return self::not_found();
		}
		if ( self::default_id() === $id ) {
			return new WP_Error( 'kenvo_cb_default_type', __( 'The default meeting type cannot be deleted.', 'kenvo-calendar-booking' ) );
		}
		if ( Kenvo_CB_Bookings::has_future_for_type( $id ) ) {
			return new WP_Error( 'kenvo_cb_type_in_use', __( 'This meeting type has upcoming bookings. Cancel them first, or deactivate the meeting type instead.', 'kenvo-calendar-booking' ) );
		}
		if ( ! $wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) ) ) {
			return new WP_Error( 'kenvo_cb_db', __( 'Could not delete the meeting type.', 'kenvo-calendar-booking' ) );
		}
		self::$rows = null;
		return true;
	}

	/**
	 * Fields that are safe to show to visitors.
	 *
	 * @param object $type Meeting type.
	 * @return array
	 */
	public static function public_data( $type ) {
		return array(
			'slug'        => (string) $type->slug,
			'name'        => (string) $type->name,
			'description' => (string) $type->description,
			'duration'    => (int) $type->duration,
			'color'       => (string) $type->color,
		);
	}

	/**
	 * Create the default type from the current settings if the table is empty.
	 *
	 * Runs on `plugins_loaded` during an upgrade, so it reads the raw option instead of
	 * Kenvo_CB_Settings::all(), whose defaults load translations.
	 *
	 * @return int Default type ID, or 0 on failure.
	 */
	public static function seed_default() {
		global $wpdb;

		self::$rows = null;
		if ( ! self::rows() ) {
			$settings = get_option( Kenvo_CB_Settings::OPTION, array() );
			$data     = array(
				'name' => did_action( 'init' ) ? __( 'Meeting', 'kenvo-calendar-booking' ) : 'Meeting',
				'slug' => 'default',
			);
			foreach ( self::SETTINGS_MAP as $key => $column ) {
				if ( isset( $settings[ $key ] ) ) {
					$data[ $column ] = $settings[ $key ];
				}
			}

			// If two requests upgrade at once, the unique slug lets only one insert succeed.
			$suppress = $wpdb->suppress_errors();
			self::create( $data );
			$wpdb->suppress_errors( $suppress );
			self::$rows = null;
		}

		$id = self::default_id();
		if ( $id ) {
			update_option( self::DEFAULT_OPTION, $id );
		}
		return $id;
	}

	/**
	 * Booking rules as stored on the default type, for the Settings screen.
	 *
	 * @return array Settings key => value.
	 */
	public static function default_rules() {
		$type  = self::find( self::rows(), 'id', self::default_id() );
		$rules = array();
		if ( $type ) {
			foreach ( self::SETTINGS_MAP as $key => $column ) {
				$rules[ $key ] = $type->$column;
			}
		}
		return $rules;
	}

	/**
	 * Save the "Booking rules" from Settings to the default type.
	 *
	 * @param mixed $value New option value.
	 * @return mixed Unchanged value.
	 */
	public static function sync_from_settings( $value ) {
		if ( self::$syncing || ! is_array( $value ) ) {
			return $value;
		}
		$data = array();
		foreach ( self::SETTINGS_MAP as $key => $column ) {
			if ( isset( $value[ $key ] ) ) {
				$data[ $column ] = $value[ $key ];
			}
		}
		$id = self::default_id();
		if ( $id && $data ) {
			self::$syncing = true;
			self::update( $id, $data );
			self::$syncing = false;
		}
		return $value;
	}

	/**
	 * Copy changed rules from the default type back to the settings.
	 *
	 * @param array $row Updated columns.
	 */
	private static function sync_to_settings( array $row ) {
		if ( self::$syncing ) {
			return;
		}
		$changes = array();
		foreach ( self::SETTINGS_MAP as $key => $column ) {
			if ( isset( $row[ $column ] ) ) {
				$changes[ $key ] = (int) $row[ $column ];
			}
		}
		if ( $changes ) {
			self::$syncing = true;
			update_option( Kenvo_CB_Settings::OPTION, array_merge( Kenvo_CB_Settings::all(), $changes ) );
			self::$syncing = false;
		}
	}

	/**
	 * Sanitize columns for saving.
	 *
	 * @param array       $data    Raw columns.
	 * @param object|null $current Stored type when updating, null when creating.
	 * @return array|WP_Error Only the columns to write.
	 */
	private static function sanitize( array $data, $current ) {
		$row = array();

		if ( isset( $data['name'] ) || ! $current ) {
			$row['name'] = isset( $data['name'] ) ? trim( mb_substr( sanitize_text_field( $data['name'] ), 0, 190 ) ) : '';
			if ( '' === $row['name'] ) {
				return new WP_Error( 'kenvo_cb_type_name', __( 'Please enter a name for the meeting type.', 'kenvo-calendar-booking' ) );
			}
		}

		$slug = isset( $data['slug'] ) ? sanitize_title( $data['slug'] ) : '';
		if ( '' !== $slug ) {
			$other = self::find( self::rows(), 'slug', $slug );
			if ( self::SLUG_ALL === $slug || strlen( $slug ) > 190 || ( $other && ( ! $current || $other->id !== $current->id ) ) ) {
				return new WP_Error( 'kenvo_cb_type_slug', __( 'That slug is not available. Please choose another.', 'kenvo-calendar-booking' ) );
			}
			$row['slug'] = $slug;
		} elseif ( ! $current ) {
			$row['slug'] = self::unique_slug( $row['name'] );
		}

		if ( isset( $data['description'] ) || ! $current ) {
			$row['description'] = isset( $data['description'] ) ? sanitize_textarea_field( $data['description'] ) : '';
		}

		foreach ( self::LIMITS as $column => $limit ) {
			if ( isset( $data[ $column ] ) && is_numeric( $data[ $column ] ) ) {
				$row[ $column ] = max( $limit[0], min( $limit[1], (int) $data[ $column ] ) );
			} elseif ( ! $current ) {
				$row[ $column ] = $limit[2];
			}
		}

		// Null is a real value here: it means "use the global hours".
		if ( array_key_exists( 'weekly_hours', $data ) ) {
			$row['weekly_hours'] = is_array( $data['weekly_hours'] ) ? wp_json_encode( Kenvo_CB_Settings::sanitize_weekly_hours( $data['weekly_hours'] ) ) : null;
		}

		if ( isset( $data['color'] ) || ! $current ) {
			$row['color'] = isset( $data['color'] ) ? (string) sanitize_hex_color( $data['color'] ) : '';
		}
		if ( isset( $data['status'] ) || ! $current ) {
			$row['status'] = isset( $data['status'] ) && 'inactive' === $data['status'] ? 'inactive' : 'active';
		}
		if ( isset( $data['sort_order'] ) || ! $current ) {
			$row['sort_order'] = isset( $data['sort_order'] ) ? (int) $data['sort_order'] : 0;
		}

		return $row;
	}

	/**
	 * Generate an unused slug from a name.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function unique_slug( $name ) {
		// Trim long slugs without leaving half of a %xx octet behind.
		$base = preg_replace( '/%[0-9a-f]?$/', '', substr( sanitize_title( $name ), 0, 180 ) );
		$base = '' !== $base ? $base : 'meeting';
		$slug = $base;
		$n    = 2;
		while ( self::SLUG_ALL === $slug || self::find( self::rows(), 'slug', $slug ) ) {
			$slug = $base . '-' . $n;
			++$n;
		}
		return $slug;
	}

	/**
	 * Stored types, unfiltered.
	 *
	 * @return object[]
	 */
	private static function rows() {
		global $wpdb;
		if ( null === self::$rows ) {
			self::$rows = array_map(
				array( __CLASS__, 'prepare' ),
				(array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY sort_order ASC, id ASC', self::table() ) )
			);
		}
		return self::$rows;
	}

	/**
	 * Cast a database row to proper types and fill in missing properties.
	 *
	 * @param object $row Row.
	 * @return object
	 */
	private static function prepare( $row ) {
		$type = (object) wp_parse_args(
			(array) $row,
			array(
				'id'           => 0,
				'name'         => '',
				'slug'         => '',
				'description'  => '',
				'weekly_hours' => null,
				'color'        => '',
				'status'       => 'active',
				'sort_order'   => 0,
				'created_at'   => '',
			)
		);
		foreach ( array( 'id', 'duration', 'buffer', 'min_notice', 'max_days', 'sort_order' ) as $column ) {
			$type->$column = (int) $type->$column;
		}
		$type->description  = (string) $type->description;
		$hours              = $type->weekly_hours ? json_decode( $type->weekly_hours, true ) : null;
		$type->weekly_hours = is_array( $hours ) ? Kenvo_CB_Settings::sanitize_weekly_hours( $hours ) : null;
		return $type;
	}

	/**
	 * Clone, so filters cannot change the cached rows.
	 *
	 * @param object $type Meeting type.
	 * @return object
	 */
	private static function copy( $type ) {
		return clone $type;
	}

	/**
	 * First type whose property matches.
	 *
	 * @param object[]   $types    Types.
	 * @param string     $property Property.
	 * @param int|string $value    Value.
	 * @return object|null
	 */
	private static function find( array $types, $property, $value ) {
		foreach ( $types as $type ) {
			if ( isset( $type->$property ) && $value === $type->$property ) {
				return $type;
			}
		}
		return null;
	}

	/**
	 * Standard "not found" error.
	 *
	 * @return WP_Error
	 */
	private static function not_found() {
		return new WP_Error( 'kenvo_cb_type_not_found', __( 'Meeting type not found.', 'kenvo-calendar-booking' ) );
	}
}
