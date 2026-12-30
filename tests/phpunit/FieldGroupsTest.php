<?php
/**
 * Field group definitions and post saves through WordPress REST.
 */

class FieldGroupsTest extends WP_UnitTestCase {
	private $groups;

	public function set_up() {
		parent::set_up();
		lazyblocks()->blocks()->register_post_type();
		lazyblocks()->blocks()->sync_role_caps();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->groups = new LazyBlocks_Field_Groups();
		$this->groups->register_post_type();
	}

	public function tear_down() {
		foreach ( array( 'lzb_isbn', 'lzb_featured', 'lzb_pages', 'lzb_protected', 'lzb_other' ) as $key ) {
			unregister_post_meta( 'post', $key );
		}
		remove_filter( 'rest_pre_insert_post', array( $this->groups, 'validate_publication' ) );
		parent::tear_down();
	}

	private function definition( $id = 'book-details' ) {
		return array(
			'id'         => $id,
			'version'    => 1,
			'title'      => 'Book details',
			'post_types' => array( 'post' ),
			'controls'   => array(
				array(
					'id'       => 'isbn',
					'name'     => 'lzb_isbn',
					'type'     => 'text',
					'label'    => 'ISBN',
					'required' => 'true',
					'location' => 'document',
				),
				array(
					'id'       => 'featured',
					'name'     => 'lzb_featured',
					'type'     => 'toggle',
					'location' => 'summary',
				),
				array(
					'id'       => 'pages',
					'name'     => 'lzb_pages',
					'type'     => 'number',
					'required' => 'true',
					'location' => 'pre_publish',
				),
			),
		);
	}

