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

	public function test_addresses_of_administrators_are_kept() {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Multisite withholds unfiltered_html from a single-site administrator.' );
		}

		$this->assertSame( array( 'javascript:history.back()' ), array_values( array_unique( $this->save( 'administrator', 'javascript:history.back()' ) ) ) );
	}
}
