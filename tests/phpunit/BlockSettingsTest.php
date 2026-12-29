<?php
/**
 * Every setting of a block in every format the plugin reads and writes.
 *
 * Custom code changes blocks through `lzb/block_data` and `lzb/block_defaults`, so the keys and
 * values passed there are a public format.
 */
class BlockSettingsTest extends WP_UnitTestCase {
	/**
	 * A value other than the default for every setting. A new setting needs a value here.
	 */
	const SETTINGS = array(
		'slug'                         => 'acme/card',
		'icon'                         => '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
		'description'                  => 'Shows "one" card.',
		'keywords'                     => 'card,tile',
		'category'                     => 'My Media',
		'code_show_preview'            => 'unselected',
		'code_single_output'           => false,
		'code_output_method'           => 'php',
		'code_editor_html'             => '<b>Editor</b>',
		'code_frontend_html'           => '<?php echo \\Demo\\title();',
		'style_block'                  => '.block {}',
		'style_editor'                 => '.editor {}',
		'script_view'                  => 'view();',
		'styles'                       => array(
			array(
				'name'      => 'dark',
				'label'     => 'Dark',
				'isDefault' => true,
			),
		),
		'supports_color'               => array( 'text' => true ),
		'supports_typography'          => array(
			'fontSize'   => true,
			'fontWeight' => true,
		),
		'supports_spacing'             => array( 'margin' => true ),
		'supports_dimensions'          => array( 'minHeight' => true ),
		'supports_shadow'              => true,
		'supports_border'              => array( 'radius' => true ),
		'supports_background'          => array( 'backgroundImage' => true ),
		'supports_filter'              => array( 'duotone' => true ),
		'supports_position'            => array( 'sticky' => true ),
		'supports_interactivity'       => array( 'interactive' => true ),
		'supports_layout'              => array( 'allowSwitching' => true ),
		'supports_align'               => array( 'left' ),
		'supports_anchor'              => true,
		'supports_classname'           => false,
		'supports_multiple'            => false,
		'supports_inserter'            => false,
		'supports_reusable'            => false,
		'supports_lock'                => false,
		'supports_html'                => true,
		'supports_ghostkit_effects'    => true,
		'supports_ghostkit_position'   => true,
		'supports_ghostkit_spacings'   => true,
		'supports_ghostkit_frame'      => true,
		'supports_ghostkit_transform'  => true,
		'supports_ghostkit_custom_css' => true,
		'supports_ghostkit_display'    => true,
		'supports_ghostkit_attributes' => true,
		'condition_post_types'         => array( 'page' ),
	);

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		// Extensions such as Pro add settings of their own.
		foreach ( array( 'lzb/block_data', 'lzb/block_defaults', 'lzb/block_data_before_write' ) as $filter ) {
			remove_all_filters( $filter );
		}
	}

	/**
	 * Save a block with every setting.
	 *
	 * @return int
	 */
	private function create_block() {
		$id = self::factory()->post->create(
			array(
				'post_type'  => 'lazyblocks',
				'post_title' => 'Card',
			)
		);
		lazyblocks()->blocks()->save_meta_boxes( $id, $this->with_prefix( self::SETTINGS ), 'rest' );
		lazyblocks()->blocks()->clear_blocks_cache();
		return $id;
	}

	private function with_prefix( $settings ) {
		$meta = array();
		foreach ( $settings as $key => $value ) {
			$meta[ 'lazyblocks_' . $key ] = $value;
		}
		return $meta;
	}

	/**
	 * Saved settings of a block, without the fields and the callbacks of PHP blocks.
	 */
	private function read( $id ) {
		$meta = lazyblocks()->blocks()->get_meta_boxes( $id );
		unset( $meta['lazyblocks_controls'], $meta['lazyblocks_code_editor_callback'], $meta['lazyblocks_code_frontend_callback'] );
		return $meta;
	}

	private function assert_same_settings( $expected, $actual ) {
		ksort( $expected );
		ksort( $actual );
		$this->assertSame( $expected, $actual );
	}

	/**
	 * The block as `lzb/block_data` passes it.
	 */
	private function block_data( $id ) {
		$passed = null;
		add_filter(
			'lzb/block_data',
			static function ( $data ) use ( &$passed ) {
				$passed = $data;
				return $data;
			}
		);
		lazyblocks()->blocks()->marshal_block_data_with_controls( $id, 'Card', null, array() );
		return $passed;
	}

	public function test_default_settings_keep_their_names_and_values() {
		$on     = 'true';
		$off    = 'false';
		$passed = null;
		add_filter(
			'lzb/block_defaults',
			static function ( $defaults ) use ( &$passed ) {
				$passed = $defaults;
				return $defaults + array( 'lazyblocks_added' => 'by a filter' );
			}
		);
		$defaults = lazyblocks()->blocks()->get_block_defaults();

		$this->assertSame( 'by a filter', $defaults['lazyblocks_added'] ?? null );
		$this->assert_same_settings(
			array(
				'lazyblocks_controls'                     => array(),
				'lazyblocks_slug'                         => '',
				'lazyblocks_icon'                         => '',
				'lazyblocks_description'                  => '',
				'lazyblocks_keywords'                     => '',
				'lazyblocks_category'                     => 'text',
				'lazyblocks_code_show_preview'            => 'always',
				'lazyblocks_code_single_output'           => $off,
				'lazyblocks_code_output_method'           => 'html',
				'lazyblocks_code_editor_html'             => '',
				'lazyblocks_code_editor_callback'         => '',
				'lazyblocks_code_frontend_html'           => '',
				'lazyblocks_code_frontend_callback'       => '',
				'lazyblocks_style_block'                  => '',
				'lazyblocks_style_editor'                 => '',
				'lazyblocks_script_view'                  => '',
				'lazyblocks_styles'                       => array(),
				'lazyblocks_supports_color'               => $off,
				'lazyblocks_supports_typography'          => $off,
				'lazyblocks_supports_spacing'             => $off,
				'lazyblocks_supports_dimensions'          => $off,
				'lazyblocks_supports_shadow'              => $off,
				'lazyblocks_supports_border'              => $off,
				'lazyblocks_supports_background'          => $off,
				'lazyblocks_supports_filter'              => $off,
				'lazyblocks_supports_position'            => $off,
				'lazyblocks_supports_interactivity'       => $off,
				'lazyblocks_supports_layout'              => $off,
				'lazyblocks_supports_align'               => array( 'wide', 'full' ),
				'lazyblocks_supports_anchor'              => $off,
				'lazyblocks_supports_classname'           => $on,
				'lazyblocks_supports_multiple'            => $on,
				'lazyblocks_supports_inserter'            => $on,
				'lazyblocks_supports_reusable'            => $on,
				'lazyblocks_supports_lock'                => $on,
				'lazyblocks_supports_html'                => $off,
				'lazyblocks_supports_ghostkit_effects'    => $off,
				'lazyblocks_supports_ghostkit_position'   => $off,
				'lazyblocks_supports_ghostkit_spacings'   => $off,
				'lazyblocks_supports_ghostkit_frame'      => $off,
				'lazyblocks_supports_ghostkit_transform'  => $off,
				'lazyblocks_supports_ghostkit_custom_css' => $off,
				'lazyblocks_supports_ghostkit_display'    => $off,
				'lazyblocks_supports_ghostkit_attributes' => $off,
				'lazyblocks_condition_post_types'         => '',
			),
			$passed
		);
	}

	public function test_block_data_of_a_new_block() {
		$id   = self::factory()->post->create( array( 'post_type' => 'lazyblocks' ) );
		$data = $this->block_data( $id );
		$this->assertStringStartsWith( '<svg', $data['icon'] );
		unset( $data['icon'], $data['edit_url'] );

		$this->assertSame(
			array(
				'id'             => $id,
				'title'          => 'Card',
				'keywords'       => array(),
				'slug'           => 'lazyblock/',
				'description'    => '',
				'category'       => 'text',
				'category_label' => 'text',
				'supports'       => array(
					'customClassName'      => true,
					'anchor'               => false,
					'html'                 => false,
					'multiple'             => true,
					'inserter'             => true,
					'reusable'             => true,
					'color'                => false,
					'layout'               => false,
					'shadow'               => false,
					'spacing'              => false,
					'dimensions'           => false,
					'border'               => false,
					'background'           => false,
					'filter'               => false,
					'position'             => false,
					'interactivity'        => false,
					'typography'           => false,
					'lock'                 => true,
					'align'                => array( 'wide', 'full' ),
					'ghostkit'             => array(
						'effects'    => false,
						'position'   => false,
						'spacings'   => false,
						'frame'      => false,
						'transform'  => false,
						'customCSS'  => false,
						'display'    => false,
						'attributes' => false,
					),
					'__experimentalBorder' => false,
				),
				'controls'       => array(),
				'code'           => array(
					'output_method'     => 'html',
					'editor_html'       => '',
					'editor_callback'   => '',
					'frontend_html'     => '',
					'frontend_callback' => '',
					'show_preview'      => 'always',
					'single_output'     => false,
				),
				'style'          => array(
					'block'  => '',
					'editor' => '',
				),
				'script'         => array( 'view' => '' ),
				'styles'         => array(),
				'condition'      => array(),
			),
			$data
		);
	}

	public function test_block_data_has_every_setting() {
		$id   = $this->create_block();
		$data = $this->block_data( $id );
		unset( $data['edit_url'] );

		$this->assertSame(
			array(
				'id'             => $id,
				'title'          => 'Card',
				'icon'           => '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
				'keywords'       => array( 'card', 'tile' ),
				'slug'           => 'acme/card',
				'description'    => 'Shows "one" card.',
				'category'       => 'mymedia',
				'category_label' => 'My Media',
				'supports'       => array(
					'customClassName'      => false,
					'anchor'               => true,
					'html'                 => true,
					'multiple'             => false,
					'inserter'             => false,
					'reusable'             => false,
					'color'                => array( 'text' => true ),
					'layout'               => array( 'allowSwitching' => true ),
					'shadow'               => true,
					'spacing'              => array( 'margin' => true ),
					'dimensions'           => array( 'minHeight' => true ),
					'border'               => array( 'radius' => true ),
					'background'           => array( 'backgroundImage' => true ),
					'filter'               => array( 'duotone' => true ),
					'position'             => array( 'sticky' => true ),
					'interactivity'        => array( 'interactive' => true ),
					'typography'           => array(
						'fontSize'                 => true,
						'fontWeight'               => true,
						'__experimentalFontWeight' => true,
					),
					'lock'                 => false,
					'align'                => array( 'left' ),
					'ghostkit'             => array(
						'effects'    => true,
						'position'   => true,
						'spacings'   => true,
						'frame'      => true,
						'transform'  => true,
						'customCSS'  => true,
						'display'    => true,
						'attributes' => true,
					),
					'__experimentalBorder' => array( 'radius' => true ),
				),
				'controls'       => array(),
				'code'           => array(
					'output_method'     => 'php',
					'editor_html'       => '<b>Editor</b>',
					'editor_callback'   => '',
					'frontend_html'     => '<?php echo \Demo\title();',
					'frontend_callback' => '',
					'show_preview'      => 'unselected',
					'single_output'     => false,
				),
				'style'          => array(
					'block'  => '.block {}',
					'editor' => '.editor {}',
				),
				'script'         => array( 'view' => 'view();' ),
				'styles'         => self::SETTINGS['styles'],
				'condition'      => array( 'page' ),
			),
			$data
		);
	}

	public function test_every_setting_is_saved() {
		$settings = $this->with_prefix( self::SETTINGS );
		$defaults = lazyblocks()->blocks()->get_block_defaults();
		unset( $defaults['lazyblocks_controls'], $defaults['lazyblocks_code_editor_callback'], $defaults['lazyblocks_code_frontend_callback'] );
		$this->assertSame( array(), array_diff_key( $defaults, $settings ), 'Give a new setting a value in SETTINGS.' );

		$this->assert_same_settings( $settings, $this->read( $this->create_block() ) );
	}

	/**
	 * The block as the JSON export of the plugin holds it.
	 */
	private function export() {
		$id    = $this->create_block();
		$block = $this->block_data( $id );
		wp_delete_post( $id, true );
		lazyblocks()->blocks()->clear_blocks_cache();
		unset( $block['id'], $block['edit_url'] );
		return $block;
	}

	/**
	 * Settings after a trip through JSON. The export also holds the names WordPress has for typography.
	 */
	private function exported_settings() {
		$settings = self::SETTINGS;
		$settings['supports_typography']['__experimentalFontWeight'] = true;
		return $settings;
	}

	/**
	 * Read the settings of a block from its files.
	 */
	private function read_package( $packages ) {
		$this->assertNotWPError( $packages );
		$package = reset( $packages );
		$data    = lazyblocks()->file_blocks()->get_editor_data( $package['definition'], $package['files'] );
		return $this->block_settings( $data );
	}

	/**
	 * Settings in the editor data of a block, without the fields and the callbacks of PHP blocks.
	 */
	private function block_settings( $data ) {
		$this->assertSame( 'Card', $data['title'] );
		unset( $data['title'], $data['controls'], $data['code_editor_callback'], $data['code_frontend_callback'] );
		return $data;
	}

	/**
	 * Settings that block files hold. Only Pro loads the files with styles and scripts, so without it they
	 * are not written.
	 */
	private function file_settings() {
		$pro_files = array( 'style_block', 'style_editor', 'script_view' );
		return array_merge( self::SETTINGS, lazyblocks()->is_pro() ? array() : array_fill_keys( $pro_files, '' ) );
	}

	public function test_json_import_to_the_site_keeps_every_setting() {
		$id = lazyblocks()->tools()->import_block( $this->export() );
		$this->assert_same_settings( $this->with_prefix( $this->exported_settings() ), $this->read( $id ) );
	}

	public function test_json_import_keeps_a_ghost_kit_option_of_an_extension() {
		add_filter( 'lzb/block_defaults', static fn( $defaults ) => $defaults + array( 'lazyblocks_supports_ghostkit_added' => 'false' ) );
		$block                                  = $this->export();
		$block['supports']['ghostkit']['added'] = true;

		$id = lazyblocks()->tools()->import_block( $block );
		$this->assertTrue( $this->read( $id )['lazyblocks_supports_ghostkit_added'] );
		$packages = ( new LazyBlocks_Block_Packages() )->from_legacy_json( array( $block ) );
		$this->assertTrue( $this->read_package( $packages )['supports_ghostkit_added'] );
	}

	public function test_json_import_to_a_theme_keeps_every_setting() {
		$packages = ( new LazyBlocks_Block_Packages() )->from_legacy_json( array( $this->export() ) );
		$this->assert_same_settings( $this->exported_settings(), $this->read_package( $packages ) );
	}

	public function test_block_files_keep_every_setting() {
		$files = lazyblocks()->file_blocks()->build_package( array( 'title' => 'Card' ) + self::SETTINGS );
		$this->assert_same_settings( $this->file_settings(), $this->read_package( ( new LazyBlocks_Block_Packages() )->group_files( $files ) ) );
	}

	public function test_theme_files_keep_every_setting_when_installed_and_saved() {
		lazyblocks()->blocks()->register_post_type();
		lazyblocks()->blocks()->sync_role_caps();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$theme     = get_temp_dir() . uniqid( 'lazy-blocks-theme-' );
		$directory = static fn() => $theme;
		wp_mkdir_p( $theme );
		add_filter( 'stylesheet_directory', $directory );
		$files   = lazyblocks()->file_blocks();
		$service = new LazyBlocks_Block_Packages();
		$install = function ( $data ) use ( $files, $service ) {
			$packages = $service->group_files( $files->build_package( array( 'title' => 'Card' ) + $data ) );
			$this->assertNotWPError( $service->install( $packages, 'theme:' . get_stylesheet() ) );
		};

		try {
			$install( self::SETTINGS );
			$this->assert_same_settings( $this->file_settings(), $this->read_theme_block( 'acme/card' ) );

			$install( array( 'slug' => 'acme/empty-card' ) );
			$saved = $files->save( 'acme/empty-card', array_diff_key( self::SETTINGS, array( 'slug' => '' ) ), $files->open( 'acme/empty-card' )['revision'] );
			$this->assertNotWPError( $saved );
			$this->assert_same_settings( array( 'slug' => 'acme/empty-card' ) + $this->file_settings(), $this->read_theme_block( 'acme/empty-card' ) );
		} finally {
			remove_filter( 'stylesheet_directory', $directory );
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $theme, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $item ) {
				$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
			}
			rmdir( $theme );
			$files->invalidate_discovery();
			lazyblocks()->blocks()->clear_blocks_cache();
		}
	}

	/**
	 * Read the settings of a theme block from the disk.
	 */
	private function read_theme_block( $slug ) {
		lazyblocks()->file_blocks()->invalidate_discovery();
		$opened = lazyblocks()->file_blocks()->open( $slug );
		$this->assertNotWPError( $opened );
		return $this->block_settings( $opened['data'] );
	}

	public function test_ability_returns_every_setting_of_a_block_registered_in_code() {
		if ( ! function_exists( 'wp_get_ability' ) ) {
			$this->markTestSkipped( 'The Abilities API needs WordPress 6.9 or later.' );
		}

		lazyblocks()->blocks()->register_post_type();
		lazyblocks()->blocks()->sync_role_caps();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$block                          = $this->export();
		$block['code']['output_method'] = 'html';
		lazyblocks()->add_block( $block );
		try {
			$data = wp_get_ability( 'lazy-blocks/get-block' )->execute( array( 'slug' => 'acme/card' ) )['data'];
		} finally {
			lazyblocks()->blocks()->remove_block( 'acme/card' );
		}

		$expected = array( 'code_output_method' => 'html' ) + self::SETTINGS;
		foreach ( array_keys( $expected ) as $key ) {
			if ( str_starts_with( $key, 'supports_' ) ) {
				unset( $expected[ $key ] );
			}
		}
		$expected['category'] = 'mymedia';
		$expected['controls'] = array();
		$expected['supports'] = $block['supports'];
		$this->assert_same_settings( $expected, $data );
	}

	/**
	 * Every way to write a setting keeps only the markup its user may save.
	 */
	public function test_settings_of_users_without_unfiltered_html_are_filtered_in_every_write() {
		$icon     = '<svg viewBox="0 0 24 24"><path d="M0 0" /></svg>';
		$settings = array(
			'lazyblocks_icon'        => $icon,
			'lazyblocks_description' => 'A <b>card</b>',
			'lazyblocks_controls'    => array(
				'one' => array(
					'type'    => 'text',
					'name'    => 'one',
					'help'    => 'Read <a href="https://example.com/">more</a>',
					'default' => '5 & 6',
				),
				'two' => array(
					'type' => 'panel',
					'icon' => esc_html( $icon ),
				),
			),
		);
		$probed   = $settings;

		$probed['lazyblocks_icon']                   = str_replace( '<path', '<lzb-probe></lzb-probe><path data-probe="1"', $icon );
		$probed['lazyblocks_description']           .= '<lzb-probe>';
		$probed['lazyblocks_controls']['one']['help'] .= '<lzb-probe>';
		$probed['lazyblocks_controls']['two']['icon']  = esc_html( $probed['lazyblocks_icon'] );

		$expected = $settings;
		$expected['lazyblocks_controls']['one']['default'] = '5 &amp; 6';

		wp_get_current_user()->add_cap( 'unfiltered_html', false );
		$block  = fn() => self::factory()->post->create( array( 'post_type' => 'lazyblocks' ) );
		// A changed icon gets `viewbox`, which HTML reads the same.
		$read   = static fn( $id ) => array_map( static fn( $key ) => map_deep( get_post_meta( $id, $key, true ), static fn( $text ) => str_replace( 'viewbox', 'viewBox', $text ) ), array_combine( array_keys( $settings ), array_keys( $settings ) ) );
		$direct = static function ( $id, $values ) {
			foreach ( $values as $key => $value ) {
				update_post_meta( $id, $key, wp_slash( $value ) );
			}
		};

		$id = $block();
		lazyblocks()->blocks()->save_meta_boxes( $id, $probed, 'rest' );
		$this->assertSame( $expected, $read( $id ), 'Block builder' );

		$id = $block();
		$direct( $id, $probed );
		$this->assertSame( $expected, $read( $id ), 'Custom fields' );

		$id = $block();
		$direct( $id, $settings );
		$this->assertSame( $icon, get_post_meta( $id, 'lazyblocks_icon', true ) );
		$this->assertSame( $settings['lazyblocks_controls']['two'], get_post_meta( $id, 'lazyblocks_controls', true )['two'] );

		// Lazy Blocks Pro reads only the entities of esc_html(), so other ones must not hide what it shows.
		foreach ( array( '&#34;', '&#039;', '&#x27;', '&apos;' ) as $quote ) {
			$id = $block();
			$direct( $id, array( 'lazyblocks_controls' => array( 'two' => array( 'icon' => "&lt;svg class={$quote}a data-probe=1 {$quote}&gt;&lt;/svg&gt;" ) ) ) );
			$stored = get_post_meta( $id, 'lazyblocks_controls', true )['two']['icon'];
			$this->assertSame( html_entity_decode( $stored, ENT_QUOTES | ENT_HTML5 ), str_replace( array( '&lt;', '&gt;', '&quot;', '&#39;', '&amp;' ), array( '<', '>', '"', "'", '&' ), $stored ), $quote );
		}

		// The code of the site writes without a user.
		$id = $block();
		wp_set_current_user( 0 );
		$direct( $id, $probed );
		$this->assertSame( $probed, $read( $id ) );
	}
}
