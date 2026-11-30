<?php
/**
 * Native admin listing for Site and file blocks.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Present every managed block in one list.
 */
class LazyBlocks_Blocks_List_Table extends WP_List_Table {
	/**
	 * Rows matching the selected storage and search.
	 *
	 * @var array
	 */
	private $matching = array();

	/**
	 * Selected storage filter.
	 *
	 * @var string
	 */
	private $source = '';

	/**
	 * Whether file definitions are available on this site.
	 *
	 * @var bool
	 */
	private $has_file_sources = false;

	/**
	 * Initialize the Blocks list.
	 */
	public function __construct() {
		$this->has_file_sources = ! empty( lazyblocks()->file_blocks()->get_bundles() );
		parent::__construct(
			array(
				'singular' => 'block',
				'plural'   => 'posts',
				'screen'   => get_current_screen(),
			)
		);
	}

	/**
	 * Project active definitions and attach inactive Site backups.
	 *
	 * @return array
	 */
	private function rows() {
		$posts         = get_posts(
			array(
				'post_type'      => 'lazyblocks',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'posts_per_page' => -1,
			)
		);
		$rows          = array();
		$backups       = array();
		$blocks        = lazyblocks()->blocks();
		$active_blocks = array_column( $blocks->get_blocks(), null, 'slug' );
		foreach ( $posts as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}

			$block   = $blocks->marshal_block_data_with_controls( $post->ID, $post->post_title );
			$backup  = get_post_meta( $post->ID, '_lazyblocks_theme_backup', true );
			$slug    = $block['slug'];
			$restore = 'draft' === $post->post_status && $slug === $backup ? $post->ID : 0;
			if ( $restore ) {
				$backups[ $slug ] = $restore;
			}

			$key          = 'site:' . $post->ID;
			$active       = $active_blocks[ $slug ] ?? null;
			$conflict     = $active && ( $active['id'] ?? null ) !== $post->ID;
			$rows[ $key ] = array(
				'key'         => $key,
				'source'      => 'site',
				'label'       => __( 'Site', 'lazy-blocks' ),
				'status'      => 'publish' === $post->post_status && $conflict ? 'draft' : $post->post_status,
				'block'       => $block,
				'post'        => $post,
				'backup'      => $restore,
				'conflict'    => $conflict && 'trash' !== $post->post_status,
			);
		}

		foreach ( lazyblocks()->file_blocks()->get_bundles() as $slug => $bundle ) {
			$active   = $active_blocks[ $slug ] ?? null;
			$site_key = 'site:' . ( $active['id'] ?? 0 );
			$site_row = $rows[ $site_key ] ?? null;
			if ( $site_row && 'publish' === $site_row['status'] && $slug === $site_row['block']['slug'] ) {
				$rows[ $site_key ]['conflict'] = true;
				continue;
			}
			$backup = $backups[ $slug ] ?? 0;
			if ( $backup && ! empty( $active['file_backed'] ) ) {
				unset( $rows[ 'site:' . $backup ] );
			}

			$block                   = $active && ! empty( $active['file_backed'] ) ? $active : $bundle['definition'];
			$block['icon']           = $blocks->prepare_block_icon( $bundle['definition']['icon'] ?? '' );
			$rows[ 'file:' . $slug ] = array(
				'key'      => 'file:' . $slug,
				'source'   => isset( $bundle['theme'] ) ? 'theme' : 'plugin',
				'label'    => $bundle['label'],
				'status'   => ! empty( $active['file_backed'] ) ? 'publish' : 'draft',
				'block'    => $block,
				'bundle'   => $bundle,
				'backup'   => $backup,
				'conflict' => $bundle['duplicate'] || empty( $active['file_backed'] ),
			);
		}

