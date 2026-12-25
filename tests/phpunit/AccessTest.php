<?php
/**
 * Who may use each REST route and admin action of the plugin.
 */
class AccessTest extends WP_UnitTestCase {
	const ROLES = array( 'visitor', 'subscriber', 'contributor', 'author', 'editor', 'administrator' );

	/**
	 * Roles allowed to use a route, by methods, route and request. A new route needs a row here.
	 *
	 * `own post` belongs to the user, `other post` and `block` belong to an administrator.
	 */
	const ACCESS = array(
		'POST, PUT, PATCH /block-render' => array(
			'no post'    => array( 'contributor', 'author', 'editor', 'administrator' ),
			'own post'   => array( 'contributor', 'author', 'editor', 'administrator' ),
			'other post' => array( 'editor', 'administrator' ),
			'block'      => array( 'administrator' ),
		),
		'GET /get-block-data' => array(
			'no post'    => array( 'contributor', 'author', 'editor', 'administrator' ),
			'own post'   => array( 'contributor', 'author', 'editor', 'administrator' ),
			'other post' => array( 'editor', 'administrator' ),
			'block'      => array( 'administrator' ),
		),
		'POST, PUT, PATCH /update-block-data' => array(
			'no post'    => array(),
			'own post'   => array(),
			'other post' => array(),
			'block'      => array( 'administrator' ),
		),
		'POST /file-blocks' => array( 'no post' => array( 'administrator' ) ),
		'GET /file-blocks/(?P<slug>[a-z][a-z0-9-]*/[a-z][a-z0-9-]*)' => array( 'no post' => array( 'administrator' ) ),
		'POST, PUT, PATCH /file-blocks/(?P<slug>[a-z][a-z0-9-]*/[a-z][a-z0-9-]*)' => array( 'no post' => array( 'administrator' ) ),
		'GET /get-post-types' => array( 'no post' => array( 'contributor', 'author', 'editor', 'administrator' ) ),
		'GET /get-icons' => array( 'no post' => array( 'contributor', 'author', 'editor', 'administrator' ) ),
		'POST, PUT, PATCH /block-builder-preview' => array( 'no post' => array( 'administrator' ) ),
	);

	public function set_up() {
		parent::set_up();
		lazyblocks()->blocks()->register_post_type();
		lazyblocks()->blocks()->sync_role_caps();
	}

	public function tear_down() {
		$GLOBALS['wp_rest_server'] = null;
		parent::tear_down();
	}

	/**
	 * Ask the permission callback of a route.
	 *
	 * @param array $handler Route handler.
	 * @param int   $post_id Post of the request, or 0.
	 * @return bool
	 */
	private function is_allowed( $handler, $post_id ) {
		$request = new WP_REST_Request();
		$request->set_param( 'post_id', $post_id );
		return true === call_user_func( $handler['permission_callback'], $request );
	}

	public function test_each_route_is_open_only_to_its_roles() {
		$admin  = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$access = array();
		$posts  = array(
			'no post'    => 0,
			'other post' => self::factory()->post->create( array( 'post_author' => $admin ) ),
			'block'      => self::factory()->post->create(
				array(
					'post_type'   => 'lazyblocks',
					'post_author' => $admin,
				)
			),
		);

		foreach ( self::ROLES as $role ) {
			$user = 'visitor' === $role ? 0 : self::factory()->user->create( array( 'role' => $role ) );
			wp_set_current_user( $user );
			$posts['own post'] = self::factory()->post->create(
				array(
					'post_status' => 'draft',
					'post_author' => $user,
				)
			);

			foreach ( rest_get_server()->get_routes( 'lazy-blocks/v1' ) as $path => $handlers ) {
				// WordPress adds the list of routes itself.
				if ( '/lazy-blocks/v1' === $path ) {
					continue;
				}

				foreach ( $handlers as $handler ) {
					$route = implode( ', ', array_keys( $handler['methods'] ) ) . ' ' . substr( $path, strlen( '/lazy-blocks/v1' ) );
					foreach ( array_keys( self::ACCESS[ $route ] ?? array( 'no post' => array() ) ) as $request ) {
						$access[ $route ][ $request ] ??= array();
						if ( $this->is_allowed( $handler, $posts[ $request ] ) ) {
							$access[ $route ][ $request ][] = $role;
						}
					}
				}
			}
		}

		$this->assertEquals( self::ACCESS, $access );
	}

