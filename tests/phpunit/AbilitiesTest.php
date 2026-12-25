<?php
/**
 * Lazy Blocks abilities (WordPress Abilities API, 6.9+).
 */
class AbilitiesTest extends WP_UnitTestCase {

	private $admin_user;
	private $editor_user;
	private $block_id;

	public function set_up() {
		parent::set_up();

		if ( ! function_exists( 'wp_register_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API needs WordPress 6.9 or later.' );
		}

		lazyblocks()->blocks()->register_post_type();

		$admin_role = get_role( 'administrator' );
		$admin_role->add_cap( 'edit_lazyblocks' );
		$admin_role->add_cap( 'edit_lazyblock' );
		$admin_role->add_cap( 'publish_lazyblocks' );
		$admin_role->add_cap( 'delete_lazyblock' );

		$this->admin_user  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->editor_user = self::factory()->user->create( array( 'role' => 'editor' ) );

		// Single site admins hold unfiltered_html, so code fields are saved.
		$this->block_id = self::factory()->post->create(
			array(
				'post_type'   => 'lazyblocks',
				'post_title'  => 'Existing Block',
				'post_status' => 'publish',
			)
		);

		wp_set_current_user( $this->admin_user );
		lazyblocks()->blocks()->save_meta_boxes(
			$this->block_id,
			array(
				'lazyblocks_slug'               => 'existing-block',
				'lazyblocks_description'        => 'Existing description',
				'lazyblocks_code_frontend_html' => '<p useBlockProps>Existing</p>',
			)
		);
		wp_set_current_user( 0 );
	}

	public function tear_down() {
		wp_set_current_user( 0 );

		parent::tear_down();
	}

	private function create_user_without_unfiltered_html() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$user->add_cap( 'unfiltered_html', false );

