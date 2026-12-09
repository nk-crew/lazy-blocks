<?php
/**
 * Tests file-backed definitions and compatibility with JSON and PHP exports.
 */
class DefinitionSchemaTest extends WP_UnitTestCase {
	public function test_published_schema_matches_the_php_source() {
		$published = file_get_contents( dirname( __DIR__, 2 ) . '/schemas/lazy-block/v1.json' );

		// The published schema is generated with only the bundled Free controls active.
		$free_controls = array();
		foreach ( glob( dirname( __DIR__, 2 ) . '/controls/*/index.php' ) as $file ) {
			$free_controls[ basename( dirname( $file ) ) ] = true;
		}
		$only_free = static fn( $controls ) => array_intersect_key( $controls, $free_controls );
		$pro_loaded = defined( 'LAZY_BLOCKS_PRO' ) && LAZY_BLOCKS_PRO;
		if ( $pro_loaded ) {
			add_filter( 'lzb/controls/all', $only_free, PHP_INT_MAX );
		}
		try {
			$live = wp_json_encode( lazyblocks()->file_blocks()->get_schema() );
		} finally {
			if ( $pro_loaded ) {
				remove_filter( 'lzb/controls/all', $only_free, PHP_INT_MAX );
			}
		}
		$this->assertSame( wp_json_encode( json_decode( $published ) ), $live );
		$this->assertSame( 'https://json-schema.org/draft/2020-12/schema', json_decode( $published, true )['$schema'] );
	}

	public function test_manifest_accepts_a_schema_reference() {
		$definition = '{"$schema":"https://www.lazyblocks.com/schemas/lazy-block/v1.json","version":1,"slug":"lazyblock/heading","title":"Heading"}';
		$block = lazyblocks()->file_blocks()->decode_manifest( $definition, '/blocks/heading' );
		$this->assertSame( 'lazyblock/heading', $block['slug'] );
	}

	public function test_manifest_accepts_legacy_single_output() {
		$definition = '{"version":1,"slug":"lazyblock/heading","title":"Heading","code":{"single_output":"false"}}';
		$block = lazyblocks()->file_blocks()->decode_manifest( $definition, '/blocks/heading' );
		$this->assertSame( 'false', $block['code']['single_output'] );
	}

	/**
	 * @dataProvider invalid_manifests
	 */
	public function test_invalid_manifest_identifies_the_field( $properties, $path ) {
		$definition = $properties + array( 'version' => 1, 'slug' => 'lazyblock/heading', 'title' => 'Heading' );
		$result = lazyblocks()->file_blocks()->decode_manifest( wp_json_encode( $definition ), '/blocks/heading' );
		$this->assertWPError( $result );
		$this->assertStringContainsString( $path . ' ', $result->get_error_message() );
	}

	public static function invalid_manifests() {
		return array(
			'future version' => array( array( 'version' => 2 ), 'version' ),
			'bad slug' => array( array( 'slug' => 'no-namespace' ), 'slug' ),
			'bad condition' => array( array( 'condition_post_types' => 'post' ), 'condition_post_types' ),
			'control type' => array( array( 'controls' => array( 'control_1' => array( 'type' => 5, 'name' => 'value' ) ) ), 'controls.control_1.type' ),
			'control-specific setting' => array( array( 'controls' => array( 'control_1' => array( 'type' => 'select', 'name' => 'value', 'choices' => 'one,two' ) ) ), 'controls.control_1.choices' ),
		);
	}

	public function test_unregistered_control_is_accepted() {
		$definition = '{"version":1,"slug":"lazyblock/heading","title":"Heading","controls":{"control_1":{"type":"custom","name":"value","choices":"one,two"}}}';
		$block = lazyblocks()->file_blocks()->decode_manifest( $definition, '/blocks/heading' );
		$this->assertSame( 'one,two', $block['controls']['control_1']['choices'] );
	}

