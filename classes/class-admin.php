<?php
/**
 * LazyBlocks admin.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LazyBlocks_Admin class. Class to work with LazyBlocks Controls.
 */
class LazyBlocks_Admin {
	/**
	 * File block being edited in the current request.
	 *
	 * @var array|null
	 */
	private $file_editor;

	/**
	 * LazyBlocks_Admin constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'admin_menu' ), 11 );
		add_action( 'admin_menu', array( $this, 'maybe_hide_menu_item' ), 12 );

		// Add Pro link to plugins page and menu.
		add_filter( 'plugin_action_links_' . lazyblocks()->plugin_basename(), array( $this, 'add_go_pro_link_plugins_page' ) );

		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );
		add_action( 'load-edit.php', array( $this, 'load_blocks_list' ) );
		add_action( 'load-post.php', array( $this, 'load_file_block_builder' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'block_builder_enqueue_scripts' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_script_translations' ), 9 );
		add_action( 'enqueue_block_editor_assets', array( $this, 'block_builder_enqueue_styles' ) );
		add_action( 'enqueue_block_assets', array( $this, 'block_builder_enqueue_styles' ) );

		add_action( 'in_admin_header', array( $this, 'in_admin_header' ) );
		add_filter( 'admin_footer_text', array( $this, 'admin_footer_text' ) );
	}

	/**
	 * Admin menu.
	 */
	public function admin_menu() {
		// Documentation menu link.
		add_submenu_page(
			'edit.php?post_type=lazyblocks',
			esc_html__( 'Documentation', 'lazy-blocks' ),
			esc_html__( 'Documentation', 'lazy-blocks' ),
			'manage_options',
			lazyblocks()->get_plugin_site_url(
				array(
					'sub_path'     => 'docs',
					'utm_campaign' => 'docs',
				)
			)
		);

		// Go Pro link.
		if ( ! lazyblocks()->is_pro() ) {
			add_submenu_page(
				'edit.php?post_type=lazyblocks',
				'',
				'<span class="dashicons dashicons-star-filled" style="font-size: 17px"></span> ' . esc_html__( 'Go Pro', 'lazy-blocks' ),
				'manage_options',
				lazyblocks()->get_plugin_site_url()
			);
		}
	}

	/**
	 * Add Go Pro link to plugins page.
	 *
	 * @param array $links - available links.
	 *
	 * @return array
	 */
	public function add_go_pro_link_plugins_page( $links ) {
		if ( lazyblocks()->is_pro() ) {
			return $links;
		}

		return array_merge(
			$links,
			array(
				'<a target="_blank" href="' . lazyblocks()->get_plugin_site_url( array( 'utm_medium' => 'plugins_list' ) ) . '">' . esc_html__( 'Go Pro', 'lazy-blocks' ) . '</a>',
			)
		);
	}

	/**
	 * Maybe hide admin menu item.
	 */
	public function maybe_hide_menu_item() {
		$show_menu_item = apply_filters( 'lzb/show_admin_menu', true );

		if ( ! $show_menu_item ) {
			remove_menu_page( 'edit.php?post_type=lazyblocks' );
		}
	}

	/**
	 * Enqueue admin styles and scripts.
	 */
	public function admin_enqueue_scripts() {
		LazyBlocks_Assets::enqueue_style( 'lazyblocks-admin', 'build/admin-style' );
		wp_style_add_data( 'lazyblocks-admin', 'rtl', 'replace' );
	}

	/**
	 * Themes available for writing a new block.
	 *
	 * @return array
	 */
	private function writable_themes() {
		if ( ! current_user_can( 'publish_lazyblocks' ) || ! current_user_can( 'edit_themes' ) || ! lazyblocks()->blocks()->is_allowed_unfiltered_html() ) {
			return array();
		}
		return array_filter( lazyblocks()->file_blocks()->get_themes(), static fn( $theme ) => $theme['writable'] );
	}

