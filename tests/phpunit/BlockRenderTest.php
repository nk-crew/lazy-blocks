<?php
class BlockRenderTest extends WP_UnitTestCase {
	public function add_test_block( $attrs = array() ) {
		$block_slug = 'lazyblock/test';

		lazyblocks()->add_block( array_merge(
			array(
				'slug' => $block_slug,
			),
			$attrs
		) );

		lazyblocks()->blocks()->register_block_render();
	}

	public function remove_test_block() {
		$block_slug = 'lazyblock/test';

		$registry = WP_Block_Type_Registry::get_instance();
		if ( $registry->is_registered( $block_slug ) ) {
			$registry->unregister( $block_slug );
		}

		lazyblocks()->blocks()->remove_block( $block_slug );
	}

	/**
	 * Strip WP core block classes (e.g. wp-block-paragraph) that vary
	 * between WordPress versions so assertions stay version-agnostic.
	 */
	private function normalize_block_html( $html ) {
		return preg_replace( '/ class="wp-block-paragraph"/', '', $html );
	}

	// Remove test block after each test.
	public function tear_down() {
		$this->remove_test_block();

		parent::tear_down();
	}

	public function test_registered_block_prints_its_own_template() {
		$this->add_test_block( array( 'code' => array( 'frontend_html' => '<p>First {{lazyblock.slug}}</p>' ) ) );
		lazyblocks()->add_block( array( 'slug' => 'lazyblock/second', 'code' => array( 'frontend_html' => '<p>Second</p>' ) ) );

		try {
			foreach ( array( '', '{"lazyblock":{"slug":"lazyblock/test"}} ', '{"lazyblock":{"slug":"lazyblock/second"}} ' ) as $attributes ) {
				$this->assertSame(
					'<div class="wp-block-lazyblock-test"><p>First lazyblock/test</p></div>',
					do_blocks( "<!-- wp:lazyblock/test $attributes/-->" )
				);
			}
		} finally {
			lazyblocks()->blocks()->remove_block( 'lazyblock/second' );
		}
	}

	public function test_null_object_output_clears_the_rendered_selection() {
		$this->add_test_block(
			array(
				'controls' => array(
					'selection' => array( 'type' => 'text', 'name' => 'selection', 'text_output_format' => 'object' ),
					'title'     => array( 'type' => 'text', 'name' => 'title' ),
				),
				'code'     => array( 'frontend_html' => '<p>Selection: {{selection}}</p><p>Title: {{#with selection}}{{title}}{{/with}}</p>' ),
			)
		);
		$markup = '<!-- wp:lazyblock/test {"selection":"123","title":"Parent"} /-->';
		$this->assertStringContainsString( '<p>Selection: 123</p>', do_blocks( $markup ) );

		$hook = 'lzb/control_value/control_name=selection';
		add_filter( $hook, '__return_null' );
		try {
			$this->assertStringContainsString( '<p>Selection: </p><p>Title: </p>', do_blocks( $markup ) );
		} finally {
			remove_filter( $hook, '__return_null' );
		}
	}

	/**
	 * @dataProvider math_operands
	 */
	public function test_math_helper_keeps_the_block( $template, $left, $right, $expected ) {
		$this->add_test_block(
			array(
				'controls' => array(
					'left'  => array( 'type' => 'number', 'name' => 'left' ),
					'right' => array( 'type' => 'number', 'name' => 'right' ),
					'text'  => array( 'type' => 'text', 'name' => 'text' ),
				),
				'code'     => array( 'frontend_html' => '<p>[{{' . $template . '}}]</p>' ),
			)
		);

		$html = do_blocks( '<!-- wp:lazyblock/test ' . wp_json_encode( array( 'left' => $left, 'right' => $right, 'text' => $left ) ) . ' /-->' );

		$this->assertStringContainsString( '<p>[' . $expected . ']</p>', $html );
	}

