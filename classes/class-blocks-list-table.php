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
	 * Initialize the Blocks list.
	 */
	public function __construct() {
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
		$posts   = get_posts(
			array(
				'post_type'      => 'lazyblocks',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'posts_per_page' => -1,
			)
		);
		$rows    = array();
		$backups = array();
		$blocks  = lazyblocks()->blocks();
		foreach ( $posts as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}

			$block   = $blocks->marshal_block_data_with_controls( $post->ID, $post->post_title );
			$backup  = get_post_meta( $post->ID, '_lazyblocks_theme_backup', true );
			$slug    = $block['slug'];
			$restore = 'draft' === $post->post_status && $backup ? $post->ID : 0;
			if ( $restore ) {
				$backups[ $slug ] = $restore;
			}

			$key = 'trash' === $post->post_status || 'lazyblock/' === $slug ? 'site:' . $post->ID : $slug;
			$row = array(
				'key'         => 'site:' . $post->ID,
				'source'      => 'site',
				'label'       => __( 'Site', 'lazy-blocks' ),
				'status'      => $post->post_status,
				'block'       => $block,
				'post'        => $post,
				'backup'      => $restore,
				'conflict'    => false,
			);
			if ( ! isset( $rows[ $key ] ) || ( 'publish' === $row['status'] && 'publish' !== $rows[ $key ]['status'] ) ) {
				$rows[ $key ] = $row;
			}
		}

		foreach ( lazyblocks()->file_blocks()->get_bundles() as $slug => $bundle ) {
			$active = $blocks->get_block( $slug );
			if ( isset( $rows[ $slug ] ) && 'publish' === $rows[ $slug ]['status'] ) {
				$rows[ $slug ]['conflict'] = true;
				continue;
			}

			$block         = $active && ! empty( $active['file_backed'] ) ? $active : $bundle['definition'];
			$block['icon'] = $blocks->prepare_block_icon( $bundle['definition']['icon'] ?? '' );
			$rows[ $slug ] = array(
				'key'      => 'file:' . $slug,
				'source'   => isset( $bundle['theme'] ) ? 'theme' : 'plugin',
				'label'    => $bundle['label'],
				'status'   => ! empty( $active['file_backed'] ) ? 'publish' : 'draft',
				'block'    => $block,
				'bundle'   => $bundle,
				'backup'   => $backups[ $slug ] ?? 0,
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
		return array(
			'cb'          => '<input type="checkbox" />',
			'title'       => __( 'Title', 'lazy-blocks' ),
			'slug'        => __( 'Slug', 'lazy-blocks' ),
			'source'      => __( 'Source', 'lazy-blocks' ),
			'category'    => __( 'Category', 'lazy-blocks' ),
			'description' => __( 'Description', 'lazy-blocks' ),
		);
	}

	/**
	 * Columns that support sorting.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array(
			'title'  => array( 'title', false ),
			'slug'   => array( 'slug', false ),
			'source' => array( 'source', false ),
		);
	}

	/**
	 * Prepare searches, views and paging across every storage type.
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$source = isset( $_GET['source'] ) && is_string( $_GET['source'] ) ? sanitize_key( wp_unslash( $_GET['source'] ) ) : '';
		$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$status = isset( $_GET['post_status'] ) && is_string( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';
		$column = isset( $_GET['orderby'] ) && is_string( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'title';
		$order  = isset( $_GET['order'] ) && is_string( $_GET['order'] ) && 'desc' === sanitize_key( wp_unslash( $_GET['order'] ) ) ? -1 : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$this->matching = array_values(
			array_filter(
				$this->rows(),
				static function ( $row ) use ( $source, $search ) {
					$text = implode( ' ', array( $row['block']['title'] ?? '', $row['block']['slug'], $row['label'], $row['block']['description'] ?? '' ) );
					return ( ! $source || $source === $row['source'] ) && ( ! $search || false !== stripos( $text, $search ) );
				}
			)
		);
		$rows           = array_values( array_filter( $this->matching, static fn( $row ) => $status ? self::matches_status( $row, $status ) : 'trash' !== $row['status'] ) );
		usort(
			$rows,
			static function ( $a, $b ) use ( $column, $order ) {
				$key = 'slug' === $column ? 'slug' : 'title';
				$cmp = 'source' === $column ? strnatcasecmp( $a['label'], $b['label'] ) : strnatcasecmp( $a['block'][ $key ] ?? '', $b['block'][ $key ] ?? '' );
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
	 * Render the name and row actions.
	 *
	 * @param array $item Block row.
	 * @return string
	 */
	public function column_title( $item ) {
		$slug    = $item['block']['slug'];
		$title   = $item['block']['title'] ? $item['block']['title'] : __( '(no title)', 'lazy-blocks' );
		$actions = array();
		$post    = $item['post'] ?? null;
		$url     = $post ? get_edit_post_link( $post->ID, 'raw' ) : self::editor_url( $slug );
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

		$title = $url && 'trash' !== $item['status'] ? '<a class="row-title" href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
		$icon  = $item['block']['icon'] ?? '';
		if ( str_starts_with( $icon, 'dashicons' ) ) {
			$icon = '<span class="' . esc_attr( $icon ) . '" aria-hidden="true"></span>';
		}
		$label = in_array( $item['status'], array( 'publish', 'trash' ), true ) ? '' : ' <span class="post-state">' . esc_html__( 'Inactive', 'lazy-blocks' ) . '</span>';

		$toggle = '<button type="button" class="toggle-row"><span class="screen-reader-text">' . esc_html__( 'Show more details', 'lazy-blocks' ) . '</span></button>';
		return '<strong>' . $icon . $title . $label . '</strong>' . $this->row_actions( $actions ) . $toggle;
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
			$icons = array(
				'site'   => 'dashicons-admin-site-alt3',
				'theme'  => 'dashicons-admin-appearance',
				'plugin' => 'dashicons-admin-plugins',
			);
			$text  = '<span class="dashicons ' . esc_attr( $icons[ $item['source'] ] ) . '" aria-hidden="true"></span> ' . esc_html( $item['label'] );
			if ( $item['conflict'] ) {
				$text .= '<p class="description">' . esc_html__( 'Another definition uses this name.', 'lazy-blocks' ) . '</p>';
			}
			return $text;
		}

		$value = $item['block'][ $column ] ?? '';
		return 'slug' === $column ? '<code>' . esc_html( $value ) . '</code>' : esc_html( $value );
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

	/**
	 * Link to the standard editor for a file block.
	 *
	 * @param string $slug Full block name.
	 * @return string
	 */
	public static function editor_url( $slug ) {
		return add_query_arg(
			array(
				'post_type'       => 'lazyblocks',
				'action'          => 'edit',
				'lazyblocks_file' => rawurlencode( $slug ),
			),
			admin_url( 'post.php' )
		);
	}
}
