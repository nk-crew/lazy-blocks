<?php
/**
 * Blocks stored in the database: how they reach get_blocks(), the transient that caches them,
 * and what invalidates it.
 */
class BlockCacheTest extends WP_UnitTestCase {
	/**
	 * Block types a test registered, and user blocks it added, removed in tear_down().
	 *
	 * @var array
	 */
	private $registered_blocks = array();

	public function set_up() {
		parent::set_up();

		// Saving block code needs unfiltered_html.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		lazyblocks()->blocks()->clear_blocks_cache();
	}

	public function tear_down() {
		$registry = WP_Block_Type_Registry::get_instance();

		foreach ( $this->registered_blocks as $block_slug ) {
			if ( $registry->is_registered( $block_slug ) ) {
				$registry->unregister( $block_slug );
			}

			lazyblocks()->blocks()->remove_block( $block_slug );
		}
		$this->registered_blocks = array();

		lazyblocks()->blocks()->clear_blocks_cache();

		parent::tear_down();
	}

	/**
	 * Create a block post the way the block builder REST endpoint does.
	 *
	 * @param string $slug block slug without namespace.
	 * @param array  $meta extra lazyblocks_* meta.
	 *
	 * @return int post id.
	 */
	private function create_db_block( $slug, $meta = array() ) {
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => 'lazyblocks',
				'post_status' => 'publish',
				'post_title'  => 'Block ' . $slug,
			)
		);

		lazyblocks()->blocks()->save_meta_boxes(
			$post_id,
			array_merge(
				array(
					'lazyblocks_slug'               => $slug,
					'lazyblocks_code_frontend_html' => '<p>' . $slug . '</p>',
				),
				$meta
			)
		);
		lazyblocks()->blocks()->clear_blocks_cache();

		return $post_id;
	}

	/**
	 * The transient key of the current blocks cache.
	 *
	 * @return string
	 */
	private function cache_key() {
		$method = new ReflectionMethod( 'LazyBlocks_Block_Registry', 'get_cache_key' );
		$method->setAccessible( true );

		return $method->invoke( $this->registry() );
	}

	/**
	 * The object that holds the list of blocks and its cache.
	 *
	 * @return LazyBlocks_Block_Registry
	 */
	private function registry() {
		$property = new ReflectionProperty( 'LazyBlocks_Blocks', 'registry' );
		$property->setAccessible( true );

		return $property->getValue( lazyblocks()->blocks() );
	}

	/**
	 * Drop what this PHP process remembers about blocks, as a new request would.
	 *
	 * @param bool $cache_hash also forget the cache key hash.
	 */
	private function forget_request_state( $cache_hash = false ) {
		foreach ( array( 'blocks' => null, 'blocks_result_cache' => array() ) as $name => $value ) {
			$property = new ReflectionProperty( 'LazyBlocks_Block_Registry', $name );
			$property->setAccessible( true );
			$property->setValue( $this->registry(), $value );
		}

		if ( $cache_hash ) {
			$property = new ReflectionProperty( 'LazyBlocks_Block_Registry', 'cache_hash' );
			$property->setAccessible( true );
			$property->setValue( null, null );
		}
	}

	public function test_db_block_is_marshaled_with_controls_and_code() {
		$this->create_db_block(
			'db-block',
			array(
				'lazyblocks_description' => 'From the database',
				'lazyblocks_controls'    => array(
					'control_a' => array(
						'type'      => 'text',
						'name'      => 'message',
						'label'     => 'Message',
						'placement' => 'content',
						'default'   => 'hi',
					),
				),
			)
		);

		$block = lazyblocks()->blocks()->get_block( 'lazyblock/db-block' );

		$this->assertSame( 'Block db-block', $block['title'] );
		$this->assertSame( 'From the database', $block['description'] );
		$this->assertSame( '<p>db-block</p>', $block['code']['frontend_html'] );
		$this->assertSame( 'message', $block['controls']['control_a']['name'] );
		$this->assertSame( 'hi', $block['controls']['control_a']['default'] );
		// Control defaults are filled in for keys the builder did not save.
		$this->assertSame( 'false', $block['controls']['control_a']['save_in_meta'] );
	}

	public function test_db_blocks_are_served_from_the_transient() {
		$this->create_db_block( 'cached' );

		lazyblocks()->blocks()->get_blocks();

		$cached = get_transient( $this->cache_key() );
		$this->assertSame( 'lazyblock/cached', $cached[0]['slug'] );

		// A changed transient is what the next request sees, not the database.
		$cached[0]['title'] = 'From transient';
		set_transient( $this->cache_key(), $cached, DAY_IN_SECONDS );
		$this->forget_request_state();

		$this->assertSame( 'From transient', lazyblocks()->blocks()->get_block( 'lazyblock/cached' )['title'] );
	}

	public function test_saving_a_block_post_clears_the_transient() {
		$post_id = $this->create_db_block( 'saved' );

		lazyblocks()->blocks()->get_blocks();
		$this->assertNotFalse( get_transient( $this->cache_key() ) );

		wp_update_post(
			array(
				'ID'         => $post_id,
				'post_title' => 'Renamed',
			)
		);

		$this->assertFalse( get_transient( $this->cache_key() ) );
		$this->assertSame( 'Renamed', lazyblocks()->blocks()->get_block( 'lazyblock/saved' )['title'] );
	}

	public function test_trashing_and_restoring_a_block_post_updates_the_list() {
		$post_id = $this->create_db_block( 'trashed' );

		$this->assertNotNull( lazyblocks()->blocks()->get_block( 'lazyblock/trashed' ) );

		wp_trash_post( $post_id );
		$this->assertNull( lazyblocks()->blocks()->get_block( 'lazyblock/trashed' ) );

		wp_untrash_post( $post_id );
		wp_publish_post( $post_id );
		$this->assertNotNull( lazyblocks()->blocks()->get_block( 'lazyblock/trashed' ) );
	}

	public function test_cache_key_changes_when_registered_controls_change() {
		$this->create_db_block( 'keyed' );

		lazyblocks()->blocks()->get_blocks();
		$old_key = $this->cache_key();

		// A stale transient under the old key must not be read once a control type appears.
		$stale             = get_transient( $old_key );
		$stale[0]['title'] = 'Stale';
		set_transient( $old_key, $stale, DAY_IN_SECONDS );

		$add_control = function ( $controls ) {
			$controls['cache_test_control'] = array( 'type' => 'string' );
			return $controls;
		};
		add_filter( 'lzb/controls/all', $add_control );
		$this->forget_request_state( true );

		$new_key = $this->cache_key();
		$title   = lazyblocks()->blocks()->get_block( 'lazyblock/keyed' )['title'];

		remove_filter( 'lzb/controls/all', $add_control );

		$this->assertNotSame( $old_key, $new_key );
		$this->assertSame( 'Block keyed', $title );
	}

	public function test_settings_saved_in_the_builder_reach_the_list() {
		lazyblocks()->blocks()->sync_role_caps();
		$post_id = $this->create_db_block( 'builder-save' );
		lazyblocks()->blocks()->get_blocks();

		$request = new WP_REST_Request( 'POST', '/lazy-blocks/v1/update-block-data' );
		$request->set_body_params(
			array(
				'post_id' => $post_id,
				'data'    => array( 'code_frontend_html' => '<p>New</p>' ),
			)
		);
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->forget_request_state();

		$this->assertSame( '<p>New</p>', lazyblocks()->blocks()->get_block( 'lazyblock/builder-save' )['code']['frontend_html'] );
	}

	public function test_clear_blocks_cache_removes_every_cache_transient() {
		global $wpdb;

		$this->create_db_block( 'cleared' );
		lazyblocks()->blocks()->get_blocks();
		set_transient( LazyBlocks_Blocks::BLOCKS_CACHE_KEY_PREFIX . 'orphan', array(), DAY_IN_SECONDS );

		lazyblocks()->blocks()->clear_blocks_cache();

		$this->assertSame(
			array(),
			$wpdb->get_col(
				$wpdb->prepare(
					"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
					$wpdb->esc_like( '_transient_' . LazyBlocks_Blocks::BLOCKS_CACHE_KEY_PREFIX ) . '%'
				)
			)
		);
	}

	public function test_block_changes_reach_the_list_with_a_persistent_object_cache() {
		$previous = wp_using_ext_object_cache( true );

		try {
			$post_id = $this->create_db_block( 'object-cached' );
			$this->assertSame( 'Block object-cached', lazyblocks()->blocks()->get_block( 'lazyblock/object-cached' )['title'] );

			wp_update_post(
				array(
					'ID'         => $post_id,
					'post_title' => 'Renamed',
				)
			);
			$this->forget_request_state( true );
			$this->assertSame( 'Renamed', lazyblocks()->blocks()->get_block( 'lazyblock/object-cached' )['title'] );

			wp_trash_post( $post_id );
			$this->forget_request_state( true );
			$this->assertNull( lazyblocks()->blocks()->get_block( 'lazyblock/object-cached' ) );
		} finally {
			wp_using_ext_object_cache( $previous );
		}
	}

	public function test_edit_url_of_a_cached_block_belongs_to_the_current_user() {
		$admin   = get_current_user_id();
		$post_id = $this->create_db_block( 'edit-url' );
		wp_get_current_user()->add_cap( 'edit_lazyblock' );

		// A visitor fills the cache.
		wp_set_current_user( 0 );
		$this->assertNull( lazyblocks()->blocks()->get_block( 'lazyblock/edit-url' )['edit_url'] );
		$this->assertNotFalse( get_transient( $this->cache_key() ) );

		wp_set_current_user( $admin );
		$this->forget_request_state();
		$edit_url = get_edit_post_link( $post_id );
		$this->assertNotEmpty( $edit_url );
		$this->assertSame( $edit_url, lazyblocks()->blocks()->get_block( 'lazyblock/edit-url' )['edit_url'] );

		wp_set_current_user( 0 );
		$this->forget_request_state();
		$this->assertNull( lazyblocks()->blocks()->get_block( 'lazyblock/edit-url' )['edit_url'] );
	}

	/**
	 * @dataProvider data_edit_url_filters
	 *
	 * @param callable $filter   callback of `lzb/block_data`.
	 * @param array    $expected the `edit_url` part of the block.
	 */
	public function test_a_filtered_edit_url_stays_in_the_cache( $filter, $expected ) {
		$admin = get_current_user_id();
		wp_get_current_user()->add_cap( 'edit_lazyblock' );
		$this->create_db_block( 'custom-edit-url' );
		add_filter( 'lzb/block_data', $filter );
		$seen = array();

		// The second round reads the lists that the first one cached.
		foreach ( array( 0, $admin, 0, $admin ) as $user_id ) {
			wp_set_current_user( $user_id );
			$this->forget_request_state();
			$block  = lazyblocks()->blocks()->get_block( 'lazyblock/custom-edit-url' );
			$seen[] = array_intersect_key( $block, array( 'edit_url' => true ) );
		}

		remove_filter( 'lzb/block_data', $filter );

		$this->assertSame( array_fill( 0, 4, $expected ), $seen );
	}

	public function data_edit_url_filters() {
		return array(
			'own link' => array(
				static function ( $block ) {
					$block['edit_url'] = 'https://example.com/edit';
					return $block;
				},
				array( 'edit_url' => 'https://example.com/edit' ),
			),
			'null'     => array(
				static function ( $block ) {
					$block['edit_url'] = null;
					return $block;
				},
				array( 'edit_url' => null ),
			),
			'no key'   => array(
				static function ( $block ) {
					unset( $block['edit_url'] );
					return $block;
				},
				array(),
			),
		);
	}

	public function test_zero_cache_expiration_disables_the_transient() {
		$this->create_db_block( 'uncached' );

		add_filter( 'lzb/cache_expiration', '__return_zero' );
		$block = lazyblocks()->blocks()->get_block( 'lazyblock/uncached' );
		remove_filter( 'lzb/cache_expiration', '__return_zero' );

		$this->assertSame( 'lazyblock/uncached', $block['slug'] );
		$this->assertFalse( get_transient( $this->cache_key() ) );
	}

	public function test_register_block_render_types_attributes_and_registers_meta() {
		$slug                      = 'lazyblock/registered';
		$this->registered_blocks[] = $slug;

		lazyblocks()->add_block(
			array(
				'slug'     => $slug,
				'controls' => array(
					'control_number' => array(
						'type'    => 'number',
						'name'    => 'amount',
						'default' => '3',
					),
					'control_meta'   => array(
						'type'              => 'text',
						'name'              => 'registered_meta_field',
						'save_in_meta'      => 'true',
						'save_in_meta_name' => '',
					),
				),
			)
		);
		lazyblocks()->blocks()->register_block_render();

		$block_type = WP_Block_Type_Registry::get_instance()->get_registered( $slug );

		$this->assertSame( 'number', $block_type->attributes['amount']['type'] );
		$this->assertSame( 3.0, $block_type->attributes['amount']['default'] );
		$this->assertSame( $slug, $block_type->attributes['lazyblock']['default']['slug'] );
		$this->assertArrayNotHasKey( 'registered_meta_field', $block_type->attributes );
		$this->assertTrue( registered_meta_key_exists( 'post', 'registered_meta_field' ) );

		unregister_meta_key( 'post', 'registered_meta_field' );
	}

	public function test_get_lzb_meta_reads_a_meta_control_value() {
		$this->create_db_block(
			'meta-block',
			array(
				'lazyblocks_controls' => array(
					'control_meta' => array(
						'type'              => 'text',
						'name'              => 'lzb_meta_field',
						'save_in_meta'      => 'true',
						'save_in_meta_name' => '',
					),
				),
			)
		);

		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, 'lzb_meta_field', 'meta value' );

		$this->assertSame( 'meta value', get_lzb_meta( 'lzb_meta_field', $post_id ) );
	}

	public function test_db_block_renders_on_the_frontend() {
		$slug                      = 'lazyblock/rendered';
		$this->registered_blocks[] = $slug;

		$this->create_db_block(
			'rendered',
			array(
				'lazyblocks_code_frontend_html' => '<p>{{message}}</p>',
				'lazyblocks_controls'           => array(
					'control_a' => array(
						'type'      => 'text',
						'name'      => 'message',
						'placement' => 'content',
					),
				),
			)
		);
		lazyblocks()->blocks()->register_block_render();

		$this->assertSame(
			'<div class="wp-block-lazyblock-rendered"><p>hello</p></div>',
			do_blocks( '<!-- wp:lazyblock/rendered {"message":"hello"} /-->' )
		);
	}
}