	public static function math_operands() {
		return array(
			'both numbers'        => array( "math left '*' right", '3', '1.5', '4.5' ),
			'negative remainder'  => array( "math left '%' right", '-7', '3', '-1' ),
			'number with a unit'  => array( "math text '+' right", '10px', '5', '15' ),
			'empty in a sum'      => array( "math left '+' right", '', '5', '5' ),
			'empty subtrahend'    => array( "math left '-' right", '5', '', '5' ),
			'empty in a product'  => array( "math left '*' right", '5', '', '0' ),
			'empty and negative'  => array( "math left '*' right", '', '-5', '0' ),
			'empty and long'      => array( "math left '+' right", '', '1234567890123456', '1234567890123456' ),
			'empty dividend'      => array( "math left '/' right", '', '5', '0' ),
			'text'                => array( "math text '+' right", 'abc', '5', '5' ),
			'division by empty'   => array( "math left '/' right", '5', '', '' ),
			'division by zero'    => array( "math left '/' right", '5', '0', '' ),
			'remainder by empty'  => array( "math left '%' right", '5', '', '' ),
			'remainder by zero'   => array( "math left '%' right", '5', '0', '' ),
			'remainder by a half' => array( "math left '%' right", '5', '0.5', '' ),
			'quoted number'       => array( "math left '*' '2'", '4', '', '8' ),
		);
	}

	public function test_unregistered_control_type_keeps_the_output_and_hides_its_meta() {
		$this->add_test_block(
			array(
				'controls' => array(
					'picked' => array( 'type' => 'missing_picker', 'name' => 'picked', 'default' => 'fallback' ),
					'rows'   => array( 'type' => 'repeater', 'name' => 'rows' ),
					'child'  => array( 'type' => 'missing_picker', 'name' => 'child', 'child_of' => 'rows' ),
					'secret' => array( 'type' => 'missing_picker', 'name' => 'secret', 'save_in_meta' => 'true', 'save_in_meta_name' => 'missing_secret' ),
				),
				'code'     => array( 'frontend_html' => '<p>{{picked}}|{{secret}}|{{#each rows}}{{child}}{{/each}}</p>' ),
			)
		);
		$post_id         = self::factory()->post->create( array( 'meta_input' => array( 'missing_secret' => 'stored' ) ) );
		$previous_post   = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = get_post( $post_id );
		$prepared        = static fn() => 'prepared';
		add_filter( 'lzb/control_value/control_type=missing_picker', $prepared );

		try {
			$markup = '<!-- wp:lazyblock/test {"picked":"12","rows":"' . rawurlencode( '[{"child":"3"}]' ) . '"} /-->';
			$this->assertStringContainsString( '<p>12||3</p>', do_blocks( $markup ) );
			$this->assertStringContainsString( '<p>||</p>', do_blocks( '<!-- wp:lazyblock/test /-->' ) );

			$GLOBALS['lzb_preview_block_data'] = array( 'block_attributes' => array( 'secret' => '' ) );
			$this->assertSame( 'stored', get_lzb_meta( 'missing_secret' ) );
			$this->assertArrayNotHasKey( 'missing_secret', get_registered_meta_keys( 'post' ) );
		} finally {
			unset( $GLOBALS['lzb_preview_block_data'] );
			remove_filter( 'lzb/control_value/control_type=missing_picker', $prepared );
			$GLOBALS['post'] = $previous_post;
		}
	}

	public function test_empty_file_output_preserves_the_saved_empty_string() {
		$this->add_test_block(
			array(
				'controls' => array(
					'attachment' => array( 'type' => 'file', 'name' => 'attachment' ),
				),
				'code'     => array( 'frontend_html' => "<p>{{#compare attachment '===' ''}}No file{{else}}Has file{{/compare}}</p>" ),
			)
		);
		$this->assertStringContainsString( '<p>No file</p>', do_blocks( '<!-- wp:lazyblock/test {"attachment":""} /-->' ) );
	}

	/**
	 * @dataProvider legacy_wrapper_hooks
	 */
	public function test_legacy_wrapper_filter_preserves_multiple_roots( $hook ) {
		$this->add_test_block( array( 'code' => array( 'frontend_html' => '<p>First</p><p>Second</p>' ) ) );
		$this->setExpectedDeprecated( $hook );
		add_filter( $hook, '__return_false' );

		try {
			$this->assertSame( '<p>First</p><p>Second</p>', do_blocks( '<!-- wp:lazyblock/test /-->' ) );
		} finally {
			remove_filter( $hook, '__return_false' );
		}
	}

	public static function legacy_wrapper_hooks() {
		return array(
			array( 'lzb/block_render/allow_wrapper' ),
			array( 'lazyblock/test/frontend_allow_wrapper' ),
			array( 'lazyblock/test/allow_wrapper' ),
		);
	}

