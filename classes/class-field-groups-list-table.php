<?php
/**
 * Admin list of field groups saved on the site or defined in PHP.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Presents every field group in one list, the same way the Blocks list does.
 */
class LazyBlocks_Field_Groups_List_Table extends LazyBlocks_Definitions_List_Table {
	/**
	 * Definition registry.
	 *
	 * @var LazyBlocks_Field_Groups
	 */
	private $groups;

	/**
	 * Row actions of a saved or PHP definition.
	 *
	 * @var callable
	 */
	private $definition_actions;

	/**
	 * Whether PHP definitions are registered.
	 *
	 * @var bool
	 */
	private $has_code_groups;

	/**
	 * Initialize the list.
	 *
	 * @param LazyBlocks_Field_Groups $groups             Definition registry.
	 * @param callable                $definition_actions Builds the transfer links of a definition.
	 */
	public function __construct( $groups, $definition_actions ) {
		$this->groups             = $groups;
		$this->definition_actions = $definition_actions;
		$this->has_code_groups    = ! empty( $groups->code_groups() );
		parent::__construct(
			array(
				'singular' => 'field_group',
				'plural'   => 'posts',
				'screen'   => get_current_screen(),
			)
		);
	}

	/**
	 * Saved definitions first, then the PHP ones.
	 *
	 * @return array
	 */
	private function rows() {
		$rows     = array();
		$database = $this->groups->database_groups();
		$code     = $this->groups->code_groups();
		$posts    = get_posts(
			array(
				'post_type'      => LazyBlocks_Field_Groups::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
				'posts_per_page' => -1,
			)
		);
		foreach ( $posts as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$group  = $database[ $post->ID ] ?? null;
			$rows[] = array(
				'key'    => 'site:' . $post->ID,
				'source' => 'site',
				'status' => $post->post_status,
				'title'  => $post->post_title,
				'group'  => $group,
				'post'   => $post,
				'error'  => $this->groups->registration_error( $post->ID ),
				'shadow' => $group && isset( $code[ $group['id'] ] ),
			);
		}
		foreach ( $code as $id => $group ) {
			$rows[] = array(
				'key'    => 'php:' . $id,
				'source' => 'php',
				'status' => $group['active'] ? 'publish' : 'draft',
				'title'  => $group['title'],
				'group'  => $group,
				'id'     => $id,
				'error'  => $this->groups->registration_error( $id, true ),
				'shadow' => false,
			);
		}
		return $rows;
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		$columns = array(
			'cb'         => '<input type="checkbox" />',
			'title'      => __( 'Title', 'lazy-blocks' ),
			'post_types' => __( 'Post types', 'lazy-blocks' ),
			'fields'     => __( 'Fields', 'lazy-blocks' ),
			'source'     => __( 'Source', 'lazy-blocks' ),
		);
		if ( ! $this->has_code_groups ) {
			unset( $columns['source'] );
		}
		return $columns;
	}

	/**
	 * Sortable columns.
	 *
	 * @return array
	 */
	protected function get_sortable_columns() {
		return array( 'title' => array( 'title', false ) );
	}

	/**
	 * Prepare search, views and paging.
	 */
	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$order  = isset( $_GET['order'] ) && is_string( $_GET['order'] ) && 'desc' === sanitize_key( wp_unslash( $_GET['order'] ) ) ? -1 : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$this->matching = array_values(
			array_filter(
				$this->rows(),
				static fn( $row ) => ! $search || false !== stripos( $row['title'], $search )
			)
		);
		$rows           = $this->rows_in_view( $this->matching );
		usort(
			$rows,
			static function ( $a, $b ) use ( $order ) {
				$cmp = strnatcasecmp( $a['title'], $b['title'] );
				return $order * ( 0 !== $cmp ? $cmp : strcmp( $a['key'], $b['key'] ) );
			}
		);

