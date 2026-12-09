<?php
/**
 * Access to Password controls stored as post meta.
 */
class PasswordMetaRestTest extends WP_UnitTestCase {
	private const SLUG = 'lazyblock/password-meta-rest-test';
	private const KEY = 'lzb_test_password_meta';
	private const PUBLIC_KEY = 'lzb_test_public_meta';
	private const REPEATER_KEY = 'lzb_test_repeater_meta';
	private const POST_TYPE = 'lzb_test_document';

	public function set_up() {
		parent::set_up();

		register_post_type(
			self::POST_TYPE,
			array(
				'public'       => true,
				'show_in_rest' => true,
				'supports'     => array( 'title', 'custom-fields' ),
			)
		);
		lazyblocks()->add_block(
			array(
				'slug'     => self::SLUG,
				'controls' => array(
					array(
						'name'              => 'password',
						'type'              => 'password',
						'save_in_meta'      => 'true',
						'save_in_meta_name' => self::KEY,
					),
					array(
						'name'              => 'shared',
						'type'              => 'text',
						'save_in_meta'      => 'true',
						'save_in_meta_name' => self::KEY,
						'default'           => 'default-fixture',
					),
					array(
						'name'              => 'public',
						'type'              => 'text',
						'save_in_meta'      => 'true',
						'save_in_meta_name' => self::PUBLIC_KEY,
					),
					'rows' => array(
						'name'              => 'rows',
						'type'              => 'repeater',
						'save_in_meta'      => 'true',
						'save_in_meta_name' => self::REPEATER_KEY,
					),
					'inner-rows' => array(
						'name'     => 'items',
						'type'     => 'repeater',
						'child_of' => 'rows',
					),
					'row-password' => array(
						'name'     => 'public',
						'type'     => 'password',
						'child_of' => 'inner-rows',
					),
				),
			)
		);
		lazyblocks()->blocks()->register_block_render();
	}

	public function tear_down() {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_set_current_user( 0 );
		unregister_meta_key( 'post', self::KEY );
		unregister_meta_key( 'post', self::PUBLIC_KEY );
		unregister_meta_key( 'post', self::REPEATER_KEY );
		unregister_block_type( self::SLUG );
		lazyblocks()->blocks()->remove_block( self::SLUG );
		unregister_post_type( self::POST_TYPE );
		parent::tear_down();
	}

	public function test_shared_password_key_uses_edit_context_and_no_public_schema_default() {
		$schema = ( new WP_REST_Post_Meta_Fields( 'post' ) )->get_field_schema();
		$this->assertSame( array( 'edit' ), $schema['properties'][ self::KEY ]['context'] ?? array() );
		$this->assertSame( '', $schema['properties'][ self::KEY ]['default'] );
	}

	public function test_nested_password_protects_the_outer_repeater_and_leaves_a_same_named_text_key_public() {
		$schema = ( new WP_REST_Post_Meta_Fields( 'post' ) )->get_field_schema();
		$this->assertSame( array( 'edit' ), $schema['properties'][ self::REPEATER_KEY ]['context'] ?? array() );
		$this->assertArrayNotHasKey( 'context', $schema['properties'][ self::PUBLIC_KEY ] );
	}

	public function test_malformed_repeater_parent_does_not_break_meta_registration() {
		$slug = 'lazyblock/malformed-repeater-meta-test';
		lazyblocks()->add_block(
			array(
				'slug'     => $slug,
				'controls' => array(
					'broken-repeater' => array(
						'name'     => 'broken-rows',
						'type'     => 'repeater',
						'child_of' => array( 'missing' ),
					),
					'row-password' => array(
						'name'     => 'password',
						'type'     => 'password',
						'child_of' => 'broken-repeater',
					),
				),
			)
		);
		unregister_block_type( self::SLUG );
		try {
			lazyblocks()->blocks()->register_block_render();
			$schema = ( new WP_REST_Post_Meta_Fields( 'post' ) )->get_field_schema();
			$this->assertArrayHasKey( self::PUBLIC_KEY, $schema['properties'] );
			$this->assertArrayNotHasKey( 'context', $schema['properties'][ self::PUBLIC_KEY ] );
		} finally {
			unregister_block_type( $slug );
			lazyblocks()->blocks()->remove_block( $slug );
		}
	}

