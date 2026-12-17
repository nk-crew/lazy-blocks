<?php
/**
 * Values saved before the Multiple setting of a control was changed.
 */
class MultipleSettingChangeTest extends WP_UnitTestCase {
	const CHOICES = array(
		array(
			'label' => 'One',
			'value' => 'one',
		),
		array(
			'label' => 'Two, also',
			'value' => 'two,also',
		),
	);

	public function tear_down() {
		$registry = WP_Block_Type_Registry::get_instance();
		if ( $registry->is_registered( 'lazyblock/multiple-change' ) ) {
			$registry->unregister( 'lazyblock/multiple-change' );
		}
		lazyblocks()->blocks()->remove_block( 'lazyblock/multiple-change' );
		unregister_meta_key( 'post', 'multiple_change' );
		unregister_meta_key( 'post', 'multiple_change_note' );

		parent::tear_down();
	}

	/**
	 * Get the value the template receives for a saved block.
	 *
	 * @param array $control Control settings.
	 * @param mixed $saved   Value in the block markup.
	 * @return mixed
	 */
	private function template_value( $control, $saved ) {
		$received = null;
		lazyblocks()->add_block(
			array(
				'slug'     => 'lazyblock/multiple-change',
				'controls' => array(
					'control_field' => $control + array(
						'name'      => 'field',
						'default'   => '',
						'placement' => 'inspector',
						'choices'   => self::CHOICES,
					),
				),
				'code'     => array(
					'frontend_callback' => function ( $attributes ) use ( &$received ) {
						$received = $attributes['field'];
						echo 'output';
					},
				),
			)
		);
		lazyblocks()->blocks()->register_block_render();
		do_blocks( '<!-- wp:lazyblock/multiple-change ' . wp_json_encode( array( 'field' => $saved ) ) . ' /-->' );

		return $received;
	}

	/**
	 * @dataProvider saved_values
	 */
	public function test_template_gets_the_shape_of_the_current_setting( $control, $saved, $expected ) {
		$this->assertSame( $expected, $this->template_value( $control, $saved ) );
	}

	public function saved_values() {
		$select_list = array(
			'type'     => 'select',
			'multiple' => 'true',
		);
		$select      = array( 'type' => 'select' );
		$boxes       = array(
			'type'     => 'checkbox',
			'multiple' => 'true',
		);

		return array(
			'select: one value becomes a list'            => array( $select_list, 'one', array( 'one' ) ),
			'select: a value with a comma stays whole'    => array( $select_list, 'two,also', array( 'two,also' ) ),
			'select: a removed value stays whole'          => array( $select_list, 'red,white', array( 'red,white' ) ),
			'select: labels'                              => array( $select_list + array( 'output_format' => 'label' ), 'one', array( 'One' ) ),
			'select: both'                                => array( $select_list + array( 'output_format' => 'array' ), 'one', array( self::CHOICES[0] ) ),
			'checkbox: the label of a number'             => array(
				array(
					'output_format' => 'label',
					'choices'       => array(
						array(
							'label' => 'Small',
							'value' => 1,
						),
					),
				) + $boxes,
				array( '1' ),
				array( 'Small' ),
			),
			'select: a list stays a list'                 => array( $select_list, array( 'one', 'two,also' ), array( 'one', 'two,also' ) ),
			'select: a list becomes its first value'      => array( $select, array( 'two,also', 'one' ), 'two,also' ),
			'select: the first label'                     => array( $select + array( 'output_format' => 'label' ), array( 'one' ), 'One' ),
			'select: an empty list becomes an empty text' => array( $select, array(), '' ),
			'select: one value stays one value'           => array( $select, 'one', 'one' ),
			'checkbox: a checked box becomes the default' => array( $boxes + array( 'default' => 'one' ), true, array( 'one' ) ),
			'checkbox: a checked box without a default'   => array( $boxes, true, array() ),
			'checkbox: a list stays a list'               => array( $boxes, array( 'one' ), array( 'one' ) ),
			'checkbox: a list becomes the default state'  => array(
				array(
					'type'    => 'checkbox',
					'checked' => 'true',
				),
				array( 'one' ),
				true,
			),
		);
	}

