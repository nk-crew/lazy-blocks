<?php
/**
 * WordPress abilities for field group definitions and post values.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes field groups through the Abilities API.
 */
class LazyBlocks_Field_Group_Abilities {
	/**
	 * Connect the abilities to WordPress when the API is available.
	 *
	 * @param LazyBlocks_Field_Groups $groups Field group registry.
	 */
	public function __construct( private LazyBlocks_Field_Groups $groups ) {
		if ( function_exists( 'wp_register_ability' ) ) {
			add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
		}
	}

	/**
	 * Register the definition and post value abilities.
	 */
	public function register_abilities() {
		$string   = array( 'type' => 'string' );
		$group_id = array(
			'type'        => 'string',
			'minLength'   => 1,
			'description' => __( 'Identifier of a field group registered in PHP.', 'lazy-blocks' ),
		);
		$id       = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'Post ID of a field group stored in WordPress.', 'lazy-blocks' ),
		);
		$post_id  = array(
			'type'        => 'integer',
			'minimum'     => 1,
			'description' => __( 'ID of the post whose field values you want to access.', 'lazy-blocks' ),
		);

		$post_types = array(
			'type'  => 'array',
			'items' => $string,
		);
		$summary    = $this->object_schema(
			array(
				'id'         => array(
					'type'        => array( 'integer', 'string' ),
					'description' => __( 'Pass a numeric ID as id or a PHP identifier as group_id when looking up a group.', 'lazy-blocks' ),
				),
				'title'      => $string,
				'status'     => array(
					'type' => 'string',
					'enum' => array( 'enabled', 'disabled' ),
				),
				'source'     => array(
					'type' => 'string',
					'enum' => array( 'database', 'php' ),
				),
				'post_types' => $post_types,
				'fields'     => array(
					'type'  => 'array',
					'items' => $this->object_schema( array_fill_keys( array( 'key', 'label', 'type', 'placement' ), $string ), array( 'key', 'label', 'type', 'placement' ) ),
				),
			),
			array( 'id', 'title', 'status', 'source', 'post_types', 'fields' )
		);
		$controls   = array(
			'type'  => 'array',
			'items' => array(
				'type'                 => 'object',
				'properties'           => array(
					'id'       => $string,
					'name'     => $string,
					'label'    => $string,
					'type'     => $string,
					'location' => array(
						'type' => 'string',
						'enum' => array_keys( LazyBlocks_Field_Groups::placements() ),
					),
				),
				'required'             => array( 'id', 'name', 'type', 'location' ),
				'additionalProperties' => true,
			),
		);
		$definition = array(
			'id'         => $string,
			'version'    => array( 'type' => 'integer' ),
			'title'      => $string,
			'active'     => array( 'type' => 'boolean' ),
			'post_types' => $post_types,
			'controls'   => $controls,
			'panels'     => array(
				'type'  => 'array',
				'items' => array( 'type' => 'object' ),
			),
		);

		$details                                = $summary;
		$details['properties']['definition']    = $this->object_schema( $definition, array( 'id', 'version', 'title', 'active', 'post_types', 'controls' ) );
		$details['properties']['value_schemas'] = array(
			'type'                 => 'object',
			'additionalProperties' => array( 'type' => array( 'object', 'null' ) ),
		);

		$details['required'][] = 'definition';
		$details['required'][] = 'value_schemas';

		$lookup          = $this->object_schema(
			array(
				'id'       => $id,
				'group_id' => $group_id,
			)
		);
		$lookup['oneOf'] = array(
			array(
				'type'     => 'object',
				'required' => array( 'id' ),
			),
			array(
				'type'     => 'object',
				'required' => array( 'group_id' ),
			),
		);
		$update          = $lookup;

		$update['properties']['definition'] = $this->object_schema( $definition );

		$update['required'][] = 'definition';

		$values      = array(
			'type'                 => 'object',
			'additionalProperties' => true,
			'description'          => __( 'Post field values keyed by their registered meta keys. Get the value schemas from the field group definition.', 'lazy-blocks' ),
		);
		$post_fields = $this->object_schema(
			array(
				'post_id' => $post_id,
				'values'  => $values,
			),
			array( 'post_id', 'values' )
		);

		$this->register(
			'list-field-groups',
			__( 'List field groups', 'lazy-blocks' ),
			__( 'Lists field groups defined in WordPress or registered in PHP, with their status, post types, and fields.', 'lazy-blocks' ),
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'default'              => array(),
			),
			$this->object_schema(
				array(
					'field_groups' => array(
						'type'  => 'array',
						'items' => $summary,
					),
				),
				array( 'field_groups' )
			),
			array( $this, 'list_groups' ),
			true,
			false,
			true
		);
		$this->register(
			'get-field-group',
			__( 'Get field group', 'lazy-blocks' ),
			__( 'Returns a field group definition and the JSON Schema for the value of each meta key.', 'lazy-blocks' ),
			$lookup,
			$details,
			array( $this, 'get_group' ),
			true,
			false,
			true
		);
		$this->register(
			'create-field-group',
			__( 'Create field group', 'lazy-blocks' ),
			__( 'Creates a field group from a builder definition. The group is enabled unless active is false.', 'lazy-blocks' ),
			$this->object_schema(
				array( 'definition' => $this->object_schema( $definition, array( 'id', 'title', 'post_types', 'controls' ) ) ),
				array( 'definition' )
			),
			$details,
			array( $this, 'create_group' ),
			false,
			false,
			false
		);
		$this->register(
			'update-field-group',
			__( 'Update field group', 'lazy-blocks' ),
			__( 'Updates a database field group. Each supplied top-level definition key replaces the saved value in full, including the complete controls or panels list.', 'lazy-blocks' ),
			$update,
			$details,
			array( $this, 'update_group' ),
			false,
			true,
			false
		);
		$this->register(
			'delete-field-group',
			__( 'Trash field group', 'lazy-blocks' ),
			__( 'Moves a database field group to the trash and keeps the field values on posts.', 'lazy-blocks' ),
			$lookup,
			$this->object_schema(
				array(
					'id'     => $id,
					'status' => array(
						'type' => 'string',
						'enum' => array( 'trash' ),
					),
				),
				array( 'id', 'status' )
			),
			array( $this, 'delete_group' ),
			false,
			true,
			true
		);
		$this->register(
			'get-post-fields',
			__( 'Get post field values', 'lazy-blocks' ),
			__( 'Reads the values you can access from the field groups active for the post.', 'lazy-blocks' ),
			$this->object_schema( array( 'post_id' => $post_id ), array( 'post_id' ) ),
			$post_fields,
			array( $this, 'get_post_fields' ),
			true,
			false,
			true,
			array( $this, 'post_permission' )
		);
		$this->register(
			'update-post-fields',
			__( 'Update post field values', 'lazy-blocks' ),
			__( 'Updates the supplied field values on a post. Pass null to reset a field to its registered default.', 'lazy-blocks' ),
			$post_fields,
			$post_fields,
			array( $this, 'update_post_fields' ),
			false,
			true,
			false,
			array( $this, 'post_permission' )
		);
	}

	/**
	 * Build an object schema with declared keys.
	 *
	 * @param array $properties Property schemas.
	 * @param array $required   Required keys.
	 * @return array
	 */
	private function object_schema( $properties = array(), $required = array() ) {
		return array(
			'type'                 => 'object',
			'properties'           => $properties,
			'required'             => $required,
			'additionalProperties' => false,
		);
	}

	/**
	 * Register an ability under the existing Lazy Blocks category.
	 *
	 * @param string   $name        Ability name.
	 * @param string   $label       Ability label.
	 * @param string   $description Ability description.
	 * @param array    $input       Input schema.
	 * @param array    $output      Output schema.
	 * @param callable $execute     Execution callback.
	 * @param bool     $is_readonly    Whether the ability only reads.
	 * @param bool     $destructive Whether the ability may overwrite data.
	 * @param bool     $idempotent  Whether repeating an operation has no additional effect.
	 * @param callable $permission  Permission callback, defaulting to definition management.
	 */
	private function register( $name, $label, $description, $input, $output, $execute, $is_readonly, $destructive, $idempotent, $permission = null ) {
		wp_register_ability(
			'lazy-blocks/' . $name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => 'lazy-blocks',
				'input_schema'        => $input,
				'output_schema'       => $output,
				'execute_callback'    => $execute,
				'permission_callback' => $permission ?? static fn() => current_user_can( 'edit_lazyblocks' ),
				'meta'                => array(
					'annotations'  => array(
						'readonly'    => $is_readonly,
						'destructive' => $destructive,
						'idempotent'  => $idempotent,
					),
					'show_in_rest' => true,
					'mcp'          => array( 'public' => true ),
				),
			)
		);
	}

	/**
	 * List the field groups available to the builder.
	 *
	 * @return array
	 */
	public function list_groups() {
		$result = array();
		foreach ( $this->groups->database_groups() as $id => $group ) {
			if ( 'trash' !== get_post_status( $id ) && current_user_can( 'edit_post', $id ) ) {
				$result[] = $this->summary( $id, $group );
			}
		}
		foreach ( $this->groups->code_groups() as $id => $group ) {
			$result[] = $this->summary( (string) $id, $group );
		}
		return array( 'field_groups' => $result );
	}

	/**
	 * Read a full definition and the value schemas for its fields.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public function get_group( $input ) {
		$id    = $input['group_id'] ?? (int) $input['id'];
		$group = is_string( $id ) ? ( $this->groups->code_groups()[ $id ] ?? null ) : ( $this->groups->database_groups()[ $id ] ?? null );
		if ( ! $group || ( is_int( $id ) && ( 'trash' === get_post_status( $id ) || ! current_user_can( 'edit_post', $id ) ) ) ) {
			return $this->not_found();
		}
		$schemas = array();
		foreach ( $group['controls'] as $field ) {
			$schemas[ $field['name'] ] = LazyBlocks_Field_Group_Controls::schema( $field );
		}
		return $this->summary( $id, $group ) + array(
			'definition'    => $group,
			'value_schemas' => (object) $schemas,
		);
	}

	/**
	 * Describe a field group for discovery.
	 *
	 * @param int|string $id    Database post ID or PHP identifier.
	 * @param array      $group Definition.
	 * @return array
	 */
	private function summary( $id, $group ) {
		return array(
			'id'         => $id,
			'title'      => $group['title'],
			'status'     => $group['active'] ? 'enabled' : 'disabled',
			'source'     => is_string( $id ) ? 'php' : 'database',
			'post_types' => $group['post_types'],
			'fields'     => array_map(
				static fn( $field ) => array(
					'key'       => $field['name'],
					'label'     => $field['label'],
					'type'      => $field['type'],
					'placement' => $field['location'],
				),
				$group['controls']
			),
		);
	}

	/**
	 * Create a field group using the editor's definition endpoint.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public function create_group( $input ) {
		return $this->save_group( $input['definition'] + array( 'version' => LazyBlocks_Field_Groups::VERSION ) );
	}

	/**
	 * Replace the supplied definition settings.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public function update_group( $input ) {
		if ( isset( $input['group_id'] ) ) {
			return $this->code_write_error( $input['group_id'] );
		}
		$id    = (int) $input['id'];
		$group = $this->get_group( $input );
		if ( is_wp_error( $group ) ) {
			return $group;
		}
		return $this->save_group( $input['definition'] + $group['definition'], $id, array_key_exists( 'active', $input['definition'] ) );
	}

	/**
	 * Save a definition through the editor REST route and reload the field registrations.
	 *
	 * @param array $definition Proposed definition.
	 * @param int   $id         Database post ID or zero for a new group.
	 * @param bool  $set_status Whether the caller specified a new status.
	 * @return array|WP_Error
	 */
	private function save_group( $definition, $id = 0, $set_status = true ) {
		$route   = '/wp/v2/' . LazyBlocks_Field_Groups::POST_TYPE . ( $id ? '/' . $id : '' );
		$request = new WP_REST_Request( 'POST', $route );
		$params  = array(
			'title' => $definition['title'],
			'meta'  => array( LazyBlocks_Field_Groups::META_KEY => wp_json_encode( $definition ) ),
		);
		if ( $set_status ) {
			$params['status'] = rest_sanitize_boolean( $definition['active'] ?? true ) ? 'publish' : 'draft';
		}
		$request->set_body_params( $params );
		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			return $response->as_error();
		}

		$this->groups->clear_database_groups();
		$this->groups->register_values();
		return $this->get_group( array( 'id' => (int) $response->get_data()['id'] ) );
	}

	/**
	 * Move a field group to the trash without deleting post meta values.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public function delete_group( $input ) {
		if ( isset( $input['group_id'] ) ) {
			return $this->code_write_error( $input['group_id'] );
		}
		$id = (int) $input['id'];
		if ( ! isset( $this->groups->database_groups()[ $id ] ) ) {
			return $this->not_found();
		}
		if ( ! current_user_can( 'delete_post', $id ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You cannot trash this field group.', 'lazy-blocks' ), array( 'status' => rest_authorization_required_code() ) );
		}
		if ( 'trash' !== get_post_status( $id ) ) {
			if ( EMPTY_TRASH_DAYS <= 0 ) {
				return new WP_Error( 'rest_trash_not_supported', __( 'WordPress trash is disabled for this site.', 'lazy-blocks' ), array( 'status' => 501 ) );
			}
			$response = rest_do_request( new WP_REST_Request( 'DELETE', '/wp/v2/' . LazyBlocks_Field_Groups::POST_TYPE . '/' . $id ) );
			if ( $response->is_error() ) {
				return $response->as_error();
			}
			$this->groups->clear_database_groups();
			$this->groups->register_values();
		}
		return array(
			'id'     => $id,
			'status' => 'trash',
		);
	}

	/**
	 * Return the error for a missing group.
	 *
	 * @return WP_Error
	 */
	private function not_found() {
		return new WP_Error( 'lzb_field_group_not_found', __( 'Field group not found.', 'lazy-blocks' ), array( 'status' => 404 ) );
	}

	/**
	 * Reject writes to definitions owned by PHP.
	 *
	 * @param string $id PHP group identifier.
	 * @return WP_Error
	 */
	private function code_write_error( $id ) {
		if ( ! isset( $this->groups->code_groups()[ $id ] ) ) {
			return $this->not_found();
		}
		return new WP_Error( 'lzb_field_group_readonly', __( 'This field group is registered in PHP. Edit or remove its add_field_group() call in the theme or plugin that defines it.', 'lazy-blocks' ), array( 'status' => 403 ) );
	}

	/**
	 * Check that the caller may edit the target post.
	 *
	 * @param array $input Ability input.
	 * @return bool
	 */
	public function post_permission( $input ) {
		return current_user_can( 'edit_post', (int) $input['post_id'] );
	}

	/**
	 * Read the active post field values the caller can edit.
	 *
	 * @param array $input Ability input.
	 * @return array
	 */
	public function get_post_fields( $input ) {
		$id      = (int) $input['post_id'];
		$fields  = array_filter( $this->post_field_controls( $id ), static fn( $key ) => current_user_can( 'edit_post_meta', $id, $key ), ARRAY_FILTER_USE_KEY );
		$meta    = $this->post_meta( $id, $fields );
		$request = new WP_REST_Request( 'GET', rest_get_route_for_post( $id ) );
		$request->set_query_params( array( 'context' => 'edit' ) );
		$request->set_url_params( array( 'id' => $id ) );
		return array(
			'post_id' => $id,
			'values'  => (object) $meta->get_value( $id, $request ),
		);
	}

	/**
	 * Check all supplied keys and values before handing the update to core.
	 *
	 * @param array $input Ability input.
	 * @return array|WP_Error
	 */
	public function update_post_fields( $input ) {
		$id      = (int) $input['post_id'];
		$type    = get_post_type( $id );
		$fields  = $this->post_field_controls( $id );
		$meta    = $this->post_meta( $id, $fields );
		$schemas = $meta->get_field_schema()['properties'];
		$values  = (array) $input['values'];
		foreach ( $values as $key => $value ) {
			if ( ! isset( $schemas[ $key ] ) ) {
				return new WP_Error(
					'lzb_unknown_post_field',
					sprintf(
						/* translators: %s: post meta key. */
						__( 'The field “%s” does not belong to an active field group for this post.', 'lazy-blocks' ),
						$key
					),
					array( 'status' => 400 )
				);
			}
			if ( ! current_user_can( null === $value ? 'delete_post_meta' : 'edit_post_meta', $id, $key ) ) {
				return new WP_Error(
					'rest_cannot_update',
					sprintf(
						/* translators: %s: post meta key. */
						__( 'You cannot update the field “%s”.', 'lazy-blocks' ),
						$key
					),
					array( 'status' => rest_authorization_required_code() )
				);
			}
			if ( null === $value ) {
				if ( ! metadata_exists( 'post', $id, $key ) ) {
					unset( $values[ $key ] );
					continue;
				}
				$current = get_post_meta( $id, $key, true );
				if ( 'boolean' === $schemas[ $key ]['type'] && '' === $current ) {
					continue;
				}
				if ( is_wp_error( rest_validate_value_from_schema( $current, $schemas[ $key ] ) ) ) {
					return new WP_Error(
						'rest_invalid_stored_value',
						sprintf(
							/* translators: %s: post meta key. */
							__( 'The stored value for “%s” does not match its registered type and cannot be reset.', 'lazy-blocks' ),
							$key
						),
						array( 'status' => 500 )
					);
				}
				continue;
			}

			$valid = LazyBlocks_Field_Group_Controls::validate_value( $value, $schemas[ $key ], $fields[ $key ], 'values.' . $key );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
			$typed = rest_sanitize_value_from_schema( $value, $schemas[ $key ], 'values.' . $key );
			if ( is_wp_error( $typed ) ) {
				return $typed;
			}
			$sanitized = sanitize_meta( $key, $typed, 'post', $type );
			if ( is_wp_error( $sanitized ) ) {
				return $sanitized;
			}
		}

		$changed = $this->write_post_fields( $id, $meta, $values );
		if ( is_wp_error( $changed ) ) {
			return $changed;
		}
		if ( $changed && post_type_supports( $type, 'revisions' ) && array_intersect( $changed, wp_post_revision_meta_keys( $type ) ) ) {
			wp_save_post_revision( $id );
		}

		return $this->get_post_fields( $input );
	}

	/**
	 * Write the validated batch and restore changed rows on a write failure.
	 *
	 * @param int                      $id     Post ID.
	 * @param WP_REST_Post_Meta_Fields $meta   REST meta handler.
	 * @param array                    $values Values by meta key.
	 * @return array|WP_Error Changed meta keys, or the write error.
	 */
	private function write_post_fields( $id, $meta, $values ) {
		$changes = array();
		$error   = null;
		foreach ( $values as $key => $value ) {
			$before = $this->post_meta_rows( $id, $key );
			if ( is_wp_error( $before ) ) {
				$error = $before;
				break;
			}
			try {
				$result = null === $value ? $meta->reset_value( $id, $key ) : $this->write_post_field( $meta, $id, $key, $value );
			} catch ( Throwable $exception ) {
				$result = new WP_Error( 'rest_meta_database_error', __( 'A post field failed during the write.', 'lazy-blocks' ), array( 'status' => 500 ) );
			}
			$after = $this->post_meta_rows( $id, $key );
			if ( $before !== $after ) {
				$changes[ $key ] = array( $before, $after );
			}
			if ( is_wp_error( $result ) || is_wp_error( $after ) ) {
				$error = is_wp_error( $result ) ? $result : $after;
				break;
			}
		}

		if ( is_wp_error( $error ) ) {
			if ( $changes && ! $this->restore_post_meta_rows( $id, $changes ) ) {
				return new WP_Error(
					'lzb_post_fields_rollback_failed',
					__( 'Some post fields could not be restored after the failed update.', 'lazy-blocks' ),
					array(
						'status' => 500,
						'cause'  => $error->get_error_code(),
					)
				);
			}
			return $error;
		}
		return array_keys( $changes );
	}

	/**
	 * Reject sanitizer errors that arise only when core re-runs the sanitizer.
	 *
	 * @param WP_REST_Post_Meta_Fields $meta  REST meta handler.
	 * @param int                      $id    Post ID.
	 * @param string                   $key   Meta key.
	 * @param mixed                    $value Submitted value.
	 * @return null|WP_Error
	 */
	private function write_post_field( $meta, $id, $key, $value ) {
		$error  = null;
		$reject = static function ( $check, $post_id, $meta_key, $sanitized ) use ( $id, $key, &$error ) {
			if ( $id === $post_id && $key === $meta_key && is_wp_error( $sanitized ) ) {
				$error = $sanitized;
				return false;
			}
			return $check;
		};

		add_filter( 'update_post_metadata', $reject, PHP_INT_MAX, 4 );
		add_filter( 'add_post_metadata', $reject, PHP_INT_MAX, 4 );
		try {
			$result = $meta->update_value( array( $key => $value ), $id );
		} finally {
			remove_filter( 'update_post_metadata', $reject, PHP_INT_MAX );
			remove_filter( 'add_post_metadata', $reject, PHP_INT_MAX );
		}
		return $error ?? $result;
	}

	/**
	 * Snapshot the stored rows so rollback preserves IDs and original values.
	 *
	 * @param int    $id  Post ID.
	 * @param string $key Meta key.
	 * @return array|WP_Error Rows keyed by meta ID.
	 */
	private function post_meta_rows( $id, $key ) {
		global $wpdb;

		// Read the actual rows, bypassing cache and get_post_metadata filters.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT meta_id, meta_key, meta_value FROM %i WHERE post_id = %d AND meta_key = %s ORDER BY meta_id', $wpdb->postmeta, $id, $key ), ARRAY_A );
		if ( $wpdb->last_error ) {
			return new WP_Error( 'rest_meta_database_error', __( 'Could not read the stored post field.', 'lazy-blocks' ), array( 'status' => 500 ) );
		}
		return array_column( $rows, null, 'meta_id' );
	}

	/**
	 * Restore the raw rows, retaining newer values if another writer changed them.
	 *
	 * @param int   $id      Post ID.
	 * @param array $changes Before and after rows for each attempted write.
	 * @return bool Whether all affected rows were restored.
	 */
	private function restore_post_meta_rows( $id, $changes ) {
		global $wpdb;

		$restored = true;
		foreach ( array_reverse( $changes, true ) as $key => list( $before, $after ) ) {
			$current = $this->post_meta_rows( $id, $key );
			if ( $current === $before ) {
				continue;
			}
			if ( is_wp_error( $current ) || $current !== $after ) {
				$restored = false;
				continue;
			}
			foreach ( $after as $meta_id => $row ) {
				$original = $before[ $meta_id ] ?? null;
				if ( $original === $row ) {
					continue;
				}
				$where = $row + array( 'post_id' => $id );
				// Restore stored data without re-running the sanitizer or refused write.
				// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				if ( $original ) {
					$wpdb->update( $wpdb->postmeta, $original, $where );
				} else {
					$wpdb->delete( $wpdb->postmeta, $where );
				}
				// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			}
			foreach ( array_diff_key( $before, $after ) as $row ) {
				// Preserve the IDs of rows deleted by a reset.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->insert( $wpdb->postmeta, $row + array( 'post_id' => $id ) );
			}
			$restored = $restored && $before === $this->post_meta_rows( $id, $key );
		}
		wp_cache_delete( $id, 'post_meta' );
		return $restored;
	}

	/**
	 * Get controls in active field groups by meta key.
	 *
	 * @param int $id Post ID.
	 * @return array
	 */
	private function post_field_controls( $id ) {
		rest_get_server();

		$fields = array();
		foreach ( $this->groups->groups_for( get_post_type( $id ) ) as $group ) {
			foreach ( $group['controls'] as $field ) {
				$fields[ $field['name'] ] = $field;
			}
		}
		return $fields;
	}

	/**
	 * Use core's REST meta methods for active field group keys.
	 *
	 * @param int   $id     Post ID.
	 * @param array $fields Active controls by meta key.
	 * @return WP_REST_Post_Meta_Fields
	 */
	private function post_meta( $id, $fields ) {
		return new class( get_post_type( $id ), $fields ) extends WP_REST_Post_Meta_Fields {
			/**
			 * Keys supplied by active field groups.
			 *
			 * @var array
			 */
			private $keys;

			/**
			 * Limit REST meta handling to the active keys.
			 *
			 * @param string $type Post type.
			 * @param array  $keys Active keys.
			 */
			public function __construct( $type, $keys ) {
				parent::__construct( $type );
				$this->keys = $keys;
			}

			/**
			 * Get the registered REST meta for active field groups.
			 *
			 * @return array
			 */
			protected function get_registered_fields() {
				return array_filter(
					array_intersect_key( parent::get_registered_fields(), $this->keys ),
					static fn( $field, $key ) => $field['name'] === $key,
					ARRAY_FILTER_USE_BOTH
				);
			}

			/**
			 * Delete a value that the batch has checked for reset.
			 *
			 * @param int    $id  Post ID.
			 * @param string $key Meta key.
			 * @return true|WP_Error
			 */
			public function reset_value( $id, $key ) {
				return $this->delete_meta_value( $id, $key, $key );
			}
		};
	}
}
