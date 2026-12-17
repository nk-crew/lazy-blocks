<?php
class BlockRegistrationTest extends WP_UnitTestCase {
	public function test_category_column_displays_core_and_custom_category_titles() {
		$add_category = static function ( $categories ) {
			$categories[] = array(
				'slug'  => 'category-fallback-test',
				'title' => 'Custom & Featured',
			);
			return $categories;
		};

		$block = self::factory()->post->create_and_get( array( 'post_type' => 'lazyblocks' ) );
		$previous_post = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $block;
		add_filter( 'block_categories_all', $add_category );

		try {
			$titles = array();
			foreach ( array( 'text', 'category-fallback-test' ) as $slug ) {
				update_post_meta( $block->ID, 'lazyblocks_category', $slug );
				ob_start();
				try {
					do_action( 'manage_lazyblocks_posts_custom_column', 'lazyblocks_post_category', $block->ID );
				} finally {
					$titles[] = ob_get_clean();
				}
			}
			$this->assertSame( array( 'Text', 'Custom &amp; Featured' ), $titles );
		} finally {
			remove_filter( 'block_categories_all', $add_category );
			$GLOBALS['post'] = $previous_post;
			wp_delete_post( $block->ID, true );
		}
	}

	public function test_native_blocks_list_displays_category_titles_and_ability_state() {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once dirname( __DIR__, 2 ) . '/classes/class-definitions-list-table.php';
		require_once dirname( __DIR__, 2 ) . '/classes/class-blocks-list-table.php';

		$post = self::factory()->post->create_and_get( array( 'post_type' => 'lazyblocks', 'post_title' => 'Fixture block' ) );
		update_post_meta( $post->ID, LazyBlocks_Abilities::CREATED_META, array( 'user_id' => 1 ) );
		$table = new LazyBlocks_Blocks_List_Table();
		$row   = array(
			'post'     => $post,
			'status'   => 'publish',
			'conflict' => false,
			'block'    => array( 'title' => 'Fixture block', 'slug' => 'lazyblock/fixture', 'category' => 'design' ),
		);

		try {
			$this->assertSame( 'Design', $table->column_default( $row, 'category' ) );
			$this->assertStringContainsString( 'Created by AI agent', $table->column_title( $row ) );
			$row['block']['category'] = 'customcategory';
			$row['block']['category_label'] = 'Custom category';
			unset( $row['post'] );
			$typed_categories = static fn( $categories, WP_Block_Editor_Context $context ) => $categories;
			add_filter( 'block_categories_all', $typed_categories, 10, 2 );
			try {
				$this->assertSame( 'Custom category', $table->column_default( $row, 'category' ) );
			} finally {
				remove_filter( 'block_categories_all', $typed_categories );
			}
		} finally {
			wp_delete_post( $post->ID, true );
			lazyblocks()->blocks()->clear_blocks_cache();
		}
	}

	public function test_plugin_header_declares_the_requirements_of_the_readme() {
		$names  = array( 'wp' => 'Requires at least', 'php' => 'Requires PHP' );
		$root   = lazyblocks()->plugin_path();
		$readme = get_file_data( $root . 'readme.txt', $names );

		$this->assertNotEmpty( $readme['php'] );
		$this->assertSame( $readme, get_file_data( $root . 'lazy-blocks.php', $names ) );
	}

	// Test if the latest registered block is test block.
	public function test_block_registered() {
		$block_slug = 'lazyblock/test';

		lazyblocks()->add_block( array(
			'slug' => $block_slug,
		) );

		$block = lazyblocks()->blocks()->get_block( $block_slug );

		$this->assertEquals(
			$block_slug,
			$block['slug']
		);

		lazyblocks()->blocks()->remove_block( $block_slug );

		// Check if block is removed.
		$block = lazyblocks()->blocks()->get_block( $block_slug );

		$this->assertEquals(
			null,
			$block
		);
	}