	/**
	 * @dataProvider handlebars_registration_hooks
	 */
	public function test_published_block_renders_a_helper_registered_by_a_theme( $hook ) {
		$register = static function ( $handlebars ) {
			$handlebars->registerHelper( 'test_caption', static function () {
				return 'Theme caption';
			} );
		};
		$handlebars = lazyblocks()->handlebars();
		$original   = $handlebars->object;
		add_action( $hook, $register );

		try {
			$handlebars->prepare();
			$this->add_test_block( array( 'code' => array( 'frontend_html' => '<p>{{test_caption}}</p>' ) ) );
			$this->assertSame(
				'<div class="wp-block-lazyblock-test"><p>Theme caption</p></div>',
				do_blocks( '<!-- wp:lazyblock/test /-->' )
			);
		} finally {
			remove_action( $hook, $register );
			$handlebars->object = $original;
		}
	}

	public static function handlebars_registration_hooks() {
		return array(
			array( 'lzb_handlebars_object' ),
			array( 'lzb/handlebars/object' ),
		);
	}

	/**
	 * @dataProvider php_template_hook_versions
	 */
	public function test_php_template_uses_editor_file_then_falls_back( $legacy ) {
		$frontend = wp_tempnam( 'lazy-blocks-deprecations-block.php' );
		$editor   = wp_tempnam( 'lazy-blocks-deprecations-editor.php' );
		file_put_contents( $frontend, '<p>Shared template</p>' );
		file_put_contents( $editor, '<p>Editor template</p>' );

		$resolve = static function ( $filename ) use ( $frontend, $editor ) {
			if ( 'editor.php' === basename( $filename ) ) {
				return $editor;
			}

			return $frontend;
		};
		$exists = static function ( $path, $filename ) use ( $resolve ) {
			return $resolve( $filename );
		};
		$prefix = $legacy ? 'lzb/' : 'lzb/block_render/';
		if ( $legacy ) {
			$this->setExpectedDeprecated( 'lzb/template_exists' );
			$this->setExpectedDeprecated( 'lzb/include_template' );
			$include = $exists;
		} else {
			$include = static function ( $path, $attributes, $block, $location ) use ( $resolve ) {
				$editor_path = $resolve( 'editor.php' );

				return 'editor' === $location && is_file( $editor_path ) ? $editor_path : $resolve( 'block.php' );
			};
		}

		add_filter( $prefix . 'template_exists', $exists, 10, 2 );
		add_filter( $prefix . 'include_template', $include, 10, 4 );

		try {
			$this->add_test_block( array( 'code' => array( 'output_method' => 'template' ) ) );
			$blocks = lazyblocks()->blocks();
			$block  = $blocks->get_block( 'lazyblock/test' );

			$this->assertSame(
				'<div class="wp-block-lazyblock-test"><p>Shared template</p></div>',
				do_blocks( '<!-- wp:lazyblock/test /-->' )
			);
			$this->assertSame(
				'<div useBlockProps><p>Editor template</p></div>',
				$blocks->render_callback( array(), array(), '', 'editor', $block )
			);

			wp_delete_file( $editor );
			$this->assertSame(
				'<div useBlockProps><p>Shared template</p></div>',
				$blocks->render_callback( array(), array(), '', 'editor', $block )
			);
		} finally {
			remove_filter( $prefix . 'template_exists', $exists, 10 );
			remove_filter( $prefix . 'include_template', $include, 10 );
			wp_delete_file( $editor );
			wp_delete_file( $frontend );
		}
	}

	public static function php_template_hook_versions() {
		return array(
			'legacy hooks'  => array( true ),
			'current hooks' => array( false ),
		);
	}

	public function test_missing_theme_template_names_the_expected_file() {
		$this->add_test_block( array( 'code' => array( 'output_method' => 'template' ) ) );
		$source = '<!-- wp:lazyblock/test /-->';

		wp_set_current_user( 0 );
		$this->assertSame( '', do_blocks( $source ) );
		$editor = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$editor->add_cap( 'edit_lazyblocks' );
		wp_set_current_user( $editor->ID );
		$this->assertStringContainsString(
			'Template file <code>blocks/lazyblock-test/block.php</code> not found.',
			do_blocks( $source )
		);
	}

	public function test_missing_theme_template_still_allows_the_include_filter_fallback() {
		$file = wp_tempnam( 'lazy-blocks-missing-template-fallback.php' );
		file_put_contents( $file, '<p>External template</p>' );
		$include = static fn () => $file;
		add_filter( 'lzb/block_render/include_template', $include );

		try {
			$this->add_test_block( array( 'code' => array( 'output_method' => 'template' ) ) );
			$this->assertStringContainsString( '<p>External template</p>', do_blocks( '<!-- wp:lazyblock/test /-->' ) );
		} finally {
			remove_filter( 'lzb/block_render/include_template', $include );
			wp_delete_file( $file );
		}
	}

