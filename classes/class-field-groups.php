<?php
/**
 * Field group definitions and post metadata.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers field groups and connects their controls to WordPress post meta.
 */
class LazyBlocks_Field_Groups {
	const POST_TYPE = 'lzb_field_group';
	const META_KEY  = '_lzb_field_group';
	const VERSION   = 1;

	const PANEL_LOCATIONS = array( 'document', 'sidebar', 'pre_publish', 'post_publish' );

	/**
	 * Definitions registered by PHP.
	 *
	 * @var array
	 */
	private $code_groups = array();
	/**
	 * Cached definitions from WordPress.
	 *
	 * @var array|null
	 */
	private $database_groups;
	/**
	 * Post meta registrations made by this instance.
	 *
	 * @var array
	 */
	private $registered_meta = array();

	/**
	 * Control types and value schemas of the keys with revisions, by key and post type.
	 *
	 * @var array
	 */
	private $registered_types = array();

	/**
	 * Active groups by target post type.
	 *
	 * @var array
	 */
	private $applicable = array();
	/**
	 * Registration errors by definition ID.
	 *
	 * @var array
	 */
	private $errors = array();

	/**
	 * Connect the definition registry and runtime to WordPress.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ), 11 );
		add_action( 'wp_loaded', array( $this, 'register_values' ), 50 );
		add_filter( 'rest_pre_insert_' . self::POST_TYPE, array( $this, 'prepare_definition' ), 10, 2 );
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'clear_database_groups' ) );
		add_action( 'deleted_post', array( $this, 'clear_database_groups' ) );
		add_action( 'wp_ajax_inline-save', array( $this, 'validate_quick_edit' ), 1 );
		add_action( 'load-edit.php', array( $this, 'validate_bulk_edit' ), 1 );
	}

	/**
	 * Editor places shared by definition storage and the editor.
	 *
	 * @return array
	 */
	public static function placements() {
		return array(
			'document'     => __( 'Post settings', 'lazy-blocks' ),
			'summary'      => __( 'Summary', 'lazy-blocks' ),
			'sidebar'      => __( 'Plugin sidebar', 'lazy-blocks' ),
			'pre_publish'  => __( 'Before publishing', 'lazy-blocks' ),
			'post_publish' => __( 'After publishing', 'lazy-blocks' ),
		);
	}

