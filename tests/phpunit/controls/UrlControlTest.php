<?php
/**
 * Tests for the values of the URL control and other addresses.
 */
class UrlControlTest extends WP_UnitTestCase {
	const SLUG = 'lazyblock/url-test';

	public function set_up() {
		parent::set_up();

		lazyblocks()->add_block(
			array(
				'slug'     => self::SLUG,
				'controls' => array(
					'address' => array(
						'type' => 'url',
						'name' => 'address',
					),
					'stored'  => array(
						'type'         => 'url',
						'name'         => 'stored_address',
						'save_in_meta' => 'true',
					),
					'file'    => array(
						'type' => 'file',
						'name' => 'file',
					),
					'rows'    => array(
						'type' => 'repeater',
						'name' => 'rows',
					),
					'target'  => array(
						'type'     => 'url',
						'name'     => 'target',
						'child_of' => 'rows',
					),
					'link'    => array(
						'type'     => 'text',
						'name'     => 'link',
						'child_of' => 'rows',
					),
					'image'   => array(
						'type'     => 'image',
						'name'     => 'image',
						'child_of' => 'rows',
					),
					// The builder allows two controls with one name.
					'media_1' => array(
						'type' => 'image',
						'name' => 'media',
					),
					'media_2' => array(
						'type' => 'repeater',
						'name' => 'media',
					),
					'media_3' => array(
						'type'     => 'text',
						'name'     => 'url',
						'child_of' => 'media_2',
					),
				),
			)
		);
		lazyblocks()->blocks()->register_block_render();
	}

	public function tear_down() {
		unregister_meta_key( 'post', 'stored_address' );
		unregister_block_type( self::SLUG );
		lazyblocks()->blocks()->remove_block( self::SLUG );
		parent::tear_down();
	}