	private function count_blocks() {
		return (int) array_sum( (array) wp_count_posts( 'lazyblocks' ) );
	}

	/**
	 * Run an admin action and return how many blocks it adds.
	 *
	 * @param callable $action Action. It can end in a redirect.
	 * @return int
	 */
	private function count_added_blocks( $action ) {
		$before = $this->count_blocks();
		try {
			$action();
		} catch ( RuntimeException $redirect ) {
			$this->assertStringContainsString( 'lazyblocks', $redirect->getMessage() );
		}
		return $this->count_blocks() - $before;
	}

	public function test_duplicate_and_import_need_a_nonce() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter(
			'wp_redirect',
			static function ( $location ) {
				throw new RuntimeException( $location );
			}
		);
		// A copy, because the tools keep the notice of an import until the page shows it.
		$tools = clone lazyblocks()->tools();
		$block = self::factory()->post->create( array( 'post_type' => 'lazyblocks' ) );
		$json  = wp_json_encode(
			array(
				array(
					'id'       => 1,
					'title'    => 'Imported',
					'slug'     => 'lazyblock/imported-card',
					'controls' => array(),
				),
			)
		);
		$file  = wp_tempnam( 'blocks.json' );
		file_put_contents( $file, $json );
		$globals = array( $_GET, $_POST, $_FILES );

		try {
			$_FILES['lzb_tools_import_json'] = array(
				'name'     => 'blocks.json',
				'tmp_name' => $file,
				'size'     => strlen( $json ),
				'error'    => UPLOAD_ERR_OK,
			);
			$duplicate = static fn() => $tools->duplicate_block( $block );
			$import    = static fn() => $tools->import_json();

			$this->assertSame( 0, $this->count_added_blocks( $duplicate ) );
			$this->assertSame( 0, $this->count_added_blocks( $import ) );

			$_GET['lazyblocks_duplicate_block_nonce'] = wp_create_nonce( 'lzb-duplicate-block-nonce' );
			$_POST['lzb_tools_import_nonce']          = wp_create_nonce( 'lzb-tools-import-nonce' );
			$this->assertSame( 1, $this->count_added_blocks( $duplicate ) );
			$this->assertSame( 1, $this->count_added_blocks( $import ) );
		} finally {
			list( $_GET, $_POST, $_FILES ) = $globals;
			wp_delete_file( $file );
		}
	}

	/**
	 * Install a block and return the error code, or null when it is installed.
	 *
	 * @param string $destination `site` or a theme key.
	 * @return string|null
	 */
	private function install( $destination ) {
		$service  = new LazyBlocks_Block_Packages();
		$packages = $service->group_files(
			lazyblocks()->file_blocks()->build_package(
				array(
					'title'              => 'Card',
					'slug'               => 'acme/installed-card',
					'code_frontend_html' => '<p>Card</p>',
				)
			)
		);
		$result   = $service->install( $packages, $destination );
		return is_wp_error( $result ) ? $result->get_error_code() : null;
	}

	public function test_blocks_are_installed_only_with_the_right_to_their_code_and_place() {
		$theme = 'theme:' . get_stylesheet();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 'lzb_import_denied', $this->install( 'site' ) );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$limit = static function ( $denied ) {
			return static function ( $caps, $cap ) use ( $denied ) {
				return $cap === $denied ? array( 'do_not_allow' ) : $caps;
			};
		};

		$no_code = $limit( 'unfiltered_html' );
		add_filter( 'map_meta_cap', $no_code, 10, 2 );
		$this->assertSame( 'lzb_import_denied', $this->install( 'site' ) );
		remove_filter( 'map_meta_cap', $no_code );

		// The theme folder itself allows writing.
		$folder = get_temp_dir() . uniqid( 'lazy-blocks-theme-' );
		wp_mkdir_p( $folder );
		add_filter( 'stylesheet_directory', static fn() => $folder );
		$no_themes = $limit( 'edit_themes' );
		add_filter( 'map_meta_cap', $no_themes, 10, 2 );
		$this->assertSame( 'lzb_theme_read_only', $this->install( $theme ) );
		$this->assertTrue( rmdir( $folder ), 'The folder is still empty.' );
		$this->assertNull( $this->install( 'site' ) );
	}
}
