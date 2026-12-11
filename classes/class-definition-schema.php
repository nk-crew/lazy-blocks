<?php
/**
 * JSON Schema for file-backed block definitions.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the public schema and validates block definitions against it.
 */
class LazyBlocks_Definition_Schema {
	const ID = 'https://www.lazyblocks.com/schemas/lazy-block/v1.json';

	/**
	 * Build the schema from the registered controls and block settings.
	 *
	 * @param array $html_files Source filenames for HTML blocks.
	 * @param array $php_files  Source filenames for PHP blocks.
	 * @return array
	 */
	public static function get( $html_files, $php_files ) {
		$supports = array();
		foreach ( lazyblocks()->blocks()->get_block_defaults() as $key => $default ) {
			if ( ! str_starts_with( $key, 'lazyblocks_supports_' ) ) {
				continue;
			}

			$name = substr( $key, strlen( 'lazyblocks_supports_' ) );
			$type = match ( $name ) {
				'align' => array( 'array', 'object', 'boolean', 'string' ),
				'color', 'typography', 'spacing', 'dimensions', 'border', 'background', 'filter', 'position', 'interactivity', 'layout' => array( 'object', 'boolean', 'string' ),
				default => array( 'boolean', 'string' ),
			};
			$supports[ $name ] = array(
				'title'   => self::title( $name ),
				'type'    => $type,
				'default' => in_array( $default, array( 'true', 'false' ), true ) ? 'true' === $default : $default,
			);
			if ( 'align' === $name ) {
				$supports[ $name ]['description'] = 'Allowed alignments. Legacy exports may use an object keyed by alignment index.';
			}
		}

		return array(
			'$schema'     => 'https://json-schema.org/draft/2020-12/schema',
			'$id'         => self::ID,
			'title'       => 'Lazy Blocks block definition',
			'description' => sprintf(
				'A version 1 lazy-block.json file. Put the frontend template (%1$s or %2$s) beside this file. Optional files are the editor template (%3$s or %4$s) and, loaded only with Lazy Blocks Pro, block and editor stylesheets (%5$s and %6$s) and the view script (%7$s).',
				$html_files['code_frontend_html'],
				$php_files['code_frontend_html'],
				$html_files['code_editor_html'],
				$php_files['code_editor_html'],
				$html_files['style_block'],
				$html_files['style_editor'],
				$html_files['script_view']
			),
			'type'        => 'object',
			'required'    => array( 'version', 'slug', 'title' ),
			'properties'  => array(
				'$schema'              => array(
					'title'       => 'JSON Schema URL',
					'description' => 'Optional reference for editors. Lazy Blocks ignores this property.',
				),
				'version'              => array(
					'title' => 'Format version',
					'type'  => 'integer',
					'enum'  => array( LazyBlocks_File_Blocks::VERSION ),
				),
				'slug'                 => array(
					'title'       => 'Block name',
					'description' => 'Full WordPress block name, including its namespace.',
					'type'        => 'string',
					'pattern'     => '^[a-z][a-z0-9-]*/[a-z][a-z0-9-]*$',
				),
				'title'                => array(
					'title' => 'Block title',
					'type'  => 'string',
				),
				'icon'                 => array(
					'title'       => 'Block icon',
					'description' => 'An icon identifier or SVG markup.',
					'type'        => 'string',
				),
				'description'          => array(
					'title' => 'Block description',
					'type'  => 'string',
				),
				'category'             => array(
					'title' => 'Inserter category',
					'type'  => 'string',
				),
				'keywords'             => array(
					'title'       => 'Search keywords',
					'description' => 'Comma-separated words for finding the block in the inserter.',
					'type'        => 'string',
				),
				'controls'             => array(
					'title'                => 'Controls',
					'description'          => 'Control definitions keyed by stable control ID.',
					'type'                 => array( 'object', 'array' ),
					'maxItems'             => 0,
					'additionalProperties' => self::control_schema(),
				),
				'supports'             => array(
					'title'       => 'Block supports',
					'description' => 'WordPress block editor features enabled for this block.',
					'type'        => array( 'object', 'array' ),
					'maxItems'    => 0,
					'properties'  => (object) $supports,
				),
				'styles'               => array(
					'title' => 'Style variations',
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'name'      => array(
								'title'       => 'Style name',
								'description' => 'Suffix of the is-style-* CSS class.',
								'type'        => 'string',
							),
							'label'     => array(
								'title' => 'Style label',
								'type'  => 'string',
							),
							'isDefault' => array(
								'title' => 'Default style',
								'type'  => 'boolean',
							),
						),
					),
				),
				'condition_post_types' => array(
					'title'       => 'Allowed post types',
					'description' => 'Post type names where users can insert the block. An empty list or string allows every post type.',
					'type'        => array( 'array', 'string' ),
					'maxLength'   => 0,
					'items'       => array( 'type' => 'string' ),
				),
				'code'                 => array(
					'title'      => 'Rendering settings',
					'type'       => array( 'object', 'array' ),
					'maxItems'   => 0,
					'properties' => array(
						'output_method' => array(
							'title'       => 'Template format',
							'description' => 'Selects the file extension for both templates.',
							'type'        => 'string',
							'enum'        => array( 'html', 'php' ),
							'default'     => 'html',
						),
						'single_output' => array(
							'title'       => 'Use the frontend template in the editor',
							'description' => 'Use a boolean in new definitions. Older manifests can use true, false, 1 or 0 as strings, or 1 or 0 as integers.',
							'type'        => array( 'boolean', 'string', 'integer' ),
							'pattern'     => '^(?:[Tt][Rr][Uu][Ee]|[Ff][Aa][Ll][Ss][Ee]|[01])$',
							'minimum'     => 0,
							'maximum'     => 1,
						),
						'show_preview'  => array(
							'title' => 'Editor preview visibility',
							'type'  => 'string',
						),
					),
				),
			),
		);
	}

	/**
	 * Read control defaults without constructing a control or registering hooks.
	 *
	 * @return array
	 */
	public static function control_defaults() {
		return class_exists( LazyBlocks_Control::class ) ? get_class_vars( LazyBlocks_Control::class )['default_attributes'] : array();
	}

	/**
	 * Build common control properties and the conditions for registered types.
	 *
	 * @return array
	 */
	private static function control_schema() {
		$defaults = self::control_defaults();
		$schema   = array(
			'type'       => 'object',
			'required'   => array( 'type', 'name' ),
			'properties' => (object) self::control_properties( $defaults ),
		);

		foreach ( lazyblocks()->controls()->get_controls() as $type => $control ) {
			$settings    = array_diff_key( $control['attributes'] ?? array(), $defaults );
			$type_schema = array(
				'type'       => 'object',
				'properties' => self::control_properties( $settings ),
			);
			/**
			 * Filters the JSON Schema fragment for a registered control type.
			 *
			 * @param array  $type_schema Object schema with control-specific properties and optional required fields.
			 * @param string $type Control type.
			 * @param array  $control Registered control data.
			 */
			$type_schema = apply_filters( 'lzb/definition_schema/control', $type_schema, $type, $control );
			if ( (array) ( $type_schema['properties'] ?? array() ) || ! empty( $type_schema['required'] ) ) {
				$type_schema['properties'] = (object) ( $type_schema['properties'] ?? array() );
				$schema['allOf'][]         = array(
					'if'   => array(
						'type'       => 'object',
						'required'   => array( 'type' ),
						'properties' => array( 'type' => array( 'const' => $type ) ),
					),
					'then' => $type_schema,
				);
			}
		}

		return $schema;
	}

	/**
	 * Derive property types from the control settings declared in PHP.
	 *
	 * @param array $settings Control settings and their defaults.
	 * @return array
	 */
	private static function control_properties( $settings ) {
		$properties = array();
		foreach ( $settings as $key => $default ) {
			$property = array( 'title' => self::title( $key ) );
			if ( 'default' !== $key ) {
				$property['type'] = match ( true ) {
					in_array( $default, array( 'false', 'true' ), true ) => array( 'string', 'boolean' ),
					in_array( $key, array( 'width', 'min', 'max', 'step', 'characters_limit', 'preview_rows', 'preview_columns', 'rows_min', 'rows_max' ), true ) => array( 'string', 'number' ),
					is_bool( $default ) => 'boolean',
					is_int( $default ), is_float( $default ) => 'number',
					is_array( $default ) => array_is_list( $default ) ? 'array' : 'object',
					is_string( $default ) => 'string',
					default => null,
				};
				if ( null === $property['type'] ) {
					unset( $property['type'] );
				}
			}
			if ( ! in_array( $key, array( 'type', 'name' ), true ) ) {
				$property['default'] = $default;
			}
			$properties[ $key ] = $property;
		}

		return $properties;
	}

	/**
	 * Make a settings label from its key.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	private static function title( $key ) {
		return ucfirst( str_replace( '_', ' ', $key ) );
	}

	/**
	 * Validate one value and report the first invalid field as a dotted path.
	 *
	 * @param mixed  $value  Value to validate.
	 * @param array  $schema JSON Schema for the value.
	 * @param string $path   Dotted path to the value.
	 * @return true|WP_Error
	 */
	public static function validate( $value, $schema, $path = '' ) {
		$label = '' === $path ? LazyBlocks_File_Blocks::MANIFEST : $path;
		$type  = match ( true ) {
			is_string( $value ) => 'string',
			is_bool( $value ) => 'boolean',
			is_int( $value ), is_float( $value ) && floor( $value ) === $value => 'integer',
			is_float( $value ) => 'number',
			is_object( $value ), is_array( $value ) && ! array_is_list( $value ) => 'object',
			is_array( $value ) => 'array',
			default => 'null',
		};
		$types = (array) ( $schema['type'] ?? array() );
		if ( 'integer' === $type && ! in_array( 'integer', $types, true ) && in_array( 'number', $types, true ) ) {
			$type = 'number';
		}
		if ( $types && ! in_array( $type, $types, true ) ) {
			return new WP_Error(
				'lazy_blocks_invalid_definition_type',
				sprintf(
					/* translators: 1: field path, 2: allowed field types. */
					__( '%1$s must be of type %2$s.', 'lazy-blocks' ),
					$label,
					implode( ', ', $types )
				)
			);
		}
		if ( ! $types ) {
			return true;
		}

		$fields = (array) ( $schema['properties'] ?? array() );
		$prefix = '' === $path ? '' : $path . '.';
		if ( 'object' === $type ) {
			$value = (array) $value;
			foreach ( $schema['required'] ?? array() as $key ) {
				if ( ! array_key_exists( $key, $value ) ) {
					/* translators: %s: field path. */
					return new WP_Error( 'lazy_blocks_missing_definition_field', sprintf( __( '%s is required.', 'lazy-blocks' ), $prefix . $key ) );
				}
			}
		}

		$constraints = array_diff_key( $schema, array_flip( array( 'properties', 'additionalProperties', 'items', 'required', 'allOf' ) ) );
		$valid       = rest_validate_value_from_schema( $value, array( 'type' => $type ) + $constraints, $label );
		if ( is_wp_error( $valid ) || ! in_array( $type, array( 'object', 'array' ), true ) ) {
			return $valid;
		}

		foreach ( $value as $key => $item ) {
			$field = 'object' === $type ? ( $fields[ $key ] ?? $schema['additionalProperties'] ?? true ) : ( $schema['items'] ?? true );
			if ( false === $field ) {
				/* translators: %s: field path. */
				return new WP_Error( 'lazy_blocks_unexpected_definition_field', sprintf( __( '%s is not allowed.', 'lazy-blocks' ), $prefix . $key ) );
			}
			if ( is_array( $field ) ) {
				$valid = self::validate( $item, $field, $prefix . $key );
				if ( is_wp_error( $valid ) ) {
					return $valid;
				}
			}
		}

		foreach ( $schema['allOf'] ?? array() as $condition ) {
			if ( ( $value['type'] ?? null ) === $condition['if']['properties']['type']['const'] ) {
				return self::validate( (object) $value, $condition['then'], $path );
			}
		}

		return true;
	}
}