	public function test_registered_custom_control_can_extend_validation() {
		$register = static fn( $controls ) => $controls + array( 'custom' => array( 'attributes' => array( 'units' => 'em' ) ) );
		$extend = static function ( $schema, $type ) {
			if ( 'custom' === $type ) {
				$schema['properties']['units'] = array( 'type' => 'string', 'enum' => array( 'em', 'px' ) );
				$schema['required'] = array( 'units' );
			}

			return $schema;
		};
		add_filter( 'lzb/controls/all', $register );
		add_filter( 'lzb/definition_schema/control', $extend, 10, 2 );

		try {
			$definition = '{"version":1,"slug":"lazyblock/heading","title":"Heading","controls":{"control_1":{"type":"custom","name":"value","units":"cm"}}}';
			$result = lazyblocks()->file_blocks()->decode_manifest( $definition, '/blocks/heading' );
			$this->assertWPError( $result );
			$this->assertStringContainsString( 'controls.control_1.units ', $result->get_error_message() );
			$block = lazyblocks()->file_blocks()->decode_manifest( str_replace( '"cm"', '"px"', $definition ), '/blocks/heading' );
			$this->assertSame( 'px', $block['controls']['control_1']['units'] );
			$missing = lazyblocks()->file_blocks()->decode_manifest( str_replace( ',"units":"cm"', '', $definition ), '/blocks/heading' );
			$this->assertWPError( $missing );
			$this->assertStringContainsString( 'controls.control_1.units is required.', $missing->get_error_message() );
		} finally {
			remove_filter( 'lzb/definition_schema/control', $extend, 10 );
			remove_filter( 'lzb/controls/all', $register );
		}
	}

	public function test_wrong_field_rejects_the_entire_import() {
		$legacy = $this->legacy_export();
		$invalid = $legacy[0];
		$invalid['slug'] = 'lazyblock/invalid-import';
		$invalid['controls']['control_1']['type'] = 123;
		$message = $this->import_json( wp_json_encode( array( $legacy[0], $invalid ) ) );
		$this->assertStringContainsString( 'controls.control_1.type must be of type string.', $message );
		$this->assertSame( array(), get_posts( array( 'post_type' => 'lazyblocks', 'post_status' => 'publish' ) ) );
	}

	public function test_legacy_export_imports_keyword_arrays_and_inline_code() {
		$this->assertStringContainsString( 'Imported 1 block', $this->import_json( wp_json_encode( $this->legacy_export() ) ) );

		$post = get_posts( array( 'post_type' => 'lazyblocks', 'title' => 'Legacy import fixture' ) )[0];
		$meta = lazyblocks()->blocks()->get_meta_boxes( $post->ID );
		$this->assertSame( 'heading,example', $meta['lazyblocks_keywords'] );
		$this->assertSame( array( 1 => 'wide' ), $meta['lazyblocks_supports_align'] );
		$this->assertSame( 'message', $meta['lazyblocks_controls']['control_1']['name'] );
		$this->assertSame( '<p>{{message}}</p>', $meta['lazyblocks_code_frontend_html'] );
	}

	public function test_php_registration_logs_the_field_and_keeps_the_block() {
		$log = wp_tempnam();
		$previous_log = ini_set( 'error_log', $log );
		try {
			lazyblocks()->add_block( array(
				'slug' => 'lazyblock/debug-registration',
				'title' => 'Debug registration',
				'controls' => array(
					'control_1' => array( 'name' => 'value', 'type' => 'select', 'choices' => 'one,two' ),
				),
			) );
			$this->assertStringContainsString( 'Lazy Blocks: Invalid definition for lazyblock/debug-registration. controls.control_1.choices', file_get_contents( $log ) );
			$this->assertSame( 'Debug registration', lazyblocks()->blocks()->get_block( 'lazyblock/debug-registration' )['title'] );
		} finally {
			lazyblocks()->blocks()->remove_block( 'lazyblock/debug-registration' );
			ini_set( 'error_log', $previous_log );
			wp_delete_file( $log );
		}
	}

	private function legacy_export() {
		return json_decode( file_get_contents( dirname( __DIR__ ) . '/fixtures/legacy-block-export.json' ), true, 512, JSON_THROW_ON_ERROR );
	}

	private function import_json( $json ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$tmp = wp_tempnam( 'legacy.json' );
		file_put_contents( $tmp, $json );
		$previous_post = $_POST;
		$previous_files = $_FILES;
		$tools = lazyblocks()->tools();
		$notices = new ReflectionProperty( LazyBlocks_Tools::class, 'notices' );
		$previous_notices = $notices->getValue( $tools );
		$notices->setValue( $tools, array() );
		try {
			$_POST['lzb_tools_import_nonce'] = wp_create_nonce( 'lzb-tools-import-nonce' );
			$_FILES['lzb_tools_import_json'] = array( 'name' => 'legacy.json', 'tmp_name' => $tmp, 'size' => strlen( $json ), 'error' => UPLOAD_ERR_OK );
			$tools->import_json();
			ob_start();
			$tools->admin_notices();
			return ob_get_clean();
		} finally {
			$_POST = $previous_post;
			$_FILES = $previous_files;
			$notices->setValue( $tools, $previous_notices );
			wp_delete_file( $tmp );
		}
	}
}
