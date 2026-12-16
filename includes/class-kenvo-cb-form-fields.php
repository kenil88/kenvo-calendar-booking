<?php
/**
 * Booking form fields: definition, validation and display.
 *
 * @package KenvoCalendarBooking
 */

defined( 'ABSPATH' ) || exit;

/**
 * The booking form is described as an array in PHP. The widget renders it and the
 * REST API validates submissions against it.
 */
class Kenvo_CB_Form_Fields {

	const TYPES = array( 'text', 'email', 'tel', 'textarea', 'select', 'checkbox' );

	/**
	 * Fields with their own column and REST parameter. Others go in booking_meta.
	 */
	const CORE = array( 'name', 'email', 'phone', 'notes' );

	/**
	 * Fields for a meeting type, normalized.
	 *
	 * @param object $meeting_type Meeting type.
	 * @return array[] Keyed by field name.
	 */
	public static function get( $meeting_type ) {
		$core = array(
			'name'  => array(
				'name'         => 'name',
				'type'         => 'text',
				'label'        => __( 'Name', 'kenvo-calendar-booking' ),
				'required'     => true,
				'autocomplete' => 'name',
				'maxlength'    => 190,
			),
			'email' => array(
				'name'         => 'email',
				'type'         => 'email',
				'label'        => __( 'Email', 'kenvo-calendar-booking' ),
				'required'     => true,
				'autocomplete' => 'email',
				'maxlength'    => 190,
			),
			'phone' => array(
				'name'         => 'phone',
				'type'         => 'tel',
				'label'        => __( 'Phone (optional)', 'kenvo-calendar-booking' ),
				'required'     => false,
				'autocomplete' => 'tel',
				'maxlength'    => 50,
			),
			'notes' => array(
				'name'      => 'notes',
				'type'      => 'textarea',
				'label'     => __( 'Anything we should know? (optional)', 'kenvo-calendar-booking' ),
				'required'  => false,
				'maxlength' => 2000,
			),
		);

		/**
		 * Filter the booking form fields.
		 *
		 * Each field is an array with: name (lowercase letters, numbers, - and _),
		 * type (text, email, tel, textarea, select or checkbox), label, required,
		 * and optionally placeholder, autocomplete, maxlength and, for selects,
		 * options as value => label pairs. Name and email are always kept and required.
		 * Values of added fields are stored in the booking_meta column.
		 *
		 * @since 1.1.0
		 *
		 * @param array[] $fields       Fields in display order, keyed by name.
		 * @param object  $meeting_type Meeting type; see Kenvo_CB_Meeting_Types.
		 */
		$filtered = apply_filters( 'kenvo_cb_form_fields', $core, $meeting_type );

		$fields = array();
		foreach ( is_array( $filtered ) ? $filtered : $core as $key => $field ) {
			$field = self::normalize( $key, $field );
			if ( $field && ! isset( $fields[ $field['name'] ] ) ) {
				$fields[ $field['name'] ] = $field;
			}
		}

		// A booking cannot be made without these two.
		foreach ( array( 'email', 'name' ) as $name ) {
			if ( ! isset( $fields[ $name ] ) ) {
				$fields = array( $name => self::normalize( $name, $core[ $name ] ) ) + $fields;
			}
			$fields[ $name ]['type']     = $core[ $name ]['type'];
			$fields[ $name ]['required'] = true;
		}
		return $fields;
	}

	/**
	 * Validate and sanitize a submission.
	 *
	 * @param array[]         $fields  Fields from get().
	 * @param WP_REST_Request $request Request: core fields as parameters, the rest in "fields".
	 * @return array|WP_Error { core: array, meta: array }. Undeclared fields are ignored.
	 */
	public static function collect( array $fields, WP_REST_Request $request ) {
		$extra  = is_array( $request['fields'] ) ? $request['fields'] : array();
		$result = array(
			'core' => array_fill_keys( self::CORE, '' ),
			'meta' => array(),
		);

		foreach ( $fields as $name => $field ) {
			$is_core = in_array( $name, self::CORE, true );
			if ( $is_core ) {
				$raw = $request[ $name ];
			} else {
				$raw = isset( $extra[ $name ] ) ? $extra[ $name ] : '';
			}

			$value = self::sanitize_value( $field, $raw );
			if ( null === $value || ( $field['required'] && ( '' === $value || 0 === $value ) ) ) {
				return new WP_Error(
					'kenvo_cb_invalid_field',
					/* translators: %s: form field label */
					sprintf( __( 'Please check this field: %s', 'kenvo-calendar-booking' ), $field['label'] ),
					array(
						'status' => 400,
						'field'  => $name,
					)
				);
			}
			$result[ $is_core ? 'core' : 'meta' ][ $name ] = $value;
		}

		// Core columns are text, even if a filter turned one into a checkbox.
		$result['core'] = array_map( 'strval', $result['core'] );
		return $result;
	}

