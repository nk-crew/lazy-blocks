<?php
class RepeaterControlTest extends WP_UnitTestCase {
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

	// Remove test block after each test.
	public function tear_down() {
		$this->remove_test_block();

		parent::tear_down();
	}

	// Register a block gated on a Repeater control with a single text child control.
	public function register_repeater_block() {
		$this->add_test_block( array(
			'controls' => array(
				'control_repeater' => array(
					'type' => 'repeater',
					'name' => 'my_repeater',
					'placement' => 'content',
				),
				'control_text' => array(
					'type' => 'text',
					'name' => 'text',
					'default' => '',
					'child_of' => 'control_repeater',
					'placement' => 'content',
				),
			),
			'code' => array(
				'frontend_callback' => function( $attributes ) {
					echo 'is array: ' . ( is_array( $attributes['my_repeater'] ) ? 1 : 0 );

					if ( ! empty( $attributes['my_repeater'] ) && is_array( $attributes['my_repeater'] ) ) {
						foreach ( $attributes['my_repeater'] as $row ) {
							echo ' text: ' . $row['text'];
						}
					}
				},
			),
		) );
	}

	// The empty default (`%5B%5D`) should decode to an empty array, not break the render.
	public function test_default_value() {
		$this->register_repeater_block();

		$this->assertEquals(
			'<div class="wp-block-lazyblock-test">' .
				'is array: 1' .
			'</div>',
			do_blocks( '<!-- wp:lazyblock/test /-->' )
		);
	}

	// The URL-encoded JSON string form produced by the editor must keep working (no regression).
	public function test_encoded_string_value() {
		$this->register_repeater_block();

		$encoded = rawurlencode( wp_json_encode( array(
			array( 'text' => 'a' ),
			array( 'text' => 'b' ),
			array( 'text' => 'c' ),
		) ) );

		$this->assertEquals(
			'<div class="wp-block-lazyblock-test">' .
				'is array: 1' .
				' text: a' .
				' text: b' .
				' text: c' .
			'</div>',
			do_blocks( '<!-- wp:lazyblock/test {"my_repeater":"' . $encoded . '"} /-->' )
		);
	}

	// A Repeater value authored in the block markup as a raw JSON array must survive
	// `WP_Block_Type::prepare_attributes_for_render()` and reach the render callback.
	public function test_raw_array_value() {
		$this->register_repeater_block();

		$this->assertEquals(
			'<div class="wp-block-lazyblock-test">' .
				'is array: 1' .
				' text: a' .
				' text: b' .
				' text: c' .
			'</div>',
			do_blocks( '<!-- wp:lazyblock/test {"my_repeater":[{"text":"a"},{"text":"b"},{"text":"c"}]} /-->' )
		);
	}

	// A meta Repeater must keep a single scalar type, `register_meta()` does not accept a union.
	public function test_meta_backed_repeater_keeps_scalar_type() {
		$this->add_test_block( array(
			'controls' => array(
				'control_repeater' => array(
					'type' => 'repeater',
					'name' => 'my_repeater',
					'save_in_meta' => 'true',
					'placement' => 'content',
				),
			),
		) );

		$block           = lazyblocks()->blocks()->get_block( 'lazyblock/test' );
		$meta_attributes = lazyblocks()->blocks()->prepare_block_meta_attributes( $block['controls'], '', $block );

		$this->assertSame( 'string', $meta_attributes['my_repeater']['type'] );
	}

	/**
	 * Register a block with encoded values in the content and in post meta.
	 */
	private function register_encoded_values_block() {
		$this->add_test_block(
			array(
				'controls' => array(
					'control_1' => array(
						'type' => 'repeater',
						'name' => 'rows',
					),
					'control_2' => array(
						'type'     => 'rich_text',
						'name'     => 'text',
						'child_of' => 'control_1',
					),
					'control_3' => array(
						'type'     => 'image',
						'name'     => 'photo',
						'child_of' => 'control_1',
					),
					'control_4' => array(
						'type' => 'image',
						'name' => 'cover',
					),
					'control_5' => array(
						'type'         => 'repeater',
						'name'         => 'meta_rows',
						'save_in_meta' => 'true',
					),
					'control_6' => array(
						'type'     => 'image',
						'name'     => 'photo',
						'child_of' => 'control_5',
					),
					'control_8' => array(
						'type' => 'repeater',
						'name' => 'rows',
					),
					'control_7' => array(
						'type'     => 'text',
						'name'     => 'cover',
						'child_of' => 'control_1',
					),
				),
			)
		);
	}