		$page_size             = $this->get_items_per_page( 'edit_lzb_field_group_per_page', 20 );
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
	 * Link to the importer beside the bulk actions.
	 *
	 * @param string $which Part of the table navigation.
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		?>
		<div class="alignleft actions">
			<a class="button" href="<?php echo esc_url( admin_url( LazyBlocks_Tools::FIELD_GROUP_IMPORT_PATH ) ); ?>"><?php esc_html_e( 'Import Field Group', 'lazy-blocks' ); ?></a>
		</div>
		<?php
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return $this->status_bulk_actions();
	}

	/**
	 * Checkbox of a saved definition. PHP definitions change in code.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	public function column_cb( $item ) {
		if ( 'site' !== $item['source'] ) {
			return '';
		}
		return sprintf( '<input type="checkbox" name="post[]" value="%d" aria-label="%s" />', $item['post']->ID, esc_attr( $item['title'] ) );
	}

	/**
	 * Render a row.
	 *
	 * @param array $item Row.
	 */
	public function single_row( $item ) {
		printf( '<tr id="%s">', esc_attr( 'site' === $item['source'] ? 'post-' . $item['post']->ID : sanitize_html_class( $item['key'] ) ) );
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * Title with the Inactive label and any registration problem.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	public function column_title( $item ) {
		$title = '' !== $item['title'] ? $item['title'] : __( '(no title)', 'lazy-blocks' );
		$link  = 'site' === $item['source'] && 'trash' !== $item['status'] && ! $item['shadow'] ? get_edit_post_link( $item['post']->ID, 'raw' ) : '';
		$html  = $link ? '<a class="row-title" href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
		$html  = '<strong>' . $html . $this->status_label( $item ) . '</strong>';
		if ( $item['shadow'] ) {
			$html .= '<p class="description">' . esc_html__( 'A field group with this ID is defined in PHP and replaces this one.', 'lazy-blocks' ) . '</p>';
		}
		if ( $item['error'] ) {
			$html .= '<p class="description">' . esc_html( $item['error'] ) . '</p>';
		}
		return $html;
	}

	/**
	 * Row actions in the title column.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Current column.
	 * @param string $primary     Primary column.
	 * @return string
	 */
	protected function handle_row_actions( $item, $column_name, $primary ) {
		if ( $column_name !== $primary ) {
			return '';
		}
		if ( 'php' === $item['source'] ) {
			return $this->row_actions( call_user_func( $this->definition_actions, $item['id'], $item['group'], true ) );
		}

		$post = $item['post'];
		if ( 'trash' === $post->post_status ) {
			return $this->row_actions( $this->trash_actions( $post ) );
		}
		$actions = array();
		if ( ! $item['shadow'] ) {
			$actions['edit'] = '<a href="' . esc_url( get_edit_post_link( $post->ID, 'raw' ) ) . '">' . esc_html__( 'Edit', 'lazy-blocks' ) . '</a>';
		}
		if ( $item['group'] && ! $item['shadow'] ) {
			$actions += call_user_func( $this->definition_actions, (string) $post->ID, $item['group'], false );
		}
		if ( current_user_can( 'delete_post', $post->ID ) ) {
			$actions['trash'] = '<a href="' . esc_url( get_delete_post_link( $post->ID ) ) . '">' . esc_html__( 'Trash', 'lazy-blocks' ) . '</a>';
		}
		return $this->row_actions( $actions );
	}

	/**
	 * Other columns.
	 *
	 * @param array  $item   Row.
	 * @param string $column Column key.
	 * @return string
	 */
	public function column_default( $item, $column ) {
		$group = $item['group'];
		switch ( $column ) {
			case 'post_types':
				if ( ! $group ) {
					return '—';
				}
				$labels = array();
				foreach ( $group['post_types'] as $type ) {
					$object   = get_post_type_object( $type );
					$labels[] = $object ? $object->labels->name : $type;
				}
				return esc_html( $labels ? implode( ', ', $labels ) : '—' );
			case 'fields':
				return $group ? esc_html( number_format_i18n( count( $group['controls'] ) ) ) : '—';
			case 'source':
				$icon  = 'php' === $item['source'] ? 'dashicons-editor-code' : 'dashicons-admin-site-alt3';
				$label = 'php' === $item['source'] ? __( 'PHP', 'lazy-blocks' ) : __( 'Site', 'lazy-blocks' );
				return '<span class="lzb-block-source"><span class="dashicons ' . esc_attr( $icon ) . '" aria-hidden="true"></span>' . esc_html( $label ) . '</span>';
		}
		return '';
	}

	/**
	 * URL of the list.
	 *
	 * @return string
	 */
	public static function list_url() {
		return admin_url( 'edit.php?post_type=' . LazyBlocks_Field_Groups::POST_TYPE );
	}
}
