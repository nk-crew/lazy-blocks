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
	 * Screen hook for the file block builder.
	 *
	 * @var string|false
	 */
	private $file_builder_hook = false;

	/**
	 * LazyBlocks_Admin constructor.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'admin_menu' ), 11 );
		add_action( 'admin_menu', array( $this, 'maybe_hide_menu_item' ), 12 );

		// Add Pro link to plugins page and menu.
		add_filter( 'plugin_action_links_' . lazyblocks()->plugin_basename(), array( $this, 'add_go_pro_link_plugins_page' ) );

		add_action( 'admin_enqueue_scripts', array( $this, 'admin_enqueue_scripts' ) );
		add_action( 'admin_notices', array( $this, 'show_file_blocks' ) );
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
		$parent                  = 'edit.php?post_type=lazyblocks';
		$this->file_builder_hook = add_submenu_page(
			$parent,
			__( 'Edit File Block', 'lazy-blocks' ),
			__( 'Edit File Block', 'lazy-blocks' ),
			'edit_lazyblocks',
			'lazyblocks_file_block',
			array( $this, 'render_file_block_builder' )
		);
		remove_submenu_page( $parent, 'lazyblocks_file_block' );
		if ( $this->file_builder_hook ) {
			add_action( 'load-' . $this->file_builder_hook, array( $this, 'load_file_block_builder' ) );
		}

		// Documentation menu link.
		add_submenu_page(
			'edit.php?post_type=lazyblocks',
			esc_html__( 'Documentation', 'lazy-blocks' ),
			esc_html__( 'Documentation', 'lazy-blocks' ),
			'manage_options',
			lazyblocks()->get_plugin_site_url(
				array(
					'sub_path'     => 'docs/overview/',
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
	 *
	 * @param string $hook Current admin page hook.
	 */
	public function admin_enqueue_scripts( $hook = '' ) {
		LazyBlocks_Assets::enqueue_style( 'lazyblocks-admin', 'build/admin-style' );
		wp_style_add_data( 'lazyblocks-admin', 'rtl', 'replace' );

		if ( $hook === $this->file_builder_hook ) {
			wp_enqueue_media();
			$this->block_builder_enqueue_scripts( $this->get_file_block_slug() );
			$this->enqueue_builder_styles();
			do_action( 'lzb/file_block_editor_assets' );
		}
	}

	/**
	 * Get the requested block name for the file builder.
	 *
	 * @return string
	 */
	private function get_file_block_slug() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$slug = isset( $_GET['block'] ) && is_string( $_GET['block'] ) ? wp_unslash( $_GET['block'] ) : '';
		return preg_match( '~^[a-z][a-z0-9-]*/[a-z][a-z0-9-]*$~D', $slug ) ? $slug : '';
	}

	/**
	 * Render the file block editor mount.
	 */
	public function render_file_block_builder() {
		echo '<div class="wrap"><div id="lazyblocks-file-builder"></div></div>';
	}

	/**
	 * Set the title for the hidden file block editor screen.
	 */
	public function load_file_block_builder() {
		$GLOBALS['title'] = __( 'Edit File Block', 'lazy-blocks' );
		if ( ! $this->get_file_block_slug() ) {
			wp_die( esc_html__( 'Block folder not found.', 'lazy-blocks' ), '', array( 'response' => 404 ) );
		}
	}

	/**
	 * List file-backed definitions beside database blocks.
	 */
	public function show_file_blocks() {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-lazyblocks' !== $screen->id || ! current_user_can( 'edit_lazyblocks' ) ) {
			return;
		}

		$files   = lazyblocks()->file_blocks();
		$bundles = $files->get_bundles();
		$issues  = $files->get_issues();
		if ( ! $bundles && ! $issues ) {
			return;
		}

		foreach ( $issues as $issue ) {
			printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $issue ) );
		}

		if ( ! $bundles ) {
			return;
		}

		?>
		<div class="wrap">
			<h2><?php esc_html_e( 'File Blocks', 'lazy-blocks' ); ?></h2>
			<table class="widefat striped">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Title', 'lazy-blocks' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Slug', 'lazy-blocks' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Source', 'lazy-blocks' ); ?></th>
				</tr></thead>
				<tbody>
				<?php
				foreach ( $bundles as $slug => $bundle ) {
					$url   = add_query_arg(
						array(
							'post_type' => 'lazyblocks',
							'page'      => 'lazyblocks_file_block',
							'block'     => rawurlencode( $slug ),
						),
						admin_url( 'edit.php' )
					);
					$label = 'edit_themes' === $bundle['capability'] ? __( 'Theme files', 'lazy-blocks' ) : __( 'Plugin files', 'lazy-blocks' );
					$block = lazyblocks()->blocks()->get_block( $slug );
					?>
					<tr>
						<td><strong><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $bundle['definition']['title'] ); ?></a></strong></td>
						<td><code><?php echo esc_html( $slug ); ?></code></td>
						<td>
							<?php echo esc_html( $label ); ?>
							<?php if ( empty( $block['file_backed'] ) || $bundle['duplicate'] ) : ?>
								<p><?php esc_html_e( 'Another block uses this name. Editing is disabled.', 'lazy-blocks' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<?php
				}
				?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Enqueue block builder scripts.
	 *
	 * @param string $file_block Full name of the block on the file editor screen.
	 */
	public function block_builder_enqueue_scripts( $file_block = '' ) {
		if ( $file_block || 'lazyblocks' === get_post_type() ) {
			// We also need to enqueue editor script because it contains some essential components and it is not enqueued automatically when there are no blocks available.
			LazyBlocks_Assets::enqueue_script( 'lazyblocks-editor' );

			LazyBlocks_Assets::enqueue_script( 'lazyblocks-block-builder', 'build/block-builder' );
			wp_localize_script(
				'lazyblocks-block-builder',
				'lazyblocksBlockBuilderData',
				array(
					'post_id'             => get_the_ID(),
					'file_block'          => $file_block,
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
		if ( is_admin() && 'lazyblocks' === get_post_type() ) {
			$this->enqueue_builder_styles();
		}
	}

	/**
	 * Load styles shared by both block builders.
	 */
	private function enqueue_builder_styles() {
		wp_enqueue_style( 'wp-components' );
		LazyBlocks_Assets::enqueue_style( 'lazyblocks-editor' );
		LazyBlocks_Assets::enqueue_style( 'lazyblocks-block-builder', 'build/block-builder' );
		wp_style_add_data( 'lazyblocks-block-builder', 'rtl', 'replace' );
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
			! isset( $screen->post_type ) ||
			'lazyblocks' !== $screen->post_type ||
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
		if ( isset( $screen->post_type ) && 'lazyblocks' === $screen->post_type ) {
			// Use RegExp to append "Lazy Blocks" after the <a> element allowing translations to read correctly.
			return preg_replace( '/(<a[\S\s]+?\/a>)/', '$1 ' . esc_attr__( 'and', 'lazy-blocks' ) . ' <a href="https://www.lazyblocks.com/?utm_source=plugin&utm_medium=admin_footer&utm_campaign=link&utm_content=' . LAZY_BLOCKS_VERSION . '" target="_blank">Lazy Blocks</a>', $text, 1 );
		}

		return $text;
	}
}

new LazyBlocks_Admin();