	public function test_invalid_later_registration_keeps_the_valid_password_key() {
		$invalid_default = static function ( $attribute, $control ) {
			if ( 'shared' === $control['name'] && self::KEY === ( $attribute['meta'] ?? '' ) ) {
				$attribute['default'] = array( 'invalid-fixture' );
			}
			return $attribute;
		};
		add_filter( 'lzb/prepare_block_attribute', $invalid_default, 10, 2 );
		unregister_meta_key( 'post', self::KEY );
		unregister_block_type( self::SLUG );
		$this->setExpectedIncorrectUsage( 'register_meta' );
		try {
			lazyblocks()->blocks()->register_block_render();
			$schema = ( new WP_REST_Post_Meta_Fields( 'post' ) )->get_field_schema();
			$this->assertSame( array( 'edit' ), $schema['properties'][ self::KEY ]['context'] ?? array() );
		} finally {
			remove_filter( 'lzb/prepare_block_attribute', $invalid_default, 10 );
		}
	}

	public function test_public_rest_meta_can_be_an_object() {
		add_filter(
			'rest_prepare_post',
			static function ( $response ) {
				$data         = $response->get_data();
				$data['meta'] = (object) $data['meta'];
				$data['meta']->{self::KEY} = 'synthetic-only';
				$response->set_data( $data );
				return $response;
			},
			9
		);
		wp_set_current_user( 0 );
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, self::PUBLIC_KEY, 'public-fixture' );
		$response = rest_do_request( rest_get_route_for_post( $post_id ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertInstanceOf( stdClass::class, $response->get_data()['meta'] );
		$this->assertSame( 'public-fixture', $response->get_data()['meta']->{self::PUBLIC_KEY} );
		$this->assertFalse( property_exists( $response->get_data()['meta'], self::KEY ) );
	}

	public function test_signed_out_responses_only_include_public_meta() {
		wp_set_current_user( 0 );

		foreach ( array( 'post', 'page', self::POST_TYPE ) as $post_type ) {
			$post_id = self::factory()->post->create( array( 'post_type' => $post_type ) );
			update_post_meta( $post_id, self::KEY, 'stored-fixture' );
			update_post_meta( $post_id, self::REPEATER_KEY, rawurlencode( '[{"items":[{"public":"row-fixture"}]}]' ) );
			update_post_meta( $post_id, self::PUBLIC_KEY, 'public-fixture' );

			$response = rest_do_request( rest_get_route_for_post( $post_id ) );
			$this->assertSame( 200, $response->get_status(), $post_type );
			$meta = $response->get_data()['meta'];
			$this->assertArrayNotHasKey( self::KEY, $meta, $post_type );
			$this->assertArrayNotHasKey( self::REPEATER_KEY, $meta, $post_type );
			$this->assertSame( 'public-fixture', $meta[ self::PUBLIC_KEY ], $post_type );
		}
	}

	public function test_edit_context_keeps_default_and_can_save_a_password() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$post_id = self::factory()->post->create();
		$route   = rest_get_route_for_post( $post_id );
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_query_params( array( 'context' => 'edit' ) );

		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'default-fixture', $response->get_data()['meta'][ self::KEY ] );

		$save = new WP_REST_Request( 'POST', $route );
		$row_value = rawurlencode( '[{"items":[{"public":"row-fixture"}]}]' );
		$save->set_body_params( array( 'meta' => array( self::KEY => 'new-fixture', self::REPEATER_KEY => $row_value ) ) );
		$response = rest_do_request( $save );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'new-fixture', $response->get_data()['meta'][ self::KEY ] );
		$this->assertSame( 'new-fixture', get_post_meta( $post_id, self::KEY, true ) );
		$this->assertSame( $row_value, $response->get_data()['meta'][ self::REPEATER_KEY ] );
		$this->assertSame( $row_value, get_post_meta( $post_id, self::REPEATER_KEY, true ) );
	}

	public function test_edit_collection_only_returns_passwords_on_editable_posts() {
		$author   = self::factory()->user->create( array( 'role' => 'author' ) );
		$own_post = self::factory()->post->create( array( 'post_author' => $author ) );
		$other    = self::factory()->post->create();
		update_post_meta( $own_post, self::KEY, 'own-fixture' );
		update_post_meta( $other, self::KEY, 'other-fixture' );
		wp_set_current_user( $author );

		$request = new WP_REST_Request( 'GET', '/wp/v2/posts' );
		$request->set_query_params( array( 'context' => 'edit', 'include' => array( $own_post, $other ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );

		$posts = array_column( $response->get_data(), 'meta', 'id' );
		$this->assertSame( 'own-fixture', $posts[ $own_post ][ self::KEY ] );
		$this->assertArrayNotHasKey( self::KEY, $posts[ $other ] ?? array() );
	}
}