	private function save_post( $id, $data ) {
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id );
		$request->set_body_params( $data );
		return rest_do_request( $request );
	}

	public function test_conflicting_group_names_the_existing_field_group() {
		$other           = $this->definition();
		$other['active'] = true;
		$this->assertSame( 'book-details', $this->groups->add( $other ) );
		$group = $this->groups->normalize( $this->definition( 'conflicting-group' ) );
		$error = $this->groups->check( $group );
		$this->assertWPError( $error );
		$this->assertSame(
			'The meta key “lzb_isbn” is already used by the “Book details” field group. Choose a different key.',
			$error->get_error_message()
		);
	}

	public function test_existing_values_explain_how_to_reuse_the_key() {
		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, 'lzb_isbn', 'Fixture value' );
		$error = $this->groups->check( $this->groups->normalize( $this->definition() ) );
		$this->assertWPError( $error );
		$this->assertSame(
			'The key “lzb_isbn” already contains post values. Choose a different key or register a compatible REST schema in code before connecting it.',
			$error->get_error_message()
		);
	}

	public function test_definition_filter_can_explain_a_rejected_save() {
		$request = new WP_REST_Request( 'POST' );
		$request->set_param( 'meta', array( LazyBlocks_Field_Groups::META_KEY => wp_json_encode( $this->definition() ) ) );
		$error                = new WP_Error( 'lzb_fixture_rejected', 'Fixture field could not be saved.', array( 'status' => 400 ) );
		$reject               = static fn() => $error;
		$normalize_definition = static fn( array $definition ) => $definition;
		add_filter( 'lzb/field_groups/validate_definition_write', $reject );
		add_filter( 'lzb/field_groups/definition_before_write', $normalize_definition, 20 );
		try {
			$this->assertSame(
				$error,
				$this->groups->prepare_definition( (object) array( 'post_status' => 'draft' ), $request )
			);
		} finally {
			remove_filter( 'lzb/field_groups/validate_definition_write', $reject );
			remove_filter( 'lzb/field_groups/definition_before_write', $normalize_definition, 20 );
		}
	}

	public function test_rest_schema_titles_fields_by_label_and_tells_equal_labels_apart() {
		if ( ! is_wp_version_compatible( '6.7' ) ) {
			$this->markTestSkipped( 'WordPress has labels of post meta since 6.7.' );
		}

		$group                         = $this->definition();
		$group['active']               = true;
		$group['controls'][0]['label'] = '<b>Size</b> &amp; fit';
		$group['controls'][1]['label'] = '<br>';
		$group['controls'][2]['label'] = 'Size & fit';
		$group['controls'][]           = array(
			'id'       => 'weight',
			'name'     => 'lzb_protected',
			'type'     => 'text',
			'label'    => 'Weight',
			'location' => 'document',
		);
		register_post_meta(
			'post',
			'lzb_other',
			array(
				'type'         => 'string',
				'single'       => true,
				'show_in_rest' => true,
				'label'        => 'Weight',
			)
		);
		$this->groups->add( $group );
		$this->groups->register_values();

		$meta = ( new WP_REST_Posts_Controller( 'post' ) )->get_item_schema()['properties']['meta']['properties'];
		$this->assertSame( 'Size & fit', $meta['lzb_isbn']['title'] );
		$this->assertSame( 'lzb_featured', $meta['lzb_featured']['title'] );
		$this->assertSame( 'Size & fit (lzb_pages)', $meta['lzb_pages']['title'] );
		$this->assertSame( 'Weight (lzb_protected)', $meta['lzb_protected']['title'] );
	}

	public function test_values_of_a_password_protected_post_need_its_password() {
		$group           = $this->definition();
		$group['active'] = true;
		$this->groups->add( $group );
		$this->groups->register_values();
		$post_id = self::factory()->post->create( array( 'post_password' => 'open-fixture' ) );
		update_post_meta( $post_id, 'lzb_isbn', 'isbn-fixture' );
		$read = static function ( $params ) use ( $post_id ) {
			$request = new WP_REST_Request( 'GET', "/wp/v2/posts/$post_id" );
			$request->set_query_params( $params );
			return rest_do_request( $request )->get_data()['meta'];
		};

		$this->assertSame( 'isbn-fixture', $read( array() )['lzb_isbn'] );
		wp_set_current_user( 0 );
		$this->assertArrayNotHasKey( 'lzb_isbn', $read( array() ) );
		$this->assertSame( 'isbn-fixture', $read( array( 'password' => 'open-fixture' ) )['lzb_isbn'] );

		wp_update_post(
			array(
				'ID'            => $post_id,
				'post_password' => '',
			)
		);
		$this->assertSame( 'isbn-fixture', $read( array() )['lzb_isbn'] );
	}

	public function test_hidden_types_still_register_existing_field_group_values() {
		$hide_text = static function ( $types ) {
			$types['text']['restrictions']['hidden_from_select'] = true;
			$types['text']['restrictions']['read_only_settings'] = true;
			return $types;
		};
		$group = $this->definition();
		$this->assertSame( 'book-details', $this->groups->add( $group ) );
		add_filter( 'lzb/controls/all', $hide_text );
		try {
			$this->groups->register_values();
			$name = $group['controls'][0]['name'];
			$this->assertArrayHasKey( $name, get_registered_meta_keys( 'post', 'post' ) );
		} finally {
			remove_filter( 'lzb/controls/all', $hide_text );
		}
	}

	/**
	 * @dataProvider field_rule_comparisons
	 */
	public function test_field_group_comparison_keeps_its_operator( $input, $operator ) {
		$group = $this->definition();
		$group['controls'][0]['conditional_logic'] = array(
			array(
				array(
					'control'  => 'pages',
					'operator' => $input,
					'value'    => '7',
				),
			),
		);

		$normalized = $this->groups->normalize( $group );
		$this->assertSame(
			array( 'control' => 'pages', 'operator' => $operator, 'value' => '7' ),
			$normalized['controls'][0]['conditional_logic'][0][0]
		);
	}

	public function test_editor_reads_the_operator_from_an_existing_group_without_saving() {
		$group = $this->definition();
		$group['controls'][0]['conditional_logic'] = array(
			array( array( 'control' => 'pages', 'operator' => '&gt;', 'value' => '7' ) )
		);
		$id = self::factory()->post->create(
			array( 'post_type' => LazyBlocks_Field_Groups::POST_TYPE, 'post_status' => 'publish', 'post_title' => 'Existing group' )
		);
		$key = LazyBlocks_Field_Groups::META_KEY;
		update_post_meta( $id, $key, wp_slash( wp_json_encode( $group ) ) );
		$request = new WP_REST_Request( 'GET', '/wp/v2/lzb_field_group/' . $id );
		$request->set_param( 'context', 'edit' );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$editor_definition = json_decode( $response->get_data()['meta'][ $key ], true );
		$this->assertSame( '>', $editor_definition['controls'][0]['conditional_logic'][0][0]['operator'] );
		$this->assertSame( '&gt;', json_decode( get_post_meta( $id, $key, true ), true )['controls'][0]['conditional_logic'][0][0]['operator'] );
	}

	public static function field_rule_comparisons() {
		return array(
			'greater than'       => array( '>', '>' ),
			'less than'          => array( '<', '<' ),
			'saved greater than' => array( '&gt;', '>' ),
			'saved less than'    => array( '&lt;', '<' ),
		);
	}

	public function test_draft_then_first_publication_keeps_two_values_and_accepts_zero() {
		$this->assertSame( 'book-details', $this->groups->add( $this->definition() ) );
		$this->groups->register_values();
		$id = self::factory()->post->create( array( 'post_status' => 'draft' ) );

		$failed = $this->save_post( $id, array( 'status' => 'publish' ) );
		$this->assertSame( 400, $failed->get_status() );
		$this->assertSame( 'lzb_field_group_required', $failed->get_data()['code'] );
		$this->assertSame( 'draft', get_post_status( $id ) );

		$draft = $this->save_post(
			$id,
			array(
				'status' => 'draft',
				'meta'   => array(
					'lzb_isbn' => '9780123456789',
					'lzb_featured' => true,
					'lzb_pages' => null,
				),
			)
		);
		$this->assertSame( 200, $draft->get_status() );
		$this->assertFalse( metadata_exists( 'post', $id, 'lzb_pages' ) );

		$published = $this->save_post(
			$id,
			array(
				'status' => 'publish',
				'meta'   => array( 'lzb_pages' => 0 ),
			)
		);

		$this->assertSame( 200, $published->get_status() );
		$this->assertSame( 'publish', get_post_status( $id ) );
		$this->assertSame( '0', get_post_meta( $id, 'lzb_pages', true ) );
		$this->assertSame( '9780123456789', get_post_meta( $id, 'lzb_isbn', true ) );
		$this->assertSame( '1', get_post_meta( $id, 'lzb_featured', true ) );
		$this->assertSame( 200, $this->save_post( $id, array( 'meta' => array( 'lzb_isbn' => '' ) ) )->get_status() );
	}

	public function test_required_formatted_text_accepts_an_image_and_refuses_empty_tags() {
		$group = $this->definition();
		$group['controls'][0]['type']     = 'classic_editor';
		$group['controls'][2]['required'] = 'false';
		$this->groups->add( $group );
		$this->groups->register_values();
		$id   = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$save = fn( $html ) => $this->save_post( $id, array( 'status' => 'publish', 'meta' => array( 'lzb_isbn' => $html ) ) );

		$this->assertSame( 'lzb_field_group_required', $save( '<p><strong></strong><br /></p>' )->get_data()['code'] );
		$this->assertSame( 200, $save( '<p><img src="https://example.com/a.jpg" alt="" /></p>' )->get_status() );
	}

	public function test_explicit_connection_preserves_existing_key_permissions() {
		register_post_meta(
			'post',
			'lzb_protected',
			array(
				'type'          => 'string',
				'single'        => true,
				'show_in_rest'  => true,
				'auth_callback' => '__return_false',
			)
		);

		$group = $this->definition();
		$group['controls'][0]['name'] = 'lzb_protected';
		$group['controls'][0]['existing_meta'] = true;
		$this->groups->add( $group );
		$this->groups->register_values();

		$id = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$denied = $this->save_post(
			$id,
			array( 'meta' => array( 'lzb_protected' => 'must not be written' ) )
		);
		$this->assertSame( 403, $denied->get_status() );
		$this->assertFalse( metadata_exists( 'post', $id, 'lzb_protected' ) );
		$this->assertSame(
			200,
			$this->save_post(
				$id,
				array( 'meta' => array( 'lzb_protected' => '', 'lzb_featured' => true ) )
			)->get_status()
		);
		$this->assertSame( '1', get_post_meta( $id, 'lzb_featured', true ) );
	}

	public function test_saved_keys_remain_stable_when_fields_are_reordered_or_moved() {
		$old = $this->groups->normalize( $this->definition() );
		$new = $old;
		$new['controls'][0]['label'] = 'Catalogue number';
		$new['controls'][0]['location'] = 'summary';
		$new['controls'] = array_reverse( $new['controls'] );
		$moved = $this->groups->normalize( $new, $old );
		$this->assertSame( 'lzb_isbn', $moved['controls'][2]['name'] );
		$this->assertSame( 'summary', $moved['controls'][2]['location'] );
		$new['controls'][2]['type'] = 'number';
		$this->assertWPError( $this->groups->normalize( $new, $old ) );
	}

	public function test_php_panels_preserve_legacy_fields_and_reject_invalid_assignments() {
		$legacy = $this->definition();
		$legacy['controls'][0]['panel_id'] = 'extension-setting';
		$normalized = $this->groups->normalize( $legacy );
		$this->assertArrayNotHasKey( 'panels', $normalized );
		$this->assertSame( 'extension-setting', $normalized['controls'][0]['panel_id'] );

		$group = $this->definition( 'portable-panels' );
		$group['panels'] = array(
			array(
				'id'       => 'reference',
				'location' => 'sidebar',
				'title'    => 'Reference',
				'icon'     => 'star',
			),
		);
		$group['controls'][0]['location'] = 'sidebar';
		$group['controls'][0]['field_group_panel_id'] = 'reference';

		$this->assertSame( 'portable-panels', $this->groups->add( $group ) );
		$registered = $this->groups->code_groups()['portable-panels'];
		$this->assertSame( $group['panels'], $registered['panels'] );
		$this->assertSame( 'reference', $registered['controls'][0]['field_group_panel_id'] );
		$this->assertSame( 'lzb_isbn', $registered['controls'][0]['name'] );
		$this->assertArrayNotHasKey( 'field_group_panel_id', $registered['controls'][1] );

		$mismatch = $group;
		$mismatch['controls'][0]['location'] = 'document';
		$this->assertWPError( $this->groups->normalize( $mismatch ) );

		$group['panels'] = array();
		$this->assertWPError( $this->groups->normalize( $group ) );
	}

	public function test_sidebar_panels_nest_only_inside_a_plugin_sidebar() {
		$group           = $this->definition( 'sidebar-panels' );
		$group['panels'] = array(
			array(
				'id'       => 'details',
				'location' => 'sidebar',
				'title'    => 'Details',
				'icon'     => 'star',
				'parent'   => 'reference',
			),
			array(
				'id'       => 'reference',
				'location' => 'sidebar',
				'title'    => 'Reference',
				'icon'     => 'star',
			),
		);
		$group['controls'][0]['location']             = 'sidebar';
		$group['controls'][0]['field_group_panel_id'] = 'details';

		$normalized = $this->groups->normalize( $group );
		$this->assertSame( 'reference', $normalized['panels'][0]['parent'] );
		$this->assertArrayNotHasKey( 'parent', $normalized['panels'][1] );

		$nested                        = $group;
		$nested['panels'][1]['parent'] = 'details';
		$this->assertWPError( $this->groups->normalize( $nested ) );

		$document                          = $group;
		$document['panels'][1]['location'] = 'document';
		$this->assertWPError( $this->groups->normalize( $document ) );

		$missing                        = $group;
		$missing['panels'][0]['parent'] = 'missing';
		$this->assertWPError( $this->groups->normalize( $missing ) );
	}

	public function test_publication_panels_keep_sanitized_svg_icons() {
		$group           = $this->definition( 'publication-panels' );
		$group['panels'] = array(
			array(
				'id'       => 'checklist',
				'location' => 'pre_publish',
				'title'    => 'Checklist',
				'icon'     => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" onload="alert(1)"><path fill="none" d="M4 4h16" /><script>alert(2)</script></svg>',
			),
		);
		$group['controls'][0]['location']             = 'pre_publish';
		$group['controls'][0]['field_group_panel_id'] = 'checklist';

		$normalized = $this->groups->normalize( $group );
		$icon       = $normalized['panels'][0]['icon'];
		// WordPress 7.2 sorts sanitized attributes, so check them one by one.
		// WordPress before 7.0 keeps the case of their names.
		$this->assertMatchesRegularExpression( '/^<svg [^>]+>/', $icon );
		preg_match( '/^<svg ([^>]+)>/', $icon, $svg );
		foreach ( array( 'width="24"', 'height="24"', 'viewbox="0 0 24 24"', 'fill="none"' ) as $attribute ) {
			$this->assertStringContainsString( $attribute, strtolower( $svg[1] ) );
		}
		$this->assertMatchesRegularExpression( '/<path (?=[^>]*fill="none")(?=[^>]*d="M4 4h16")[^>]*\/>/', $icon );
		$this->assertStringNotContainsString( 'onload', $icon );
		$this->assertStringNotContainsString( '<script', $icon );
		$this->assertSame( $normalized, $this->groups->normalize( $normalized ) );

		$group['panels'][0]['icon'] = '<script>alert(1)</script>';
		$this->assertWPError( $this->groups->normalize( $group ) );
		$group['panels'][0]['icon'] = array( 'star' );
		$this->assertWPError( $this->groups->normalize( $group ) );
		$group['panels'][0]['icon']     = 'star';
		$group['panels'][0]['location'] = 'summary';
		$this->assertWPError( $this->groups->normalize( $group ) );
	}

	public function test_incompatible_external_registration_keeps_its_original_schema() {
		register_post_meta(
			'post',
			'lzb_protected',
			array( 'type' => 'integer', 'single' => true, 'show_in_rest' => true )
		);
		$group = $this->definition();
		$group['controls'][0]['name'] = 'lzb_protected';
		$group['controls'][0]['existing_meta'] = true;
		$this->groups->add( $group );
		$this->groups->register_values();

		$this->assertSame( array(), $this->groups->groups_for( 'post' ) );
		$this->assertStringContainsString( 'lzb_protected', $this->groups->registration_error( $group['id'], true ) );
		$this->assertSame( 'integer', get_registered_meta_keys( 'post', 'post' )['lzb_protected']['type'] );
	}
	public function test_existing_unregistered_values_cannot_be_exposed_by_creating_a_key() {
		$id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_post_meta( $id, 'lzb_isbn', 'local-only' );
		$this->groups->register_values();

		$proposal = $this->groups->normalize( $this->definition() );
		$this->assertWPError( $this->groups->check( $proposal ) );
		$this->assertArrayNotHasKey( 'lzb_isbn', get_registered_meta_keys( 'post', 'post' ) );
		$this->assertSame( 'local-only', get_post_meta( $id, 'lzb_isbn', true ) );
	}

	public function test_revision_support_and_rest_autosave_keep_the_current_post_value() {
		if ( ! function_exists( 'wp_post_revision_meta_keys' ) ) {
			$this->markTestSkipped( 'WordPress does not support meta revisions.' );
		}
		$this->groups->add( $this->definition() );
		$this->groups->register_values();

		$id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_post_meta( $id, 'lzb_isbn', 'original' );
		$this->assertContains( 'lzb_isbn', wp_post_revision_meta_keys( 'post' ) );

		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id . '/autosaves' );
		$request->set_body_params( array( 'content' => 'Unpublished edit', 'meta' => array( 'lzb_isbn' => 'autosave' ) ) );
		$autosave = rest_do_request( $request );

		$this->assertSame( 200, $autosave->get_status() );
		$revision = get_post( $autosave->get_data()['id'] );
		$this->assertSame( (string) $id, (string) $revision->post_parent );
		$this->assertSame( 'autosave', get_post_meta( $revision->ID, 'lzb_isbn', true ) );
		$this->assertSame( 'original', get_post_meta( $id, 'lzb_isbn', true ) );
	}

	public function test_values_of_users_without_unfiltered_html_follow_the_rules_of_post_content() {
		$group                = $this->definition();
		$group['controls'][0] = array( 'type' => 'code_editor', 'required' => 'false', 'default' => '<lzb-probe>Default</lzb-probe>' ) + $group['controls'][0];
		$group['controls'][1] = array( 'type' => 'rich_text', 'location' => 'document' ) + $group['controls'][1];
		$group['controls'][2]['required'] = 'false';
		$group['controls'][3] = array( 'id' => 'note', 'name' => 'lzb_note', 'type' => 'text', 'label' => 'Note', 'location' => 'document' );
		$this->groups->add( $group );
		$this->groups->register_values();

		$embed  = '<p>Text</p><lzb-probe>Embed</lzb-probe>';
		$plain  = 'if (a < b && c > d) {}';
		$author = self::factory()->user->create_and_get( array( 'role' => 'author' ) );
		$id     = self::factory()->post->create( array( 'post_status' => 'publish', 'post_author' => $author->ID ) );

		// Code of the site writes without a current user.
		wp_set_current_user( 0 );
		update_post_meta( $id, 'lzb_isbn', $embed );
		$this->assertSame( $embed, get_post_meta( $id, 'lzb_isbn', true ) );

		// An edit of another field leaves the stored value, also in the new revision.
		wp_set_current_user( $author->ID );
		$this->assertSame( 200, $this->save_post( $id, array( 'content' => 'New', 'meta' => array( 'lzb_isbn' => $embed, 'lzb_featured' => 'Rich' ) ) )->get_status() );
		$this->assertSame( $embed, get_post_meta( $id, 'lzb_isbn', true ) );
		$this->assertSame( $embed, get_metadata_raw( 'post', _wp_put_post_revision( $id ), 'lzb_isbn', true ) );

		$this->save_post( $id, array( 'meta' => array( 'lzb_isbn' => $embed . $embed ) ) );
		$this->assertSame( '<p>Text</p>Embed<p>Text</p>Embed', get_post_meta( $id, 'lzb_isbn', true ) );
		$this->save_post( $id, array( 'meta' => array( 'lzb_isbn' => $plain ) ) );
		$this->assertSame( $plain, get_post_meta( $id, 'lzb_isbn', true ) );
		$this->save_post( $id, array( 'meta' => array( 'lzb_isbn' => '<lzb-probe>Default</lzb-probe>' ) ) );
		$this->assertSame( '<lzb-probe>Default</lzb-probe>', get_post_meta( $id, 'lzb_isbn', true ) );

		foreach ( array( 'lzb_isbn', 'lzb_featured' ) as $key ) {
			$this->assertSame( '<p>Text</p>Embed', $this->autosave_value( $id, $key, $embed ) );
		}
		$this->assertSame( $plain, $this->autosave_value( $id, 'lzb_isbn', $plain ) );

		// The classic form sends the fields next to the post.
		$_POST = wp_slash( array( 'lzb_isbn' => $embed ) );
		$classic = wp_create_post_autosave( wp_slash( array( 'post_ID' => $id, 'post_type' => 'post', 'post_title' => 'Classic', 'post_content' => 'Classic' ) ) );
		$_POST = array();
		$this->assertSame( '<p>Text</p>Embed', get_metadata_raw( 'post', is_int( $classic ) ? $classic : wp_get_post_autosave( $id )->ID, 'lzb_isbn', true ) );

		// An autosave follows the rules of its field, which keep `&` in text.
		$this->assertSame( 'C & D', $this->autosave_value( $id, 'lzb_note', 'C & <b>D</b>' ) );

		// The custom fields of the post screen send every value back, with CRLF line breaks.
		wp_set_current_user( 0 );
		update_post_meta( $id, 'lzb_isbn', "<p>Text</p>\n<lzb-probe>Embed</lzb-probe>" );
		wp_set_current_user( $author->ID );
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$meta_id = array_column( has_meta( $id ), 'meta_id', 'meta_key' )['lzb_isbn'];
		update_meta( (int) $meta_id, 'lzb_isbn', wp_slash( "<p>Text</p>\r\n<lzb-probe>Embed</lzb-probe>" ) );
		$this->assertSame( "<p>Text</p>\n<lzb-probe>Embed</lzb-probe>", get_post_meta( $id, 'lzb_isbn', true ) );

		if ( is_multisite() ) {
			return;
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->save_post( $id, array( 'meta' => array( 'lzb_isbn' => $embed ) ) );
		$this->assertSame( $embed, get_post_meta( $id, 'lzb_isbn', true ) );
		$this->assertSame( $embed . '!', $this->autosave_value( $id, 'lzb_isbn', $embed . '!' ) );
	}

	public function test_autosave_of_a_key_with_fields_of_two_types_keeps_the_markup_rule_only() {
		foreach ( array( 'post' => 'code_editor', 'page' => 'text' ) as $type => $control ) {
			$group               = $this->definition( "shared-{$type}" );
			$group['post_types'] = array( $type );
			$group['controls']   = array( array( 'id' => 'shared', 'name' => 'lzb_shared', 'type' => $control, 'label' => 'Shared', 'location' => 'document' ) );
			$this->groups->add( $group );
		}
		$this->groups->register_values();

		$embed = '<p>Text</p><lzb-probe>Embed</lzb-probe>';
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$id     = self::factory()->post->create( array( 'post_status' => 'publish', 'post_author' => $author ) );
		wp_set_current_user( $author );
		$this->assertSame( '<p>Text</p>Embed', $this->autosave_value( $id, 'lzb_shared', $embed ) );

		if ( ! is_multisite() ) {
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
			$this->assertSame( $embed, $this->autosave_value( $id, 'lzb_shared', $embed ) );
		}
	}

	public function test_autosave_keeps_the_shape_of_a_select_that_another_post_type_stores_differently() {
		foreach ( array( 'page' => 'false', 'post' => 'true' ) as $type => $multiple ) {
			$group               = $this->definition( "select-{$type}" );
			$group['post_types'] = array( $type );
			$group['controls']   = array(
				array(
					'id'       => 'choice',
					'name'     => 'lzb_choice',
					'type'     => 'select',
					'label'    => 'Choice',
					'location' => 'document',
					'multiple' => $multiple,
					'choices'  => array( array( 'label' => 'A', 'value' => 'a' ), array( 'label' => 'B', 'value' => 'b' ) ),
				),
			);
			$this->groups->add( $group );
		}
		$this->groups->register_values();

		$id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id . '/autosaves' );
		$request->set_body_params( array( 'content' => 'Autosave', 'meta' => array( 'lzb_choice' => array( 'b', 'a' ) ) ) );
		$this->assertSame( array( 'b', 'a' ), get_metadata_raw( 'post', rest_do_request( $request )->get_data()['id'], 'lzb_choice', true ) );
	}

	public function test_autosave_of_a_key_that_other_code_registers_keeps_the_markup_rule_only() {
		register_post_meta( 'page', 'lzb_isbn', array( 'type' => 'string', 'single' => true, 'show_in_rest' => true, 'revisions_enabled' => true ) );
		$group                = $this->definition();
		$group['controls'][0] = array( 'type' => 'toggle', 'required' => 'false' ) + $group['controls'][0];
		$this->groups->add( $group );
		$this->groups->register_values();

		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$request = new WP_REST_Request( 'POST', '/wp/v2/pages/' . $page . '/autosaves' );
		$request->set_body_params( array( 'content' => 'Autosave', 'meta' => array( 'lzb_isbn' => 'A plain text' ) ) );
		$this->assertSame( 'A plain text', get_metadata_raw( 'post', rest_do_request( $request )->get_data()['id'], 'lzb_isbn', true ) );
		unregister_post_meta( 'page', 'lzb_isbn' );
	}

	public function test_update_by_id_that_changes_no_row_does_not_cancel_a_later_write() {
		$group                = $this->definition();
		$group['controls'][0] = array( 'type' => 'code_editor', 'required' => 'false' ) + $group['controls'][0];
		$this->groups->add( $group );
		$this->groups->register_values();

		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$post   = self::factory()->post->create( array( 'post_author' => $author ) );
		$page   = self::factory()->post->create( array( 'post_type' => 'page' ) );
		add_post_meta( $post, 'lzb_isbn', 'probe' );
		add_post_meta( $page, 'lzb_isbn', '<lzb-probe>probe</lzb-probe>' );
		require_once ABSPATH . 'wp-admin/includes/post.php';
		$meta_id = array_column( has_meta( $post ), 'meta_id', 'meta_key' )['lzb_isbn'];

		wp_set_current_user( $author );
		update_meta( (int) $meta_id, 'lzb_isbn', wp_slash( '<lzb-probe>probe</lzb-probe>' ) );
		$this->assertSame( 'probe', get_post_meta( $post, 'lzb_isbn', true ) );
		update_post_meta( $page, 'lzb_isbn', 'NEW' );
		$this->assertSame( 'NEW', get_post_meta( $page, 'lzb_isbn', true ) );
	}

	private function autosave_value( $id, $key, $value ) {
		$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id . '/autosaves' );
		$request->set_body_params( array( 'content' => 'Autosave of ' . $value, 'meta' => array( $key => $value ) ) );
		return get_metadata_raw( 'post', rest_do_request( $request )->get_data()['id'], $key, true );
	}

	public function test_author_cannot_edit_someone_elses_post_through_group_meta() {
		$this->groups->add( $this->definition() );
		$this->groups->register_values();
		$id = self::factory()->post->create( array( 'post_author' => get_current_user_id() ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'author' ) ) );

		$response = $this->save_post( $id, array( 'meta' => array( 'lzb_isbn' => 'unauthorized' ) ) );
		$this->assertSame( 403, $response->get_status() );
		$this->assertFalse( metadata_exists( 'post', $id, 'lzb_isbn' ) );
	}

	public function test_php_group_respects_unregistered_values_at_its_first_registration() {
		$id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_post_meta( $id, 'lzb_isbn', 'local-only' );
		$group = $this->definition();
		$this->groups->add( $group );
		$this->groups->register_values();

		$this->assertStringContainsString( 'lzb_isbn', $this->groups->registration_error( $group['id'], true ) );
		$this->assertArrayNotHasKey( 'lzb_isbn', get_registered_meta_keys( 'post', 'post' ) );
		$this->assertSame( 'local-only', get_post_meta( $id, 'lzb_isbn', true ) );
	}

	public function test_plain_meta_stores_code_and_the_inspector_checked_default() {
		$group = $this->definition();
		$group['controls'][0]['type'] = 'code_editor';
		$group['controls'][0]['default'] = '<article>Default</article>';
		$group['controls'][1]['checked'] = 'true';
		$this->groups->add( $group );
		$this->groups->register_values();

		$id = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$code = '<article>Literal code</article>';
		$this->assertSame( '<article>Default</article>', get_post_meta( $id, 'lzb_isbn', true ) );
		$this->assertTrue( get_post_meta( $id, 'lzb_featured', true ) );
		$this->assertSame( 200, $this->save_post( $id, array( 'meta' => array( 'lzb_isbn' => $code ) ) )->get_status() );
		$this->assertSame( $code, get_post_meta( $id, 'lzb_isbn', true ) );
	}

	public function test_malformed_choices_cannot_activate_a_required_select() {
		$group = $this->definition();
		$group['controls'][0]['type'] = 'select';
		$group['controls'][0]['choices'] = array( 'unexpected' => 'string' );
		$this->assertWPError( $this->groups->normalize( $group ) );
	}

	public function test_existing_rest_alias_cannot_be_shadowed() {
		register_post_meta(
			'post',
			'lzb_protected',
			array( 'type' => 'string', 'single' => true, 'show_in_rest' => array( 'name' => 'lzb_isbn' ) )
		);
		$this->groups->register_values();
		$proposal = $this->groups->normalize( $this->definition() );

		$this->assertWPError( $this->groups->check( $proposal ) );
		$this->assertArrayNotHasKey( 'lzb_isbn', get_registered_meta_keys( 'post', 'post' ) );
	}

	public function test_connected_number_can_save_zero_when_the_key_is_empty() {
		register_post_meta( 'post', 'lzb_pages', array( 'type' => 'number', 'single' => true, 'show_in_rest' => true ) );
		$group = $this->definition();
		$group['controls'][2]['existing_meta'] = true;
		$this->groups->add( $group );
		$this->groups->register_values();
		$id = self::factory()->post->create( array( 'post_status' => 'draft' ) );

		$this->assertSame(
			200,
			$this->save_post(
				$id,
				array( 'status' => 'publish', 'meta' => array( 'lzb_isbn' => '9780123456789', 'lzb_pages' => 0.0 ) )
			)->get_status()
		);
		$this->assertSame( '0', get_post_meta( $id, 'lzb_pages', true ) );
	}

	public function test_malformed_database_definition_cannot_break_runtime_registration() {
		$id = self::factory()->post->create(
			array(
				'post_type' => LazyBlocks_Field_Groups::POST_TYPE,
				'post_status' => 'publish',
				'post_title' => 'Imported field group',
				'meta_input' => array(
					LazyBlocks_Field_Groups::META_KEY => wp_slash( wp_json_encode( array( 'id' => 'bad-import', 'version' => 1, 'controls' => 'invalid' ) ) ),
				),
			)
		);
		$this->groups->register_values();

		$this->assertArrayNotHasKey( $id, $this->groups->database_groups() );
		$this->assertNotEmpty( $this->groups->registration_error( $id ) );
	}

	public function test_mistyped_email_is_refused_instead_of_emptied() {
		$group                = $this->definition();
		$group['controls'][0] = array( 'type' => 'email', 'label' => 'Contact', 'default' => '' ) + $group['controls'][0];
		$group['controls'][0]['required'] = 'false';
		$group['controls'][2]['required'] = 'false';
		$this->groups->add( $group );
		$this->groups->register_values();
		$id  = self::factory()->post->create( array( 'post_status' => 'publish', 'post_content' => 'Content' ) );
		$key = $group['controls'][0]['name'];

		$this->assertSame( 200, $this->save_post( $id, array( 'meta' => array( $key => ' reader@example.com ' ) ) )->get_status() );
		$this->assertSame( 'reader@example.com', get_post_meta( $id, $key, true ) );

		$refused = $this->save_post( $id, array( 'title' => 'New title', 'meta' => array( $key => 'reader@example' ) ) );
		$this->assertSame( 400, $refused->get_status() );
		$this->assertSame( 'Please enter a valid email address in the field “Contact”.', $refused->get_data()['message'] );
		$this->assertSame( 'reader@example.com', get_post_meta( $id, $key, true ) );
		$this->assertNotSame( 'New title', get_post( $id )->post_title );

		$autosave = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id . '/autosaves' );
		$autosave->set_body_params( array( 'content' => 'Longer content', 'meta' => array( $key => 'reader@' ) ) );
		$saved = rest_do_request( $autosave );
		$this->assertSame( 200, $saved->get_status() );
		$this->assertSame( 'Longer content', get_post( $saved->get_data()['id'] )->post_content );

		$draft    = self::factory()->post->create( array( 'post_status' => 'draft', 'post_author' => get_current_user_id() ) );
		$autosave = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $draft . '/autosaves' );
		$autosave->set_body_params( array( 'status' => 'publish', 'meta' => array( $key => 'reader@' ) ) );
		rest_do_request( $autosave );
		$this->assertSame( 'draft', get_post_status( $draft ) );

		$this->assertSame( 200, $this->save_post( $id, array( 'meta' => array( $key => '' ) ) )->get_status() );
		$this->assertSame( '', get_post_meta( $id, $key, true ) );
	}

	public function test_unchanged_invalid_email_does_not_block_another_edit() {
		$group                = $this->definition();
		$group['controls'][0] = array( 'type' => 'email' ) + $group['controls'][0];
		$this->groups->add( $group );
		$this->groups->register_values();
		$id  = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		$key = $group['controls'][0]['name'];
		global $wpdb;
		$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $id, 'meta_key' => $key, 'meta_value' => 'old value' ) );
		wp_cache_delete( $id, 'post_meta' );

		$this->assertSame( 200, $this->save_post( $id, array( 'title' => 'New title', 'meta' => array( $key => 'old value' ) ) )->get_status() );
		$this->assertSame( 'old value', get_post_meta( $id, $key, true ) );
	}

	public function test_existing_number_below_a_new_minimum_does_not_block_another_edit() {
		$group = $this->definition();
		$group['controls'][2]['min'] = '4';
		$this->groups->add( $group );
		$this->groups->register_values();
		$id = self::factory()->post->create( array( 'post_status' => 'draft' ) );
		update_post_meta( $id, 'lzb_pages', 3 );

		$saved = $this->save_post(
			$id,
			array( 'meta' => array( 'lzb_isbn' => 'updated', 'lzb_pages' => 3 ) )
		);
		$this->assertSame( 200, $saved->get_status() );
		$this->assertSame( 'updated', get_post_meta( $id, 'lzb_isbn', true ) );
		$this->assertSame( '3', get_post_meta( $id, 'lzb_pages', true ) );
	}

}