	public function test_theme_template_error_keeps_surrounding_content_visible() {
		$file = wp_tempnam( 'lazy-blocks-broken-template.php' );
		file_put_contents( $file, '<p>Incomplete output</p><?php ob_start(); throw new RuntimeException( "Fixture <template> error" ); ?>' );
		$template = static fn () => $file;
		add_filter( 'lzb/block_render/template_exists', $template );
		add_filter( 'lzb/block_render/include_template', $template );
		$level = ob_get_level();

		try {
			$this->add_test_block( array( 'code' => array( 'output_method' => 'template' ) ) );
			$source = '<p>Before</p><!-- wp:lazyblock/test /--><p>After</p>';

			wp_set_current_user( 0 );
			$this->assertSame( '<p>Before</p><p>After</p>', do_blocks( $source ) );

			$editor = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
			wp_set_current_user( $editor->ID );
			$request = new WP_REST_Request( 'POST', '/lazy-blocks/v1/block-render' );
			$request->set_param( 'name', 'lazyblock/test' );
			$request->set_param( 'attributes', array() );
			$this->assertSame( 'Could not render the block PHP code.', rest_do_request( $request )->get_data()['message'] );

			$editor->add_cap( 'edit_lazyblocks' );
			wp_set_current_user( 0 );
			wp_set_current_user( $editor->ID );
			$this->assertSame( '<p>Before</p>Fixture &lt;template&gt; error<p>After</p>', do_blocks( $source ) );
			$this->assertSame( 'Fixture <template> error', rest_do_request( $request )->get_data()['message'] );
			$this->assertSame( $level, ob_get_level() );
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			remove_filter( 'lzb/block_render/template_exists', $template );
			remove_filter( 'lzb/block_render/include_template', $template );
			wp_delete_file( $file );
		}
	}

	/**
	 * @dataProvider render_hooks
	 */
	public function test_error_in_a_render_hook_keeps_surrounding_content_visible( $hook ) {
		$fail  = static function () {
			echo 'Unfinished output';
			ob_start();
			throw new RuntimeException( 'Fixture hook error' );
		};
		$level = ob_get_level();
		$code  = array(
			'frontend_html' => '<p>Output</p><?php do_action( "lzb_fixture_code_hook" ); ?>',
			'output_method' => 'lzb_fixture_code_hook' === $hook ? 'php' : 'html',
		);
		if ( 'frontend_callback' === $hook ) {
			$code = array( $hook => $fail );
		} else {
			add_filter( $hook, $fail );
		}

		try {
			$this->add_test_block( array( 'code' => $code ) );
			$source = '<p>Before</p><!-- wp:lazyblock/test /--><p>After</p>';

			wp_set_current_user( 0 );
			$this->assertSame( '<p>Before</p><p>After</p>', do_blocks( $source ) );

			wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
			$request = new WP_REST_Request( 'POST', '/lazy-blocks/v1/block-render' );
			$request->set_param( 'name', 'lazyblock/test' );
			$request->set_param( 'attributes', array() );
			$this->assertSame(
				'lzb_fixture_code_hook' === $hook ? 'Could not render the block PHP code.' : 'Could not render the block.',
				rest_do_request( $request )->get_data()['message']
			);

			$administrator = self::factory()->user->create_and_get( array( 'role' => 'administrator' ) );
			$administrator->add_cap( 'edit_lazyblocks' );
			wp_set_current_user( $administrator->ID );
			$this->assertSame( '<p>Before</p>Fixture hook error<p>After</p>', do_blocks( $source ) );
			$this->assertSame( $level, ob_get_level() );
			$this->assertFalse( doing_filter( $hook ) );
			$this->expectOutputString( '' );
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
			remove_filter( $hook, $fail );
		}
	}

	public function render_hooks() {
		return array(
			'callback of the block' => array( 'frontend_callback' ),
			'attributes'            => array( 'lzb/block_render/attributes' ),
			'callback filter'       => array( 'lazyblock/test/callback' ),
			'output'                => array( 'lzb/block_render/output' ),
			'hook in block code'    => array( 'lzb_fixture_code_hook' ),
		);
	}

	public function test_truncate_adds_an_ellipsis_by_default() {
		$engine = lazyblocks()->handlebars()->object;
		$this->assertSame( 'First...', $engine->render( '{{truncate text 7}}', array( 'text' => 'First second' ) ) );
		$this->assertSame( 'First', $engine->render( "{{truncate text 7 'false'}}", array( 'text' => 'First second' ) ) );
	}

