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
	 * Settings of the revisions deleted while a block is saved, by block and revision ID.
	 *
	 * @var array
	 */
	private $deleted = array();

	/**
	 * LazyBlocks_Block_Revisions constructor.
	 */
	public function __construct() {
		add_action( 'pre_post_update', array( $this, 'store_before_update' ) );
		add_filter( 'wp_save_post_revision_post_has_changed', array( $this, 'has_changed' ), 10, 3 );
		add_action( '_wp_put_post_revision', array( $this, 'store' ) );
		add_action( 'before_delete_post', array( $this, 'keep_deleted' ), 10, 2 );
		add_action( 'wp_restore_post_revision', array( $this, 'restore' ), 10, 2 );
		add_filter( 'wp_get_revision_ui_diff', array( $this, 'add_comparison' ), 10, 3 );
	}

	/**
	 * Store the state of a block whose latest revision differs from it, such as a revision without
	 * settings. WordPress adds a revision only after it has written the new title.
	 *
	 * @param int $post_id Post ID.
	 */
	public function store_before_update( $post_id ) {
		if ( 'lazyblocks' !== get_post_type( $post_id ) ) {
			return;
		}

		$this->deleted[ $post_id ] ??= array();
		if ( metadata_exists( 'post', $post_id, 'lazyblocks_slug' ) ) {
			wp_save_post_revision( $post_id );
		}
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

		// The builder saves the post of a new block before its settings. An empty copy would erase them on restore.
		if ( ! metadata_exists( 'post', $post_id, 'lazyblocks_slug' ) ) {
			return;
		}

		// A copy keeps the settings as they are, also for users without the right to block code.
		$allow = static fn() => true;
		add_filter( 'lzb/allow_unfiltered_html', $allow, PHP_INT_MAX );

		foreach ( self::META_KEYS as $key ) {
			// Every revision has controls, even empty. A revision without them restores the title only.
			if ( 'lazyblocks_controls' === $key || metadata_exists( 'post', $post_id, $key ) ) {
				// add_post_meta() would write to the block itself.
				add_metadata( 'post', $revision_id, $key, wp_slash( get_post_meta( $post_id, $key, true ) ) );
			}
		}

		remove_filter( 'lzb/allow_unfiltered_html', $allow, PHP_INT_MAX );
	}

	/**
	 * Keep the settings of a revision that is being deleted. A restore first saves the title, and at
	 * the revision limit WordPress then deletes the oldest revision, which can be the restored one.
	 *
	 * @param int     $revision_id Revision ID.
	 * @param WP_Post $revision    Revision.
	 */
	public function keep_deleted( $revision_id, $revision ) {
		if ( 'revision' === $revision->post_type && isset( $this->deleted[ $revision->post_parent ] ) ) {
			$this->deleted[ $revision->post_parent ][ $revision_id ] = $this->get_settings( $revision_id );
		}
	}

	/**
	 * Get the settings a revision holds.
	 *
	 * @param int $revision_id Revision ID.
	 * @return array Settings, or an empty array for a revision that holds the title only.
	 */
	private function get_settings( $revision_id ) {
		$settings = array();
		if ( metadata_exists( 'post', $revision_id, 'lazyblocks_controls' ) ) {
			foreach ( self::META_KEYS as $key ) {
				$settings[ $key ] = get_post_meta( $revision_id, $key, true );
			}
		}
		return $settings;
	}

	/**
	 * Restore the settings of a revision. One without settings restores the title only.
	 *
	 * @param int $post_id     Post ID.
	 * @param int $revision_id Revision ID.
	 */
	public function restore( $post_id, $revision_id ) {
		if ( 'lazyblocks' !== get_post_type( $post_id ) ) {
			return;
		}

		$settings = $this->deleted[ $post_id ][ $revision_id ] ?? $this->get_settings( $revision_id );
		if ( $settings ) {
			$blocks = lazyblocks()->blocks();
			$blocks->save_meta_boxes( $post_id, $settings, 'revision' );
			$blocks->clear_blocks_cache();
		}
	}

	/**
	 * Add the settings to the comparison on the Revisions screen.
	 *
	 * They are not a part of `_wp_post_revision_fields`, because WordPress before 6.4 cannot compare
	 * an array there and fails to save the block.
	 *
	 * @param array[]       $fields Compared fields.
	 * @param WP_Post|false $from   Older revision, or false for the first one.
	 * @param WP_Post       $to     Newer revision.
	 * @return array[]
	 */
	public function add_comparison( $fields, $from, $to ) {
		if ( 'lazyblocks' !== get_post_type( wp_is_post_revision( $to ) ? $to->post_parent : $to ) ) {
			return $fields;
		}

		// An autosave, the first revision of a block and one of an older plugin version hold the title only.
		foreach ( array_filter( array( $from, $to ) ) as $revision ) {
			if ( wp_is_post_revision( $revision ) && ! metadata_exists( 'post', $revision->ID, 'lazyblocks_controls' ) ) {
				return $fields;
			}
		}

		$names = array(
			'lazyblocks_controls'           => __( 'Controls', 'lazy-blocks' ),
			'lazyblocks_code_output_method' => __( 'Output method', 'lazy-blocks' ),
			'lazyblocks_code_single_output' => __( 'Single output', 'lazy-blocks' ),
			'lazyblocks_code_frontend_html' => __( 'Frontend code', 'lazy-blocks' ),
			'lazyblocks_code_editor_html'   => __( 'Editor code', 'lazy-blocks' ),
			'lazyblocks_style_block'        => __( 'Block styles', 'lazy-blocks' ),
			'lazyblocks_style_editor'       => __( 'Editor styles', 'lazy-blocks' ),
			'lazyblocks_script_view'        => __( 'View script', 'lazy-blocks' ),
		);

		foreach ( $names as $key => $name ) {
			$diff = wp_text_diff(
				$from ? $this->get_text( $from->ID, $key ) : '',
				$this->get_text( $to->ID, $key ),
				array( 'show_split_view' => true )
			);

			if ( $diff ) {
				$fields[] = array(
					'id'   => $key,
					'name' => $name,
					'diff' => $diff,
				);
			}
		}

		return $fields;
	}

	/**
	 * Get a setting as text for the comparison.
	 *
	 * @param int    $post_id Block or revision ID.
	 * @param string $key     Meta key.
	 * @return string
	 */
	private function get_text( $post_id, $key ) {
		$value = get_post_meta( $post_id, $key, true );

		if ( is_array( $value ) ) {
			return $value ? wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : '';
		}
		return (string) $value;
	}
}

new LazyBlocks_Block_Revisions();