	/**
	 * Extra field values of a booking, ready to display.
	 *
	 * @param object $booking Booking row.
	 * @return array[] Each { label, value } as plain text, not escaped.
	 */
	public static function describe( $booking ) {
		$meta = Kenvo_CB_Bookings::get_meta( $booking );
		if ( ! $meta ) {
			return array();
		}
		$type   = Kenvo_CB_Meeting_Types::get( $booking->meeting_type_id );
		$fields = self::get( $type ? $type : Kenvo_CB_Meeting_Types::get_default() );
		$lines  = array();
		foreach ( $meta as $name => $value ) {
			$value = is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
			$label = (string) $name;

			// The field may be gone if the add-on that defined it is inactive.
			if ( isset( $fields[ $name ] ) ) {
				$label = $fields[ $name ]['label'];
				if ( 'checkbox' === $fields[ $name ]['type'] ) {
					$value = $value ? __( 'Yes', 'kenvo-calendar-booking' ) : __( 'No', 'kenvo-calendar-booking' );
				}
				foreach ( $fields[ $name ]['options'] as $option ) {
					if ( $value === $option['value'] ) {
						$value = $option['label'];
						break;
					}
				}
			}
			$lines[] = array(
				'label' => $label,
				'value' => $value,
			);
		}
		return $lines;
	}

	/**
	 * Sanitize one value by field type.
	 *
	 * @param array $field Normalized field.
	 * @param mixed $raw   Submitted value.
	 * @return string|int|null Null when the value is not valid.
	 */
	private static function sanitize_value( array $field, $raw ) {
		if ( 'checkbox' === $field['type'] ) {
			return rest_sanitize_boolean( is_scalar( $raw ) ? $raw : false ) ? 1 : 0;
		}

		$raw = is_scalar( $raw ) ? (string) $raw : '';
		switch ( $field['type'] ) {
			case 'email':
				$value = sanitize_email( $raw );
				return '' === trim( $raw ) || is_email( $value ) ? $value : null;
			case 'select':
				$value = sanitize_text_field( $raw );
				return '' === $value || in_array( $value, wp_list_pluck( $field['options'], 'value' ), true ) ? $value : null;
			case 'textarea':
				$value = sanitize_textarea_field( $raw );
				break;
			default: // Text and tel.
				$value = sanitize_text_field( $raw );
		}
		return trim( mb_substr( $value, 0, $field['maxlength'] ) );
	}

	/**
	 * Bring a field definition into its full, safe form.
	 *
	 * @param int|string $key   Array key, used as the name if none is set.
	 * @param mixed      $field Field definition.
	 * @return array|null Null if unusable.
	 */
	private static function normalize( $key, $field ) {
		if ( ! is_array( $field ) ) {
			return null;
		}
		$name = sanitize_key( isset( $field['name'] ) ? $field['name'] : ( is_string( $key ) ? $key : '' ) );
		if ( '' === $name ) {
			return null;
		}
		$type  = isset( $field['type'] ) && in_array( $field['type'], self::TYPES, true ) ? $field['type'] : 'text';
		$label = isset( $field['label'] ) ? sanitize_text_field( $field['label'] ) : '';
		$max   = isset( $field['maxlength'] ) ? absint( $field['maxlength'] ) : 0;

		return array(
			'name'         => $name,
			'type'         => $type,
			'label'        => '' !== $label ? $label : $name,
			'required'     => ! empty( $field['required'] ),
			'placeholder'  => isset( $field['placeholder'] ) ? sanitize_text_field( $field['placeholder'] ) : '',
			'autocomplete' => isset( $field['autocomplete'] ) ? sanitize_text_field( $field['autocomplete'] ) : '',
			'maxlength'    => $max ? $max : ( 'textarea' === $type ? 2000 : 190 ),
			'options'      => 'select' === $type && isset( $field['options'] ) ? self::normalize_options( (array) $field['options'] ) : array(),
		);
	}

	/**
	 * Accept options as value => label, as a plain list, or as { value, label } arrays.
	 *
	 * @param array $options Raw options.
	 * @return array[] Each { value, label }.
	 */
	private static function normalize_options( array $options ) {
		$is_list = array_keys( $options ) === array_keys( array_values( $options ) );
		$clean   = array();
		foreach ( $options as $key => $option ) {
			if ( is_array( $option ) ) {
				$value = isset( $option['value'] ) ? $option['value'] : '';
				$label = isset( $option['label'] ) ? $option['label'] : $value;
			} else {
				$value = $is_list ? $option : $key;
				$label = $option;
			}
			$clean[] = array(
				'value' => sanitize_text_field( (string) $value ),
				'label' => sanitize_text_field( (string) $label ),
			);
		}
		return $clean;
	}
}
