<?php
/**
 * Control value types for field groups.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Defines which controls can store typed post metadata.
 */
class LazyBlocks_Field_Group_Controls {
	const COMPACT = array( 'text', 'number', 'toggle', 'email', 'checkbox' );
	const TEXT    = array( 'text', 'email', 'textarea', 'rich_text', 'classic_editor', 'code_editor', 'color', 'date_time', 'url', 'radio' );
	const MEDIA   = array( 'image', 'file', 'gallery' );

	/**
	 * Find a field's REST schema.
	 *
	 * @param array $field Control settings.
	 * @return array|null
	 */
	public static function schema( $field ) {
		$string = array( 'type' => 'string' );
		$schema = null;

		if ( in_array( $field['type'], self::TEXT, true ) ) {
			$schema = $string;
		} elseif ( in_array( $field['type'], array( 'select', 'checkbox' ), true ) ) {
			$schema = 'true' === ( $field['multiple'] ?? '' )
				? array(
					'type'  => 'array',
					'items' => $string,
				)
				: array( 'type' => 'checkbox' === $field['type'] ? 'boolean' : 'string' );
		} elseif ( 'toggle' === $field['type'] ) {
			$schema = array( 'type' => 'boolean' );
		} elseif ( in_array( $field['type'], array( 'number', 'range' ), true ) ) {
			$schema = array( 'type' => 'number' );
		} elseif ( in_array( $field['type'], self::MEDIA, true ) ) {
			$properties           = array_fill_keys( array( 'alt', 'title', 'caption', 'description', 'link', 'url', 'filename', 'mime', 'type', 'subtype', 'icon' ), $string );
			$properties['id']     = array( 'type' => 'integer' );
			$properties['width']  = array( 'type' => 'integer' );
			$properties['height'] = array( 'type' => 'integer' );
			$properties['sizes']  = array(
				'type'                 => 'object',
				'additionalProperties' => array(
					'type'                 => 'object',
					'properties'           => array(
						'url'         => $string,
						'width'       => array( 'type' => 'integer' ),
						'height'      => array( 'type' => 'integer' ),
						'orientation' => $string,
					),
					'additionalProperties' => false,
				),
			);
			$media                = array(
				'type'                 => 'object',
				'properties'           => $properties,
				'additionalProperties' => false,
			);
			$schema               = 'gallery' === $field['type']
				? array(
					'type'  => 'array',
					'items' => $media,
				)
				: $media;
		}

		return apply_filters( 'lzb/field_groups/control_schema', $schema, $field );
	}

	/**
	 * Get available control types and their placements.
	 *
	 * @param bool $include_read_only Include saved types hidden from the picker while read-only.
	 * @return array
	 */
	public static function catalog( $include_read_only = false ) {
		$catalog = array();
		foreach ( lazyblocks()->controls()->get_controls() as $type => $control ) {
			$restrictions = $control['restrictions'];
			$schema       = self::schema( array( 'type' => $type ) );
			$hidden       = $restrictions['hidden_from_select'] && ( ! $include_read_only || empty( $restrictions['read_only_settings'] ) );
			if ( ! $schema || ! $restrictions['save_in_meta_settings'] || $hidden ) {
				continue;
			}

			$catalog[ $type ] = array_values(
				array_filter(
					array_keys( LazyBlocks_Field_Groups::placements() ),
					static fn( $placement ) => 'summary' !== $placement || in_array( $type, self::COMPACT, true )
				)
			);
		}
		return $catalog;
	}

	/**
	 * Clean a value according to its schema, including nested media data.
	 *
	 * @param mixed $value  Incoming value.
	 * @param array $schema Field schema.
	 * @param array $field  Control settings.
	 * @return mixed
	 */
	public static function sanitize( $value, $schema, $field ) {
		if ( 'array' === $schema['type'] ) {
			return array_map( static fn( $item ) => self::sanitize( $item, $schema['items'], $field ), array_values( (array) $value ) );
		}
		if ( 'object' === $schema['type'] ) {
			$result = array();
			foreach ( (array) $value as $key => $item ) {
				$property = $schema['properties'][ $key ] ?? $schema['additionalProperties'] ?? false;
				if ( is_array( $property ) ) {
					$result[ $key ] = in_array( $key, array( 'url', 'link', 'icon' ), true ) && is_string( $item )
						? esc_url_raw( $item, array( 'http', 'https' ) )
						: self::sanitize( $item, $property, $field );
				}
			}
			return $result;
		}
		if ( 'string' !== $schema['type'] ) {
			return rest_sanitize_value_from_schema( $value, $schema );
		}

		$value = is_scalar( $value ) ? (string) $value : '';
		return match ( $field['type'] ) {
			'url' => esc_url_raw( $value ),
			'email' => sanitize_email( $value ),
			'textarea' => sanitize_textarea_field( $value ),
			'code_editor' => str_replace( chr( 0 ), '', wp_check_invalid_utf8( $value ) ),
			'rich_text', 'classic_editor' => wp_kses_post( $value ),
			default => sanitize_text_field( $value ),
		};
	}