	/**
	 * Register the private editor for definitions.
	 */
	public function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'        => array(
					'name'          => __( 'Field Groups', 'lazy-blocks' ),
					'menu_name'     => __( 'Field Groups', 'lazy-blocks' ),
					'singular_name' => __( 'Field group', 'lazy-blocks' ),
					'add_new'       => __( 'Add field group', 'lazy-blocks' ),
					'add_new_item'  => __( 'Add field group', 'lazy-blocks' ),
					'edit_item'     => __( 'Edit field group', 'lazy-blocks' ),
				),
				'public'        => false,
				'show_ui'       => true,
				'show_in_menu'  => 'edit.php?post_type=lazyblocks',
				'show_in_rest'  => true,
				'capabilities'  => (array) get_post_type_object( 'lazyblocks' )->cap,
				'supports'      => array( 'title', 'editor', 'custom-fields' ),
				'template_lock' => 'all',
			)
		);

		register_post_meta(
			self::POST_TYPE,
			self::META_KEY,
			array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => array(
					'schema'           => array( 'context' => array( 'edit' ) ),
					'prepare_callback' => array( $this, 'prepare_definition_for_rest' ),
				),
				'auth_callback' => static fn() => current_user_can( 'edit_lazyblocks' ),
			)
		);
	}

	/**
	 * Use canonical comparison operators in the editor's saved meta response.
	 *
	 * @param string $raw Saved definition JSON.
	 * @return string
	 */
	public function prepare_definition_for_rest( $raw ) {
		if ( ! is_string( $raw ) ) {
			return $raw;
		}

		$definition = json_decode( $raw, true );
		if ( ! is_array( $definition['controls'] ?? null ) ) {
			return $raw;
		}

		$stored = $definition;
		foreach ( $definition['controls'] as &$field ) {
			if ( is_array( $field['conditional_logic'] ?? null ) ) {
				$field['conditional_logic'] = $this->restore_comparison_operators( $field['conditional_logic'], $field['conditional_logic'] );
			}
		}
		unset( $field );

		return $definition === $stored ? $raw : wp_json_encode( $definition );
	}

	/**
	 * Keep literal comparison operators and recover values encoded by older saves.
	 *
	 * @param array $conditions Original rules.
	 * @param array $prepared Rules to return.
	 * @return array
	 */
	private function restore_comparison_operators( $conditions, $prepared ) {
		$comparisons = array(
			'>'    => '>',
			'<'    => '<',
			'&gt;' => '>',
			'&lt;' => '<',
		);

		foreach ( $conditions as $group_index => $rules ) {
			if ( ! is_array( $rules ) ) {
				continue;
			}
			foreach ( $rules as $rule_index => $rule ) {
				$operator = is_array( $rule ) ? ( $rule['operator'] ?? null ) : null;
				if ( is_string( $operator ) && isset( $comparisons[ $operator ] ) ) {
					$prepared[ $group_index ][ $rule_index ]['operator'] = $comparisons[ $operator ];
				}
			}
		}
		return $prepared;
	}

	/**
	 * Reset the per-request database definition cache.
	 */
	public function clear_database_groups() {
		$this->database_groups = null;
	}

	/**
	 * Get definitions stored in WordPress, keyed by their editor post ID.
	 *
	 * @return array
	 */
	public function database_groups() {
		if ( null === $this->database_groups ) {
			$this->database_groups = array();
			$posts                 = get_posts(
				array(
					'post_type'        => self::POST_TYPE,
					'post_status'      => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
					'numberposts'      => -1,
					'orderby'          => 'ID',
					'order'            => 'ASC',
					'suppress_filters' => true,
				)
			);

			foreach ( $posts as $post ) {
				$definition = json_decode( get_post_meta( $post->ID, self::META_KEY, true ), true );
				if ( ! is_array( $definition ) || ! $this->valid_id( $definition['id'] ?? null ) || self::VERSION !== ( $definition['version'] ?? null ) ) {
					continue;
				}

				$definition['title']  = $post->post_title;
				$definition['active'] = 'publish' === $post->post_status;
				$definition           = $this->normalize( $definition );
				if ( is_wp_error( $definition ) ) {
					$this->errors['database'][ $post->ID ] = $definition->get_error_message();
					continue;
				}
				$this->database_groups[ $post->ID ] = $definition;
			}
		}

		return $this->database_groups;
	}

	/**
	 * Get definitions provided by PHP.
	 *
	 * @return array
	 */
	public function code_groups() {
		return $this->code_groups;
	}

	/**
	 * Register a portable definition from PHP.
	 *
	 * @param array $data Definition.
	 * @return string|WP_Error
	 */
	public function add( $data ) {
		$definition = $this->normalize( $data );
		if ( is_wp_error( $definition ) ) {
			return $definition;
		}

		$id = $definition['id'];
		if ( isset( $this->code_groups[ $id ] ) ) {
			return $this->error( __( 'A field group with this ID has already been registered in PHP.', 'lazy-blocks' ) );
		}
		$this->code_groups[ $id ] = $definition;
		return $id;
	}

	/**
	 * Normalize a definition across PHP, JSON import, and the editor.
	 *
	 * @param mixed $data Raw definition.
	 * @param array $stored Previously saved definition.
	 * @param bool  $check_bounds Whether numeric defaults must meet current bounds.
	 * @return array|WP_Error
	 */
	public function normalize( $data, $stored = array(), $check_bounds = true ) {
		if ( ! is_array( $data ) || self::VERSION !== ( $data['version'] ?? null ) ||
			! $this->valid_id( $data['id'] ?? null ) || ! is_string( $data['title'] ?? null ) ||
			! is_array( $data['post_types'] ?? null ) || ! is_array( $data['controls'] ?? null )
		) {
			return $this->error( __( 'This file or field group definition is invalid or uses an unsupported version.', 'lazy-blocks' ) );
		}

		if ( $stored && $stored['id'] !== $data['id'] ) {
			return $this->error( __( 'The ID of a saved field group cannot change.', 'lazy-blocks' ) );
		}

		$definition = array(
			'version'    => self::VERSION,
			'id'         => $data['id'],
			'title'      => sanitize_text_field( $data['title'] ),
			'active'     => true === ( $data['active'] ?? true ),
			'post_types' => array_values( array_unique( array_map( 'sanitize_key', $data['post_types'] ) ) ),
			'controls'   => array(),
		);

		foreach ( $data['post_types'] as $type ) {
			if ( ! is_string( $type ) || '' === $type || sanitize_key( $type ) !== $type ) {
				return $this->error( __( 'Each target post type must have a valid machine name.', 'lazy-blocks' ) );
			}
		}

		$panels = array();
		if ( array_key_exists( 'panels', $data ) ) {
			if ( ! is_array( $data['panels'] ) || ! array_is_list( $data['panels'] ) ) {
				return $this->error( __( 'Editor panels must be a list.', 'lazy-blocks' ) );
			}
			foreach ( $data['panels'] as $panel ) {
				$icon = $panel['icon'] ?? 'plugins';
				if ( is_string( $icon ) && str_starts_with( $icon, '<svg' ) ) {
					$icon = lazyblocks()->blocks()->prepare_block_icon( $icon );
				}
				if ( ! is_array( $panel ) || ! $this->valid_id( $panel['id'] ?? null ) ||
					isset( $panels[ $panel['id'] ] ) ||
					! in_array( $panel['location'] ?? null, self::PANEL_LOCATIONS, true ) ||
					! is_string( $panel['title'] ?? null ) || '' === sanitize_text_field( $panel['title'] ) ||
					( isset( $panel['parent'] ) && ! $this->valid_id( $panel['parent'] ) ) ||
					! ( $this->valid_id( $icon ) || ( is_string( $icon ) && str_starts_with( $icon, '<svg' ) ) )
				) {
					return $this->error( __( 'Each editor panel needs a unique ID, placement, title, and valid icon.', 'lazy-blocks' ) );
				}
				$panels[ $panel['id'] ] = array(
					'id'       => $panel['id'],
					'location' => $panel['location'],
					'title'    => sanitize_text_field( $panel['title'] ),
					'icon'     => $icon,
				);
				if ( isset( $panel['parent'] ) ) {
					$panels[ $panel['id'] ]['parent'] = $panel['parent'];
				}
			}
			foreach ( $panels as $panel ) {
				$parent = isset( $panel['parent'] ) ? ( $panels[ $panel['parent'] ] ?? null ) : null;
				if ( isset( $panel['parent'] ) &&
					( 'sidebar' !== $panel['location'] || ! $parent || 'sidebar' !== $parent['location'] || isset( $parent['parent'] ) )
				) {
					return $this->error( __( 'A panel can be placed only inside a plugin sidebar.', 'lazy-blocks' ) );
				}
			}
			$definition['panels'] = array_values( $panels );
		}

		$catalog       = LazyBlocks_Field_Group_Controls::catalog();
		$types         = lazyblocks()->controls()->get_controls();
		$stored_fields = array_column( $stored['controls'] ?? array(), null, 'id' );
		$keys          = array();
		foreach ( $data['controls'] as $field ) {
			if ( ! is_array( $field ) || ! $this->valid_id( $field['id'] ?? null ) ||
				! is_string( $field['name'] ?? null ) || ! preg_match( '/^[A-Za-z_][A-Za-z0-9_-]{0,254}$/D', $field['name'] ) ||
				in_array( strtolower( $field['name'] ), array( '__proto__', 'constructor', 'prototype' ), true ) ||
				! $this->valid_id( $field['type'] ?? null ) ||
				! is_string( $field['location'] ?? null ) || ! isset( self::placements()[ $field['location'] ] )
			) {
				return $this->error( __( 'Each control needs a valid ID, key, type, and placement.', 'lazy-blocks' ) );
			}

			$id  = $field['id'];
			$key = strtolower( $field['name'] );
			if ( isset( $field['field_group_panel_id'] ) &&
				( ! $this->valid_id( $field['field_group_panel_id'] ) || ( $panels[ $field['field_group_panel_id'] ]['location'] ?? null ) !== $field['location'] )
			) {
				return $this->error( __( 'Move the control to an existing panel in the selected placement.', 'lazy-blocks' ) );
			}
			if ( isset( $definition['controls'][ $id ] ) || isset( $keys[ $key ] ) ) {
				return $this->error( __( 'Each control needs a unique ID and meta key within its field group.', 'lazy-blocks' ) );
			}

			$before = $stored_fields[ $id ] ?? null;
			$schema = LazyBlocks_Field_Group_Controls::schema( $field );
			if ( $before && ( $before['name'] !== $field['name'] ||
				LazyBlocks_Field_Group_Controls::schema( $before ) !== $schema ||
				( $before['type'] !== $field['type'] && ! $schema ) )
			) {
				return $this->error(
					sprintf(
						/* translators: %s: saved meta key. */
						__( 'The saved key “%s” cannot change its name or value format. Add a new control with a new key.', 'lazy-blocks' ),
						$before['name']
					)
				);
			}

			if ( ! $before && in_array( $key, array_map( 'strtolower', array_column( $stored_fields, 'name' ) ), true ) ) {
				return $this->error( __( 'Use a new meta key for a new control.', 'lazy-blocks' ) );
			}

			$type = $field['type'];
			if ( isset( $catalog[ $type ] ) && ! in_array( $field['location'], $catalog[ $type ], true ) ||
				'summary' === $field['location'] && 'true' === ( $field['multiple'] ?? '' )
			) {
				return $this->error( __( 'The selected control type does not fit in this editor panel.', 'lazy-blocks' ) );
			}

			foreach ( $types[ $type ]['attributes'] ?? array() as $option => $default ) {
				if ( isset( $field[ $option ] ) && is_array( $default ) && ! is_array( $field[ $option ] ) ) {
					return $this->error( __( 'One of the control settings has an invalid value.', 'lazy-blocks' ) );
				}
			}
			if ( isset( $field['conditional_logic'] ) && ! is_array( $field['conditional_logic'] ) ) {
				return $this->error( __( 'Conditional logic must be a list of rule groups.', 'lazy-blocks' ) );
			}
			if ( isset( $field['choices'] ) ) {
				if ( ! is_array( $field['choices'] ) || ! array_is_list( $field['choices'] ) ) {
					return $this->error( __( 'Choices must be a list of labels and values.', 'lazy-blocks' ) );
				}
				foreach ( $field['choices'] as $choice ) {
					if ( ! is_array( $choice ) || ! is_string( $choice['label'] ?? null ) || ! is_string( $choice['value'] ?? null ) ) {
						return $this->error( __( 'Each choice needs a text label and value.', 'lazy-blocks' ) );
					}
				}
			}

			$code_default = 'code_editor' === $type && is_string( $field['default'] ?? null ) ? $field['default'] : null;
			$conditions   = $field['conditional_logic'] ?? array();
			$field        = map_deep( $field, static fn( $value ) => is_string( $value ) ? wp_kses_post( $value ) : $value );
			if ( isset( $field['conditional_logic'] ) ) {
				$field['conditional_logic'] = $this->restore_comparison_operators( $conditions, $field['conditional_logic'] );
			}
			if ( null !== $code_default ) {
				$field['default'] = LazyBlocks_Field_Group_Controls::sanitize( $code_default, array( 'type' => 'string' ), $field );
			}
			unset( $field['child_of'], $field['placement'], $field['group'], $field['save_in_meta'], $field['save_in_meta_name'], $field['width'], $field['hide_if_not_selected'], $field['translate'], $field['value_schema'], $field['value_type'], $field['initial_value'], $field['can_edit'] );
			$field['label']         = is_string( $field['label'] ?? null ) ? $field['label'] : '';
			$field['help']          = is_string( $field['help'] ?? null ) ? $field['help'] : '';
			$field['required']      = in_array( $field['required'] ?? '', array( 'true', true ), true ) ? 'true' : 'false';
			$field['existing_meta'] = true === ( $field['existing_meta'] ?? false );
			$field                  = apply_filters( 'lzb/field_groups/normalize_control', $field, $before, $definition );

			$schema = LazyBlocks_Field_Group_Controls::schema( $field );
			if ( $schema && isset( $field['default'] ) ) {
				$provided = $field['default'];
				if ( 'number' === $schema['type'] && '' !== $provided &&
					( ! is_numeric( $provided ) || ( $check_bounds && ! LazyBlocks_Field_Group_Controls::in_bounds( $provided, $field ) ) )
				) {
					return $this->error( __( 'Enter a numeric default within the control’s allowed range.', 'lazy-blocks' ) );
				}
				$default = LazyBlocks_Field_Group_Controls::default_value( $field, $schema );
				if ( null !== $default && is_wp_error( rest_validate_value_from_schema( $default, $schema ) ) ) {
					return $this->error( __( 'The default value does not match the field type.', 'lazy-blocks' ) );
				}
			}

			$keys[ $key ]                  = true;
			$definition['controls'][ $id ] = $field;
		}
		$definition['controls'] = array_values( $definition['controls'] );

		return $definition;
	}

	/**
	 * Check a definition or control ID.
	 *
	 * @param mixed $id Candidate ID.
	 * @return bool
	 */
	private function valid_id( $id ) {
		return is_string( $id ) && (bool) preg_match( '/^[a-z0-9][a-z0-9_-]{0,79}$/D', $id );
	}

	/**
	 * Build a definition error.
	 *
	 * @param string $message Error message.
	 * @return WP_Error
	 */
	private function error( $message ) {
		return new WP_Error( 'lzb_field_group_definition', $message, array( 'status' => 400 ) );
	}

	/**
	 * Explain unsupported selected post types, without changing their support.
	 *
	 * @param string $type Post type.
	 * @return array
	 */
	public function missing_support( $type ) {
		$object  = get_post_type_object( $type );
		$missing = array();
		if ( ! $object ) {
			return array( __( 'Registered post type', 'lazy-blocks' ) );
		}
		if ( ! $object->show_in_rest ) {
			$missing[] = __( 'REST API', 'lazy-blocks' );
		}
		if ( ! post_type_supports( $type, 'editor' ) || ! use_block_editor_for_post_type( $type ) ) {
			$missing[] = __( 'Block editor', 'lazy-blocks' );
		}
		if ( ! post_type_supports( $type, 'custom-fields' ) ) {
			$missing[] = __( 'Custom fields', 'lazy-blocks' );
		}
		return $missing;
	}

	/**
	 * List target post types for the group editor.
	 *
	 * @return array
	 */
	public function post_types() {
		$result = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type ) {
			if ( ( $type->_builtin && ! in_array( $type->name, array( 'post', 'page' ), true ) ) ||
				in_array( $type->name, array( self::POST_TYPE, 'lazyblocks', 'lazyblocks_templates' ), true )
			) {
				continue;
			}
			$result[ $type->name ] = array(
				'label'    => $type->labels->singular_name,
				'missing'  => $this->missing_support( $type->name ),
				'taxonomy' => array_values(
					array_map(
						static fn( $tax ) => array(
							'name'  => $tax->name,
							'label' => $tax->label,
							'field' => $tax->rest_base ? $tax->rest_base : $tax->name,
						),
						array_filter( get_object_taxonomies( $type->name, 'objects' ), static fn( $tax ) => $tax->show_in_rest )
					)
				),
			);
		}
		return $result;
	}

	/**
	 * Iterate sources without combining database post IDs and definition IDs.
	 *
	 * @return Generator
	 */
	private function sources() {
		foreach ( $this->code_groups as $id => $group ) {
			yield array( 'php', (string) $id, $group );
		}
		foreach ( $this->database_groups() as $id => $group ) {
			yield array( 'database', $id, $group );
		}
	}

	/**
	 * Get a portable definition's claim to a key, or record the first claim.
	 *
	 * @param array  $group Definition from PHP.
	 * @param string $type  Target post type.
	 * @param array  $field Control settings.
	 * @param bool   $claim Whether to record the ownership.
	 * @return bool|null
	 */
	private function code_key_owner( $group, $type, $field, $claim = false ) {
		$schema = LazyBlocks_Field_Group_Controls::schema( $field );
		$option = 'lzb_field_group_owner_' . md5( $type . ':' . strtolower( $field['name'] ) );
		$owner  = md5( $group['id'] . ':' . $field['id'] . ':' . wp_json_encode( $this->sort_schema( $schema ) ) );
		$stored = get_option( $option, null );

		if ( null !== $stored ) {
			return $stored === $owner;
		}
		if ( ! $claim ) {
			return null;
		}
		return add_option( $option, $owner, '', false ) || get_option( $option ) === $owner;
	}

	/**
	 * Check that a definition does not take over another registration.
	 *
	 * @param array $definition Definition to check.
	 * @param int   $post_id    Database definition being updated.
	 * @param bool  $from_code  Whether the definition is provided by PHP.
	 * @param bool  $storage    Whether a definition is being saved.
	 * @return true|WP_Error
	 */
	public function check( $definition, $post_id = 0, $from_code = false, $storage = true ) {
		if ( ! $from_code && isset( $this->code_groups[ $definition['id'] ] ) ) {
			return $this->error( __( 'A field group with this ID is defined in PHP. Edit or remove that definition in its theme or plugin.', 'lazy-blocks' ) );
		}

		$keys = array_map( 'strtolower', array_column( $definition['controls'], 'name' ) );
		foreach ( $this->sources() as list( $source, $id, $other ) ) {
			if ( ( 'database' === $source && $id === $post_id ) ||
				( $from_code && $other['id'] === $definition['id'] ) ||
				( 'database' === $source && isset( $this->code_groups[ $other['id'] ] ) )
			) {
				continue;
			}
			if ( $other['id'] === $definition['id'] && ( $storage || $other['active'] ) ) {
				return $this->error( __( 'A field group with this ID already exists. Choose to update it explicitly.', 'lazy-blocks' ) );
			}
			if ( ! $other['active'] || ! array_intersect( $definition['post_types'], $other['post_types'] ) ) {
				continue;
			}

			$shared = array_intersect( $keys, array_map( 'strtolower', array_column( $other['controls'], 'name' ) ) );
			if ( $shared ) {
				return $this->error(
					sprintf(
						/* translators: 1: Meta key. 2: Field group title. */
						__( 'The meta key “%1$s” is already used by the “%2$s” field group. Choose a different key.', 'lazy-blocks' ),
						reset( $shared ),
						'' === $other['title'] ? $other['id'] : $other['title']
					)
				);
			}
		}

		$stored = $this->database_groups()[ $post_id ] ?? array();
		if ( $from_code ) {
			foreach ( $this->database_groups() as $candidate ) {
				if ( $candidate['active'] && $candidate['id'] === $definition['id'] ) {
					$stored = $candidate;
					break;
				}
			}
		}
		$stored_fields = array_column( $stored['controls'] ?? array(), null, 'id' );
		$stored_types  = $stored['post_types'] ?? array();
		$types         = $this->post_types();

		foreach ( $definition['post_types'] as $post_type ) {
			if ( ! isset( $types[ $post_type ] ) || $types[ $post_type ]['missing'] ) {
				continue;
			}
			foreach ( $definition['controls'] as $field ) {
				$result = $this->check_key( $post_type, $field );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				if ( $field['existing_meta'] || ! LazyBlocks_Field_Group_Controls::schema( $field ) ) {
					continue;
				}
				$owner = $from_code ? $this->code_key_owner( $definition, $post_type, $field ) : null;
				if ( false === $owner ) {
					return $this->key_error( $field['name'] );
				}
				$previous   = $stored_fields[ $field['id'] ] ?? null;
				$own_values = $previous && $previous['name'] === $field['name'] &&
					LazyBlocks_Field_Group_Controls::schema( $previous ) === LazyBlocks_Field_Group_Controls::schema( $field ) &&
					in_array( $post_type, $stored_types, true );
				if ( ( $storage || $from_code ) && true !== $owner &&
					! $own_values &&
					$this->has_stored_values( $post_type, $field['name'] )
				) {
					return $this->error(
						sprintf(
							/* translators: %s: meta key. */
							__( 'The key “%s” already contains post values. Choose a different key or register a compatible REST schema in code before connecting it.', 'lazy-blocks' ),
							$field['name']
						)
					);
				}
			}
		}
		return true;
	}

	/**
	 * Find values already stored by another provider even when no schema is registered.
	 *
	 * @param string $post_type Target post type.
	 * @param string $key       Candidate key.
	 * @return bool
	 */
	private function has_stored_values( $post_type, $key ) {
		return (bool) get_posts(
			array(
				'post_type'   => $post_type,
				'post_status' => array_values( get_post_stati() ),
				'numberposts' => 1,
				'fields'      => 'ids',
				'meta_key'    => $key,
			)
		);
	}

	/**
	 * Validate one key against WordPress registrations.
	 *
	 * @param string $post_type Target post type.
	 * @param array  $field     Field settings.
	 * @return true|WP_Error
	 */
	private function check_key( $post_type, $field ) {
		$key     = $field['name'];
		$schema  = LazyBlocks_Field_Group_Controls::schema( $field );
		$matched = false;
		foreach ( array( '', $post_type ) as $subtype ) {
			foreach ( get_registered_meta_keys( 'post', $subtype ) as $name => $registered ) {
				$alias = is_array( $registered['show_in_rest'] ) ? ( $registered['show_in_rest']['name'] ?? $name ) : $name;
				if ( strcasecmp( $name, $key ) !== 0 && strcasecmp( $alias, $key ) !== 0 ) {
					continue;
				}
				$owned = $this->registered_meta[ $subtype ][ $name ] ?? null;
				if ( $owned === $registered ) {
					continue;
				}
				if ( $name !== $key || ! $field['existing_meta'] ||
					! $this->compatible_rest_meta( $key, $schema, $registered )
				) {
					return $this->key_error( $key );
				}
				$matched = true;
			}
		}

		if ( $field['existing_meta'] && ! $matched && $schema ) {
			return $this->error(
				sprintf(
					/* translators: %s: meta key. */
					__( 'The existing key “%s” must already have a compatible REST registration for all selected post types.', 'lazy-blocks' ),
					$key
				)
			);
		}
		return true;
	}

	/**
	 * Determine whether a registration can be used without altering its REST contract.
	 *
	 * @param string     $key        Meta key.
	 * @param array|null $schema     Expected schema.
	 * @param array      $registered Registration.
	 * @return bool
	 */
	private function compatible_rest_meta( $key, $schema, $registered ) {
		if ( ! $schema || ! $registered['single'] || empty( $registered['show_in_rest'] ) || $registered['type'] !== $schema['type'] ) {
			return false;
		}

		$rest   = is_array( $registered['show_in_rest'] ) ? $registered['show_in_rest'] : array();
		$actual = ( $rest['schema'] ?? array() ) + array( 'type' => $registered['type'] );
		unset( $actual['title'], $actual['description'], $actual['default'], $actual['context'] );

		return ( $rest['name'] ?? $key ) === $key && $this->sort_schema( $schema ) === $this->sort_schema( $actual );
	}

	/**
	 * Put associative schema keys in a consistent order for comparison.
	 *
	 * @param array $schema REST schema.
	 * @return array
	 */
	private function sort_schema( $schema ) {
		ksort( $schema );
		foreach ( $schema as &$part ) {
			if ( is_array( $part ) ) {
				$part = $this->sort_schema( $part );
			}
		}
		return $schema;
	}

	/**
	 * Describe a conflicting key.
	 *
	 * @param string $key Meta key.
	 * @return WP_Error
	 */
	private function key_error( $key ) {
		return $this->error(
			sprintf(
				/* translators: %s: meta key. */
				__( 'The meta key “%s” is already used by another field group, block, or registration. Choose a different key or connect to a compatible registered key.', 'lazy-blocks' ),
				$key
			)
		);
	}

	/**
	 * Check and normalize the editor's definition before WordPress saves the post.
	 *
	 * @param object          $post    Prepared post.
	 * @param WP_REST_Request $request Incoming request.
	 * @return object|WP_Error
	 */
	public function prepare_definition( $post, $request ) {
		$id     = (int) $request['id'];
		$stored = $this->database_groups()[ $id ] ?? array();
		$meta   = $request['meta'] ?? array();
		$raw    = $meta[ self::META_KEY ] ?? null;
		if ( ! is_string( $raw ) && ! $stored ) {
			return $this->error( __( 'Save a field group definition before publishing it.', 'lazy-blocks' ) );
		}
		$data = is_string( $raw ) ? json_decode( $raw, true ) : $stored;
		if ( is_array( $data ) ) {
			$data['title']  = $post->post_title ?? $data['title'];
			$data['active'] = 'publish' === ( $post->post_status ?? get_post_status( $id ) );
			$validation     = apply_filters( 'lzb/field_groups/validate_definition_write', null, $data, $stored );
			if ( is_wp_error( $validation ) ) {
				return $validation;
			}
			$data = apply_filters( 'lzb/field_groups/definition_before_write', $data, $stored );
		}
		$definition = $this->normalize( $data, $stored );
		if ( is_wp_error( $definition ) ) {
			return $definition;
		}
		if ( $definition['active'] && ! $definition['title'] ) {
			return $this->error( __( 'Enter a title before activating the field group.', 'lazy-blocks' ) );
		}
		if ( ! $stored || $definition['active'] || is_string( $raw ) ) {
			$valid = $this->check( $definition, $id );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
		}
		$meta[ self::META_KEY ] = wp_json_encode( $definition );
		$request->set_param( 'meta', $meta );
		$post->post_title   = $definition['title'];
		$post->post_content = '';
		return $post;
	}

	/**
	 * Register fields once post types and their metadata are registered.
	 */
	public function register_values() {
		foreach ( array_keys( $this->applicable ) as $type ) {
			remove_filter( 'rest_pre_insert_' . $type, array( $this, 'validate_publication' ), 10 );
			remove_filter( 'rest_prepare_' . $type, array( $this, 'hide_protected_values' ), 10 );
		}
		foreach ( $this->registered_meta as $type => $fields ) {
			$current = get_registered_meta_keys( 'post', $type );
			foreach ( $fields as $key => $args ) {
				remove_filter( "sanitize_post_meta_{$key}_for_revision", array( $this, 'sanitize_revision_value' ), 10 );
				$registered = $current[ $key ] ?? array();
				if ( $registered === $args ) {
					unregister_post_meta( $type, $key );
					continue;
				}

				foreach ( array( 'auth', 'sanitize' ) as $hook ) {
					$callback         = $args[ $hook . '_callback' ];
					$current_callback = $registered[ $hook . '_callback' ] ?? null;
					if ( $callback && $current_callback !== $callback ) {
						remove_filter( "{$hook}_post_meta_{$key}_for_{$type}", $callback );
					}
				}
			}
		}

		$this->registered_meta  = array();
		$this->registered_types = array();
		$this->applicable       = array();

		$types   = $this->post_types();
		$catalog = LazyBlocks_Field_Group_Controls::catalog( true );
		foreach ( $this->sources() as list( $source, $id, $group ) ) {
			$from_code = 'php' === $source;
			$valid     = $this->check( $group, $from_code ? 0 : $id, $from_code, false );
			if ( is_wp_error( $valid ) ) {
				$this->errors[ $source ][ $id ] = $valid->get_error_message();
				continue;
			}
			if ( ! $group['active'] ) {
				continue;
			}

			foreach ( $group['post_types'] as $type ) {
				if ( ! isset( $types[ $type ] ) || $types[ $type ]['missing'] ) {
					continue;
				}

				$active = array();
				foreach ( $group['controls'] as $field ) {
					if ( ! in_array( $field['location'], $catalog[ $field['type'] ] ?? array(), true ) ) {
						continue;
					}
					$schema  = LazyBlocks_Field_Group_Controls::schema( $field );
					$default = LazyBlocks_Field_Group_Controls::default_value( $field, $schema );
					if ( ! $field['existing_meta'] ) {
						if ( $from_code && ! $this->code_key_owner( $group, $type, $field, true ) ) {
							$this->errors[ $source ][ $id ] = $this->key_error( $field['name'] )->get_error_message();
							continue;
						}
						if ( ! $this->register_value( $type, $field, $schema, $default ) ) {
							continue;
						}
					}
					$field['value_schema']  = $schema;
					$field['value_type']    = $schema['type'];
					$field['initial_value'] = $default;
					$active[]               = $field;
				}

				if ( $active ) {
					$this->applicable[ $type ][] = array_merge( $group, array( 'controls' => $active ) );
				}
			}
		}

		foreach ( array_keys( $this->applicable ) as $type ) {
			add_filter( 'rest_pre_insert_' . $type, array( $this, 'validate_publication' ), 10, 2 );
			add_filter( 'rest_prepare_' . $type, array( $this, 'hide_protected_values' ), 10, 3 );
		}
	}

	/**
	 * Remove the values from the REST response of a post until its password is entered.
	 *
	 * @param WP_REST_Response $response Response.
	 * @param WP_Post          $post     Post.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_REST_Response
	 */
	public function hide_protected_values( $response, $post, $request ) {
		return LazyBlocks_Rest::needs_post_password( $post, $request )
			? LazyBlocks_Rest::remove_meta( $response, $this->registered_meta[ $post->post_type ] ?? array() )
			: $response;
	}

	/**
	 * Register a new post meta key using a precise REST schema.
	 *
	 * @param string $type    Target post type.
	 * @param array  $field   Control settings.
	 * @param array  $schema  Field schema.
	 * @param mixed  $initial_value Default value.
	 * @return bool
	 */
	private function register_value( $type, $field, $schema, $initial_value ) {
		$key   = $field['name'];
		$label = LazyBlocks_Field_Group_Controls::plain_label( $field );
		// The block bindings menu lists fields by label only.
		if ( in_array( $label, array_column( get_registered_meta_keys( 'post' ) + get_registered_meta_keys( 'post', $type ), 'label' ), true ) ) {
			$label .= " ($key)";
		}
		$args = array(
			'type'              => $schema['type'],
			'label'             => $label,
			'single'            => true,
			'show_in_rest'      => array( 'schema' => $schema ),
			'auth_callback'     => static fn( $allowed, $key, $post_id, $user_id ) => user_can( $user_id, 'edit_post', $post_id ),
			'sanitize_callback' => static function ( $value, $key ) use ( $schema, $field, $initial_value ) {
				$value = LazyBlocks_Field_Group_Controls::sanitize( $value, $schema, $field );
				return 'code_editor' === $field['type'] ? lazyblocks()->blocks()->sanitize_meta_html_value( $value, $key, $initial_value ) : $value;
			},
		);
		if ( null !== $initial_value ) {
			$args['default'] = $initial_value;
		} elseif ( 'number' === $schema['type'] || 'integer' === $schema['type'] ) {
			$args['show_in_rest']['schema']['default'] = '';
			$args['show_in_rest']['prepare_callback']  = static fn( $value, $request, $args ) => '' === $value ? null : WP_REST_Post_Meta_Fields::prepare_value( $value, $request, $args );
		}
		if ( function_exists( 'wp_post_revision_meta_keys' ) && post_type_supports( $type, 'revisions' ) ) {
			$args['revisions_enabled'] = true;
		}
		if ( ! register_post_meta( $type, $key, $args ) ) {
			return false;
		}
		$this->registered_meta[ $type ][ $key ] = get_registered_meta_keys( 'post', $type )[ $key ];
		if ( ! empty( $args['revisions_enabled'] ) ) {
			// Autosaves reach only keys of post types with revisions. A Select or Checkbox stores another shape with Multiple.
			$this->registered_types[ $key ][ $type ] = $field['type'] . wp_json_encode( $schema );
			add_filter( "sanitize_post_meta_{$key}_for_revision", array( $this, 'sanitize_revision_value' ), 10, 2 );
		}
		return true;
	}

	/**
	 * Clean an autosaved value by the rules of its field, as for the post.
	 *
	 * WordPress runs the callback of a registered key for its post type, but not for revisions and autosaves.
	 *
	 * @param mixed  $value Value.
	 * @param string $key   Meta key.
	 * @return mixed
	 */
	public function sanitize_revision_value( $value, $key ) {
		// This filter takes the place of the one for every post type, which other code can use.
		$value = sanitize_meta( $key, $value, 'post' );

		// A new revision copies the values of its post.
		if ( doing_action( '_wp_put_post_revision' ) ) {
			return $value;
		}

		$fields = array_column( $this->registered_meta, $key );
		foreach ( $fields as $args ) {
			if ( isset( $args['default'] ) && $args['default'] === $value ) {
				return $value;
			}
		}
		// A revision does not say its post type. When post types give the key fields of different types,
		// only the rule about markup holds for all of them.
		$types = $this->registered_types[ $key ] ?? array();
		// Other code can register the key with revisions for another post type, or for all of them.
		$others = false;
		foreach ( array_merge( array( '' ), get_post_types() ) as $type ) {
			$others = $others || ( ! isset( $types[ $type ] ) && ! empty( get_registered_meta_keys( 'post', $type )[ $key ]['revisions_enabled'] ) );
		}
		if ( ! $others && 1 === count( array_unique( $types ) ) ) {
			return call_user_func( $this->registered_meta[ array_key_first( $types ) ][ $key ]['sanitize_callback'], $value, $key, 'post' );
		}
		return lazyblocks()->blocks()->sanitize_meta_html_value( $value, $key );
	}

	/**
	 * Get the active field groups for a post.
	 *
	 * @param string $type Post type.
	 * @return array
	 */
	public function groups_for( $type ) {
		return $this->applicable[ $type ] ?? array();
	}

	/**
	 * Get keys that should be kept when a block is removed from this post type.
	 *
	 * @param string $type Post type.
	 * @return array
	 */
	public function protected_keys( $type ) {
		$keys = array();
		foreach ( $this->sources() as list( , , $group ) ) {
			if ( in_array( $type, $group['post_types'], true ) ) {
				$keys = array_merge( $keys, array_column( $group['controls'], 'name' ) );
			}
		}
		return array_values( array_unique( $keys ) );
	}

	/**
	 * Get a registration error for the admin list.
	 *
	 * @param int|string $id Definition ID.
	 * @param bool       $from_code Whether the definition is from PHP.
	 * @return string
	 */
	public function registration_error( $id, $from_code = false ) {
		return $this->errors[ $from_code ? 'php' : 'database' ][ $id ] ?? '';
	}

	/**
	 * Apply the first-publication rule to the native post list's Quick Edit.
	 */
	public function validate_quick_edit() {
		if ( ! check_ajax_referer( 'inlineeditnonce', '_inline_edit', false ) ) {
			return;
		}
		// The inline edit nonce was checked above, as in wp_ajax_inline_save().
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$id     = absint( $_POST['post_ID'] ?? 0 );
		$status = sanitize_key( wp_unslash( $_POST['_status'] ?? '' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$this->validate_list_publication( $id, $status );
	}

	/**
	 * Check the selected posts before WordPress applies a bulk status change.
	 */
	public function validate_bulk_edit() {
		// The native bulk edit form uses a separate nonce from Quick Edit.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$action = sanitize_key( wp_unslash( $_REQUEST['action'] ?? '' ) );
		$other  = sanitize_key( wp_unslash( $_REQUEST['action2'] ?? '' ) );
		if ( 'edit' !== $action && 'edit' !== $other ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ?? '' ) );
		if ( ! wp_verify_nonce( $nonce, 'bulk-posts' ) ) {
			return;
		}
		$status = sanitize_key( wp_unslash( $_REQUEST['_status'] ?? '' ) );
		foreach ( array_map( 'absint', (array) ( $_REQUEST['post'] ?? array() ) ) as $id ) {
			if ( ! wp_check_post_lock( $id ) ) {
				$this->validate_list_publication( $id, $status );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Validate first publication from either native post-list action.
	 *
	 * @param int    $id     Post ID.
	 * @param string $status Proposed post status.
	 */
	private function validate_list_publication( $id, $status ) {
		if ( ! $id || ! in_array( $status, array( 'publish', 'future' ), true ) || ! current_user_can( 'edit_post', $id ) ||
			in_array( get_post_status( $id ), array( 'publish', 'future' ), true )
		) {
			return;
		}

		$type = get_post_type( $id );
		foreach ( $this->groups_for( $type ) as $group ) {
			foreach ( $group['controls'] as $field ) {
				if ( apply_filters( 'lzb/field_groups/require_editor_to_publish', false, $field ) ) {
					wp_die( esc_html__( 'Open the post editor to check the conditional custom fields before publishing.', 'lazy-blocks' ) );
				}
			}
		}

		$request = new WP_REST_Request( 'POST' );
		$request->set_param( 'id', $id );
		$result = $this->validate_publication( (object) array( 'post_status' => $status ), $request );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ) );
		}
	}

	/**
	 * Validate publication before core changes status or writes any fields.
	 *
	 * @param object          $post    Prepared post.
	 * @param WP_REST_Request $request Incoming request.
	 * @return object|WP_Error
	 */
	public function validate_publication( $post, $request ) {
		$id         = (int) $request['id'];
		$type       = $post->post_type ?? get_post_type( $id );
		$groups     = $this->groups_for( $type );
		$submitted  = $request['meta'] ?? array();
		$publishing = in_array( $post->post_status ?? '', array( 'publish', 'future' ), true ) &&
			! in_array( get_post_status( $id ), array( 'publish', 'future' ), true );
		$invalid    = array();
		// WordPress stores an empty autosave when this filter returns an error, so it only leaves out the invalid value.
		$autosave = ! $publishing && preg_match( '~/\d+/autosaves$~iD', $request->get_route() );

		$writes      = $submitted;
		$rest_values = $id && $submitted ? ( new WP_REST_Post_Meta_Fields( $type ) )->get_value( $id, $request ) : array();
		foreach ( $groups as $group ) {
			$values = array();
			foreach ( $group['controls'] as $field ) {
				$key       = $field['name'];
				$has_value = $id && metadata_exists( 'post', $id, $key );
				$value     = $id && ( $field['existing_meta'] || $has_value )
					? get_post_meta( $id, $key, true )
					: $field['initial_value'];

				if ( array_key_exists( $key, $submitted ) ) {
					$incoming     = $submitted[ $key ];
					$can_edit     = $id && current_user_can( 'edit_post_meta', $id, $key );
					$empty_number = ! $has_value && $can_edit && '' === $value && 'number' === $field['value_type'];
					$rest_value   = $rest_values[ $key ] ?? null;
					$same         = array_key_exists( $key, $rest_values ) && ( $rest_value === $incoming ||
						( 'number' === $field['value_type'] && is_numeric( $rest_value ) && is_numeric( $incoming ) && (float) $rest_value === (float) $incoming )
					);
					$unchanged    = ! $has_value && null === $incoming || ! $empty_number && $same;
					if ( $unchanged ) {
						unset( $writes[ $key ] );
					} else {
						if ( ! $id && $publishing && $field['existing_meta'] ) {
							return new WP_Error( 'lzb_field_group_create_draft', __( 'Save a draft before publishing with an existing custom field key.', 'lazy-blocks' ), array( 'status' => 400 ) );
						}
						if ( $id && ! $can_edit ) {
							return new WP_Error( 'lzb_field_group_forbidden', __( 'You cannot edit one of these custom fields.', 'lazy-blocks' ), array( 'status' => 403 ) );
						}
						if ( null === $incoming ) {
							$value = $field['existing_meta'] ? get_metadata_default( 'post', $id, $key, true ) : $field['initial_value'];
						} else {
							$schema = $field['value_schema'];
							$valid  = LazyBlocks_Field_Group_Controls::validate_value( $incoming, $schema, $field, 'meta.' . $key );
							if ( ! is_wp_error( $valid ) ) {
								$value = sanitize_meta( $key, $incoming, 'post', $type );
							} elseif ( $autosave ) {
								unset( $writes[ $key ] );
							} else {
								return $valid;
							}
						}
					}
				}
				if ( 'boolean' === $field['value_type'] && null !== $value ) {
					$value = rest_sanitize_boolean( $value );
				} elseif ( in_array( $field['value_type'], array( 'number', 'integer' ), true ) && is_numeric( $value ) ) {
					$value += 0;
				}
				$values[ $key ] = $value;
			}

			if ( ! $publishing ) {
				continue;
			}
			foreach ( $group['controls'] as $field ) {
				$required = apply_filters( 'lzb/field_groups/required', 'true' === $field['required'], $field, $values, $request, $type, $group );
				if ( $required && ! LazyBlocks_Field_Group_Controls::has_value( $values[ $field['name'] ], $field ) ) {
					$invalid[] = array(
						'group' => $group['id'],
						'id'    => $field['id'],
						'label' => LazyBlocks_Field_Group_Controls::plain_label( $field ),
					);
				}
			}
		}

		if ( $invalid ) {
			return new WP_Error(
				'lzb_field_group_required',
				sprintf(
					/* translators: %s: names of the missing required fields. */
					__( 'Complete the required custom fields before publishing: %s.', 'lazy-blocks' ),
					implode( ', ', array_column( $invalid, 'label' ) )
				),
				array(
					'status' => 400,
					'fields' => $invalid,
				)
			);
		}

		if ( $writes !== $submitted ) {
			$request->set_param( 'meta', $writes );
		}

		return $post;
	}
}
