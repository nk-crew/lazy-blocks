<?php
/**
 * Shared admin list for definitions that authors activate and deactivate.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Status views, the Inactive label and activation bulk actions shared by the Blocks and Field Groups lists.
 */
abstract class LazyBlocks_Definitions_List_Table extends WP_List_Table {
	/**
	 * Rows matching the search and source filters, before the status view.
	 *
	 * @var array
	 */
	protected $matching = array();

	/**
	 * Requested status view.
	 *
	 * @return string
	 */
	public static function requested_status() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		return isset( $_GET['post_status'] ) && is_string( $_GET['post_status'] ) ? sanitize_key( wp_unslash( $_GET['post_status'] ) ) : '';
	}

	/**
	 * Whether a row belongs to a status view.
	 *
	 * @param array  $row Row with a `status`.
	 * @param string $status Requested status.
	 * @return bool
	 */
	protected static function matches_status( $row, $status ) {
		if ( ! $status ) {
			return 'trash' !== $row['status'];
		}
		if ( 'draft' === $status ) {
			return ! in_array( $row['status'], array( 'publish', 'trash' ), true );
		}
		return $row['status'] === $status;
	}

	/**
	 * Rows of the requested status view.
	 *
	 * @param array $rows Matching rows.
	 * @return array
	 */
	protected function rows_in_view( $rows ) {
		$status = self::requested_status();
		return array_values( array_filter( $rows, static fn( $row ) => self::matches_status( $row, $status ) ) );
	}

	/**
	 * CSS classes of the table.
	 *
	 * @return array
	 */
	protected function get_table_classes() {
		return array_merge( parent::get_table_classes(), array( 'lzb-definitions-list' ) );
	}

	/**
	 * All, Active, Inactive and Trash views.
	 *
	 * @return array
	 */
	protected function get_views() {
		$current = self::requested_status();
		$views   = array();
		foreach ( array(
			''        => __( 'All', 'lazy-blocks' ),
			'publish' => __( 'Active', 'lazy-blocks' ),
			'draft'   => __( 'Inactive', 'lazy-blocks' ),
			'trash'   => __( 'Trash', 'lazy-blocks' ),
		) as $status => $label ) {
			$count = count( array_filter( $this->matching, static fn( $row ) => self::matches_status( $row, $status ) ) );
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
	 * Activation and trash bulk actions of the current view.
	 *
	 * @return array
	 */
	protected function status_bulk_actions() {
		if ( 'trash' === self::requested_status() ) {
			return array(
				'untrash' => __( 'Restore', 'lazy-blocks' ),
				'delete'  => __( 'Delete Permanently', 'lazy-blocks' ),
			);
		}
		return array(
			'activate'   => __( 'Activate', 'lazy-blocks' ),
			'deactivate' => __( 'Deactivate', 'lazy-blocks' ),
			'trash'      => __( 'Move to Trash', 'lazy-blocks' ),
		);
	}

	/**
	 * Label after the title of a row that is not active.
	 *
	 * @param array $item Row with a `status`.
	 * @return string
	 */
	protected function status_label( $item ) {
		return in_array( $item['status'], array( 'publish', 'trash' ), true ) ? '' : ' <span class="post-state">' . esc_html__( 'Inactive', 'lazy-blocks' ) . '</span>';
	}

	/**
	 * Restore and permanent delete links of a trashed post.
	 *
	 * @param WP_Post $post Trashed post.
	 * @return array
	 */
	protected function trash_actions( $post ) {
		return array(
			'untrash' => '<a href="' . esc_url(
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
			) . '">' . esc_html__( 'Restore', 'lazy-blocks' ) . '</a>',
			'delete'  => '<a href="' . esc_url( get_delete_post_link( $post->ID, '', true ) ) . '">' . esc_html__( 'Delete Permanently', 'lazy-blocks' ) . '</a>',
		);
	}
}