		return array_values( $rows );
	}

	/**
	 * Columns shared by file and Site records.
	 *
	 * @return array
	 */
	public function get_columns() {
		$columns = array(
			'cb'          => '<input type="checkbox" />',
			'title'       => __( 'Title', 'lazy-blocks' ),
			'slug'        => __( 'Slug', 'lazy-blocks' ),
			'source'      => __( 'Source', 'lazy-blocks' ),
			'category'    => __( 'Category', 'lazy-blocks' ),
			'description' => __( 'Description', 'lazy-blocks' ),
		);
		if ( ! $this->has_file_sources ) {
			unset( $columns['source'] );
		}
		return $columns;
	}

	/**
	 * Columns that support sorting.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		$columns = array(
			'title'  => array( 'title', false ),
			'slug'   => array( 'slug', false ),
			'source' => array( 'source', false ),
		);
		if ( ! $this->has_file_sources ) {
			unset( $columns['source'] );
		}
		return $columns;
	}

	/**
	 * Prepare searches, views and paging across every storage type.
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$this->source = $this->has_file_sources && isset( $_GET['source'] ) && is_string( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '';
		$search       = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$status       = isset( $_GET['post_status'] ) && is_string( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';
		$column       = isset( $_GET['orderby'] ) && is_string( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'title';
		$order        = isset( $_GET['order'] ) && is_string( $_GET['order'] ) && 'desc' === sanitize_key( wp_unslash( $_GET['order'] ) ) ? -1 : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( 'source' === $column && ! $this->has_file_sources ) {
			$column = 'title';
		}

		$this->matching = array_values(
			array_filter(
				$this->rows(),
				function ( $row ) use ( $search ) {
					$text = implode( ' ', array( $row['block']['title'] ?? '', $row['block']['slug'], $row['label'], $row['block']['description'] ?? '' ) );
					return ( ! $this->source || $this->source === $row['source'] ) && ( ! $search || false !== stripos( $text, $search ) );
				}
			)
		);
		$rows           = array_values( array_filter( $this->matching, static fn( $row ) => $status ? self::matches_status( $row, $status ) : 'trash' !== $row['status'] ) );
		usort(
			$rows,
			static function ( $a, $b ) use ( $column, $order ) {
				if ( ! in_array( $column, array( 'slug', 'source' ), true ) ) {
					return $order * LazyBlocks_Blocks::compare_admin_block_titles( $a['block']['title'] ?? '', $b['block']['title'] ?? '', $a['key'], $b['key'] );
				}
				$cmp = 'source' === $column ? strnatcasecmp( $a['label'], $b['label'] ) : strnatcasecmp( $a['block']['slug'], $b['block']['slug'] );
				return $order * ( 0 !== $cmp ? $cmp : strcmp( $a['key'], $b['key'] ) );
			}
		);

		$page_size             = $this->get_items_per_page( 'edit_lazyblocks_per_page', 20 );
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'title' );
		$this->set_pagination_args(
			array(
				'total_items' => count( $rows ),
				'per_page'    => $page_size,
			)
		);
		$this->items = array_slice( $rows, ( $this->get_pagenum() - 1 ) * $page_size, $page_size );
	}

	/**
	 * Place the storage filter alongside the native bulk controls.
	 *
	 * @param string $which Part of the table navigation.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which || ! $this->has_file_sources ) {
			return;
		}
		$sources = array(
			''       => __( 'All sources', 'lazy-blocks' ),
			'site'   => __( 'Site', 'lazy-blocks' ),
			'theme'  => __( 'Theme', 'lazy-blocks' ),
			'plugin' => __( 'Plugin', 'lazy-blocks' ),
		);
		?>
		<div class="alignleft actions lzb-storage-filter">
			<label class="screen-reader-text" for="lzb-storage-filter"><?php esc_html_e( 'Filter by storage', 'lazy-blocks' ); ?></label>
			<select name="source" id="lzb-storage-filter" form="lzb-block-filters">
				<?php foreach ( $sources as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $this->source, $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php
			submit_button(
				__( 'Filter', 'lazy-blocks' ),
				'',
				'filter_action',
				false,
				array(
					'id'   => 'post-query-submit',
					'form' => 'lzb-block-filters',
				)
			);
			?>
		</div>
		<?php
	}

	/**
	 * Match the Blocks status views.
	 *
	 * @param array  $row Block row.
	 * @param string $status Requested status.
	 * @return bool
	 */
	private static function matches_status( $row, $status ) {
		if ( 'draft' === $status ) {
			return ! in_array( $row['status'], array( 'publish', 'trash' ), true );
		}
		return $row['status'] === $status;
	}

	/**
	 * Status views for the combined list.
	 *
	 * @return array
	 */
	protected function get_views() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		$current = isset( $_GET['post_status'] ) && is_string( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';
		$views   = array();
		foreach ( array(
			''        => __( 'All', 'lazy-blocks' ),
			'publish' => __( 'Active', 'lazy-blocks' ),
			'draft'   => __( 'Inactive', 'lazy-blocks' ),
			'trash'   => __( 'Trash', 'lazy-blocks' ),
		) as $status => $label ) {
			$count = count( array_filter( $this->matching, static fn( $row ) => $status ? self::matches_status( $row, $status ) : 'trash' !== $row['status'] ) );
			if ( 'trash' === $status && ! $count ) {
				continue;
			}
			$url              = $status ? add_query_arg(
				array(
					'post_status' => $status,
					'paged'       => false,
				)
			) : remove_query_arg( array( 'post_status', 'paged' ) );
			$views[ $status ] = sprintf( '<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>', esc_url( $url ), $current === $status ? ' class="current" aria-current="page"' : '', esc_html( $label ), esc_html( number_format_i18n( $count ) ) );
		}
		return $views;
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		$view = isset( $_GET['post_status'] ) && is_string( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';
		if ( 'trash' === $view ) {
			return array(
				'untrash' => __( 'Restore', 'lazy-blocks' ),
				'delete'  => __( 'Delete Permanently', 'lazy-blocks' ),
			);
		}
		return array(
			'export'     => __( 'Export Block', 'lazy-blocks' ),
			'activate'   => __( 'Activate', 'lazy-blocks' ),
			'deactivate' => __( 'Deactivate', 'lazy-blocks' ),
			'trash'      => __( 'Move to Trash', 'lazy-blocks' ),
		);
	}

	/**
	 * Native checkbox column.
	 *
	 * @param array $item Block row.
	 * @return string
	 */
	public function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="blocks[]" value="%s" aria-label="%s" />', esc_attr( $item['key'] ), esc_attr( $item['block']['title'] ?? '' ) );
	}

	/**
	 * Render a block row.
	 *
	 * @param array $item Block row.
	 */
	public function single_row( $item ) {
		printf( '<tr id="%s">', esc_attr( isset( $item['post'] ) ? 'post-' . $item['post']->ID : $item['key'] ) );
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * Render the block name.
	 *
	 * @param array $item Block row.
	 * @return string
	 */
	public function column_title( $item ) {
		$title = $item['block']['title'] ? $item['block']['title'] : __( '(no title)', 'lazy-blocks' );
		$post  = $item['post'] ?? null;
		$url   = $post ? get_edit_post_link( $post->ID, 'raw' ) : lazyblocks()->file_blocks()->get_editor_url( $item['block']['slug'] );
		$title = $url && 'trash' !== $item['status'] ? '<a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
		$icon  = $item['block']['icon'] ?? '';
		if ( str_starts_with( $icon, 'dashicons' ) ) {
			$icon = '<span class="' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
		}
		$label = in_array( $item['status'], array( 'publish', 'trash' ), true ) ? '' : ' <span class="post-state">' . esc_html__( 'Inactive', 'lazy-blocks' ) . '</span>';
		$html  = '<strong class="lzb-block-list-title">' . ( $icon ? '<span class="lzb-block-list-icon" aria-hidden="true">' . $icon . '</span>' : '' ) . '<span>' . $title . $label . '</span></strong>';
		if ( $this->has_file_sources ) {
			$html .= '<div class="lzb-mobile-source">' . $this->source_label( $item ) . '</div>';
		} elseif ( $item['conflict'] ) {
			$html .= $this->source_conflict();
		}
		return $html;
	}

	/**
	 * Render primary row actions through the native list table callback.
	 *
	 * @param array  $item Block row.
	 * @param string $column_name Column being rendered.
	 * @param string $primary Primary column.
	 * @return string
	 */
	protected function handle_row_actions( $item, $column_name, $primary ) {
		if ( $column_name !== $primary ) {
			return '';
		}

		$slug    = $item['block']['slug'];
		$post    = $item['post'] ?? null;
		$url     = $post ? get_edit_post_link( $post->ID, 'raw' ) : lazyblocks()->file_blocks()->get_editor_url( $slug );
		$actions = array();
		if ( $post ) {
			if ( 'trash' === $post->post_status ) {
				$actions['untrash'] = '<a href="' . esc_url(
					wp_nonce_url(
						add_query_arg(
							array(
								'action' => 'untrash',
								'post'   => $post->ID,
							),
							admin_url( 'post.php' )
						),
						'untrash-post_' . $post->ID
					)
				) . '">' . esc_html__( 'Restore', 'lazy-blocks' ) . '</a>';
				$actions['delete']  = '<a href="' . esc_url( get_delete_post_link( $post->ID, '', true ) ) . '">' . esc_html__( 'Delete Permanently', 'lazy-blocks' ) . '</a>';
			} else {
				$actions['edit'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Edit', 'lazy-blocks' ) . '</a>';
				if ( current_user_can( 'delete_post', $post->ID ) ) {
					$actions['trash'] = '<a href="' . esc_url( get_delete_post_link( $post->ID ) ) . '">' . esc_html__( 'Trash', 'lazy-blocks' ) . '</a>';
				}
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Preserve the WordPress list table hook.
				$actions = apply_filters( 'post_row_actions', $actions, $post );
				if ( 'publish' === $post->post_status && ! $item['conflict'] && current_user_can( 'edit_themes' ) ) {
					$actions['move'] = $this->action_link( 'move', $post->ID, __( 'Move to Theme…', 'lazy-blocks' ) );
				}
			}
		} else {
			$actions['edit'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Edit', 'lazy-blocks' ) . '</a>';
			if ( current_user_can( $item['bundle']['capability'] ) && ! $item['conflict'] ) {
				$export_url        = add_query_arg(
					array(
						'lazyblocks_export_files'  => array( rawurlencode( $slug ) ),
						'lazyblocks_export_format' => 'zip',
						'lazyblocks_export_nonce'  => wp_create_nonce( 'lzb-export-blocks-nonce' ),
					),
					self::list_url()
				);
				$actions['export'] = '<a href="' . esc_url( $export_url ) . '">' . esc_html__( 'Export Block', 'lazy-blocks' ) . '</a>';
			}
			if ( ! empty( $item['bundle']['parent'] ) && ! $item['conflict'] && current_user_can( 'edit_themes' ) ) {
				$actions['customize'] = $this->action_link( 'customize', $slug, __( 'Customize in Child Theme…', 'lazy-blocks' ) );
			}
		}
		if ( $item['backup'] ) {
			$actions['restore_site'] = $this->action_link( 'restore', $item['backup'], __( 'Restore Site Version…', 'lazy-blocks' ) );
		}

		return $actions ? $this->row_actions( $actions ) : parent::handle_row_actions( $item, $column_name, $primary );
	}

	/**
	 * Render other columns.
	 *
	 * @param array  $item Block row.
	 * @param string $column Column key.
	 * @return string
	 */
	public function column_default( $item, $column ) {
		if ( 'source' === $column ) {
			$text = $this->source_label( $item );
			if ( $item['conflict'] ) {
				$text .= $this->source_conflict();
			}
			return $text;
		}

		$value = $item['block'][ $column ] ?? '';
		return 'slug' === $column ? '<code>' . esc_html( $value ) . '</code>' : esc_html( $value );
	}

	/**
	 * Explain why another definition is active.
	 *
	 * @return string
	 */
	private function source_conflict() {
		return '<p class="description">' . esc_html__( 'Another definition uses this name.', 'lazy-blocks' ) . '</p>';
	}

	/**
	 * Render the source label for a block.
	 *
	 * @param array $item Block row.
	 * @return string
	 */
	private function source_label( $item ) {
		$icons = array(
			'site'   => 'dashicons-admin-site-alt3',
			'theme'  => 'dashicons-admin-appearance',
			'plugin' => 'dashicons-admin-plugins',
		);
		return '<span class="lzb-block-source"><span class="dashicons ' . esc_attr( $icons[ $item['source'] ] ) . '" aria-hidden="true"></span>' . esc_html( $item['label'] ) . '</span>';
	}

	/**
	 * Link to a storage confirmation screen.
	 *
	 * @param string     $action Storage action.
	 * @param string|int $key Block identifier.
	 * @param string     $label Action label.
	 * @return string
	 */
	private function action_link( $action, $key, $label ) {
		$url = add_query_arg(
			array(
				'lzb_storage' => $action,
				'block'       => rawurlencode( (string) $key ),
			),
			self::list_url()
		);
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * URL of the managed block list.
	 *
	 * @return string
	 */
	public static function list_url() {
		return admin_url( 'edit.php?post_type=lazyblocks' );
	}
}
