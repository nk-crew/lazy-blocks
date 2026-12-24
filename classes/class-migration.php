<?php
/**
 * Migrations
 *
 * @package Lazy Blocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LazyBlocks_Migration
 */
class LazyBlocks_Migration {
	/**
	 * Initial version.
	 *
	 * @var string
	 */
	protected $initial_version = '2.0.10';

	/**
	 * LazyBlocks_Extend constructor.
	 */
	public function __construct() {
		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'init' ), 3 );
		} else {
			add_action( 'wp', array( $this, 'init' ), 3 );
		}
	}

	/**
	 * Init.
	 */
	public function init() {
		// Migration code added after `$this->initial_version` plugin version.
		$saved_version   = get_option( 'lzb_db_version', $this->initial_version );
		$current_version = LAZY_BLOCKS_VERSION;
		$migrated        = false;

		foreach ( $this->get_migrations() as $migration ) {
			if ( version_compare( $saved_version, $migration['version'], '<' ) ) {
				call_user_func( $migration['cb'] );
				$migrated = true;
			}
		}

		if ( $migrated ) {
			lazyblocks()->blocks()->clear_blocks_cache();
		}

		if ( version_compare( $saved_version, $current_version, '<' ) ) {
			update_option( 'lzb_db_version', $current_version );
		}
	}

	/**
	 * Get all available migrations.
	 *
	 * @return array
	 */
	public function get_migrations() {
		return array(
			array(
				'version' => '4.3.0',
				'cb'      => array( $this, 'v_4_3_0_sync_role_caps' ),
			),
			// These two skipped drafts and other inactive posts before 5.1.1, so they run again.
			array(
				'version' => '5.1.1',
				'cb'      => array( $this, 'v_2_5_0' ),
			),
			array(
				'version' => '5.1.1',
				'cb'      => array( $this, 'v_2_1_0' ),
			),
		);
	}

	/**
	 * Synchronize Lazy Blocks capabilities during the 4.3.0 upgrade path.
	 *
	 * @return void
	 */
	public function v_4_3_0_sync_role_caps() {
		if ( function_exists( 'lazyblocks' ) && lazyblocks()->blocks() ) {
			lazyblocks()->blocks()->sync_role_caps();
		}
	}

	/**
	 * Convert old templates to new one.
	 */
	public function v_2_5_0() {
		// get all lazyblocks_templates post types.
		// Don't use WP_Query on the admin side https://core.trac.wordpress.org/ticket/18408 .
		$templates = get_posts(
			array(
				'post_type'      => 'lazyblocks_templates',
				'post_status'    => array_values( get_post_stati() ),
				// phpcs:ignore
				'posts_per_page' => -1,
				'showposts'      => -1,
				'paged'          => -1,
			)
		);

		if ( $templates ) {
			foreach ( $templates as $template ) {
				$old_data = get_post_meta( $template->ID, 'lzb_template_data', true );

				if ( ! is_string( $old_data ) ) {
					continue;
				}

				// A template saved in the new format is up to date.
				foreach ( array( '_lzb_template_post_types', '_lzb_template_lock', '_lzb_template_blocks' ) as $key ) {
					if ( metadata_exists( 'post', $template->ID, $key ) ) {
						continue 2;
					}
				}

				$data   = json_decode( urldecode( $old_data ), true );
				$blocks = $data['blocks'] ?? array();

				// Data that cannot be read stays as it is.
				if ( ! isset( $data['post_type'] ) || ! is_array( $blocks ) || count( array_filter( array_column( $blocks, 'name' ), 'is_string' ) ) !== count( $blocks ) ) {
					continue;
				}

				if ( isset( $data['blocks'] ) ) {
					$result_blocks = array();

					foreach ( $blocks as $block ) {
						$result_blocks[] = array( $block['name'] );
					}

					update_post_meta( $template->ID, '_lzb_template_blocks', rawurlencode( wp_json_encode( $result_blocks ) ) );
					update_post_meta( $template->ID, '_lzb_template_convert_blocks_to_content', true );
				}

				update_post_meta( $template->ID, '_lzb_template_lock', $data['template_lock'] ?? '' );
				update_post_meta( $template->ID, '_lzb_template_post_types', array( $data['post_type'] ) );

				delete_post_meta( $template->ID, 'lzb_template_data', wp_slash( $old_data ) );
			}

			wp_reset_postdata();
		}
	}

	/**
	 * Remove deprecated 'code_use_php' option and add new one 'code_output_method' to lazyblocks post type.
	 */
	public function v_2_1_0() {
		// Get all available lazyblocks.
		// Don't use WP_Query on the admin side https://core.trac.wordpress.org/ticket/18408.
		$lzb_query = get_posts(
			array(
				'post_type'      => 'lazyblocks',
				'post_status'    => array_values( get_post_stati() ),
				'posts_per_page' => -1,
				'showposts'      => -1,
				'paged'          => -1,
			)
		);

		if ( $lzb_query ) {
			// The upgrade also runs for users without the right to block code.
			$allow = static fn() => true;
			add_filter( 'lzb/allow_unfiltered_html', $allow, PHP_INT_MAX );

			foreach ( $lzb_query as $post ) {
				$use_php = get_post_meta( $post->ID, 'lazyblocks_code_use_php', true );

				if ( 'true' === $use_php || 'false' === $use_php ) {
					update_post_meta( $post->ID, 'lazyblocks_code_use_php', 'deprecated' );

					// A block saved since then already has its output method.
					if ( ! metadata_exists( 'post', $post->ID, 'lazyblocks_code_output_method' ) ) {
						update_post_meta( $post->ID, 'lazyblocks_code_output_method', 'true' === $use_php ? 'php' : 'html' );
					}
				}
			}

			remove_filter( 'lzb/allow_unfiltered_html', $allow, PHP_INT_MAX );
			wp_reset_postdata();
		}
	}
}

new LazyBlocks_Migration();
