<?php
/**
 * Permission checks of the block builder REST routes and admin block actions.
 */
class RestPermissionTest extends WP_UnitTestCase {
	/**
	 * Administrator user id.
	 *
	 * @var int
	 */
	private $admin_user;

	/**
	 * Editor user id (edit_posts, no Lazy Blocks edit capabilities).
	 *
	 * @var int
	 */
	private $editor_user;

	/**
	 * Lazy block post id.
	 *
	 * @var int
	 */
	private $block_id;

	/**
	 * Regular post id.
	 *
	 * @var int
	 */
	private $post_id;

	/**
	 * Set up users, posts and the REST server.
	 */
	public function set_up() {
		parent::set_up();

		lazyblocks()->blocks()->register_post_type();
		lazyblocks()->blocks()->sync_role_caps();

		$this->admin_user  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->editor_user = self::factory()->user->create( array( 'role' => 'editor' ) );

		$this->block_id = self::factory()->post->create(
			array(
				'post_type'   => 'lazyblocks',
				'post_status' => 'publish',
				'post_author' => $this->admin_user,
			)
		);
		$this->post_id  = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_author' => $this->editor_user,
			)
		);

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );
	}

	/**
	 * Reset the REST server and preview globals.
	 */
	public function tear_down() {
		global $wp_rest_server, $lzb_block_builder_preview;
		$wp_rest_server            = null;
		$lzb_block_builder_preview = false;

		if ( class_exists( 'WP_Block_Supports' ) ) {
			WP_Block_Supports::$block_to_render = null;
		}

		unset( $_GET['lazyblocks_duplicate_block_nonce'], $_GET['lazyblocks_activate_complete'], $_GET['lazyblocks_activation_type'], $_GET['lazyblocks_block_id'], $_GET['lazyblocks_duplicate_complete'] );

		remove_all_filters( 'wp_redirect' );
		remove_all_filters( 'lzb/block_render/callback' );

		parent::tear_down();
	}

	/**
	 * Send a POST request to a plugin route.
	 *
	 * @param string $route  Route without namespace.
	 * @param array  $params Body params.
	 *
	 * @return WP_REST_Response
	 */
	private function post( $route, $params ) {
		$request = new WP_REST_Request( 'POST', '/lazy-blocks/v1/' . $route );
		$request->set_body_params( $params );

		return rest_do_request( $request );
	}

	/**
	 * Run a callback that ends in wp_safe_redirect() + exit, and return the redirect location.
	 *
	 * @param callable $callback Callback.
	 *
	 * @return string|null Location, or null when no redirect happened.
	 */
	private function catch_redirect( $callback ) {
		add_filter(
			'wp_redirect',
			function ( $location ) {
				throw new RuntimeException( $location );
			}
		);

		try {
			$callback();
		} catch ( RuntimeException $e ) {
			return $e->getMessage();
		}

		return null;
	}

	/**
	 * Run an admin notice handler of a fresh tools instance and return the printed notices.
	 *
	 * @param string $handler Handler method name.
	 *
	 * @return string
	 */
	private function render_notices( $handler ) {
		$tools = new LazyBlocks_Tools( new LazyBlocks_Field_Group_Admin( lazyblocks()->field_groups() ) );
		$tools->$handler();

		ob_start();
		$tools->admin_notices();

		return ob_get_clean();
	}

	/**
	 * Editor granted edit_lazyblocks, who still cannot edit a block of another author.
	 *
	 * @return int User id.
	 */
	private function create_block_editor_without_post_cap() {
		$user_id = self::factory()->user->create( array( 'role' => 'editor' ) );
		get_userdata( $user_id )->add_cap( 'edit_lazyblocks' );

		return $user_id;
	}

	/**
	 * Builder preview data with Handlebars output.
	 *
	 * @param string $output_method Output method.
	 *
	 * @return array
	 */
	private function preview_params( $output_method = 'html' ) {
		return array(
			'context'    => 'frontend',
			'attributes' => array(),
			'block'      => array(
				'slug'               => 'rest-preview-test',
				'code_output_method' => $output_method,
				'code_frontend_html' => 'php' === $output_method ? '<?php echo "php-ran"; ?>' : 'preview-output',
			),
		);
	}

	public function test_block_definition_routes_require_edit_lazyblocks() {
		$collection = '/wp/v2/lazyblocks';
		$single     = $collection . '/' . $this->block_id;

		foreach ( array( 0 => 401, $this->editor_user => 403 ) as $user_id => $status ) {
			wp_set_current_user( $user_id );

			foreach ( array( $collection, $single ) as $route ) {
				$response = rest_do_request( new WP_REST_Request( 'GET', $route ) );

				$this->assertSame( $status, $response->get_status(), $route );
			}
		}

		foreach ( array( $this->admin_user, $this->create_block_editor_without_post_cap() ) as $user_id ) {
			wp_set_current_user( $user_id );

			$list = rest_do_request( new WP_REST_Request( 'GET', $collection ) );
			$item = rest_do_request( new WP_REST_Request( 'GET', $single ) );

			$this->assertSame( 200, $list->get_status() );
			$this->assertContains( $this->block_id, array_column( $list->get_data(), 'id' ) );
			$this->assertSame( 200, $item->get_status() );
			$this->assertSame( $this->block_id, $item->get_data()['id'] );
		}
	}

	/**
	 * WordPress finds a route in any letter case.
	 *
	 * @testWith ["lzb_field_group"]
	 *           ["LZB_Field_Group"]
	 */
	public function test_field_group_routes_require_edit_lazyblocks( $base ) {
		$id = self::factory()->post->create( array( 'post_type' => LazyBlocks_Field_Groups::POST_TYPE, 'post_status' => 'publish' ) );

		foreach ( array( 0 => 401, $this->editor_user => 403, $this->admin_user => 200 ) as $user_id => $status ) {
			wp_set_current_user( $user_id );

			foreach ( array( "/wp/v2/{$base}", "/wp/v2/{$base}\n", "/wp/v2/{$base}/{$id}" ) as $route ) {
				$this->assertSame( $status, rest_do_request( new WP_REST_Request( 'GET', $route ) )->get_status(), $route );
			}
		}
	}

	public function test_block_definition_edit_read_allows_existing_block_edit_permission() {
		get_userdata( $this->editor_user )->add_cap( 'edit_lazyblock' );
		wp_set_current_user( $this->editor_user );
		$this->assertTrue( current_user_can( 'edit_post', $this->block_id ) );
		$this->assertFalse( current_user_can( 'edit_lazyblocks' ) );
		$route = '/wp/v2/lazyblocks/' . $this->block_id;

		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( array( 'context' => 'edit' ) );
		$edit = rest_do_request( $request );

		$this->assertSame( 200, $edit->get_status() );
		$this->assertSame( $this->block_id, $edit->get_data()['id'] );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', $route ) )->get_status() );
		$this->assertSame( 403, rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/lazyblocks' ) )->get_status() );
	}

	public function test_update_block_data_refuses_regular_post() {
		wp_set_current_user( $this->editor_user );

		$response = $this->post(
			'update-block-data',
			array(
				'post_id' => $this->post_id,
				'data'    => array( 'description' => 'injected' ),
			)
		);

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( '', get_post_meta( $this->post_id, 'lazyblocks_description', true ) );
	}

	public function test_update_block_data_refuses_regular_post_for_admin() {
		wp_set_current_user( $this->admin_user );

		$response = $this->post(
			'update-block-data',
			array(
				'post_id' => $this->post_id,
				'data'    => array( 'description' => 'injected' ),
			)
		);

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( '', get_post_meta( $this->post_id, 'lazyblocks_description', true ) );
	}

	public function test_update_block_data_refuses_user_who_cannot_edit_block() {
		wp_set_current_user( $this->editor_user );

		$response = $this->post(
			'update-block-data',
			array(
				'post_id' => $this->block_id,
				'data'    => array( 'description' => 'injected' ),
			)
		);

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( '', get_post_meta( $this->block_id, 'lazyblocks_description', true ) );
	}

	public function test_update_block_data_allows_block_editor() {
		wp_set_current_user( $this->admin_user );

		$response = $this->post(
			'update-block-data',
			array(
				'post_id' => $this->block_id,
				'data'    => array( 'description' => 'Saved description' ),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'Saved description', get_post_meta( $this->block_id, 'lazyblocks_description', true ) );
	}

	public function test_update_block_data_keeps_settings_missing_from_the_request() {
		wp_set_current_user( $this->admin_user );
		$controls = array( 'control_a' => array( 'type' => 'text', 'name' => 'heading' ) );
		$stored   = array(
			'lazyblocks_slug'               => 'kept',
			'lazyblocks_description'        => 'Kept description',
			'lazyblocks_code_frontend_html' => '<p>Kept</p>',
			'lazyblocks_controls'           => $controls,
			'lazyblocks_supports_anchor'    => 'true',
		);
		foreach ( $stored as $key => $value ) {
			update_post_meta( $this->block_id, $key, $value );
		}

		$response = $this->post(
			'update-block-data',
			array(
				'post_id' => $this->block_id,
				'data'    => array(
					'category'    => 'design',
					'description' => '',
				),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'design', get_post_meta( $this->block_id, 'lazyblocks_category', true ) );
		// An empty value clears the setting.
		$this->assertFalse( metadata_exists( 'post', $this->block_id, 'lazyblocks_description' ) );
		unset( $stored['lazyblocks_description'] );
		foreach ( $stored as $key => $value ) {
			$this->assertSame( $value, get_post_meta( $this->block_id, $key, true ), $key );
		}
	}

	public function test_update_block_data_saves_and_clears_zeros_and_backslashes() {
		wp_set_current_user( $this->admin_user );
		update_post_meta( $this->block_id, 'lazyblocks_code_frontend_html', '<p>Old</p>' );

		foreach ( array( '0', '', 'C:\\\\notes', 'C:\\notes', '' ) as $value ) {
			$this->post(
				'update-block-data',
				array(
					'post_id' => $this->block_id,
					'data'    => array(
						'code_frontend_html' => $value,
						'description'        => $value,
					),
				)
			);

			$this->assertSame( $value, get_post_meta( $this->block_id, 'lazyblocks_code_frontend_html', true ) );
			$this->assertSame( $value, get_post_meta( $this->block_id, 'lazyblocks_description', true ) );
		}
	}

	public function test_update_block_data_fills_settings_stored_as_empty_rows() {
		wp_set_current_user( $this->admin_user );
		delete_post_meta( $this->block_id, 'lazyblocks_slug' );
		add_post_meta( $this->block_id, 'lazyblocks_slug', '' );
		add_post_meta( $this->block_id, 'lazyblocks_description', '' );

		$this->post(
			'update-block-data',
			array(
				'post_id' => $this->block_id,
				'data'    => array( 'description' => 'New' ),
			)
		);

		$this->assertSame( 'New', get_post_meta( $this->block_id, 'lazyblocks_description', true ) );
		$this->assertNotSame( '', get_post_meta( $this->block_id, 'lazyblocks_slug', true ) );
	}

	public function test_a_setting_removed_by_the_write_filter_is_cleared() {
		wp_set_current_user( $this->admin_user );
		update_post_meta( $this->block_id, 'lazyblocks_description', 'Old' );
		$remove = static function ( $data ) {
			unset( $data['lazyblocks_description'] );
			return $data;
		};
		add_filter( 'lzb/block_data_before_write', $remove );
		$this->post(
			'update-block-data',
			array(
				'post_id' => $this->block_id,
				'data'    => array( 'description' => 'New' ),
			)
		);
		remove_filter( 'lzb/block_data_before_write', $remove );

		$this->assertSame( '', get_post_meta( $this->block_id, 'lazyblocks_description', true ) );
	}

	public function test_update_block_data_warns_when_block_code_cannot_be_saved() {
		wp_set_current_user( $this->admin_user );
		update_post_meta( $this->block_id, 'lazyblocks_code_frontend_html', '<p>Saved fixture</p>' );
		add_filter( 'lzb/allow_unfiltered_html', '__return_false' );
		try {
			$response = $this->post(
				'update-block-data',
				array(
					'post_id' => $this->block_id,
					'data'    => array(
						'description' => 'Allowed edit',
						'code_frontend_html' => '<p>Edited fixture</p>',
					),
				)
			);
			$this->assertSame( 200, $response->get_status() );
			$this->assertSame( 'Allowed edit', get_post_meta( $this->block_id, 'lazyblocks_description', true ) );
			$this->assertSame( '<p>Saved fixture</p>', get_post_meta( $this->block_id, 'lazyblocks_code_frontend_html', true ) );
			$this->assertSame(
				'The block settings were saved. Your account cannot save changes to block code.',
				$response->get_data()['warning'] ?? null
			);
			$protected_style = static fn() => array( 'lazyblocks_style_block' );
			add_filter( 'lzb/unfiltered_block_meta_keys', $protected_style );
			try {
				$response = $this->post(
					'update-block-data',
					array(
						'post_id' => $this->block_id,
						'data'    => array( 'style_block' => '.example { color: red; }' ),
					)
				);
				$this->assertSame( 200, $response->get_status() );
				$this->assertSame( '', get_post_meta( $this->block_id, 'lazyblocks_style_block', true ) );
				$this->assertSame(
					'The block settings were saved. Your account cannot save changes to block code.',
					$response->get_data()['warning'] ?? null
				);
			} finally {
				remove_filter( 'lzb/unfiltered_block_meta_keys', $protected_style );
			}
		} finally {
			remove_filter( 'lzb/allow_unfiltered_html', '__return_false' );
		}
	}

	public function test_block_builder_preview_refuses_user_without_edit_lazyblocks() {
		wp_set_current_user( $this->editor_user );

		$response = $this->post( 'block-builder-preview', $this->preview_params() );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'lazy_block_cannot_preview', $response->get_data()['code'] );
	}

	public function test_block_builder_preview_allows_edit_lazyblocks_user() {
		wp_set_current_user( $this->admin_user );

		$response = $this->post( 'block-builder-preview', $this->preview_params() );

		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( 'preview-output', $response->get_data()['response'] );
	}

	public function test_block_builder_preview_applies_selected_style_to_both_templates() {
		wp_set_current_user( $this->admin_user );

		$params                                = $this->preview_params();
		$params['block']['code_frontend_html'] = '<article useBlockProps>Frontend</article>';
		$params['block']['code_editor_html']   = '<section useBlockProps class="template">Editor</section>';
		$params['block']['code_single_output'] = 'false';
		$params['block']['styles']             = array( array( 'name' => 'outline', 'label' => 'Outline' ) );
		$params['styleVariation']              = 'outline';

		foreach ( array( 'frontend' => 'ARTICLE', 'editor' => 'SECTION' ) as $context => $tag ) {
			$params['context'] = $context;
			$response          = $this->post( 'block-builder-preview', $params );

			$this->assertSame( 200, $response->get_status(), $context );
			$processor = new WP_HTML_Tag_Processor( $response->get_data()['response'] );
			$this->assertTrue( $processor->next_tag( $tag ), $context );
			$this->assertTrue( $processor->has_class( 'is-style-outline' ), $context );
			$this->assertNull( $processor->get_attribute( 'useblockprops' ), $context );
		}
	}

	public function test_preview_gives_a_block_only_a_context_post_the_user_can_read() {
		$slug = 'lazyblock/context-preview-test';
		lazyblocks()->add_block(
			array(
				'slug' => $slug,
				'code' => array(
					'output_method'     => 'php',
					'single_output'     => true,
					'frontend_callback' => static function () {},
				),
			)
		);
		$seen    = null;
		$capture = static function ( $attributes, $content, $block, $location, $context ) use ( &$seen ) {
			$seen = $context;
			return $attributes;
		};
		add_filter( 'lzb/block_render/attributes', $capture, 10, 5 );

		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$draft  = static fn( $user ) => self::factory()->post->create( array( 'post_status' => 'draft', 'post_author' => $user ) );
		$own    = $draft( $author );
		$other  = $draft( $this->editor_user );
		$read   = static function ( $user, $id ) use ( &$seen, $slug ) {
			wp_set_current_user( $user );
			LazyBlocks_Rest::render_block( $slug, array( 'lazyblock' => array( 'slug' => $slug ) ), 0, 'frontend', array( 'postId' => $id, 'postType' => 'post', 'fixture' => 'kept' ) );
			return $seen;
		};

		try {
			foreach ( array( $this->post_id, $own, 'theme//single' ) as $id ) {
				$this->assertSame( array( 'postId' => $id, 'postType' => 'post', 'fixture' => 'kept' ), $read( $author, $id ) );
			}
			$this->assertSame( array( 'fixture' => 'kept' ), $read( $author, $other ) );
			$this->assertSame( array( 'fixture' => 'kept' ), $read( $author, $other . 'a' ) );
			$this->assertSame( $other, $read( $this->editor_user, $other )['postId'] );

			// The capabilities of this type do not follow from each other, and its posts are not public.
			register_post_type(
				'lzb_test_book',
				array(
					'show_in_rest'    => true,
					'capability_type' => 'lzb_test_book',
				)
			);
			$book = self::factory()->post->create( array( 'post_type' => 'lzb_test_book' ) );
			$this->assertSame( array( 'fixture' => 'kept' ), $read( $author, $book ) );
			wp_get_current_user()->add_cap( 'edit_lzb_test_book' );
			$this->assertSame( $book, $read( $author, $book )['postId'] ?? null );
		} finally {
			remove_filter( 'lzb/block_render/attributes', $capture, 10 );
			lazyblocks()->blocks()->remove_block( $slug );
			if ( post_type_exists( 'lzb_test_book' ) ) {
				unregister_post_type( 'lzb_test_book' );
			}
		}
	}

	public function test_block_builder_preview_refuses_php_without_unfiltered_html() {
		wp_set_current_user( $this->admin_user );

		$deny_unfiltered_html = function ( $caps, $cap ) {
			return 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
		};
		add_filter( 'map_meta_cap', $deny_unfiltered_html, 10, 2 );

		$response = $this->post( 'block-builder-preview', $this->preview_params( 'php' ) );

		remove_filter( 'map_meta_cap', $deny_unfiltered_html, 10 );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'lazy_block_cannot_execute_php', $response->get_data()['code'] );
	}

	public function test_block_builder_preview_respects_unfiltered_html_filter() {
		wp_set_current_user( $this->admin_user );
		add_filter( 'lzb/allow_unfiltered_html', '__return_false' );

		try {
			$response = $this->post( 'block-builder-preview', $this->preview_params( 'php' ) );
			$this->assertSame( 403, $response->get_status() );
			$this->assertSame( 'lazy_block_cannot_execute_php', $response->get_data()['code'] );
		} finally {
			remove_filter( 'lzb/allow_unfiltered_html', '__return_false' );
		}
	}

	public function test_block_render_rejects_signed_out_user() {
		wp_set_current_user( 0 );

		$response = $this->post( 'block-render', array( 'name' => 'lazyblock/missing-fixture' ) );

		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'lazy_block_cannot_read', $response->get_data()['code'] );
	}

	public function test_block_render_rejects_editor_without_permission_to_edit_post() {
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_author' => $this->admin_user,
			)
		);
		get_userdata( $this->editor_user )->add_cap( 'edit_others_pages', false );
		wp_set_current_user( $this->editor_user );

		$response = $this->post(
			'block-render',
			array(
				'name'    => 'lazyblock/missing-fixture',
				'post_id' => (string) $post_id,
			)
		);

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'lazy_block_cannot_read', $response->get_data()['code'] );
	}

	public function test_block_render_returns_not_found_for_unknown_block() {
		wp_set_current_user( $this->editor_user );

		$response = $this->post( 'block-render', array( 'name' => 'lazyblock/missing-fixture' ) );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'lazy_block_invalid', $response->get_data()['error_code'] );
	}

	public function test_block_render_rejects_invalid_request() {
		wp_set_current_user( $this->admin_user );

		$invalid_requests = array(
			array(),
			array( 'name' => '' ),
			array(
				'name'       => 'lazyblock/fixture',
				'attributes' => 'invalid',
			),
			array(
				'name'    => 'lazyblock/fixture',
				'post_id' => 'invalid-post-id',
			),
		);
		foreach ( $invalid_requests as $params ) {
			$response = $this->post( 'block-render', $params );

			$this->assertSame( 400, $response->get_status(), wp_json_encode( $params ) );
		}
	}

	public function test_block_render_accepts_site_editor_template_id() {
		wp_set_current_user( $this->admin_user );
		$name = 'lazyblock/site-editor-fixture';
		lazyblocks()->add_block(
			array(
				'slug' => $name,
				'code' => array( 'editor_html' => '<p>Site Editor preview</p>' ),
			)
		);

		try {
			$response = $this->post(
				'block-render',
				array(
					'name'            => $name,
					'post_id'         => '2025-theme//header',
					'render_location' => 'editor',
				)
			);
		} finally {
			lazyblocks()->blocks()->remove_block( $name );
		}

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '<div useBlockProps><p>Site Editor preview</p></div>', $response->get_data()['response'] );
	}

	public function test_block_render_returns_server_error_for_throwing_callback() {
		wp_set_current_user( $this->editor_user );
		$name = 'lazyblock/throwing-render';
		lazyblocks()->add_block( array( 'slug' => $name ) );
		$throw = static function () {
			echo 'Partial render output';
			throw new RuntimeException( 'Private fixture error' );
		};
		add_filter( $name . '/callback', $throw );

		ob_start();
		try {
			$response = $this->post( 'block-render', array( 'name' => $name ) );
		} finally {
			$printed = ob_get_clean();
			remove_filter( $name . '/callback', $throw );
			lazyblocks()->blocks()->remove_block( $name );
		}

		$this->assertSame( '', $printed );
		$this->assertSame( 500, $response->get_status() );
		$this->assertSame( 'lazy_block_render_failed', $response->get_data()['error_code'] );
		$this->assertSame( 'Could not render the block.', $response->get_data()['message'] );
	}

	public function test_editor_preview_returns_handlebars_template_error() {
		wp_set_current_user( $this->editor_user );
		lazyblocks()->add_block(
			array(
				'slug' => 'lazyblock/invalid-template',
				'code' => array(
					'editor_html' => '{{#if a}}A{{else if b}}B{{else}}C{{/if}}',
				),
			)
		);

		try {
			$response = $this->post(
				'block-render',
				array(
					'name'            => 'lazyblock/invalid-template',
					'post_id'         => $this->post_id,
					'attributes'      => array( 'a' => true ),
					'render_location' => 'editor',
				)
			);
		} finally {
			lazyblocks()->blocks()->remove_block( 'lazyblock/invalid-template' );
		}

		$this->assertSame( 500, $response->get_status() );
		$this->assertSame( 'lazy_block_render_failed', $response->get_data()['error_code'] );
		$this->assertSame( 'Variable name is invalid: "else if b"', $response->get_data()['message'] );
	}

	public function test_block_builder_preview_trace_follows_wp_debug() {
		wp_set_current_user( $this->admin_user );

		add_filter(
			'lzb/block_render/callback',
			function () {
				throw new Exception( 'preview-exception' );
			}
		);

		$response = $this->post( 'block-builder-preview', $this->preview_params() );
		$message  = $response->get_data()['message'];

		$this->assertStringStartsWith( 'preview-exception', $message );

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			$this->assertStringContainsString( '#0 ', $message );
		} else {
			$this->assertSame( 'preview-exception', $message );
		}
	}

	public function test_activate_skips_posts_that_are_not_blocks() {
		wp_set_current_user( $this->admin_user );

		$location = $this->catch_redirect(
			function () {
				lazyblocks()->tools()->deactivate( array( $this->post_id ) );
			}
		);

		$this->assertNull( $location );
		$this->assertSame( 'publish', get_post_status( $this->post_id ) );
	}

	public function test_activate_changes_block_status() {
		wp_set_current_user( $this->admin_user );

		$location = $this->catch_redirect(
			function () {
				lazyblocks()->tools()->deactivate( array( $this->block_id, $this->post_id ) );
			}
		);

		$this->assertStringContainsString( 'lazyblocks_activate_complete=1', $location );
		$this->assertSame( 'draft', get_post_status( $this->block_id ) );
		$this->assertSame( 'publish', get_post_status( $this->post_id ) );
	}

	public function test_duplicate_refuses_posts_that_are_not_blocks() {
		wp_set_current_user( $this->admin_user );
		$_GET['lazyblocks_duplicate_block_nonce'] = wp_create_nonce( 'lzb-duplicate-block-nonce' );

		$count_before = (int) wp_count_posts( 'post' )->publish + (int) wp_count_posts( 'post' )->draft;

		$location = $this->catch_redirect(
			function () {
				lazyblocks()->tools()->duplicate_block( $this->post_id );
			}
		);

		unset( $_GET['lazyblocks_duplicate_block_nonce'] );

		$this->assertNull( $location );
		$this->assertSame( $count_before, (int) wp_count_posts( 'post' )->publish + (int) wp_count_posts( 'post' )->draft );
	}

	/**
	 * @dataProvider duplicate_slugs
	 */
	public function test_duplicate_copies_block( $slug ) {
		wp_set_current_user( $this->admin_user );
		add_post_meta( $this->block_id, 'lazyblocks_slug', $slug );
		add_post_meta( $this->block_id, 'lazyblocks_description', 'First value' );
		add_post_meta( $this->block_id, 'lazyblocks_description', 'Second value' );
		add_post_meta( $this->block_id, 'custom_meta', wp_slash( array( 'path' => 'C:\\example' ) ) );
		update_post_meta( $this->block_id, LazyBlocks_Abilities::CREATED_META, array( 'user_id' => $this->admin_user ) );
		$_GET['lazyblocks_duplicate_block_nonce'] = wp_create_nonce( 'lzb-duplicate-block-nonce' );

		$location = $this->catch_redirect(
			function () {
				lazyblocks()->tools()->duplicate_block( $this->block_id );
			}
		);

		unset( $_GET['lazyblocks_duplicate_block_nonce'] );

		$this->assertStringContainsString( 'lazyblocks_duplicate_complete=', $location );
		$this->assertSame( 2, count( get_posts( array( 'post_type' => 'lazyblocks', 'post_status' => 'any' ) ) ) );

		// A copy made by a person is not a block an ability created.
		$copy_id = (int) wp_parse_args( wp_parse_url( $location, PHP_URL_QUERY ) )['lazyblocks_duplicate_complete'];
		$this->assertSame( $slug . '-2', get_post_meta( $copy_id, 'lazyblocks_slug', true ) );
		wp_update_post( array( 'ID' => $copy_id, 'post_status' => 'publish' ) );
		$name = ( str_contains( $slug, '/' ) ? $slug : 'lazyblock/' . $slug ) . '-2';
		$this->assertSame( $name, lazyblocks()->blocks()->get_block( $name, true )['slug'] ?? null );
		$this->assertSame( array( 'First value', 'Second value' ), get_post_meta( $copy_id, 'lazyblocks_description' ) );
		$this->assertSame( array( 'path' => 'C:\\example' ), get_post_meta( $copy_id, 'custom_meta', true ) );
		$this->assertSame( '', get_post_meta( $copy_id, LazyBlocks_Abilities::CREATED_META, true ) );
		$this->assertNotEmpty( get_post_meta( $this->block_id, LazyBlocks_Abilities::CREATED_META, true ) );
	}

	public static function duplicate_slugs() {
		return array(
			'default namespace' => array( 'original-block' ),
			'custom namespace'  => array( 'acme/original-block' ),
		);
	}

	public function test_duplicate_skips_a_taken_native_block_name() {
		wp_set_current_user( $this->admin_user );
		add_post_meta( $this->block_id, 'lazyblocks_slug', 'banner' );
		$native = 'lazyblock/banner-2';
		register_block_type( $native );
		$_GET['lazyblocks_duplicate_block_nonce'] = wp_create_nonce( 'lzb-duplicate-block-nonce' );
		try {
			$location = $this->catch_redirect( fn () => lazyblocks()->tools()->duplicate_block( $this->block_id ) );
			$copy_id  = (int) wp_parse_args( wp_parse_url( $location, PHP_URL_QUERY ) )['lazyblocks_duplicate_complete'];
			$this->assertSame( 'banner-3', get_post_meta( $copy_id, 'lazyblocks_slug', true ) );
		} finally {
			unregister_block_type( $native );
		}
	}

	public function test_duplicate_reads_each_meta_key_when_it_copies_it() {
		wp_set_current_user( $this->admin_user );
		$_GET['lazyblocks_duplicate_block_nonce'] = wp_create_nonce( 'lzb-duplicate-block-nonce' );
		add_post_meta( $this->block_id, 'first_meta', 'First value' );
		add_post_meta( $this->block_id, 'second_meta', 'Initial value' );

		$sync_source = function ( $meta_id, $post_id, $meta_key ) {
			if ( $this->block_id !== $post_id && 'first_meta' === $meta_key ) {
				update_post_meta( $this->block_id, 'second_meta', 'Refreshed value' );
			}
		};
		add_action( 'added_post_meta', $sync_source, 10, 3 );
		try {
			$location = $this->catch_redirect(
				function () {
					lazyblocks()->tools()->duplicate_block( $this->block_id );
				}
			);
			$copy_id = (int) wp_parse_args( wp_parse_url( $location, PHP_URL_QUERY ) )['lazyblocks_duplicate_complete'];
			$this->assertSame( 'Refreshed value', get_post_meta( $copy_id, 'second_meta', true ) );
		} finally {
			remove_action( 'added_post_meta', $sync_source, 10 );
		}
	}

	public function test_import_writes_nested_block_data() {
		wp_set_current_user( $this->admin_user );
		$post_id = lazyblocks()->tools()->import_block(
			array(
				'title'    => 'Imported block',
				'slug'     => 'lazyblock/imported-block',
				'keywords' => array( 'first', 'second' ),
				'controls' => array( 'field' => array( 'name' => 'field' ) ),
				'code'     => array( 'frontend_html' => '<p>Imported</p>' ),
			)
		);

		$this->assertSame( 'imported-block', get_post_meta( $post_id, 'lazyblocks_slug', true ) );
		$this->assertSame( 'first,second', get_post_meta( $post_id, 'lazyblocks_keywords', true ) );
		$this->assertSame( 'text', get_post_meta( $post_id, 'lazyblocks_controls', true )['field']['type'] );
		$this->assertSame( '<p>Imported</p>', get_post_meta( $post_id, 'lazyblocks_code_frontend_html', true ) );
	}

	public function test_rest_returns_the_description_restored_by_the_filter() {
		wp_set_current_user( $this->admin_user );
		update_post_meta( $this->block_id, 'lazyblocks_description', wp_slash( 'Existing C:\\example' ) );
		update_post_meta( $this->block_id, 'lazyblocks_supports_inserter', 'false' );
		update_post_meta( $this->block_id, 'lazyblocks_category', 'design' );
		update_post_meta( $this->block_id, 'lazyblocks_keywords', 'true' );
		$request = new WP_REST_Request( 'GET', '/lazy-blocks/v1/get-block-data' );
		$request->set_query_params( array( 'post_id' => $this->block_id ) );
		$read = rest_do_request( $request );
		$this->assertSame( 200, $read->get_status() );
		$editor_data = $read->get_data()['response'];

		$filter = static function ( $data, $stored, $context ) {
			if ( 'rest' === $context['source'] ) {
				$data['lazyblocks_description']       = $stored['lazyblocks_description'];
				$data['lazyblocks_supports_inserter'] = $stored['lazyblocks_supports_inserter'];
				$data['lazyblocks_supports_multiple'] = true;
				$data['lazyblocks_keywords']          = $stored['lazyblocks_keywords'];
			}
			return $data;
		};
		add_filter( 'lzb/block_data_before_write', $filter, 10, 3 );

		try {
			$response = $this->post(
				'update-block-data',
				array(
					'post_id' => $this->block_id,
					'data'    => array(
						'slug'              => 'Updated-Block',
						'description'       => 'Changed description',
						'keywords'          => $editor_data['keywords'],
						'supports_inserter' => true,
						'supports_multiple' => 'false',
						'category'          => '',
					),
				)
			);
			$this->assertSame( 200, $response->get_status() );
			$this->assertSame( 'Existing C:\\example', get_post_meta( $this->block_id, 'lazyblocks_description', true ) );
			$this->assertSame( 'updated-block', get_post_meta( $this->block_id, 'lazyblocks_slug', true ) );
			$this->assertSame( 'Existing C:\\example', $response->get_data()['response']['lazyblocks_description'] );
			$this->assertSame( 'updated-block', $response->get_data()['response']['lazyblocks_slug'] );
			$this->assertSame( 'true', $response->get_data()['response']['lazyblocks_keywords'] );
			$this->assertSame( 'false', get_post_meta( $this->block_id, 'lazyblocks_supports_inserter', true ) );
			$this->assertFalse( $response->get_data()['response']['lazyblocks_supports_inserter'] );
			$this->assertTrue( $response->get_data()['response']['lazyblocks_supports_multiple'] );
			$this->assertFalse( metadata_exists( 'post', $this->block_id, 'lazyblocks_category' ) );
			$this->assertSame( '', $response->get_data()['response']['lazyblocks_category'] );
		} finally {
			remove_filter( 'lzb/block_data_before_write', $filter, 10 );
		}
	}

	public function test_import_filter_can_remove_controls_from_a_new_block() {
		wp_set_current_user( $this->admin_user );
		$filter = static function ( $data, $stored, $context ) {
			if ( 'import' === $context['source'] && array() === $stored ) {
				unset( $data['lazyblocks_controls'] );
			}
			return $data;
		};
		add_filter( 'lzb/block_data_before_write', $filter, 10, 3 );

		try {
			$post_id = lazyblocks()->tools()->import_block(
				array(
					'title'    => 'Imported block',
					'slug'     => 'lazyblock/imported-block',
					'controls' => array( 'field' => array( 'name' => 'field' ) ),
				)
			);
			$this->assertSame( 'imported-block', get_post_meta( $post_id, 'lazyblocks_slug', true ) );
			$this->assertFalse( metadata_exists( 'post', $post_id, 'lazyblocks_controls' ) );
		} finally {
			remove_filter( 'lzb/block_data_before_write', $filter, 10 );
		}
	}

	public function test_duplicate_writes_the_meta_rows_seen_by_the_filter() {
		wp_set_current_user( $this->admin_user );
		$_GET['lazyblocks_duplicate_block_nonce'] = wp_create_nonce( 'lzb-duplicate-block-nonce' );
		add_post_meta( $this->block_id, 'custom_meta', 'Custom value' );
		add_post_meta( $this->block_id, 'lazyblocks_description', 'First value' );
		add_post_meta( $this->block_id, 'lazyblocks_description', 'Second value' );

		$refresh_source = function ( $meta_id, $post_id, $meta_key ) {
			if ( $this->block_id !== $post_id && 'custom_meta' === $meta_key ) {
				update_post_meta( $this->block_id, 'lazyblocks_description', 'Refreshed value' );
			}
		};
		$filter = static fn ( $data ) => $data;
		add_action( 'added_post_meta', $refresh_source, 10, 3 );
		add_filter( 'lzb/block_data_before_write', $filter );
		try {
			$location = $this->catch_redirect(
				function () {
					lazyblocks()->tools()->duplicate_block( $this->block_id );
				}
			);
			$copy_id = (int) wp_parse_args( wp_parse_url( $location, PHP_URL_QUERY ) )['lazyblocks_duplicate_complete'];
			$this->assertSame( array( 'First value', 'Second value' ), get_post_meta( $copy_id, 'lazyblocks_description' ) );
			$this->assertSame( 'Refreshed value', get_post_meta( $this->block_id, 'lazyblocks_description', true ) );
		} finally {
			remove_filter( 'lzb/block_data_before_write', $filter );
			remove_action( 'added_post_meta', $refresh_source, 10 );
		}
	}

	public function test_duplicate_filter_can_restore_a_later_meta_row() {
		wp_set_current_user( $this->admin_user );
		$_GET['lazyblocks_duplicate_block_nonce'] = wp_create_nonce( 'lzb-duplicate-block-nonce' );
		$free   = array( 'free' => array( 'type' => 'text' ) );
		$source = array( 'notice' => array( 'type' => 'message', 'message_text' => 'Source message' ) );
		$stored = array( 'notice' => array( 'type' => 'message', 'message_text' => 'Destination message' ) );
		add_post_meta( $this->block_id, 'lazyblocks_slug', 'original-block' );
		add_post_meta( $this->block_id, 'lazyblocks_controls', $free );
		add_post_meta( $this->block_id, 'lazyblocks_controls', $source );

		$seed_destination = static function ( $post_id, $post, $update ) use ( $free, $stored ) {
			if ( ! $update ) {
				add_post_meta( $post_id, 'lazyblocks_slug', 'destination-context' );
				add_post_meta( $post_id, 'lazyblocks_controls', $free );
				add_post_meta( $post_id, 'lazyblocks_controls', $stored );
			}
		};
		$filter           = static function ( $data, $stored, $context ) {
			if (
				isset( $data['lazyblocks_controls']['notice'] ) &&
				'original-block-2' === ( $data['lazyblocks_slug'] ?? null ) &&
				'destination-context' === ( $stored['lazyblocks_slug'] ?? null )
			) {
				$data['lazyblocks_controls'] = $stored['lazyblocks_controls'];
			}
			return $data;
		};
		add_action( 'save_post_lazyblocks', $seed_destination, 10, 3 );
		add_filter( 'lzb/block_data_before_write', $filter, 10, 3 );
		try {
			$location = $this->catch_redirect(
				function () {
					lazyblocks()->tools()->duplicate_block( $this->block_id );
				}
			);
			$copy_id  = (int) wp_parse_args( wp_parse_url( $location, PHP_URL_QUERY ) )['lazyblocks_duplicate_complete'];
			$this->assertSame( array( $free, $stored ), get_post_meta( $copy_id, 'lazyblocks_controls' ) );
			$this->assertSame( array( $free, $source ), get_post_meta( $this->block_id, 'lazyblocks_controls' ) );
		} finally {
			remove_filter( 'lzb/block_data_before_write', $filter, 10 );
			remove_action( 'save_post_lazyblocks', $seed_destination, 10 );
		}
	}

	public function test_duplicate_filter_limits_the_copy_without_touching_the_source() {
		wp_set_current_user( $this->admin_user );
		$_GET['lazyblocks_duplicate_block_nonce'] = wp_create_nonce( 'lzb-duplicate-block-nonce' );
		add_post_meta( $this->block_id, 'lazyblocks_controls', array( 'field' => array( 'type' => 'text' ) ) );
		add_post_meta( $this->block_id, 'lazyblocks_controls', array( 'other' => array( 'type' => 'text' ) ) );
		add_post_meta( $this->block_id, 'lazyblocks_description', 'First value' );
		add_post_meta( $this->block_id, 'lazyblocks_description', 'Second value' );

		$filter = function ( $data, $stored, $context ) {
			if ( 'duplicate' === $context['source'] && array() === $stored && $this->block_id !== $context['post_id'] ) {
				unset( $data['lazyblocks_controls'] );
				$data['lazyblocks_supports_inserter'] = false;
			}
			return $data;
		};
		add_filter( 'lzb/block_data_before_write', $filter, 10, 3 );

		try {
			$location = $this->catch_redirect(
				function () {
					lazyblocks()->tools()->duplicate_block( $this->block_id );
				}
			);
			$copy_id = (int) wp_parse_args( wp_parse_url( $location, PHP_URL_QUERY ) )['lazyblocks_duplicate_complete'];
			$this->assertSame( array( 'First value', 'Second value' ), get_post_meta( $copy_id, 'lazyblocks_description' ) );
			$this->assertFalse( metadata_exists( 'post', $copy_id, 'lazyblocks_controls' ) );
			$this->assertSame( 'false', get_post_meta( $copy_id, 'lazyblocks_supports_inserter', true ) );
			$this->assertCount( 2, get_post_meta( $this->block_id, 'lazyblocks_controls' ) );
		} finally {
			remove_filter( 'lzb/block_data_before_write', $filter, 10 );
		}
	}

	public function test_update_block_data_builds_empty_slug_from_title() {
		wp_set_current_user( $this->admin_user );
		wp_update_post(
			array(
				'ID'         => $this->block_id,
				'post_title' => 'My Fancy Block',
			)
		);
		// The REST request carries no global post, so the slug must come from the saved post.
		$GLOBALS['post'] = null;

		$response = $this->post(
			'update-block-data',
			array(
				'post_id' => $this->block_id,
				'data'    => array( 'slug' => '' ),
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'myfancyblock', get_post_meta( $this->block_id, 'lazyblocks_slug', true ) );
	}

	public function test_activate_notice_hides_title_from_user_who_cannot_edit() {
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$private_id = self::factory()->post->create(
			array(
				'post_status' => 'private',
				'post_title'  => 'Secret private title',
				'post_author' => $this->admin_user,
			)
		);
		wp_set_current_user( $subscriber );

		$_GET['lazyblocks_activate_complete'] = '1';
		$_GET['lazyblocks_activation_type']   = 'activate';
		$_GET['lazyblocks_block_id']          = (string) $private_id;

		$output = $this->render_notices( 'maybe_activate_block' );

		$this->assertStringContainsString( 'Activated 1 block', $output );
		$this->assertStringNotContainsString( 'Secret private title', $output );
	}

	public function test_duplicate_notice_hides_title_from_user_who_cannot_edit() {
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$draft_id   = self::factory()->post->create(
			array(
				'post_type'   => 'lazyblocks',
				'post_status' => 'draft',
				'post_title'  => 'Secret draft block',
				'post_author' => $this->admin_user,
			)
		);
		wp_set_current_user( $subscriber );

		$_GET['lazyblocks_duplicate_complete'] = (string) $draft_id;

		$this->assertSame( '', trim( $this->render_notices( 'maybe_duplicate_block' ) ) );
	}

	public function test_duplicate_notice_shows_title_to_block_editor() {
		wp_update_post(
			array(
				'ID'         => $this->block_id,
				'post_title' => 'Visible block',
			)
		);
		wp_set_current_user( $this->admin_user );

		$_GET['lazyblocks_duplicate_complete'] = (string) $this->block_id;

		$this->assertStringContainsString( 'Visible block', $this->render_notices( 'maybe_duplicate_block' ) );
	}

	public function test_activate_refuses_user_without_edit_post_on_block() {
		wp_set_current_user( $this->create_block_editor_without_post_cap() );

		$this->assertTrue( current_user_can( 'edit_lazyblocks' ) );
		$this->assertFalse( current_user_can( 'edit_post', $this->block_id ) );

		$location = $this->catch_redirect(
			function () {
				lazyblocks()->tools()->deactivate( array( $this->block_id ) );
			}
		);

		$this->assertNull( $location );
		$this->assertSame( 'publish', get_post_status( $this->block_id ) );
	}

	public function test_duplicate_refuses_user_without_edit_post_on_block() {
		wp_set_current_user( $this->create_block_editor_without_post_cap() );
		$_GET['lazyblocks_duplicate_block_nonce'] = wp_create_nonce( 'lzb-duplicate-block-nonce' );

		$location = $this->catch_redirect(
			function () {
				lazyblocks()->tools()->duplicate_block( $this->block_id );
			}
		);

		unset( $_GET['lazyblocks_duplicate_block_nonce'] );

		$this->assertNull( $location );
		$this->assertSame( 1, count( get_posts( array( 'post_type' => 'lazyblocks', 'post_status' => 'any' ) ) ) );
	}
}
