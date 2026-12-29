<?php
/**
 * Block code and controls in revisions.
 */
class BlockRevisionsTest extends WP_UnitTestCase {
	private const CONTROLS = array(
		'control_a' => array(
			'type'    => 'text',
			'name'    => 'heading',
			'default' => 'C:\\path "quoted"',
		),
	);

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function create_block() {
		$id = self::factory()->post->create(
			array(
				'post_type'  => 'lazyblocks',
				'post_title' => 'Card',
			)
		);
		$this->save( $id, array( 'lazyblocks_slug' => 'card' ) + $this->first_state() );
		return $id;
	}

	private function first_state() {
		return array(
			'lazyblocks_controls'           => self::CONTROLS,
			'lazyblocks_code_output_method' => 'php',
			'lazyblocks_code_single_output' => 'true',
			'lazyblocks_code_frontend_html' => "<?php\n\techo \\Demo\\title( \"\\n\" );",
			'lazyblocks_code_editor_html'   => '<b>First</b>',
			'lazyblocks_style_block'        => '.first::before { content: "\\201C"; }',
			'lazyblocks_style_editor'       => '.first {}',
			'lazyblocks_script_view'        => 'first( /\\d+/ );',
		);
	}

	private function save( $id, $data ) {
		lazyblocks()->blocks()->save_meta_boxes( $id, $data, 'rest' );
	}

	private function read( $id ) {
		$data = array();
		foreach ( array_keys( $this->first_state() ) as $key ) {
			$data[ $key ] = get_post_meta( $id, $key, true );
		}
		return $data;
	}

	/**
	 * Revision IDs, oldest first.
	 */
	private function revisions( $id ) {
		return array_reverse( array_keys( wp_get_post_revisions( $id ) ) );
	}

	public function test_restoring_a_revision_brings_back_code_and_controls() {
		$id = $this->create_block();
		$this->save(
			$id,
			array(
				'lazyblocks_controls'           => array(),
				'lazyblocks_code_output_method' => 'html',
				'lazyblocks_code_frontend_html' => '<p>Second</p>',
				'lazyblocks_code_editor_html'   => '',
				'lazyblocks_style_block'        => '',
				'lazyblocks_slug'               => 'renamed',
			)
		);
		$second    = $this->read( $id );
		$revisions = $this->revisions( $id );

		$this->assertCount( 2, $revisions );
		$this->assertSame( $this->first_state(), $this->read( $revisions[0] ) );

		wp_restore_post_revision( $revisions[0] );
		$this->assertSame( $this->first_state(), $this->read( $id ) );
		$this->assertSame( 'renamed', get_post_meta( $id, 'lazyblocks_slug', true ), 'Saved content uses the current slug.' );
		$this->assertSame( 'php', lazyblocks()->blocks()->get_block( 'lazyblock/renamed' )['code']['output_method'] );

		// The state before the restore is a revision too.
		wp_restore_post_revision( $revisions[1] );
		$this->assertSame( $second, $this->read( $id ) );
	}

	public function test_a_revision_is_added_only_when_the_block_changes() {
		$id = $this->create_block();
		$this->save( $id, $this->first_state() );
		$this->assertCount( 1, $this->revisions( $id ) );
		$this->save( $id, array( 'lazyblocks_code_editor_html' => " <b>First</b>\n" ) );
		$this->assertCount( 2, $this->revisions( $id ), 'White space is a part of code.' );
	}

