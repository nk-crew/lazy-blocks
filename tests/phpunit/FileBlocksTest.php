<?php

class FileBlocksTest extends WP_UnitTestCase {
	private $root;
	private $folder;
	private $name = 'lazyblock/file-backed-testimonial';

	public function set_up() {
		parent::set_up();
		$this->root = WP_PLUGIN_DIR . '/' . wp_unique_id( 'lazy-blocks-file-test-' );
		$this->folder = $this->root . '/testimonial';
		wp_mkdir_p( $this->folder );
		file_put_contents(
			$this->folder . '/lazy-block.json',
			'{"version":1,"slug":"lazyblock/file-backed-testimonial","title":"From disk","controls":{"author":{"type":"text","name":"author","label":"Original label"}}}'
		);
		file_put_contents( $this->folder . '/block.html', '<p>From disk: {{author}}</p>' );
		$this->assertTrue( lazyblocks()->file_blocks()->add_plugin_directory( $this->root ) );
		lazyblocks()->blocks()->clear_blocks_cache();
	}

	public function tear_down() {
		lazyblocks()->file_blocks()->add_plugin_directory( $this->root );
		if ( WP_Block_Type_Registry::get_instance()->is_registered( $this->name ) ) {
			unregister_block_type( $this->name );
		}
		foreach ( glob( $this->folder . '/*' ) as $file ) {
			wp_delete_file( $file );
		}
		rmdir( $this->folder );
		rmdir( $this->root );
		lazyblocks()->blocks()->clear_blocks_cache();
		parent::tear_down();
	}

	public function test_file_template_renders_without_exposing_source_in_editor_assets() {
		$blocks = lazyblocks()->blocks();
		$blocks->register_block_render();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
		$blocks->register_block();
		$script = wp_scripts()->get_data( 'lazyblocks-editor', 'data' );

		$this->assertStringContainsString( 'file-backed-testimonial', $script );
		$this->assertStringNotContainsString( 'From disk: {{author}}', $script );

		$this->assertStringContainsString(
			'<p>From disk: Alex</p>',
			do_blocks( '<!-- wp:lazyblock/file-backed-testimonial {"author":"Alex"} /-->' )
		);
		$this->assertNull( lazyblocks()->blocks()->get_block( $this->name, true ) );
	}

	public function test_json_export_keeps_file_templates_styles_and_scripts_inline() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$definition = json_decode( file_get_contents( $this->folder . '/lazy-block.json' ), true );
		$definition['code'] = array( 'output_method' => 'php', 'single_output' => true );
		file_put_contents( $this->folder . '/lazy-block.json', wp_json_encode( $definition ) );
		$source = '<?php echo "<p>Keep  literal spacing</p>";';
		file_put_contents( $this->folder . '/block.php', $source );
		file_put_contents( $this->folder . '/editor.php', 'false' );
		file_put_contents( $this->folder . '/block.css', 'p { color: black; }' );
		file_put_contents( $this->folder . '/view.js', 'console.log("Demo");' );
		add_filter( 'lzb/export_json/die', '__return_false' );
		ob_start();
		try {
			lazyblocks()->tools()->export_json( array(), 'blocks', array( $this->name ) );
		} finally {
			$export = ob_get_clean();
			remove_filter( 'lzb/export_json/die', '__return_false' );
		}