	// All block defaults should be added even when
	// it is not specified in the registration block array.
	// But we will test just a few parameters, not all.
	public function test_block_defaults() {
		$block_slug = 'lazyblock/test';

		lazyblocks()->add_block( array(
			'slug' => $block_slug,
		) );

		$defaults = lazyblocks()->blocks()->get_block_defaults();
		$blocks = lazyblocks()->blocks()->get_blocks();

		$this->assertEquals(
			$defaults['lazyblocks_description'],
			$blocks[0]['description']
		);
		$this->assertEquals(
			$defaults['lazyblocks_styles'],
			$blocks[0]['styles']
		);
		$this->assertEquals(
			$defaults['lazyblocks_supports_multiple'],
			$blocks[0]['supports']['multiple']
		);

		lazyblocks()->blocks()->remove_block( $block_slug );
	}

	// If the block with the selected slug is already registered,
	// next registration attempts should not work.
	public function test_no_duplicated_blocks() {
		$block_slug = 'lazyblock/test';

		lazyblocks()->add_block( array(
			'title' => 'Block Registration Duplicates Test 1',
			'slug' => $block_slug,
		) );
		lazyblocks()->add_block( array(
			'title' => 'Block Registration Duplicates Test 2',
			'slug' => $block_slug,
		) );

		$blocks = lazyblocks()->blocks()->get_blocks();
		$this->assertEquals(
			1,
			count( $blocks )
		);

		$block = lazyblocks()->blocks()->get_block( $block_slug );
		$this->assertEquals(
			'Block Registration Duplicates Test 1',
			$block['title']
		);

		lazyblocks()->blocks()->remove_block( $block_slug );
	}

	public function test_get_blocks_does_not_prepare_user_blocks_more_than_once_per_request() {
		$block_slug = 'lazyblock/request-cache-test';
		$prepare_count = 0;

		$count_prepare = function( $block_data ) use ( &$prepare_count ) {
			if ( isset( $block_data['slug'] ) && 'lazyblock/' === $block_data['slug'] ) {
				$prepare_count++;
			}

			return $block_data;
		};

		add_filter( 'lzb/block_data', $count_prepare );

		lazyblocks()->add_block( array(
			'slug' => $block_slug,
		) );

		lazyblocks()->blocks()->get_blocks();
		lazyblocks()->blocks()->get_blocks();

		remove_filter( 'lzb/block_data', $count_prepare );
		lazyblocks()->blocks()->remove_block( $block_slug );

		$this->assertEquals(
			1,
			$prepare_count
		);
	}

	public function test_get_blocks_request_cache_is_cleared_when_user_blocks_change() {
		$first_block_slug  = 'lazyblock/request-cache-first';
		$second_block_slug = 'lazyblock/request-cache-second';

		lazyblocks()->add_block( array(
			'slug' => $first_block_slug,
		) );

		lazyblocks()->blocks()->get_blocks();

		$this->assertNotNull( lazyblocks()->blocks()->get_block( $first_block_slug ) );

		lazyblocks()->add_block( array(
			'slug' => $second_block_slug,
		) );

		$this->assertNotNull( lazyblocks()->blocks()->get_block( $second_block_slug ) );

		lazyblocks()->blocks()->remove_block( $first_block_slug );

		$this->assertNull( lazyblocks()->blocks()->get_block( $first_block_slug ) );

		lazyblocks()->blocks()->remove_block( $second_block_slug );
	}

