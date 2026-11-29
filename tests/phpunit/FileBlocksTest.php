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

	public function test_definition_from_plugin_folder_renders_and_stays_out_of_the_database() {
		lazyblocks()->blocks()->register_block_render();

		$this->assertStringContainsString(
			'<p>From disk: Alex</p>',
			do_blocks( '<!-- wp:lazyblock/file-backed-testimonial {"author":"Alex"} /-->' )
		);
		$this->assertNull( lazyblocks()->blocks()->get_block( $this->name, true ) );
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
		$this->assertSame( '', $opened['data']['code_frontend_html'] );
		$save = lazyblocks()->file_blocks()->save( $this->name, array( 'code_frontend_html' => 'replacement' ), $opened['revision'] );
		$this->assertSame( 'lazy_blocks_file_read_only', $save->get_error_code() );
		$this->assertSame( '<p>From disk: {{author}}</p>', file_get_contents( $this->folder . '/block.html' ) );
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
		$this->assertSame( 1, $manifest['version'] );
		$this->assertSame( 'lazyblock/portable-testimonial', $manifest['slug'] );
		$this->assertSame( 'text', $manifest['controls']['author']['type'] );
		$this->assertArrayNotHasKey( 'id', $manifest );
		$this->assertArrayNotHasKey( 'frontend_html', $manifest['code'] );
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

	public function test_builder_preview_uses_the_registered_file_block_name() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		lazyblocks()->blocks()->sync_role_caps();
		lazyblocks()->blocks()->register_block_render();

		$request = new WP_REST_Request( 'POST', '/lazy-blocks/v1/block-builder-preview' );
		$request->set_body_params(
			array(
				'context' => 'frontend',
				'attributes' => array(),
				'file_block' => $this->name,
				'block' => array(
					'slug' => $this->name,
					'code_output_method' => 'html',
					'code_frontend_html' => '<div useBlockProps>Preview</div>',
				),
			)
		);

		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( 'wp-block-lazyblock-file-backed-testimonial', $response->get_data()['response'] );
	}

}