		return $user;
	}

	private function run_ability( $name, $input = null ) {
		$ability = wp_get_ability( $name );

		$this->assertInstanceOf( WP_Ability::class, $ability, $name . ' is not registered.' );

		return $ability->execute( $input );
	}

	private function run_ability_rest( $name, $input ) {
		$request = new WP_REST_Request( 'POST', '/wp-abilities/v1/abilities/' . $name . '/run' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'input' => $input ) ) );

		return rest_do_request( $request );
	}

	public function test_abilities_are_registered_for_rest_without_an_option() {
		foreach ( array( 'list-blocks', 'get-block', 'create-block', 'update-block', 'list-controls', 'render-block', 'delete-block', 'create-block-from-description' ) as $name ) {
			$ability = wp_get_ability( 'lazy-blocks/' . $name );

			$this->assertInstanceOf( WP_Ability::class, $ability, $name );
			$this->assertSame( 'lazy-blocks', $ability->get_category() );
			$this->assertTrue( $ability->get_meta_item( 'show_in_rest' ) );
			$this->assertTrue( $ability->get_meta_item( 'mcp' )['public'] );
		}

		$this->assertTrue( wp_get_ability( 'lazy-blocks/get-block' )->get_meta_item( 'annotations' )['readonly'] );
		$this->assertTrue( wp_get_ability( 'lazy-blocks/update-block' )->get_meta_item( 'annotations' )['destructive'] );
		$this->assertTrue( wp_get_ability( 'lazy-blocks/delete-block' )->get_meta_item( 'annotations' )['destructive'] );
	}

	public function test_user_without_edit_lazyblocks_is_refused() {
		wp_set_current_user( $this->editor_user );

		$count_before = (int) wp_count_posts( 'lazyblocks' )->publish;

		$result = $this->run_ability( 'lazy-blocks/get-block', array( 'id' => $this->block_id ) );
		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );

		$result = $this->run_ability( 'lazy-blocks/create-block', array( 'title' => 'Refused Block' ) );
		$this->assertWPError( $result );
		wp_cache_flush();
		$this->assertSame( $count_before, (int) wp_count_posts( 'lazyblocks' )->publish );

		$result = $this->run_ability(
			'lazy-blocks/update-block',
			array(
				'id'   => $this->block_id,
				'data' => array( 'description' => 'Changed' ),
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'Existing description', get_post_meta( $this->block_id, 'lazyblocks_description', true ) );
	}

	public function test_list_and_get_return_builder_data() {
		wp_set_current_user( $this->admin_user );

		$list = $this->run_ability( 'lazy-blocks/list-blocks' );
		$this->assertNotWPError( $list );
		$this->assertContains(
			array(
				'id'          => $this->block_id,
				'title'       => 'Existing Block',
				'status'      => 'publish',
				'slug'        => 'existing-block',
				'category'    => 'text',
				'description' => 'Existing description',
				'controls'    => array(),
				'source'      => 'database',
			),
			$list['blocks']
		);

		$block = $this->run_ability( 'lazy-blocks/get-block', array( 'id' => $this->block_id ) );
		$this->assertNotWPError( $block );
		$this->assertSame( $this->block_id, $block['id'] );
		$this->assertSame( 'Existing Block', $block['title'] );
		$this->assertSame( 'existing-block', $block['data']['slug'] );
		$this->assertSame( '<p useBlockProps>Existing</p>', $block['data']['code_frontend_html'] );
		// Unset keys come back with builder defaults.
		$this->assertSame( 'text', $block['data']['category'] );
		$this->assertFalse( $block['data']['supports_border'] );

		$missing = $this->run_ability( 'lazy-blocks/get-block', array( 'id' => self::factory()->post->create() ) );
		$this->assertWPError( $missing );
		$this->assertSame( 'lazy_blocks_block_not_found', $missing->get_error_code() );
	}

	public function test_database_blocks_require_edit_permission_for_that_post() {
		wp_set_current_user( $this->admin_user );
		$visible = self::factory()->post->create(
			array( 'post_type' => 'lazyblocks', 'post_status' => 'publish', 'post_title' => 'Editable block' )
		);
		$hidden = $this->block_id;
		$restrict = static function ( $caps, $cap, $user_id, $args ) use ( $hidden ) {
			return 'edit_lazyblock' === $cap && $hidden === ( $args[0] ?? null ) ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $restrict, 10, 4 );
		try {
			$list = $this->run_ability( 'lazy-blocks/list-blocks' );
			$this->assertNotWPError( $list );
			$this->assertSame( array( $visible ), array_column( $list['blocks'], 'id' ) );

			foreach ( array( array( 'id' => $hidden ), array( 'slug' => 'existing-block' ) ) as $selector ) {
				$result = $this->run_ability( 'lazy-blocks/get-block', $selector );
				$this->assertWPError( $result );
				$this->assertSame( 'lazy_blocks_read_forbidden', $result->get_error_code() );
				$this->assertSame( 403, $result->get_error_data()['status'] );
			}
		} finally {
			remove_filter( 'map_meta_cap', $restrict, 10 );
		}
	}

	public function test_list_omits_code_blocks_shadowed_by_the_active_database_definition() {
		wp_set_current_user( $this->admin_user );
		$name = 'lazyblock/existing-block';
		lazyblocks()->add_block( array( 'slug' => $name, 'title' => 'Shadowed code block' ) );
		try {
			$list = $this->run_ability( 'lazy-blocks/list-blocks' );
			$this->assertNotWPError( $list );
			$this->assertSame( array( 'Existing Block' ), array_column( $list['blocks'], 'title' ) );

			$block = $this->run_ability( 'lazy-blocks/get-block', array( 'slug' => $list['blocks'][0]['slug'] ) );
			$this->assertNotWPError( $block );
			$this->assertSame( $this->block_id, $block['id'] );
			$this->assertSame( 'database', $block['source'] );
		} finally {
			lazyblocks()->blocks()->remove_block( $name );
		}
	}

	public function test_minimal_code_block_has_a_string_title_and_default_fields() {
		wp_set_current_user( $this->admin_user );
		$name = 'lazyblock/minimal-ability-code-fixture';
		lazyblocks()->add_block( array( 'slug' => $name ) );
		try {
			$list = $this->run_ability( 'lazy-blocks/list-blocks' );
			$this->assertNotWPError( $list );
			$expected = array(
				'title'       => '',
				'status'      => 'publish',
				'slug'        => $name,
				'category'    => 'text',
				'description' => '',
				'controls'    => array(),
				'source'      => 'code',
			);
			$this->assertSame( $expected, array_column( $list['blocks'], null, 'slug' )[ $name ] );

			$result = $this->run_ability( 'lazy-blocks/get-block', array( 'slug' => $name ) );
			$this->assertNotWPError( $result );
			$this->assertSame( '', $result['title'] );
			$this->assertSame( 'text', $result['data']['category'] );
			$this->assertSame( '', $result['data']['description'] );
			$this->assertSame( array(), $result['data']['controls'] );
			$this->assertSame( array( 'html' => '' ), $this->run_ability( 'lazy-blocks/render-block', array( 'name' => $name ) ) );
		} finally {
			lazyblocks()->blocks()->remove_block( $name );
		}
	}

	public function test_list_and_get_code_registered_block() {
		wp_set_current_user( $this->admin_user );
		$name = 'example/code-fixture';
		lazyblocks()->add_block(
			array(
				'slug'        => $name,
				'title'       => 'Code fixture',
				'category'    => 'design',
				'description' => 'Built in PHP',
				'controls'    => array(
					'count' => array( 'type' => 'number', 'name' => 'count', 'label' => 'Count', 'default' => '3' ),
					'flags' => array( 'type' => 'select', 'name' => 'flags', 'label' => 'Flags', 'multiple' => 'true' ),
					'meta'  => array( 'type' => 'text', 'name' => 'private_note', 'save_in_meta' => 'true' ),
				),
			)
		);
		try {
			$list = $this->run_ability( 'lazy-blocks/list-blocks' );
			$schema = wp_get_ability( 'lazy-blocks/list-blocks' )->get_output_schema();
			$this->assertSame( array( 'type' => 'integer' ), $schema['properties']['blocks']['items']['properties']['id'] );
			$this->assertContains(
				array(
					'title'       => 'Code fixture',
					'status'      => 'publish',
					'slug'        => 'example/code-fixture',
					'category'    => 'design',
					'description' => 'Built in PHP',
					'controls'    => array(
						array( 'name' => 'count', 'label' => 'Count', 'type' => 'number' ),
						array( 'name' => 'flags', 'label' => 'Flags', 'type' => 'select' ),
						array( 'name' => 'private_note', 'label' => '', 'type' => 'text' ),
					),
					'source'      => 'code',
				),
				$list['blocks']
			);

			$result = $this->run_ability( 'lazy-blocks/get-block', array( 'slug' => 'example/code-fixture' ) );
			$this->assertNotWPError( $result );
			$this->assertNull( $result['id'] );
			$this->assertSame( 'code', $result['source'] );
			$this->assertSame( 'example/code-fixture', $result['name'] );
			$properties = (array) $result['attributes_schema']['properties'];
			$this->assertSame( array( 'type' => 'number', 'default' => 3.0 ), $properties['count'] );
			$this->assertSame( array( 'type' => 'array', 'default' => array(), 'items' => array( 'type' => 'string' ) ), $properties['flags'] );
			$this->assertArrayNotHasKey( 'private_note', $properties );
		} finally {
			lazyblocks()->blocks()->remove_block( $name );
		}
	}

	public function test_code_registered_php_block_does_not_expose_inline_php() {
		wp_set_current_user( $this->admin_user );
		$name = 'lazyblock/php-fixture';
		lazyblocks()->add_block(
			array(
				'slug'  => $name,
				'title' => 'PHP fixture',
				'code'  => array(
					'output_method' => 'php',
					'frontend_html' => '<?php echo "Frontend"; ?>',
					'editor_html'   => '<?php echo "Editor"; ?>',
				),
			)
		);
		try {
			$result = $this->run_ability( 'lazy-blocks/get-block', array( 'slug' => $name ) );
			$this->assertNotWPError( $result );
			$this->assertSame( 'php', $result['data']['code_output_method'] );
			$this->assertArrayNotHasKey( 'code_frontend_html', $result['data'] );
			$this->assertArrayNotHasKey( 'code_editor_html', $result['data'] );
		} finally {
			lazyblocks()->blocks()->remove_block( $name );
		}
	}

	public function test_get_block_accepts_exactly_one_selector() {
		wp_set_current_user( $this->admin_user );
		foreach ( array( array(), array( 'id' => $this->block_id, 'slug' => 'existing-block' ), array( 'slug' => 'existing-block', 'name' => 'existing-block' ) ) as $input ) {
			$result = $this->run_ability( 'lazy-blocks/get-block', $input );
			$this->assertWPError( $result );
			$this->assertSame( 'ability_invalid_input', $result->get_error_code() );
		}

		$result = $this->run_ability( 'lazy-blocks/get-block', array( 'slug' => 'existing-block' ) );
		$this->assertNotWPError( $result );
		$this->assertSame( $this->block_id, $result['id'] );
		$this->assertSame( 'database', $result['source'] );
		$this->assertSame( 'lazyblock/existing-block', $result['name'] );
		$this->assertSame( $result, $this->run_ability( 'lazy-blocks/get-block', array( 'name' => 'lazyblock/existing-block' ) ) );
	}

	public function test_file_backed_block_can_be_read_but_not_trashed() {
		wp_set_current_user( $this->admin_user );
		$root = WP_PLUGIN_DIR . '/' . wp_unique_id( 'lazy-blocks-ability-test-' );
		$folder = $root . '/fixture';
		$name = 'lazyblock/ability-file-fixture';
		wp_mkdir_p( $folder );
		file_put_contents(
			$folder . '/lazy-block.json',
			'{"version":1,"slug":"lazyblock/ability-file-fixture","title":"File fixture","category":"design","description":"From a manifest","controls":{"image":{"type":"image","name":"picture","label":"Picture"}}}'
		);
		file_put_contents( $folder . '/block.html', '<p>File fixture</p>' );
		$files = lazyblocks()->file_blocks();
		$files->add_plugin_directory( $root );
		try {
			$result = $this->run_ability( 'lazy-blocks/get-block', array( 'slug' => $name ) );
			$this->assertNotWPError( $result );
			$this->assertSame( 'file', $result['source'] );
			$this->assertSame( 'lazyblock/ability-file-fixture', $result['name'] );
			$this->assertSame( '<p>File fixture</p>', $result['data']['code_frontend_html'] );
			$this->assertSame( array( 'string', 'object' ), $result['attributes_schema']['properties']['picture']['type'] );

			$list = $this->run_ability( 'lazy-blocks/list-blocks' );
			$this->assertContains(
				array(
					'title'       => 'File fixture',
					'status'      => 'publish',
					'slug'        => 'lazyblock/ability-file-fixture',
					'category'    => 'design',
					'description' => 'From a manifest',
					'controls'    => array( array( 'name' => 'picture', 'label' => 'Picture', 'type' => 'image' ) ),
					'source'      => 'file',
				),
				$list['blocks']
			);

			$refused = $this->run_ability( 'lazy-blocks/delete-block', array( 'slug' => $name ) );
			$this->assertWPError( $refused );
			$this->assertSame( 'ability_invalid_input', $refused->get_error_code() );
		} finally {
			wp_delete_file( $folder . '/lazy-block.json' );
			wp_delete_file( $folder . '/block.html' );
			rmdir( $folder );
			rmdir( $root );
			$files->invalidate_discovery();
		}
	}

	public function test_empty_file_block_renders_empty_html_and_keeps_the_legacy_rest_error() {
		wp_set_current_user( $this->admin_user );
		$root = WP_PLUGIN_DIR . '/' . wp_unique_id( 'lazy-blocks-empty-ability-test-' );
		$folder = $root . '/fixture';
		$name = 'lazyblock/empty-ability-file-fixture';
		wp_mkdir_p( $folder );
		file_put_contents( $folder . '/lazy-block.json', '{"version":1,"slug":"lazyblock/empty-ability-file-fixture"}' );
		file_put_contents( $folder . '/block.html', '' );
		$files = lazyblocks()->file_blocks();
		$files->add_plugin_directory( $root );
		try {
			$missing = $this->run_ability( 'lazy-blocks/get-block', array( 'slug' => $name ) );
			$this->assertWPError( $missing );
			$this->assertSame( 'lazy_blocks_block_not_found', $missing->get_error_code() );

			file_put_contents( $folder . '/lazy-block.json', '{"version":1,"slug":"lazyblock/empty-ability-file-fixture","title":""}' );
			$files->invalidate_discovery();
			$list = $this->run_ability( 'lazy-blocks/list-blocks' );
			$this->assertNotWPError( $list );
			$this->assertSame(
				array(
					'title'       => '',
					'status'      => 'publish',
					'slug'        => $name,
					'category'    => 'text',
					'description' => '',
					'controls'    => array(),
					'source'      => 'file',
				),
				array_column( $list['blocks'], null, 'slug' )[ $name ]
			);
			$definition = $this->run_ability( 'lazy-blocks/get-block', array( 'slug' => $name ) );
			$this->assertNotWPError( $definition );
			$this->assertSame( '', $definition['title'] );
			$this->assertSame( 'text', $definition['data']['category'] );
			$this->assertSame( '', $definition['data']['description'] );
			$this->assertSame( array(), $definition['data']['controls'] );

			$request = new WP_REST_Request( 'POST', '/lazy-blocks/v1/block-render' );
			$request->set_body_params( array( 'name' => $name, 'attributes' => array() ) );
			$response = rest_do_request( $request );
			$this->assertSame( 500, $response->get_status() );
			$this->assertSame( 'lazy_block_no_render_callback', $response->get_data()['error_code'] );
			$this->assertSame( array( 'html' => '' ), $this->run_ability( 'lazy-blocks/render-block', array( 'name' => $name ) ) );
		} finally {
			wp_delete_file( $folder . '/lazy-block.json' );
			wp_delete_file( $folder . '/block.html' );
			rmdir( $folder );
			rmdir( $root );
			$files->invalidate_discovery();
		}
	}

	public function test_list_controls_uses_the_filtered_registry() {
		wp_set_current_user( $this->admin_user );
		$custom = static function ( $registry ) {
			$registry['fixture'] = array(
				'label'        => 'Fixture control',
				'category'     => 'advanced',
				'type'         => 'number',
				'attributes'   => array( 'default' => '2', 'step' => '0.5' ),
				'restrictions' => array( 'once' => true ),
			);
			return $registry;
		};
		add_filter( 'lzb/controls/all', $custom );
		try {
			$result = $this->run_ability( 'lazy-blocks/list-controls' );
			$this->assertNotWPError( $result );
			$controls = array_column( $result['controls'], null, 'type' );
			$this->assertSame( 'Fixture control', $controls['fixture']['label'] );
			$this->assertSame( 'advanced', $controls['fixture']['category'] );
			$this->assertSame( array( 'default' => '2', 'step' => '0.5' ), (array) $controls['fixture']['settings'] );
			$this->assertSame( array( 'once' => true ), (array) $controls['fixture']['restrictions'] );
			$this->assertSame( array( 'type' => 'number', 'default' => 2.0 ), $controls['fixture']['attribute_schema'] );
			$this->assertSame( 'choice', $controls['select']['category'] );
			$this->assertSame( 'array', $controls['select']['attribute_schema']['oneOf'][1]['type'] );
			$this->assertSame( array( 'type' => 'string' ), $controls['select']['attribute_schema']['oneOf'][1]['items'] );
		} finally {
			remove_filter( 'lzb/controls/all', $custom );
		}
	}

	public function test_get_block_includes_attributes_added_at_registration() {
		wp_set_current_user( $this->admin_user );
		$name = 'lazyblock/registered-schema-fixture';
		lazyblocks()->add_block(
			array(
				'slug'     => $name,
				'title'    => 'Registered schema fixture',
				'controls' => array(
					'repeater' => array( 'type' => 'repeater', 'name' => 'rows' ),
					'amount'   => array( 'type' => 'number', 'name' => 'amount', 'child_of' => 'repeater', 'default' => '3' ),
				),
			)
		);
		register_block_type(
			$name,
			array(
				'attributes' => array(
					'heading' => array( 'type' => 'string', 'default' => 'Welcome' ),
					'rows'    => array( 'type' => array( 'string', 'array' ) ),
				),
			)
		);
		try {
			$result = $this->run_ability( 'lazy-blocks/get-block', array( 'slug' => $name ) );
			$this->assertNotWPError( $result );
			$this->assertSame(
				array(
					'heading'  => array( 'type' => 'string', 'default' => 'Welcome' ),
					'rows'     => array(
						'type'  => array( 'string', 'array' ),
						'items' => array(
							'type'       => 'object',
							'properties' => array( 'amount' => array( 'type' => 'number', 'default' => 3.0 ) ),
						),
					),
					'lock'     => array( 'type' => 'object' ),
					'metadata' => array( 'type' => 'object' ),
				),
				$result['attributes_schema']['properties']
			);
		} finally {
			unregister_block_type( $name );
			lazyblocks()->blocks()->remove_block( $name );
		}
	}

	public function test_render_uses_registered_defaults_for_missing_and_invalid_attributes() {
		wp_set_current_user( $this->admin_user );
		$name = 'lazyblock/registered-render-fixture';
		lazyblocks()->add_block(
			array(
				'slug'  => $name,
				'title' => 'Registered render fixture',
				'code'  => array( 'output_method' => 'html', 'frontend_html' => '<p useBlockProps class="fixture">{{heading}}</p>' ),
			)
		);
		register_block_type(
			$name,
			array( 'attributes' => array( 'heading' => array( 'type' => 'string', 'default' => 'Welcome' ) ) )
		);
		try {
			foreach ( array( array(), new stdClass(), '', array( 'heading' => 42 ) ) as $attributes ) {
				$result = $this->run_ability( 'lazy-blocks/render-block', array( 'name' => $name, 'attributes' => $attributes ) );
				$this->assertSame( array( 'html' => '<p class="fixture">Welcome</p>' ), $result );
			}
		} finally {
			unregister_block_type( $name );
			lazyblocks()->blocks()->remove_block( $name );
		}
	}

	public function test_render_uses_post_context_and_rest_preserves_editor_context() {
		wp_set_current_user( $this->admin_user );
		$post_id = self::factory()->post->create( array( 'post_title' => 'Render context' ) );
		$original_post_id = get_the_ID();
		$callback = static function ( $output, $attributes, $location, $context ) {
			return '<p useBlockProps class="fixture">' . get_the_title() . '|' . $location . '|' . ( $context['postId'] ?? '' ) . '</p>';
		};
		add_filter( 'lazyblock/existing-block/callback', $callback, 10, 4 );
		try {
			$result = $this->run_ability( 'lazy-blocks/render-block', array( 'name' => 'existing-block', 'post_id' => $post_id ) );
			$this->assertNotWPError( $result );
			$this->assertSame( array( 'html' => '<p class="fixture">Render context|frontend|</p>' ), $result );

			$request = new WP_REST_Request( 'POST', '/lazy-blocks/v1/block-render' );
			$request->set_body_params(
				array(
					'name'            => 'lazyblock/existing-block',
					'attributes'      => array(),
					'post_id'         => $post_id,
					'render_location' => 'editor',
					'context'         => array( 'postId' => 42 ),
				)
			);
			$response = rest_do_request( $request );
			$this->assertSame( 200, $response->get_status() );
			$this->assertSame( array( 'success' => true, 'response' => '<p useBlockProps class="fixture">Render context|editor|42</p>' ), $response->get_data() );
			$this->assertSame( $original_post_id, get_the_ID() );
		} finally {
			remove_filter( 'lazyblock/existing-block/callback', $callback, 10 );
		}
	}

	public function test_editor_rest_preserves_wp_errors_returned_by_output_filters() {
		wp_set_current_user( $this->admin_user );
		$output = static function () {
			return new WP_Error( 'fixture_output', 'Editor output fixture', array( 'reason' => 'preview' ) );
		};
		add_filter( 'lazyblock/existing-block/editor_output', $output );
		try {
			$request = new WP_REST_Request( 'POST', '/lazy-blocks/v1/block-render' );
			$request->set_body_params(
				array(
					'name'            => 'lazyblock/existing-block',
					'attributes'      => array(),
					'render_location' => 'editor',
				)
			);
			$response = rest_do_request( $request );
			$this->assertSame( 200, $response->get_status() );
			$data = $response->get_data();
			$this->assertTrue( $data['success'] );
			$this->assertWPError( $data['response'] );
			$this->assertSame( 'fixture_output', $data['response']->get_error_code() );
			$this->assertSame( 'Editor output fixture', $data['response']->get_error_message() );
			$this->assertSame( array( 'reason' => 'preview' ), $data['response']->get_error_data() );
		} finally {
			remove_filter( 'lazyblock/existing-block/editor_output', $output );
		}
	}

	public function test_render_refuses_users_without_required_post_permissions() {
		$input = array( 'name' => 'existing-block' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$result = $this->run_ability( 'lazy-blocks/render-block', $input );
		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$result = $this->run_ability( 'lazy-blocks/render-block', $input + array( 'post_id' => self::factory()->post->create( array( 'post_author' => $this->admin_user ) ) ) );
		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
	}

	public function test_delete_moves_the_block_to_the_trash_and_can_be_undone() {
		wp_set_current_user( $this->admin_user );
		$result = $this->run_ability( 'lazy-blocks/delete-block', array( 'id' => $this->block_id ) );
		$this->assertNotWPError( $result );
		$this->assertSame( array( 'id' => $this->block_id, 'status' => 'trash' ), $result );
		$this->assertSame( 'trash', get_post_status( $this->block_id ) );
		$this->assertSame( 'existing-block', get_post_meta( $this->block_id, 'lazyblocks_slug', true ) );
		$this->assertNull( lazyblocks()->blocks()->get_block( 'lazyblock/existing-block' ) );
		$this->assertInstanceOf( WP_Post::class, wp_untrash_post( $this->block_id ) );
		$this->assertSame( 'draft', get_post_status( $this->block_id ) );
	}

	public function test_delete_refuses_users_without_delete_post() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$user->add_cap( 'delete_lazyblock', false );
		wp_set_current_user( $user->ID );
		$result = $this->run_ability( 'lazy-blocks/delete-block', array( 'id' => $this->block_id ) );
		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
		$this->assertSame( 'publish', get_post_status( $this->block_id ) );
	}

	public function test_delete_refuses_a_slug_shared_by_database_and_code_blocks() {
		wp_set_current_user( $this->admin_user );
		$name = 'lazyblock/existing-block';
		lazyblocks()->add_block( array( 'slug' => $name, 'title' => 'Code fixture' ) );
		try {
			$result = $this->run_ability( 'lazy-blocks/delete-block', array( 'slug' => $name ) );
			$this->assertWPError( $result );
			$this->assertSame( 'ability_invalid_input', $result->get_error_code() );
			$this->assertSame( 'publish', get_post_status( $this->block_id ) );
		} finally {
			lazyblocks()->blocks()->remove_block( $name );
		}
	}

	public function test_delete_refuses_blocks_another_user_is_editing() {
		$other_admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		update_post_meta( $this->block_id, '_edit_lock', time() . ':' . $other_admin );

		wp_set_current_user( $this->admin_user );
		$result = $this->run_ability( 'lazy-blocks/delete-block', array( 'id' => $this->block_id ) );
		$this->assertWPError( $result );
		$this->assertSame( 'lazy_blocks_block_locked', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertSame( 'publish', get_post_status( $this->block_id ) );
	}

	public function test_delete_honors_the_wordpress_trash_hook_and_preserves_locked_meta() {
		wp_set_current_user( $this->admin_user );
		$keep_meta = static function ( $data, $stored ) {
			return $data + $stored;
		};
		add_filter( 'lzb/block_data_before_write', $keep_meta, 10, 2 );
		add_filter( 'pre_trash_post', '__return_false' );
		try {
			$result = $this->run_ability( 'lazy-blocks/delete-block', array( 'id' => $this->block_id ) );
			$this->assertWPError( $result );
			$this->assertSame( 'lazy_blocks_trash_failed', $result->get_error_code() );
			$this->assertSame( 'publish', get_post_status( $this->block_id ) );

			remove_filter( 'pre_trash_post', '__return_false' );
			$result = $this->run_ability( 'lazy-blocks/delete-block', array( 'id' => $this->block_id ) );
			$this->assertSame( array( 'id' => $this->block_id, 'status' => 'trash' ), $result );
			$this->assertSame( 'Existing description', get_post_meta( $this->block_id, 'lazyblocks_description', true ) );
		} finally {
			remove_filter( 'pre_trash_post', '__return_false' );
			remove_filter( 'lzb/block_data_before_write', $keep_meta, 10 );
		}
	}

	public function test_creation_prompt_returns_instructions_and_does_not_create_a_block() {
		wp_set_current_user( $this->admin_user );
		$name = 'lazy-blocks/create-block-from-description';
		$this->assertSame( 'prompt', wp_get_ability( $name )->get_meta_item( 'mcp' )['type'] );
		$result = $this->run_ability( $name, array( 'description' => 'A product notice with a heading.' ) );
		$this->assertNotWPError( $result );
		$this->assertStringStartsWith( 'Create a Lazy Blocks block from this description: A product notice with a heading.', $result['text'] );
		$this->assertStringContainsString( 'mcp-adapter-execute-ability with {"ability_name":"lazy-blocks/list-controls","parameters":{}}', $result['text'] );
		$this->assertStringContainsString( 'mcp-adapter-execute-ability with {"ability_name":"lazy-blocks/create-block","parameters":{"title":"Block title","data":{"slug":"block-slug","controls":{"control_1":{"type":"text","name":"heading","label":"Heading"}}}}}', $result['text'] );
		$this->assertStringContainsString( 'require the unfiltered_html capability', $result['text'] );
		$this->assertSame( 1, (int) wp_count_posts( 'lazyblocks' )->publish );
	}

	public function test_create_then_get_round_trip() {
		wp_set_current_user( $this->admin_user );

		$created = $this->run_ability(
			'lazy-blocks/create-block',
			array(
				'title' => 'Created Block',
				'data'  => array(
					'slug'               => 'created-block',
					'category'           => 'design',
					'code_frontend_html' => '<div useBlockProps>{{text}}</div>',
					'supports_border'    => array(
						'color'  => true,
						'radius' => false,
						'style'  => true,
						'width'  => true,
					),
					'controls'           => array(
						'control_1' => array(
							'type'  => 'text',
							'name'  => 'text',
							'label' => 'Text',
						),
					),
				),
			)
		);

		$this->assertNotWPError( $created );
		$this->assertSame( 'lazyblocks', get_post_type( $created['id'] ) );
		$this->assertSame( 'publish', get_post_status( $created['id'] ) );

		$block = $this->run_ability( 'lazy-blocks/get-block', array( 'id' => $created['id'] ) );

		$this->assertSame( 'Created Block', $block['title'] );
		$this->assertSame( 'created-block', $block['data']['slug'] );
		$this->assertSame( 'design', $block['data']['category'] );
		$this->assertSame( '<div useBlockProps>{{text}}</div>', $block['data']['code_frontend_html'] );
		$this->assertSame(
			array(
				'color'  => true,
				'radius' => false,
				'style'  => true,
				'width'  => true,
			),
			$block['data']['supports_border']
		);
		$this->assertSame( 'text', $block['data']['controls']['control_1']['name'] );
		unset( $block['source'], $block['name'], $block['attributes_schema'] );
		$this->assertSame( $block, $created );

		// The block registers from the stored data.
		$registered = lazyblocks()->blocks()->get_block( 'lazyblock/created-block', true );
		$this->assertSame( 'Created Block', $registered['title'] );
	}

	public function test_free_plugin_tells_where_to_put_css_and_scripts_it_never_loads() {
		if ( lazyblocks()->is_pro() ) {
			$this->markTestSkipped( 'Pro loads these fields.' );
		}
		wp_set_current_user( $this->admin_user );

		$fields = wp_get_ability( 'lazy-blocks/create-block' )->get_input_schema()['properties']['data']['properties'];
		foreach ( array( 'style_block' => 'code_frontend_html', 'style_editor' => 'code_editor_html', 'script_view' => '<script>' ) as $key => $place ) {
			$this->assertStringContainsString( 'never loaded', $fields[ $key ]['description'] );
			$this->assertStringContainsString( $place, $fields[ $key ]['description'] );
		}

		$created = $this->run_ability(
			'lazy-blocks/create-block',
			array(
				'title' => 'Styled Block',
				'data'  => array(
					'code_frontend_html' => '<p class="card">Card</p>',
					'style_block'        => '.card { color: red; }',
					'script_view'        => 'window.card = 1;',
				),
			)
		);
		$this->assertSame( '.card { color: red; }', $created['data']['style_block'] );
		$this->assertStringStartsWith( 'style_block, script_view:', $created['notice'] );
		$this->assertStringContainsString( 'code_frontend_html', $created['notice'] );
		$this->assertStringContainsString( '<script>', $created['notice'] );

		$read = $this->run_ability( 'lazy-blocks/get-block', array( 'id' => $created['id'] ) );
		$this->assertSame( $created['notice'], $read['notice'] );

		$updated = $this->run_ability(
			'lazy-blocks/update-block',
			array(
				'id'   => $created['id'],
				'data' => array( 'style_block' => '' ),
			)
		);
		$this->assertStringStartsWith( 'script_view:', $updated['notice'] );

		$moved = $this->run_ability(
			'lazy-blocks/update-block',
			array(
				'id'   => $created['id'],
				'data' => array(
					'code_frontend_html' => '<style>.card { color: red; }</style><p class="card">Card</p>',
					'script_view'        => '',
				),
			)
		);
		$this->assertArrayNotHasKey( 'notice', $moved );

		lazyblocks()->add_block(
			array(
				'slug'  => 'example/styled-fixture',
				'title' => 'Styled fixture',
				'style' => array( 'block' => '.card { color: red; }' ),
			)
		);
		try {
			$code = $this->run_ability( 'lazy-blocks/get-block', array( 'name' => 'example/styled-fixture' ) );
			$this->assertStringStartsWith( 'style_block:', $code['notice'] );
		} finally {
			lazyblocks()->blocks()->remove_block( 'example/styled-fixture' );
		}
	}

	public function test_create_without_slug_uses_title() {
		wp_set_current_user( $this->admin_user );

		$created = $this->run_ability( 'lazy-blocks/create-block', array( 'title' => 'Slug From Title' ) );

		$this->assertSame( 'slug-from-title', $created['data']['slug'] );
	}

	public function test_create_without_publish_capability_is_refused() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$user->add_cap( 'edit_lazyblocks' );
		wp_set_current_user( $user->ID );

		$count_before = (int) wp_count_posts( 'lazyblocks' )->publish;

		$result = $this->run_ability( 'lazy-blocks/create-block', array( 'title' => 'Unpublished Block' ) );

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
		wp_cache_flush();
		$this->assertSame( $count_before, (int) wp_count_posts( 'lazyblocks' )->publish );
	}

	public function test_update_without_edit_post_capability_is_refused() {
		$user = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$user->add_cap( 'edit_lazyblocks' );
		wp_set_current_user( $user->ID );

		$result = $this->run_ability(
			'lazy-blocks/update-block',
			array(
				'id'   => $this->block_id,
				'data' => array( 'description' => 'Changed' ),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'ability_invalid_permissions', $result->get_error_code() );
		$this->assertSame( 'Existing description', get_post_meta( $this->block_id, 'lazyblocks_description', true ) );
	}

	public function test_create_with_taken_slug_is_refused() {
		wp_set_current_user( $this->admin_user );

		lazyblocks()->add_block(
			array(
				'title' => 'PHP Block',
				'slug'  => 'lazyblock/php-block',
			)
		);
		register_block_type( 'lazyblock/registered-block' );

		$count_before = (int) wp_count_posts( 'lazyblocks' )->publish;

		foreach ( array( 'existing-block', 'php-block', 'registered-block' ) as $slug ) {
			$result = $this->run_ability(
				'lazy-blocks/create-block',
				array(
					'title' => 'Duplicate',
					'data'  => array( 'slug' => $slug ),
				)
			);

			$this->assertWPError( $result, $slug );
			$this->assertSame( 'lazy_blocks_slug_taken', $result->get_error_code(), $slug );
			$this->assertSame( 400, $result->get_error_data()['status'], $slug );
		}

		// A slug taken through the title is refused as well.
		$result = $this->run_ability( 'lazy-blocks/create-block', array( 'title' => 'Existing Block' ) );
		$this->assertWPError( $result );
		$this->assertSame( 'lazy_blocks_slug_taken', $result->get_error_code() );

		lazyblocks()->blocks()->remove_block( 'lazyblock/php-block' );
		unregister_block_type( 'lazyblock/registered-block' );

		wp_cache_flush();
		$this->assertSame( $count_before, (int) wp_count_posts( 'lazyblocks' )->publish );
	}

	public function test_update_to_taken_slug_is_refused() {
		wp_set_current_user( $this->admin_user );

		$other = $this->run_ability(
			'lazy-blocks/create-block',
			array(
				'title' => 'Other Block',
				'data'  => array( 'slug' => 'other-block' ),
			)
		);
		$this->assertNotWPError( $other );

		$result = $this->run_ability(
			'lazy-blocks/update-block',
			array(
				'id'   => $other['id'],
				'data' => array( 'slug' => 'existing-block' ),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'lazy_blocks_slug_taken', $result->get_error_code() );
		$this->assertSame( 'other-block', get_post_meta( $other['id'], 'lazyblocks_slug', true ) );

		// Keeping its own slug is not a conflict.
		$result = $this->run_ability(
			'lazy-blocks/update-block',
			array(
				'id'   => $this->block_id,
				'data' => array( 'slug' => 'existing-block' ),
			)
		);
		$this->assertNotWPError( $result );
	}

	public function test_slug_the_editor_cannot_register_is_refused() {
		wp_set_current_user( $this->admin_user );

		$count_before = (int) wp_count_posts( 'lazyblocks' )->publish;

		$cases = array(
			array(
				'title' => 'Numeric Slug',
				'data'  => array( 'slug' => '1-block' ),
			),
			array( 'title' => '123' ),
			array( 'title' => '!!!' ),
		);

		foreach ( $cases as $input ) {
			$result = $this->run_ability( 'lazy-blocks/create-block', $input );

			$this->assertWPError( $result, $input['title'] );
			$this->assertSame( 'lazy_blocks_invalid_slug', $result->get_error_code(), $input['title'] );
			$this->assertSame( 400, $result->get_error_data()['status'], $input['title'] );
		}

		wp_cache_flush();
		$this->assertSame( $count_before, (int) wp_count_posts( 'lazyblocks' )->publish );

		$result = $this->run_ability(
			'lazy-blocks/update-block',
			array(
				'id'   => $this->block_id,
				'data' => array( 'slug' => '9lives' ),
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'lazy_blocks_invalid_slug', $result->get_error_code() );
		$this->assertSame( 'existing-block', get_post_meta( $this->block_id, 'lazyblocks_slug', true ) );
	}

	public function test_boolean_like_strings_keep_schema_types() {
		wp_set_current_user( $this->admin_user );

		$created = $this->run_ability(
			'lazy-blocks/create-block',
			array(
				'title' => 'True',
				'data'  => array( 'description' => 'false' ),
			)
		);

		$this->assertNotWPError( $created );
		$this->assertSame( 'true', $created['data']['slug'] );
		$this->assertSame( 'false', $created['data']['description'] );

		$block = $this->run_ability( 'lazy-blocks/get-block', array( 'id' => $created['id'] ) );

		$this->assertNotWPError( $block );
		$this->assertSame( 'true', $block['data']['slug'] );
		$this->assertSame( 'false', $block['data']['description'] );
	}

	public function test_update_changes_only_given_field() {
		wp_set_current_user( $this->admin_user );

		$before = $this->run_ability( 'lazy-blocks/get-block', array( 'id' => $this->block_id ) );

		$after = $this->run_ability(
			'lazy-blocks/update-block',
			array(
				'id'   => $this->block_id,
				'data' => array( 'description' => 'Updated description' ),
			)
		);

		$this->assertNotWPError( $after );
		$this->assertSame( 'Updated description', $after['data']['description'] );
		$this->assertSame( 'Updated description', get_post_meta( $this->block_id, 'lazyblocks_description', true ) );

		$this->assertSame(
			array(
				'id'     => $this->block_id,
				'title'  => 'Existing Block',
				'status' => 'publish',
				'data'   => array_replace( $before['data'], array( 'description' => 'Updated description' ) ),
			),
			$after
		);
	}

	public function test_write_abilities_apply_filter_to_create_and_update() {
		wp_set_current_user( $this->admin_user );
		$filter = static function ( $data, $stored, $context ) {
			if ( 'ability_create' === $context['source'] && array() === $stored ) {
				$data['lazyblocks_description'] = 'Allowed on creation';
			} elseif ( 'ability_update' === $context['source'] ) {
				$data['lazyblocks_description'] = $stored['lazyblocks_description'];
			}
			return $data;
		};
		add_filter( 'lzb/block_data_before_write', $filter, 10, 3 );

		try {
			$created = $this->run_ability(
				'lazy-blocks/create-block',
				array(
					'title' => 'Filtered block',
					'data'  => array( 'description' => 'Proposed on creation' ),
				)
			);
			$this->assertNotWPError( $created );
			$this->assertSame( 'Allowed on creation', get_post_meta( $created['id'], 'lazyblocks_description', true ) );

			$updated = $this->run_ability(
				'lazy-blocks/update-block',
				array(
					'id'   => $created['id'],
					'data' => array(
						'description' => 'Proposed on update',
						'category'    => 'design',
					),
				)
			);
			$this->assertNotWPError( $updated );
			$this->assertSame( 'Allowed on creation', get_post_meta( $created['id'], 'lazyblocks_description', true ) );
			$this->assertSame( 'design', get_post_meta( $created['id'], 'lazyblocks_category', true ) );
		} finally {
			remove_filter( 'lzb/block_data_before_write', $filter, 10 );
		}
	}

	public function test_filtered_update_preserves_stored_markup_for_restricted_user() {
		wp_set_current_user( $this->admin_user );
		$stored_control = array(
			'type'         => 'message',
			'name'         => 'notice',
			'message_text' => '<svg><circle></circle></svg>',
		);
		update_post_meta( $this->block_id, 'lazyblocks_controls', array( 'notice' => $stored_control ) );
		wp_set_current_user( $this->create_user_without_unfiltered_html()->ID );
		$this->assertFalse( current_user_can( 'unfiltered_html' ) );

		$filter = static function ( $data, $stored ) {
			$data['lazyblocks_controls']['notice'] = $stored['lazyblocks_controls']['notice'];
			return $data;
		};
		add_filter( 'lzb/block_data_before_write', $filter, 10, 2 );
		try {
			$result = $this->run_ability(
				'lazy-blocks/update-block',
				array(
					'id'   => $this->block_id,
					'data' => array(
						'controls' => array(
							'notice' => array(
								'type'         => 'message',
								'message_text' => 'Submitted replacement',
							),
							'number' => array(
								'type'    => 'number',
								'label'   => '<svg></svg><strong>Free label</strong>',
								'default' => 2.75,
							),
						),
					),
				)
			);
			$this->assertNotWPError( $result );
			$controls = get_post_meta( $this->block_id, 'lazyblocks_controls', true );
			$this->assertSame( '<strong>Free label</strong>', $controls['number']['label'] );
			$this->assertSame( 2.75, $controls['number']['default'] );
			$this->assertSame( $stored_control, $controls['notice'] );
		} finally {
			remove_filter( 'lzb/block_data_before_write', $filter, 10 );
		}
	}

	public function test_filtered_update_keeps_meta_written_during_title_save() {
		wp_set_current_user( $this->admin_user );
		$refresh_meta = static function ( $post_id ) {
			update_post_meta( $post_id, 'lazyblocks_description', 'Refreshed during title save' );
			update_post_meta( $post_id, 'lazyblocks_keywords', 'Title keywords' );
		};
		$filter = static function ( $data ) {
			$data['lazyblocks_keywords'] = 'Filtered keywords';
			return $data;
		};
		add_action( 'save_post_lazyblocks', $refresh_meta );
		add_filter( 'lzb/block_data_before_write', $filter );
		try {
			$updated = $this->run_ability(
				'lazy-blocks/update-block',
				array(
					'id'    => $this->block_id,
					'title' => 'Updated title',
					'data'  => array( 'category' => 'design' ),
				)
			);
			$this->assertNotWPError( $updated );
			$this->assertSame( 'Updated title', $updated['title'] );
			$this->assertSame( 'design', $updated['data']['category'] );
			$this->assertSame( 'Refreshed during title save', $updated['data']['description'] );
			$this->assertSame( 'Filtered keywords', $updated['data']['keywords'] );
		} finally {
			remove_filter( 'lzb/block_data_before_write', $filter );
			remove_action( 'save_post_lazyblocks', $refresh_meta );
		}
	}

	public function test_filtered_slug_cannot_collide_on_create_or_update() {
		wp_set_current_user( $this->admin_user );
		$target = $this->run_ability( 'lazy-blocks/create-block', array( 'title' => 'Target block' ) );
		$this->assertNotWPError( $target );

		$filter = static function ( $data ) {
			$data['lazyblocks_slug'] = 'existing-block';
			return $data;
		};
		add_filter( 'lzb/block_data_before_write', $filter );
		try {
			$count   = (int) wp_count_posts( 'lazyblocks' )->publish;
			$created = $this->run_ability(
				'lazy-blocks/create-block',
				array(
					'title' => 'Rejected block',
					'data'  => array( 'slug' => 'newspace/existing-block' ),
				)
			);
			$this->assertWPError( $created );
			$this->assertSame( 'lazy_blocks_slug_taken', $created->get_error_code() );
			$this->assertSame( $count, (int) wp_count_posts( 'lazyblocks' )->publish );

			$updated = $this->run_ability(
				'lazy-blocks/update-block',
				array(
					'id'    => $target['id'],
					'title' => 'Rejected title',
					'data'  => array( 'slug' => 'newspace/existing-block' ),
				)
			);
			$this->assertWPError( $updated );
			$this->assertSame( 'lazy_blocks_slug_taken', $updated->get_error_code() );
			$this->assertSame( 'Target block', get_post( $target['id'] )->post_title );
			$this->assertSame( 'target-block', get_post_meta( $target['id'], 'lazyblocks_slug', true ) );
		} finally {
			remove_filter( 'lzb/block_data_before_write', $filter );
		}
	}

	public function test_slug_collision_is_checked_after_the_write_filter() {
		wp_set_current_user( $this->admin_user );
		$target = $this->run_ability( 'lazy-blocks/create-block', array( 'title' => 'Target block' ) );
		$this->assertNotWPError( $target );

		$filter = static function ( $data, $stored ) {
			$data['lazyblocks_slug'] = $stored['lazyblocks_slug'] ?? 'available-block';
			return $data;
		};
		add_filter( 'lzb/block_data_before_write', $filter, 10, 2 );
		try {
			$updated = $this->run_ability(
				'lazy-blocks/update-block',
				array(
					'id'   => $target['id'],
					'data' => array(
						'slug'        => 'existing-block',
						'description' => 'Updated alongside the stored slug',
					),
				)
			);
			$this->assertNotWPError( $updated );
			$this->assertSame( 'target-block', get_post_meta( $target['id'], 'lazyblocks_slug', true ) );
			$this->assertSame( 'Updated alongside the stored slug', get_post_meta( $target['id'], 'lazyblocks_description', true ) );

			$created = $this->run_ability(
				'lazy-blocks/create-block',
				array(
					'title' => 'New block',
					'data'  => array( 'slug' => 'existing-block' ),
				)
			);
			$this->assertNotWPError( $created );
			$this->assertSame( 'available-block', get_post_meta( $created['id'], 'lazyblocks_slug', true ) );
		} finally {
			remove_filter( 'lzb/block_data_before_write', $filter, 10 );
		}
	}

	public function test_rest_update_round_trips_typed_builder_data() {
		wp_set_current_user( $this->admin_user );

		$controls = array(
			'control_repeater' => array(
				'type'    => 'repeater',
				'name'    => 'rows',
				'default' => array( array( 'amount' => 2.75, 'enabled' => false ) ),
			),
			'control_amount'   => array(
				'type'     => 'number',
				'name'     => 'amount',
				'child_of' => 'control_repeater',
				'default'  => 2.75,
			),
		);
		$before   = $this->run_ability( 'lazy-blocks/get-block', array( 'id' => $this->block_id ) );
		$input    = array(
			'id'    => $this->block_id,
			'title' => 'Updated Block',
			'data'  => array_replace(
				$before['data'],
				array(
					'controls'        => $controls,
					'supports_border' => array( 'color' => true, 'radius' => false ),
				)
			),
		);

		$response = $this->run_ability_rest( 'lazy-blocks/update-block', $input );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $controls, get_post_meta( $this->block_id, 'lazyblocks_controls', true ) );

		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/lazy-blocks/get-block/run' );
		$request->set_query_params( array( 'input' => array( 'id' => (string) $this->block_id ) ) );
		$read = rest_do_request( $request );
		$this->assertSame( 200, $read->get_status() );
		$definition = $read->get_data();
		$properties = $definition['attributes_schema']['properties'];
		unset( $definition['source'], $definition['name'], $definition['attributes_schema'] );
		$this->assertSame( $definition, $response->get_data() );
		$this->assertSame( array( 'string', 'array' ), $properties['rows']['type'] );
		$this->assertSame( array( 'type' => 'number', 'default' => 2.75 ), $properties['rows']['items']['properties']['amount'] );
		$this->assertArrayNotHasKey( 'amount', $properties );

		delete_post_meta( $this->block_id, 'lazyblocks_controls' );
		$direct = $this->run_ability( 'lazy-blocks/update-block', $input );
		$this->assertNotWPError( $direct );
		$this->assertSame( $controls, get_post_meta( $this->block_id, 'lazyblocks_controls', true ) );
		$this->assertSame( $direct, json_decode( wp_json_encode( $response->get_data() ), true ) );
	}

	public function test_create_rest_accepts_json_controls() {
		wp_set_current_user( $this->admin_user );

		$controls = array(
			array( 'type' => 'number', 'name' => 'amount', 'default' => 2.75 ),
		);
		$response = $this->run_ability_rest(
			'lazy-blocks/create-block',
			array(
				'title' => 'Created over REST',
				'data'  => array( 'controls' => $controls ),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $controls, get_post_meta( $response->get_data()['id'], 'lazyblocks_controls', true ) );
	}

	public function test_rest_create_rejects_scalar_controls() {
		wp_set_current_user( $this->admin_user );

		foreach ( array( 'invalid', '', false, true, 2, 2.75, null ) as $value ) {
			$response = $this->run_ability_rest(
				'lazy-blocks/create-block',
				array(
					'title' => 'Invalid Controls',
					'data'  => array( 'controls' => $value ),
				)
			);

			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'ability_invalid_input', $response->get_data()['code'] );
		}
	}

	public function test_update_rejects_scalar_controls() {
		wp_set_current_user( $this->admin_user );

		$before = get_post_meta( $this->block_id, 'lazyblocks_controls', true );
		foreach ( array( 'invalid', '', false, true, 2, 2.75, null ) as $value ) {
			$input = array(
				'id'   => $this->block_id,
				'data' => array( 'controls' => $value ),
			);

			$direct = $this->run_ability( 'lazy-blocks/update-block', $input );
			$this->assertWPError( $direct );
			$this->assertSame( 'ability_invalid_input', $direct->get_error_code() );

			$response = $this->run_ability_rest( 'lazy-blocks/update-block', $input );
			$this->assertSame( 400, $response->get_status() );
			$this->assertSame( 'ability_invalid_input', $response->get_data()['code'] );
		}
		$this->assertSame( $before, get_post_meta( $this->block_id, 'lazyblocks_controls', true ) );
	}

	public function test_create_with_code_without_unfiltered_html_is_refused() {
		wp_set_current_user( $this->create_user_without_unfiltered_html()->ID );

		$count_before = (int) wp_count_posts( 'lazyblocks' )->publish;

		$result = $this->run_ability(
			'lazy-blocks/create-block',
			array(
				'title' => 'Code Block',
				'data'  => array(
					'code_frontend_html' => '<p>Code</p>',
					'script_view'        => 'alert(1)',
				),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'lazy_blocks_unfiltered_html_required', $result->get_error_code() );
		$this->assertStringContainsString( 'code_frontend_html, script_view', $result->get_error_message() );
		wp_cache_flush();
		$this->assertSame( $count_before, (int) wp_count_posts( 'lazyblocks' )->publish );

		$created = $this->run_ability( 'lazy-blocks/create-block', array( 'title' => 'Block Without Code' ) );
		$this->assertNotWPError( $created );

		// save_meta_boxes() still skips a built-in key that a site filters out of the list.
		add_filter(
			'lzb/unfiltered_block_meta_keys',
			static function ( $keys ) {
				return array_diff( $keys, array( 'lazyblocks_code_frontend_html' ) );
			}
		);

		$result = $this->run_ability(
			'lazy-blocks/create-block',
			array(
				'title' => 'Filtered Code Block',
				'data'  => array( 'code_frontend_html' => '<p>Code</p>' ),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'lazy_blocks_unfiltered_html_required', $result->get_error_code() );
	}

	public function test_php_output_without_unfiltered_html_is_refused() {
		wp_set_current_user( $this->create_user_without_unfiltered_html()->ID );
		$php    = array( 'code_output_method' => 'php' );
		$create = array(
			'title' => 'PHP Block',
			'data'  => $php,
		);
		$update = array(
			'id'   => $this->block_id,
			'data' => $php,
		);

		foreach ( array( $this->run_ability( 'lazy-blocks/create-block', $create ), $this->run_ability( 'lazy-blocks/update-block', $update ) ) as $result ) {
			$this->assertWPError( $result );
			$this->assertSame( 'lazy_blocks_unfiltered_html_required', $result->get_error_code() );
			$this->assertStringContainsString( 'code_output_method', $result->get_error_message() );
		}

		$update['data'] = array( 'code_output_method' => 'template' );
		$result         = $this->run_ability( 'lazy-blocks/update-block', $update );
		$this->assertNotWPError( $result );
		$this->assertSame( 'template', $result['data']['code_output_method'] );
	}

	public function test_update_code_without_unfiltered_html_is_refused() {
		wp_set_current_user( $this->create_user_without_unfiltered_html()->ID );

		$result = $this->run_ability(
			'lazy-blocks/update-block',
			array(
				'id'   => $this->block_id,
				'data' => array(
					'description'      => 'Changed',
					'code_editor_html' => '<p>Editor</p>',
				),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'lazy_blocks_unfiltered_html_required', $result->get_error_code() );
		$this->assertSame( 'Existing description', get_post_meta( $this->block_id, 'lazyblocks_description', true ) );
		$this->assertSame( '', get_post_meta( $this->block_id, 'lazyblocks_code_editor_html', true ) );

		// Data read with get-block sends the saved code back unchanged, which is allowed.
		$block                        = $this->run_ability( 'lazy-blocks/get-block', array( 'id' => $this->block_id ) );
		$block['data']['description'] = 'Changed';

		$updated = $this->run_ability(
			'lazy-blocks/update-block',
			array(
				'id'   => $this->block_id,
				'data' => $block['data'],
			)
		);

		$this->assertNotWPError( $updated );
		$this->assertSame( 'Changed', $updated['data']['description'] );
		$this->assertSame( '<p useBlockProps>Existing</p>', $updated['data']['code_frontend_html'] );
	}

	public function test_create_records_who_created_the_block() {
		wp_set_current_user( $this->admin_user );

		$password = WP_Application_Passwords::create_new_application_password( $this->admin_user, array( 'name' => wp_slash( 'Claude\\Desktop' ) ) );

		$GLOBALS['wp_rest_application_password_uuid'] = $password[1]['uuid'];
		$created = $this->run_ability( 'lazy-blocks/create-block', array( 'title' => 'Agent Block' ) );
		unset( $GLOBALS['wp_rest_application_password_uuid'] );

		$record = get_post_meta( $created['id'], LazyBlocks_Abilities::CREATED_META, true );
		$this->assertSame( $this->admin_user, $record['user_id'] );
		$this->assertSame( 'Claude\\Desktop', $record['client'] );
		$this->assertEqualsWithDelta( time(), strtotime( $record['date_gmt'] . ' UTC' ), 60 );

		$states = apply_filters( 'display_post_states', array(), get_post( $created['id'] ) );
		$this->assertSame( 'Created by AI agent', $states['lazyblocks-ability-created'] );

		$this->run_ability(
			'lazy-blocks/update-block',
			array(
				'id'   => $this->block_id,
				'data' => array( 'description' => 'Changed' ),
			)
		);
		$this->assertSame( '', get_post_meta( $this->block_id, LazyBlocks_Abilities::CREATED_META, true ) );
		$this->assertArrayNotHasKey( 'lazyblocks-ability-created', apply_filters( 'display_post_states', array(), get_post( $this->block_id ) ) );
	}
}