	/**
	 * Open the native post editor with an in-memory file block document.
	 */
	public function load_file_block_builder() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The screen only reads the file definition.
		$new = '1' === ( $_GET['lazyblocks_new_theme'] ?? '' ) && ! isset( $_GET['lazyblocks_file'] );
		if ( ( ! $new && ! isset( $_GET['lazyblocks_file'] ) ) || 'edit' !== ( $_GET['action'] ?? '' ) ) {
			return;
		}

		$slug = is_string( $_GET['lazyblocks_file'] ?? null ) ? wp_unslash( $_GET['lazyblocks_file'] ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! current_user_can( 'edit_lazyblocks' ) ) {
			wp_die( esc_html__( 'You are not allowed to edit blocks.', 'lazy-blocks' ), '', array( 'response' => 403 ) );
		}
		if ( ! $new && ! preg_match( '~^[a-z][a-z0-9-]*/[a-z][a-z0-9-]*$~D', $slug ) ) {
			wp_die( esc_html__( 'Block folder not found.', 'lazy-blocks' ), '', array( 'response' => 404 ) );
		}

		$themes = array();
		if ( $new ) {
			$themes = $this->writable_themes();
			if ( ! $themes ) {
				wp_die( esc_html__( 'No themes are available for saving blocks.', 'lazy-blocks' ), '', array( 'response' => 403 ) );
			}
			$bundle = array(
				'data'      => lazyblocks()->file_blocks()->get_editor_data(
					array(
						'title' => '',
						'slug'  => '',
					),
					array()
				),
				'can_write' => true,
				'revision'  => '',
			);
		} else {
			$bundle = lazyblocks()->file_blocks()->open( $slug );
		}
		if ( is_wp_error( $bundle ) ) {
			wp_die( esc_html( $bundle->get_error_message() ), '', array( 'response' => $bundle->get_error_data()['status'] ?? 400 ) );
		}

		global $post, $post_ID, $post_type, $post_type_object, $typenow, $title, $parent_file, $submenu_file;
		$post_ID          = -2147483647;
		$post_type        = 'lazyblocks';
		$typenow          = $post_type;
		$post_type_object = get_post_type_object( $post_type );
		$title            = $new ? __( 'Add Theme Block', 'lazy-blocks' ) : $post_type_object->labels->edit_item;
		$parent_file      = 'edit.php?post_type=lazyblocks';
		$submenu_file     = $parent_file;
		$post             = new WP_Post(
			(object) array(
				'ID'           => $post_ID,
				'post_type'    => $post_type,
				'post_status'  => 'publish',
				'post_title'   => $bundle['data']['title'],
				'post_content' => '<!-- wp:lzb-block-builder/main /-->',
				'post_author'  => get_current_user_id(),
				'filter'       => 'raw',
			)
		);

		$this->file_editor = array(
			'bundle'  => $bundle,
			'content' => $post->post_content,
			'author'  => $post->post_author,
			'id'      => $post_ID,
			'route'   => rest_get_route_for_post( $post ),
			'themes'  => array_values(
				array_map(
					static fn( $theme ) => array(
						'value' => 'theme:' . $theme['theme'],
						'label' => $theme['label'] . ' / blocks',
					),
					$themes
				)
			),
		);

		set_current_screen( $post_type );
		get_current_screen()->is_block_editor( true );
		wp_enqueue_media();
		remove_action( 'admin_bar_menu', 'wp_admin_bar_edit_menu', 80 );

		$route = $this->file_editor['route'];
		add_filter(
			'block_editor_rest_api_preload_paths',
			static function ( $paths ) use ( $route ) {
				return array_values(
					array_filter(
						$paths,
						static fn( $path ) => ! is_string( $path ) || ! str_starts_with( $path, $route )
					)
				);
			}
		);