	/**
	 * Convert a control's default to its storage type.
	 *
	 * @param array $field  Control settings.
	 * @param array $schema Field schema.
	 * @return mixed
	 */
	public static function default_value( $field, $schema ) {
		$value = $field['default'] ?? '';
		if ( 'array' === $schema['type'] && is_string( $value ) ) {
			$value = '' === $value ? array() : explode( ',', $value );
		}
		if ( 'boolean' === $schema['type'] ) {
			$value = is_bool( $value ) ? $value : 'true' === ( $field['checked'] ?? '' );
		}
		if ( '' === $value && 'string' !== $schema['type'] ) {
			return null;
		}
		return self::sanitize( $value, $schema, $field );
	}

	/**
	 * Validate the meta schema and the control's configured limits.
	 *
	 * @param mixed  $value  Incoming value.
	 * @param array  $schema Field value schema.
	 * @param array  $field  Control settings.
	 * @param string $param  Parameter name for validation errors.
	 * @return true|WP_Error
	 */
	public static function validate_value( $value, $schema, $field, $param ) {
		$valid = rest_validate_value_from_schema( $value, $schema, $param );
		if ( is_wp_error( $valid ) ) {
			$valid->add_data( array( 'status' => 400 ) );
			return $valid;
		}
		if ( ! self::in_bounds( $value, $field ) ) {
			return new WP_Error( 'lzb_field_group_value', __( 'A custom field value is outside its allowed range.', 'lazy-blocks' ), array( 'status' => 400 ) );
		}
		// sanitize_email() turns such a value into an empty one, and the save would delete what the author typed.
		if ( 'email' === $field['type'] && is_string( $value ) && '' !== trim( $value ) && ! is_email( trim( $value ) ) ) {
			return new WP_Error(
				'lzb_field_group_value',
				sprintf(
					/* translators: %s: field label. */
					__( 'Please enter a valid email address in the field “%s”.', 'lazy-blocks' ),
					self::plain_label( $field )
				),
				array( 'status' => 400 )
			);
		}
		return true;
	}

	/**
	 * Field label for messages, or the field name when the label is empty.
	 *
	 * @param array $field Control settings.
	 * @return string
	 */
	public static function plain_label( $field ) {
		$label = $field['label'] ?? '';
		return html_entity_decode( wp_strip_all_tags( '' !== $label ? $label : $field['name'] ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Check configured numeric bounds without changing the registered storage type.
	 *
	 * @param mixed $value Incoming value.
	 * @param array $field Control settings.
	 * @return bool
	 */
	public static function in_bounds( $value, $field ) {
		if ( ! in_array( $field['type'], array( 'number', 'range' ), true ) || ! is_numeric( $value ) ) {
			return true;
		}
		return ( ! is_numeric( $field['min'] ?? null ) || (float) $value >= (float) $field['min'] ) &&
			( ! is_numeric( $field['max'] ?? null ) || (float) $value <= (float) $field['max'] );
	}

	/**
	 * Whether a value fulfills a required field. Blocks have the same rule in
	 * assets/utils/check-control-validity.
	 *
	 * @param mixed $value Value.
	 * @param array $field Control settings.
	 * @return bool
	 */
	public static function has_value( $value, $field ) {
		if ( is_string( $value ) ) {
			$text = match ( $field['type'] ) {
				'code_editor' => $value,
				// A tag with attributes, such as an image, is content.
				'rich_text', 'classic_editor' => preg_replace( '~</?[a-z][a-z\d]*\s*/?>~i', '', $value ),
				default => wp_strip_all_tags( $value ),
			};
			return '' !== trim( $text );
		}
		if ( in_array( $field['type'], array( 'image', 'file', 'link' ), true ) ) {
			return ! empty( $value['url'] ) || ! empty( $value['id'] );
		}
		return null !== $value && false !== $value && array() !== ( is_object( $value ) ? (array) $value : $value );
	}
}