	public function test_truncate_keeps_plain_text_escaped() {
		$engine = lazyblocks()->handlebars()->object;
		$this->assertSame(
			'&lt;em&gt;Title&lt;/em&gt;',
			$engine->render( "{{truncate text 15 'false'}}", array( 'text' => '<em>Title</em> and more' ) )
		);
	}

	public function test_handlebars_image_helper_uses_alt_text_from_a_url_image() {
		$this->assertSame(
			'<img src="https://example.com/image.jpg" alt="A &amp; B">',
			lazyblocks()->handlebars()->object->render(
				'{{{wp_get_attachment_image image}}}',
				array( 'image' => array( 'url' => 'https://example.com/image.jpg', 'alt' => 'A & B' ) )
			)
		);
	}

	public function test_handlebars_image_helper_respects_explicit_decorative_alt_text() {
		$this->assertSame(
			'<img src="https://example.com/image.jpg" alt="">',
			lazyblocks()->handlebars()->object->render(
				"{{{wp_get_attachment_image image 'thumbnail' 'false' ''}}}",
				array( 'image' => array( 'id' => 0, 'url' => 'https://example.com/image.jpg', 'alt' => 'Decorative' ) )
			)
		);
	}

	/**
	 * @dataProvider url_image_attributes
	 */
	public function test_handlebars_image_helper_applies_attributes_to_a_url_image( $attributes, $expected ) {
		$this->assertSame(
			$expected,
			lazyblocks()->handlebars()->object->render(
				"{{{wp_get_attachment_image image 'medium' false attributes}}}",
				array(
					'image'      => array( 'url' => 'https://example.com/image.jpg', 'alt' => 'Saved' ),
					'attributes' => $attributes,
				)
			)
		);
	}

	public static function url_image_attributes() {
		return array(
			'attributes'        => array( 'class=a&loading=eager', '<img src="https://example.com/image.jpg" alt="Saved" class="a" loading="eager">' ),
			'alt in attributes' => array( 'class=a&alt=Own "text"', '<img src="https://example.com/image.jpg" alt="Own &quot;text&quot;" class="a">' ),
			'plain alt text'    => array( 'Q&A: is 1 + 1 = 2?', '<img src="https://example.com/image.jpg" alt="Q&amp;A: is 1 + 1 = 2?">' ),
			'known name later'  => array( 'custom=1&class=a', '<img src="https://example.com/image.jpg" alt="Saved" custom="1" class="a">' ),
			'alt like a list'   => array( 'e=mc2', '<img src="https://example.com/image.jpg" alt="e=mc2">' ),
			'event handler'     => array( 'class=a&onerror=alert(1)&x/onload=alert(1)', '<img src="https://example.com/image.jpg" alt="Saved" class="a">' ),
			'unsafe address'    => array( 'src=javascript:alert(1)', '<img src="" alt="Saved">' ),
		);
	}

	public function test_handlebars_image_helper_accepts_a_numeric_alt_override() {
		$this->assertSame(
			'<img src="https://example.com/image.jpg" alt="42">',
			lazyblocks()->handlebars()->object->render(
				"{{{wp_get_attachment_image image 'thumbnail' 'false' year}}}",
				array( 'image' => array( 'url' => 'https://example.com/image.jpg', 'alt' => 'Saved' ), 'year' => 42 )
			)
		);
	}

	public function test_saved_php_error_keeps_surrounding_content_visible() {
		wp_set_current_user( 0 );
		$this->add_test_block(
			array( 'code' => array( 'output_method' => 'php', 'frontend_html' => '<?php $buffer_level = ob_get_level(); echo "Incomplete output"; throw new RuntimeException( "Fixture template error" ); ?>' ) )
		);
		$level = ob_get_level();
		try {
			$this->assertSame(
				'<p>Before</p><p>After</p>',
				do_blocks( '<p>Before</p><!-- wp:lazyblock/test /--><p>After</p>' )
			);
			$this->assertSame( $level, ob_get_level() );
		} finally {
			while ( ob_get_level() > $level ) {
				ob_end_clean();
			}
		}
	}

	public function test_handlebars_empty_date_has_no_output() {
		$this->assertSame(
			'',
			lazyblocks()->handlebars()->object->render( "{{date_i18n 'Y-m-d' date}}", array( 'date' => '' ) )
		);
	}