	/**
	 * Save one address in every place and return what is stored.
	 */
	private function save( $role, $address ) {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		$encode  = static fn( $value ) => rawurlencode( wp_json_encode( $value ) );
		$attrs   = array(
			'address' => $address,
			'file'    => $encode( array( 'url' => $address ) ),
			'rows'    => $encode( array( array( 'target' => $address ) ) ),
			'media'   => $encode( array( 'url' => $address ) ),
		);
		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_title'   => 'Addresses',
					'post_content' => serialize_block(
						array(
							'blockName'    => self::SLUG,
							'attrs'        => $attrs,
							'innerContent' => array(),
						)
					),
				)
			)
		);
		update_post_meta( $post_id, 'stored_address', wp_slash( $address ) );

		$stored = parse_blocks( get_post( $post_id )->post_content )[0]['attrs'];
		return array(
			'address' => $stored['address'],
			'meta'    => get_post_meta( $post_id, 'stored_address', true ),
			'file'    => json_decode( rawurldecode( $stored['file'] ) )->url,
			'rows'    => json_decode( rawurldecode( $stored['rows'] ) )[0]->target,
			'media'   => json_decode( rawurldecode( $stored['media'] ) )->url,
		);
	}

	/**
	 * @dataProvider script_addresses
	 */
	public function test_script_addresses_of_authors_are_removed( $address ) {
		$this->assertSame( array( '' ), array_values( array_unique( $this->save( 'author', $address ) ) ) );
	}

	public function script_addresses() {
		return array(
			'plain'                   => array( 'javascript:void(1)' ),
			'case and spaces'         => array( " JavaScript\t:void(1)" ),
			'line break in the name'  => array( "java\nscript:void(1)" ),
			'numeric entities'        => array( 'java&#x73;cript&#58void(1)' ),
			'control character'       => array( '&#1;javascript:void(1)' ),
			'named entities'          => array( 'java&Tab;script&colon;void(1)' ),
			'entity of an entity'     => array( 'javascript&amp;amp;#58;void(1)' ),
			'removed tag in the name' => array( 'java<lzb-probe>script:void(1)' ),
			'removed tag before it'   => array( '<lzb-probe>javascript:void(1)' ),
		);
	}

	/**
	 * @dataProvider other_addresses
	 */
	public function test_other_addresses_are_kept( $address ) {
		$this->assertSame( array( $address ), array_values( array_unique( $this->save( 'author', $address ) ) ) );
	}

	public function other_addresses() {
		return array(
			'page'            => array( 'https://example.com/a%20b/?q=1%2B2#top' ),
			'page with a %3D' => array( 'https://example.com/?a%3Db' ),
			'relative'        => array( '/javascript:guide/' ),
			'anchor'          => array( '#javascript:' ),
			'mail'            => array( 'mailto:a@example.com?subject=Hi' ),
			'messenger'       => array( 'whatsapp://send?text=Hi' ),
			'image data'      => array( 'data:image/gif;base64,R0lGODlhAQABAAAAACw=' ),
			'number'          => array( '2024' ),
		);
	}

	public function test_only_addresses_in_rows_are_checked() {
		$image = array( 'url' => 'javascript:void(1)' );
		$rows  = array(
			array(
				'link'  => 'JavaScript: The Good Parts',
				'image' => rawurlencode( wp_json_encode( $image ) ),
			),
			array( 'image' => $image ),
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );
		$post_id = self::factory()->post->create(
			array(
				'post_content' => wp_slash(
					serialize_block(
						array(
							'blockName'    => self::SLUG,
							'attrs'        => array( 'rows' => rawurlencode( wp_json_encode( $rows ) ) ),
							'innerContent' => array(),
						)
					)
				),
			)
		);
		$stored  = json_decode( rawurldecode( parse_blocks( get_post( $post_id )->post_content )[0]['attrs']['rows'] ), true );

		$this->assertSame( 'JavaScript: The Good Parts', $stored[0]['link'] );
		$this->assertSame( '', json_decode( rawurldecode( $stored[0]['image'] ), true )['url'] );
		$this->assertSame( '', $stored[1]['image']['url'] );
	}

	/**
	 * A row without a field gets its value from the block, so the value follows the rules of the field.
	 */
	public function test_values_around_a_row_follow_the_rules_of_its_fields() {
		$block  = static fn( $address ) => array(
			'blockName'    => self::SLUG,
			'attrs'        => array(
				'rows'   => rawurlencode( '[{}]' ),
				'target' => $address,
				'image'  => array( 'url' => $address ),
				'url'    => $address,
				'sizes'  => array( 'full' => array( 'url' => $address ) ),
				'other'  => $address,
			),
			'innerContent' => array(),
		);
		$stored = function ( $role, $address ) use ( $block ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$post_id = wp_insert_post( wp_slash( array( 'post_title' => 'Rows', 'post_content' => serialize_block( $block( $address ) ) ) ) );
			return parse_blocks( get_post( $post_id )->post_content )[0]['attrs'];
		};

		$expected          = $block( '' )['attrs'];
		$expected['other'] = 'javascript:void(1)';
		$this->assertSame( $expected, $stored( 'author', 'javascript:void(1)' ) );

		foreach ( array( 'https://example.com/?a=1', '/page/', '#top', 'mailto:a@example.com', 'tel:+123', 'Text' ) as $address ) {
			$this->assertSame( $block( $address )['attrs'], $stored( 'author', $address ) );
		}
		if ( ! is_multisite() ) {
			$this->assertSame( $block( 'javascript:void(1)' )['attrs'], $stored( 'administrator', 'javascript:void(1)' ) );
		}
	}

	/**
	 * Save a block and return its stored attributes and its output.
	 */
	private function save_and_render( $role, $controls, $template, $attrs ) {
		$slug = 'lazyblock/url-names-test';
		foreach ( $controls as $id => $control ) {
			$controls[ $id ] = array_combine( array( 'type', 'name', 'child_of' ), array_pad( $control, 3, '' ) );
		}
		lazyblocks()->add_block( array( 'slug' => $slug, 'controls' => $controls, 'code' => array( 'frontend_html' => $template ) ) );
		unregister_block_type( self::SLUG );
		lazyblocks()->blocks()->register_block_render();

		try {
			wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
			$content = serialize_block( array( 'blockName' => $slug, 'attrs' => $attrs, 'innerContent' => array() ) );
			$stored  = get_post( wp_insert_post( wp_slash( array( 'post_title' => 'Names', 'post_content' => $content ) ) ) )->post_content;
			return array( parse_blocks( $stored )[0]['attrs'], trim( wp_strip_all_tags( do_blocks( $stored ) ) ) );
		} finally {
			unregister_block_type( $slug );
			lazyblocks()->blocks()->remove_block( $slug );
		}
	}

	/**
	 * A text can have the name of an address that a row or an image does not have.
	 *
	 * @dataProvider texts_around_an_address
	 */
	public function test_text_around_an_address_is_not_its_value( $controls, $template, $values ) {
		$encode = static fn( $value ) => rawurlencode( wp_json_encode( $value ) );
		foreach ( array( 'JavaScript: The Good Parts' => '', '/page/' => '/page/' ) as $text => $address ) {
			$attrs = json_decode( str_replace( 'TEXT', $text, wp_json_encode( $values ) ), true );
			$attrs = array_map( static fn( $value ) => is_array( $value ) ? $encode( $value ) : $value, $attrs );
			foreach ( array( 'author', 'administrator' ) as $role ) {
				$this->assertSame( array( $attrs, "$text|$address|" ), $this->save_and_render( $role, $controls, $template, $attrs ) );
			}
		}
	}

	public function texts_around_an_address() {
		$text  = array( 'text', 'link' );
		$rows  = array( 'text' => $text, 'rows' => array( 'repeater', 'rows' ), 'link' => array( 'url', 'link', 'rows' ) );
		$image = array( 'text' => $text, 'photo' => array( 'image', 'photo' ) );
		$inner = array( 'rows' => array( 'repeater', 'rows' ), 'text' => array( 'text', 'link', 'rows' ), 'photo' => array( 'image', 'photo', 'rows' ) );
		return array(
			'row'                    => array( $rows, '{{link}}|{{#each rows}}{{link}}|{{/each}}', array( 'link' => 'TEXT', 'rows' => array( array( 'id' => 1 ) ) ) ),
			'row and an outer name'  => array( $rows, '{{#each rows}}{{../link}}|{{link}}|{{/each}}', array( 'link' => 'TEXT', 'rows' => array( array( 'id' => 1 ) ) ) ),
			'keyed row'              => array( $rows, '{{link}}|{{#rows}}{{link}}|{{/rows}}', array( 'link' => 'TEXT', 'rows' => array( 'a' => array( 'id' => 1 ) ) ) ),
			'image'                  => array( $image, '{{link}}|{{#with photo}}{{link}}|{{/with}}', array( 'link' => 'TEXT', 'photo' => array( 'url' => '/a.jpg' ) ) ),
			'image in a condition'   => array( $image, "{{#compare 1 '==' 1}}{{link}}|{{#with photo}}{{link}}|{{/with}}{{/compare}}", array( 'link' => 'TEXT', 'photo' => array( 'url' => '/a.jpg' ) ) ),
			'gallery'                => array( array( 'text' => $text, 'photos' => array( 'gallery', 'photos' ) ), '{{link}}|{{#each photos}}{{link}}|{{/each}}', array( 'link' => 'TEXT', 'photos' => array( array( 'url' => '/a.jpg' ) ) ) ),
			'image in a row'         => array( $inner, '{{#each rows}}{{link}}|{{#with photo}}{{link}}|{{/with}}{{/each}}', array( 'rows' => array( array( 'link' => 'TEXT', 'photo' => array( 'url' => '/a.jpg' ) ) ) ) ),
		);
	}

	/**
	 * A row or an image can have a value with the name of an address outside it.
	 */
	public function test_unknown_values_follow_the_rules_of_an_address_with_their_name() {
		$controls = array( 'link' => array( 'url', 'target' ), 'rows' => array( 'repeater', 'rows' ), 'text' => array( 'text', 'link', 'rows' ), 'photos' => array( 'gallery', 'photos' ) );
		$template = '{{#each rows}}{{target}}|{{link}}|{{/each}}{{#each photos}}{{target}}|{{title}}{{/each}}';
		$render   = fn( $role, $address ) => $this->save_and_render(
			$role,
			$controls,
			$template,
			array(
				'target' => '/page/',
				'rows'   => array( array( 'target' => $address, 'link' => 'JavaScript: The Good Parts' ) ),
				'photos' => array( array( 'target' => $address, 'title' => 'JavaScript: The Good Parts' ) ),
			)
		)[1];
		$expected = '%1$s|JavaScript: The Good Parts|%1$s|JavaScript: The Good Parts';

		$this->assertSame( sprintf( $expected, '' ), $render( 'author', 'javascript:void(1)' ) );
		$this->assertSame( sprintf( $expected, '#top' ), $render( 'author', '#top' ) );
		if ( ! is_multisite() ) {
			$this->assertSame( sprintf( $expected, 'javascript:void(1)' ), $render( 'administrator', 'javascript:void(1)' ) );
		}
	}

	/**
	 * A text in one of two repeaters with the same name is still a text.
	 */
	public function test_text_in_repeaters_with_one_name() {
		$controls = array(
			'first'  => array( 'repeater', 'rows' ),
			'text'   => array( 'text', 'link', 'first' ),
			'second' => array( 'repeater', 'rows' ),
			'photo'  => array( 'image', 'photo', 'second' ),
		);
		$attrs    = array( 'rows' => rawurlencode( '[{"link":"JavaScript: The Good Parts"}]' ) );
		$this->assertSame( array( $attrs, 'JavaScript: The Good Parts' ), $this->save_and_render( 'author', $controls, '{{#each rows}}{{link}}{{/each}}', $attrs ) );
	}

	/**
	 * An address can be deep in a value, under any key.
	 *
	 * @dataProvider nested_addresses
	 */
	public function test_nested_addresses_are_filtered( $controls, $attrs ) {
		$encode = static fn( $value ) => is_array( $value ) ? rawurlencode( wp_json_encode( $value ) ) : $value;
		$stored = $this->save_and_render( 'author', $controls, '', array_map( $encode, $attrs ) )[0];
		$this->assertStringNotContainsString( 'javascript:', rawurldecode( wp_json_encode( $stored ) ) );
	}

	public function nested_addresses() {
		$address = array( 'url' => 'javascript:void(1)' );
		return array(
			'size named as an address'  => array( array( 'photo' => array( 'image', 'photo' ) ), array( 'photo' => array( 'sizes' => array( 'link' => $address ) ) ) ),
			'object as an address'      => array( array( 'photos' => array( 'gallery', 'photos' ) ), array( 'photos' => array( array( 'url' => $address ) ) ) ),
			'object as an url control'  => array( array( 'rows' => array( 'repeater', 'rows' ), 'link' => array( 'url', 'link', 'rows' ) ), array( 'rows' => array( array( 'link' => array( 'a' => array( 'url' => $address ) ) ) ) ) ),
			'list of addresses'        => array( array( 'rows' => array( 'repeater', 'rows' ), 'target' => array( 'url', 'target', 'rows' ), 'photo' => array( 'image', 'photo', 'rows' ) ), array( 'rows' => array( array( 'target' => array( $address['url'] ), 'photo' => array( 'url' => array( $address['url'] ) ) ) ) ) ),
			'controls with one name'    => array(
				array( 'a' => array( 'repeater', 'url' ), 'b' => array( 'repeater', 'url', 'a' ), 'c' => array( 'gallery', 'url', 'b' ) ),
				array( 'url' => array( 'url' => array( 'url' => array( 'url' => array( $address ) ) ) ) ),
			),
		);
	}

	/**
	 * Lists and texts inside an image are looked for outside it, and texts of the image inside a row.
	 */
	public function test_values_of_an_image_and_a_list_with_their_names() {
		$controls = array(
			'photo' => array( 'image', 'title' ),
			'sizes' => array( 'repeater', 'sizes' ),
			'text'  => array( 'text', 'url', 'sizes' ),
			'links' => array( 'repeater', 'links' ),
			'title' => array( 'url', 'title', 'links' ),
		);
		$template = '{{title.title}}|{{#with title}}{{#each sizes}}{{url}}|{{/each}}{{#each ../links}}{{title}}|{{/each}}{{/with}}';
		foreach ( array( 'JavaScript: The Good Parts' => '', '/page/' => '/page/' ) as $text => $address ) {
			$attrs = array(
				'title' => rawurlencode( wp_json_encode( array( 'title' => $text ) ) ),
				'sizes' => rawurlencode( wp_json_encode( array( array( 'url' => $text ) ) ) ),
				'links' => rawurlencode( '[{"id":1}]' ),
			);
			$this->assertSame( array( $attrs, "$text|$address|$address|" ), $this->save_and_render( 'author', $controls, $template, $attrs ) );
		}
	}

	/**
	 * A gallery is a gallery also when a repeater with its name has a text of the same name.
	 */
	public function test_addresses_of_a_gallery_with_the_name_of_a_repeater() {
		$controls = array( 'photos' => array( 'gallery', 'media' ), 'rows' => array( 'repeater', 'media' ), 'text' => array( 'text', 'url', 'rows' ) );
		foreach ( array( 'javascript:void(1)' => '', '/a.jpg' => '/a.jpg' ) as $address => $expected ) {
			$attrs = array( 'media' => rawurlencode( wp_json_encode( array( array( 'url' => $address ) ) ) ) );
			foreach ( array( $controls, array_reverse( $controls ) ) as $order ) {
				$this->assertSame( "$expected|", $this->save_and_render( 'author', $order, '{{#each media}}{{url}}|{{/each}}', $attrs )[1] );
			}
		}
	}

	/**
	 * Texts of a value are not addresses, also when a control has their name.
	 */
	public function test_text_named_as_a_control_is_kept() {
		$controls = array( 'link' => array( 'link', 'title' ), 'photo' => array( 'image', 'photo' ), 'rows' => array( 'repeater', 'photo' ), 'url' => array( 'url', 'caption' ) );
		$attrs    = array(
			'title' => array( 'url' => '/page/', 'title' => 'JavaScript: The Good Parts' ),
			'photo' => rawurlencode( '{"caption":"JavaScript: The Good Parts"}' ),
		);
		$this->assertSame( $attrs, $this->save_and_render( 'author', $controls, '', $attrs )[0] );
	}

	/**
	 * An address of the block or of a row stays available deeper. Another repeater can have a text of its name.
	 */
	public function test_address_around_a_value_is_available_in_it() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Multisite withholds unfiltered_html from a single-site administrator.' );
		}
		$controls = array(
			'link'  => array( 'url', 'link' ),
			'rows'  => array( 'repeater', 'rows' ),
			'inner' => array( 'url', 'target', 'rows' ),
			'photo' => array( 'image', 'photo', 'rows' ),
			'notes' => array( 'repeater', 'notes' ),
			'note'  => array( 'text', 'target', 'notes' ),
		);
		$attrs    = array( 'link' => 'javascript:void(1)', 'rows' => rawurlencode( '[{"target":"javascript:void(2)","photo":{"url":"/a.jpg"}}]' ) );
		$template = '{{#each rows}}{{link}}|{{#with photo}}{{target}}{{/with}}{{/each}}';
		$this->assertSame( array( $attrs, 'javascript:void(1)|javascript:void(2)' ), $this->save_and_render( 'administrator', $controls, $template, $attrs ) );
	}

	/**
	 * A row can get a whole list from the block, where another control has the name of this list.
	 */
	public function test_list_with_the_name_of_another_control() {
		$controls = array(
			'notes'  => array( 'repeater', 'photos' ),
			'text'   => array( 'text', 'url', 'notes' ),
			'rows'   => array( 'repeater', 'rows' ),
			'photos' => array( 'gallery', 'photos', 'rows' ),
		);
		$template = '{{#each photos}}{{url}}|{{/each}}{{#each rows}}{{#each photos}}{{url}}|{{/each}}{{photos.0.url}}|{{/each}}';
		foreach ( array( 'JavaScript: The Good Parts' => '', '/page/' => '/page/' ) as $text => $address ) {
			$attrs = array( 'photos' => rawurlencode( wp_json_encode( array( array( 'url' => $text ) ) ) ), 'rows' => rawurlencode( '[{"id":1}]' ) );
			$this->assertSame( array( $attrs, "$text|$address|$address|" ), $this->save_and_render( 'author', $controls, $template, $attrs ) );
		}
	}

	/**
	 * A helper and a partial render a row in a context of their own.
	 */
	public function test_text_around_an_address_in_helpers_and_partials() {
		$engine   = lazyblocks()->handlebars()->object;
		$partials = $engine->getPartialsLoader();
		$engine->registerHelper( 'lzb_test_first', static fn( $rows, $options ) => $options['fn']( $rows[0] ) );
		$engine->setPartialsLoader( new Handlebars\Loader\StringLoader() );
		$engine->registerPartial( 'lzb_test_card', '{{link}}|{{#with photo}}{{link}}|{{/with}}' );
		$controls = $this->texts_around_an_address()['image in a row'][0];

		try {
			foreach ( array( 'JavaScript: The Good Parts' => '', '/page/' => '/page/' ) as $text => $address ) {
				$attrs    = array( 'rows' => rawurlencode( wp_json_encode( array( array( 'link' => $text, 'photo' => array( 'url' => '/a.jpg' ) ) ) ) ) );
				$template = '{{#lzb_test_first rows}}{{link}}|{{#with photo}}{{link}}|{{/with}}{{/lzb_test_first}}{{#each rows}}{{> lzb_test_card this}}{{/each}}';
				$this->assertSame( str_repeat( "$text|$address|", 2 ), $this->save_and_render( 'author', $controls, $template, $attrs )[1] );
			}
		} finally {
			$engine->removeHelper( 'lzb_test_first' );
			$engine->unRegisterPartial( 'lzb_test_card' );
			$engine->setPartialsLoader( $partials );
		}
	}

	public function test_addresses_of_administrators_are_kept() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Multisite withholds unfiltered_html from a single-site administrator.' );
		}

		$this->assertSame( array( 'javascript:history.back()' ), array_values( array_unique( $this->save( 'administrator', 'javascript:history.back()' ) ) ) );
	}
}
