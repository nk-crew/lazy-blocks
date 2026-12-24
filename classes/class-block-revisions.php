<?php
/**
 * Block revisions.
 *
 * @package Lazy Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the code and controls of a block in its revisions.
 *
 * WordPress has its own support for meta in revisions, but its restore deletes the stored values
 * first. A revision without them, or a user who may not write block code, would lose the code.
 */
class LazyBlocks_Block_Revisions {
	/**
	 * Block settings kept in revisions. The slug and supports stay out, because saved content relies on them.
	 */
	const META_KEYS = array(
		'lazyblocks_controls',
		'lazyblocks_code_output_method',
		'lazyblocks_code_single_output',
		'lazyblocks_code_frontend_html',
		'lazyblocks_code_editor_html',
		'lazyblocks_style_block',
		'lazyblocks_style_editor',
		'lazyblocks_script_view',
	);

	/**
	 * LazyBlocks_Block_Revisions constructor.
	 */
	public function __construct() {
		add_filter( 'wp_save_post_revision_post_has_changed', array( $this, 'has_changed' ), 10, 3 );
		add_action( '_wp_put_post_revision', array( $this, 'store' ) );
		add_action( 'wp_restore_post_revision', array( $this, 'restore' ), 10, 2 );

		// Comparison on the Revisions screen.
		add_filter( '_wp_post_revision_fields', array( $this, 'add_fields' ), 10, 2 );
		add_filter( '_wp_post_revision_field_lazyblocks_controls', array( $this, 'format_controls' ) );
	}

	/**
	 * Whether the block differs from its latest revision.
	 *
	 * @param bool    $has_changed     Whether the post has changed.
	 * @param WP_Post $latest_revision Latest revision.
	 * @param WP_Post $post            Post.
	 * @return bool
	 */
	public function has_changed( $has_changed, $latest_revision, $post ) {
		if ( 'lazyblocks' !== $post->post_type ) {
			return $has_changed;
		}

		foreach ( self::META_KEYS as $key ) {
			if ( get_post_meta( $post->ID, $key, true ) !== get_post_meta( $latest_revision->ID, $key, true ) ) {
				return true;
			}
		}

		return $has_changed;
	}

	/**
	 * Copy the settings to a new revision.
	 *
	 * @param int $revision_id Revision ID.
	 */
	public function store( $revision_id ) {
		$post_id = wp_is_post_revision( $revision_id );

		// An autosave holds the title only, because the builder does not autosave block settings.
		if ( 'lazyblocks' !== get_post_type( $post_id ) || wp_is_post_autosave( $revision_id ) ) {
			return;
		}

		foreach ( self::META_KEYS as $key ) {
			if ( metadata_exists( 'post', $post_id, $key ) ) {
				// add_post_meta() would write to the block itself.
				add_metadata( 'post', $revision_id, $key, wp_slash( get_post_meta( $post_id, $key, true ) ) );
			}
		}
	}

	/**
	 * Restore the settings of a revision.
	 *
	 * @param int $post_id     Post ID.
	 * @param int $revision_id Revision ID.
	 */
	public function restore( $post_id, $revision_id ) {
		if ( 'lazyblocks' !== get_post_type( $post_id ) ) {
			return;
		}

		$data = array();
		foreach ( self::META_KEYS as $key ) {
			if ( metadata_exists( 'post', $revision_id, $key ) ) {
				$data[ $key ] = get_post_meta( $revision_id, $key, true );
			}
		}

		// Revisions of older plugin versions hold no settings, so only their title is restored.
		if ( ! $data ) {
			return;
		}

		$blocks = lazyblocks()->blocks();
		$blocks->save_meta_boxes( $post_id, $data + array_fill_keys( self::META_KEYS, '' ), 'revision' );
		$blocks->clear_blocks_cache();
	}

	/**
	 * Add the settings to the comparison of revisions.
	 *
	 * @param string[] $fields Field labels by name.
	 * @param array    $post   Post data.
	 * @return string[]
	 */
	public function add_fields( $fields, $post ) {
		if ( 'lazyblocks' !== ( $post['post_type'] ?? '' ) ) {
			return $fields;
		}

		return $fields + array(
			'lazyblocks_controls'           => __( 'Controls', 'lazy-blocks' ),
			'lazyblocks_code_output_method' => __( 'Output method', 'lazy-blocks' ),
			'lazyblocks_code_single_output' => __( 'Single output', 'lazy-blocks' ),
			'lazyblocks_code_frontend_html' => __( 'Frontend code', 'lazy-blocks' ),
			'lazyblocks_code_editor_html'   => __( 'Editor code', 'lazy-blocks' ),
			'lazyblocks_style_block'        => __( 'Block styles', 'lazy-blocks' ),
			'lazyblocks_style_editor'       => __( 'Editor styles', 'lazy-blocks' ),
			'lazyblocks_script_view'        => __( 'View script', 'lazy-blocks' ),
		);
	}

	/**
	 * Show controls as readable text in the comparison.
	 *
	 * @param mixed $controls Controls.
	 * @return string
	 */
	public function format_controls( $controls ) {
		return $controls ? wp_json_encode( $controls, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : '';
	}
}

new LazyBlocks_Block_Revisions();
