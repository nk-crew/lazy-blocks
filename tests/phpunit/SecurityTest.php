<?php
/**
 * Test security fixes for RCE vulnerability (LZB-126).
 */
class SecurityTest extends WP_UnitTestCase {
	/**
	 * Block slugs created during tests that need cleanup.
	 *
	 * @var array
	 */
	private $created_blocks = array();

	/**
	 * Clean up blocks after each test.
	 */
	public function tear_down() {
		$registry = WP_Block_Type_Registry::get_instance();

		foreach ( $this->created_blocks as $block_slug ) {
			lazyblocks()->blocks()->remove_block( $block_slug );
			if ( $registry->is_registered( $block_slug ) ) {
				$registry->unregister( $block_slug );
			}
		}
		$this->created_blocks = array();

		// Reset global flag.
		global $lzb_block_builder_preview;
		$lzb_block_builder_preview = false;

		// Reset WP_Block_Supports.
		if ( class_exists( 'WP_Block_Supports' ) ) {
			WP_Block_Supports::$block_to_render = null;
		}

		parent::tear_down();
	}

	/**
	 * Helper to add a test block and track it for cleanup.
	 *
	 * @param string $slug  Block slug.
	 * @param array  $attrs Block attributes.
	 */
	private function add_test_block( $slug, $attrs = array() ) {
		$this->created_blocks[] = $slug;

		lazyblocks()->add_block(
			array_merge(
				array( 'slug' => $slug ),
				$attrs
			)
		);

		lazyblocks()->blocks()->register_block_render();
	}

	/**
	 * Helper to prepare WP_Block_Supports for render_callback calls.
	 *
	 * @param string $slug Block slug.
	 */
	private function prepare_block_supports( $slug ) {
		if ( class_exists( 'WP_Block_Supports' ) ) {
			WP_Block_Supports::$block_to_render = array(
				'blockName' => $slug,
				'attrs'     => array(),
			);
		}
	}

	/**
	 * Test that saved PHP blocks render correctly regardless of current user capabilities.
	 * This tests that blocks created by admins can be viewed by all users.
	 */
	public function test_saved_php_blocks_render_for_all_users() {
		$block_slug = 'lazyblock/test-php-saved';

		$this->add_test_block(
			$block_slug,
			array(
				'code' => array(
					'output_method'  => 'php',
					'frontend_html'  => '<?php echo "Saved block content"; ?>',
				),
			)
		);

		// Now switch to a contributor user (who cannot create PHP blocks).
		$user_id = $this->factory->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $user_id );

		// Verify contributor does not have unfiltered_html capability.
		$this->assertFalse( current_user_can( 'unfiltered_html' ) );

		// Prepare WP_Block_Supports for render_callback.
		$this->prepare_block_supports( $block_slug );

		// Try to render the saved block - should render successfully.
		// Saved blocks should work for all users, regardless of capabilities.
		$result = lazyblocks()->blocks()->render_callback(
			array( 'lazyblock' => array( 'slug' => $block_slug ) ),
			null,
			null,
			'frontend'
		);

