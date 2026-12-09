<?php

class LegacyTemplatesTest extends WP_UnitTestCase {
	public function test_saved_template_keeps_blocks_lock_and_custom_fields_support() {
		$templates = lazyblocks()->templates();
		$blocks    = array(
			array( 'core/heading', array( 'content' => 'Heading' ) ),
			array(
				'core/group',
				array(),
				array( array( 'core/paragraph', array( 'content' => 'Nested text' ) ) ),
			),
		);
		$post_id = self::factory()->post->create(
			array(
				'post_type' => 'lazyblocks_templates',
				'post_status' => 'publish',
				'meta_input' => array(
					'_lzb_template_post_types' => array( 'book' ),
					'_lzb_template_lock' => 'all',
					'_lzb_template_blocks' => rawurlencode( wp_json_encode( $blocks ) ),
				),
			)
		);

		try {
			$templates->get_templates( true, true );
			$this->assertSame(
				array(
					'supports' => array( 'title', 'custom-fields' ),
					'template' => $blocks,
					'template_lock' => 'all',
				),
				$templates->register_post_type_args( array( 'supports' => array( 'title' ) ), 'book' )
			);
			$this->assertSame(
				array( 'title', 'editor', 'custom-fields' ),
				$templates->register_post_type_args( array(), 'book' )['supports']
			);

		} finally {
			wp_delete_post( $post_id, true );
			$templates->get_templates( true, true );
		}
	}
	public function test_templates_menu_stays_available_when_the_only_template_is_trashed() {
		$id = self::factory()->post->create( array( 'post_type' => 'lazyblocks_templates', 'post_status' => 'trash' ) );
		$templates = lazyblocks()->templates();
		try {
			$templates->register_post_type();
			$this->assertSame( 'edit.php?post_type=lazyblocks', get_post_type_object( 'lazyblocks_templates' )->show_in_menu );
		} finally {
			wp_delete_post( $id, true );
			$templates->register_post_type();
		}
	}

	public function test_template_lock_column_displays_content_only() {
		$template = self::factory()->post->create_and_get( array( 'post_type' => 'lazyblocks_templates' ) );
		update_post_meta( $template->ID, '_lzb_template_lock', 'contentOnly' );
		$previous = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $template;
		ob_start();
		try {
			lazyblocks()->templates()->manage_posts_custom_column( 'lazyblocks_template_lock' );
			$this->assertSame( '<code>Content Only</code>', ob_get_contents() );
		} finally {
			ob_end_clean();
			$GLOBALS['post'] = $previous;
		}
	}

}
