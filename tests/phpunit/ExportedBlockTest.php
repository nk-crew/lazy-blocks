<?php
/**
 * A block exported from the Tools page as PHP and pasted into a theme or plugin.
 */
class ExportedBlockTest extends WP_UnitTestCase {
	public function set_up() {
		parent::set_up();

		// Saving block code needs unfiltered_html.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		lazyblocks()->blocks()->clear_blocks_cache();
	}

	public function tear_down() {
		$registry = WP_Block_Type_Registry::get_instance();

		if ( $registry->is_registered( 'lazyblock/exported' ) ) {
			$registry->unregister( 'lazyblock/exported' );
		}

		lazyblocks()->blocks()->remove_block( 'lazyblock/exported' );
		lazyblocks()->blocks()->clear_blocks_cache();

		parent::tear_down();
	}

	// The export wraps add_block() in lzb/init, which core fires on init 5, ahead of the
	// registration on init 20.
	public function test_lzb_init_fires_before_blocks_are_registered() {
		$this->assertSame( 5, has_action( 'init', array( lazyblocks(), 'init_hook' ) ) );
		$this->assertSame( 20, has_action( 'init', array( lazyblocks()->blocks(), 'register_block' ) ) );
		$this->assertSame( 20, has_action( 'init', array( lazyblocks()->blocks(), 'register_block_render' ) ) );
	}

	/**
	 * @dataProvider output_method_cases
	 */
	public function test_export_uses_the_same_output_method_for_posts_and_previews( $export_code, $expected_method, $expected_html ) {
		$export_code['single_output'] = true;
		lazyblocks()->add_block( array( 'slug' => 'lazyblock/exported', 'code' => $export_code ) );
		lazyblocks()->blocks()->register_block_render();

		$block = lazyblocks()->blocks()->get_block( 'lazyblock/exported' );
		$this->assertSame( $expected_method, $block['code']['output_method'] );
		$this->assertSame(
			'<div class="wp-block-lazyblock-exported">' . $expected_html . '</div>',
			do_blocks( '<!-- wp:lazyblock/exported /-->' )
		);
		$this->assertSame(
			'<div useBlockProps>' . $expected_html . '</div>',
			lazyblocks()->blocks()->render_callback( array(), array(), '', 'editor', $block )
		);
	}

	public static function output_method_cases() {
		$php = '<p><?php echo "PHP output"; ?></p>';

		return array(
			'legacy PHP'      => array( array( 'use_php' => true, 'frontend_html' => $php ), 'php', '<p>PHP output</p>' ),
			'legacy HTML'     => array( array( 'use_php' => false, 'frontend_html' => '<p>HTML output</p>' ), 'html', '<p>HTML output</p>' ),
			'explicit method' => array( array( 'use_php' => false, 'output_method' => 'php', 'frontend_html' => $php ), 'php', '<p>PHP output</p>' ),
			'modern PHP'      => array( array( 'output_method' => 'php', 'frontend_html' => $php ), 'php', '<p>PHP output</p>' ),
		);
	}