	/**
	 * Save a post with a Repeater, an Image and a Repeater in post meta, and return the stored values.
	 *
	 * @param string $role Role of the author.
	 * @param string $text Text of every field.
	 *
	 * @return array Sent and stored values.
	 */
	private function save_encoded_values( $role, $text ) {
		// The same as `encodeURI( JSON.stringify( value ) )` in the editor.
		$readable = str_split( ';,/?:@&=+$!*\'()#' );
		$encode   = static fn( $value ) => str_replace( array_map( 'rawurlencode', $readable ), $readable, rawurlencode( wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) );
		$image  = $encode( array( 'caption' => $text ) );
		$rows   = $encode(
			array(
				array(
					'text'  => $text,
					'photo' => $image,
				),
			)
		);
		$sent   = array(
			'rows'      => $rows,
			'cover'     => $image,
			'meta_rows' => $rows,
		);

		wp_set_current_user( $this->factory->user->create( array( 'role' => $role ) ) );
		$block   = array(
			'blockName'    => 'lazyblock/test',
			'attrs'        => array_diff_key( $sent, array( 'meta_rows' => 1 ) ),
			'innerBlocks'  => array(),
			'innerContent' => array(),
		);
		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_title'   => 'Encoded values',
					'post_content' => '<!-- wp:group --><div class="wp-block-group">' . serialize_block( $block ) . '</div><!-- /wp:group -->',
				)
			)
		);
		update_post_meta( $post_id, 'meta_rows', wp_slash( $rows ) );

		$stored              = parse_blocks( get_post( $post_id )->post_content )[0]['innerBlocks'][0]['attrs'];
		$stored['meta_rows'] = get_post_meta( $post_id, 'meta_rows', true );

		return array( $sent, $stored );
	}

	/**
	 * Encoded values of a user without the right to unfiltered HTML keep only the markup post content allows.
	 */
	public function test_encoded_values_are_filtered_for_users_without_unfiltered_html() {
		$this->register_encoded_values_block();
		list( , $stored ) = $this->save_encoded_values( 'author', '<p>Intro: "text" 100%</p><lzb-probe>probe</lzb-probe>' );

		$decode = static fn( $value ) => json_decode( rawurldecode( $value ), true );
		$clean  = '<p>Intro: "text" 100%</p>probe';
		foreach ( array( 'rows', 'meta_rows' ) as $name ) {
			$row = $decode( $stored[ $name ] )[0];
			$this->assertSame( $clean, $row['text'], $name );
			$this->assertSame( $clean, $decode( $row['photo'] )['caption'], $name );
			$this->assertStringContainsString( ':', $stored[ $name ], 'The editor looks for a colon to choose how to decode.' );
		}
		$this->assertSame( $clean, $decode( $stored['cover'] )['caption'] );
	}

	/**
	 * The content of a block widget follows the same rules as post content.
	 */
	public function test_encoded_values_in_block_widgets_are_filtered() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Multisite withholds unfiltered_html from a single-site administrator.' );
		}
		$this->register_encoded_values_block();
		$admin = $this->factory->user->create_and_get( array( 'role' => 'administrator' ) );
		$save  = static function ( $caption, $customizer_id = 0 ) {
			$block   = array(
				'blockName'    => 'lazyblock/test',
				'attrs'        => array( 'cover' => rawurlencode( wp_json_encode( array( 'caption' => $caption ) ) ) ),
				'innerContent' => array(),
			);
			$content = serialize_block( $block );
			if ( $customizer_id ) {
				require_once ABSPATH . WPINC . '/class-wp-customize-manager.php';
				$manager                 = new WP_Customize_Manager( array( 'settings_previewed' => false ) );
				$GLOBALS['wp_customize'] = $manager; // Publishing reads it.
				$manager->set_post_value( "widget_block[$customizer_id]", array( 'raw_instance' => array( 'content' => $content ) ) );
				$manager->widgets->register_settings();
				$manager->save_changeset_post( array( 'status' => 'publish' ) );
				unset( $GLOBALS['wp_customize'] );
				$stored = parse_blocks( get_option( 'widget_block' )[ $customizer_id ]['content'] );
				return json_decode( rawurldecode( $stored[0]['attrs']['cover'] ), true )['caption'];
			}
			$request = new WP_REST_Request( 'POST', '/wp/v2/widgets' );
			$request->set_body_params(
				array(
					'id_base'  => 'block',
					'sidebar'  => 'wp_inactive_widgets',
					'instance' => array( 'raw' => array( 'content' => $content ) ),
				)
			);
			$widget = rest_do_request( $request )->get_data();
			$stored = parse_blocks( get_option( 'widget_block' )[ (int) substr( $widget['id'], 6 ) ]['content'] );
			return json_decode( rawurldecode( $stored[0]['attrs']['cover'] ), true )['caption'];
		};

		wp_set_current_user( $admin->ID );
		$this->assertSame( 'C:\\a <lzb-probe>b', $save( 'C:\\a <lzb-probe>b' ) );
		$this->assertSame( 'C:\\a <lzb-probe>b', $save( 'C:\\a <lzb-probe>b', 90 ) );

		$admin->add_cap( 'unfiltered_html', false );
		wp_set_current_user( 0 );
		wp_set_current_user( $admin->ID );
		$this->assertSame( 'C:\\a b', $save( 'C:\\a <lzb-probe>b' ) );
		$this->assertSame( 'C:\\a b', $save( 'C:\\a <lzb-probe>b', 91 ) );
	}

	/**
	 * Encoded values without markup to remove keep their bytes.
	 */
	public function test_encoded_values_without_disallowed_markup_are_kept() {
		$this->register_encoded_values_block();
		foreach ( array( "Привет 😀, it's 5 < 10 > 2 <= 3 [gallery id=\"1\"]", '<p style="color:red">Text <strong>bold</strong></p>' ) as $text ) {
			list( $sent, $stored ) = $this->save_encoded_values( 'author', $text );

			$this->assertSame( $sent, $stored );
		}
	}

	/**
	 * JSON of a changed value has `<`, `>` and `&` as escapes.
	 */
	private function with_readable_tags( $json ) {
		return str_replace( array( '\u003C', '\u003E', '\u0026' ), array( '<', '>', '&' ), $json );
	}

	/**
	 * Values the editor does not write itself follow the same rules, and rows keep their shape.
	 *
	 * @dataProvider unusual_encoded_values
	 */
	public function test_unusual_encoded_values_are_filtered( $json, $expected ) {
		$this->register_encoded_values_block();
		$post_id = $this->factory->post->create();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'author' ) ) );
		update_post_meta( $post_id, 'meta_rows', wp_slash( rawurlencode( $json ) ) );
		$this->assertSame( $expected, $this->with_readable_tags( rawurldecode( get_post_meta( $post_id, 'meta_rows', true ) ) ) );

		// Plain JSON stays plain, without a `%` that the editor cannot decode.
		update_post_meta( $post_id, 'meta_rows', wp_slash( $json ) );
		$this->assertSame( str_replace( '%', '\u0025', $expected ), $this->with_readable_tags( get_post_meta( $post_id, 'meta_rows', true ) ) );
	}

	public function unusual_encoded_values() {
		return array(
			'markup in the key of a control' => array( '[{"photo<lzb-probe>":"{\"caption\":\"<lzb-probe>a\"}"}]', '[{"photo":"{\"caption\":\"a\"}"}]' ),
			'the same key twice'             => array( '[{"photo":"{\"a\":\"<lzb-probe>\",\"a\":\"b\"}"}]', '[{"photo":"{\"a\":\"b\"}"}]' ),
			'allowed markup'                 => array( '[{"text":"<strong>a</strong> 100%"}]', '[{"text":"<strong>a</strong> 100%"}]' ),
			'half of an emoji'               => array( '[{"text":"\ud83d<lzb-probe>a \\\\ud83d"}]', '[{"text":"�a \\\\ud83d"}]' ),
			'number out of range'            => array( '[{"text":"<lzb-probe>a","n":1e999}]', '[{"text":"a","n":0}]' ),
			'too many levels'                => array( '[{"text":"<lzb-probe>a","n":' . str_repeat( '[', 600 ) . str_repeat( ']', 600 ) . '}]', '' ),
			'rows as an object'              => array( '{"0":{"photo":"{\"caption\":\"\\\\u003clzb-probe>a\"}"},"x":{"photo":"{\"caption\":\"\\\\u003clzb-probe>b\"}"}}', '{"0":{"photo":"{\"caption\":\"a\"}"},"x":{"photo":"{\"caption\":\"b\"}"}}' ),
			'row named as a control'         => array( '{"0":{"photo":"{\"caption\":\"\\\\u003clzb-probe>a\"}"},"photo":{"photo":"{\"caption\":\"\\\\u003clzb-probe>b\"}"}}', '{"0":{"photo":"{\"caption\":\"a\"}"},"photo":{"photo":"{\"caption\":\"b\"}"}}' ),
			'empty row'                      => array( '[{"text":"<lzb-probe>a"},{}]', '[{"text":"a"},{}]' ),
		);
	}

	/**
	 * The editor leaves `%3D` encoded in a value with `:`, and PHP reads it as `=`. Both have to see allowed markup.
	 */
	public function test_values_read_in_two_ways_are_filtered() {
		$this->register_encoded_values_block();
		$post_id = $this->factory->post->create();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'author' ) ) );

		update_post_meta( $post_id, 'meta_rows', '%5B%7B%22text%22:%22%3Cp%20title%3D%5C%22x%20data=1%20y%5C%22%3Ehi%3C/p%3E%22%7D%5D' );
		$this->assertSame( '%5B%7B%22text%22:%22%5Cu003Cp%20title=%5C%22x%20data=1%20y%5C%22%5Cu003Ehi%5Cu003C/p%5Cu003E%22%7D%5D', get_post_meta( $post_id, 'meta_rows', true ) );

		$address = '%7B%22url%22:%22https://example.com/?a%3Db%22%7D';
		update_post_meta( $post_id, 'meta_rows', $address );
		$this->assertSame( $address, get_post_meta( $post_id, 'meta_rows', true ) );
	}

	/**
	 * Removing a tag can leave JSON that was only text before.
	 */
	public function test_json_behind_a_removed_tag_is_dropped() {
		$controls = lazyblocks()->controls();
		$names    = array( 'photo' => array() );

		$this->assertSame( '', $controls->sanitize_encoded_value( '<i-x>[{"text":"%3Clzb-probe%3Ea"}]', $names ) );
		$this->assertSame( '', $controls->sanitize_encoded_value( '[{"text":"\u003clzb-probe>a"}<i-x>]', $names ) );
		$this->assertSame( '[{"photo":""}]', $controls->sanitize_encoded_value( '[{"photo":"<i-x>{\"caption\":\"\\\\u003clzb-probe>a\"}"}]', $names ) );
		$this->assertSame( 'Text [1]', $controls->sanitize_encoded_value( '<i-x>Text [1]', $names ) );
	}

	/**
	 * A text field can have the name of an Image outside its Repeater.
	 */
	public function test_text_named_as_an_outer_image_is_filtered_as_text() {
		$this->register_encoded_values_block();
		$post_id = $this->save_rows( rawurlencode( wp_json_encode( array( array( 'cover' => '<lzb-probe>2024' ), array( 'cover' => '["<a title=\\"x data=1 y\\">b</a>"]' ) ) ) ) );

		$rows = json_decode( rawurldecode( $this->get_rows( $post_id ) ), true );
		$this->assertSame( '2024', $rows[0]['cover'] );
		$this->assertSame( wp_kses_post( '["<a title=\\"x data=1 y\\">b</a>"]' ), $rows[1]['cover'] );
	}

	/**
	 * WordPress filters the stored value as text on every save.
	 *
	 * @dataProvider values_saved_again
	 */
	public function test_next_saves_do_not_change_a_filtered_value( $value, $expected ) {
		$this->register_encoded_values_block();
		$post_id = $this->save_rows( $value );
		$stored  = $this->get_rows( $post_id );
		$this->assertSame( $expected, json_decode( rawurldecode( $stored ), true )[0]['text'] );
		$this->assertSame( $value[0], $stored[0], 'Plain JSON stays plain, and an encoded value stays encoded.' );

		for ( $i = 0; $i < 2; $i++ ) {
			wp_update_post( wp_slash( array( 'ID' => $post_id, 'post_content' => get_post( $post_id )->post_content ) ) );
			$this->assertSame( $stored, $this->get_rows( $post_id ) );
		}
	}

	public function values_saved_again() {
		$link = '<a href="https://example.com/?a=1&amp;b=2">b</a>';
		$json = wp_json_encode( array( array( 'text' => $link . ' R&D<lzb-probe>' ) ), JSON_HEX_TAG );
		return array(
			'plain JSON'            => array( $json, $link . ' R&amp;D' ),
			'encoded'               => array( rawurlencode( $json ), $link . ' R&amp;D' ),
			'plain JSON with a %20' => array( '[{"text":"\u003clzb-probe\u003ea%20b"}]', 'a b' ),
		);
	}

	/**
	 * Save the rows as an author.
	 */
	private function save_rows( $value ) {
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'author' ) ) );
		return wp_insert_post( wp_slash( array( 'post_title' => 'Rows', 'post_content' => serialize_block( array( 'blockName' => 'lazyblock/test', 'attrs' => array( 'rows' => $value ), 'innerContent' => array() ) ) ) ) );
	}

	private function get_rows( $post_id ) {
		return parse_blocks( get_post( $post_id )->post_content )[0]['attrs']['rows'];
	}

	/**
	 * A value inside a value inside a value is read once per level.
	 */
	public function test_deeply_nested_values_are_filtered_in_reasonable_time() {
		$value = '<lzb-probe>a';
		$names = array();
		for ( $level = 0; $level < 40; $level++ ) {
			$json  = wp_json_encode( array( 'a' => 'x=y', 'photo' => $value ), JSON_UNESCAPED_SLASHES );
			$value = str_replace( '%3A', ':', rawurlencode( $json ) );
			$names = array( 'photo' => $names );
		}

		$value = lazyblocks()->controls()->sanitize_encoded_value( $value, $names );
		for ( $level = 0; $level < 40; $level++ ) {
			$value = json_decode( rawurldecode( $value ), true )['photo'];
		}
		$this->assertSame( 'a', $value );
	}

	/**
	 * Controls with one name decode a value in turn.
	 */
	public function test_every_level_of_a_value_is_filtered() {
		$controls = lazyblocks()->controls();
		$encode   = static fn( $value ) => rawurlencode( wp_json_encode( $value ) );
		$value    = static fn( $text ) => $encode( $encode( $encode( array( 'caption' => $text ) ) ) );
		$names    = array( 'photo' => array( '' => array() ) );
		$decode   = static fn( $value ) => json_decode( rawurldecode( $value ), true );

		$clean = $controls->sanitize_encoded_value( $value( '<lzb-probe>a' ), $names['photo'] );
		$this->assertSame( array( 'caption' => 'a' ), $decode( $decode( $decode( $clean ) ) ) );

		$rows = $controls->sanitize_encoded_value( $encode( array( array( 'photo' => $value( '<lzb-probe>a' ) ) ) ), $names );
		$this->assertSame( array( 'caption' => 'a' ), $decode( $decode( $decode( $decode( $rows )[0]['photo'] ) ) ) );

		$kept = $value( '<strong>a</strong> 100%' );
		$this->assertSame( $kept, $controls->sanitize_encoded_value( $kept, $names['photo'] ) );
	}

	/**
	 * A block with attributes that are not valid JSON does not stop the save. WordPress before 6.9 makes such JSON itself
	 * when an attribute of any block ends with a backslash.
	 */
	public function test_a_block_with_unreadable_attributes_is_saved() {
		$this->register_encoded_values_block();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'author' ) ) );

		$post_id = wp_insert_post( wp_slash( array( 'post_title' => 'Backslash', 'post_content' => '<!-- wp:paragraph {"placeholder":"C:\\\\"} --><p>Text</p><!-- /wp:paragraph -->' ) ) );
		$this->assertStringContainsString( '<p>Text</p>', get_post( $post_id )->post_content );

		$broken = '<!-- wp:paragraph {"placeholder":"C:\\"} --><p>Text</p><!-- /wp:paragraph -->';
		$cover  = static fn( $caption ) => '<!-- wp:lazyblock/test {"cover":"' . str_replace( '%3A', ':', rawurlencode( wp_json_encode( array( 'caption' => $caption ) ) ) ) . '"} /-->';
		$save   = static fn( $content ) => wp_unslash( lazyblocks()->blocks()->sanitize_encoded_content( wp_slash( $content ) ) );
		$this->assertNull( parse_blocks( $broken )[0]['attrs'] );
		$this->assertSame( $broken . $cover( 'a' ), $save( $broken . $cover( 'a' ) ) );

		$this->assertSame( $broken . $cover( 'a' ), $save( $broken . $cover( '<lzb-probe>a' ) ) );
	}

	/**
	 * Only the values change, also in a post with blocks that are not closed.
	 */
	public function test_the_rest_of_the_content_is_kept_when_a_value_is_filtered() {
		$this->register_encoded_values_block();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'author' ) ) );

		$group   = '<!-- wp:group  {"tagName":"div", "align":"wide"}  -->';
		$content = static fn( $caption ) => $group . $group . $group . "\n<p>100% \\ 😀</p><!-- wp:lazyblock/test {\"cover\":\"" . str_replace( '%3A', ':', rawurlencode( wp_json_encode( array( 'caption' => $caption ) ) ) ) . '"} --><p>Inner</p><!-- /wp:lazyblock/test --><!-- /wp:group -->tail';
		$this->assertSame( $content( 'a' ), wp_unslash( lazyblocks()->blocks()->sanitize_encoded_content( wp_slash( $content( '<lzb-probe>a' ) ) ) ) );

		$post_id = wp_insert_post( wp_slash( array( 'post_title' => 'Unclosed', 'post_content' => $content( '<lzb-probe>a' ) ) ) );
		$this->assertStringNotContainsString( 'lzb-probe', rawurldecode( get_post( $post_id )->post_content ) );
		$this->assertStringContainsString( 'lazyblock/test', get_post( $post_id )->post_content );
	}

	/**
	 * Encoded values of a user allowed to post unfiltered HTML keep their bytes.
	 */
	public function test_encoded_values_are_kept_for_users_with_unfiltered_html() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Multisite withholds unfiltered_html from a single-site administrator.' );
		}

		$this->register_encoded_values_block();
		list( $sent, $stored ) = $this->save_encoded_values( 'administrator', '<iframe src="https://example.com/embed"></iframe><svg><path d="M0 0"/></svg>' );

		$this->assertSame( $sent, $stored );
	}

	/**
	 * An update that leaves the content alone, such as a status change in cron, keeps the encoded values a user with unfiltered HTML saved.
	 */
	public function test_encoded_values_are_kept_when_the_content_does_not_change() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Multisite withholds unfiltered_html from a single-site administrator.' );
		}

		$this->register_encoded_values_block();
		$this->save_encoded_values( 'administrator', 'C:\\a <iframe src="https://example.com/embed?a=1&b=2"></iframe>' );
		$post   = get_posts( array( 'post_status' => 'any' ) )[0];
		$author = $this->factory->user->create( array( 'role' => 'author' ) );

		foreach ( array( 0, $author ) as $user_id ) {
			wp_set_current_user( $user_id );
			wp_update_post(
				array(
					'ID'          => $post->ID,
					'post_title'  => "Changed by $user_id",
					'post_status' => 'pending',
				)
			);
			// WordPress itself writes `&` as an entity.
			$expected = str_replace( '\u0026b', '\u0026amp;b', $post->post_content );
			$this->assertSame( $expected, get_post( $post->ID )->post_content );
			// Another test defines `DOING_AUTOSAVE`, which turns automatic revisions off.
			$this->assertSame( $expected, get_post( _wp_put_post_revision( $post->ID ) )->post_content );
		}

		// The classic edit form sends the stored content with other line ends.
		$content = "<!-- wp:paragraph -->\n<p>Text</p>\n<!-- /wp:paragraph -->\n\n" . $post->post_content;
		wp_set_current_user( $post->post_author );
		wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => $content ) ) );
		wp_set_current_user( $author );
		wp_update_post( wp_slash( array( 'ID' => $post->ID, 'post_content' => str_replace( "\n", "\r\n", $content ) ) ) );
		$this->assertStringContainsString( 'iframe', get_post( $post->ID )->post_content );

		// New content follows the rules, and so does a copy in another post.
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $post->ID,
					'post_content' => $post->post_content . ' ',
				)
			)
		);
		$copy = wp_insert_post( (object) wp_slash( array( 'post_title' => 'Copy', 'post_content' => $post->post_content, 'post_parent' => $post->ID ) ) );
		foreach ( array( $post->ID, $copy ) as $id ) {
			$this->assertStringNotContainsString( 'iframe', get_post( $id )->post_content );
		}
	}

	/**
	 * WordPress before 7.2 makes a block from a comment with an unusual end only when the same content is saved again.
	 */
	public function test_a_block_that_appears_on_the_next_save_is_filtered() {
		$this->register_encoded_values_block();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'author' ) ) );
		$cover   = '"cover":"' . rawurlencode( wp_json_encode( array( 'caption' => '<lzb-probe>a' ) ) ) . '"';
		$comment = static fn( $attrs ) => "<!-- wp:lazyblock/test {{$attrs}} -\n--->";
		$post_id = wp_insert_post( wp_slash( array( 'post_title' => 'Comment', 'post_content' => $comment( $cover ) ) ) );
		wp_update_post( array( 'ID' => $post_id, 'post_status' => 'pending' ) );
		foreach ( parse_blocks( get_post( $post_id )->post_content ) as $block ) {
			$this->assertStringNotContainsString( 'lzb-probe', rawurldecode( $block['attrs']['cover'] ?? '' ) );
		}

		// PHP cannot read half of an emoji, and the editor can.
		$half    = '<!-- wp:lazyblock/test {' . $cover . ',"title":"\ud800"} /-->';
		$content = lazyblocks()->blocks()->sanitize_encoded_content( wp_slash( "$half<p>Text</p>" ) );
		$this->assertSame( '<!-- wp:lazyblock/test /--><p>Text</p>', wp_unslash( $content ) );
	}

	/**
	 * Tables without support for characters of four bytes refuse a value that has them outside JSON escapes.
	 */
	public function test_four_byte_characters_of_plain_json_are_saved_in_old_tables() {
		$this->register_encoded_values_block();
		wp_set_current_user( $this->factory->user->create( array( 'role' => 'author' ) ) );
		add_filter( 'pre_get_col_charset', static fn( $charset, $_table, $column ) => in_array( $column, array( 'post_content', 'meta_value' ), true ) ? 'utf8mb3' : $charset, 10, 3 );

		$block   = array(
			'blockName'    => 'lazyblock/test',
			'attrs'        => array( 'cover' => '{"caption":"\ud83d\ude00\ud842\udfb7 \u003Clzb-probe\u003Ea"}' ),
			'innerContent' => array(),
		);
		$post_id = wp_insert_post( wp_slash( array( 'post_title' => 'Emoji', 'post_content' => serialize_block( $block ) ) ) );
		$cover   = parse_blocks( get_post( $post_id )->post_content )[0]['attrs']['cover'];
		$this->assertSame( array( 'caption' => '😀𠮷 a' ), json_decode( $cover, true ) );

		update_post_meta( $post_id, 'meta_rows', wp_slash( '[{"text":"\ud83d\ude00\ud842\udfb7 \u003Clzb-probe\u003Ea"}]' ) );
		$this->assertSame( array( array( 'text' => '😀𠮷 a' ) ), json_decode( get_post_meta( $post_id, 'meta_rows', true ), true ) );
	}
}