	public function test_get_blocks_filter_runs_once_per_request_until_blocks_change() {
		$block_slug   = 'lazyblock/request-cache-filter';
		$filter_count = 0;

		$count_filter = function( $blocks ) use ( &$filter_count ) {
			$filter_count++;

			$blocks[] = array( 'slug' => 'lazyblock/added-by-filter' );

			return $blocks;
		};

		add_filter( 'lzb/get_blocks', $count_filter );

		lazyblocks()->add_block( array(
			'slug' => $block_slug,
		) );

		$counts = array();

		lazyblocks()->blocks()->get_blocks();
		lazyblocks()->blocks()->get_blocks();
		$counts['repeated call']   = $filter_count;
		$added_by_filter           = lazyblocks()->blocks()->get_block( 'lazyblock/added-by-filter' );

		lazyblocks()->blocks()->get_blocks( true );
		$counts['other arguments'] = $filter_count;

		lazyblocks()->add_block( array(
			'slug' => 'lazyblock/request-cache-filter-2',
		) );
		lazyblocks()->blocks()->get_blocks();
		$counts['add_block']       = $filter_count;

		lazyblocks()->blocks()->remove_block( 'lazyblock/request-cache-filter-2' );
		lazyblocks()->blocks()->get_blocks();
		$counts['remove_block']    = $filter_count;

		lazyblocks()->blocks()->get_blocks( false, true );
		$counts['no_cache']        = $filter_count;

		lazyblocks()->blocks()->get_blocks();
		lazyblocks()->blocks()->clear_blocks_cache();
		lazyblocks()->blocks()->get_blocks();
		$counts['clear_cache']     = $filter_count;

		remove_filter( 'lzb/get_blocks', $count_filter );
		lazyblocks()->blocks()->remove_block( $block_slug );

		$this->assertNotNull( $added_by_filter );
		$this->assertSame(
			array(
				'repeated call'   => 1,
				'other arguments' => 2,
				'add_block'       => 3,
				'remove_block'    => 4,
				'no_cache'        => 5,
				'clear_cache'     => 7,
			),
			$counts
		);
	}

	public function test_get_blocks_filter_callback_can_add_a_block() {
		$added         = false;
		$nested_lookup = null;

		$add_from_filter = function( $blocks ) use ( &$added, &$nested_lookup ) {
			if ( ! $added ) {
				$added = true;
				lazyblocks()->add_block( array(
					'slug' => 'lazyblock/added-inside-filter',
				) );
				$nested_lookup = lazyblocks()->blocks()->get_block( 'lazyblock/added-inside-filter' );
			}

			return $blocks;
		};

		// register_block() already filled the cache on init.
		lazyblocks()->blocks()->clear_blocks_cache();
		add_filter( 'lzb/get_blocks', $add_from_filter );

		lazyblocks()->blocks()->get_blocks();
		$block = lazyblocks()->blocks()->get_block( 'lazyblock/added-inside-filter' );

		remove_filter( 'lzb/get_blocks', $add_from_filter );
		lazyblocks()->blocks()->remove_block( 'lazyblock/added-inside-filter' );

		$this->assertNotNull( $nested_lookup );
		$this->assertNotNull( $block );
	}

	public function test_get_blocks_no_cache_clears_prepared_request_cache() {
		$block_slug = 'lazyblock/request-cache-no-cache';

		$set_first_description = function( $block_data ) {
			if ( isset( $block_data['slug'] ) && 'lazyblock/' === $block_data['slug'] ) {
				$block_data['description'] = 'First description';
			}

			return $block_data;
		};

		$set_second_description = function( $block_data ) {
			if ( isset( $block_data['slug'] ) && 'lazyblock/' === $block_data['slug'] ) {
				$block_data['description'] = 'Second description';
			}

			return $block_data;
		};

		add_filter( 'lzb/block_data', $set_first_description );

		lazyblocks()->add_block( array(
			'slug' => $block_slug,
		) );

		$block = lazyblocks()->blocks()->get_block( $block_slug );

		$this->assertEquals(
			'First description',
			$block['description']
		);

		remove_filter( 'lzb/block_data', $set_first_description );
		add_filter( 'lzb/block_data', $set_second_description );

		lazyblocks()->blocks()->get_blocks( false, true );
		$block = lazyblocks()->blocks()->get_block( $block_slug );

		remove_filter( 'lzb/block_data', $set_second_description );
		lazyblocks()->blocks()->remove_block( $block_slug );

		$this->assertEquals(
			'Second description',
			$block['description']
		);
	}
}