	public function test_repeater_rows_get_the_shape_of_the_current_setting() {
		$received = null;
		lazyblocks()->add_block(
			array(
				'slug'     => 'lazyblock/multiple-change',
				'controls' => array(
					'control_rows'  => array(
						'type'      => 'repeater',
						'name'      => 'rows',
						'placement' => 'inspector',
					),
					'control_list'  => array(
						'type'     => 'select',
						'name'     => 'list',
						'child_of' => 'control_rows',
						'multiple' => 'true',
						'choices'  => self::CHOICES,
					),
					'control_boxes' => array(
						'type'     => 'checkbox',
						'name'     => 'boxes',
						'child_of' => 'control_rows',
						'multiple' => 'true',
						'choices'  => self::CHOICES,
					),
				),
				'code'     => array(
					'frontend_callback' => function ( $attributes ) use ( &$received ) {
						$received = $attributes['rows'];
						echo 'output';
					},
				),
			)
		);
		lazyblocks()->blocks()->register_block_render();
		// A new row saves the default of a control as comma-separated text.
		$rows = array(
			array(
				'list'  => 'one',
				'boxes' => 'two,three',
			),
		);
		do_blocks( '<!-- wp:lazyblock/multiple-change ' . wp_json_encode( array( 'rows' => rawurlencode( wp_json_encode( $rows ) ) ) ) . ' /-->' );

		$this->assertSame(
			array(
				array(
					'list'  => array( 'one' ),
					'boxes' => array( 'two', 'three' ),
				),
			),
			$received
		);
	}

	/**
	 * @dataProvider saved_meta
	 */
	public function test_post_meta_gets_the_shape_of_the_current_setting( $control, $saved, $expected ) {
		$post_id = $this->create_post_with_meta( $control, $saved );
		$route   = '/wp/v2/posts/' . $post_id;
		$meta    = rest_do_request( $route )->get_data()['meta'];
		$this->assertSame( $expected, $meta['multiple_change'] );

		// The editor sends back the fields the author did not touch.
		$request = new WP_REST_Request( 'POST', $route );
		$request->set_body_params( array( 'meta' => array( 'multiple_change_note' => 'New note' ) + $meta ) );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'New note', get_post_meta( $post_id, 'multiple_change_note', true ) );
		$this->assertSame( $saved, get_post_meta( $post_id, 'multiple_change', true ) );
	}

	public function saved_meta() {
		return array(
			'select: one value becomes a list'           => array( array( 'type' => 'select', 'multiple' => 'true' ), 'two,also', array( 'two,also' ) ),
			'select: a list becomes its first value'     => array( array( 'type' => 'select' ), array( 'two,also', 'one' ), 'two,also' ),
			'checkbox: a checked box becomes no options' => array( array( 'type' => 'checkbox', 'multiple' => 'true' ), '1', array() ),
			'checkbox: a list becomes the default state' => array( array( 'type' => 'checkbox', 'checked' => 'true' ), array( 'one' ), true ),
		);
	}

	public function test_post_meta_is_saved_in_the_shape_of_the_current_setting() {
		$post_id = $this->create_post_with_meta( array( 'type' => 'select' ), array( 'one', 'two,also' ) );
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_body_params( array( 'meta' => array( 'multiple_change' => 'two,also' ) ) );

		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		$this->assertSame( 'two,also', get_post_meta( $post_id, 'multiple_change', true ) );
	}

	public function test_post_meta_of_the_other_type_can_be_removed() {
		$post_id = $this->create_post_with_meta( array( 'type' => 'select' ), array( 'one', 'two,also' ) );
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_body_params( array( 'meta' => array( 'multiple_change' => null ) ) );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '', $response->get_data()['meta']['multiple_change'] );
		$this->assertFalse( metadata_exists( 'post', $post_id, 'multiple_change' ) );

		// A later save of the same post in one batch keeps its value.
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $post_id );
		$request->set_body_params( array( 'meta' => array( 'multiple_change' => 'one' ) ) );
		rest_do_request( $request );
		$this->assertSame( 'one', get_post_meta( $post_id, 'multiple_change', true ) );
	}

	/**
	 * Create a post with a value saved before the setting was changed.
	 *
	 * @param array $control Control settings.
	 * @param mixed $saved   Value in the post meta.
	 * @return int
	 */
	private function create_post_with_meta( $control, $saved ) {
		global $wp_rest_server;
		$wp_rest_server = null;

		lazyblocks()->add_block(
			array(
				'slug'     => 'lazyblock/multiple-change',
				'controls' => array(
					'control_field' => $control + array(
						'name'              => 'field',
						'default'           => '',
						'choices'           => self::CHOICES,
						'save_in_meta'      => 'true',
						'save_in_meta_name' => 'multiple_change',
					),
					'control_note'  => array(
						'type'              => 'text',
						'name'              => 'note',
						'save_in_meta'      => 'true',
						'save_in_meta_name' => 'multiple_change_note',
					),
				),
			)
		);
		lazyblocks()->blocks()->register_block_render();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, 'multiple_change', $saved );

		return $post_id;
	}
}
