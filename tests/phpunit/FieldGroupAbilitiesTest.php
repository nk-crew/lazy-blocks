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
			'update-post-fields'  => array( false, true, true ),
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

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/lazy-blocks/get-field-group/run' );
		$request->set_query_params( array( 'input' => array( 'id' => (string) $created['id'] ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		$loaded = $response->get_data();
		$this->assertSame( $created['id'], $loaded['id'] );
		$this->assertSame( $created['definition'], $loaded['definition'] );
		$this->assertSame( array( 'ability_isbn' => array( 'type' => 'string' ) ), (array) $loaded['value_schemas'] );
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
}
