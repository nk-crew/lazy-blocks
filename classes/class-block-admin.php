<?php
/**
 * Lazy Blocks screen of blocks.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The blocks screen of WordPress admin: columns, actions and notices.
 */
class LazyBlocks_Block_Admin {
	/**
	 * Stored settings of blocks.
	 *
	 * @var LazyBlocks_Block_Storage
	 */
	private $storage;

	/**
	 * List of blocks.
	 *
	 * @var LazyBlocks_Block_Registry
	 */
	private $registry;

	/**
	 * Constructor.
	 *
	 * @param LazyBlocks_Block_Storage  $storage  Stored settings of blocks.
	 * @param LazyBlocks_Block_Registry $registry List of blocks.
	 */
	public function __construct( $storage, $registry ) {
		$this->storage  = $storage;
		$this->registry = $registry;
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
						esc_attr( get_the_title( $post->ID ) )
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
						esc_attr( get_the_title( $post->ID ) )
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
						esc_attr( get_the_title( $post->ID ) )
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
			$icon      = $this->registry->prepare_block_icon( $this->storage->get_meta_value_by_id( 'lazyblocks_icon' ) );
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
			$slug = $this->storage->get_meta_value_by_id( 'lazyblocks_slug' );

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
			$category = $this->storage->get_meta_value_by_id( 'lazyblocks_category' );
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
			$description = $this->storage->get_meta_value_by_id( 'lazyblocks_description' );
			echo wp_kses_post( $description );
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
			$this->registry->clear_blocks_cache();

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
			add_action( 'admin_notices', array( lazyblocks()->blocks(), 'cache_cleared_notice' ) );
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
}