	/**
	 * @dataProvider legacy_alignment_cases
	 */
	public function test_registered_block_preserves_legacy_boolean_alignment( $setting, $expected ) {
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => 'lazyblocks',
				'post_status' => 'publish',
				'post_title'  => 'Exported',
			)
		);

		try {
			update_post_meta( $post_id, 'lazyblocks_slug', 'exported' );
			update_post_meta( $post_id, 'lazyblocks_supports_align', $setting );
			lazyblocks()->blocks()->register_block_render();

			$block_type = WP_Block_Type_Registry::get_instance()->get_registered( 'lazyblock/exported' );
			$this->assertSame( $expected, $block_type->supports['align'] );
		} finally {
			wp_delete_post( $post_id, true );
		}
	}

	public static function legacy_alignment_cases() {
		return array(
			'enabled'  => array( 'true', true ),
			'disabled' => array( 'false', false ),
		);
	}

	public function test_generate_php_preserves_template_source() {
		$source = "<?php
  echo array( 10 => array( 'original' ) )[10][0];
?>";
		$block  = array(
			'slug' => 'lazyblock/exported',
			'code' => array(
				'output_method' => 'php',
				'frontend_html' => $source,
			),
		);

		$generated = lazyblocks()->tools()->get_block_php_string_code( $block );
		// phpcs:ignore Squiz.PHP.Eval.Discouraged
		eval( $generated );

		$registered = lazyblocks()->blocks()->get_block( 'lazyblock/exported' );
		$this->assertSame( $source, $registered['code']['frontend_html'] );
	}

	/**
	 * @dataProvider imported_slugs
	 */
	public function test_json_import_preserves_block_settings( $slug, $stored_slug ) {
		$id = lazyblocks()->tools()->import_block(
			array(
				'title'     => 'Imported',
				'slug'      => $slug,
				'condition' => array( 'page' ),
				'style'     => array(
					'block'  => 'p { color: red; }',
					'editor' => 'p { color: blue; }',
				),
				'script'    => array( 'view' => 'console.log("hello");' ),
				'supports'  => array(
					'customClassName' => false,
					'ghostkit' => array( 'spacings' => true, 'customCSS' => true ),
				),
			)
		);

		$this->assertIsInt( $id );
		try {
			$meta = lazyblocks()->blocks()->get_meta_boxes( $id );
			$this->assertSame( $stored_slug, $meta['lazyblocks_slug'] );
			$this->assertSame( array( 'page' ), $meta['lazyblocks_condition_post_types'] );
			$this->assertSame( 'p { color: red; }', $meta['lazyblocks_style_block'] );
			$this->assertSame( 'p { color: blue; }', $meta['lazyblocks_style_editor'] );
			$this->assertSame( 'console.log("hello");', $meta['lazyblocks_script_view'] );
			$this->assertFalse( $meta['lazyblocks_supports_classname'] );
			$this->assertTrue( $meta['lazyblocks_supports_ghostkit_spacings'] );
			$this->assertTrue( $meta['lazyblocks_supports_ghostkit_custom_css'] );
			$full_name = str_contains( $stored_slug, '/' ) ? $stored_slug : 'lazyblock/' . $stored_slug;
			$this->assertSame( $full_name, lazyblocks()->blocks()->get_block( $full_name, true )['slug'] ?? null );
		} finally {
			wp_delete_post( $id, true );
		}
	}

	/**
	 * @dataProvider imported_categories
	 */
	public function test_json_import_keeps_the_category( $data, $expected ) {
		$id = lazyblocks()->tools()->import_block(
			$data + array(
				'title' => 'Imported',
				'slug'  => 'lazyblock/imported-category',
			)
		);

		$this->assertSame( $expected, get_post_meta( $id, 'lazyblocks_category', true ) );
	}

	public function imported_categories() {
		return array(
			'own category'                 => array( array( 'category' => 'mymedia', 'category_label' => 'My Media' ), 'My Media' ),
			'escaped name'                 => array( array( 'category' => 'artsampmedia', 'category_label' => 'Arts &amp; Media' ), 'Arts & Media' ),
			'no name'                      => array( array( 'category' => 'media' ), 'media' ),
			'empty name'                   => array( array( 'category' => 'media', 'category_label' => '' ), 'media' ),
			'name of a different category' => array( array( 'category' => 'embed', 'category_label' => 'Embeds' ), 'embed' ),
			'name that is not text'        => array( array( 'category' => 'media', 'category_label' => array( 'Media' ) ), 'media' ),
		);
	}

	/**
	 * @dataProvider conflicting_import_names
	 */
	public function test_import_does_not_replace_a_registered_definition( $slug, $import_slug ) {
		lazyblocks()->add_block(
			array(
				'slug' => $slug,
				'title' => 'Theme card',
				'id'    => 51,
				'code' => array( 'frontend_html' => '<p>Theme card</p>' ),
			)
		);
		try {
			$id = lazyblocks()->tools()->import_block( array( 'slug' => $import_slug, 'title' => 'Imported card' ) );
			if ( $id ) {
				wp_delete_post( $id, true );
			}
			$this->assertFalse( $id );
			$this->assertSame( 'Theme card', lazyblocks()->blocks()->get_block( $slug )['title'] );
		} finally {
			lazyblocks()->blocks()->remove_block( $slug );
			lazyblocks()->blocks()->clear_blocks_cache();
		}
	}

	public static function conflicting_import_names() {
		return array(
			'custom namespace' => array( 'acme/card', 'acme/card' ),
			'legacy namespace' => array( 'acme/card', 'lazyblock/acme/card' ),
			'default prefix'   => array( 'lazyblock/card', 'lazyblock/card' ),
			'bare name'        => array( 'lazyblock/card', 'card' ),
		);
	}

	public static function imported_slugs() {
		return array(
			'default namespace' => array( 'lazyblock/card', 'card' ),
			'custom namespace'  => array( 'acme/card', 'acme/card' ),
			'bare slug'         => array( 'card', 'card' ),
		);
	}

	public function test_exported_block_registers_and_renders_from_php() {
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => 'lazyblocks',
				'post_status' => 'publish',
				'post_title'  => 'Exported',
			)
		);
		lazyblocks()->blocks()->save_meta_boxes(
			$post_id,
			array(
				'lazyblocks_slug'               => 'exported',
				'lazyblocks_code_frontend_html' => '<p>{{message}}</p>',
				'lazyblocks_controls'           => array(
					'control_1' => array(
						'type'      => 'text',
						'name'      => 'message',
						'label'     => 'Message',
						'placement' => 'content',
					),
				),
			)
		);
		lazyblocks()->blocks()->clear_blocks_cache();

		// The Tools page code, as tools.js assembles it.
		$code = "add_action( 'lzb/init', function() {\n"
			. lazyblocks()->tools()->get_block_php_string_code( lazyblocks()->blocks()->get_block( 'lazyblock/exported', true ) )
			. "\n} );";

		// The site then removes the builder block and pastes the code into a theme or plugin.
		wp_delete_post( $post_id, true );
		lazyblocks()->blocks()->clear_blocks_cache();
		$this->assertNull( lazyblocks()->blocks()->get_block( 'lazyblock/exported' ) );

		// phpcs:ignore Squiz.PHP.Eval.Discouraged
		eval( $code );
		do_action( 'lzb/init' );
		lazyblocks()->blocks()->register_block_render();

		$block = lazyblocks()->blocks()->get_block( 'lazyblock/exported' );

		$this->assertSame( 'Exported', $block['title'] );
		$this->assertSame( '<p>{{message}}</p>', $block['code']['frontend_html'] );
		$this->assertSame( 'message', $block['controls']['control_1']['name'] );
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'lazyblock/exported' ) );
		$this->assertSame(
			'<div class="wp-block-lazyblock-exported"><p>hi</p></div>',
			do_blocks( '<!-- wp:lazyblock/exported {"message":"hi"} /-->' )
		);
	}
}