		$block = json_decode( $export, true )[0];
		$this->assertSame( $this->name, $block['slug'] );
		$this->assertSame( $source, $block['code']['frontend_html'] );
		$this->assertSame( 'false', $block['code']['editor_html'] );
		$this->assertSame( 'p { color: black; }', $block['style']['block'] );
		$this->assertSame( 'console.log("Demo");', $block['script']['view'] );
		$packages = ( new LazyBlocks_Block_Packages() )->from_legacy_json( array( $block ) );
		$this->assertSame( 'false', $packages[ $this->name ]['files']['editor.php'] );
		lazyblocks()->blocks()->sync_role_caps();
		$copy = $block;
		$copy['slug'] = 'lazyblock/json-source-copy';
		$copy['code']['editor_html'] = false;
		unset( $copy['style'], $copy['script'] );
		$service = new LazyBlocks_Block_Packages();
		$installed = $service->install( $service->from_legacy_json( array( $copy ) ), 'site' );
		$this->assertIsArray( $installed );
		$this->assertSame( 'false', lazyblocks()->blocks()->get_meta_boxes( $installed[ $copy['slug'] ] )['lazyblocks_code_editor_html'] );
		$php = lazyblocks()->tools()->get_block_php_string_code( $block );
		$this->assertStringContainsString( $source, $php );
		$this->assertStringNotContainsString( 'file_backed', $php );
		eval( $php );
		try {
			$blocks = lazyblocks()->blocks();
			$registered = $blocks->get_block( $this->name );
			$this->assertArrayNotHasKey( 'file_backed', $registered );
			$this->assertStringContainsString(
				'<p>Keep  literal spacing</p>',
				$blocks->render_callback( array(), null, null, 'frontend', $registered )
			);
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );
			$blocks->register_block();
			$script = wp_scripts()->get_data( 'lazyblocks-editor', 'data' );
			$this->assertStringContainsString( 'file-backed-testimonial', $script );
			$this->assertStringNotContainsString( 'Keep  literal spacing', $script );
		} finally {
			lazyblocks()->blocks()->remove_block( $this->name );
		}
	}

	public function test_json_export_reports_a_file_block_that_disappeared() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->expectException( WPDieException::class );
		$this->expectExceptionMessage( 'lazyblock/missing-file-block is no longer available' );
		lazyblocks()->tools()->export_json( array(), 'blocks', array( 'lazyblock/missing-file-block' ) );
	}

	public function test_file_editor_saves_sources_and_rejects_an_outdated_revision() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		lazyblocks()->blocks()->sync_role_caps();
		$route = '/lazy-blocks/v1/file-blocks/' . $this->name;
		$opened = rest_do_request( new WP_REST_Request( 'GET', $route ) );
		$this->assertSame( 200, $opened->get_status() );
		$this->assertTrue( $opened->get_data()['can_write'] );

		$revision = $opened->get_data()['revision'];
		$settings = array(
			'title' => 'Saved through Lazy Blocks',
			'code_frontend_html' => '<strong>{{author}}</strong>',
		);
		$save = new WP_REST_Request( 'POST', $route );
		$save->set_body_params( array( 'data' => $settings, 'revision' => $revision ) );
		$this->assertSame( 200, rest_do_request( $save )->get_status() );
		$this->assertSame( '<strong>{{author}}</strong>', file_get_contents( $this->folder . '/block.html' ) );
		$definition = json_decode( file_get_contents( $this->folder . '/lazy-block.json' ), true );
		$this->assertSame( 'Saved through Lazy Blocks', $definition['title'] );
		$this->assertSame( 'Original label', $definition['controls']['author']['label'] );

		file_put_contents( $this->folder . '/block.html', '<strong>Changed in the IDE</strong>' );
		$this->assertSame( 409, rest_do_request( $save )->get_status() );
		$this->assertSame( '<strong>Changed in the IDE</strong>', file_get_contents( $this->folder . '/block.html' ) );
	}

	public function test_file_editor_requires_permission_to_edit_the_owning_plugin() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		wp_get_current_user()->add_cap( 'edit_lazyblocks' );
		$opened = lazyblocks()->file_blocks()->open( $this->name );
		$this->assertFalse( $opened['can_write'] );
		$this->assertSame( 'WordPress does not allow editing these plugin or theme files. Their code is hidden in the editor.', $opened['read_only_message'] ?? '' );
		$this->assertSame( '', $opened['data']['code_frontend_html'] );
		$save = lazyblocks()->file_blocks()->save( $this->name, array( 'code_frontend_html' => 'replacement' ), $opened['revision'] );
		$this->assertSame( 'lazy_blocks_file_read_only', $save->get_error_code() );
		$this->assertSame( $opened['read_only_message'], $save->get_error_message() );
		$this->assertSame( '<p>From disk: {{author}}</p>', file_get_contents( $this->folder . '/block.html' ) );
	}

	public function test_file_editor_requires_the_right_to_block_code() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		lazyblocks()->blocks()->sync_role_caps();
		$files  = lazyblocks()->file_blocks();
		$opened = $files->open( $this->name );
		$this->assertTrue( $opened['can_write'] );

		add_filter( 'lzb/allow_unfiltered_html', '__return_false' );
		$this->assertFalse( $files->open( $this->name )['can_write'] );
		$this->assertWPError( $files->save( $this->name, array( 'code_frontend_html' => 'replacement' ), $opened['revision'] ) );
		$this->assertSame( '<p>From disk: {{author}}</p>', file_get_contents( $this->folder . '/block.html' ) );
	}

	public function test_empty_translated_message_does_not_grant_file_access() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		wp_get_current_user()->add_cap( 'edit_lazyblocks' );
		$blank = static function ( $translated, $text ) {
			return 'WordPress does not allow editing these plugin or theme files. Their code is hidden in the editor.' === $text ? '' : $translated;
		};
		add_filter( 'gettext_lazy-blocks', $blank, 10, 2 );
		try {
			$this->assertFalse( lazyblocks()->file_blocks()->open( $this->name )['can_write'] );
		} finally {
			remove_filter( 'gettext_lazy-blocks', $blank, 10 );
		}
	}
	public function test_exports_portable_manifest_and_separate_template() {
		$post = self::factory()->post->create_and_get(
			array(
				'post_type' => 'lazyblocks',
				'post_title' => 'Portable Testimonial',
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_post_meta( $post->ID, 'lazyblocks_code_frontend_html', '<p>{{author}}</p>' );
		update_post_meta( $post->ID, 'lazyblocks_controls', array( 'author' => array( 'name' => 'author', 'type' => 'text' ) ) );

		$files = lazyblocks()->file_blocks()->get_export_files( $post, 'lazyblock/portable-testimonial' );
		$root = 'blocks/lazyblock-portable-testimonial/';
		$this->assertSame( '<p>{{author}}</p>', $files[ $root . 'block.html' ] );
		$this->assertSame( '', $files[ $root . 'editor.html' ] );
		$manifest = json_decode( $files[ $root . 'lazy-block.json' ], true );
		$this->assertSame( 'https://www.lazyblocks.com/schemas/lazy-block/v1.json', $manifest['$schema'] );
		$this->assertSame( 1, $manifest['version'] );
		$this->assertSame( 'lazyblock/portable-testimonial', $manifest['slug'] );
		$this->assertSame( 'text', $manifest['controls']['author']['type'] );
		$this->assertArrayNotHasKey( 'id', $manifest );
		$this->assertArrayNotHasKey( 'frontend_html', $manifest['code'] );
	}

	public function test_folder_export_adds_the_schema_without_rewriting_the_source() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$files = lazyblocks()->file_blocks()->get_bundle_files( $this->name );
		$manifest = json_decode( $files['blocks/lazyblock-file-backed-testimonial/lazy-block.json'], true );
		$this->assertSame( 'https://www.lazyblocks.com/schemas/lazy-block/v1.json', $manifest['$schema'] );
		$this->assertArrayNotHasKey( '$schema', json_decode( file_get_contents( $this->folder . '/lazy-block.json' ), true ) );
	}

	public function test_editor_uses_definition_from_the_same_snapshot_as_the_revision() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		lazyblocks()->blocks()->sync_role_caps();
		$files = lazyblocks()->file_blocks();
		$this->assertSame( 'From disk', $files->get_bundles()[ $this->name ]['definition']['title'] );

		$manifest = $this->folder . '/lazy-block.json';
		$updated = json_decode( file_get_contents( $manifest ), true );
		$updated['title'] = 'Changed in the IDE';
		$updated['supports']['spacing'] = array( 'padding' => true, 'margin' => false );
		file_put_contents( $manifest, wp_json_encode( $updated ) );

		$opened = $files->open( $this->name );
		$this->assertSame( 'Changed in the IDE', $opened['data']['title'] );
		$this->assertSame( array( 'padding' => true, 'margin' => false ), $opened['data']['supports_spacing'] );

		$saved = $files->save( $this->name, array( 'description' => 'Added in WordPress' ), $opened['revision'] );
		$this->assertSame( 'Changed in the IDE', $saved['data']['title'] );
		$this->assertSame( 'Added in WordPress', $saved['data']['description'] );
	}

	public function test_malformed_bundle_is_diagnosed_without_breaking_registry() {
		$manifest = $this->folder . '/lazy-block.json';
		$definition = json_decode( file_get_contents( $manifest ), true );
		$definition['controls'] = '';
		file_put_contents( $manifest, wp_json_encode( $definition ) );

		$files = lazyblocks()->file_blocks();
		$this->assertArrayNotHasKey( $this->name, $files->get_bundles() );
		$this->assertStringContainsString( 'controls', implode( ' ', $files->get_issues() ) );
		$this->assertNull( lazyblocks()->blocks()->get_block( $this->name ) );
	}

	public function test_compile_error_preserves_the_other_files_on_save() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		lazyblocks()->blocks()->sync_role_caps();
		$files = lazyblocks()->file_blocks();
		$open = $files->open( $this->name );
		$changes = array(
			'title' => 'Would be updated',
			'code_output_method' => 'php',
			'code_frontend_html' => '<?php break;',
		);
		$result = $files->save( $this->name, $changes, $open['revision'] );
		$this->assertSame( 'lazy_blocks_invalid_php', $result->get_error_code() );
		$this->assertSame( 'From disk', $files->open( $this->name )['data']['title'] );
		$this->assertFileDoesNotExist( $this->folder . '/block.php' );
	}

	public function test_valid_php_template_can_be_saved_and_rendered_with_template_arguments() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		lazyblocks()->blocks()->sync_role_caps();
		$files = lazyblocks()->file_blocks();
		$opened = $files->open( $this->name );
		$source = '<?php echo esc_html( $args["attributes"]["author"] );';
		if ( ! filter_var( ini_get( 'short_open_tag' ), FILTER_VALIDATE_BOOLEAN ) ) {
			$source = '<?xml version="1.0"?>' . $source;
		}
		$saved = $files->save(
			$this->name,
			array(
				'code_output_method' => 'php',
				'code_frontend_html' => $source,
			),
			$opened['revision']
		);
		$this->assertSame( 'php', $saved['data']['code_output_method'] );
		lazyblocks()->blocks()->clear_blocks_cache();
		lazyblocks()->blocks()->register_block_render();

		$this->assertStringContainsString(
			'Alex',
			do_blocks( '<!-- wp:lazyblock/file-backed-testimonial {"author":"Alex"} /-->' )
		);
	}

	public function test_this_in_block_code_is_the_blocks_object() {
		$source = '<?php echo $this === lazyblocks()->blocks() ? "same" : "other";';
		$this->assertSame( 'same', lazyblocks()->blocks()->php_eval( $source, array(), array() ) );

		$definition = json_decode( file_get_contents( $this->folder . '/lazy-block.json' ), true );
		$definition['code'] = array( 'output_method' => 'php', 'single_output' => true );
		file_put_contents( $this->folder . '/lazy-block.json', wp_json_encode( $definition ) );
		file_put_contents( $this->folder . '/block.php', $source );
		lazyblocks()->file_blocks()->invalidate_discovery();
		lazyblocks()->blocks()->clear_blocks_cache();
		lazyblocks()->blocks()->register_block_render();
		$this->assertStringContainsString( 'same', do_blocks( '<!-- wp:lazyblock/file-backed-testimonial /-->' ) );
	}

	public function test_php_file_error_is_shown_to_administrators_only() {
		file_put_contents(
			$this->folder . '/lazy-block.json',
			'{"version":1,"slug":"lazyblock/file-backed-testimonial","title":"From disk","code":{"output_method":"php"}}'
		);
		file_put_contents( $this->folder . '/block.php', '<p>Incomplete output</p><?php ob_start(); throw new RuntimeException( "Fixture file error" );' );
		lazyblocks()->file_blocks()->invalidate_discovery();
		lazyblocks()->blocks()->register_block_render();
		$source = '<p>Before</p><!-- wp:' . $this->name . ' /--><p>After</p>';
		$level  = ob_get_level();

		try {
			wp_set_current_user( 0 );
			$this->assertSame( '<p>Before</p><p>After</p>', do_blocks( $source ) );

			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			lazyblocks()->blocks()->sync_role_caps();
			$this->assertSame( '<p>Before</p>Fixture file error<p>After</p>', do_blocks( $source ) );
			$this->assertSame( $level, ob_get_level() );
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
	}

	public function test_builder_preview_uses_the_registered_file_block_name() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		lazyblocks()->blocks()->sync_role_caps();
		lazyblocks()->blocks()->register_block_render();

		$request = new WP_REST_Request( 'POST', '/lazy-blocks/v1/block-builder-preview' );
		$request->set_body_params(
			array(
				'context' => 'frontend',
				'attributes' => array( 'author' => 'Author in preview' ),
				'file_block' => $this->name,
				'block' => array(
					'slug' => $this->name,
					'code_output_method' => 'php',
					'code_frontend_html' => '<div useBlockProps><?php echo esc_html( $args["attributes"]["author"] ); ?></div>',
				),
			)
		);

		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( 'wp-block-lazyblock-file-backed-testimonial', $response->get_data()['response'] );
		$this->assertStringContainsString( 'Author in preview', $response->get_data()['response'] );
	}

	public function test_cannot_register_a_manifest_with_a_non_string_meta_key() {
		$manifest = $this->folder . '/lazy-block.json';
		$definition = json_decode( file_get_contents( $manifest ), true );
		$definition['controls']['author']['save_in_meta'] = 'true';
		$definition['controls']['author']['save_in_meta_name'] = array( 'author' );
		file_put_contents( $manifest, wp_json_encode( $definition ) );

		$files = lazyblocks()->file_blocks();
		$this->assertArrayNotHasKey( $this->name, $files->get_bundles() );
		$this->assertStringContainsString( 'save_in_meta_name', implode( ' ', $files->get_issues() ) );
	}

	public function test_file_write_filter_can_keep_the_stored_template() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		lazyblocks()->blocks()->sync_role_caps();
		$files = lazyblocks()->file_blocks();
		$opened = $files->open( $this->name );
		$keep_template = static function ( $proposed, $stored ) {
			$proposed['lazyblocks_code_frontend_html'] = $stored['lazyblocks_code_frontend_html'];
			return $proposed;
		};
		add_filter( 'lzb/block_data_before_write', $keep_template, 10, 2 );

		try {
			$saved = $files->save(
				$this->name,
				array( 'title' => 'Updated', 'code_frontend_html' => '<p>Rejected by filter</p>' ),
				$opened['revision']
			);
			$this->assertSame( 'Updated', $saved['data']['title'] );
			$this->assertSame( '<p>From disk: {{author}}</p>', file_get_contents( $this->folder . '/block.html' ) );
		} finally {
			remove_filter( 'lzb/block_data_before_write', $keep_template );
		}
	}

	public function test_missing_editor_template_uses_frontend_until_split_is_saved() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		lazyblocks()->blocks()->sync_role_caps();
		$files = lazyblocks()->file_blocks();
		$opened = $files->open( $this->name );
		$this->assertTrue( $opened['data']['code_single_output'] );

		$saved = $files->save( $this->name, array( 'code_single_output' => false ), $opened['revision'] );
		$this->assertFalse( $saved['data']['code_single_output'] );
		$this->assertSame( '', file_get_contents( $this->folder . '/editor.html' ) );

		$updated = $files->save(
			$this->name,
			array(
				'code_output_method' => 'php',
				'code_frontend_html' => '<p>PHP output</p>',
				'code_editor_html' => '',
			),
			$saved['revision']
		);
		$this->assertFalse( $updated['data']['code_single_output'] );
		$this->assertSame( '', file_get_contents( $this->folder . '/editor.php' ) );
	}

	public function test_file_change_during_write_filters_is_preserved() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		lazyblocks()->blocks()->sync_role_caps();
		$files = lazyblocks()->file_blocks();
		$opened = $files->open( $this->name );
		$path = $this->folder . '/block.html';
		$edit_on_disk = static function ( $proposed ) use ( $path ) {
			file_put_contents( $path, '<p>External edit</p>' );
			return $proposed;
		};
		add_filter( 'lzb/block_data_before_write', $edit_on_disk );

		try {
			$error = $files->save(
				$this->name,
				array( 'title' => 'Conflicting', 'code_frontend_html' => '<p>WordPress edit</p>' ),
				$opened['revision']
			);
			$this->assertSame( 409, $error->get_error_data()['status'] );
			$this->assertSame( '<p>External edit</p>', file_get_contents( $path ) );
			$this->assertSame( 'From disk', $files->open( $this->name )['data']['title'] );
		} finally {
			remove_filter( 'lzb/block_data_before_write', $edit_on_disk );
		}
	}

	public function test_adding_a_plugin_directory_refreshes_the_prepared_blocks() {
		$directory = $this->root . '/late-bundles';
		$folder = $directory . '/new-block';
		wp_mkdir_p( $folder );
		$manifest = $folder . '/lazy-block.json';
		file_put_contents( $manifest, '{"version":1,"slug":"lazyblock/late-bundle","title":"Registered late"}' );

		try {
			$blocks = lazyblocks()->blocks();
			$this->assertNull( $blocks->get_block( 'lazyblock/late-bundle' ) );
			$this->assertTrue( lazyblocks()->file_blocks()->add_plugin_directory( $directory ) );
			$this->assertSame( 'Registered late', $blocks->get_block( 'lazyblock/late-bundle' )['title'] );
		} finally {
			wp_delete_file( $manifest );
			rmdir( $folder );
			rmdir( $directory );
		}
	}

	public function test_zip_can_import_to_site_with_its_slugs_and_fields_intact() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		lazyblocks()->blocks()->sync_role_caps();
		$files = lazyblocks()->file_blocks()->build_package(
			array(
				'slug'               => 'site-import-test',
				'title'              => 'Imported testimonial',
				'controls'           => array( 'author' => array( 'name' => 'author', 'type' => 'text' ) ),
				'supports_anchor'    => true,
				'code_single_output' => true,
				'code_frontend_html' => '<p>Imported {{author}}</p>',
			)
		);
		$zip_path = wp_tempnam( 'lazy-blocks-export.zip' );
		require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
		$archive = new PclZip( $zip_path );
		foreach ( $files as $name => $content ) {
			$entries[] = array( PCLZIP_ATT_FILE_NAME => $name, PCLZIP_ATT_FILE_CONTENT => $content );
		}
		$this->assertNotEmpty( $archive->create( $entries ) );

		try {
			$service  = new LazyBlocks_Block_Packages();
			$packages = $service->read_zip( $zip_path );
			$this->assertIsArray( $packages, is_wp_error( $packages ) ? $packages->get_error_message() : '' );
			$result = $service->install( $packages, 'site' );
			$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
			$block = lazyblocks()->blocks()->get_block( 'lazyblock/site-import-test' );
			$this->assertSame( 'publish', get_post_status( $result['lazyblock/site-import-test'] ) );
			$this->assertSame( 'Imported testimonial', $block['title'] );
			$this->assertSame( 'text', $block['controls']['author']['type'] );
			$this->assertTrue( $block['supports']['anchor'] );
			$this->assertSame( '<p>Imported {{author}}</p>', $block['code']['frontend_html'] );
			$duplicate = $service->install( $packages, 'site' );
			$this->assertSame( 'lzb_package_name_exists', $duplicate->get_error_code() );
		} finally {
			wp_delete_file( $zip_path );
		}
	}

	/**
	 * @dataProvider zip_members
	 */
	public function test_zip_import_names_a_refused_file_and_skips_macos_files( $members, $expected ) {
		$manifest = '{"version":1,"slug":"lazyblock/zipped","title":"Zipped"}';
		$path     = wp_tempnam( 'lazy-blocks-members.zip' );
		$zip      = new ZipArchive();
		$zip->open( $path, ZipArchive::OVERWRITE );
		foreach ( array( 'lazy-block.json' => $manifest, 'block.html' => '<p>Zipped</p>' ) as $name => $content ) {
			$zip->addFromString( 'blocks/lazyblock-zipped/' . $name, $content );
		}
		foreach ( $members as $name ) {
			$zip->addFromString( $name, 'Extra' );
		}
		$zip->close();
		$limit = static fn() => strlen( $manifest ) + 20;
		add_filter( 'upload_size_limit', $limit );

		try {
			$result = ( new LazyBlocks_Block_Packages() )->read_zip( $path );
			if ( $expected ) {
				$this->assertWPError( $result );
				$this->assertSame( $expected, $result->get_error_message() );
			} else {
				$this->assertSame( array( 'lazy-block.json', 'block.html' ), array_keys( $result['lazyblock/zipped']['files'] ) );
			}
		} finally {
			remove_filter( 'upload_size_limit', $limit );
			wp_delete_file( $path );
		}
	}

	public static function zip_members() {
		return array(
			'macOS files'      => array( array( '.DS_Store', 'blocks/.DS_Store', '__MACOSX/blocks/lazyblock-zipped/._block.html' ), '' ),
			'unsupported file' => array( array( 'blocks/lazyblock-zipped/notes.md' ), 'The archive contains a file that does not belong to a block: blocks/lazyblock-zipped/notes.md' ),
			'too large'        => array( array( 'blocks/lazyblock-zipped/block.css', 'blocks/lazyblock-zipped/view.js' ), 'The unpacked files are larger than the 76 B upload limit of this site. Reading stopped at: blocks/lazyblock-zipped/view.js' ),
		);
	}

	public function test_refused_export_names_the_block() {
		lazyblocks()->blocks()->sync_role_caps();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$ids = array();
		foreach ( array( 'Portable' => '<p>Portable</p>', 'Reads its folder' => '<?php echo __DIR__; ?>' ) as $title => $code ) {
			$id = self::factory()->post->create( array( 'post_type' => 'lazyblocks', 'post_title' => $title ) );
			update_post_meta( $id, 'lazyblocks_slug', sanitize_title( $title ) );
			update_post_meta( $id, 'lazyblocks_code_output_method', 'php' );
			update_post_meta( $id, 'lazyblocks_code_frontend_html', $code );
			$ids[] = $id;
		}

		$this->expectException( WPDieException::class );
		$this->expectExceptionMessage( 'Could not export the block &quot;Reads its folder&quot; (lazyblock/reads-its-folder). This PHP template uses its file location' );
		lazyblocks()->tools()->export_blocks_zip( $ids );
	}

	public function test_moving_a_site_block_preserves_the_existing_post_and_rendering() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		lazyblocks()->blocks()->sync_role_caps();
		$slug = 'lazyblock/move-to-theme-test';
		$post = self::factory()->post->create_and_get(
			array( 'post_type' => 'lazyblocks', 'post_status' => 'publish', 'post_title' => 'Move to theme test' )
		);
		update_post_meta( $post->ID, 'lazyblocks_slug', 'move-to-theme-test' );
		update_post_meta( $post->ID, 'lazyblocks_code_frontend_html', '<p>Moved {{author}}</p>' );
		update_post_meta( $post->ID, 'lazyblocks_controls', array( 'author' => array( 'name' => 'author', 'type' => 'text' ) ) );
		$change_theme_path = fn() => $this->root;
		add_filter( 'stylesheet_directory', $change_theme_path );
		$files   = lazyblocks()->file_blocks();
		$blocks  = lazyblocks()->blocks();
		$folder  = $this->root . '/blocks/lazyblock-move-to-theme-test';
		$content = '<!-- wp:lazyblock/move-to-theme-test {"author":"Reader"} /-->';

		try {
			$blocks->clear_blocks_cache();
			$blocks->register_block_render();
			$this->assertStringContainsString( '<p>Moved Reader</p>', do_blocks( $content ) );
			$service  = new LazyBlocks_Block_Packages();
			$packages = $service->group_files( $files->get_export_files( $post, $slug ) );
			$result   = $service->install( $packages, 'theme:' . get_stylesheet(), $post->ID );
			$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
			$this->assertSame( 'draft', get_post_status( $post->ID ) );
			$this->assertSame( $slug, get_post_meta( $post->ID, '_lazyblocks_theme_backup', true ) );
			$this->assertSame( $folder, $files->get_bundles()[ $slug ]['folder'] );
			unregister_block_type( $slug );
			$this->assertTrue( $blocks->get_block( $slug )['file_backed'] );
			$blocks->register_block_render();
			$this->assertStringContainsString( '<p>Moved Reader</p>', do_blocks( $content ) );
			file_put_contents( $folder . '/block.html', '<p>Edited in theme {{author}}</p>' );
			wp_update_post( array( 'ID' => $post->ID, 'post_status' => 'publish' ) );
			$this->assertSame( $post->ID, $blocks->get_block( $slug )['id'] );
			$this->assertStringContainsString( '<p>Moved Reader</p>', do_blocks( $content ) );
			$this->assertSame( '<p>Edited in theme {{author}}</p>', file_get_contents( $folder . '/block.html' ) );
		} finally {
			remove_filter( 'stylesheet_directory', $change_theme_path );
			foreach ( glob( $folder . '/*' ) as $file ) {
				wp_delete_file( $file );
			}
			if ( is_dir( $folder ) ) {
				rmdir( $folder );
				rmdir( dirname( $folder ) );
			}
			if ( WP_Block_Type_Registry::get_instance()->is_registered( $slug ) ) {
				unregister_block_type( $slug );
			}
			$files->invalidate_discovery();
		}
	}

	public function test_theme_import_refuses_two_blocks_that_share_a_folder() {
		lazyblocks()->blocks()->sync_role_caps();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$theme_path = fn() => $this->root;
		add_filter( 'stylesheet_directory', $theme_path );
		$files = array();
		foreach ( array( 'one' => 'acme/card-big', 'two' => 'acme-card/big' ) as $folder => $slug ) {
			$files[ "blocks/$folder/lazy-block.json" ] = wp_json_encode( array( 'version' => 1, 'slug' => $slug, 'title' => $folder ) );
			$files[ "blocks/$folder/block.html" ]      = $folder;
		}

		try {
			$service = new LazyBlocks_Block_Packages();
			$result  = $service->install( $service->group_files( $files ), 'theme:' . get_stylesheet() );
			$this->assertWPError( $result );
			$this->assertStringContainsString( 'blocks/acme-card-big', $result->get_error_message() );
			$this->assertDirectoryDoesNotExist( $this->root . '/blocks/acme-card-big' );
		} finally {
			remove_filter( 'stylesheet_directory', $theme_path );
			array_map( 'wp_delete_file', glob( $this->root . '/blocks/acme-card-big/*' ) );
			foreach ( array( '/blocks/acme-card-big', '/blocks' ) as $folder ) {
				if ( is_dir( $this->root . $folder ) ) {
					rmdir( $this->root . $folder );
				}
			}
			lazyblocks()->file_blocks()->invalidate_discovery();
		}
	}

	public function test_moving_a_theme_template_block_uses_its_files_in_place() {
		lazyblocks()->blocks()->sync_role_caps();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$slug = 'lazyblock/template-in-theme';
		$post = self::factory()->post->create_and_get( array( 'post_type' => 'lazyblocks', 'post_title' => 'Template in theme' ) );
		update_post_meta( $post->ID, 'lazyblocks_slug', 'template-in-theme' );
		update_post_meta( $post->ID, 'lazyblocks_code_output_method', 'template' );
		$folder = $this->root . '/blocks/lazyblock-template-in-theme';
		wp_mkdir_p( $folder );
		file_put_contents( $folder . '/block.php', '<p>Theme template</p>' );
		file_put_contents( $folder . '/view.js', '' );
		$files       = lazyblocks()->file_blocks();
		$blocks      = lazyblocks()->blocks();
		$theme_path  = fn() => $this->root;
		$template    = static fn( $path, $name ) => $folder . '/' . basename( $name );
		$include     = static fn() => $folder . '/block.php';
		$stay_active = static fn( $data ) => array( 'post_status' => 'publish' ) + $data;
		add_filter( 'stylesheet_directory', $theme_path );
		add_filter( 'lzb/block_render/template_exists', $template, 10, 2 );
		add_filter( 'lzb/block_render/include_template', $include );

		try {
			$blocks->clear_blocks_cache();
			$service  = new LazyBlocks_Block_Packages();
			$packages = $service->group_files( $files->get_export_files( $post, $slug ) );
			$this->assertIsArray( $packages );
			$theme = 'theme:' . get_stylesheet();

			file_put_contents( $folder . '/notes.md', 'Notes' );
			$refused = $service->install( $packages, $theme, $post->ID );
			$this->assertWPError( $refused );
			$this->assertSame( 'The folder blocks/lazyblock-template-in-theme in the theme already has other files: notes.md. Move them out of the folder, then try again.', $refused->get_error_message() );
			wp_delete_file( $folder . '/notes.md' );

			add_filter( 'wp_insert_post_data', $stay_active );
			$this->assertSame( 'lzb_move_site_failed', $service->install( $packages, $theme, $post->ID )->get_error_code() );
			remove_filter( 'wp_insert_post_data', $stay_active );
			$this->assertSame( array( $folder . '/block.php', $folder . '/view.js' ), glob( $folder . '/*' ) );

			$this->assertIsArray( $service->install( $packages, $theme, $post->ID ) );
			$this->assertSame( 'draft', get_post_status( $post->ID ) );
			$this->assertSame( '<p>Theme template</p>', file_get_contents( $folder . '/block.php' ) );
			$blocks->register_block_render();
			$this->assertTrue( $blocks->get_block( $slug )['file_backed'] );
			$this->assertStringContainsString( '<p>Theme template</p>', do_blocks( '<!-- wp:' . $slug . ' /-->' ) );
		} finally {
			remove_filter( 'wp_insert_post_data', $stay_active );
			remove_filter( 'stylesheet_directory', $theme_path );
			remove_filter( 'lzb/block_render/template_exists', $template );
			remove_filter( 'lzb/block_render/include_template', $include );
			array_map( 'wp_delete_file', glob( $folder . '/*' ) );
			rmdir( $folder );
			rmdir( dirname( $folder ) );
			if ( WP_Block_Type_Registry::get_instance()->is_registered( $slug ) ) {
				unregister_block_type( $slug );
			}
			$files->invalidate_discovery();
		}
	}

	public function test_child_theme_bundle_overrides_parent_without_inheriting_its_files() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		lazyblocks()->blocks()->sync_role_caps();
		$child = $this->root . '/child-theme';
		$parent = $this->root . '/parent-theme';
		wp_mkdir_p( $child );
		wp_mkdir_p( $parent );
		$filters = array(
			'pre_option_stylesheet' => static fn() => 'child-theme',
			'pre_option_template' => static fn() => 'parent-theme',
			'stylesheet_directory' => static fn() => $child,
			'template_directory' => static fn() => $parent,
		);
		foreach ( $filters as $hook => $filter ) {
			add_filter( $hook, $filter );
		}
		$slug = 'lazyblock/shared-theme-banner';
		$files = lazyblocks()->file_blocks();
		$service = new LazyBlocks_Block_Packages();

		try {
			$this->assertSame( array( 'child-theme', 'parent-theme' ), array_keys( $files->get_themes() ) );
			$package = $files->build_package( array( 'slug' => $slug, 'title' => 'Parent banner', 'code_frontend_html' => 'Parent template' ) );
			$package[ 'blocks/lazyblock-shared-theme-banner/block.css' ] = '.banner { color: orange; }';
			$result = $service->install( $service->group_files( $package ), 'theme:parent-theme' );
			$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
			$this->assertSame( 'Parent banner', $files->get_bundles()[ $slug ]['definition']['title'] );
			$this->assertNotNull( $files->get_source_path( $files->get_bundles()[ $slug ], 'style_block' ) );

			$package = $files->build_package( array( 'slug' => $slug, 'title' => 'Child banner', 'code_frontend_html' => 'Child template' ) );
			$backup = self::factory()->post->create( array( 'post_type' => 'lazyblocks', 'post_status' => 'draft' ) );
			update_post_meta( $backup, 'lazyblocks_slug', 'shared-theme-banner' );
			$packages = $service->group_files( $package );
			$conflict = $service->install( $packages, 'theme:child-theme', 0, $slug );
			$this->assertSame( 'lzb_package_name_exists', $conflict->get_error_code() );
			update_post_meta( $backup, '_lazyblocks_theme_backup', $slug );
			$result = $service->install( $packages, 'theme:child-theme', 0, $slug );
			$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
			$bundle = $files->get_bundles()[ $slug ];
			$this->assertSame( 'child-theme', $bundle['theme'] );
			$this->assertSame( 'Child banner', $bundle['definition']['title'] );
			$this->assertSame( 'Child template', $files->open( $slug )['data']['code_frontend_html'] );
			$this->assertNull( $files->get_source_path( $bundle, 'style_block' ) );
			$this->assertSame( 'Parent template', file_get_contents( $parent . '/blocks/lazyblock-shared-theme-banner/block.html' ) );
		} finally {
			foreach ( $filters as $hook => $filter ) {
				remove_filter( $hook, $filter );
			}
			foreach ( array( $child, $parent ) as $theme ) {
				$folder = $theme . '/blocks/lazyblock-shared-theme-banner';
				foreach ( glob( $folder . '/*' ) as $file ) {
					wp_delete_file( $file );
				}
				if ( is_dir( $folder ) ) {
					rmdir( $folder );
					rmdir( dirname( $folder ) );
				}
				rmdir( $theme );
			}
			$files->invalidate_discovery();
		}
	}

	public function test_creates_a_php_file_block_in_a_theme_whose_stylesheet_is_site() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		lazyblocks()->blocks()->sync_role_caps();
		$stylesheet = static fn() => 'site';
		$directory = fn() => $this->root;
		add_filter( 'pre_option_stylesheet', $stylesheet );
		add_filter( 'pre_option_template', $stylesheet );
		add_filter( 'stylesheet_directory', $directory );
		$slug = 'lazyblock/php-theme-test';
		$folder = $this->root . '/blocks/lazyblock-php-theme-test';

		try {
			$request = new WP_REST_Request( 'POST', '/lazy-blocks/v1/file-blocks' );
			$request->set_body_params( array(
				'theme' => 'theme:site',
				'data' => array(
					'title' => 'PHP in a theme named Site',
					'slug' => 'php-theme-test',
					'code_output_method' => 'php',
					'code_single_output' => true,
					'code_frontend_html' => '<?php echo "Theme PHP";',
				),
			) );
			$result = rest_do_request( $request );
			$this->assertSame( 200, $result->get_status(), wp_json_encode( $result->get_data() ) );
			$this->assertSame( '<?php echo "Theme PHP";', file_get_contents( $folder . '/block.php' ) );
			$this->assertNull( lazyblocks()->blocks()->get_block( $slug, true ) );
			$this->assertStringContainsString( 'lazyblocks_file=lazyblock%2Fphp-theme-test', lazyblocks()->blocks()->get_block( $slug )['edit_url'] );
		} finally {
			remove_filter( 'pre_option_stylesheet', $stylesheet );
			remove_filter( 'pre_option_template', $stylesheet );
			remove_filter( 'stylesheet_directory', $directory );
			foreach ( glob( $folder . '/*' ) as $file ) {
				wp_delete_file( $file );
			}
			if ( is_dir( $folder ) ) {
				rmdir( $folder );
				rmdir( dirname( $folder ) );
			}
			lazyblocks()->file_blocks()->invalidate_discovery();
		}
	}

	public function test_export_warns_when_php_uses_its_original_folder() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$manifest = $this->folder . '/lazy-block.json';
		$definition = json_decode( file_get_contents( $manifest ), true );
		$definition['code']['output_method'] = 'php';
		file_put_contents( $manifest, wp_json_encode( $definition ) );
		file_put_contents( $this->folder . '/block.php', '<?php echo basename( __DIR__ );' );
		$result = lazyblocks()->file_blocks()->get_bundle_files( $this->name );
		$this->assertSame( 'lzb_template_not_portable', $result->get_error_code() );
		$this->assertFileExists( $this->folder . '/block.php' );
	}

	public function test_legacy_theme_conversion_keeps_ghost_kit_supports() {
		$service = new LazyBlocks_Block_Packages();
		$packages = $service->from_legacy_json( array( array(
			'title' => 'Legacy with Ghost Kit',
			'slug' => 'lazyblock/legacy-ghost-kit',
			'supports' => array( 'ghostkit' => array( 'effects' => true, 'customCSS' => true ) ),
		) ) );
		$package = $packages['lazyblock/legacy-ghost-kit'];
		$data = lazyblocks()->file_blocks()->get_editor_data( $package['definition'], $package['files'] );
		$this->assertTrue( $data['supports_ghostkit_effects'] );
		$this->assertTrue( $data['supports_ghostkit_custom_css'] );
		$invalid = $service->from_legacy_json( array( array(
			'title' => 'Malformed Legacy Block',
			'slug' => 'lazyblock/malformed-legacy',
			'supports' => 'none',
		) ) );
		$this->assertSame( 'lazy_blocks_invalid_file_definition', $invalid->get_error_code() );
		$this->assertStringContainsString( 'supports', $invalid->get_error_message() );
	}

}
