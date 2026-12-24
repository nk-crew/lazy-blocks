<?php
/**
 * LazyBlocks blocks.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * LazyBlocks_Blocks class. Class to work with LazyBlocks CPT.
 */
class LazyBlocks_Blocks {
	/**
	 * Transient key prefix for blocks cache.
	 *
	 * @var string
	 */
	const BLOCKS_CACHE_KEY_PREFIX = 'lzb_blocks_cache_';

	/**
	 * Object cache group that holds the time of the last change of blocks.
	 */
	const BLOCKS_CACHE_GROUP = 'lazyblocks';

	/**
	 * Block code meta keys that save_meta_boxes() writes only for users allowed to post unfiltered HTML.
	 *
	 * @var array
	 */
	const UNFILTERED_BLOCK_META_KEYS = array(
		'lazyblocks_code_editor_html',
		'lazyblocks_code_frontend_html',
		'lazyblocks_script_view',
	);

	/**
	 * Default block icon cache.
	 *
	 * @var string|null
	 */
	private static $default_icon = null;

	/**
	 * Cache hash for current request (includes controls and filter callbacks).
	 *
	 * @var string|null
	 */
	private static $cache_hash = null;

	/**
	 * Rules to sanitize SVG
	 *
	 * @var array
	 */
	private $kses_svg = array(
		'svg'      => array(
			'class'           => true,
			'aria-hidden'     => true,
			'aria-labelledby' => true,
			'role'            => true,
			'xmlns'           => true,
			'width'           => true,
			'height'          => true,
			'viewbox'         => true,   // <= Must be lower case!
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
		),
		'g'        => array(
			'fill'            => true,
			'fill-rule'       => true,
			'clip-rule'       => true,
			'opacity'         => true,
			'fill-opacity'    => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'transform'       => true,
		),
		'title'    => array( 'title' => true ),
		'path'     => array(
			'd'                 => true,
			'fill'              => true,
			'fill-rule'         => true,
			'clip-rule'         => true,
			'opacity'           => true,
			'fill-opacity'      => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'stroke-miterlimit' => true,
			'stroke-dasharray'  => true,
			'stroke-opacity'    => true,
		),
		'rect'     => array(
			'x'                 => true,
			'y'                 => true,
			'fill'              => true,
			'opacity'           => true,
			'fill-opacity'      => true,
			'width'             => true,
			'height'            => true,
			'rx'                => true,
			'ry'                => true,
			'transform'         => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'stroke-miterlimit' => true,
			'stroke-dasharray'  => true,
			'stroke-opacity'    => true,
		),
		'circle'   => array(
			'cx'               => true,
			'cy'               => true,
			'r'                => true,
			'fill'             => true,
			'opacity'          => true,
			'fill-opacity'     => true,
			'stroke'           => true,
			'stroke-width'     => true,
			'stroke-dasharray' => true,
			'stroke-opacity'   => true,
			'transform'        => true,
		),
		'ellipse'  => array(
			'cx'               => true,
			'cy'               => true,
			'rx'               => true,
			'ry'               => true,
			'fill'             => true,
			'opacity'          => true,
			'fill-opacity'     => true,
			'stroke'           => true,
			'stroke-width'     => true,
			'stroke-dasharray' => true,
			'stroke-opacity'   => true,
			'transform'        => true,
		),
		'line'     => array(
			'x1'               => true,
			'y1'               => true,
			'x2'               => true,
			'y2'               => true,
			'opacity'          => true,
			'stroke'           => true,
			'stroke-width'     => true,
			'stroke-linecap'   => true,
			'stroke-dasharray' => true,
			'stroke-opacity'   => true,
			'transform'        => true,
		),
		'polyline' => array(
			'points'            => true,
			'fill'              => true,
			'opacity'           => true,
			'fill-opacity'      => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linecap'    => true,
			'stroke-linejoin'   => true,
			'stroke-miterlimit' => true,
			'stroke-dasharray'  => true,
			'stroke-opacity'    => true,
			'transform'         => true,
		),
		'polygon'  => array(
			'points'            => true,
			'fill'              => true,
			'fill-rule'         => true,
			'clip-rule'         => true,
			'opacity'           => true,
			'fill-opacity'      => true,
			'stroke'            => true,
			'stroke-width'      => true,
			'stroke-linejoin'   => true,
			'stroke-miterlimit' => true,
			'stroke-dasharray'  => true,
			'stroke-opacity'    => true,
			'transform'         => true,
		),
	);

	/**
	 * LazyBlocks_Blocks constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_post_type' ) );

		add_action( 'init', array( $this, 'remove_custom_fields_support' ), 150 );

		// It is important to have priority higher than 10 to prevent possible conflicts.
		// https://github.com/nk-crew/lazy-blocks/issues/247 .
		add_filter( 'allowed_block_types_all', array( $this, 'allowed_block_types_all' ), 100, 2 );

		// Additional elements in blocks list table.
		add_filter( 'display_post_states', array( $this, 'display_post_states' ), 10, 2 );
		add_filter( 'disable_months_dropdown', array( $this, 'disable_months_dropdown' ), 10, 2 );
		add_filter( 'post_class', array( $this, 'post_class' ), 10, 3 );
		add_filter( 'post_row_actions', array( $this, 'post_row_actions' ), 10, 2 );
		add_filter( 'manage_lazyblocks_posts_columns', array( $this, 'manage_posts_columns' ) );
		add_filter( 'manage_lazyblocks_posts_custom_column', array( $this, 'manage_posts_custom_column' ), 10, 2 );

		// Actions.
		add_filter( 'bulk_actions-edit-lazyblocks', array( $this, 'bulk_actions_edit' ) );
		add_filter( 'handle_bulk_actions-edit-lazyblocks', array( $this, 'handle_bulk_actions_edit' ), 10, 3 );

		// Sanitize block configs.
		add_filter( 'lzb/get_blocks', array( $this, 'sanitize_block_configs' ), 100 );

		// Disable different post statuses.
		add_action( 'save_post', array( $this, 'normalize_lazyblocks_post_status' ), 20, 2 );

		// Prevent direct meta API writes from bypassing block builder sanitization.
		add_filter( 'add_post_metadata', array( $this, 'guard_unfiltered_block_meta' ), 10, 5 );
		add_filter( 'update_post_metadata', array( $this, 'guard_unfiltered_block_meta' ), 10, 5 );
		add_filter( 'update_post_metadata_by_mid', array( $this, 'guard_unfiltered_block_meta_by_id' ), 10, 4 );

		// Disabled the display of statuses in the list of blocks and replaced the Draft title in the submenu to Inactive.
		add_filter( 'views_edit-lazyblocks', array( $this, 'change_activation_views_labels' ) );

		// Cache invalidation hooks.
		add_action( 'save_post_lazyblocks', array( $this, 'clear_blocks_cache' ) );
		add_action( 'delete_post', array( $this, 'maybe_clear_blocks_cache_on_delete' ) );
		add_action( 'wp_trash_post', array( $this, 'maybe_clear_blocks_cache_on_delete' ) );
		add_action( 'untrash_post', array( $this, 'maybe_clear_blocks_cache_on_delete' ) );

		// Plugin and theme activation/deactivation/update cache invalidation.
		add_action( 'activated_plugin', array( $this, 'clear_blocks_cache' ) );
		add_action( 'deactivated_plugin', array( $this, 'clear_blocks_cache' ) );
		add_action( 'switch_theme', array( $this, 'clear_blocks_cache' ) );
		add_action( 'upgrader_process_complete', array( $this, 'maybe_clear_blocks_cache_on_upgrade' ), 10, 2 );

		// Manual cache clear action.
		add_action( 'admin_init', array( $this, 'handle_manual_cache_clear' ) );

		// Add cache clear link to admin.
		add_filter( 'views_edit-lazyblocks', array( $this, 'add_clear_cache_link' ) );

		// add gutenberg blocks assets.
		if ( function_exists( 'register_block_type' ) ) {
			// add custom block categories.
			add_filter( 'block_categories_all', array( $this, 'block_categories_all' ), 100 );

			// It is important to have priority higher than 10 to allow users register
			// custom blocks using standard `init` hook.
			add_action( 'init', array( $this, 'register_block' ), 20 );
			add_action( 'init', array( $this, 'register_block_render' ), 20 );
		}
	}

	/**
	 * Display inactive state and disable other post statuses in the list of all blocks.
	 *
	 * @param array   $post_states - Block States.
	 * @param WP_Post $post - Post Object with all post parameters.
	 * @return array
	 */
	public function display_post_states( $post_states, $post ) {
		if ( 'lazyblocks' === $post->post_type ) {
			$post_states = array();

			if ( 'draft' === $post->post_status ) {
				$post_states['lazyblocks-inactive'] = __( 'Inactive', 'lazy-blocks' );
			}
		}

		return $post_states;
	}

	/**
	 * Change the labels of the views in the blocks list.
	 *
	 * @param array $views - list of html links to views.
	 * @return array
	 */
	public function change_activation_views_labels( $views ) {
		if ( isset( $views['draft'] ) ) {
			// Replace the entire draft view with "Inactive" while keeping the count intact.
			$views['draft'] = preg_replace(
				'/^(<a [^>]*>).*?(<span class="count">.*?<\/span>)/',
				'$1' . __( 'Inactive', 'lazy-blocks' ) . ' $2',
				$views['draft']
			);
		}

		if ( isset( $views['publish'] ) ) {
			// Replace the entire publish view with "Active" while keeping the count intact.
			$views['publish'] = preg_replace(
				'/^(<a [^>]*>).*?(<span class="count">.*?<\/span>)/',
				'$1' . __( 'Active', 'lazy-blocks' ) . ' $2',
				$views['publish']
			);
		}

		return $views;
	}