	public function test_handlebars_accepts_numeric_time() {
		$this->assertSame(
			'12:30',
			lazyblocks()->handlebars()->object->render( "{{date_i18n 'H:i' date}}", array( 'date' => 1230 ) )
		);
	}

	public function test_rest_frontend_render_has_the_registered_block_wrapper() {
		$this->add_test_block( array( 'code' => array( 'frontend_html' => '<article>Fixture</article>' ) ) );
		$previous = WP_Block_Supports::$block_to_render;
		$block = LazyBlocks_Rest::render_block( 'lazyblock/test', array(), 0, 'frontend', null, true );

		$this->assertSame(
			do_blocks( '<!-- wp:lazyblock/test /-->' ),
			$block['output']
		);
		$this->assertSame( $previous, WP_Block_Supports::$block_to_render );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'POST', '/lazy-blocks/v1/block-render' );
		$request->set_param( 'name', 'lazyblock/test' );
		$request->set_param( 'attributes', array() );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $block['output'], $response->get_data()['response'] );
	}

	public function test_saved_post_meta_takes_priority_only_for_saved_output() {
		$this->add_test_block(
			array(
				'controls' => array(
					'role' => array(
						'name' => 'role',
						'type' => 'text',
						'save_in_meta' => 'true',
						'save_in_meta_name' => 'fixture_role',
					),
				),
				'code' => array( 'frontend_html' => '<p>{{role}}</p>' ),
			)
		);
		$post = self::factory()->post->create_and_get();
		update_post_meta( $post->ID, 'fixture_role', 'Saved role' );
		$previous = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $post;
		try {
			$this->assertStringContainsString(
				'<p>Saved role</p>',
				do_blocks( '<!-- wp:lazyblock/test {"role":"Old role"} /-->' )
			);
			$preview = LazyBlocks_Rest::render_block( 'lazyblock/test', array( 'role' => 'Preview role' ), $post->ID );
			$this->assertStringContainsString( '<p>Preview role</p>', $preview['output'] );
		} finally {
			$GLOBALS['post'] = $previous;
		}
	}

	public function test_post_editor_php_preview_error_keeps_diagnostics_private() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$this->add_test_block(
			array( 'code' => array( 'output_method' => 'php', 'frontend_html' => '<?php throw new RuntimeException( "Fixture template error" ); ?>' ) )
		);
		$request = new WP_REST_Request( 'POST', '/lazy-blocks/v1/block-render' );
		$request->set_param( 'name', 'lazyblock/test' );
		$request->set_param( 'attributes', array() );
		$result = rest_do_request( $request )->get_data();
		$this->assertSame( 'Could not render the block PHP code.', $result['message'] );
	}

	public function test_saved_numeric_meta_keeps_the_number_type_in_php() {
		wp_set_current_user( 0 );
		$this->add_test_block(
			array(
				'controls' => array(
					'quantity' => array(
						'name' => 'quantity',
						'type' => 'number',
						'save_in_meta' => 'true',
						'save_in_meta_name' => 'fixture_quantity',
					),
				),
				'code' => array(
					'output_method' => 'php',
					'frontend_html' => '<?php if ( 4.5 === $attributes["quantity"] ) echo "<p>Expected quantity</p>"; ?>',
				),
			)
		);
		$post = self::factory()->post->create_and_get();
		update_post_meta( $post->ID, 'fixture_quantity', 4.5 );
		$previous = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $post;
		try {
			$this->assertStringContainsString(
				'<p>Expected quantity</p>',
				do_blocks( '<!-- wp:lazyblock/test {"quantity":1} /-->' )
			);
		} finally {
			$GLOBALS['post'] = $previous;
		}
	}

	public function test_simple_block_render() {
		$this->add_test_block( array(
			'code' => array(
				'frontend_html' => '<p>Test</p>',
			),
		) );

		$this->assertEquals(
			'<div class="wp-block-lazyblock-test"><p>Test</p></div>',
			do_blocks( '<!-- wp:lazyblock/test /-->' )
		);
	}

	public function test_empty_block_render() {
		$this->add_test_block( array(
			'code' => array(
				'frontend_html' => '',
			),
		) );

		// Should not render anything.
		$this->assertEquals(
			'',
			do_blocks( '<!-- wp:lazyblock/test /-->' )
		);
	}

	public function test_broken_handlebars_template_keeps_surrounding_content_visible() {
		wp_set_current_user( 0 );
		$this->add_test_block( array(
			'controls' => array(
				'condition' => array(
					'name' => 'a',
					'type' => 'toggle',
				),
			),
			'code' => array(
				'frontend_html' => '{{#if a}}A{{else if b}}B{{else}}C{{/if}}',
			),
		) );

		$this->assertSame(
			'<p>Before</p><p>After</p>',
			do_blocks( '<p>Before</p><!-- wp:lazyblock/test {"a":true} /--><p>After</p>' )
		);
	}

	public function test_broken_handlebars_template_shows_error_to_lazy_block_editors() {
		$editor = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$editor->add_cap( 'edit_lazyblocks' );
		wp_set_current_user( $editor->ID );

		$this->add_test_block( array(
			'controls' => array(
				'condition' => array(
					'name' => 'a',
					'type' => 'toggle',
				),
			),
			'code' => array(
				'frontend_html' => '{{#if a}}A{{else if b}}B{{else}}C{{/if}}',
			),
		) );

		$this->assertSame(
			'Variable name is invalid: &quot;else if b&quot;',
			do_blocks( '<!-- wp:lazyblock/test {"a":true} /-->' )
		);
	}

	public function test_block_render_attributes() {
		$this->add_test_block( array(
			'supports' => array(
				'customClassName' => true,
				'anchor' => true,
			),
			'code' => array(
				'frontend_html' => '<p>Test</p>',
			),
		) );

		$this->assertEquals(
			'<div class="test-class wp-block-lazyblock-test" id="test-id"><p>Test</p></div>',
			do_blocks( '<!-- wp:lazyblock/test {"anchor":"test-id","className":"test-class"} /-->' )
		);
	}

	public function test_block_render_controls() {
		$this->add_test_block( array(
			'controls' => array(
				'control-1' => array(
					'type' => 'text',
					'name' => 'text-control',
				),
			),
			'code' => array(
				'frontend_html' => '<p>{{text-control}}</p>',
			),
		) );

		$this->assertEquals(
			'<div class="wp-block-lazyblock-test"><p>text control val</p></div>',
			do_blocks( '<!-- wp:lazyblock/test {"text-control":"text control val"} /-->' )
		);
	}

	public function test_block_render_inner_blocks_keeps_replacement_references() {
		$this->add_test_block( array(
			'controls' => array(
				'control-1' => array(
					'type' => 'inner_blocks',
					'name' => 'inner-content',
					'placement' => 'content',
				),
			),
			'code' => array(
				'frontend_html' => '<InnerBlocks />',
			),
		) );

		// Backslash references, dollar references and a double backslash, as an author typed them.
		$inner = '<p>a\1 b$1 c\\\\ d${1}</p>';

		$this->assertEquals(
			'<div class="wp-block-lazyblock-test"><div class="lazyblock-inner-blocks">' . $inner . '</div></div>',
			$this->normalize_block_html(
				do_blocks( '<!-- wp:lazyblock/test --><!-- wp:paragraph -->' . $inner . '<!-- /wp:paragraph --><!-- /wp:lazyblock/test -->' )
			)
		);
	}

	public function test_block_render_inner_blocks_component() {
		$this->add_test_block( array(
			'controls' => array(
				'control-1' => array(
					'type' => 'inner_blocks',
					'name' => 'inner-content',
					'placement' => 'content',
				),
			),
			'code' => array(
				'frontend_html' => '<p>Hello:</p><InnerBlocks /><p>there.</p>',
			),
		) );

		$this->assertEquals(
			'<div class="wp-block-lazyblock-test">' .
				'<p>Hello:</p>' .
				'<div class="lazyblock-inner-blocks">' .
					'<p>Inner Blocks</p>' .
					'<p>Number with $ character should not be replaced here -> $10</p>' .
				'</div>' .
				'<p>there.</p>' .
			'</div>',
			$this->normalize_block_html(
				do_blocks(
					'<!-- wp:lazyblock/test -->' .
						'<!-- wp:paragraph --><p>Inner Blocks</p><!-- /wp:paragraph -->' .
						'<!-- wp:paragraph --><p>Number with $ character should not be replaced here -> $10</p><!-- /wp:paragraph -->' .
					'<!-- /wp:lazyblock/test -->'
				)
			)
		);

		$this->remove_test_block();

		/**
		 * Should render custom class in the inner blocks wrapper.
		 */
		$this->add_test_block( array(
			'controls' => array(
				'control-1' => array(
					'type' => 'inner_blocks',
					'name' => 'inner-content',
					'placement' => 'content',
				),
			),
			'code' => array(
				'frontend_html' => '<p>Hello:</p><InnerBlocks className="custom-class" /><p>there.</p>',
			),
		) );

		$this->assertEquals(
			'<div class="wp-block-lazyblock-test">' .
				'<p>Hello:</p>' .
				'<div class="custom-class"><p>Inner</p></div>' .
				'<p>there.</p>' .
			'</div>',
			$this->normalize_block_html(
				do_blocks(
					'<!-- wp:lazyblock/test -->' .
						'<!-- wp:paragraph --><p>Inner</p><!-- /wp:paragraph -->' .
					'<!-- /wp:lazyblock/test -->'
				)
			)
		);

		$this->remove_test_block();

		/**
		 * Should not render inner blocks wrapper.
		 */
		$this->add_test_block( array(
			'controls' => array(
				'control-1' => array(
					'type' => 'inner_blocks',
					'name' => 'inner-content',
					'placement' => 'content',
				),
			),
			'code' => array(
				'frontend_html' => '<p>Hello:</p><InnerBlocks className="custom-class" /><p>there.</p>',
			),
		) );

		add_filter( 'lzb/block_render/allow_inner_blocks_wrapper', '__return_false' );

		$this->assertEquals(
			'<div class="wp-block-lazyblock-test">' .
				'<p>Hello:</p>' .
				'<p>Inner</p>' .
				'<p>there.</p>' .
			'</div>',
			$this->normalize_block_html(
				do_blocks(
					'<!-- wp:lazyblock/test -->' .
						'<!-- wp:paragraph --><p>Inner</p><!-- /wp:paragraph -->' .
					'<!-- /wp:lazyblock/test -->'
				)
			)
		);

		remove_filter( 'lzb/block_render/allow_inner_blocks_wrapper', '__return_false' );
	}

	/**
	 * @dataProvider repeated_inner_blocks_content
	 */
	public function test_only_the_first_inner_blocks_tag_prints_the_nested_blocks( $inner ) {
		$this->add_test_block(
			array( 'code' => array( 'frontend_html' => '<!-- Was <InnerBlocks /> --><div title="<InnerBlocks />"><InnerBlocks className="first" /></div><aside><InnerBlocks /></aside>' ) )
		);

		$this->assertSame(
			'<div class="wp-block-lazyblock-test"><!-- Was <InnerBlocks /> --><div title="<InnerBlocks />"><div class="first">' . $inner . '</div></div><aside></aside></div>',
			do_blocks( '<!-- wp:lazyblock/test --><!-- wp:html -->' . $inner . '<!-- /wp:html --><!-- /wp:lazyblock/test -->' )
		);
	}

	public function test_inner_blocks_in_a_comment_do_not_print_the_nested_blocks() {
		$this->add_test_block( array( 'code' => array( 'frontend_html' => '<!-- <InnerBlocks /> --><p>Text</p>' ) ) );

		$this->assertSame(
			'<div class="wp-block-lazyblock-test"><!-- <InnerBlocks /> --><p>Text</p></div>',
			do_blocks( '<!-- wp:lazyblock/test --><!-- wp:html --><p>Inner</p><!-- /wp:html --><!-- /wp:lazyblock/test -->' )
		);
	}

	public static function repeated_inner_blocks_content() {
		return array(
			'plain text'       => array( '<p>Inner</p>' ),
			'mentions a marker' => array( '<p>useBlockProps</p>' ),
		);
	}

	public function test_block_render_deprecated_inner_blocks_control() {
		$this->add_test_block( array(
			'controls' => array(
				'control-1' => array(
					'type' => 'inner_blocks',
					'name' => 'inner-content',
					'placement' => 'content',
				),
			),
			'code' => array(
				'frontend_html' => '<p>Test</p>{{{inner-content}}}',
			),
		) );

		$filter = static function ( $attributes ) {
			$attributes['inner-content'] .= '<p>Filtered child content</p>';
			return $attributes;
		};
		add_filter( 'lzb/block_render/attributes', $filter, 20 );

		try {
			$this->assertEquals(
				'<div class="wp-block-lazyblock-test">' .
					'<p>Test</p>' .
					'<p>Inner</p><p>Filtered child content</p>' .
				'</div>',
				$this->normalize_block_html(
					do_blocks(
						'<!-- wp:lazyblock/test -->' .
							'<!-- wp:paragraph --><p>Inner</p><!-- /wp:paragraph -->' .
						'<!-- /wp:lazyblock/test -->'
					)
				)
			);
		} finally {
			remove_filter( 'lzb/block_render/attributes', $filter, 20 );
		}
	}
}