	public function test_the_first_save_keeps_the_title_and_code_it_replaces_together() {
		$id = $this->create_block();
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Renamed',
			)
		);
		$this->save( $id, array( 'lazyblocks_code_frontend_html' => '<p>Second</p>' ) );

		$first = $this->revisions( $id )[0];
		$this->assertSame( 'Card', get_post( $first )->post_title );
		$this->assertSame( $this->first_state(), $this->read( $first ) );
	}

	public function test_restoring_the_oldest_revision_works_at_the_revision_limit() {
		add_filter( 'wp_revisions_to_keep', static fn() => 2 );
		$id = $this->create_block();
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Renamed',
			)
		);
		$revisions = $this->revisions( $id );
		$this->assertSame( 'Card', get_post( $revisions[0] )->post_title );
		$this->assertCount( 2, $revisions );
		update_post_meta( $id, 'lazyblocks_code_frontend_html', '<p>Second</p>' );

		// Another plugin updates a different block at the same time.
		$other = $this->create_block();
		add_action(
			'save_post_lazyblocks',
			static function ( $saved ) use ( $id, $other ) {
				if ( $saved === $id ) {
					wp_update_post( array( 'ID' => $other ) );
				}
			}
		);
		wp_restore_post_revision( $revisions[0] );

		$this->assertNull( get_post( $revisions[0] ), 'WordPress removes it to keep the limit.' );
		$this->assertSame( 'Card', get_the_title( $id ) );
		$this->assertSame( $this->first_state(), $this->read( $id ) );
	}

	public function test_restoring_a_block_without_code_removes_the_code() {
		$id = self::factory()->post->create( array( 'post_type' => 'lazyblocks' ) );
		$this->save( $id, array( 'lazyblocks_slug' => 'empty' ) );
		$this->save( $id, array( 'lazyblocks_code_frontend_html' => '<p>First</p>' ) );

		wp_restore_post_revision( $this->revisions( $id )[0] );

		$this->assertSame( '', get_post_meta( $id, 'lazyblocks_code_frontend_html', true ) );
	}

	public function test_a_revision_without_settings_restores_the_title_only() {
		$id = $this->create_block();
		remove_all_actions( '_wp_put_post_revision' );
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Renamed',
			)
		);
		$revision = $this->revisions( $id )[0];
		$this->assertFalse( metadata_exists( 'post', $revision, 'lazyblocks_controls' ) );

		wp_restore_post_revision( $revision );

		$this->assertSame( $this->first_state(), $this->read( $id ) );
	}

	public function test_restoring_the_first_revision_of_a_new_block_keeps_its_code() {
		// The builder saves the post of a new block, and then its settings.
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'lazyblocks',
				'post_status' => 'auto-draft',
			)
		);
		wp_update_post(
			array(
				'ID'          => $id,
				'post_title'  => 'Card',
				'post_status' => 'draft',
			)
		);
		$this->save( $id, array( 'lazyblocks_slug' => 'card' ) + $this->first_state() );
		$revisions = $this->revisions( $id );
		$this->assertCount( 1, $revisions );

		wp_restore_post_revision( $revisions[0] );

		$this->assertSame( $this->first_state(), $this->read( $id ) );
	}

	public function test_restoring_without_the_right_to_block_code_keeps_the_code() {
		$id = $this->create_block();
		$this->save(
			$id,
			array(
				'lazyblocks_controls'           => array(),
				'lazyblocks_code_output_method' => 'html',
				'lazyblocks_code_frontend_html' => '<p>Second</p>',
			)
		);

		add_filter( 'lzb/allow_unfiltered_html', '__return_false' );
		wp_restore_post_revision( $this->revisions( $id )[0] );

		$this->assertSame( '<p>Second</p>', get_post_meta( $id, 'lazyblocks_code_frontend_html', true ) );
		$this->assertSame( 'html', get_post_meta( $id, 'lazyblocks_code_output_method', true ) );
		$this->assertSame( 'heading', get_post_meta( $id, 'lazyblocks_controls', true )['control_a']['name'] );
	}

	public function test_revisions_keep_the_code_without_the_right_to_block_code() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id = $this->create_block();

		add_filter( 'lzb/allow_unfiltered_html', '__return_false' );
		$this->save( $id, array( 'lazyblocks_controls' => array() ) );
		$revisions = $this->revisions( $id );
		$latest    = end( $revisions );
		$expected  = array( 'lazyblocks_controls' => array() ) + $this->first_state();
		$this->assertEquals( $expected, $this->read( $latest ), 'A new revision holds the code of the block.' );

		foreach ( has_meta( $latest ) as $meta ) {
			if ( ! in_array( $meta['meta_key'], array( 'lazyblocks_controls', 'lazyblocks_code_single_output', 'lazyblocks_style_block', 'lazyblocks_style_editor' ), true ) ) {
				update_metadata_by_mid( 'post', (int) $meta['meta_id'], 'Changed' );
			}
		}
		$this->assertEquals( $expected, $this->read( $latest ) );

		$controls = array_search( 'lazyblocks_controls', array_column( has_meta( $latest ), 'meta_key', 'meta_id' ), true );
		update_metadata_by_mid( 'post', $controls, array( 'one' => array( 'label' => 'Title<lzb-probe>' ) ) );
		$this->assertSame( 'Title', get_metadata( 'post', $latest, 'lazyblocks_controls', true )['one']['label'] );
	}

	public function test_revisions_screen_compares_code_and_controls() {
		require_once ABSPATH . 'wp-admin/includes/revision.php';
		$id = $this->create_block();
		$this->save(
			$id,
			array(
				'lazyblocks_controls'           => array(),
				'lazyblocks_code_frontend_html' => '<p>Second</p>',
			)
		);
		$diff = array_column( wp_get_revision_ui_diff( $id, ...$this->revisions( $id ) ), 'diff', 'id' );

		$this->assertSame( array( 'post_title', 'lazyblocks_controls', 'lazyblocks_code_frontend_html' ), array_keys( $diff ) );
		$this->assertStringContainsString( 'heading', $diff['lazyblocks_controls'] );
		$this->assertStringContainsString( '&lt;p&gt;Second&lt;/p&gt;', $diff['lazyblocks_code_frontend_html'] );
	}

	public function test_an_autosave_is_compared_by_its_title_only() {
		require_once ABSPATH . 'wp-admin/includes/revision.php';
		$id = $this->create_block();
		$this->save( $id, array( 'lazyblocks_code_frontend_html' => '<p>Second</p>' ) );
		$revision = $this->revisions( $id )[1];
		// The function behind every autosave, without the checks of a browser request.
		$autosave = _wp_put_post_revision( array( 'post_title' => 'Renamed' ) + get_post( $id, ARRAY_A ), true );

		$this->assertIsInt( $autosave );
		$this->assertSame( array( 'post_title' ), array_column( wp_get_revision_ui_diff( $id, $revision, $autosave ), 'id' ) );
	}

	public function test_revisions_of_other_posts_are_compared_as_before() {
		require_once ABSPATH . 'wp-admin/includes/revision.php';
		$id        = self::factory()->post->create();
		$revisions = array();
		foreach ( array( 'One', 'Two' ) as $title ) {
			$revisions[] = _wp_put_post_revision( array( 'post_title' => $title ) + get_post( $id, ARRAY_A ) );
			add_metadata( 'post', end( $revisions ), 'lazyblocks_controls', $title );
		}

		$this->assertSame( array( 'post_title' ), array_column( wp_get_revision_ui_diff( $id, ...$revisions ), 'id' ) );
	}
}