		// Verify that the block rendered successfully.
		$this->assertNotInstanceOf( 'WP_Error', $result );
		$this->assertStringContainsString( 'Saved block content', $result );
	}

	/**
	 * Test that block builder preview blocks PHP execution for users without unfiltered_html.
	 */
	public function test_block_builder_preview_requires_unfiltered_html_capability() {
		// Create a contributor user (does not have unfiltered_html capability).
		$user_id = $this->factory->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $user_id );

		// Verify contributor does not have unfiltered_html capability.
		$this->assertFalse( current_user_can( 'unfiltered_html' ) );

		// Set the global flag to simulate block builder preview context.
		global $lzb_block_builder_preview;
		$lzb_block_builder_preview = true;

		$block_slug = 'lazyblock/test-php-preview';

		$this->add_test_block(
			$block_slug,
			array(
				'code' => array(
					'output_method'  => 'php',
					'frontend_html'  => '<?php echo "This should not execute in preview"; ?>',
				),
			)
		);

		// Prepare WP_Block_Supports for render_callback.
		$this->prepare_block_supports( $block_slug );

		// Try to render the block in preview context - should return WP_Error.
		$result = lazyblocks()->blocks()->render_callback(
			array( 'lazyblock' => array( 'slug' => $block_slug ) ),
			null,
			null,
			'frontend'
		);

		// Verify that PHP execution was blocked in preview context.
		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertEquals( 'lazy_block_cannot_execute_php', $result->get_error_code() );
	}

	/**
	 * Test that administrators with unfiltered_html can execute PHP code.
	 */
	public function test_php_execution_allowed_for_unfiltered_html_users() {
		// Create an administrator user (has unfiltered_html capability in single-site).
		$user_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		// Verify administrator has unfiltered_html capability (in single-site installations).
		// In multisite, only super admins have this capability.
		if ( ! is_multisite() ) {
			$this->assertTrue( current_user_can( 'unfiltered_html' ) );

			$block_slug = 'lazyblock/test-php-admin';

			$this->add_test_block(
				$block_slug,
				array(
					'code' => array(
						'output_method'  => 'php',
						'frontend_html'  => '<?php echo "PHP Executed"; ?>',
					),
				)
			);

			// Prepare WP_Block_Supports for render_callback.
			$this->prepare_block_supports( $block_slug );

			// Try to render the block - should execute successfully.
			$result = lazyblocks()->blocks()->render_callback(
				array( 'lazyblock' => array( 'slug' => $block_slug ) ),
				null,
				null,
				'frontend'
			);

			// Verify that PHP execution was allowed.
			$this->assertNotInstanceOf( 'WP_Error', $result );
			$this->assertStringContainsString( 'PHP Executed', $result );
		} else {
			// In multisite, skip this test as regular admins don't have unfiltered_html.
			$this->markTestSkipped( 'Skipping test in multisite environment - only super admins have unfiltered_html capability.' );
		}
	}

	/**
	 * Test that save_meta_boxes blocks PHP code fields for users without unfiltered_html.
	 */
	public function test_save_meta_boxes_blocks_php_code_for_non_privileged_users() {
		// Create a contributor user.
		$user_id = $this->factory->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $user_id );

		// Create a post to save meta to.
		$post_id = $this->factory->post->create( array(
			'post_type' => 'lazyblocks',
		) );

		// Try to save PHP code in editor HTML field.
		$data = array(
			'lazyblocks_code_editor_html'   => '<?php echo "malicious code"; ?>',
			'lazyblocks_code_frontend_html' => '<?php echo "more malicious code"; ?>',
			'lazyblocks_script_view'        => 'alert(1);',
			'lazyblocks_slug'               => 'test-block',
		);

		lazyblocks()->blocks()->save_meta_boxes( $post_id, $data );

		// Verify that unfiltered code fields were NOT saved.
		$editor_html     = get_post_meta( $post_id, 'lazyblocks_code_editor_html', true );
		$frontend_html   = get_post_meta( $post_id, 'lazyblocks_code_frontend_html', true );
		$frontend_script = get_post_meta( $post_id, 'lazyblocks_script_view', true );

		$this->assertEmpty( $editor_html, 'Editor HTML should be empty for users without unfiltered_html capability' );
		$this->assertEmpty( $frontend_html, 'Frontend HTML should be empty for users without unfiltered_html capability' );
		$this->assertEmpty( $frontend_script, 'Frontend script should be empty for users without unfiltered_html capability' );

		// Clean up.
		wp_delete_post( $post_id, true );
	}

	/**
	 * File, Image and Gallery controls have no default in the builder. A user without unfiltered HTML
	 * saves none with markup in it, while other defaults stay.
	 */
	public function test_encoded_control_default_is_not_saved_without_unfiltered_html() {
		$encoded = rawurlencode( wp_json_encode( array( 'url' => 'https://example.test/a.pdf', 'title' => '<lzb-probe>probe</lzb-probe>' ) ) );
		$post_id = $this->factory->post->create( array( 'post_type' => 'lazyblocks' ) );
		$data    = array(
			'lazyblocks_controls' => array(
				'control_f' => array( 'type' => 'file', 'name' => 'f', 'default' => $encoded ),
				'control_i' => array( 'type' => 'image', 'name' => 'i', 'default' => $encoded ),
				'control_t' => array( 'type' => 'text', 'name' => 't', 'default' => 'Text default' ),
				'control_c' => array( 'type' => 'image', 'name' => 'c', 'default' => rawurlencode( wp_json_encode( array( 'url' => 'https://example.test/a.jpg?w=1&h=2', 'alt' => 'Tom & Jerry' ) ) ) ),
				'control_j' => array( 'type' => 'file', 'name' => 'j', 'default' => rawurlencode( wp_json_encode( array( 'url' => 'javascript:void(0)' ) ) ) ),
			),
		);

		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'lzb/allow_unfiltered_html', '__return_false' );
		lazyblocks()->blocks()->save_meta_boxes( $post_id, $data );
		remove_filter( 'lzb/allow_unfiltered_html', '__return_false' );
		$controls = get_post_meta( $post_id, 'lazyblocks_controls', true );
		$this->assertSame( '', $controls['control_f']['default'] );
		$this->assertSame( '', $controls['control_i']['default'] );
		$this->assertSame( 'Text default', $controls['control_t']['default'] );
		$this->assertSame( $data['lazyblocks_controls']['control_c']['default'], $controls['control_c']['default'] );
		$this->assertSame( '', $controls['control_j']['default'] );

		lazyblocks()->blocks()->save_meta_boxes( $post_id, $data );
		$this->assertSame( $encoded, get_post_meta( $post_id, 'lazyblocks_controls', true )['control_f']['default'] );
	}

	/**
	 * Test that direct meta writes cannot bypass code field capability checks.
	 */
	public function test_direct_meta_writes_block_code_fields_for_non_privileged_users() {
		$user_id = $this->factory->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $user_id );

		$post_id = $this->factory->post->create(
			array(
				'post_type' => 'lazyblocks',
			)
		);

		$guarded_meta_keys = array(
			'lazyblocks_code_editor_html',
			'lazyblocks_code_frontend_html',
			'lazyblocks_script_view',
		);

		foreach ( $guarded_meta_keys as $meta_key ) {
			$payload = 'lazyblocks_script_view' === $meta_key ? 'alert(1);' : '<img src=x onerror=alert(1)>';

			$added = add_post_meta( $post_id, $meta_key, $payload, true );

			$this->assertFalse( $added, sprintf( 'Direct add_post_meta should be blocked for %s.', $meta_key ) );
			$this->assertEmpty( get_post_meta( $post_id, $meta_key, true ) );

			add_filter( 'lzb/allow_unfiltered_html', '__return_true' );
			$allowed_add = add_post_meta( $post_id, $meta_key, 'Safe existing template', true );
			remove_filter( 'lzb/allow_unfiltered_html', '__return_true' );

			$this->assertNotFalse( $allowed_add, sprintf( 'Privileged add_post_meta setup should work for %s.', $meta_key ) );

			$updated = update_post_meta( $post_id, $meta_key, $payload );

			$this->assertFalse( $updated, sprintf( 'Direct update_post_meta should be blocked for %s.', $meta_key ) );
			$this->assertSame( 'Safe existing template', get_post_meta( $post_id, $meta_key, true ) );
		}

		wp_delete_post( $post_id, true );
	}

	/**
	 * Without the right to block code, a block stays with or without PHP output on every way to write it.
	 */
	public function test_php_output_changes_only_with_the_right_to_block_code() {
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$method   = 'lazyblocks_code_output_method';
		$blocks   = lazyblocks()->blocks();
		$create   = function ( $value ) use ( $method ) {
			$id = $this->factory->post->create( array( 'post_type' => 'lazyblocks' ) );
			add_post_meta( $id, $method, $value );
			return $id;
		};
		$ways     = array(
			'save' => static fn( $id, $value ) => $blocks->save_meta_boxes( $id, array( $method => $value ) ),
			'rest' => static function ( $id, $value ) {
				$request = new WP_REST_Request( 'POST', '/lazy-blocks/v1/update-block-data' );
				$request->set_param( 'post_id', $id );
				$request->set_param( 'data', array( 'code_output_method' => $value ) );
				return rest_do_request( $request )->get_data()['warning'] ?? '';
			},
			'meta' => static fn( $id, $value ) => update_post_meta( $id, $method, $value ),
		);
		$no_right = static fn() => false;

		foreach ( $ways as $way => $write ) {
			foreach ( array( array( 'html', 'php' ), array( 'template', 'php' ), array( 'php', 'html' ), array( 'php', 'template' ), array( 'php', '' ), array( 'html', 'template' ), array( 'template', 'html' ), array( 'php', 'php' ) ) as list( $from, $to ) ) {
				$id      = $create( $from );
				$allowed = ( 'php' === $from ) === ( 'php' === $to );
				$label   = "$way: $from to $to";

				add_filter( 'lzb/allow_unfiltered_html', $no_right );
				$result = $write( $id, $to );
				remove_filter( 'lzb/allow_unfiltered_html', $no_right );
				$this->assertSame( $allowed ? $to : $from, get_post_meta( $id, $method, true ), $label );
				if ( 'rest' === $way ) {
					$this->assertSame( $allowed, '' === $result, $label );
				}

				$write( $id, $to );
				$this->assertSame( $to, get_post_meta( $id, $method, true ), "$label, with the right" );
			}
		}
	}

	/**
	 * An imported block gets PHP output only from a user with the right to block code.
	 */
	public function test_import_sets_php_output_only_with_the_right_to_block_code() {
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$no_right = static fn() => false;
		$data     = array(
			'title' => 'Imported PHP',
			'slug'  => 'lazyblock/imported-php',
			'code'  => array( 'output_method' => 'php' ),
		);

		add_filter( 'lzb/allow_unfiltered_html', $no_right );
		$without = lazyblocks()->tools()->import_block( $data );
		remove_filter( 'lzb/allow_unfiltered_html', $no_right );
		$this->assertSame( '', get_post_meta( $without, 'lazyblocks_code_output_method', true ) );

		wp_delete_post( $without, true );
		$with = lazyblocks()->tools()->import_block( $data );
		$this->assertSame( 'php', get_post_meta( $with, 'lazyblocks_code_output_method', true ) );
	}

	/**
	 * XML-RPC updates custom fields by their ID.
	 */
	public function test_custom_fields_updated_by_id_follow_the_right_to_block_code() {
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'administrator' ) ) );
		$id       = $this->factory->post->create( array( 'post_type' => 'lazyblocks' ) );
		$no_right = static fn() => false;

		foreach (
			array(
				array( 'lazyblocks_code_output_method', 'html', 'php', false ),
				array( 'lazyblocks_code_output_method', 'html', 'template', true ),
				array( 'lazyblocks_code_frontend_html', 'Old', 'New', false ),
				array( 'lazyblocks_description', 'Old', 'New', true ),
			) as list( $key, $old, $new, $allowed )
		) {
			$meta_id = add_post_meta( $id, $key, $old );

			add_filter( 'lzb/allow_unfiltered_html', $no_right );
			update_metadata_by_mid( 'post', $meta_id, $new );
			remove_filter( 'lzb/allow_unfiltered_html', $no_right );
			$this->assertSame( $allowed ? $new : $old, get_post_meta( $id, $key, true ), "$key: $new" );

			update_metadata_by_mid( 'post', $meta_id, $new );
			$this->assertSame( $new, get_post_meta( $id, $key, true ), "$key: $new, with the right" );
			delete_post_meta( $id, $key );
		}
	}

	/**
	 * The title of a block can hold markup, and the labels of its actions keep it as text.
	 */
	public function test_block_title_stays_inside_the_labels_of_row_actions() {
		$admin = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
		$admin->add_cap( 'unfiltered_html', false );
		wp_set_current_user( $admin->ID );
		kses_init();
		$post = self::factory()->post->create_and_get(
			array(
				'post_type'  => 'lazyblocks',
				'post_title' => 'Card <a title=" data-probe=1 ">one</a> & two',
			)
		);
		kses_remove_filters();
		$this->assertStringContainsString( 'data-probe', $post->post_title );

		$actions = lazyblocks()->blocks()->post_row_actions( array( 'edit' => '' ), $post );
		foreach ( array( 'duplicate', 'export', 'activate' ) as $action ) {
			$tag = new WP_HTML_Tag_Processor( $actions[ $action ] );
			$tag->next_tag( 'a' );
			$this->assertNull( $tag->get_attribute( 'data-probe' ), $action );
			$this->assertStringContainsString( html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' ), $tag->get_attribute( 'aria-label' ) );
		}
	}

	/**
	 * Custom fields can also be removed, renamed, and changed in a revision.
	 */
	public function test_custom_fields_keep_block_code_in_every_request() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		wp_get_current_user()->add_cap( 'edit_lazyblock' );
		$method   = 'lazyblocks_code_output_method';
		$code     = 'lazyblocks_code_frontend_html';
		$blocks   = lazyblocks()->blocks();
		$meta_id  = static fn( $id, $key ) => array_key_first( array_filter( array_column( has_meta( $id ), 'meta_key', 'meta_id' ), static fn( $name ) => $name === $key ) );
		$requests = array(
			'delete' => static fn( $id, $key ) => edit_post(
				array(
					'post_ID'    => $id,
					'deletemeta' => array( $meta_id( $id, $key ) => 1 ),
				)
			),
			'rename' => static fn( $id, $key ) => edit_post(
				array(
					'post_ID' => $id,
					'meta'    => array(
						$meta_id( $id, $key ) => array(
							'key'   => 'renamed',
							'value' => 'x',
						),
					),
				)
			),
			'xmlrpc' => static fn( $id, $key ) => ( new wp_xmlrpc_server() )->set_custom_fields( $id, array( array( 'id' => $meta_id( $id, $key ) ) ) ),
		);
		$create   = static function ( $method_value ) use ( $blocks, $method, $code ) {
			$id = self::factory()->post->create( array( 'post_type' => 'lazyblocks' ) );
			$blocks->save_meta_boxes(
				$id,
				array(
					'lazyblocks_slug'        => 'removal',
					'lazyblocks_description' => 'Text',
					$method                  => $method_value,
					$code                    => '<p>Code</p>',
				),
				'rest'
			);
			return $id;
		};

		foreach ( $requests as $name => $request ) {
			foreach (
				array(
					array( 'php', $method, false ),
					array( 'php', $code, false ),
					array( 'template', $method, true ),
					array( 'php', 'lazyblocks_description', true ),
				) as list( $method_value, $key, $allowed )
			) {
				$id = $create( $method_value );

				add_filter( 'lzb/allow_unfiltered_html', '__return_false' );
				$request( $id, $key );
				remove_filter( 'lzb/allow_unfiltered_html', '__return_false' );
				$this->assertSame( ! $allowed, metadata_exists( 'post', $id, $key ), "$name: $key" );

				$id = $create( $method_value );
				$request( $id, $key );
				$this->assertFalse( metadata_exists( 'post', $id, $key ), "$name: $key, with the right" );
			}
		}

		// Such a user still deletes the whole block.
		$id = $create( 'php' );
		add_filter( 'lzb/allow_unfiltered_html', '__return_false' );
		wp_delete_post( $id, true );
		$this->assertSame( array(), has_meta( $id ) );
	}

	/**
	 * An update turns the old setting of PHP output into the new one.
	 */
	public function test_old_php_setting_changes_only_with_the_right_to_block_code() {
		$id  = self::factory()->post->create( array( 'post_type' => 'lazyblocks' ) );
		$key = 'lazyblocks_code_use_php';
		add_post_meta( $id, $key, 'false' );

		add_filter( 'lzb/allow_unfiltered_html', '__return_false' );
		update_post_meta( $id, $key, 'true' );
		$this->assertSame( 'false', get_post_meta( $id, $key, true ) );
		update_post_meta( $id, $key, 'deprecated' );
		$this->assertSame( 'deprecated', get_post_meta( $id, $key, true ) );

		remove_filter( 'lzb/allow_unfiltered_html', '__return_false' );
		add_filter( 'lzb/allow_unfiltered_html', '__return_true' );
		update_post_meta( $id, $key, 'true' );
		$this->assertSame( 'true', get_post_meta( $id, $key, true ) );
	}

	/**
	 * The upgrade runs on the first page view, so nobody may be signed in.
	 */
	public function test_php_blocks_from_old_versions_are_migrated_for_a_visitor() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id = $this->factory->post->create( array( 'post_type' => 'lazyblocks' ) );
		update_post_meta( $id, 'lazyblocks_code_use_php', 'true' );
		wp_set_current_user( 0 );

		( new ReflectionClass( 'LazyBlocks_Migration' ) )->newInstanceWithoutConstructor()->v_2_1_0();

		$this->assertSame( 'php', get_post_meta( $id, 'lazyblocks_code_output_method', true ) );
	}

	/**
	 * Build a block whose template prints a WYSIWYG control value saved in post meta.
	 *
	 * @param string $slug Block slug.
	 */
	private function add_meta_wysiwyg_block( $slug ) {
		$this->add_test_block(
			$slug,
			array(
				'controls' => array(
					'control_1' => array(
						'type'         => 'rich_text',
						'name'         => 'content',
						'save_in_meta' => 'true',
					),
				),
				'code'     => array( 'frontend_html' => '<div class="lzb-content">{{{content}}}</div>' ),
			)
		);
	}

	/**
	 * A WYSIWYG control value saved in post meta by a signed-in user without the right to
	 * unfiltered HTML keeps only the markup that post content allows when the template prints it.
	 */
	public function test_meta_wysiwyg_value_is_filtered_for_users_without_unfiltered_html() {
		$block_slug = 'lazyblock/test-meta-wysiwyg';
		$this->add_meta_wysiwyg_block( $block_slug );

		$author_id = $this->factory->user->create( array( 'role' => 'author' ) );
		$post_id   = $this->factory->post->create(
			array(
				'post_author' => $author_id,
				'post_status' => 'publish',
			)
		);

		wp_set_current_user( $author_id );
		$this->assertFalse( current_user_can( 'unfiltered_html' ) );

		// Safe formatting next to a tag that post content does not allow.
		update_post_meta( $post_id, 'content', '<p>Intro text</p><lzb-probe>probe</lzb-probe>' );

		$GLOBALS['post'] = get_post( $post_id );
		setup_postdata( $GLOBALS['post'] );
		$this->prepare_block_supports( $block_slug );
		$result = lazyblocks()->blocks()->render_callback(
			array( 'lazyblock' => array( 'slug' => $block_slug ) ),
			null,
			null,
			'frontend'
		);
		wp_reset_postdata();

		$this->assertNotInstanceOf( 'WP_Error', $result );
		// Safe formatting stays.
		$this->assertStringContainsString( 'Intro text', $result );
		// A tag post content does not allow is dropped, the same as the post content of this user.
		$this->assertStringNotContainsString( '<lzb-probe>', $result );
		$this->assertSame( '<p>Intro text</p>probe', get_post_meta( $post_id, 'content', true ) );

		// Custom fields can hold an array.
		update_post_meta( $post_id, 'content', array( 'content' => array( '<p>Intro text</p><lzb-probe>probe</lzb-probe>', 5 ) ) );
		$this->assertSame( array( 'content' => array( '<p>Intro text</p>probe', 5 ) ), get_post_meta( $post_id, 'content', true ) );
	}

	/**
	 * A Code Editor value in post meta follows the same rule, and code without a tag keeps its characters.
	 */
	public function test_meta_code_editor_value_is_filtered_for_users_without_unfiltered_html() {
		$this->add_test_block(
			'lazyblock/test-meta-code',
			array(
				'controls' => array(
					'control_1' => array(
						'type'         => 'code_editor',
						'name'         => 'test_meta_code',
						'save_in_meta' => 'true',
					),
				),
			)
		);
		$post_id = self::factory()->post->create();
		$code    = 'if (a < b && c > d) {}';

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		update_post_meta( $post_id, 'test_meta_code', '<p>Intro text</p><lzb-probe>probe</lzb-probe>' );
		$this->assertSame( '<p>Intro text</p>probe', get_post_meta( $post_id, 'test_meta_code', true ) );
		update_post_meta( $post_id, 'test_meta_code', $code );
		$this->assertSame( $code, get_post_meta( $post_id, 'test_meta_code', true ) );

		if ( ! is_multisite() ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
			update_post_meta( $post_id, 'test_meta_code', '<lzb-probe>probe</lzb-probe>' );
			$this->assertSame( '<lzb-probe>probe</lzb-probe>', get_post_meta( $post_id, 'test_meta_code', true ) );
		}
	}

	/**
	 * The editor sends back every meta value. One the post already has keeps its markup when an
	 * author without unfiltered HTML saves another one, and the value the author changes follows the rule.
	 */
	public function test_meta_html_value_that_the_author_did_not_change_keeps_its_markup() {
		$this->add_test_block(
			'lazyblock/test-meta-unchanged',
			array(
				'controls' => array(
					'control_1' => array(
						'type'         => 'code_editor',
						'name'         => 'test_meta_embed',
						'save_in_meta' => 'true',
					),
					'control_2' => array(
						'type'         => 'rich_text',
						'name'         => 'test_meta_intro',
						'save_in_meta' => 'true',
					),
				),
			)
		);
		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		$post_id   = self::factory()->post->create( array( 'post_author' => $author_id ) );
		$embed     = "<iframe src=\"https://example.test/embed\"></iframe>\n<lzb-probe>probe</lzb-probe>";
		add_post_meta( $post_id, 'test_meta_embed', wp_slash( $embed ) );
		add_post_meta( $post_id, 'test_meta_intro', wp_slash( $embed ) );

		wp_set_current_user( $author_id );
		$request = new WP_REST_Request( 'POST', "/wp/v2/posts/{$post_id}" );
		$request->set_body_params(
			array(
				'meta' => array(
					'test_meta_embed' => $embed,
					'test_meta_intro' => '<p>New</p><lzb-probe>probe</lzb-probe>',
				),
			)
		);
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( $embed, get_post_meta( $post_id, 'test_meta_embed', true ) );
		$this->assertSame( '<p>New</p>probe', get_post_meta( $post_id, 'test_meta_intro', true ) );

		// The custom fields of the post screen send line breaks as CRLF.
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$meta_id = array_column( has_meta( $post_id ), 'meta_id', 'meta_key' )['test_meta_embed'];
		$this->assertTrue( update_meta( (int) $meta_id, 'test_meta_embed', wp_slash( str_replace( "\n", "\r\n", $embed ) ) ) );
		$this->assertSame( $embed, get_post_meta( $post_id, 'test_meta_embed', true ) );

		// A textarea drops the first line break of its value.
		wp_set_current_user( 0 );
		update_post_meta( $post_id, 'test_meta_embed', wp_slash( "\n" . $embed ) );
		wp_set_current_user( $author_id );
		$this->assertTrue( update_meta( (int) $meta_id, 'test_meta_embed', wp_slash( $embed ) ) );
		$this->assertSame( "\n" . $embed, get_post_meta( $post_id, 'test_meta_embed', true ) );
		wp_set_current_user( 0 );
		update_post_meta( $post_id, 'test_meta_embed', wp_slash( "\n\n" . $embed ) );
		wp_set_current_user( $author_id );
		$this->assertTrue( update_meta( (int) $meta_id, 'test_meta_embed', wp_slash( "\r\n" . str_replace( "\n", "\r\n", $embed ) ) ) );
		$this->assertSame( "\n\n" . $embed, get_post_meta( $post_id, 'test_meta_embed', true ) );

		// Every row of a key keeps the value that the save sends back.
		wp_set_current_user( 0 );
		add_post_meta( $post_id, 'test_meta_intro', wp_slash( $embed ) );
		update_post_meta( $post_id, 'test_meta_intro', wp_slash( $embed ) );
		wp_set_current_user( $author_id );
		update_post_meta( $post_id, 'test_meta_intro', wp_slash( $embed ) );
		$this->assertSame( array( $embed, $embed ), get_post_meta( $post_id, 'test_meta_intro' ) );

		// A value that another post got before does not count as the one this post has.
		$other_id = self::factory()->post->create( array( 'post_author' => $author_id ) );
		add_post_meta( $other_id, 'test_meta_embed', wp_slash( $embed ) );
		wp_set_current_user( 0 );
		update_post_meta( $post_id, 'test_meta_embed', wp_slash( $embed ) );
		wp_set_current_user( $author_id );
		update_post_meta( $post_id, 'test_meta_embed', '' );
		$this->assertSame( '', get_post_meta( $post_id, 'test_meta_embed', true ) );
	}

	/**
	 * The `lzb/prepare_block_attribute` filter can register another key than the block reads.
	 */
	public function test_meta_wysiwyg_value_is_filtered_under_a_changed_key() {
		$change_key = static fn( $data ) => array_merge( $data, isset( $data['meta'] ) ? array( 'meta' => 'moved_content' ) : array() );
		add_filter( 'lzb/prepare_block_attribute', $change_key );
		$this->add_meta_wysiwyg_block( 'lazyblock/test-meta-wysiwyg-key' );
		remove_filter( 'lzb/prepare_block_attribute', $change_key );

		$post_id = $this->factory->post->create();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'author' ) ) );
		foreach ( array( 'content', 'moved_content' ) as $key ) {
			update_post_meta( $post_id, $key, '<p>Intro text</p><lzb-probe>probe</lzb-probe>' );
			$this->assertSame( '<p>Intro text</p>probe', get_post_meta( $post_id, $key, true ), $key );
		}
	}

	/**
	 * A user allowed to post unfiltered HTML keeps their markup in a WYSIWYG meta value.
	 */
	public function test_meta_wysiwyg_value_is_kept_for_users_with_unfiltered_html() {
		$block_slug = 'lazyblock/test-meta-wysiwyg-admin';
		$this->add_meta_wysiwyg_block( $block_slug );

		$admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$post_id  = $this->factory->post->create(
			array(
				'post_author' => $admin_id,
				'post_status' => 'publish',
			)
		);

		wp_set_current_user( $admin_id );
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$this->markTestSkipped( 'Multisite withholds unfiltered_html from a single-site administrator.' );
		}

		$markup = '<p>Intro text</p><iframe src="https://example.com/embed"></iframe>';
		update_post_meta( $post_id, 'content', $markup );
		$this->assertSame( $markup, get_post_meta( $post_id, 'content', true ) );

		// This filter is about the right to block code.
		add_filter( 'lzb/allow_unfiltered_html', '__return_false' );
		$markup .= '<svg><path d="M0 0"/></svg>';
		update_post_meta( $post_id, 'content', $markup );
		remove_filter( 'lzb/allow_unfiltered_html', '__return_false' );
		$this->assertSame( $markup, get_post_meta( $post_id, 'content', true ) );
	}

	/**
	 * The editor sends back every meta field, also the default a user did not touch.
	 */
	public function test_meta_wysiwyg_default_is_kept_for_users_without_unfiltered_html() {
		$default = '<p>Intro text</p><iframe src="https://example.com/embed"></iframe>';
		$this->add_test_block(
			'lazyblock/test-meta-wysiwyg-default',
			array(
				'controls' => array(
					'control_1' => array(
						'type'         => 'rich_text',
						'name'         => 'content',
						'save_in_meta' => 'true',
						'default'      => $default,
					),
				),
			)
		);

		$post_id = $this->factory->post->create();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'author' ) ) );

		update_post_meta( $post_id, 'content', $default );
		$this->assertSame( $default, get_post_meta( $post_id, 'content', true ) );

		update_post_meta( $post_id, 'content', $default . '<p>New</p>' );
		$this->assertSame( '<p>Intro text</p><p>New</p>', get_post_meta( $post_id, 'content', true ) );
	}

	/**
	 * A write without a current user, such as cron or WP-CLI, keeps the markup.
	 */
	public function test_meta_wysiwyg_value_is_kept_on_a_write_without_a_current_user() {
		$block_slug = 'lazyblock/test-meta-wysiwyg-nouser';
		$this->add_meta_wysiwyg_block( $block_slug );

		$post_id = $this->factory->post->create( array( 'post_status' => 'publish' ) );

		wp_set_current_user( 0 );
		$this->assertFalse( is_user_logged_in() );

		$markup = '<p>Intro text</p><iframe src="https://example.com/embed"></iframe><svg><path d="M0 0"/></svg>';
		update_post_meta( $post_id, 'content', $markup );
		$this->assertSame( $markup, get_post_meta( $post_id, 'content', true ) );
	}
}