	/**
	 * Normalize post status to draft or publish for 'lazyblocks' post type.
	 * This function ensures that only 'publish' and 'draft' statuses are allowed
	 * for 'lazyblocks' post type, resetting any other status to 'draft'.
	 *
	 * @param int     $post_id - Post ID.
	 * @param WP_Post $post - Post Object with all post parameters.
	 * @return void
	 */
	public function normalize_lazyblocks_post_status( $post_id, $post ) {
		// Skip if this is an autosave.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if (
			'lazyblocks' === $post->post_type &&
			! in_array( $post->post_status, array( 'publish', 'draft', 'auto-draft', 'trash' ), true )
		) {
			// Temporarily remove this function to prevent infinite loops.
			remove_action( 'save_post', array( $this, 'normalize_lazyblocks_post_status' ) );

			// Update the post status to 'draft'.
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				)
			);

			// Re-add this function to continue monitoring post status changes.
			add_action( 'save_post', array( $this, 'normalize_lazyblocks_post_status' ), 20, 2 );
		}
	}

	/**
	 * Register CPT.
	 */
	public function register_post_type() {
		register_post_type(
			'lazyblocks',
			array(
				'labels'                => array(
					'menu_name'     => __( 'Lazy Blocks', 'lazy-blocks' ),
					'name'          => __( 'Blocks', 'lazy-blocks' ),
					'all_items'     => __( 'Blocks', 'lazy-blocks' ),
					'singular_name' => __( 'Block', 'lazy-blocks' ),
					'add_new_item'  => __( 'Add block', 'lazy-blocks' ),
				),
				'public'                => false,
				'has_archive'           => false,
				'show_ui'               => true,

				'rest_controller_class' => 'LazyBlocks_Posts_REST_Controller',

				// adding to custom menu manually.
				'show_in_menu'          => true,
				'show_in_admin_bar'     => true,
				'show_in_rest'          => true,
				// phpcs:ignore
				'menu_icon'         => 'data:image/svg+xml;base64,' . base64_encode( file_get_contents( lazyblocks()->plugin_path() . 'assets/svg/icon-lazyblocks.svg' ) ),
				'menu_position'         => 80,
				'capabilities'          => array(
					'edit_post'          => 'edit_lazyblock',
					'edit_posts'         => 'edit_lazyblocks',
					'edit_others_posts'  => 'edit_other_lazyblocks',
					'publish_posts'      => 'publish_lazyblocks',
					'read_post'          => 'read_lazyblock',
					'read_private_posts' => 'read_private_lazyblocks',
					'delete_posts'       => 'delete_lazyblocks',
					'delete_post'        => 'delete_lazyblock',
				),
				'rewrite'               => true,
				'supports'              => array(
					'title',
					'editor',
					'revisions',
				),
				'template'              => array(
					array(
						'lzb-block-builder/main',
					),
				),
				// we can't use it since blocks didn't inserted in some posts.
				// 'template_lock' => 'all',.
			)
		);
	}

	/**
	 * Remove custom fields support from block builder.
	 * Some plugins adds support for custom fields to all post types, but we don't need it in our block builder.
	 *
	 * @link https://github.com/nk-crew/lazy-blocks/issues/141
	 */
	public function remove_custom_fields_support() {
		remove_post_type_support( 'lazyblocks', 'custom-fields' );
	}

	/**
	 * Allowed blocks for lazyblocks post type.
	 *
	 * @param array  $allowed_block_types - blocks.
	 * @param object $editor_context - editor context.
	 * @return array
	 */
	public function allowed_block_types_all( $allowed_block_types, $editor_context ) {
		if ( empty( $editor_context->post ) || 'lazyblocks' !== $editor_context->post->post_type ) {
			return $allowed_block_types;
		}
		return array( 'lzb-block-builder/main' );
	}

	/**
	 * Get the Lazy Blocks role capability matrix.
	 *
	 * @return array
	 */
	public function get_role_caps_matrix() {
		return array(
			'administrator' => array(
				'edit_lazyblock',
				'edit_lazyblocks',
				'edit_other_lazyblocks',
				'publish_lazyblocks',
				'read_lazyblock',
				'read_private_lazyblocks',
				'delete_lazyblocks',
				'delete_lazyblock',
			),
			'editor'        => array(
				'read_lazyblock',
				'read_private_lazyblocks',
			),
			'author'        => array(
				'read_lazyblock',
				'read_private_lazyblocks',
			),
			'contributor'   => array(
				'read_lazyblock',
				'read_private_lazyblocks',
			),
		);
	}

	/**
	 * Synchronize Lazy Blocks capabilities for built-in roles.
	 *
	 * @return void
	 */
	public function sync_role_caps() {
		foreach ( $this->get_role_caps_matrix() as $role_name => $caps ) {
			$role = get_role( $role_name );

			if ( ! $role ) {
				continue;
			}

			foreach ( $caps as $capability ) {
				$role->add_cap( $capability );
			}
		}
	}

	/**
	 * Add Roles
	 *
	 * @deprecated 5.0.0 Use sync_role_caps().
	 *
	 * @return void
	 */
	public function add_role_caps() {
		LazyBlocks_Deprecations::with_logged_deprecation(
			'function',
			__METHOD__,
			static function () {
				_deprecated_function( self::class . '::add_role_caps', '5.0.0', 'lazyblocks()->blocks()->sync_role_caps()' );
			}
		);
		$this->sync_role_caps();
	}

	/**
	 * Disable month dropdown.
	 *
	 * @param array  $result disabled dropdown or no.
	 * @param object $post_type current post type name.
	 *
	 * @return array
	 */
	public function disable_months_dropdown( $result, $post_type ) {
		return 'lazyblocks' === $post_type ? true : $result;
	}

	/**
	 * Add active/inactive class to row
	 *
	 * @param array $classes Array of post classes.
	 * @param array $classname Additional classes added to the post.
	 * @param int   $post_id The post ID.
	 * @return array
	 */
	public function post_class( $classes, $classname, $post_id ) {
		if ( ! is_admin() ) {
			return $classes;
		}

		if ( get_post_type( $post_id ) === 'lazyblocks' ) {
			$classes[] = get_post_status( $post_id ) === 'publish' ? 'lazyblocks-row-active' : 'lazyblocks-row-inactive';
		}

		return $classes;
	}

	/**
	 * Returns the admin URL for the current post type edit page.
	 *
	 * @param   array $params Extra URL params.
	 * @return  string
	 */
	public function get_admin_url( $params = array() ) {
		if ( ! isset( $params['paged'] ) && isset( $_GET['paged'] ) ) {
			$params['paged'] = intval( $_GET['paged'] );
		}

		return add_query_arg( $params, admin_url( 'edit.php?post_type=lazyblocks' ) );
	}

	/**
	 * Add featured image in lazyblocks list
	 *
	 * @param array  $actions actions for posts.
	 * @param object $post current post data.
	 *
	 * @return array
	 */
	public function post_row_actions( $actions = array(), $post = null ) {
		if ( ! $post || 'lazyblocks' !== $post->post_type ) {
			return $actions;
		}

		// remove quick edit link.
		if ( isset( $actions['inline hide-if-no-js'] ) ) {
			unset( $actions['inline hide-if-no-js'] );
		}

		// add duplicate and export link.
		$actions = array_merge(
			array_slice( $actions, 0, 1 ),
			array(
				'duplicate' => sprintf(
					'<a href="%1$s" aria-label="%2$s">%3$s</a>',
					$this->get_admin_url(
						array(
							'lazyblocks_duplicate_block' => intval( $post->ID ),
							'lazyblocks_duplicate_block_nonce' => wp_create_nonce( 'lzb-duplicate-block-nonce' ),
						)
					),
					sprintf(
						// translators: %1$ - post title.
						esc_attr__( 'Duplicate “%1$s”', 'lazy-blocks' ),
						get_the_title( $post->ID )
					),
					esc_html__( 'Duplicate', 'lazy-blocks' )
				),
				'export' => sprintf(
					'<a href="%1$s" aria-label="%2$s">%3$s</a>',
					$this->get_admin_url(
						array(
							'lazyblocks_export_block' => intval( $post->ID ),
							'lazyblocks_export_nonce' => wp_create_nonce( 'lzb-export-blocks-nonce' ),
						)
					),
					sprintf(
						// translators: %1$ - post title.
						esc_attr__( 'Export “%1$s” as JSON', 'lazy-blocks' ),
						get_the_title( $post->ID )
					),
					esc_html__( 'Export JSON', 'lazy-blocks' )
				),
				'activate' => sprintf(
					'<a href="%1$s" aria-label="%2$s" class="%3$s">%4$s</a>',
					$this->get_admin_url(
						array(
							( 'publish' === $post->post_status ? 'lazyblocks_deactivate_block' : 'lazyblocks_activate_block' ) => intval( $post->ID ),
							'lazyblocks_activate_block_nonce' => wp_create_nonce( 'lzb-activate-block-nonce' ),
						)
					),
					sprintf(
						// translators: %1$ - post title.
						'publish' === $post->post_status ? esc_attr__( 'Deactivate “%1$s”', 'lazy-blocks' ) : esc_attr__( 'Activate “%1$s”', 'lazy-blocks' ),
						get_the_title( $post->ID )
					),
					'publish' === $post->post_status ? 'lazyblocks-deactivate-block' : 'lazyblocks-activate-block',
					'publish' === $post->post_status ? esc_html__( 'Deactivate', 'lazy-blocks' ) : esc_html__( 'Activate', 'lazy-blocks' )
				),
			),
			array_slice( $actions, 1 )
		);

		return $actions;
	}

	/**
	 * Bulk actions.
	 *
	 * @param array $actions bulk actions for posts.
	 *
	 * @return array
	 */
	public function bulk_actions_edit( $actions = array() ) {
		unset( $actions['edit'] );

		$actions['export'] = esc_html__( 'Export JSON', 'lazy-blocks' );

		$actions['activate'] = esc_html__( 'Activate', 'lazy-blocks' );

		$actions['deactivate'] = esc_html__( 'Deactivate', 'lazy-blocks' );

		return $actions;
	}

	/**
	 * Prepare to bulk export, activate or deactivate blocks.
	 *
	 * @param string $redirect redirect url after export or activate/deactivate blocks.
	 * @param string $action action name.
	 * @param array  $post_ids post ids for export, activate or deactivate blocks.
	 *
	 * @return string
	 */
	public function handle_bulk_actions_edit( $redirect, $action, $post_ids ) {
		if ( 'export' === $action ) {
			lazyblocks()->tools()->export_json( $post_ids, 'blocks' );
		}

		if ( 'activate' === $action ) {
			lazyblocks()->tools()->activate( $post_ids );
		}

		if ( 'deactivate' === $action ) {
			lazyblocks()->tools()->deactivate( $post_ids );
		}

		return $redirect;
	}

	/**
	 * Add featured image in lazyblocks list
	 *
	 * @param array $columns columns of the table.
	 *
	 * @return array
	 */
	public function manage_posts_columns( $columns = array() ) {
		$columns = array(
			'cb'                          => $columns['cb'],
			'lazyblocks_post_icon'        => esc_html__( 'Icon', 'lazy-blocks' ),
			'title'                       => $columns['title'],
			'lazyblocks_post_slug'        => esc_html__( 'Slug', 'lazy-blocks' ),
			'lazyblocks_post_category'    => esc_html__( 'Category', 'lazy-blocks' ),
			'lazyblocks_post_description' => esc_html__( 'Description', 'lazy-blocks' ),
		);

		return $columns;
	}

	/**
	 * Add thumb to the column
	 *
	 * @param bool $column_name column name.
	 */
	public function manage_posts_custom_column( $column_name = false ) {
		global $post;

		if ( 'lazyblocks_post_icon' === $column_name ) {
			$icon      = $this->prepare_block_icon( $this->get_meta_value_by_id( 'lazyblocks_icon' ) );
			$admin_url = get_edit_post_link( $post->ID );

			echo '<a class="lzb-admin-block-icon" href="' . esc_url( $admin_url ) . '">';

			if ( $icon && strpos( $icon, 'dashicons' ) === 0 ) {
				echo '<span class="dashicons ' . esc_attr( $icon ) . '"></span>';
			} elseif ( $icon ) {
				// XSS:OK - this variable is already escaped in the `prepare_block_icon` function.
				echo $icon;
			}

			echo '</a>';
		}

		if ( 'lazyblocks_post_slug' === $column_name ) {
			$slug = $this->get_meta_value_by_id( 'lazyblocks_slug' );

			if ( $slug ) {
				$namespace  = 'lazyblock';
				$slug_value = $slug;

				if ( strpos( $slug_value, '/' ) ) {
					$namespace  = explode( '/', $slug_value )[0];
					$slug_value = explode( '/', $slug_value )[1];
				}

				echo '<code class="lzb-admin-block-slug">' . esc_html( $namespace ) . '/' . esc_html( $slug_value ) . '</code>';
			} else {
				echo '&#8212;';
			}
		}

		if ( 'lazyblocks_post_category' === $column_name ) {
			$category = $this->get_meta_value_by_id( 'lazyblocks_category' );
			if ( $category ) {
				$gutenberg_categories = get_block_categories( $post );

				foreach ( $gutenberg_categories as $cat ) {
					if ( $cat['slug'] === $category ) {
						$category = $cat['title'];
						break;
					}
				}

				echo esc_html( $category );
			}
		}

		if ( 'lazyblocks_post_description' === $column_name ) {
			$description = $this->get_meta_value_by_id( 'lazyblocks_description' );
			echo wp_kses_post( $description );
		}
	}

	/**
	 * Default block data.
	 *
	 * @var array
	 */
	private $block_defaults = array(
		'lazyblocks_controls'                        => array(),

		'lazyblocks_slug'                            => '',
		'lazyblocks_icon'                            => '',
		'lazyblocks_description'                     => '',
		'lazyblocks_keywords'                        => '',
		'lazyblocks_category'                        => 'text',

		'lazyblocks_code_show_preview'               => 'always',
		'lazyblocks_code_single_output'              => 'false',
		'lazyblocks_code_output_method'              => 'html',

		'lazyblocks_code_editor_html'                => '',
		'lazyblocks_code_editor_callback'            => '',
		'lazyblocks_code_frontend_html'              => '',
		'lazyblocks_code_frontend_callback'          => '',

		'lazyblocks_style_block'                     => '',
		'lazyblocks_style_editor'                    => '',

		'lazyblocks_script_view'                     => '',

		'lazyblocks_styles'                          => array(),

		'lazyblocks_supports_color'                  => 'false',
		'lazyblocks_supports_typography'             => 'false',
		'lazyblocks_supports_spacing'                => 'false',
		'lazyblocks_supports_dimensions'             => 'false',
		'lazyblocks_supports_shadow'                 => 'false',
		'lazyblocks_supports_border'                 => 'false',
		'lazyblocks_supports_background'             => 'false',
		'lazyblocks_supports_filter'                 => 'false',
		'lazyblocks_supports_position'               => 'false',
		'lazyblocks_supports_interactivity'          => 'false',
		'lazyblocks_supports_layout'                 => 'false',
		'lazyblocks_supports_align'                  => array( 'wide', 'full' ),
		'lazyblocks_supports_anchor'                 => 'false',
		'lazyblocks_supports_classname'              => 'true',
		'lazyblocks_supports_multiple'               => 'true',
		'lazyblocks_supports_inserter'               => 'true',
		'lazyblocks_supports_reusable'               => 'true',
		'lazyblocks_supports_lock'                   => 'true',
		'lazyblocks_supports_html'                   => 'false',

		// Ghost Kit Extensions.
		'lazyblocks_supports_ghostkit_effects'       => 'false',
		'lazyblocks_supports_ghostkit_position'      => 'false',
		'lazyblocks_supports_ghostkit_spacings'      => 'false',
		'lazyblocks_supports_ghostkit_frame'         => 'false',
		'lazyblocks_supports_ghostkit_transform'     => 'false',
		'lazyblocks_supports_ghostkit_custom_css'    => 'false',
		'lazyblocks_supports_ghostkit_display'       => 'false',
		'lazyblocks_supports_ghostkit_attributes'    => 'false',

		'lazyblocks_condition_post_types'            => '',
	);

	/**
	 * Return default block data.
	 *
	 * @return array
	 */
	public function get_block_defaults() {
		return apply_filters( 'lzb/block_defaults', $this->block_defaults );
	}

	/**
	 * Get metabox value by name.
	 *
	 * @param string $name - meta name.
	 * @param mixed  $result - result of stored attribute.
	 *
	 * @return mixed
	 */
	private function get_meta_value( $name, $result ) {
		$defaults = $this->get_block_defaults();
		$default  = null;

		if ( isset( $defaults[ $name ] ) ) {
			$default = $defaults[ $name ];
		}

		if ( '' === $result && null !== $default ) {
			$result = $default;
		}

		if ( in_array( $name, self::UNFILTERED_BLOCK_META_KEYS, true ) || in_array( $name, array( 'lazyblocks_style_block', 'lazyblocks_style_editor' ), true ) ) {
			return $result;
		}

		if ( 'true' === $result ) {
			$result = true;
		} elseif ( 'false' === $result ) {
			$result = false;
		}

		return $result;
	}

	/**
	 * Get metabox value by name and post id.
	 *
	 * @param string      $name - meta name.
	 * @param int|boolean $id - post id.
	 * @return mixed
	 */
	private function get_meta_value_by_id( $name, $id = false ) {
		if ( ! $id ) {
			global $post;
			$id = $post->ID;
		}

		$result = get_post_meta( $id, $name, true );

		return $this->get_meta_value( $name, $result );
	}

	/**
	 * Get metabox value by name and block data.
	 *
	 * @param string $name - meta name.
	 * @param array  $block_data - supplied block data.
	 *
	 * @return mixed
	 */
	private function get_meta_value_by_block( $name, $block_data ) {
		$result = $block_data[ $name ] ?? null;

		return $this->get_meta_value( $name, $result );
	}

	/**
	 * Sanitize block slug name.
	 * Keep only alpha and numbers.
	 * Make it lowercase.
	 *
	 * Support also slugs with namespaces like:
	 * lazyblock/my-block
	 *
	 * @param string $slug - slug name.
	 *
	 * @return string
	 */
	public function sanitize_slug( $slug ) {
		// Split by namespace separator.
		$parts = explode( '/', $slug );

		// Sanitize each part.
		$sanitized_parts = array_map(
			function ( $part ) {
				return strtolower( preg_replace( '/[^a-zA-Z0-9\-]+/', '', $part ) );
			},
			$parts
		);

		// If we have 2 parts, join them with '/'.
		if ( count( $parts ) === 2 ) {
			return implode( '/', $sanitized_parts );
		}

		// Otherwise return just the sanitized string.
		return $sanitized_parts[0];
	}

	/**
	 * Returns true if the current user is allowed to save unfiltered HTML.
	 *
	 * @return bool
	 */
	public function is_allowed_unfiltered_html() {
		$allow_unfiltered_html = current_user_can( 'unfiltered_html' );

		return apply_filters( 'lzb/allow_unfiltered_html', $allow_unfiltered_html );
	}

	/**
	 * Block meta keys that only users allowed to post unfiltered HTML may write.
	 *
	 * @return array
	 */
	public function get_unfiltered_block_meta_keys() {
		return apply_filters( 'lzb/unfiltered_block_meta_keys', self::UNFILTERED_BLOCK_META_KEYS );
	}

	/**
	 * Whether a new value switches a block to or from PHP output, which takes the right to block code.
	 *
	 * @param string $meta   Meta key.
	 * @param mixed  $stored Stored value.
	 * @param mixed  $value  New value.
	 * @return bool
	 */
	public function is_php_output_switch( $meta, $stored, $value ) {
		return 'lazyblocks_code_output_method' === $meta && ( 'php' === $stored ) !== ( 'php' === $value );
	}

	/**
	 * Prevent unsafe block code fields from being written outside save_meta_boxes().
	 *
	 * WordPress XML-RPC and custom fields can write post meta directly, bypassing
	 * the block builder REST endpoint where these fields are normally checked.
	 *
	 * @param null|bool $check      Whether to short-circuit the metadata update.
	 * @param int       $object_id  Post ID.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value Metadata value to store.
	 * @param mixed     $_meta_arg  Unique flag for add_post_metadata or previous value for update_post_metadata.
	 *
	 * @return null|bool
	 */
	public function guard_unfiltered_block_meta( $check, $object_id, $meta_key, $meta_value, $_meta_arg ) {
		unset( $_meta_arg );

		$is_code = in_array( $meta_key, $this->get_unfiltered_block_meta_keys(), true );
		if ( ! $is_code && 'lazyblocks_code_output_method' !== $meta_key ) {
			return $check;
		}

		if ( 'lazyblocks' !== get_post_type( $object_id ) ) {
			return $check;
		}

		if ( ! $is_code && ! $this->is_php_output_switch( $meta_key, get_post_meta( $object_id, $meta_key, true ), $meta_value ) ) {
			return $check;
		}

		if ( ! $this->is_allowed_unfiltered_html() ) {
			return false;
		}

		return $check;
	}

	/**
	 * Apply the same rule when WordPress updates a custom field by its ID.
	 *
	 * @param null|bool    $check      Whether to short-circuit the metadata update.
	 * @param int          $meta_id    Meta ID.
	 * @param mixed        $meta_value Metadata value to store.
	 * @param string|false $meta_key   New meta key, or false to keep it.
	 *
	 * @return null|bool
	 */
	public function guard_unfiltered_block_meta_by_id( $check, $meta_id, $meta_value, $meta_key ) {
		$meta = get_metadata_by_mid( 'post', $meta_id );

		return $meta ? $this->guard_unfiltered_block_meta( $check, $meta->post_id, false === $meta_key ? $meta->meta_key : $meta_key, $meta_value, null ) : $check;
	}

	/**
	 * Sanitize submitted metadata before combining it with stored values.
	 *
	 * @param array $data Unslashed submitted block meta.
	 * @return array
	 */
	public function sanitize_submitted_block_data( $data ) {
		if ( $this->is_allowed_unfiltered_html() ) {
			return $data;
		}

		$data = array_diff_key( $data, array_flip( self::UNFILTERED_BLOCK_META_KEYS ) );
		foreach ( $data as $key => $value ) {
			if ( ! in_array( $key, array( 'lazyblocks_icon', 'lazyblocks_style_editor', 'lazyblocks_style_block' ), true ) ) {
				$data[ $key ] = map_deep( $value, static fn ( $item ) => is_string( $item ) ? wp_kses_post( $item ) : $item );
			}
		}

		return $data;
	}

	/**
	 * Filter block meta before a write.
	 *
	 * @param int    $post_id Destination post ID.
	 * @param array  $data    Proposed block meta.
	 * @param string $source  Source of the write.
	 * @param array  $row_indexes Meta value indexes by key when duplicating multiple rows.
	 * @return array
	 */
	public function filter_block_data_before_write( $post_id, $data, $source, $row_indexes = array() ) {
		if ( ! has_filter( 'lzb/block_data_before_write' ) ) {
			return $data;
		}

		$stored = array();
		if ( $post_id ) {
			foreach ( array_intersect_key( get_post_meta( $post_id ), $this->get_block_defaults() ) as $key => $values ) {
				$row = $row_indexes[ $key ] ?? 0;
				if ( isset( $values[ $row ] ) ) {
					$stored[ $key ] = maybe_unserialize( $values[ $row ] );
				}
			}
		}

		/**
		 * Filters the proposed block meta before it is stored.
		 *
		 * @since 5.0.0
		 *
		 * @param array $data    Proposed block meta with prefixed keys and unslashed values.
		 * @param array $stored  Stored destination block meta with prefixed keys and unslashed values.
		 * @param array $context Write source and destination post ID, or 0 before creation.
		 */
		return apply_filters(
			'lzb/block_data_before_write',
			$data,
			$stored,
			array(
				'source'  => $source,
				'post_id' => $post_id,
			)
		);
	}

	/**
	 * Save Format metabox
	 *
	 * A setting missing from the submitted data keeps its stored value, and an empty value clears
	 * it. A setting that the `lzb/block_data_before_write` filter removes is cleared too.
	 *
	 * @param int         $post_id The post ID.
	 * @param array       $data    Metaboxes data for save.
	 * @param string|null $source  Write source, or null if the data is complete and already filtered.
	 * @return array The filtered proposal.
	 */
	public function save_meta_boxes( $post_id, $data, $source = 'direct' ) {
		$submitted = $data;

		if ( null !== $source ) {
			$data = $this->filter_block_data_before_write( $post_id, $this->sanitize_submitted_block_data( $data ), $source );
		}

		// WordPress saves a revision with the post, before its settings change. Without the first call, a
		// block whose revisions hold no settings yet would lose the state it had before this save.
		$is_update = metadata_exists( 'post', $post_id, 'lazyblocks_slug' );
		if ( $is_update ) {
			wp_save_post_revision( $post_id );
		}

		foreach ( $this->get_block_defaults() as $meta => $default ) {
			if ( null !== $source && ! array_key_exists( $meta, $submitted ) && ! array_key_exists( $meta, $data ) ) {
				// A block without a slug gets one from its title.
				if ( 'lazyblocks_slug' !== $meta || '' !== get_post_meta( $post_id, $meta, true ) ) {
					continue;
				}
			}

			$new_meta_value = $this->prepare_block_meta_value( $post_id, $meta, $data[ $meta ] ?? null );
			if ( null === $new_meta_value ) {
				continue;
			}

			/* Get the meta value of the custom field key. */
			$meta_value = get_post_meta( $post_id, $meta, true );

			$meta_value_to_check     = $meta_value;
			$new_meta_value_to_check = wp_unslash( $new_meta_value );

			if ( is_array( $meta_value_to_check ) ) {
				$meta_value_to_check = wp_json_encode( $meta_value_to_check );
			}
			if ( is_array( $new_meta_value_to_check ) ) {
				$new_meta_value_to_check = wp_json_encode( $new_meta_value_to_check );
			}

			/* If the new meta value does not match the old value, update it. */
			if ( '' !== $new_meta_value_to_check && $new_meta_value_to_check !== $meta_value_to_check ) {
				update_post_meta( $post_id, $meta, $new_meta_value );

				/* If there is no new meta value but an old value exists, delete it. */
			} elseif ( '' === $new_meta_value_to_check && '' !== $meta_value_to_check ) {
				delete_post_meta( $post_id, $meta );
			}
		}

		if ( $is_update ) {
			wp_save_post_revision( $post_id );
		}

		return $data;
	}

	/**
	 * Prepare a slashed block meta value for storage.
	 *
	 * @param int    $post_id Destination post ID.
	 * @param string $meta    Block meta key.
	 * @param mixed  $value   Unslashed value.
	 * @return mixed|null Slashed value, or null if the write is disallowed.
	 */
	public function prepare_block_meta_value( $post_id, $meta, $value ) {
		if (
			( in_array( $meta, self::UNFILTERED_BLOCK_META_KEYS, true ) || $this->is_php_output_switch( $meta, get_post_meta( $post_id, $meta, true ), $value ) ) &&
			! $this->is_allowed_unfiltered_html()
		) {
			return null;
		}

		if ( is_bool( $value ) ) {
			$value = $value ? 'true' : 'false';
		}
		$new_meta_value = wp_slash( $value ?? '' );

		// keep only alpha and numbers in slug.
		if ( 'lazyblocks_slug' === $meta ) {
			$new_meta_value = $this->sanitize_slug( $new_meta_value );

			// generate slug from title.
			if ( ! $new_meta_value ) {
				$new_meta_value = get_the_title( $post_id );
				$new_meta_value = $this->sanitize_slug( $new_meta_value );
			}

			// if no slug available.
			if ( ! $new_meta_value ) {
				$new_meta_value = 'no-slug';
			}
		}

		return $new_meta_value;
	}

	/**
	 * Get metabox data
	 *
	 * @param int $post_id The post ID.
	 *
	 * @return array|null
	 */
	public function get_meta_boxes( $post_id ) {
		$defaults    = $this->get_block_defaults();
		$result_meta = array();

		foreach ( $defaults as $meta => $default ) {
			$result_meta[ $meta ] = $this->get_meta_value_by_id( $meta, $post_id );
		}

		return $result_meta;
	}

	/**
	 * Blocks list.
	 *
	 * @var array|null
	 */
	private $blocks = null;

	/**
	 * Blocks list added by user using add_blocks method.
	 *
	 * @var null
	 */
	private $user_blocks = null;

	/**
	 * Prepared blocks list cache for the current request.
	 *
	 * @var array
	 */
	private $blocks_result_cache = array();

	/**
	 * Bumped every time $blocks_result_cache is cleared.
	 *
	 * @var int
	 */
	private $blocks_result_cache_generation = 0;

	/**
	 * Add block.
	 *
	 * @param array $data - block data.
	 */
	public function add_block( $data ) {
		if ( null === $this->user_blocks ) {
			$this->user_blocks = array();
		}

		$this->user_blocks[] = apply_filters( 'lzb/add_user_block', $data );
		$this->clear_blocks_result_cache();
	}

	/**
	 * Compare block titles in the default order of the admin lists.
	 *
	 * @param string $title_a First title.
	 * @param string $title_b Second title.
	 * @param string $key_a First storage key.
	 * @param string $key_b Second storage key.
	 * @return int
	 */
	public static function compare_admin_block_titles( $title_a, $title_b, $key_a, $key_b ) {
		$order = strnatcasecmp( $title_a, $title_b );
		return 0 !== $order ? $order : strcmp( $key_a, $key_b );
	}

	/**
	 * Remove block.
	 *
	 * @param string $block_slug - block slug.
	 */
	public function remove_block( $block_slug ) {
		if ( is_array( $this->user_blocks ) ) {
			foreach ( $this->user_blocks as $k => $val ) {
				if ( isset( $val['slug'] ) && $val['slug'] === $block_slug ) {
					unset( $this->user_blocks[ $k ] );
					$this->clear_blocks_result_cache();
				}
			}
		}
	}

	/**
	 * Prepare block controls by adding defaults.
	 * A control of an unregistered type gets the defaults of the Undefined control.
	 *
	 * @param array $controls - block controls.
	 * @param array $all_controls - all registered controls.
	 *
	 * @return array
	 */
	public function prepare_block_controls( $controls, $all_controls ) {
		$result = array();

		foreach ( (array) $controls as $k => $control ) {
			if ( ! isset( $control['type'] ) ) {
				continue;
			}

			$control_data = $all_controls[ $control['type'] ] ?? $all_controls['undefined'] ?? null;

			if ( isset( $control_data['attributes'] ) ) {
				$result[ $k ] = array_merge( $control_data['attributes'], $control );
			}
		}

		return $result;
	}

	/**
	 * Convert block format.
	 *
	 * @param array $block_data - block data.
	 */
	public function marshal_block_data( $block_data ) {
		$all_controls = lazyblocks()->controls()->get_controls();
		return $this->marshal_block_data_with_controls( null, null, $block_data, $all_controls );
	}

	/**
	 * Summary of prepare_block_icon
	 *
	 * @param string $icon - icon string.
	 *
	 * @return string
	 */
	public function prepare_block_icon( $icon ) {
		// add default icon.
		if ( ! $icon ) {
			// Use cached default icon to avoid repeated file reads.
			if ( null === self::$default_icon ) {
				// phpcs:ignore
				self::$default_icon = file_get_contents( lazyblocks()->plugin_path() . 'assets/svg/icon-lazyblocks.svg' );
				self::$default_icon = str_replace( 'fill="white"', 'fill="currentColor"', self::$default_icon );
			}
			$icon = self::$default_icon;
		}

		if ( $icon && strpos( $icon, 'dashicons' ) === 0 ) {
			$icon = esc_attr( str_replace( 'dashicons-', 'dashicons dashicons-', $icon ) );
		} elseif ( $icon ) {
			$icon = wp_kses( $icon, $this->kses_svg );
		}

		return $icon;
	}

	/**
	 * Convert block format.
	 *
	 * @param int    $id - registered block id.
	 * @param string $post_title - registered block post title.
	 * @param array  $block_data - block data.
	 * @param array  $all_controls - control data.
	 */
	public function marshal_block_data_with_controls( $id = null, $post_title = null, $block_data = null, $all_controls = null ) {
		$get_meta_value = function ( $name ) use ( $id, $block_data ) {
			// Get post meta data.
			if ( $id ) {
				return $this->get_meta_value_by_id( $name, $id );

				// Get provided block data.
			} elseif ( $block_data ) {
				return $this->get_meta_value_by_block( $name, $block_data );

				// Get defaults.
			} else {
				return $this->get_meta_value( $name, '' );
			}
		};

		$icon = $this->prepare_block_icon( $get_meta_value( 'lazyblocks_icon' ) );

		$keywords = esc_attr( $get_meta_value( 'lazyblocks_keywords' ) );
		if ( $keywords ) {
			$keywords = explode( ',', $keywords );
		} else {
			$keywords = array();
		}

		// prepare default control data.
		$controls = $this->prepare_block_controls( $get_meta_value( 'lazyblocks_controls' ), $all_controls );

		$align = $get_meta_value( 'lazyblocks_supports_align' );

		if ( ! is_bool( $align ) ) {
			$align          = (array) $align;
			$align_none_key = array_search( 'none', $align, true );

			if ( false !== $align_none_key ) {
				unset( $align[ $align_none_key ] );
			}
		}

		$styles = (array) $get_meta_value( 'lazyblocks_styles' );

		// Prepare supports.
		$supports = array(
			'customClassName' => $get_meta_value( 'lazyblocks_supports_classname' ),
			'anchor'          => $get_meta_value( 'lazyblocks_supports_anchor' ),
			'html'            => $get_meta_value( 'lazyblocks_supports_html' ),
			'multiple'        => $get_meta_value( 'lazyblocks_supports_multiple' ),
			'inserter'        => $get_meta_value( 'lazyblocks_supports_inserter' ),
			'reusable'        => $get_meta_value( 'lazyblocks_supports_reusable' ),
			'color'           => $get_meta_value( 'lazyblocks_supports_color' ),
			'layout'          => $get_meta_value( 'lazyblocks_supports_layout' ),
			'shadow'          => $get_meta_value( 'lazyblocks_supports_shadow' ),
			'spacing'         => $get_meta_value( 'lazyblocks_supports_spacing' ),
			'dimensions'      => $get_meta_value( 'lazyblocks_supports_dimensions' ),
			'border'          => $get_meta_value( 'lazyblocks_supports_border' ),
			'background'      => $get_meta_value( 'lazyblocks_supports_background' ),
			'filter'          => $get_meta_value( 'lazyblocks_supports_filter' ),
			'position'        => $get_meta_value( 'lazyblocks_supports_position' ),
			'interactivity'   => $get_meta_value( 'lazyblocks_supports_interactivity' ),
			'typography'      => ( function () use ( $get_meta_value ) {
				$typography = $get_meta_value( 'lazyblocks_supports_typography' );

				if ( is_array( $typography ) ) {
					$experimental_map = array(
						'fontFamily'     => '__experimentalFontFamily',
						'textDecoration' => '__experimentalTextDecoration',
						'fontStyle'      => '__experimentalFontStyle',
						'fontWeight'     => '__experimentalFontWeight',
						'letterSpacing'  => '__experimentalLetterSpacing',
						'textTransform'  => '__experimentalTextTransform',
						'writingMode'    => '__experimentalWritingMode',
					);

					foreach ( $experimental_map as $old_key => $new_key ) {
						if ( isset( $typography[ $old_key ] ) ) {
							$typography[ $new_key ] = $typography[ $old_key ];
						}
					}
				}

				return $typography;
			} )(),
			'lock'            => $get_meta_value( 'lazyblocks_supports_lock' ),
			'align'           => $align,
			'ghostkit'        => array(
				'effects'    => $get_meta_value( 'lazyblocks_supports_ghostkit_effects' ) || $get_meta_value( 'lazyblocks_supports_ghostkit_scroll_reveal' ) || false,
				'position'   => $get_meta_value( 'lazyblocks_supports_ghostkit_position' ) || false,
				'spacings'   => $get_meta_value( 'lazyblocks_supports_ghostkit_spacings' ) || false,
				'frame'      => $get_meta_value( 'lazyblocks_supports_ghostkit_frame' ) || false,
				'transform'  => $get_meta_value( 'lazyblocks_supports_ghostkit_transform' ) || false,
				'customCSS'  => $get_meta_value( 'lazyblocks_supports_ghostkit_custom_css' ) || false,
				'display'    => $get_meta_value( 'lazyblocks_supports_ghostkit_display' ) || false,
				'attributes' => $get_meta_value( 'lazyblocks_supports_ghostkit_attributes' ) || false,
			),
		);

		// Core reads border support only from this experimental key. `border` stays for export/import round trips.
		$supports['__experimentalBorder'] = $supports['border'];

		$slug = esc_html( $get_meta_value( 'lazyblocks_slug' ) );
		if ( ! str_contains( $slug, '/' ) ) {
			$slug = 'lazyblock/' . $slug;
		}

		return apply_filters(
			'lzb/block_data',
			array(
				'id'             => $id,
				'title'          => $post_title,
				'icon'           => $icon,
				'keywords'       => $keywords,
				'slug'           => $slug,
				'description'    => $get_meta_value( 'lazyblocks_description' ),
				'category'       => $this->sanitize_slug( esc_html( $get_meta_value( 'lazyblocks_category' ) ) ),
				'category_label' => esc_html( $get_meta_value( 'lazyblocks_category' ) ),
				'supports'       => $supports,
				'controls'       => $controls,
				'code'           => array(
					'output_method'     => $get_meta_value( 'lazyblocks_code_output_method' ),
					'editor_html'       => $get_meta_value( 'lazyblocks_code_editor_html' ),
					'editor_callback'   => '',
					'frontend_html'     => $get_meta_value( 'lazyblocks_code_frontend_html' ),
					'frontend_callback' => '',
					'show_preview'      => $get_meta_value( 'lazyblocks_code_show_preview' ),
					'single_output'     => $get_meta_value( 'lazyblocks_code_single_output' ),
				),
				'style'          => array(
					'block'  => $get_meta_value( 'lazyblocks_style_block' ),
					'editor' => $get_meta_value( 'lazyblocks_style_editor' ),
				),
				'script'         => array(
					'view' => $get_meta_value( 'lazyblocks_script_view' ),
				),
				'styles'         => $styles,
				'condition'      => $get_meta_value( 'lazyblocks_condition_post_types' ) ? $get_meta_value( 'lazyblocks_condition_post_types' ) : array(),
				'edit_url'       => get_edit_post_link( $id ),
			),
			$get_meta_value
		);
	}

	/**
	 * Get all blocks array.
	 *
	 * The `lzb/get_blocks` filter, and the sanitize filters its callback applies, run once per
	 * request for each ($db_only, $keep_duplicates) pair; the filtered list is what later
	 * calls return, whether callbacks were added or removed since. add_block(), remove_block(),
	 * $no_cache and clear_blocks_cache() make the filter run again.
	 *
	 * @param bool $db_only - get blocks from database only.
	 * @param bool $no_cache - get blocks without cache.
	 * @param bool $keep_duplicates - get blocks with same slugs.
	 *
	 * @return array|null
	 */
	public function get_blocks( $db_only = false, $no_cache = false, $keep_duplicates = false ) {
		if ( $no_cache ) {
			$this->clear_blocks_result_cache();
		}

		$result_cache_key = $this->get_blocks_result_cache_key( $db_only, $keep_duplicates );

		if ( ! $no_cache && isset( $this->blocks_result_cache[ $result_cache_key ] ) ) {
			return $this->blocks_result_cache[ $result_cache_key ];
		}

		// fetch blocks.
		if ( null === $this->blocks || $no_cache ) {
			// The key is read once: a list read before another request changes a block
			// must not be stored as the list after that change.
			$cache_key = $no_cache ? '' : $this->get_cache_key();

			// Try to get blocks from transient cache first.
			if ( ! $no_cache ) {
				$cached_blocks = get_transient( $cache_key );

				if ( false !== $cached_blocks && is_array( $cached_blocks ) ) {
					$this->blocks = $this->add_edit_urls( $cached_blocks );
				}
			}

			// If no cache or cache miss, fetch from database.
			if ( null === $this->blocks || empty( $this->blocks ) || $no_cache ) {
				$this->blocks = array();

				// get all lazyblocks post types.
				// Don't use WP_Query on the admin side https://core.trac.wordpress.org/ticket/18408 .
				$all_blocks = get_posts(
					array(
						'post_type'      => 'lazyblocks',
						// phpcs:ignore
						'posts_per_page' => -1,
						'showposts'      => -1,
						'paged'          => -1,
					)
				);

				$all_controls = lazyblocks()->controls()->get_controls();

				foreach ( $all_blocks as $block ) {
					$this->blocks[] = $this->marshal_block_data_with_controls( $block->ID, $block->post_title, null, $all_controls );
				}

				// Cache the DB blocks.
				// Default expiration is 1 day (86400 seconds).
				$cache_expiration = apply_filters( 'lzb/cache_expiration', DAY_IN_SECONDS );

				if ( $cache_expiration > 0 && ! $no_cache ) {
					set_transient( $cache_key, $this->remove_edit_urls( $this->blocks ), $cache_expiration );
				}
			}
		}

		$result = $this->blocks;

		if ( ! $db_only && $this->user_blocks ) {
			$all_user_blocks = $this->user_blocks;
			$all_controls    = lazyblocks()->controls()->get_controls();

			foreach ( $all_user_blocks as $block ) {
				$user_block = array_merge( $this->marshal_block_data_with_controls(), $block );

				$user_block['controls'] = $this->prepare_block_controls( $user_block['controls'], $all_controls );

				$result[] = $user_block;
			}
		}

		if ( ! $db_only ) {
			$result = array_merge( $result, lazyblocks()->file_blocks()->get_runtime_blocks() );
		}

		// unique only.
		if ( ! $keep_duplicates ) {
			$unique_result = array();
			$slug_array    = array();

			foreach ( $result as $item ) {
				if ( ! in_array( $item['slug'], $slug_array, true ) ) {
					$slug_array[]    = $item['slug'];
					$unique_result[] = $item;
				}
			}

			$result = $unique_result;
		}

		$generation = $this->blocks_result_cache_generation;

		$result = apply_filters( 'lzb/get_blocks', $result );

		// A callback that adds or removes blocks clears the cache, and what it stored after
		// that is fresher than this list.
		if ( ! $no_cache && $generation === $this->blocks_result_cache_generation ) {
			$this->blocks_result_cache[ $result_cache_key ] = $result;
		}

		return $result;
	}

	/**
	 * Remove the edit links that depend on the current user, because all users share the cached list.
	 *
	 * @param array $blocks - blocks list.
	 *
	 * @return array
	 */
	private function remove_edit_urls( $blocks ) {
		foreach ( $blocks as &$block ) {
			// A link changed by the `lzb/block_data` filter stays.
			if ( ! empty( $block['id'] ) && array_key_exists( 'edit_url', $block ) && get_edit_post_link( $block['id'] ) === $block['edit_url'] ) {
				unset( $block['edit_url'] );
			}
		}

		return $blocks;
	}

	/**
	 * Add the edit links of the current user to a cached list.
	 *
	 * @param array $blocks - blocks list.
	 *
	 * @return array
	 */
	private function add_edit_urls( $blocks ) {
		$can_have_url = is_user_logged_in();

		if ( $can_have_url ) {
			// One query for all blocks instead of one for each link.
			_prime_post_caches( array_filter( array_column( $blocks, 'id' ) ), false, false );
		}

		foreach ( $blocks as &$block ) {
			if ( ! empty( $block['id'] ) && ! array_key_exists( 'edit_url', $block ) ) {
				$block['edit_url'] = $can_have_url ? get_edit_post_link( $block['id'] ) : null;
			}
		}

		return $blocks;
	}

	/**
	 * Get the request cache key for prepared get_blocks() results.
	 *
	 * @param bool $db_only - get blocks from database only.
	 * @param bool $keep_duplicates - get blocks with same slugs.
	 *
	 * @return string
	 */
	private function get_blocks_result_cache_key( $db_only, $keep_duplicates ) {
		return ( $db_only ? 'db' : 'all' ) . ':' . ( $keep_duplicates ? 'duplicates' : 'unique' );
	}

	/**
	 * Clear prepared blocks list cache for the current request.
	 */
	public function clear_blocks_result_cache() {
		$this->blocks_result_cache = array();
		++$this->blocks_result_cache_generation;
	}

	/**
	 * Get specific block data by name.
	 *
	 * @param string $name - block name.
	 * @param bool   $db_only - get blocks from database only.
	 *
	 * @return array|null
	 */
	public function get_block( $name, $db_only = false ) {
		$blocks = $this->get_blocks( $db_only );

		foreach ( $blocks as $block ) {
			if ( $name === $block['slug'] ) {
				return $block;
			}
		}

		return null;
	}

	/**
	 * Get all custom blocks categories array.
	 *
	 * @param bool $db_only - get blocks from database only.
	 *
	 * @return array|null
	 */
	public function get_blocks_categories( $db_only = false ) {
		$blocks             = $this->get_blocks( $db_only );
		$default_categories = array(
			'text',
			'media',
			'design',
			'widgets',
			'embed',
			'reusable',
		);

		$custom_categories = array();

		foreach ( $blocks as $block ) {
			if (
				! isset( $default_categories[ $block['category'] ] ) &&
				! isset( $custom_categories[ $block['category'] ] ) &&
				! in_array( $block['category'], $default_categories, true ) &&
				isset( $block['category_label'] )
			) {
				$custom_categories[ $block['category'] ] = $block['category_label'];
			}
		}

		return $custom_categories;
	}

	/**
	 * Get the cache key for blocks.
	 *
	 * The key includes a hash of registered control types and filter callbacks
	 * to automatically invalidate cache when controls or filters change
	 * (e.g., plugin activation/deactivation, Pro version toggle).
	 *
	 * @return string
	 */
	private function get_cache_key() {
		if ( null === self::$cache_hash ) {
			global $wp_filter;

			$all_controls = lazyblocks()->controls()->get_controls();

			// Count filter callbacks for block-related filters.
			// This ensures cache invalidates when Pro or third-party plugins add/remove filters.
			$block_data_count     = isset( $wp_filter['lzb/block_data'] ) ? count( $wp_filter['lzb/block_data']->callbacks ) : 0;
			$block_defaults_count = isset( $wp_filter['lzb/block_defaults'] ) ? count( $wp_filter['lzb/block_defaults']->callbacks ) : 0;

			$hash_data = array(
				'version'                => LAZY_BLOCKS_VERSION,
				'controls'               => array_keys( $all_controls ),
				'block_data_filters'     => $block_data_count,
				'block_defaults_filters' => $block_defaults_count,
			);

			self::$cache_hash = md5( wp_json_encode( $hash_data ) );
		}

		$key = self::BLOCKS_CACHE_KEY_PREFIX . self::$cache_hash;

		// A persistent object cache cannot list its keys, so a change of blocks moves on to new ones.
		if ( wp_using_ext_object_cache() ) {
			$key .= '_' . md5( wp_cache_get_last_changed( self::BLOCKS_CACHE_GROUP ) );
		}

		return $key;
	}

	/**
	 * Clear blocks cache.
	 *
	 * This method can be called programmatically to clear the blocks cache.
	 * It's automatically triggered when blocks are created, updated, deleted, trashed, or restored.
	 */
	public function clear_blocks_cache() {
		global $wpdb;

		// Delete all transients with the blocks cache prefix.
		// This prevents orphaned transients when the cache key changes
		// (e.g., controls or filters change between requests).
		$transient_prefix = '_transient_' . self::BLOCKS_CACHE_KEY_PREFIX;
		$like             = $wpdb->esc_like( $transient_prefix ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
				$like
			)
		);

		if ( ! empty( $results ) ) {
			foreach ( $results as $option_name ) {
				// Extract the transient key from the option name.
				$transient_key = substr( $option_name, strlen( '_transient_' ) );
				delete_transient( $transient_key );
			}
		}

		if ( wp_using_ext_object_cache() ) {
			// wp_cache_set_last_changed() needs WordPress 6.3.
			wp_cache_set( 'last_changed', microtime(), self::BLOCKS_CACHE_GROUP );
		}

		// Also reset in-memory cache.
		$this->blocks = null;
		$this->clear_blocks_result_cache();

		// Reset cache hash.
		self::$cache_hash = null;

		/**
		 * Fires after the blocks cache has been cleared.
		 *
		 * @since 4.2.0
		 */
		do_action( 'lzb/cache_cleared' );
	}

	/**
	 * Clear blocks cache on post delete/trash/untrash if it's a lazyblocks post type.
	 *
	 * @param int $post_id - Post ID.
	 */
	public function maybe_clear_blocks_cache_on_delete( $post_id ) {
		if ( 'lazyblocks' === get_post_type( $post_id ) ) {
			$this->clear_blocks_cache();
		}
	}

	/**
	 * Clear blocks cache on plugin or theme updates.
	 *
	 * @param WP_Upgrader $upgrader - WP_Upgrader instance.
	 * @param array       $hook_extra - Array of bulk item update data.
	 */
	public function maybe_clear_blocks_cache_on_upgrade( $upgrader, $hook_extra ) {
		// Only clear cache for plugin or theme updates.
		if ( isset( $hook_extra['type'] ) && in_array( $hook_extra['type'], array( 'plugin', 'theme' ), true ) ) {
			$this->clear_blocks_cache();
		}
	}

	/**
	 * Handle manual cache clear action from admin.
	 */
	public function handle_manual_cache_clear() {
		if (
			isset( $_GET['lzb_clear_cache'] ) &&
			isset( $_GET['_wpnonce'] ) &&
			wp_verify_nonce( wp_unslash( $_GET['_wpnonce'] ), 'lzb_clear_cache' ) &&
			current_user_can( 'manage_options' )
		) {
			$this->clear_blocks_cache();

			// Redirect to remove the query args.
			wp_safe_redirect(
				add_query_arg(
					array( 'lzb_cache_cleared' => '1' ),
					remove_query_arg( array( 'lzb_clear_cache', '_wpnonce' ) )
				)
			);
			exit;
		}

		// Show admin notice after cache clear.
		if ( isset( $_GET['lzb_cache_cleared'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['lzb_cache_cleared'] ) ) ) {
			add_action( 'admin_notices', array( $this, 'cache_cleared_notice' ) );
		}
	}

	/**
	 * Display admin notice after cache has been cleared.
	 */
	public function cache_cleared_notice() {
		?>
		<div class="notice notice-success is-dismissible">
			<p><?php esc_html_e( 'Lazy Blocks cache has been cleared.', 'lazy-blocks' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Add clear cache link to the views on the blocks list page.
	 *
	 * @param array $views - List of views.
	 * @return array
	 */
	public function add_clear_cache_link( $views ) {
		$clear_cache_url = wp_nonce_url(
			add_query_arg( 'lzb_clear_cache', '1' ),
			'lzb_clear_cache'
		);

		$views['clear_cache'] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( $clear_cache_url ),
			esc_html__( 'Clear Cache', 'lazy-blocks' )
		);

		return $views;
	}

	/**
	 * Sanitize block configs.
	 *
	 * @param array $blocks - block list.
	 *
	 * @return array
	 */
	public function sanitize_block_configs( $blocks ) {
		if ( empty( $blocks ) ) {
			return $blocks;
		}

		$sanitize_block_data = apply_filters(
			'lzb/sanitize_block_data',
			array(
				'title',
				'description',
				'category',
				'category_label',
			)
		);

		$sanitize_control_data = apply_filters(
			'lzb/sanitize_block_control_data',
			array(
				'label',
				'help',
				'rows_label',
				'rows_add_button_label',
				'placeholder',
			)
		);

		foreach ( $blocks as &$block ) {
			foreach ( $sanitize_block_data as $name ) {
				if ( ! empty( $block[ $name ] ) ) {
					$block[ $name ] = wp_kses_post( $block[ $name ] );
				}
			}

			if ( ! empty( $block['controls'] ) ) {
				foreach ( $block['controls'] as &$control_data ) {
					foreach ( $sanitize_control_data as $name ) {
						if ( ! empty( $control_data[ $name ] ) ) {
							$control_data[ $name ] = wp_kses_post( $control_data[ $name ] );
						}
					}
				}
			}
		}

		return $blocks;
	}

	/**
	 * Register custom categories for blocks
	 *
	 * @param array $categories - available categories.
	 * @return array
	 */
	public function block_categories_all( $categories ) {
		// lazyblocks core category.
		$categories[] = array(
			'slug'  => 'lazyblocks',
			'title' => esc_html__( 'Lazy Blocks', 'lazy-blocks' ),
		);

		$new_categories = $this->get_blocks_categories();
		if ( ! empty( $new_categories ) ) {
			foreach ( $new_categories as $slug => $category ) {
				// no duplicates.
				$allow = true;

				foreach ( $categories as $existing_cat ) {
					if ( isset( $existing_cat['slug'] ) && $slug === $existing_cat['slug'] ) {
						$allow = false;
					}
				}

				if ( $allow ) {
					$categories[] = array(
						'slug'  => $slug,
						'title' => $category,
					);
				}
			}
		}

		return $categories;
	}

	/**
	 * Add Gutenberg block assets.
	 */
	public function register_block() {
		$blocks = $this->get_blocks();

		// Filter out blocks with invalid slugs (e.g., Auto Draft blocks with empty slug).
		$blocks = array_values(
			array_filter(
				$blocks,
				function ( $block ) {
					$name_after_slug = explode( '/', $block['slug'] );
					$name_after_slug = isset( $name_after_slug[1] ) ? $name_after_slug[1] : '';

					return $block['slug'] && $name_after_slug;
				}
			)
		);

		LazyBlocks_Assets::register_style( 'lazyblocks-editor', 'build/editor' );
		wp_style_add_data( 'lazyblocks-editor', 'rtl', 'replace' );

		// enqueue block js.
		LazyBlocks_Assets::register_script( 'lazyblocks-editor', 'build/editor' );

		$blocks = apply_filters( 'lzb/register_blocks', $blocks );
		foreach ( $blocks as &$block ) {
			if ( ! empty( $block['file_backed'] ) || 'php' === ( $block['code']['output_method'] ?? '' ) ) {
				unset( $block['code']['frontend_html'], $block['code']['editor_html'] );
			}
		}
		unset( $block );

		// additional data for block js.
		wp_localize_script(
			'lazyblocks-editor',
			'lazyblocksGutenberg',
			array(
				'blocks'             => $blocks,
				'controls'           => lazyblocks()->controls()->get_controls(),
				'allowed_mime_types' => get_allowed_mime_types(),
			)
		);
	}

	/**
	 * Prepare attributes.
	 *
	 * @param array          $controls - controls list.
	 * @param string|boolean $child_of - childOf control name.
	 * @param array          $block - block data.
	 *
	 * @return array.
	 */
	public function prepare_block_attributes( $controls, $child_of = '', $block = null ) {
		$all_controls = lazyblocks()->controls()->get_controls();
		$attributes   = array();

		foreach ( $controls as $k => $control ) {
			if (
				isset( $control['child_of'] ) &&
				$control['child_of'] === $child_of &&
				$control['name']
			) {
				// Prevent registering Meta controls, as we don't save the meta inside the block.
				// Meta controls prepared inside `prepare_block_meta_attributes` method.
				if ( isset( $control['save_in_meta'] ) && 'true' === $control['save_in_meta'] ) {
					continue;
				}

				$attribute_data = array(
					'type'    => 'string',
					'default' => isset( $control['default'] ) ? $control['default'] : null,
				);

				// get attribute type from control data.
				if ( isset( $control['type'] ) && isset( $all_controls[ $control['type'] ] ) ) {
					$attribute_data['type'] = $all_controls[ $control['type'] ]['type'];

					// We also check for an empty string, as it is the default value when no default is provided.
					// If this empty string is converted to a float, the control will default to `0`.
					if ( 'number' === $attribute_data['type'] && null !== $attribute_data['default'] && '' !== $attribute_data['default'] ) {
						$attribute_data['default'] = (float) $attribute_data['default'];
					}
				} else {
					// The value type is unknown. The editor drops a value that does not match the
					// registered type and deletes it from the post on save, so accept any.
					$attribute_data = array(
						'type' => array( 'null', 'boolean', 'number', 'string', 'array', 'object' ),
					);
				}

				$attributes[ $control['name'] ] = apply_filters( 'lzb/prepare_block_attribute', $attribute_data, $control, $controls, $k, $block );
			}
		}

		// reserved attributes.
		$attributes['lazyblock']        = array(
			'type'    => 'object',
			'default' => array(
				'slug' => $block['slug'],
			),
		);
		$attributes['className']        = array(
			'type'    => 'string',
			'default' => '',
		);
		$attributes['anchor']           = array(
			'type'    => 'string',
			'default' => '',
		);
		$attributes['blockId']          = array(
			'type'    => 'string',
			'default' => '',
		);
		$attributes['blockUniqueClass'] = array(
			'type'    => 'string',
			'default' => '',
		);

		// Ghost Kit.
		$attributes['ghostkitSpacings'] = array(
			'type'    => 'object',
			'default' => '',
		);
		$attributes['ghostkitSR']       = array(
			'type'    => 'string',
			'default' => '',
		);

		return $attributes;
	}

	/**
	 * Prepare meta attributes.
	 *
	 * @param array          $controls - controls list.
	 * @param string|boolean $child_of - childOf control name.
	 * @param array          $block - block data.
	 * @param array|null     $password_keys - collects the meta keys containing Password values.
	 *
	 * @return array.
	 */
	public function prepare_block_meta_attributes( $controls, $child_of = '', $block = null, &$password_keys = null ) {
		$all_controls = lazyblocks()->controls()->get_controls();
		$attributes   = array();

		$password_storage_ids = array();
		if ( null !== $password_keys ) {
			foreach ( $controls as $id => $control ) {
				if ( 'password' !== ( $control['type'] ?? '' ) ) {
					continue;
				}

				while ( isset( $controls[ $id ] ) && ! isset( $password_storage_ids[ $id ] ) ) {
					$password_storage_ids[ $id ] = true;
					$parent_id                   = $controls[ $id ]['child_of'] ?? '';
					if ( '' === $parent_id || ( ! is_string( $parent_id ) && ! is_int( $parent_id ) ) ) {
						break;
					}
					$id = $parent_id;
				}
			}
		}

		foreach ( $controls as $k => $control ) {
			if (
				isset( $control['child_of'] ) &&
				$control['child_of'] === $child_of &&
				$control['name'] &&
				isset( $control['save_in_meta'] ) &&
				'true' === $control['save_in_meta'] &&
				isset( $control['type'], $all_controls[ $control['type'] ] )
			) {
				$attribute_data = array(
					'source'  => 'meta',
					'type'    => 'string',
					'meta'    => isset( $control['save_in_meta_name'] ) && $control['save_in_meta_name'] ? $control['save_in_meta_name'] : $control['name'],
					'default' => isset( $control['default'] ) ? $control['default'] : null,
				);

				// get attribute type from control data.
				$attribute_data['type'] = $all_controls[ $control['type'] ]['type'];

				if ( 'number' === $attribute_data['type'] && null !== $attribute_data['default'] ) {
					$attribute_data['default'] = (float) $attribute_data['default'];
				}

				$attributes[ $control['name'] ] = apply_filters( 'lzb/prepare_block_attribute', $attribute_data, $control, $controls, $k, $block );
				if ( isset( $password_storage_ids[ $k ] ) ) {
					$password_keys[ $attribute_data['meta'] ] = true;

					$filtered_key = $attributes[ $control['name'] ]['meta'] ?? '';
					if ( $filtered_key ) {
						$password_keys[ $filtered_key ] = true;
					}
				}
			}
		}

		return $attributes;
	}

	/**
	 * Eval custom user code and return as string.
	 *
	 * @param string $code - user code string.
	 * @param array  $attributes - block attributes.
	 * @param array  $context - block context.
	 * @param array|null $args Template arguments.
	 *
	 * @return string
	 */
	// phpcs:disable
	public function php_eval( $code, $attributes, $context, $args = null ) {
		$evaluate = function () use ( $code, $attributes, $context, $args ) {
			if ( null !== $args ) {
				$block           = $args['block'];
				$render_location = $args['render_location'];
			}
			eval( '?>' . $code );
		};

		return $this->capture_output( $evaluate );
	}
	// phpcs:enable

	/**
	 * Return what a callback prints. When it throws, its unfinished output is discarded.
	 *
	 * @param callable $callback Prints the output.
	 *
	 * @return string
	 * @throws Throwable Error thrown by the callback.
	 */
	private function capture_output( $callback ) {
		$buffer_level = ob_get_level();
		ob_start();

		try {
			$callback();
			return ob_get_clean();
		} catch ( Throwable $error ) {
			while ( ob_get_level() > $buffer_level && ob_end_clean() ) {
				continue;
			}
			throw $error;
		}
	}

	/**
	 * Output of a block whose code or template has thrown an error.
	 *
	 * @param Throwable     $error Thrown error.
	 * @param array         $block Block data.
	 * @param callable|null $error_handler Handles the error for previews.
	 * @param bool          $is_block_code Whether the code of the block failed, not a template file, callback or filter.
	 *
	 * @return mixed Handler result, the message for users who can edit blocks, or null.
	 */
	private function get_render_error_output( $error, $block, $error_handler, $is_block_code = false ) {
		if ( null !== $error_handler ) {
			return $error_handler( $error, ! $is_block_code || 'php' === ( $block['code']['output_method'] ?? '' ) );
		}

		// Visitors only miss the block when a file fails, so the log is where a live site shows it.
		if ( WP_DEBUG || ! $is_block_code || ! empty( $block['file_backed'] ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( sprintf( 'Lazy Blocks: Could not render %s: %s in %s:%d', $block['slug'], $error->getMessage(), $error->getFile(), $error->getLine() ) );
		}

		return current_user_can( 'edit_lazyblocks' ) ? esc_html( $error->getMessage() ) : null;
	}

	/**
	 * Register block attributes, meta data, and custom frontend render callback if exists.
	 */
	public function register_block_render() {
		$blocks             = $this->get_blocks();
		$meta_registrations = array();
		$password_keys      = array();
		$multiple_keys      = array();
		$control_types      = lazyblocks()->controls()->get_controls();

		foreach ( $blocks as $block ) {
			if ( ! empty( $block['file_backed'] ) && WP_Block_Type_Registry::get_instance()->is_registered( $block['slug'] ) ) {
				continue;
			}

			// Check if slug valid.
			$name_after_slug = explode( '/', $block['slug'] );
			$name_after_slug = isset( $name_after_slug[1] ) ? $name_after_slug[1] : '';

			if ( ! $block['slug'] || ! $name_after_slug ) {
				continue;
			}

			$attributes = $this->prepare_block_attributes( $block['controls'], '', $block );

			$data = array(
				'api_version'     => 3,
				'attributes'      => $attributes,
				'supports'        => $block['supports'],
				'render_callback' => function ( $render_attributes, $render_content = null, $block_instance = null ) {
					// Usually this context is used to properly preload content in the Pro plugin.
					$render_location = is_admin() ? 'editor' : 'frontend';

					// Pass only the keys the block declares in `uses_context`: core's render_block_context
					// filter (Query Loop, Comment Template) adds keys to every inner block regardless.
					// Blocks without them keep getting null, as before.
					$context = null;

					if ( $block_instance instanceof WP_Block && ! empty( $block_instance->block_type->uses_context ) ) {
						$context = array_intersect_key( $block_instance->context, array_flip( $block_instance->block_type->uses_context ) );
						$context = empty( $context ) ? null : $context;
					}

					return $this->render_callback( $render_attributes, $context, $render_content, $render_location );
				},
				'example'         => array(),
				'styles'          => $block['styles'],
				'editor_script'   => array( 'lazyblocks-editor' ),
				'editor_style'    => array( 'lazyblocks-editor' ),
			);

			$data = apply_filters( 'lzb/register_block_type_data', $data, $block );
			$data = lazyblocks()->file_blocks()->prepare_assets( $data, $block );

			// Register block type.
			$type = register_block_type( $block['slug'], $data );
			if ( $type && ! empty( $block['file_backed'] ) ) {
				lazyblocks()->file_blocks()->remember_registration( $type );
			}

			// Register meta.
			$meta_attributes = $this->prepare_block_meta_attributes( $block['controls'], '', $block, $password_keys );
			$meta_controls   = array();
			foreach ( $block['controls'] as $control ) {
				if ( empty( $control['child_of'] ) && isset( $control_types[ $control['type'] ?? '' ]['attributes']['multiple'] ) ) {
					$meta_controls[ $control['name'] ] = $control;
				}
			}

			foreach ( $meta_attributes as $name => $attribute ) {
				if ( isset( $attribute['meta'] ) && $attribute['meta'] ) {
					$meta_args = array(
						'single'  => true,
						'type'    => $attribute['type'],
						'default' => $attribute['default'],
					);

					// For array-type meta, WordPress requires show_in_rest.schema.items (since WP 5.3).
					if ( 'array' === $attribute['type'] && isset( $attribute['items'] ) ) {
						$meta_args['show_in_rest'] = array(
							'schema' => array(
								'type'  => 'array',
								'items' => $attribute['items'],
							),
						);
					} else {
						$meta_args['show_in_rest'] = true;
					}

					if ( isset( $meta_controls[ $name ] ) ) {
						$convert = static fn( $value ) => lazyblocks()->controls()->get_value_for_multiple_setting( $value, $meta_controls[ $name ], $attribute['default'] );
						$rest    = is_array( $meta_args['show_in_rest'] ) ? $meta_args['show_in_rest'] : array();

						// WordPress gives null for a value saved before the Multiple setting was changed,
						// and then refuses to save the post.
						$rest['prepare_callback']  = static fn( $value, $request, $args ) => WP_REST_Post_Meta_Fields::prepare_value( $convert( $value ), $request, $args );
						$meta_args['show_in_rest'] = $rest;

						$multiple_keys[ $attribute['meta'] ] = $convert;
					}

					$meta_registrations[] = array( $attribute['meta'], $meta_args );
				}
			}
		}

		foreach ( $meta_registrations as list( $key, $meta_args ) ) {
			if ( isset( $password_keys[ $key ] ) ) {
				$rest = is_array( $meta_args['show_in_rest'] ) ? $meta_args['show_in_rest'] : array();
				// WordPress includes schema defaults in public endpoint descriptions.
				$rest['schema']['default'] = null;
				$rest['schema']['context'] = array( 'edit' );
				$meta_args['show_in_rest'] = $rest;
			}
			register_meta( 'post', $key, $meta_args );
		}

		if ( $multiple_keys ) {
			add_action(
				'rest_api_init',
				static function () use ( $multiple_keys ) {
					foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $post_type ) {
						add_filter(
							'rest_pre_insert_' . $post_type,
							static function ( $post, $request ) use ( $multiple_keys, $post_type ) {
								$id   = (int) $request['id'];
								$meta = $request['meta'];
								if ( ! $id || ! is_array( $meta ) ) {
									return $post;
								}

								$removed = array();
								foreach ( array_intersect_key( $multiple_keys, $meta ) as $key => $convert ) {
									if ( ! metadata_exists( 'post', $id, $key ) ) {
										continue;
									}

									$stored    = get_post_meta( $id, $key, true );
									$converted = $convert( $stored );
									if ( $converted === $meta[ $key ] ) {
										// The editor sends back every field. Writing an untouched one would cut a list to its first value.
										unset( $meta[ $key ] );
									} elseif (
										null === $meta[ $key ] && $converted !== $stored &&
										isset( $request->get_attributes()['args']['meta'] ) && current_user_can( 'delete_post_meta', $id, $key )
									) {
										// WordPress refuses to delete a value of another type than the registered one.
										unset( $meta[ $key ] );
										$removed[] = $key;
									}
								}
								$request->set_param( 'meta', $meta );

								if ( $removed ) {
									add_action(
										'rest_after_insert_' . $post_type,
										static function ( $saved, $saved_request ) use ( $request, $removed ) {
											// A batch can save the same post again with a new value.
											foreach ( $saved_request === $request ? $removed : array() as $key ) {
												delete_post_meta( $saved->ID, $key );
											}
										},
										10,
										2
									);
								}

								return $post;
							},
							10,
							2
						);
					}
				}
			);
		}

		if ( $password_keys ) {
			add_action(
				'rest_api_init',
				static function () use ( $password_keys ) {
					foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $post_type ) {
						add_filter(
							'rest_prepare_' . $post_type,
							static function ( $response, $post ) use ( $password_keys ) {
								$data = $response->get_data();
								$meta = (array) ( $data['meta'] ?? array() );
								// Older WordPress versions can return posts the caller cannot edit in edit-context collections.
								if ( array_intersect_key( $meta, $password_keys ) && ! current_user_can( 'edit_post', $post->ID ) ) {
									$visible      = array_diff_key( $meta, $password_keys );
									$data['meta'] = is_object( $data['meta'] ) ? (object) $visible : $visible;
									$response->set_data( $data );
								}
								return $response;
							},
							10,
							2
						);
					}
				}
			);
		}
	}

	/**
	 * Check if block content exists.
	 * We have to check for '0' string because it is a valid output.
	 *
	 * @param string $output - output string.
	 *
	 * @return bool
	 */
	public function is_block_content_exists( $output ) {
		return null !== $output && '' !== $output && false !== $output;
	}

	/**
	 * Render block custom frontend HTML.
	 *
	 * @param array         $attributes - The block attributes.
	 * @param array         $context - Data containing the block's context.
	 * @param string        $content - The block content.
	 * @param string        $render_location - block context [frontend, editor].
	 * @param array         $block - Data containing the block's specifications (mostly used for live block preview in the block builder).
	 * @param callable|null $handlebars_error_handler - Handles template exceptions for previews.
	 * @param bool          $is_builder_preview - Resolve the wrapper in the builder's standalone preview.
	 *
	 * @return string|null|WP_Error Rendered block content or an error.
	 */
	public function render_callback( $attributes, $context = null, $content = null, $render_location = 'frontend', $block = null, $handlebars_error_handler = null, $is_builder_preview = false ) {
		if ( ! $block && ( ! isset( $attributes['lazyblock'] ) || ! isset( $attributes['lazyblock']['slug'] ) ) ) {
			return null;
		}
		if ( ! $block ) {
			$block = $this->get_block( $attributes['lazyblock']['slug'] );
		}

		$render_location = 'editor' === $render_location ? 'editor' : 'frontend';
		$running_filters = count( $GLOBALS['wp_current_filter'] ?? array() );
		$buffer_level    = ob_get_level();
		$is_block_code   = false;
		ob_start();

		// Callbacks, filters and template files of the site can throw, not only the code of the block.
		try {
			$output = $this->render_block_output( $attributes, $context, $content, $render_location, $block, $handlebars_error_handler, $is_builder_preview, $is_block_code );
			if ( ob_get_level() > $buffer_level ) {
				ob_end_flush();
			}
			return $output;
		} catch ( Throwable $error ) {
			while ( ob_get_level() > $buffer_level && ob_end_clean() ) {
				continue;
			}
			// WordPress removes a filter from this list only when it returns.
			array_splice( $GLOBALS['wp_current_filter'], $running_filters );
			return $this->get_render_error_output( $error, $block, $handlebars_error_handler, $is_block_code );
		}
	}

	/**
	 * Render the output of a block. Takes the arguments of `render_callback()`.
	 *
	 * @param array         $attributes - The block attributes.
	 * @param array         $context - Data containing the block's context.
	 * @param string        $content - The block content.
	 * @param string        $render_location - block context [frontend, editor].
	 * @param array         $block - Data containing the block's specifications.
	 * @param callable|null $handlebars_error_handler - Handles template exceptions for previews.
	 * @param bool          $is_builder_preview - Resolve the wrapper in the builder's standalone preview.
	 * @param bool          $is_block_code - Set to true while the code of the block runs.
	 *
	 * @return string|null|WP_Error Rendered block content or an error.
	 */
	private function render_block_output( $attributes, $context, $content, $render_location, $block, $handlebars_error_handler, $is_builder_preview, &$is_block_code ) {
		$result = null;

		if ( isset( $block['controls'] ) && ! empty( $block['controls'] ) ) {
			$all_controls = lazyblocks()->controls()->get_controls();

			foreach ( $block['controls'] as $control ) {
				// The saved value of an unregistered control type goes to the template as it is.
				if ( ! isset( $all_controls[ $control['type'] ] ) ) {
					continue;
				}

				if ( ! isset( $control['child_of'] ) || ! $control['child_of'] ) {
					$control_val = $attributes[ $control['name'] ] ?? null;

					if ( 'true' === ( $control['save_in_meta'] ?? '' ) ) {
						$meta_key     = ! empty( $control['save_in_meta_name'] ) ? $control['save_in_meta_name'] : $control['name'];
						$current_post = get_post();

						$use_saved_meta = $current_post && 'frontend' === $render_location && ! $is_builder_preview &&
							null === $handlebars_error_handler && metadata_exists( 'post', $current_post->ID, $meta_key );
						if ( $current_post && ( null === $control_val || $use_saved_meta ) ) {
							$control_val = get_post_meta( $current_post->ID, $meta_key, true );
							if ( $use_saved_meta && is_scalar( $control_val ) ) {
								$type = $all_controls[ $control['type'] ]['type'] ?? null;
								if ( 'number' === $type && is_numeric( $control_val ) ) {
									$control_val = (float) $control_val;
								} elseif ( 'boolean' === $type ) {
									$control_val = rest_sanitize_boolean( $control_val );
								}
							}
						}
					}

					// apply filters for control values.
					$control_val = lazyblocks()->controls()->filter_control_value( $control_val, $control, $block, $render_location );

					if ( null !== $control_val ) {
						$attributes[ $control['name'] ] = $control_val;
					} elseif ( 'object' === ( $control[ $control['type'] . '_output_format' ] ?? '' ) && isset( $attributes[ $control['name'] ] ) ) {
						// An empty string keeps Handlebars from looking up fields in the parent context.
						$attributes[ $control['name'] ] = '';
					}
				}
			}
		}

		// phpcs:disable

		// apply filter for block attributes.
		$attributes = apply_filters( 'lzb/block_render/attributes', $attributes, $content, $block, $render_location, $context );
		$attributes = apply_filters( $block['slug'] . '/' . $render_location . '_attributes', $attributes, $content, $block, $context );
		$attributes = apply_filters( $block['slug'] . '/attributes', $attributes, $content, $block, $render_location, $context );

		// apply filter for custom output callback.
		$result = apply_filters( 'lzb/block_render/callback', $result, $attributes, $render_location, $context );
		$result = apply_filters( $block['slug'] . '/' . $render_location . '_callback', $result, $attributes );
		$result = apply_filters( $block['slug'] . '/callback', $result, $attributes, $render_location, $context );

		// phpcs:enable

		// Custom render name.
		$custom_render_name = $render_location . '_html';
		if ( isset( $block['code']['output_method'] ) && isset( $block['code']['single_output'] ) && $block['code']['single_output'] ) {
			$custom_render_name = 'frontend_html';
		}

		// Custom output.
		if ( ! $this->is_block_content_exists( $result ) && isset( $block['code'] ) ) {
			$code = $block['code'];

			// Theme template file.
			if ( ! empty( $block['file_backed'] ) && 'php' === $code['output_method'] ) {
				$bundle = lazyblocks()->file_blocks()->get_bundles()[ $block['slug'] ];
				$source = lazyblocks()->file_blocks()->get_source_path( $bundle, 'code_' . $render_location . '_html' );
				if ( 'frontend' === $render_location || ! $source || ! empty( $code['single_output'] ) ) {
					$source = lazyblocks()->file_blocks()->get_source_path( $bundle, 'code_frontend_html' );
				}

				if ( $source ) {
					$args   = array(
						'attributes'      => $attributes,
						'block'           => $block,
						'render_location' => $render_location,
						'context'         => $context,
					);
					$result = $this->capture_output(
						// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The included PHP template can read these variables.
						function () use ( $source, $args, $attributes, $block, $render_location, $context, $content ) {
							include $source;
						}
					);
				}
			} elseif ( isset( $code['output_method'] ) && 'template' === $code['output_method'] ) {
				$template_slug        = str_replace( '/', '-', $block ? $block['slug'] : $attributes['lazyblock']['slug'] );
				$template_path_editor = '/blocks/' . $template_slug . '/editor.php';
				$template_path        = '/blocks/' . $template_slug . '/block.php';
				$template_fallback    = '';
				$template_args        = array(
					'attributes'      => $attributes,
					'block'           => $block,
					'render_location' => $render_location,
					'context'         => $context,
				);

				// Editor template.
				if ( 'editor' === $render_location && $this->template_exists( $template_path_editor, $template_args ) ) {
					$template_path = $template_path_editor;

					// Template not found.
				} elseif ( ! $this->template_exists( $template_path, $template_args ) ) {
					$template_args['template_path'] = $template_path;
					$template_path                  = lazyblocks()->plugin_path() . 'templates/template-not-found.php';
					$template_fallback              = current_user_can( 'edit_lazyblocks' ) ? $template_path : '';
				}

				$result = $this->capture_output(
					function () use ( $template_path, $template_args, $template_fallback ) {
						$this->include_template( $template_path, $template_args, $template_fallback );
					}
				);

				// Callback function.
			} elseif ( isset( $code[ $render_location . '_callback' ] ) && ! empty( $code[ $render_location . '_callback' ] ) && is_callable( $code[ $render_location . '_callback' ] ) ) {
				ob_start();
				call_user_func( $code[ $render_location . '_callback' ], $attributes );
				$result = ob_get_clean();

				// Custom code.
				// Previously we checked for empty, but we should output even an empty string
				// to prevent error message in the editor block preview.
			} elseif ( isset( $code[ $custom_render_name ] ) ) {
				$is_block_code = true;

				// PHP output.
				if ( isset( $code['output_method'] ) && 'php' === $code['output_method'] ) {
					// Only check capabilities when in block builder preview context (creating/editing unsaved blocks).
					// Saved blocks should render for all users regardless of who is viewing.
					global $lzb_block_builder_preview;
					if ( ! empty( $lzb_block_builder_preview ) && ! $this->is_allowed_unfiltered_html() ) {
						return new WP_Error( 'lazy_block_cannot_execute_php', __( 'Not allowed to execute PHP code.', 'lazy-blocks' ) );
					}
					$args   = array(
						'attributes'      => $attributes,
						'block'           => $block,
						'render_location' => $render_location,
						'context'         => $context,
					);
					$result = $this->php_eval( $code[ $custom_render_name ], $attributes, $context, $args );

					// Handlebars.
				} else {
					$data = $attributes;

					if ( is_array( $context ) && ! empty( $context ) ) {
						// A field wins over context of its name. A repeater gives its fields to the rows only.
						$controls = empty( $block['controls'] ) ? array() : $block['controls'];
						$fields   = array_filter( $controls, static fn( $control ) => empty( $control['child_of'] ) );
						$data     = array_merge( $attributes, array_diff_key( $context, array_column( $fields, 'name', 'name' ) ) );
					}

					$result = lazyblocks()->handlebars()->object->render( $code[ $custom_render_name ], $data );
				}

				$is_block_code = false;
			}
		}

		// If block render is empty, we should not render anything.
		if ( 'frontend' === $render_location && ! $this->is_block_content_exists( $result ) ) {
			return null;
		}

		// Rendered inner blocks are swapped in after the useBlockProps parsing, so the parser only
		// walks the template output. Inner content with its own marker keeps the old order.
		$inner_blocks_html = array();

		// Replace the <InnerBlocks /> with the block content.
		if ( 'frontend' === $render_location ) {
			// Add inner-blocks wrapper with class lazyblock-inner-blocks.
			$allow_inner_blocks_wrapper = apply_filters( 'lzb/block_render/allow_inner_blocks_wrapper', true, $attributes, $context );
			// phpcs:ignore
			$allow_inner_blocks_wrapper = apply_filters( $block['slug'] . '/allow_inner_blocks_wrapper', $allow_inner_blocks_wrapper, $attributes, $context );

			if ( $allow_inner_blocks_wrapper ) {
				$content = '<div class="' . $this->get_inner_blocks_class( $result ) . '">' . $content . '</div>';
			}

			// $content is null when the render is called without inner blocks content
			// and the wrapper above is disabled by a filter (null is deprecated since PHP 8.1).
			$content = (string) $content;

			$inner_blocks_output = $content;
			if ( false === stripos( $content, 'useblockprops' ) ) {
				$inner_blocks_output                       = 'lzb-inner-blocks-' . bin2hex( random_bytes( 6 ) );
				$inner_blocks_html[ $inner_blocks_output ] = $content;
			}

			$result = $this->replace_inner_blocks_tag( $result, $inner_blocks_output );
		}

		// DEPRECATED filter to remove wrapper from block frontend code.
		// We keep it to support legacy user code https://wordpress.org/support/topic/forcing-blocks-to-auto-have-wrappers-useblockprops/.
		$allow_wrapper = true;

		if ( 'frontend' === $render_location ) {
			$allow_wrapper = apply_filters_deprecated(
				'lzb/block_render/allow_wrapper',
				array( $allow_wrapper, $attributes, $render_location ),
				'4.0.0',
				'',
				'Use `useBlockProps` attribute in your blocks to control the block wrapper - https://www.lazyblocks.com/docs/use-block-props-b6n6p'
			);

			// phpcs:ignore
			$allow_wrapper = apply_filters_deprecated(
				$block['slug'] . '/' . $render_location . '_allow_wrapper',
				array( $allow_wrapper, $attributes ),
				'4.0.0',
				'',
				'Use `useBlockProps` attribute in your blocks to control the block wrapper - https://www.lazyblocks.com/docs/use-block-props-b6n6p'
			);

			// phpcs:ignore
			$allow_wrapper = apply_filters_deprecated(
				$block['slug'] . '/allow_wrapper',
				array( $allow_wrapper, $attributes, $render_location ),
				'4.0.0',
				'',
				'Use `useBlockProps` attribute in your blocks to control the block wrapper - https://www.lazyblocks.com/docs/use-block-props-b6n6p'
			);
		}

		// If user didn't add useBlockProps, add our wrapper with useBlockProps attribute to parse it later.
		$is_own_wrapper = $allow_wrapper && ! $this->has_block_props_marker( $result );
		if ( $is_own_wrapper ) {
			$result = '<div useBlockProps>' . $result . '</div>';
		}

		if ( 'frontend' === $render_location || $is_builder_preview ) {
			$result = $this->apply_block_props_marker( $result, $attributes, $is_own_wrapper );
		}

		if ( ! empty( $inner_blocks_html ) ) {
			$result = strtr( $result, $inner_blocks_html );
		}

		// add filter for block output.
		$result = apply_filters( 'lzb/block_render/output', $result, $attributes, $render_location, $block, $context, $content );
		// phpcs:ignore
		$result = apply_filters( $block['slug'] . '/' . $render_location . '_output', $result, $attributes, $block, $context, $content );
		// phpcs:ignore
		$result = apply_filters( $block['slug'] . '/output', $result, $attributes, $render_location, $block, $context, $content );

		return $result;
	}

	/**
	 * Put the nested blocks in place of the first <InnerBlocks /> tag and remove the other ones.
	 *
	 * @param string $html - block output.
	 * @param string $content - nested blocks.
	 *
	 * @return string
	 */
	private function replace_inner_blocks_tag( $html, $content ) {
		if ( false === stripos( (string) $html, '<innerblocks' ) ) {
			return $html;
		}

		// Mark the real tags, so the same text in a comment or an attribute does not take the content.
		$marker    = 'lzb' . bin2hex( random_bytes( 6 ) );
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag( 'INNERBLOCKS' ) ) {
			$processor->set_attribute( $marker, true );
		}
		$marked = $processor->get_updated_html();

		// The callback inserts $content verbatim, a preg_replace replacement would expand "$1" and "\1" in it.
		$result = preg_replace_callback(
			'/<!--[\S\s]*?-->(*SKIP)(*FAIL)|<InnerBlocks' . ( $marked === $html ? '' : '\s+' . $marker ) . '([\S\s]*?)\/>/i',
			function () use ( &$content ) {
				$output  = $content;
				$content = '';

				return $output;
			},
			$marked
		);

		return str_replace( ' ' . $marker, '', $result );
	}

	/**
	 * Get the wrapper class for the inner blocks from the `class` or `className`
	 * attribute of the <InnerBlocks /> tag in the block output.
	 *
	 * @param string $html - block output.
	 *
	 * @return string Escaped class.
	 */
	public function get_inner_blocks_class( $html ) {
		if ( false === stripos( (string) $html, '<innerblocks' ) ) {
			return 'lazyblock-inner-blocks';
		}

		$processor = new WP_HTML_Tag_Processor( (string) $html );

		// Uppercase: before WP 6.7 the processor matched the tag name only against an uppercase query.
		if ( $processor->next_tag( 'INNERBLOCKS' ) ) {
			foreach ( $processor->get_attribute_names_with_prefix( '' ) as $name ) {
				if ( 'class' !== $name && 'classname' !== $name ) {
					continue;
				}

				$class = $processor->get_attribute( $name );

				if ( is_string( $class ) && '' !== $class ) {
					// A call expression like `{ fn('x') }` gives `x`, as 4.4.2 did.
					if ( preg_match( '/^\W+\s*\w+\(["\']([^\'"]+)["\']/', $class, $matches ) ) {
						$class = $matches[1];
					}

					return esc_attr( $class );
				}
			}
		}

		return 'lazyblock-inner-blocks';
	}

	/**
	 * Check if the block output has a tag with the `useBlockProps` attribute.
	 *
	 * @param string $html - block output.
	 *
	 * @return bool
	 */
	public function has_block_props_marker( $html ) {
		if ( false === stripos( (string) $html, 'useblockprops' ) ) {
			return false;
		}

		$processor = new WP_HTML_Tag_Processor( (string) $html );

		while ( $processor->next_tag() ) {
			if ( null !== $processor->get_attribute( 'useblockprops' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Replace every tag with the `useBlockProps` attribute by the same tag with
	 * the block wrapper attributes merged into its own attributes.
	 *
	 * @param string $html - block output.
	 * @param array  $attributes - block attributes.
	 * @param bool   $first_only - stop after the first marked tag, for the wrapper this class adds around a template without markers.
	 *
	 * @return string
	 */
	public function apply_block_props_marker( $html, $attributes, $first_only = false ) {
		if ( false === stripos( (string) $html, 'useblockprops' ) ) {
			return $html;
		}

		$processor = new WP_HTML_Tag_Processor( (string) $html );
		$token     = 'lzb' . bin2hex( random_bytes( 6 ) );
		$wrappers  = array();

		while ( $processor->next_tag() ) {
			if ( null === $processor->get_attribute( 'useblockprops' ) ) {
				continue;
			}

			// Order is class, id, then the rest as in the source, the order 4.x printed them in.
			$array_atts = array(
				'class' => '',
			);
			$names      = $processor->get_attribute_names_with_prefix( '' );

			if ( in_array( 'id', $names, true ) ) {
				$array_atts['id'] = '';
			}

			foreach ( $names as $name ) {
				if ( 'useblockprops' === $name ) {
					continue;
				}

				$value = $processor->get_attribute( $name );

				// A boolean attribute (no value) is printed as name="".
				$array_atts[ $name ] = true === $value ? '' : $value;
			}

			// Add block unique class.
			if ( isset( $attributes['blockUniqueClass'] ) && $attributes['blockUniqueClass'] ) {
				$array_atts['class'] .= ( $array_atts['class'] ? ' ' : '' ) . $attributes['blockUniqueClass'];
			}

			if ( isset( $attributes['align'] ) && $attributes['align'] ) {
				$array_atts['class'] .= ' align' . $attributes['align'];
			}

			// The anchor rendering was removed in v3.4.0 because of Gutenberg added support for automatic anchor render.
			// Then they are removed this option and we reverted this anchor render back
			//
			// @link https://github.com/WordPress/gutenberg/pull/51288.
			// Check if WordPress will add the id via apply_block_supports() to avoid duplication.
			// get_block_wrapper_attributes() merges extra_attributes with block supports, concatenating duplicate ids.
			$wp_block_supports_attrs = array();
			if ( class_exists( 'WP_Block_Supports' ) && ! empty( WP_Block_Supports::$block_to_render ) ) {
				$wp_block_supports_attrs = WP_Block_Supports::get_instance()->apply_block_supports();
			}

			// Only set anchor if:
			// 1. id is not already set from useBlockProps attributes.
			// 2. anchor attribute exists and has a value.
			// 3. WordPress block supports won't add it (would cause duplication).
			if ( isset( $attributes['anchor'] ) && $attributes['anchor'] && ! isset( $array_atts['id'] ) && empty( $wp_block_supports_attrs['id'] ) ) {
				$array_atts['id'] = esc_attr( $attributes['anchor'] );
			}

			// The tag processor can edit attributes but not rewrite a whole tag, so strip
			// the tag down to a sentinel attribute and swap the whole tag below.
			foreach ( $names as $name ) {
				$processor->remove_attribute( $name );
			}
			$processor->set_attribute( 'data-lzb-block-props', $token . '-' . count( $wrappers ) );

			$wrappers[] = $array_atts;

			if ( $first_only ) {
				break;
			}
		}

		if ( empty( $wrappers ) ) {
			return $html;
		}

		return preg_replace_callback(
			// Before WP 6.3 remove_attribute() leaves duplicate attributes, so skip quoted values to find the tag end.
			'/<([^\s\/>]+)\s+data-lzb-block-props="' . preg_quote( $token, '/' ) . '-(\d+)"(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/',
			function ( $matches ) use ( $wrappers ) {
				$outside_block_render = null === WP_Block_Supports::$block_to_render;

				if ( $outside_block_render ) {
					// WordPress through 7.0 reads the block name even outside a block render.
					WP_Block_Supports::$block_to_render = array( 'blockName' => '' );
				}

				try {
					return '<' . $matches[1] . ' ' . get_block_wrapper_attributes( $wrappers[ (int) $matches[2] ] ) . '>';
				} finally {
					if ( $outside_block_render ) {
						WP_Block_Supports::$block_to_render = null;
					}
				}
			},
			$processor->get_updated_html()
		);
	}

	/**
	 * Check if template exists.
	 *
	 * @param string $template_name file name.
	 * @param array  $args args for template.
	 */
	public function template_exists( $template_name, $args = array() ) {
		if ( ! empty( $args ) && is_array( $args ) ) {
			// phpcs:ignore
			extract( $args );
		}

		// template in theme folder.
		$template = locate_template( array( $template_name ) );

		// Allow 3rd party plugin filter template file from their plugin.
		$template = apply_filters( 'lzb/block_render/template_exists', $template, $template_name, $args['attributes'], $args['block'], $args['render_location'], $args['context'] );
		// phpcs:ignore
		$template = apply_filters( $args['block']['slug'] . '/' . $args['render_location'] . '_template_exists', $template, $template_name, $args['attributes'], $args['block'], $args['context'] );
		// phpcs:ignore
		$template = apply_filters( $args['block']['slug'] . '/template_exists', $template, $template_name, $args['attributes'], $args['block'], $args['render_location'], $args['context'] );

		$template = LazyBlocks_Deprecations::with_logged_deprecation(
			'hook',
			'lzb/template_exists',
			static function () use ( $template, $template_name, $args ) {
				return apply_filters_deprecated(
					'lzb/template_exists',
					array( $template, $template_name, $args ),
					'5.0.0',
					'lzb/block_render/template_exists'
				);
			}
		);

		return file_exists( $template );
	}

	/**
	 * Include template
	 *
	 * @param string $template_name file name.
	 * @param array  $args args for template.
	 * @param string $fallback Local template to include if no filtered path exists.
	 */
	public function include_template( $template_name, $args = array(), $fallback = '' ) {
		if ( ! empty( $args ) && is_array( $args ) ) {
			// phpcs:ignore
			extract( $args );
		}

		$template = $this->resolve_template_path( $template_name, $args );

		if ( file_exists( $template ) ) {
			include $template;
		} elseif ( $fallback ) {
			include $fallback;
		}
	}
	/**
	 * Resolve the PHP source used by a Theme Template.
	 *
	 * @param string $template_name Template path relative to the theme.
	 * @param array  $args Render arguments.
	 * @return string Template path.
	 */
	public function resolve_template_path( $template_name, $args ) {
		// template in theme folder.
		$template = locate_template( array( $template_name ) );

		// Allow 3rd party plugin filter template file from their plugin.
		$template = apply_filters( 'lzb/block_render/include_template', $template, $args['attributes'], $args['block'], $args['render_location'], $args['context'] );
		// phpcs:ignore
		$template = apply_filters( $args['block']['slug'] . '/' . $args['render_location'] . '_include_template', $template, $args['attributes'], $args['block'], $args['context'] );
		// phpcs:ignore
		$template = apply_filters( $args['block']['slug'] . '/include_template', $template, $args['attributes'], $args['block'], $args['render_location'], $args['context'] );

		$template = LazyBlocks_Deprecations::with_logged_deprecation(
			'hook',
			'lzb/include_template',
			static function () use ( $template, $template_name, $args ) {
				return apply_filters_deprecated(
					'lzb/include_template',
					array( $template, $template_name, $args ),
					'5.0.0',
					'lzb/block_render/include_template'
				);
			}
		);

		return $template;
	}
}
