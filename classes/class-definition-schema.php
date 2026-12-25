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
	 * Types of a support that is either on or off, or holds a set of options.
	 */
	const PANEL = array( 'type' => array( 'object', 'boolean', 'string' ) );

	/**
	 * Every setting of a block. The order is the order of `lzb/block_data` and of JSON exports.
	 *
	 * The first word of a key names a section when it is `code`, `style`, `script` or `supports`:
	 * `code_show_preview` is `show_preview` in `code`, both in the block data and in lazy-block.json.
	 *
	 * - `default`: value of a new block. 'true' and 'false' mark a setting that is on or off.
	 * - `data`: place in `supports` of the block data, when it differs from the key.
	 * - `schema`: JSON Schema of the setting in lazy-block.json. A `code` setting without it is not kept there.
	 */
	const SETTINGS = array(
		'controls'                     => array( 'default' => array() ),
		'slug'                         => array( 'default' => '' ),
		'icon'                         => array( 'default' => '' ),
		'description'                  => array( 'default' => '' ),
		'keywords'                     => array( 'default' => '' ),
		'category'                     => array( 'default' => 'text' ),
		'supports_classname'           => array(
			'default' => 'true',
			'data'    => array( 'customClassName' ),
		),
		'supports_anchor'              => array( 'default' => 'false' ),
		'supports_html'                => array( 'default' => 'false' ),
		'supports_multiple'            => array( 'default' => 'true' ),
		'supports_inserter'            => array( 'default' => 'true' ),
		'supports_reusable'            => array( 'default' => 'true' ),
		'supports_color'               => array(
			'default' => 'false',
			'schema'  => self::PANEL,
		),
		'supports_layout'              => array(
			'default' => 'false',
			'schema'  => self::PANEL,
		),
		'supports_shadow'              => array( 'default' => 'false' ),
		'supports_spacing'             => array(
			'default' => 'false',
			'schema'  => self::PANEL,
		),
		'supports_dimensions'          => array(
			'default' => 'false',
			'schema'  => self::PANEL,
		),
		'supports_border'              => array(
			'default' => 'false',
			'schema'  => self::PANEL,
		),
		'supports_background'          => array(
			'default' => 'false',
			'schema'  => self::PANEL,
		),
		'supports_filter'              => array(
			'default' => 'false',
			'schema'  => self::PANEL,
		),
		'supports_position'            => array(
			'default' => 'false',
			'schema'  => self::PANEL,
		),
		'supports_interactivity'       => array(
			'default' => 'false',
			'schema'  => self::PANEL,
		),
		'supports_typography'          => array(
			'default' => 'false',
			'schema'  => self::PANEL,
		),
		'supports_lock'                => array( 'default' => 'true' ),
		'supports_align'               => array(
			'default' => array( 'wide', 'full' ),
			'schema'  => array(
				'type'        => array( 'array', 'object', 'boolean', 'string' ),
				'description' => 'Allowed alignments. Legacy exports may use an object keyed by alignment index.',
			),
		),
		'supports_ghostkit_effects'    => array(
			'default' => 'false',
			'data'    => array( 'ghostkit', 'effects' ),
		),
		'supports_ghostkit_position'   => array(
			'default' => 'false',
			'data'    => array( 'ghostkit', 'position' ),
		),
		'supports_ghostkit_spacings'   => array(
			'default' => 'false',
			'data'    => array( 'ghostkit', 'spacings' ),
		),
		'supports_ghostkit_frame'      => array(
			'default' => 'false',
			'data'    => array( 'ghostkit', 'frame' ),
		),
		'supports_ghostkit_transform'  => array(
			'default' => 'false',
			'data'    => array( 'ghostkit', 'transform' ),
		),
		'supports_ghostkit_custom_css' => array(
			'default' => 'false',
			'data'    => array( 'ghostkit', 'customCSS' ),
		),
		'supports_ghostkit_display'    => array(
			'default' => 'false',
			'data'    => array( 'ghostkit', 'display' ),
		),
		'supports_ghostkit_attributes' => array(
			'default' => 'false',
			'data'    => array( 'ghostkit', 'attributes' ),
		),
		'code_output_method'           => array(
			'default' => 'html',
			'schema'  => array(
				'title'       => 'Template format',
				'description' => 'Selects the file extension for both templates.',
				'type'        => 'string',
				'enum'        => array( 'html', 'php' ),
				'default'     => 'html',
			),
		),
		'code_editor_html'             => array( 'default' => '' ),
		'code_editor_callback'         => array( 'default' => '' ),
		'code_frontend_html'           => array( 'default' => '' ),
		'code_frontend_callback'       => array( 'default' => '' ),
		'code_show_preview'            => array(
			'default' => 'always',
			'schema'  => array(
				'title' => 'Editor preview visibility',
				'type'  => 'string',
			),
		),
		'code_single_output'           => array(
			'default' => 'false',
			'schema'  => array(
				'title'       => 'Use the frontend template in the editor',
				'description' => 'Use a boolean in new definitions. Older manifests can use true, false, 1 or 0 as strings, or 1 or 0 as integers.',
				'type'        => array( 'boolean', 'string', 'integer' ),
				'pattern'     => '^(?:[Tt][Rr][Uu][Ee]|[Ff][Aa][Ll][Ss][Ee]|[01])$',
				'minimum'     => 0,
				'maximum'     => 1,
			),
		),
		'style_block'                  => array( 'default' => '' ),
		'style_editor'                 => array( 'default' => '' ),
		'script_view'                  => array( 'default' => '' ),
		'styles'                       => array( 'default' => array() ),
		'condition_post_types'         => array( 'default' => '' ),
	);

	/**
	 * Default values of the settings, by meta key.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array();
		foreach ( self::SETTINGS as $key => $setting ) {
			$defaults[ 'lazyblocks_' . $key ] = $setting['default'];
		}

		return $defaults;
	}

	/**
	 * Settings that a block folder keeps in files of their own.
	 *
	 * @param string $method Output method.
	 * @return array Filenames keyed by setting.
	 */
	public static function source_files( $method ) {
		return array(
			'code_frontend_html' => 'block.' . $method,
			'code_editor_html'   => 'editor.' . $method,
			'style_block'        => 'block.css',
			'style_editor'       => 'editor.css',
			'script_view'        => 'view.js',
		);
	}

	/**
	 * Find a setting in lazy-block.json. Extensions add settings through `lzb/block_defaults`, so the
	 * key can be missing in SETTINGS.
	 *
	 * @param string $key Setting key.
	 * @return array|null Section and name, only the name, or null when the file does not hold the setting.
	 */
	public static function manifest_path( $key ) {
		if ( str_starts_with( $key, 'supports_' ) ) {
			return array( 'supports', substr( $key, strlen( 'supports_' ) ) );
		}
		if ( str_starts_with( $key, 'code_' ) ) {
			return isset( self::SETTINGS[ $key ]['schema'] ) ? array( 'code', substr( $key, strlen( 'code_' ) ) ) : null;
		}

		return isset( self::source_files( 'html' )[ $key ] ) ? null : array( $key );
	}

	/**
	 * Build the sections of the block data.
	 *
	 * @param callable $get_value Returns a setting by its meta key.
	 * @return array
	 */
	public static function block_data_sections( $get_value ) {
		$sections = array();
		foreach ( self::SETTINGS as $key => $setting ) {
			list( $section, $name ) = explode( '_', $key, 2 ) + array( '', '' );
			if ( ! in_array( $section, array( 'code', 'style', 'script', 'supports' ), true ) ) {
				continue;
			}

			_wp_array_set( $sections, array( $section, ...( $setting['data'] ?? array( $name ) ) ), $get_value( 'lazyblocks_' . $key ) );
		}

		return $sections;
	}

	/**
	 * Give the supports of exported block data the names of the settings.
	 *
	 * @param array $supports Supports in the block data.
	 * @return array
	 */
	public static function supports_from_block_data( $supports ) {
		$names = array();
		foreach ( self::SETTINGS as $key => $setting ) {
			if ( isset( $setting['data'] ) ) {
				$names[ implode( '_', $setting['data'] ) ] = substr( $key, strlen( 'supports_' ) );
			}
		}

		$named = array();
		foreach ( $supports as $name => $value ) {
			// Extensions can add options to the group, so the ones that are missing in SETTINGS stay too.
			$options = array( '' => $value );
			if ( 'ghostkit' === $name ) {
				$options = is_array( $value ) ? $value : array();
			}
			foreach ( $options as $option => $enabled ) {
				$place = '' === $option ? $name : $name . '_' . $option;
				if ( null !== $enabled || ! isset( $names[ $place ] ) ) {
					$named[ $names[ $place ] ?? $place ] = $enabled;
				}
			}
		}

		return $named;
	}

	/**
	 * Build the schema from the registered controls and block settings.
	 *
	 * @return array
	 */
	public static function get() {
		$html_files = self::source_files( 'html' );
		$php_files  = self::source_files( 'php' );
		$supports   = array();
		foreach ( lazyblocks()->blocks()->get_block_defaults() as $key => $default ) {
			if ( ! str_starts_with( $key, 'lazyblocks_supports_' ) ) {
				continue;
			}

			$name              = substr( $key, strlen( 'lazyblocks_supports_' ) );
			$supports[ $name ] = array_merge(
				array(
					'title'   => self::title( $name ),
					'type'    => array( 'boolean', 'string' ),
					'default' => in_array( $default, array( 'true', 'false' ), true ) ? 'true' === $default : $default,
				),
				self::SETTINGS[ 'supports_' . $name ]['schema'] ?? array()
			);
		}

		$code = array();
		foreach ( self::SETTINGS as $key => $setting ) {
			if ( str_starts_with( $key, 'code_' ) && isset( $setting['schema'] ) ) {
				$code[ substr( $key, strlen( 'code_' ) ) ] = $setting['schema'];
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
					'properties' => $code,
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
