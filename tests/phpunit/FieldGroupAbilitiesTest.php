<?php
/**
 * Field group definitions and post values through the WordPress Abilities API.
 */

class FieldGroupAbilitiesTest extends WP_UnitTestCase {
	private $groups;
	private $admin;

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API needs WordPress 6.9 or later.' );
		}

		lazyblocks()->blocks()->register_post_type();
		lazyblocks()->blocks()->sync_role_caps();
		$this->groups = lazyblocks()->field_groups();
		$this->groups->register_post_type();
		$this->groups->clear_database_groups();
		$this->groups->register_values();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
	}

	public function tear_down() {
		wp_set_current_user( 0 );
		parent::tear_down();
		if ( $this->groups ) {
			$this->groups->clear_database_groups();
			$this->groups->register_values();
		}
	}

	private function definition( $id = 'book-metadata', $name = 'ability_isbn' ) {
		return array(
			'id'         => $id,
			'title'      => 'Book metadata',
			'post_types' => array( 'post' ),
			'controls'   => array(
				array(
					'id'       => 'isbn',
					'name'     => $name,
					'label'    => 'ISBN',
					'type'     => 'text',
					'location' => 'document',
					'required' => 'true',
				),
			),
		);
	}

	private function definition_with_number() {
		$definition = $this->definition();
		$definition['controls'][] = array(
			'id'       => 'rating',
			'name'     => 'ability_rating',
			'type'     => 'number',
			'location' => 'document',
			'min'      => 0,
			'max'      => 10,
		);
		return $definition;
	}

	private function execute( $name, $input = null ) {
		return wp_get_ability( 'lazy-blocks/' . $name )->execute( $input );
	}

	private function create_group( $definition = null ) {
		$result = $this->execute( 'create-field-group', array( 'definition' => $definition ?? $this->definition() ) );
		$this->assertNotWPError( $result );
		return $result;
	}

	private function register_code_group( $definition ) {
		$groups = new ReflectionProperty( LazyBlocks_Field_Groups::class, 'code_groups' );
		$stored = $groups->getValue( $this->groups );
		$this->assertSame( $definition['id'], lazyblocks()->add_field_group( $definition + array( 'version' => 1 ) ) );
		return fn() => $groups->setValue( $this->groups, $stored );
	}

	public function test_every_ability_exposes_mcp_and_rest_with_annotations() {
		$annotations = array(
			'list-field-groups'   => array( true, false, true ),
			'get-field-group'     => array( true, false, true ),
			'create-field-group'  => array( false, false, false ),
			'update-field-group'  => array( false, true, false ),
			'delete-field-group'  => array( false, true, true ),
			'get-post-fields'     => array( true, false, true ),
			'update-post-fields'  => array( false, true, false ),
		);
		foreach ( $annotations as $name => $flags ) {
			$ability = wp_get_ability( 'lazy-blocks/' . $name );
			$this->assertInstanceOf( WP_Ability::class, $ability );
			$this->assertSame( 'lazy-blocks', $ability->get_category() );
			$this->assertTrue( $ability->get_meta_item( 'mcp' )['public'] );
			$this->assertTrue( $ability->get_meta_item( 'show_in_rest' ) );
			$this->assertSame( array_combine( array( 'readonly', 'destructive', 'idempotent' ), $flags ), $ability->get_meta_item( 'annotations' ) );
			$this->assertSame( 'object', $ability->get_input_schema()['type'] );
			$this->assertSame( 'object', $ability->get_output_schema()['type'] );
		}
	}

	public function test_list_and_get_describe_a_php_group_and_its_value_schema() {
		$restore = $this->register_code_group( $this->definition( '123', 'ability_code_isbn' ) );
		try {
			$summary = array(
				'id'         => '123',
				'title'      => 'Book metadata',
				'status'     => 'enabled',
				'source'     => 'php',
				'post_types' => array( 'post' ),
				'fields'     => array(
					array(
						'key'       => 'ability_code_isbn',
						'label'     => 'ISBN',
						'type'      => 'text',
						'placement' => 'document',
					),
				),
			);
			$this->assertContains( $summary, $this->execute( 'list-field-groups' )['field_groups'] );
			$group = $this->execute( 'get-field-group', array( 'group_id' => '123' ) );
			$this->assertNotWPError( $group );
			$this->assertSame( $summary, array_intersect_key( $group, $summary ) );
			$this->assertSame( '123', $group['definition']['id'] );
			$this->assertSame( 'true', $group['definition']['controls'][0]['required'] );
			$this->assertSame( array( 'ability_code_isbn' => array( 'type' => 'string' ) ), (array) $group['value_schemas'] );
		} finally {
			$restore();
		}
	}

	public function test_create_then_get_through_abilities_rest_round_trips_the_definition() {
		$request = new WP_REST_Request( 'POST', '/wp-abilities/v1/abilities/lazy-blocks/create-field-group/run' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'input' => array( 'definition' => $this->definition() ) ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$created = $response->get_data();
		$this->assertSame( 'database', $created['source'] );
		$this->assertSame( 'enabled', $created['status'] );
		$this->assertSame( 1, $created['definition']['version'] );
		$this->assertSame( 'book-metadata', $created['definition']['id'] );

		clean_post_cache( $created['id'] );
		$this->groups->clear_database_groups();

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/lazy-blocks/get-field-group/run' );
		$request->set_query_params( array( 'input' => array( 'id' => (string) $created['id'] ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$loaded = $response->get_data();
		$this->assertSame( $created['id'], $loaded['id'] );
		$this->assertSame( $created['definition'], $loaded['definition'] );
		$this->assertSame( array( 'ability_isbn' => array( 'type' => 'string' ) ), (array) $loaded['value_schemas'] );
	}

	public function test_a_database_definition_with_identifier_zero_can_be_read() {
		$created = $this->create_group( $this->definition( '0' ) );
		$this->groups->clear_database_groups();
		$loaded = $this->execute( 'get-field-group', array( 'id' => $created['id'] ) );
		$this->assertNotWPError( $loaded );
		$this->assertSame( '0', $loaded['definition']['id'] );
	}

	public function test_update_replaces_the_whole_controls_list() {
		$group   = $this->create_group();
		$updated = $this->execute(
			'update-field-group',
			array(
				'id'         => $group['id'],
				'definition' => array( 'controls' => $this->definition( 'book-metadata', 'ability_new_isbn' )['controls'] ),
			)
		);

		$this->assertWPError( $updated );
		$this->assertSame( 'The saved key “ability_isbn” cannot change its name or value format. Add a new control with a new key.', $updated->get_error_message() );

		$updated = $this->execute(
			'update-field-group',
			array(
				'id'         => $group['id'],
				'definition' => array( 'controls' => array() ),
			)
		);
		$this->assertNotWPError( $updated );
		$this->assertSame( array(), $updated['definition']['controls'] );
		$this->assertSame( 'Book metadata', $updated['title'] );
		$this->assertSame( array(), (array) $updated['value_schemas'] );
	}

	public function test_create_rejects_a_key_conflict_with_the_builders_error() {
		$this->create_group();
		$definition = $this->definition( 'duplicate-key' ) + array( 'version' => 1 );
		$request    = new WP_REST_Request( 'POST', '/wp/v2/lzb_field_group' );
		$request->set_body_params(
			array(
				'status' => 'publish',
				'title'  => $definition['title'],
				'meta'   => array( '_lzb_field_group' => wp_json_encode( $definition ) ),
			)
		);
		$builder = rest_do_request( $request )->as_error();

		$result = $this->execute( 'create-field-group', array( 'definition' => $definition ) );
		$this->assertWPError( $result );
		$this->assertSame( 'lzb_field_group_definition', $result->get_error_code() );
		$this->assertSame( 'The meta key “ability_isbn” is already used by another field group, block, or registration. Choose a different key or connect to a compatible registered key.', $result->get_error_message() );
		$this->assertSame( $builder->get_error_message(), $result->get_error_message() );
	}

	public function test_refresh_preserves_a_replaced_meta_registration() {
		global $wp_rest_server;

		$this->create_group();
		$post_id = self::factory()->post->create( array( 'post_author' => $this->admin ) );
		update_post_meta( $post_id, 'ability_isbn', 'private' );

		$server         = $wp_rest_server;
		$wp_rest_server = null;
		$replace        = static fn() => register_post_meta(
			'post',
			'ability_isbn',
			array(
				'type'              => 'string',
				'single'            => true,
				'show_in_rest'      => true,
				'auth_callback'     => '__return_false',
				'sanitize_callback' => static fn( $value ) => 'external:' . $value,
			)
		);
		add_action( 'rest_api_init', $replace, 99 );

		try {
			$read = $this->execute( 'get-post-fields', array( 'post_id' => $post_id ) );
			$this->assertSame( array(), (array) $read['values'] );

			$this->create_group( $this->definition( 'another-group', 'ability_another_key' ) );
			$registered = get_registered_meta_keys( 'post', 'post' )['ability_isbn'];
			$this->assertSame( '__return_false', $registered['auth_callback'] );
			$this->assertFalse( current_user_can( 'edit_post_meta', $post_id, 'ability_isbn' ) );
			update_post_meta( $post_id, 'ability_isbn', '<b>value</b>' );
			$this->assertSame( 'external:<b>value</b>', get_post_meta( $post_id, 'ability_isbn', true ) );
		} finally {
			remove_action( 'rest_api_init', $replace, 99 );
			$wp_rest_server = $server;
			unregister_post_meta( 'post', 'ability_isbn' );
		}
	}

	public function test_create_rejects_a_key_registered_after_field_groups_loaded() {
		register_post_meta(
			'post',
			'ability_late_isbn',
			array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => true,
				'auth_callback' => '__return_false',
			)
		);

		try {
			$result = $this->execute( 'create-field-group', array( 'definition' => $this->definition( 'late-key', 'ability_late_isbn' ) ) );
			$this->assertWPError( $result );
			$this->assertSame( 'lzb_field_group_definition', $result->get_error_code() );
			$this->assertSame( 'The meta key “ability_late_isbn” is already used by another field group, block, or registration. Choose a different key or connect to a compatible registered key.', $result->get_error_message() );
			$this->assertSame( array(), $this->execute( 'list-field-groups' )['field_groups'] );
		} finally {
			unregister_post_meta( 'post', 'ability_late_isbn' );
		}
	}

	public function test_update_and_delete_refuse_a_php_group() {
		$restore = $this->register_code_group( $this->definition( 'php-managed', 'ability_php_isbn' ) );
		try {
			$update = $this->execute( 'update-field-group', array( 'group_id' => 'php-managed', 'definition' => array( 'title' => 'Changed' ) ) );
			$delete = $this->execute( 'delete-field-group', array( 'group_id' => 'php-managed' ) );
			foreach ( array( $update, $delete ) as $result ) {
				$this->assertWPError( $result );
				$this->assertSame( 'lzb_field_group_readonly', $result->get_error_code() );
				$this->assertSame( 'This field group is registered in PHP. Edit or remove its add_field_group() call in the theme or plugin that defines it.', $result->get_error_message() );
			}
			$this->assertSame( 'Book metadata', $this->execute( 'get-field-group', array( 'group_id' => 'php-managed' ) )['title'] );
		} finally {
			$restore();
		}
	}

	public function test_delete_moves_the_group_to_trash_and_keeps_stored_values() {
		$group_id = $this->create_group()['id'];
		$post_id  = self::factory()->post->create( array( 'post_author' => $this->admin ) );
		update_post_meta( $post_id, 'ability_isbn', '123456' );

		$input = array( 'id' => $group_id );
		$this->assertSame( array( 'id' => $group_id, 'status' => 'trash' ), $this->execute( 'delete-field-group', $input ) );
		$this->assertSame( array( 'id' => $group_id, 'status' => 'trash' ), $this->execute( 'delete-field-group', $input ) );
		$this->assertSame( 'trash', get_post_status( $group_id ) );
		$this->assertSame( '123456', get_post_meta( $post_id, 'ability_isbn', true ) );
		$this->assertSame( array(), (array) $this->execute( 'get-post-fields', array( 'post_id' => $post_id ) )['values'] );
	}

	public function test_definitions_require_field_group_management_access() {
		$group = $this->create_group();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$result = $this->execute( 'get-field-group', array( 'id' => $group['id'] ) );
		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
	}

	public function test_definition_reads_hide_groups_the_caller_cannot_edit() {
		$hidden  = $this->create_group();
		$visible = $this->create_group( $this->definition( 'visible-group', 'ability_visible_isbn' ) );
		$edit_group = get_post_type_object( 'lzb_field_group' )->cap->edit_post;
		$deny       = static function ( $caps, $cap, $user_id, $args ) use ( $hidden, $edit_group ) {
			return in_array( $cap, array( 'edit_post', $edit_group ), true ) && $hidden['id'] === ( $args[0] ?? null ) ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $deny, 10, 4 );

		try {
			$this->assertTrue( current_user_can( 'edit_lazyblocks' ) );
			$this->assertFalse( current_user_can( 'edit_post', $hidden['id'] ) );
			$list = $this->execute( 'list-field-groups' );
			$this->assertSame( array( $visible['id'] ), array_column( $list['field_groups'], 'id' ) );
			$result = $this->execute( 'get-field-group', array( 'id' => $hidden['id'] ) );
			$this->assertWPError( $result );
			$this->assertSame( 'lzb_field_group_not_found', $result->get_error_code() );
		} finally {
			remove_filter( 'map_meta_cap', $deny, 10 );
		}
	}

	public function test_post_fields_require_access_to_edit_the_target_post() {
		$this->create_group();
		$post_id = self::factory()->post->create( array( 'post_author' => $this->admin ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$read  = $this->execute( 'get-post-fields', array( 'post_id' => $post_id ) );
		$write = $this->execute( 'update-post-fields', array( 'post_id' => $post_id, 'values' => array( 'ability_isbn' => 'denied' ) ) );
		$this->assertWPError( $read );
		$this->assertWPError( $write );
		$this->assertSame( 'ability_invalid_permissions', $read->get_error_code() );
		$this->assertSame( 'ability_invalid_permissions', $write->get_error_code() );
		$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_isbn' ) );
	}

	public function test_post_fields_obey_existing_meta_authentication() {
		register_post_meta(
			'post',
			'ability_private_isbn',
			array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => true,
				'auth_callback' => '__return_false',
			)
		);
		try {
			$this->groups->register_values();
			$definition = $this->definition( 'existing-field', 'ability_private_isbn' );
			$definition['controls'][0]['existing_meta'] = true;
			$this->create_group( $definition );
			$post_id = self::factory()->post->create( array( 'post_author' => $this->admin ) );
			update_post_meta( $post_id, 'ability_private_isbn', 'private' );

			$read = $this->execute( 'get-post-fields', array( 'post_id' => $post_id ) );
			$this->assertSame( array(), (array) $read['values'] );
			$write = $this->execute( 'update-post-fields', array( 'post_id' => $post_id, 'values' => array( 'ability_private_isbn' => 'denied' ) ) );
			$this->assertWPError( $write );
			$this->assertSame( 'rest_cannot_update', $write->get_error_code() );
			$this->assertSame( 'private', get_post_meta( $post_id, 'ability_private_isbn', true ) );
		} finally {
			unregister_post_meta( 'post', 'ability_private_isbn' );
		}
	}

	public function test_update_post_fields_uses_the_registered_sanitizer_and_reads_back_the_value() {
		$this->create_group();
		$author  = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id = self::factory()->post->create( array( 'post_author' => $author ) );
		wp_set_current_user( $author );
		$result = $this->execute( 'update-post-fields', array( 'post_id' => $post_id, 'values' => array( 'ability_isbn' => '  <i>9780123456789</i>  ' ) ) );
		$this->assertNotWPError( $result );
		$this->assertSame( $post_id, $result['post_id'] );
		$this->assertSame( array( 'ability_isbn' => '9780123456789' ), (array) $result['values'] );
		$this->assertSame( '9780123456789', get_post_meta( $post_id, 'ability_isbn', true ) );

		$loaded = $this->execute( 'get-post-fields', array( 'post_id' => $post_id ) );
		$this->assertSame( array( 'ability_isbn' => '9780123456789' ), (array) $loaded['values'] );
	}

	public function test_update_post_fields_rejects_an_unknown_key_before_writing_other_values() {
		$this->create_group();
		$post_id = self::factory()->post->create( array( 'post_author' => $this->admin ) );
		$result  = $this->execute(
			'update-post-fields',
			array(
				'post_id' => $post_id,
				'values'  => array(
					'ability_isbn'    => '123456',
					'ability_unknown' => 'refused',
				),
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'lzb_unknown_post_field', $result->get_error_code() );
		$this->assertSame( 'The field “ability_unknown” does not belong to an active field group for this post.', $result->get_error_message() );
		$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_isbn' ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_unknown' ) );
	}

	public function test_update_post_fields_rejects_a_wrong_type() {
		$this->create_group();
		$post_id = self::factory()->post->create( array( 'post_author' => $this->admin ) );
		$result  = $this->execute( 'update-post-fields', array( 'post_id' => $post_id, 'values' => array( 'ability_isbn' => 42 ) ) );
		$this->assertWPError( $result );
		$this->assertSame( 'rest_invalid_type', $result->get_error_code() );
		$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_isbn' ) );
	}

	public function test_batch_rejects_a_sanitizer_error_before_writing_other_values() {
		$this->create_group( $this->definition_with_number() );
		$post_id = self::factory()->post->create();
		$reject  = static fn() => new WP_Error( 'rating_sanitizer_rejected', 'Rating is unavailable.' );
		add_filter( 'sanitize_post_meta_ability_rating_for_post', $reject, 11 );

		try {
			$result = $this->execute(
				'update-post-fields',
				array(
					'post_id' => $post_id,
					'values'  => array(
						'ability_isbn'   => 'new',
						'ability_rating' => 8,
					),
				)
			);
			$this->assertWPError( $result );
			$this->assertSame( 'rating_sanitizer_rejected', $result->get_error_code() );
			$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_isbn' ) );
			$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_rating' ) );
		} finally {
			remove_filter( 'sanitize_post_meta_ability_rating_for_post', $reject, 11 );
		}
	}

	public function test_batch_rolls_back_a_sanitizer_rejection_that_depends_on_an_earlier_write() {
		$this->create_group( $this->definition_with_number() );
		$post_id = self::factory()->post->create();
		$reject  = static fn( $value ) => metadata_exists( 'post', $post_id, 'ability_isbn' )
			? new WP_Error( 'rating_sanitizer_rejected', 'Rating is unavailable after the ISBN is set.' )
			: $value;
		add_filter( 'sanitize_post_meta_ability_rating_for_post', $reject, 11 );

		try {
			$result = $this->execute(
				'update-post-fields',
				array(
					'post_id' => $post_id,
					'values'  => array(
						'ability_isbn'   => 'new',
						'ability_rating' => 8,
					),
				)
			);
			$this->assertWPError( $result );
			$this->assertSame( 'rating_sanitizer_rejected', $result->get_error_code() );
			$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_isbn' ) );
			$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_rating' ) );
		} finally {
			remove_filter( 'sanitize_post_meta_ability_rating_for_post', $reject, 11 );
		}
	}

	public function test_batch_restores_original_meta_rows_when_a_later_write_fails() {
		$definition = $this->definition_with_number();
		$added      = $definition['controls'][0];
		$added['id']   = 'added';
		$added['name'] = 'ability_added';
		$changed         = $added;
		$changed['id']   = 'changed';
		$changed['name'] = 'ability_changed';
		array_splice( $definition['controls'], 1, 0, array( $added, $changed ) );
		$this->create_group( $definition );

		$post_id = self::factory()->post->create();
		$meta_id = add_post_meta( $post_id, 'ability_isbn', 'original' );
		update_post_meta( $post_id, 'ability_changed', 'previous' );
		update_post_meta( $post_id, 'ability_rating', 2 );
		$before = count( wp_get_post_revisions( $post_id ) );
		$reject = static fn( $check, $object_id, $key ) => $post_id === $object_id && 'ability_rating' === $key ? false : $check;
		$prefix = static fn( $value ) => 'sanitized:' . $value;
		add_filter( 'update_post_metadata', $reject, 10, 3 );
		add_filter( 'sanitize_post_meta_ability_changed_for_post', $prefix, 11 );

		try {
			$result = $this->execute(
				'update-post-fields',
				array(
					'post_id' => $post_id,
					'values'  => array(
						'ability_isbn'   => null,
						'ability_added'  => 'added',
						'ability_changed' => 'replacement',
						'ability_rating' => 8,
					),
				)
			);
			$this->assertWPError( $result );
			$this->assertSame( 'rest_meta_database_error', $result->get_error_code() );
			$this->assertSame( 'original', get_post_meta( $post_id, 'ability_isbn', true ) );
			$this->assertSame( 'original', get_metadata_by_mid( 'post', $meta_id )->meta_value );
			$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_added' ) );
			$this->assertSame( 'previous', get_post_meta( $post_id, 'ability_changed', true ) );
			$this->assertSame( '2', get_post_meta( $post_id, 'ability_rating', true ) );
			$this->assertCount( $before, wp_get_post_revisions( $post_id ) );
		} finally {
			remove_filter( 'update_post_metadata', $reject, 10 );
			remove_filter( 'sanitize_post_meta_ability_changed_for_post', $prefix, 11 );
		}
	}

	public function test_abilities_rest_accepts_a_json_null_reset() {
		$this->create_group();
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, 'ability_isbn', 'stored' );

		$request = new WP_REST_Request( 'POST', '/wp-abilities/v1/abilities/lazy-blocks/update-post-fields/run' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'input' => array( 'post_id' => $post_id, 'values' => array( 'ability_isbn' => null ) ) ) ) );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( '', $response->get_data()['values']->ability_isbn );
		$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_isbn' ) );
	}

	public function test_batch_reports_an_incomplete_restore_without_overwriting_a_newer_value() {
		$this->create_group( $this->definition_with_number() );
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, 'ability_isbn', 'original' );
		$reject = static function ( $check, $object_id, $key ) use ( $post_id ) {
			if ( $post_id === $object_id && 'ability_rating' === $key ) {
				update_post_meta( $post_id, 'ability_isbn', 'newer' );
				return false;
			}
			return $check;
		};
		add_filter( 'update_post_metadata', $reject, 10, 3 );

		try {
			$result = $this->execute(
				'update-post-fields',
				array(
					'post_id' => $post_id,
					'values'  => array(
						'ability_isbn'   => 'batch value',
						'ability_rating' => 8,
					),
				)
			);
			$this->assertWPError( $result );
			$this->assertSame( 'lzb_post_fields_rollback_failed', $result->get_error_code() );
			$this->assertSame( 'rest_meta_database_error', $result->get_error_data()['cause'] );
			$this->assertSame( 'newer', get_post_meta( $post_id, 'ability_isbn', true ) );
			$this->assertSame( array(), wp_get_post_revisions( $post_id ) );
		} finally {
			remove_filter( 'update_post_metadata', $reject, 10 );
		}
	}

	public function test_only_changed_revisioned_meta_creates_a_revision() {
		register_post_meta(
			'post',
			'ability_external',
			array(
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
			)
		);
		try {
			$definition = $this->definition();
			$external   = $definition['controls'][0];
			$external['id']            = 'external';
			$external['name']          = 'ability_external';
			$external['existing_meta'] = true;
			$definition['controls'][]  = $external;
			$this->create_group( $definition );

			$post_id = self::factory()->post->create();
			$result  = $this->execute( 'update-post-fields', array( 'post_id' => $post_id, 'values' => array( 'ability_external' => 'external' ) ) );
			$this->assertNotWPError( $result );
			$this->assertSame( 'external', get_post_meta( $post_id, 'ability_external', true ) );
			$this->assertSame( array(), wp_get_post_revisions( $post_id ) );

			$result = $this->execute( 'update-post-fields', array( 'post_id' => $post_id, 'values' => array( 'ability_isbn' => 'revisioned', 'ability_external' => 'new' ) ) );
			$this->assertNotWPError( $result );
			$revisions = wp_get_post_revisions( $post_id );
			$this->assertCount( 1, $revisions );
			$revision = reset( $revisions );
			$this->assertSame( 'revisioned', get_post_meta( $revision->ID, 'ability_isbn', true ) );
			$this->assertFalse( metadata_exists( 'post', $revision->ID, 'ability_external' ) );

			remove_post_type_support( 'post', 'revisions' );
			try {
				$result = $this->execute( 'update-post-fields', array( 'post_id' => $post_id, 'values' => array( 'ability_isbn' => 'without revisions' ) ) );
				$this->assertNotWPError( $result );
				$this->assertSame( 'without revisions', get_post_meta( $post_id, 'ability_isbn', true ) );
			} finally {
				add_post_type_support( 'post', 'revisions' );
			}
			$this->assertCount( 1, wp_get_post_revisions( $post_id ) );
		} finally {
			unregister_post_meta( 'post', 'ability_external' );
		}
	}

	public function test_updating_fields_preserves_a_post_scheduled_within_a_minute() {
		global $wpdb;

		$this->create_group();
		$post_id = self::factory()->post->create(
			array(
				'post_status'   => 'future',
				'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS ),
			)
		);
		$date_gmt = gmdate( 'Y-m-d H:i:s', time() + 45 );
		$date     = get_date_from_gmt( $date_gmt );
		$wpdb->update( $wpdb->posts, array( 'post_date' => $date, 'post_date_gmt' => $date_gmt ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );

		$result = $this->execute( 'update-post-fields', array( 'post_id' => $post_id, 'values' => array( 'ability_isbn' => 'scheduled' ) ) );

		$this->assertNotWPError( $result );
		$this->assertSame( 'future', get_post_status( $post_id ) );
		$this->assertSame( $date, get_post_field( 'post_date', $post_id, 'raw' ) );
		$this->assertSame( $date_gmt, get_post_field( 'post_date_gmt', $post_id, 'raw' ) );
		$this->assertSame( 'scheduled', get_post_meta( $post_id, 'ability_isbn', true ) );
	}

	public function test_updating_fields_leaves_the_entire_undated_draft_row_unchanged() {
		$this->create_group();
		$post_id = self::factory()->post->create(
			array(
				'post_status'   => 'draft',
				'post_date'     => '2025-01-02 03:04:05',
				'post_date_gmt' => '0000-00-00 00:00:00',
			)
		);
		$draft = get_post( $post_id, ARRAY_A );
		$this->assertSame( '2025-01-02 03:04:05', $draft['post_date'] );

		$result = $this->execute( 'update-post-fields', array( 'post_id' => $post_id, 'values' => array( 'ability_isbn' => 'draft' ) ) );

		$this->assertNotWPError( $result );
		$this->assertSame( $draft, get_post( $post_id, ARRAY_A ) );
		$this->assertSame( 'draft', get_post_meta( $post_id, 'ability_isbn', true ) );
	}

	public function test_updating_fields_leaves_the_global_post_unchanged() {
		$this->create_group();
		$post_id  = self::factory()->post->create();
		$previous = $GLOBALS['post'] ?? null;
		$other    = self::factory()->post->create_and_get();
		$GLOBALS['post'] = $other;

		try {
			$result = $this->execute( 'update-post-fields', array( 'post_id' => $post_id, 'values' => array( 'ability_isbn' => 'changed' ) ) );
			$this->assertNotWPError( $result );
			$this->assertSame( $other, $GLOBALS['post'] );
			$this->assertSame( $other->ID, get_the_ID() );
		} finally {
			$GLOBALS['post'] = $previous;
		}
	}

	public function test_update_post_fields_rejects_out_of_bounds_values_before_writing() {
		$this->create_group( $this->definition_with_number() );
		$post_id = self::factory()->post->create();
		$result  = $this->execute(
			'update-post-fields',
			array(
				'post_id' => $post_id,
				'values'  => array(
					'ability_isbn'   => '123456',
					'ability_rating' => 11,
				),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'lzb_field_group_value', $result->get_error_code() );
		$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_isbn' ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_rating' ) );
	}

	public function test_update_rejects_an_unchanged_number_outside_the_new_bounds() {
		$definition = $this->definition_with_number();
		$group      = $this->create_group( $definition );
		$post_id    = self::factory()->post->create();
		update_post_meta( $post_id, 'ability_rating', 8 );

		$definition['controls'][1]['max'] = 7;
		$updated = $this->execute(
			'update-field-group',
			array( 'id' => $group['id'], 'definition' => array( 'controls' => $definition['controls'] ) )
		);
		$this->assertNotWPError( $updated );

		$result = $this->execute(
			'update-post-fields',
			array(
				'post_id' => $post_id,
				'values'  => array(
					'ability_isbn'   => 'new',
					'ability_rating' => 8,
				),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'lzb_field_group_value', $result->get_error_code() );
		$this->assertSame( '8', get_post_meta( $post_id, 'ability_rating', true ) );
		$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_isbn' ) );
	}

	public function test_resetting_a_stored_false_toggle_restores_its_true_default() {
		$definition                = $this->definition();
		$definition['controls'][0] = array(
			'id'       => 'featured',
			'name'     => 'ability_featured',
			'type'     => 'toggle',
			'location' => 'document',
			'checked'  => 'true',
		);
		$this->create_group( $definition );
		$post_id = self::factory()->post->create();
		$result  = $this->execute( 'update-post-fields', array( 'post_id' => $post_id, 'values' => array( 'ability_featured' => false ) ) );
		$this->assertNotWPError( $result );
		$this->assertSame( '', get_post_meta( $post_id, 'ability_featured', true ) );
		$this->assertTrue( metadata_exists( 'post', $post_id, 'ability_featured' ) );

		$result = $this->execute( 'update-post-fields', array( 'post_id' => $post_id, 'values' => array( 'ability_featured' => null ) ) );
		$this->assertNotWPError( $result );
		$this->assertTrue( $result['values']->ability_featured );
		$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_featured' ) );
	}

	public function test_resending_the_same_value_keeps_modified_and_revision_count() {
		global $wpdb;

		$this->create_group();
		$post_id = self::factory()->post->create();
		$input   = array( 'post_id' => $post_id, 'values' => array( 'ability_isbn' => 'same' ) );
		$this->assertNotWPError( $this->execute( 'update-post-fields', $input ) );
		$modified = '2025-01-02 03:04:05';
		$wpdb->update( $wpdb->posts, array( 'post_modified' => $modified ), array( 'ID' => $post_id ) );
		clean_post_cache( $post_id );
		$before = count( wp_get_post_revisions( $post_id ) );
		add_filter( 'wp_save_post_revision_check_for_changes', '__return_false' );

		try {
			$result = $this->execute( 'update-post-fields', $input );
			$this->assertNotWPError( $result );
			$this->assertSame( 'same', get_post_meta( $post_id, 'ability_isbn', true ) );
			$this->assertSame( $modified, get_post_field( 'post_modified', $post_id, 'raw' ) );
			$this->assertCount( $before, wp_get_post_revisions( $post_id ) );
		} finally {
			remove_filter( 'wp_save_post_revision_check_for_changes', '__return_false' );
		}
	}

	public function test_update_post_fields_records_a_revision_with_each_changed_value() {
		$this->create_group();
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$before  = count( wp_get_post_revisions( $post_id ) );

		$saved = array();
		$track = static function ( $saved_id ) use ( $post_id, &$saved ) {
			if ( $saved_id === $post_id ) {
				$saved[] = get_post_meta( $post_id, 'ability_isbn', true );
			}
		};
		add_action( 'save_post', $track );
		try {
			foreach ( array( 'first', 'second' ) as $index => $value ) {
				$result = $this->execute( 'update-post-fields', array( 'post_id' => $post_id, 'values' => array( 'ability_isbn' => $value ) ) );
				$this->assertNotWPError( $result );
				$revisions = wp_get_post_revisions( $post_id );
				$this->assertCount( $before + $index + 1, $revisions );
				$this->assertSame( $value, get_post_meta( reset( $revisions )->ID, 'ability_isbn', true ) );
			}
			$this->assertSame( array(), $saved );
		} finally {
			remove_action( 'save_post', $track );
		}
	}

	public function test_resetting_an_empty_number_is_safe_to_repeat() {
		$this->create_group( $this->definition_with_number() );
		$post_id = self::factory()->post->create();
		$input   = array(
			'post_id' => $post_id,
			'values'  => array(
				'ability_isbn'   => '123456',
				'ability_rating' => null,
			),
		);
		$result = $this->execute( 'update-post-fields', $input );
		$this->assertNotWPError( $result );
		$this->assertSame( '123456', get_post_meta( $post_id, 'ability_isbn', true ) );

		$input['values'] = array( 'ability_rating' => 8 );
		$result          = $this->execute( 'update-post-fields', $input );
		$this->assertNotWPError( $result );
		$this->assertSame( '8', get_post_meta( $post_id, 'ability_rating', true ) );

		$input['values'] = array( 'ability_rating' => null );
		for ( $attempt = 0; $attempt < 2; ++$attempt ) {
			$result = $this->execute( 'update-post-fields', $input );
			$this->assertNotWPError( $result );
			$this->assertNull( $result['values']->ability_rating );
			$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_rating' ) );
		}
	}

	public function test_reset_of_invalid_stored_meta_is_rejected_before_other_values_change() {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, 'ability_rating', 'legacy text' );
		$definition = $this->definition_with_number();
		wp_insert_post(
			wp_slash(
				array(
					'post_type'   => 'lzb_field_group',
					'post_title'  => $definition['title'],
					'post_status' => 'publish',
					'meta_input'  => array( '_lzb_field_group' => wp_json_encode( $definition + array( 'version' => 1 ) ) ),
				)
			)
		);
		$this->groups->register_values();
		$result = $this->execute(
			'update-post-fields',
			array(
				'post_id' => $post_id,
				'values'  => array(
					'ability_isbn'   => '123456',
					'ability_rating' => null,
				),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'rest_invalid_stored_value', $result->get_error_code() );
		$this->assertFalse( metadata_exists( 'post', $post_id, 'ability_isbn' ) );
		$this->assertSame( 'legacy text', get_post_meta( $post_id, 'ability_rating', true ) );
	}

	public function test_post_fields_preserve_array_and_object_values_in_a_revision() {
		$definition             = $this->definition();
		$definition['controls'] = array(
			array(
				'id'       => 'tags',
				'name'     => 'ability_tags',
				'type'     => 'select',
				'multiple' => 'true',
				'location' => 'document',
			),
			array(
				'id'       => 'cover',
				'name'     => 'ability_cover',
				'type'     => 'image',
				'location' => 'document',
			),
		);
		$this->create_group( $definition );
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$values  = array(
			'ability_tags'  => array( 'fiction', 'new' ),
			'ability_cover' => array(
				'id'  => 42,
				'url' => 'https://example.test/cover.jpg',
			),
		);
		$request = new WP_REST_Request( 'POST', '/wp-abilities/v1/abilities/lazy-blocks/update-post-fields/run' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'input' => array( 'post_id' => $post_id, 'values' => $values ) ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$this->assertSame( $values, (array) $response->get_data()['values'] );

		$revisions = wp_get_post_revisions( $post_id );
		$revision  = reset( $revisions );
		$this->assertInstanceOf( WP_Post::class, $revision );
		$this->assertSame( array( 'fiction', 'new' ), get_post_meta( $revision->ID, 'ability_tags', true ) );
		$this->assertSame( array( 'id' => 42, 'url' => 'https://example.test/cover.jpg' ), get_post_meta( $revision->ID, 'ability_cover', true ) );
	}

}