		require ABSPATH . 'wp-admin/edit-form-blocks.php';
		require ABSPATH . 'wp-admin/admin-footer.php';
		exit;
	}

	/**
	 * Render the combined list at the existing Blocks URL.
	 */
	public function load_blocks_list() {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-lazyblocks' !== $screen->id || ! current_user_can( 'edit_lazyblocks' ) ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		require_once __DIR__ . '/class-definitions-list-table.php';
		require_once __DIR__ . '/class-blocks-list-table.php';
		$table = new LazyBlocks_Blocks_List_Table();
		global $title, $parent_file, $submenu_file;
		$title        = __( 'Blocks', 'lazy-blocks' );
		$parent_file  = 'edit.php?post_type=lazyblocks';
		$submenu_file = $parent_file;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reads list filters or opens a confirmation screen.
		$workflow = isset( $_GET['lzb_storage'] ) && is_string( $_GET['lzb_storage'] ) ? sanitize_key( wp_unslash( $_GET['lzb_storage'] ) ) : '';
		$status   = isset( $_GET['post_status'] ) && is_string( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';
		$skipped  = isset( $_GET['skipped'] ) && is_string( $_GET['skipped'] ) ? absint( $_GET['skipped'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( in_array( $workflow, array( 'move', 'restore', 'customize' ), true ) ) {
			$this->storage_screen( $workflow );
			exit;
		}

		$this->handle_list_action( $table );
		// Keep the result of one bulk action out of the links on the screen.
		$_SERVER['REQUEST_URI'] = remove_query_arg( 'skipped' );
		add_screen_option(
			'per_page',
			array(
				'default' => 20,
				'option'  => 'edit_lazyblocks_per_page',
			)
		);
		$table->prepare_items();
		$add_theme_url       = add_query_arg(
			array(
				'post_type'            => 'lazyblocks',
				'action'               => 'edit',
				'lazyblocks_new_theme' => '1',
			),
			admin_url( 'post.php' )
		);
		$can_add_theme_block = (bool) $this->writable_themes();
		if ( $can_add_theme_block ) {
			LazyBlocks_Assets::enqueue_runtime();
			LazyBlocks_Assets::enqueue_script( 'lazyblocks-admin-blocks', 'build/admin-blocks' );
		}
		require ABSPATH . 'wp-admin/admin-header.php';
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Blocks', 'lazy-blocks' ); ?></h1>
			<?php if ( $can_add_theme_block ) : ?>
				<div class="lzb-list-add">
					<a class="page-title-action" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=lazyblocks' ) ); ?>"><?php esc_html_e( 'Add Block', 'lazy-blocks' ); ?></a>
					<details class="lzb-list-menu">
						<summary class="page-title-action" aria-label="<?php esc_attr_e( 'More ways to add blocks', 'lazy-blocks' ); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></summary>
						<div class="lzb-list-menu-panel">
							<a href="<?php echo esc_url( $add_theme_url ); ?>"><?php esc_html_e( 'Add Theme Block…', 'lazy-blocks' ); ?></a>
						</div>
					</details>
				</div>
			<?php else : ?>
				<a class="page-title-action" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=lazyblocks' ) ); ?>"><?php esc_html_e( 'Add Block', 'lazy-blocks' ); ?></a>
			<?php endif; ?>
			<hr class="wp-header-end">
			<?php foreach ( lazyblocks()->file_blocks()->get_issues() as $issue ) : ?>
				<div class="notice notice-warning"><p><?php echo esc_html( $issue ); ?></p></div>
			<?php endforeach; ?>
			<?php if ( $skipped ) : ?>
				<div class="notice notice-warning is-dismissible"><p>
					<?php
					/* translators: %s: block count. */
					echo esc_html( sprintf( _n( '%s selected block was not changed, because its files are in a theme or plugin. This action applies only to Site blocks.', '%s selected blocks were not changed, because their files are in a theme or plugin. This action applies only to Site blocks.', $skipped, 'lazy-blocks' ), number_format_i18n( $skipped ) ) );
					?>
				</p></div>
			<?php endif; ?>
			<?php $table->views(); ?>
			<form id="lzb-block-filters" method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">
				<input type="hidden" name="post_type" value="lazyblocks">
				<input type="hidden" name="post_status" value="<?php echo esc_attr( $status ); ?>">
				<?php $table->search_box( __( 'Search Blocks', 'lazy-blocks' ), 'lazyblocks' ); ?>
			</form>
			<form id="posts-filter" method="post" action="<?php echo esc_url( remove_query_arg( 'filter_action' ) ); ?>">
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
		require ABSPATH . 'wp-admin/admin-footer.php';
		exit;
	}

	/**
	 * Apply the normal bulk actions to selected records.
	 *
	 * @param LazyBlocks_Blocks_List_Table $table Blocks list.
	 */
	private function handle_list_action( $table ) {
		if ( empty( $_POST['blocks'] ) || ! $table->current_action() ) {
			return;
		}
		check_admin_referer( 'bulk-posts' );

		$items = isset( $_POST['blocks'] ) && is_array( $_POST['blocks'] ) ? array_filter( wp_unslash( $_POST['blocks'] ), 'is_string' ) : array();
		$ids   = array();
		$names = array();
		foreach ( $items as $item ) {
			if ( preg_match( '~^site:([1-9][0-9]*)$~D', $item, $match ) ) {
				$id = (int) $match[1];
				if ( 'lazyblocks' === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ) {
					$ids[] = $id;
				}
			} elseif ( preg_match( '~^file:([a-z][a-z0-9-]*/[a-z][a-z0-9-]*)$~D', $item, $match ) ) {
				$names[] = $match[1];
			}
		}

		$action = $table->current_action();
		if ( 'export' === $action ) {
			lazyblocks()->tools()->export_blocks_zip( $ids, $names );
		}
		if ( 'activate' === $action || 'deactivate' === $action ) {
			lazyblocks()->tools()->activate( $ids, $action, count( $names ) );
		}
		foreach ( $ids as $id ) {
			if ( ! current_user_can( 'delete_post', $id ) ) {
				continue;
			}
			switch ( $action ) {
				case 'trash':
					wp_trash_post( $id );
					break;
				case 'untrash':
					wp_untrash_post( $id );
					break;
				case 'delete':
					if ( 'trash' === get_post_status( $id ) ) {
						wp_delete_post( $id, true );
					}
					break;
			}
		}

		wp_safe_redirect( add_query_arg( $names ? array( 'skipped' => count( $names ) ) : array(), LazyBlocks_Blocks_List_Table::list_url() ) );
		exit;
	}

	/**
	 * Confirm moving, restoring or customizing a block.
	 *
	 * @param string $workflow Requested storage action.
	 */
	private function storage_screen( $workflow ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Opening a read-only confirmation screen.
		$key          = isset( $_GET['block'] ) && is_string( $_GET['block'] ) ? sanitize_text_field( wp_unslash( $_GET['block'] ) ) : '';
		$id           = ctype_digit( $key ) ? (int) $key : 0;
		$post         = $id ? get_post( $id ) : null;
		$action_label = '';
		$themes       = array();

		if ( ! current_user_can( 'publish_lazyblocks' ) || ( 'customize' !== $workflow && ( ! $post || 'lazyblocks' !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) ) ) {
			wp_die( esc_html__( 'You are not allowed to manage this block’s storage.', 'lazy-blocks' ), '', array( 'response' => 403 ) );
		}

		if ( 'restore' === $workflow ) {
			$action_label = __( 'Restore Site Version', 'lazy-blocks' );
		} else {
			if ( ! current_user_can( 'edit_themes' ) || ! lazyblocks()->blocks()->is_allowed_unfiltered_html() ) {
				wp_die( esc_html__( 'You are not allowed to edit theme files.', 'lazy-blocks' ), '', array( 'response' => 403 ) );
			}
			$themes = $this->writable_themes();
			if ( 'customize' === $workflow ) {
				$action_label = __( 'Customize in Child Theme', 'lazy-blocks' );
				$themes       = array_intersect_key( $themes, array( get_stylesheet() => true ) );
			} else {
				$action_label = __( 'Move to Theme', 'lazy-blocks' );
			}
		}

		$error = null;
		if ( isset( $_POST['lzb_storage_nonce'] ) ) {
			check_admin_referer( 'lzb_storage_' . $workflow . '_' . $key, 'lzb_storage_nonce' );
			$theme  = isset( $_POST['lzb_theme'] ) && is_string( $_POST['lzb_theme'] ) ? sanitize_text_field( wp_unslash( $_POST['lzb_theme'] ) ) : '';
			$result = $this->change_storage( $workflow, $post, $key, $theme );
			if ( ! is_wp_error( $result ) ) {
				wp_safe_redirect( $result );
				exit;
			}
			$error = $result->get_error_message();
		}

		require ABSPATH . 'wp-admin/admin-header.php';
		?>
		<div class="wrap">
			<h1><?php echo esc_html( $action_label ); ?></h1>
			<?php if ( $error ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! $themes && 'restore' !== $workflow ) : ?>
				<p><?php esc_html_e( 'There are no writable theme destinations.', 'lazy-blocks' ); ?></p>
			<?php else : ?>
				<form method="post">
					<?php wp_nonce_field( 'lzb_storage_' . $workflow . '_' . $key, 'lzb_storage_nonce' ); ?>
					<?php if ( 'restore' === $workflow ) : ?>
						<p><?php esc_html_e( 'The Site version becomes active again. Your theme files stay in place.', 'lazy-blocks' ); ?></p>
					<?php else : ?>
						<p><?php esc_html_e( 'Existing posts keep the same block name and values.', 'lazy-blocks' ); ?></p>
						<label for="lzb-storage-theme"><?php esc_html_e( 'Destination', 'lazy-blocks' ); ?></label>
						<select name="lzb_theme" id="lzb-storage-theme">
							<?php foreach ( $themes as $theme ) : ?>
								<option value="<?php echo esc_attr( 'theme:' . $theme['theme'] ); ?>"><?php echo esc_html( $theme['label'] . ' / blocks' ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php endif; ?>
					<?php submit_button( $action_label ); ?>
				</form>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( LazyBlocks_Blocks_List_Table::list_url() ); ?>"><?php esc_html_e( 'Back to Blocks', 'lazy-blocks' ); ?></a></p>
		</div>
		<?php
		require ABSPATH . 'wp-admin/admin-footer.php';
	}

	/**
	 * Apply a confirmed change of source.
	 *
	 * @param string       $workflow Storage action.
	 * @param WP_Post|null $post Site definition, when applicable.
	 * @param string       $key Block identifier.
	 * @param string       $theme Destination stylesheet.
	 * @return string|WP_Error Redirect or failure.
	 */
	private function change_storage( $workflow, $post, $key, $theme ) {
		if ( 'restore' === $workflow ) {
			$slug = get_post_meta( $post->ID, '_lazyblocks_theme_backup', true );
			if ( ! $slug || 'draft' !== $post->post_status || ! empty( lazyblocks()->blocks()->get_block( $slug )['id'] ) ) {
				return new WP_Error( 'lzb_restore_unavailable', __( 'The Site recovery copy cannot be restored while another Site definition is active.', 'lazy-blocks' ) );
			}
			$result = wp_update_post(
				array(
					'ID'          => $post->ID,
					'post_status' => 'publish',
				),
				true
			);
			return is_wp_error( $result ) ? $result : get_edit_post_link( $post->ID, 'raw' );
		}

		$file_blocks = lazyblocks()->file_blocks();
		if ( 'customize' === $workflow ) {
			$files = $file_blocks->get_bundle_files( $key );
		} else {
			if ( 'publish' !== $post->post_status ) {
				return new WP_Error( 'lzb_move_inactive', __( 'Activate the Site block before moving it to the theme.', 'lazy-blocks' ) );
			}
			$block = lazyblocks()->blocks()->marshal_block_data_with_controls( $post->ID, $post->post_title );
			$files = $file_blocks->get_export_files( $post, $block['slug'] );
		}
		if ( is_wp_error( $files ) ) {
			return $files;
		}
		$service  = new LazyBlocks_Block_Packages();
		$packages = $service->group_files( $files );
		if ( is_wp_error( $packages ) ) {
			return $packages;
		}
		if ( 'site' === $theme ) {
			return new WP_Error( 'lzb_theme_required', __( 'Choose a writable theme.', 'lazy-blocks' ) );
		}
		$result = $service->install( $packages, $theme, $post ? $post->ID : 0, 'customize' === $workflow ? $key : '' );
		return is_wp_error( $result ) ? $result : $file_blocks->get_editor_url( array_key_first( $packages ) );
	}

	/**
	 * Enqueue block builder scripts.
	 */
	public function block_builder_enqueue_scripts() {
		if ( $this->file_editor || 'lazyblocks' === get_post_type() ) {
			// We also need to enqueue editor script because it contains some essential components and it is not enqueued automatically when there are no blocks available.
			LazyBlocks_Assets::enqueue_script( 'lazyblocks-editor' );

			LazyBlocks_Assets::enqueue_script( 'lazyblocks-block-builder', 'build/block-builder' );
			wp_localize_script(
				'lazyblocks-block-builder',
				'lazyblocksBlockBuilderData',
				array(
					'post_id'             => get_the_ID(),
					'file_editor'         => $this->file_editor,
					'allowed_mime_types'  => get_allowed_mime_types(),
					'controls'            => lazyblocks()->controls()->get_controls(),
					'controls_categories' => lazyblocks()->controls()->get_controls_categories(),
					'icons'               => lazyblocks()->icons()->get_all(),
					'plugin_version'      => LAZY_BLOCKS_VERSION,
					'is_pro'              => lazyblocks()->is_pro(),
					'pro_url'             => lazyblocks()->get_plugin_site_url( array( 'utm_medium' => 'block-builder' ) ),
					'wp_content_dir'      => defined( 'WP_CONTENT_DIR' ) ? str_replace( ABSPATH, '', WP_CONTENT_DIR ) : 'wp-content',
					'preview_styles'      => array_map(
						function ( $handle ) {
							$style = wp_styles()->registered[ $handle ];

							return wp_styles()->_css_href( $style->src, $style->ver, $handle );
						},
						array( 'common', 'media', 'themes' )
					),
				)
			);
		}
	}

	/**
	 * Add script translations.
	 */
	public function enqueue_script_translations() {
		if ( ! function_exists( 'wp_set_script_translations' ) ) {
			return;
		}

		LazyBlocks_Assets::enqueue_script( 'lazyblocks-translation', 'build/editor-translation' );
		wp_set_script_translations( 'lazyblocks-translation', 'lazy-blocks', lazyblocks()->plugin_path() . 'languages' );
	}

	/**
	 * Enqueue block builder styles.
	 */
	public function block_builder_enqueue_styles() {
		if ( is_admin() && ( $this->file_editor || 'lazyblocks' === get_post_type() ) ) {
			$this->enqueue_builder_styles();
		}
	}

	/**
	 * Load styles shared by both block builders.
	 */
	private function enqueue_builder_styles() {
		wp_enqueue_style( 'wp-components' );
		wp_enqueue_style( 'dashicons' );
		LazyBlocks_Assets::enqueue_style( 'lazyblocks-editor' );
		LazyBlocks_Assets::enqueue_style( 'lazyblocks-block-builder', 'build/block-builder' );
		wp_style_add_data( 'lazyblocks-block-builder', 'rtl', 'replace' );
	}

	/**
	 * Whether a post type is managed on the Lazy Blocks admin screens.
	 *
	 * @param string $post_type Post type of the current screen.
	 * @return bool
	 */
	public static function is_plugin_post_type( $post_type ) {
		return in_array( $post_type, array( 'lazyblocks', 'lazyblocks_templates', LazyBlocks_Field_Groups::POST_TYPE ), true );
	}

	/**
	 * Admin navigation.
	 */
	public function in_admin_header() {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return;
		}

		$screen = get_current_screen();

		// Determine if the current page being viewed is "Lazy Blocks" related.
		if (
			! self::is_plugin_post_type( $screen->post_type ?? '' ) ||
			( isset( $screen->is_block_editor ) && $screen->is_block_editor() )
		) {
			return;
		}

		global $submenu, $submenu_file, $plugin_page;

		$parent_slug = 'edit.php?post_type=lazyblocks';
		$tabs        = array();

		// Generate array of navigation items.
		if ( isset( $submenu[ $parent_slug ] ) ) {
			foreach ( $submenu[ $parent_slug ] as $i => $sub_item ) {

				// Check user can access page.
				if ( ! current_user_can( $sub_item[1] ) ) {
					continue;
				}

				// Ignore "Add New".
				if ( 'post-new.php?post_type=lazyblocks' === $sub_item[2] ) {
					continue;
				}

				// Define tab.
				$tab = array(
					'text' => $sub_item[0],
					'url'  => $sub_item[2],
				);

				// Convert submenu slug "test" to "$parent_slug&page=test".
				if ( ! strpos( $sub_item[2], '.php' ) && 0 !== strpos( $sub_item[2], 'https://' ) ) {
					$tab['url'] = add_query_arg( array( 'page' => $sub_item[2] ), $parent_slug );
				}

				// Detect active state.
				if ( $submenu_file === $sub_item[2] || $plugin_page === $sub_item[2] ) {
					$tab['is_active'] = true;
				}

				// Special case for "Add New" page.
				if ( 0 === $i && 'post-new.php?post_type=lazyblocks' === $submenu_file ) {
					$tab['is_active'] = true;
				}

				$tabs[] = $tab;
			}
		}

		// Bail early if set to false.
		if ( false === $tabs ) {
			return;
		}

		// phpcs:ignore
		$logo_url = 'data:image/svg+xml;base64,' . base64_encode( file_get_contents( lazyblocks()->plugin_path() . 'assets/svg/icon-lazyblocks-black.svg' ) );

		?>
		<div class="lzb-admin-toolbar">
			<h2>
				<img src="<?php echo $logo_url; // phpcs:ignore ?>" width="20" height="20">
				<?php echo esc_html__( 'Lazy Blocks', 'lazy-blocks' ); ?>
			</h2>
			<div class="lzb-admin-toolbar-tabs">
				<?php
				foreach ( $tabs as $tab ) {
					printf(
						'<a class="lzb-admin-toolbar-tab%s" href="%s">%s</a>',
						! empty( $tab['is_active'] ) ? ' is-active' : '',
						esc_url( $tab['url'] ),
						// phpcs:ignore
						$tab['text']
					);
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Admin footer text.
	 *
	 * @param string $text The admin footer text.
	 *
	 * @return string
	 */
	public function admin_footer_text( $text ) {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return $text;
		}

		$screen = get_current_screen();

		// Determine if the current page being viewed is "Lazy Blocks" related.
		if ( self::is_plugin_post_type( $screen->post_type ?? '' ) ) {
			// Use RegExp to append "Lazy Blocks" after the <a> element allowing translations to read correctly.
			return preg_replace( '/(<a[\S\s]+?\/a>)/', '$1 ' . esc_attr__( 'and', 'lazy-blocks' ) . ' <a href="https://www.lazyblocks.com/?utm_source=plugin&utm_medium=admin_footer&utm_campaign=link&utm_content=' . LAZY_BLOCKS_VERSION . '" target="_blank">Lazy Blocks</a>', $text, 1 );
		}

		return $text;
	}
}

new LazyBlocks_Admin();
