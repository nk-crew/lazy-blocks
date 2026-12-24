<?php
/**
 * LazyBlocks tools.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LazyBlocks_Tools class. Class to work with LazyBlocks CPT.
 */
class LazyBlocks_Tools {
	const FIELD_GROUP_IMPORT_PATH = 'edit.php?post_type=lazyblocks&page=lazyblocks_tools#lzb-import-field-group';

	/**
	 * Admin notices
	 *
	 * @var array
	 */
	private $notices = array();

	/**
	 * Destination carried through the import result.
	 *
	 * @var string
	 */
	private $import_destination = 'site';

	/**
	 * Field group transfer service.
	 *
	 * @var LazyBlocks_Field_Group_Admin
	 */
	private $field_groups;

	/**
	 * Error shown beside the field group file picker.
	 *
	 * @var string
	 */
	private $field_group_import_error = '';

	/**
	 * LazyBlocks_Tools constructor.
	 *
	 * @param LazyBlocks_Field_Group_Admin $field_groups Field group transfer service.
	 */
	public function __construct( $field_groups ) {
		$this->field_groups = $field_groups;
		add_action( 'admin_menu', array( $this, 'admin_menu' ) );

		// activate/deactivate block on get request.
		add_action( 'admin_init', array( $this, 'maybe_activate_block' ) );

		// export json on get request.
		add_action( 'admin_init', array( $this, 'maybe_export_json' ) );

		// duplicate block on get request.
		add_action( 'admin_init', array( $this, 'maybe_duplicate_block' ) );

		// enqueue script on Tools page.
		add_action( 'admin_footer', array( $this, 'admin_enqueue_scripts' ) );

		// add admin notices.
		add_action( 'admin_notices', array( $this, 'admin_notices' ) );
	}

	/**
	 * Admin menu.
	 */
	public function admin_menu() {
		$page = add_submenu_page(
			'edit.php?post_type=lazyblocks',
			esc_html__( 'Export / Import', 'lazy-blocks' ),
			esc_html__( 'Export / Import', 'lazy-blocks' ),
			current_user_can( 'manage_options' ) ? 'manage_options' : 'edit_lazyblocks',
			'lazyblocks_tools',
			array( $this, 'render_tools_page' )
		);

		if ( $page ) {
			if ( current_user_can( 'manage_options' ) ) {
				add_action( 'load-' . $page, array( $this, 'import_json' ) );
			}
			if ( current_user_can( 'edit_lazyblocks' ) ) {
				add_action( 'load-' . $page, array( $this, 'import_field_group' ) );
			}
		}
	}

	/**
	 * Tools page
	 */
	public function render_tools_page() {
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php echo esc_html__( 'Export / Import', 'lazy-blocks' ); ?></h1>

			<div id="poststuff">
				<div class="lazyblocks-tools-page">
					<span class="spinner is-active"></span>
				</div>
			</div>
			<style type="text/css">
				.lazyblocks-tools-page > .spinner {
					float: left;
					margin-left: 0;
				}
			</style>
		</div>
		<?php
	}

	/**
	 * Clear block data to export.
	 *
	 * @param array $block block data.
	 *
	 * @return array
	 */
	public function clean_block_to_export( $block ) {
		$db_blocks = lazyblocks()->blocks()->get_blocks( true );
		$controls  = lazyblocks()->controls()->get_controls();

		foreach ( $db_blocks as $db_block ) {
			if ( $db_block['id'] === $block['id'] ) {
				// Remove unused fields from controls data.
				if ( 'lazyblock/example-block' === $block['slug'] && ! empty( $block['controls'] ) ) {
					foreach ( $block['controls'] as $k => $control ) {
						if ( ! isset( $control['type'] ) || ! isset( $controls[ $control['type'] ] ) ) {
							continue;
						}

						$control_data = $controls[ $control['type'] ];

						// Remove restricted fields.
						$restrictions_to_remove = array(
							'name',
							'label',
							'default',
							'placement',
							'group',
							'width',
							'required',
							'hide_if_not_selected',
							'translate',
							'save_in_meta',
						);

						foreach ( $restrictions_to_remove as $restriction ) {
							if (
								isset( $control_data['restrictions'][ $restriction . '_settings' ] )
								&& ! $control_data['restrictions'][ $restriction . '_settings' ]
								&& isset( $block['controls'][ $k ][ $restriction ] )
							) {
								unset( $block['controls'][ $k ][ $restriction ] );

								if ( 'save_in_meta' === $restriction && isset( $block['controls'][ $k ]['save_in_meta_name'] ) ) {
									unset( $block['controls'][ $k ]['save_in_meta_name'] );
								}
							}
						}

						// Remove default fields.
						$default_fields_to_remove = array(
							'default'              => '',
							'help'                 => '',
							'child_of'             => '',
							'placeholder'          => '',
							'characters_limit'     => '',
							'width'                => '100',
							'group'                => 'settings',
							'hide_if_not_selected' => 'false',
							'required'             => 'false',
							'translate'            => 'false',
							'save_in_meta'         => 'false',
							'save_in_meta_name'    => '',
						);

						foreach ( $default_fields_to_remove as $field => $val ) {
							$should_remove_field = isset( $block['controls'][ $k ][ $field ] ) && $val === $block['controls'][ $k ][ $field ];

							if ( ! $should_remove_field && 'group' === $field && isset( $block['controls'][ $k ][ $field ] ) ) {
								$should_remove_field = in_array( $block['controls'][ $k ][ $field ], array( 'default', 'settings', 'list' ), true );
							}

							if ( $should_remove_field ) {
								unset( $block['controls'][ $k ][ $field ] );

								if ( 'save_in_meta' === $field && isset( $block['controls'][ $field ]['save_in_meta_name'] ) ) {
									unset( $block['controls'][ $field ]['save_in_meta_name'] );
								}
							}
						}
					}
				}
			}
		}

		unset( $block['edit_url'] );
		return $block;
	}

	/**
	 * Clear PHP string code.
	 *
	 * @param string $code_string code string.
	 * @return string
	 */
	public function clean_php_string_code( $code_string ) {
		$str_replace  = array(
			'  '      => '    ',
			'array (' => 'array(',
		);
		$preg_replace = array(
			'/([ \r\n]+?)array/' => ' array',
			'/[0-9]+ => array/'  => 'array',
			'/\n/'               => "\n    ",
		);

		// change 2-spaces to 4-spaces.
		$code_string = str_replace( array_keys( $str_replace ), array_values( $str_replace ), $code_string );

		// correct formats '=> array('.
		// additional spaces.
		$code_string = preg_replace( array_keys( $preg_replace ), array_values( $preg_replace ), $code_string );

		return $code_string;
	}

	/**
	 * Get block PHP string code.
	 *
	 * @param array $block block data.
	 * @return string
	 */
	public function get_block_php_string_code( $block ) {
		$file_backed = ! empty( $block['file_backed'] );
		if ( $file_backed ) {
			unset( $block['file_backed'], $block['id'], $block['edit_url'] );
		} else {
			$block = $this->clean_block_to_export( $block );
		}

		$result = '';

		$result .= "\nlazyblocks()->add_block( ";
		// phpcs:ignore
		$result .= var_export( $block, true );
		$result .= " );\n";

		return $result;
	}

	/**
	 * Convert a portable bundle to a block definition with inline sources.
	 *
	 * @param string $slug Full block name.
	 * @return array|WP_Error
	 */
	private function get_file_export_block( $slug ) {
		$files   = lazyblocks()->file_blocks();
		$package = $files->get_bundle_export_package( $slug );
		if ( is_wp_error( $package ) ) {
			return $package;
		}

		$data = $files->get_editor_data( $package['definition'], $package['files'] );
		$meta = array( 'lazyblocks_file_backed' => true );
		foreach ( $data as $key => $value ) {
			$meta[ 'lazyblocks_' . $key ] = $value;
		}
		$block                = lazyblocks()->blocks()->marshal_block_data( $meta );
		$block['id']          = 0;
		$block['slug']        = $slug;
		$block['title']       = $data['title'];
		$block['controls']    = $data['controls'];
		$block['file_backed'] = true;
		unset( $block['edit_url'] );
		return $block;
	}

	/**
	 * Get template PHP string code.
	 *
	 * @param array $template template data.
	 * @return string
	 */
	public function get_template_php_string_code( $template ) {
		$result = '';

		$result .= "\nlazyblocks()->add_template( ";
		// phpcs:ignore
		$result .= var_export( $template, true );
		$result .= " );\n";

		return $this->clean_php_string_code( $result );
	}

	/**
	 * Enqueue script for Tools page.
	 */
	public function admin_enqueue_scripts() {
		$screen = get_current_screen();

		if ( 'lazyblocks_page_lazyblocks_tools' !== $screen->id ) {
			return;
		}

		$data = array();
		if ( current_user_can( 'manage_options' ) ) {
			$data = $this->block_tools_data();
		}
		if ( current_user_can( 'edit_lazyblocks' ) ) {
			$data['field_group_nonce']         = wp_create_nonce( 'lzb-field-group-import' );
			$data['field_group_import_result'] = $this->get_field_group_import_result();
		}

		LazyBlocks_Assets::enqueue_script( 'lazyblocks-tools', 'build/admin-tools' );
		wp_localize_script( 'lazyblocks-tools', 'lazyblocksToolsData', $data );
		wp_enqueue_style( 'wp-components' );
		LazyBlocks_Assets::enqueue_style( 'lazyblocks-tools', 'build/admin-tools' );
		wp_style_add_data( 'lazyblocks-tools', 'rtl', 'replace' );
	}

	/**
	 * Collect the data for block and template transfer.
	 *
	 * @return array
	 */
	private function block_tools_data() {
		$blocks    = lazyblocks()->blocks()->get_blocks( true, true, true );
		$templates = lazyblocks()->templates()->get_templates( true, true );
		$data      = array(
			'blocks'        => array(),
			'templates'     => array(),
			'nonce'         => wp_create_nonce( 'lzb-tools-import-nonce' ),
			'export_nonce'  => wp_create_nonce( 'lzb-export-blocks-nonce' ),
			'destination'   => $this->import_destination,
		);

		if ( ! empty( $blocks ) ) {
			foreach ( $blocks as $block ) {
				if ( ! $this->can_edit_block( $block['id'] ) ) {
					continue;
				}
				$data['blocks'][] = array(
					'data'            => $block,
					'php_string_code' => $this->get_block_php_string_code( $block ),
				);
			}
		}
		$file_blocks    = lazyblocks()->file_blocks();
		$data['themes'] = array();
		if ( current_user_can( 'edit_themes' ) && current_user_can( 'publish_lazyblocks' ) && lazyblocks()->blocks()->is_allowed_unfiltered_html() ) {
			foreach ( $file_blocks->get_themes() as $theme ) {
				if ( $theme['writable'] ) {
					$data['themes'][] = array(
						'value' => 'theme:' . $theme['theme'],
						'label' => sprintf(
							/* translators: %s: theme name. */
							__( 'Theme: %s', 'lazy-blocks' ),
							$theme['label']
						),
					);
				}
			}
		}
		foreach ( $file_blocks->get_bundles() as $slug => $bundle ) {
			$block = lazyblocks()->blocks()->get_block( $slug );
			if ( ! empty( $block['file_backed'] ) && current_user_can( $bundle['capability'] ) ) {
				$export           = $this->get_file_export_block( $slug );
				$data['blocks'][] = array(
					'data'            => array(
						'id'          => $slug,
						'title'       => $block['title'],
						'icon'        => $block['icon'],
						'file_backed' => true,
					),
					'php_string_code' => is_wp_error( $export ) ? '' : $this->get_block_php_string_code( $export ),
					'export_error'    => is_wp_error( $export ) ? $export->get_error_message() : '',
				);
			}
		}
		usort(
			$data['blocks'],
			static function ( $a, $b ) {
				$a = $a['data'];
				$b = $b['data'];
				return LazyBlocks_Blocks::compare_admin_block_titles(
					$a['title'],
					$b['title'],
					( empty( $a['file_backed'] ) ? 'site:' : 'file:' ) . $a['id'],
					( empty( $b['file_backed'] ) ? 'site:' : 'file:' ) . $b['id']
				);
			}
		);

		if ( ! empty( $templates ) ) {
			foreach ( $templates as $template ) {
				$data['templates'][] = array(
					'data'            => $template,
					'php_string_code' => $this->get_template_php_string_code( $template ),
				);
			}
		}

		return $data;
	}

	/**
	 * Handle the field group form on the tools page.
	 */
	public function import_field_group() {
		if ( ! isset( $_POST['lzb_field_group_import_nonce'] ) ) {
			return;
		}
		check_admin_referer( 'lzb-field-group-import', 'lzb_field_group_import_nonce' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The importer checks the upload before reading it.
		$file    = $_FILES['definition'] ?? array();
		$replace = $_POST['replace'] ?? '';
		$result  = $this->field_groups->import_json( $file, '1' === $replace );

		if ( is_wp_error( $result ) ) {
			$this->field_group_import_error = $result->get_error_message();
			return;
		}

		$destination = add_query_arg(
			array(
				'lzb_field_group_imported'       => $result,
				'lzb_field_group_import_receipt' => wp_create_nonce( 'lzb-field-group-imported-' . $result ),
			),
			set_url_scheme( admin_url( self::FIELD_GROUP_IMPORT_PATH ), 'relative' )
		);
		wp_safe_redirect( $destination, 303 );
		exit;
	}

	/**
	 * Read the feedback for the field group form.
	 *
	 * @return array|null
	 */
	private function get_field_group_import_result() {
		if ( $this->field_group_import_error ) {
			return array( 'error' => $this->field_group_import_error );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The receipt below verifies this feedback request.
		$post_id = isset( $_GET['lzb_field_group_imported'] ) && is_string( $_GET['lzb_field_group_imported'] ) ? absint( $_GET['lzb_field_group_imported'] ) : 0;
		$receipt = isset( $_GET['lzb_field_group_import_receipt'] ) && is_string( $_GET['lzb_field_group_import_receipt'] ) ? sanitize_text_field( wp_unslash( $_GET['lzb_field_group_import_receipt'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $post_id || ! wp_verify_nonce( $receipt, 'lzb-field-group-imported-' . $post_id ) ) {
			return null;
		}

		$post = get_post( $post_id );
		if ( ! $post || LazyBlocks_Field_Groups::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$url = get_edit_post_link( $post, 'raw' );
		return array(
			'title' => $url ? $post->post_title : '',
			'url'   => $url,
		);
	}

	/**
	 * Activate blocks.
	 *
	 * @param array  $post_ids post ids.
	 * @param string $type action type.
	 * @param int    $skipped number of selected blocks the action does not apply to.
	 */
	public function activate( $post_ids, $type = 'activate', $skipped = 0 ) {
		// Bulk actions pass any requested ids, so keep only blocks the user can edit.
		$post_ids = array_values(
			array_filter(
				array_map( 'intval', (array) $post_ids ),
				array( $this, 'can_edit_block' )
			)
		);
		$count    = count( $post_ids );

		if ( 0 === $count ) {
			return;
		}

		foreach ( $post_ids as $post_id ) {
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'activate' === $type ? 'publish' : 'draft',
				)
			);
		}

		// Redirect.
		wp_safe_redirect( admin_url( 'edit.php?post_type=lazyblocks&lazyblocks_activation_type=' . $type . '&lazyblocks_activate_complete=' . $count . ( 1 === $count ? '&lazyblocks_block_id=' . $post_ids[0] : '' ) . ( $skipped ? '&skipped=' . $skipped : '' ) ) );
		exit;
	}

	/**
	 * Whether the post is a block the current user can edit.
	 *
	 * @param int $post_id post id.
	 *
	 * @return bool
	 */
	private function can_edit_block( $post_id ) {
		return 'lazyblocks' === get_post_type( $post_id ) && current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Deactivate blocks.
	 *
	 * @param array $post_ids post ids.
	 */
	public function deactivate( $post_ids ) {
		$this->activate( $post_ids, 'deactivate' );
	}

	/**
	 * Activate block.
	 */
	public function maybe_activate_block() {
		$blocks_activated  = isset( $_GET['lazyblocks_activate_complete'] ) ? absint( $_GET['lazyblocks_activate_complete'] ) : 0;
		$activation_type   = isset( $_GET['lazyblocks_activation_type'] ) ? sanitize_text_field( wp_unslash( $_GET['lazyblocks_activation_type'] ) ) : false;
		$block_id_complete = isset( $_GET['lazyblocks_block_id'] ) ? absint( $_GET['lazyblocks_block_id'] ) : 0;

		// Add notice for success activate.
		if ( $blocks_activated ) {
			$message = '';

			// The id comes from the URL, so show the title only of a block the user can edit.
			if ( $block_id_complete && $this->can_edit_block( $block_id_complete ) ) {
				$block_title = get_the_title( $block_id_complete );

				// translators: %s - block title.
				$message = 'activate' === $activation_type ? sprintf( esc_html__( 'Block "%s" activated successfully.', 'lazy-blocks' ), $block_title ) : sprintf( esc_html__( 'Block "%s" deactivated successfully.', 'lazy-blocks' ), $block_title );
			} else {
				// translators: %s - number of blocks.
				$message = 'activate' === $activation_type ? sprintf( esc_html( _n( 'Activated %s block', 'Activated %s blocks', $blocks_activated, 'lazy-blocks' ) ), $blocks_activated ) : sprintf( esc_html( _n( 'Deactivated %s block', 'Deactivated %s blocks', $blocks_activated, 'lazy-blocks' ) ), $blocks_activated );
			}

			if ( $message ) {
				$this->add_notice( $message, 'success' );
			}
		}

		$nonce = isset( $_GET['lazyblocks_activate_block_nonce'] ) ? $_GET['lazyblocks_activate_block_nonce'] : false;
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'lzb-activate-block-nonce' ) ) {
			return;
		}

		$action  = isset( $_GET['lazyblocks_activate_block'] ) ? 'activate' : ( isset( $_GET['lazyblocks_deactivate_block'] ) ? 'deactivate' : false );
		$post_id = filter_input( INPUT_GET, 'activate' === $action ? 'lazyblocks_activate_block' : 'lazyblocks_deactivate_block', FILTER_SANITIZE_NUMBER_INT );

		if ( $post_id && $action && current_user_can( 'edit_lazyblock', $post_id ) ) {
			if ( 'activate' === $action ) {
				$this->activate( array( $post_id ) );
			} elseif ( 'deactivate' === $action ) {
				$this->deactivate( array( $post_id ) );
			}
		}
	}

	/**
	 * Import JSON.
	 *
	 * @return WP_Error|void Validation error on an invalid block.
	 */
	public function import_json() {
		// Check for nonce security.
		// phpcs:ignore
		$nonce = isset( $_POST[ 'lzb_tools_import_nonce' ] ) ? $_POST[ 'lzb_tools_import_nonce' ] : false;

		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'lzb-tools-import-nonce' ) ) {
			return;
		}

		// Check file size.
		if ( empty( $_FILES['lzb_tools_import_json']['size'] ) ) {
			$this->add_notice( esc_html__( 'No file selected', 'lazy-blocks' ), 'warning' );
			return;
		}

		// Get file data.
		// phpcs:ignore
		$file = $_FILES['lzb_tools_import_json'];

		// Check for errors.
		if ( $file['error'] ) {
			$this->add_notice( esc_html__( 'Error uploading file. Please try again', 'lazy-blocks' ), 'warning' );
			return;
		}

		$extension = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The installer accepts only registered theme keys or Site.
		$destination              = isset( $_POST['lzb_import_destination'] ) && is_string( $_POST['lzb_import_destination'] ) ? wp_unslash( $_POST['lzb_import_destination'] ) : 'site';
		$this->import_destination = $destination;
		if ( ( 'zip' === $extension || 'site' !== $destination ) && ! is_uploaded_file( $file['tmp_name'] ) ) {
			$this->add_notice( esc_html__( 'Error uploading file. Please try again', 'lazy-blocks' ), 'warning' );
			return;
		}
		if ( 'zip' === $extension ) {
			$service  = new LazyBlocks_Block_Packages();
			$packages = $service->read_zip( $file['tmp_name'] );
			$this->install_imported_packages( $service, $packages, $destination );
			return;
		}

		if ( 'json' !== $extension ) {
			$this->add_notice( esc_html__( 'Choose a Lazy Blocks ZIP or JSON file.', 'lazy-blocks' ), 'warning' );
			return;
		}

		// Read JSON.
		// phpcs:ignore
		$json = file_get_contents( $file['tmp_name'] );
		$json = json_decode( $json, true );

		// Check if empty.
		if ( ! $json || ! is_array( $json ) ) {
			$this->add_notice( esc_html__( 'Import file empty', 'lazy-blocks' ), 'warning' );
			return;
		}

		$json = apply_filters( 'lzb/import_json', $json );

		if ( 'site' !== $destination ) {
			$service = new LazyBlocks_Block_Packages();
			$this->install_imported_packages( $service, $service->from_legacy_json( $json ), $destination );
			return;
		}

		foreach ( $json as $data ) {
			if ( ! isset( $data['id'] ) || ! $this->is_exported_block( $data ) ) {
				continue;
			}

			$valid = lazyblocks()->file_blocks()->validate_exported_definition( $data );
			if ( is_wp_error( $valid ) ) {
				$this->add_notice( esc_html( $valid->get_error_message() ), 'error' );
				return $valid;
			}
		}

		// Remember imported ids.
		$previous_notices   = count( $this->notices );
		$imported_blocks    = array();
		$imported_templates = array();
		$file_exports       = array_filter( $json, static fn( $item ) => 0 === ( $item['id'] ?? null ) && true === ( $item['file_backed'] ?? false ) );
		if ( $file_exports ) {
			$service  = new LazyBlocks_Block_Packages();
			$packages = $service->from_legacy_json( $file_exports );
			$result   = is_wp_error( $packages ) ? $packages : $service->install( $packages, 'site' );
			if ( is_wp_error( $result ) ) {
				$this->add_notice( esc_html( $result->get_error_message() ), 'warning' );
				return;
			}
			$imported_blocks = array_values( $result );
			$json            = array_diff_key( $json, $file_exports );
		}

		$attempted = false;
		foreach ( $json as $data ) {
			if ( isset( $data['id'] ) ) {
				// check if block data.
				if ( $this->is_exported_block( $data ) ) {
					$attempted   = true;
					$imported_id = $this->import_block( $data );

					if ( $imported_id ) {
						$imported_blocks[] = $imported_id;
					}

					// check if template.
				} elseif ( isset( $data['post_types'] ) ) {
					$attempted   = true;
					$imported_id = $this->import_template( $data );

					if ( $imported_id ) {
						$imported_templates[] = $imported_id;
					}
				}
			}
		}

		// imported blocks.
		if ( ! empty( $imported_blocks ) ) {
			// Count number of imported field groups.
			$total_blocks = count( $imported_blocks );

			// Generate text.
			// translators: %s - number of blocks.
			$text = sprintf( esc_html( _n( 'Imported %s block', 'Imported %s blocks', $total_blocks, 'lazy-blocks' ) ), $total_blocks );

			// Add links to text.
			$links = array();
			foreach ( $imported_blocks as $id ) {
				$links[] = '<a href="' . get_edit_post_link( $id ) . '">' . get_the_title( $id ) . '</a>';
			}
			$text .= ' ' . implode( ', ', $links );

			// Add notice.
			$this->add_notice( $text, 'success' );
		}

		// imported templates.
		if ( ! empty( $imported_templates ) ) {
			// Count number of imported field groups.
			$total_templates = count( $imported_templates );

			// Generate text.
			// translators: %s - number of templates.
			$text = sprintf( esc_html( _n( 'Imported %s template', 'Imported %s templates', $total_templates, 'lazy-blocks' ) ), $total_templates );

			// Add links to text.
			$links = array();
			foreach ( $imported_templates as $id ) {
				$links[] = '<a href="' . get_edit_post_link( $id ) . '">' . get_the_title( $id ) . '</a>';
			}
			$text .= ' ' . implode( ', ', $links );

			// Add notice.
			$this->add_notice( $text, 'success' );
		}

		if ( ! $imported_blocks && ! $imported_templates && count( $this->notices ) === $previous_notices ) {
			$message = $attempted
				? esc_html__( 'The file could not be imported. Try again.', 'lazy-blocks' )
				: esc_html__( 'Nothing to import in this file.', 'lazy-blocks' );
			$this->add_notice( $message, 'warning' );
		}
	}

	/**
	 * Complete a portable import and report its result.
	 *
	 * @param LazyBlocks_Block_Packages $service Package installer.
	 * @param array|WP_Error            $packages Parsed packages.
	 * @param string                    $destination Site or theme key.
	 */
	private function install_imported_packages( $service, $packages, $destination ) {
		$result = is_wp_error( $packages ) ? $packages : $service->install( $packages, $destination );
		if ( is_wp_error( $result ) ) {
			$this->add_notice( esc_html( $result->get_error_message() ), 'warning' );
			return;
		}
		$count = count( $result );
		$this->add_notice(
			sprintf(
				/* translators: %d: block count. */
				esc_html( _n( 'Imported %d block.', 'Imported %d blocks.', $count, 'lazy-blocks' ) ),
				$count
			),
			'success'
		);
	}

	/**
	 * Export JSON.
	 */
	public function maybe_export_json() {
		// Check if any export parameters are present.
		$has_export_params = isset( $_GET['lazyblocks_export_block'] ) ||
							isset( $_GET['lazyblocks_export_blocks'] ) ||
							isset( $_GET['lazyblocks_export_templates'] ) ||
							isset( $_GET['lazyblocks_export_nonce'] ) || isset( $_GET['lazyblocks_export_files'] );

		// Exit early if no export parameters - this is the normal case on every admin page.
		if ( ! $has_export_params ) {
			return;
		}

		// Verify nonce for CSRF protection - required for all export operations.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce = isset( $_GET['lazyblocks_export_nonce'] ) ? sanitize_key( $_GET['lazyblocks_export_nonce'] ) : false;

		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'lzb-export-blocks-nonce' ) ) {
			wp_die( esc_html__( 'Export permission denied.', 'lazy-blocks' ) );
		}

		// Read through `$_GET`, as the guard above and the nonce check already
		// do. `filter_input` reads the SAPI request rather than the superglobal,
		// so under PHPUnit it returns null however the test sets `$_GET` -- which
		// left the capability check below unreachable from a test, and is why
		// ExportPermissionTest had to re-implement that check rather than call
		// this method.
		//
		// Malformed input is rejected, not coerced, matching what the old
		// FILTER_SANITIZE_NUMBER_INT calls did. An array where a scalar is
		// expected (`?lazyblocks_export_block[]=999`) must not collapse into a
		// real block id -- `absint()` would turn it into 1 -- and a nested
		// array element is dropped rather than counted. The plain `(int)` cast
		// keeps a negative id negative so it matches no post, as before.
		//
		// The sanitization is the `is_scalar()` rejection plus the `(int)`
		// casts; the sniffs cannot see through the foreach, and the nonce for
		// this request was verified above.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
		$block_id = isset( $_GET['lazyblocks_export_block'] ) && is_scalar( $_GET['lazyblocks_export_block'] )
			? (int) wp_unslash( $_GET['lazyblocks_export_block'] )
			: null;

		$block_ids = array();
		if ( isset( $_GET['lazyblocks_export_blocks'] ) && is_array( $_GET['lazyblocks_export_blocks'] ) ) {
			foreach ( wp_unslash( $_GET['lazyblocks_export_blocks'] ) as $id ) {
				if ( is_scalar( $id ) ) {
					$block_ids[] = (int) $id;
				}
			}
		}

		$template_ids = array();
		if ( isset( $_GET['lazyblocks_export_templates'] ) && is_array( $_GET['lazyblocks_export_templates'] ) ) {
			foreach ( wp_unslash( $_GET['lazyblocks_export_templates'] ) as $id ) {
				if ( is_scalar( $id ) ) {
					$template_ids[] = (int) $id;
				}
			}
		}
		$file_names = isset( $_GET['lazyblocks_export_files'] ) && is_array( $_GET['lazyblocks_export_files'] ) ? array_filter( wp_unslash( $_GET['lazyblocks_export_files'] ), 'is_string' ) : array();

		$format = isset( $_GET['lazyblocks_export_format'] ) && is_string( $_GET['lazyblocks_export_format'] ) ? sanitize_key( wp_unslash( $_GET['lazyblocks_export_format'] ) ) : '';

		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput

		if ( 'zip' === $format ) {
			if ( current_user_can( 'edit_lazyblocks' ) ) {
				$this->export_blocks_zip( isset( $block_id ) ? array( $block_id ) : $block_ids, $file_names );
			}
			return;
		}

		// Security: Only administrators with edit_lazyblocks capability can export.
		// This prevents contributors from bypassing UI restrictions via direct URL access.
		if ( ! current_user_can( 'edit_lazyblocks' ) ) {
			return;
		}
		if ( isset( $block_id ) || $block_ids || $file_names ) {
			$this->export_json( isset( $block_id ) ? array( $block_id ) : $block_ids, 'blocks', $file_names );
		} elseif ( $template_ids ) {
			$this->export_json( $template_ids, 'templates' );
		}
	}

	/**
	 * Download definitions and sources as a ZIP archive.
	 *
	 * @param int[]    $items Requested post IDs.
	 * @param string[] $file_names Requested file block names.
	 */
	public function export_blocks_zip( $items, $file_names = array() ) {
		$files  = array();
		$blocks = lazyblocks()->blocks();
		foreach ( array_unique( $items ) as $id ) {
			$post = get_post( $id );
			if ( ! $post || 'lazyblocks' !== $post->post_type || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}

			$block       = $blocks->marshal_block_data_with_controls( $id, $post->post_title, null, lazyblocks()->controls()->get_controls() );
			$block_files = lazyblocks()->file_blocks()->get_export_files( $post, $block['slug'] );
			if ( is_wp_error( $block_files ) || array_intersect_key( $files, $block_files ) ) {
				$this->refuse_export( $block, is_wp_error( $block_files ) ? $block_files->get_error_message() : __( 'Another selected block has the same slug.', 'lazy-blocks' ) );
			}
			$files += $block_files;
		}

		foreach ( array_unique( $file_names ) as $name ) {
			$block = $blocks->get_block( $name );
			if ( empty( $block['file_backed'] ) ) {
				continue;
			}
			$block_files = lazyblocks()->file_blocks()->get_bundle_files( $name );
			if ( is_wp_error( $block_files ) || array_intersect_key( $files, $block_files ) ) {
				$this->refuse_export( $block, is_wp_error( $block_files ) ? $block_files->get_error_message() : __( 'Another selected block would use the same folder.', 'lazy-blocks' ) );
			}
			$files += $block_files;
		}

		if ( ! $files ) {
			wp_die( esc_html__( 'No blocks were available for ZIP export.', 'lazy-blocks' ) );
		}

		$path = wp_tempnam( 'lazy-blocks.zip' );
		if ( ! $path ) {
			wp_die( esc_html__( 'Could not create the ZIP archive.', 'lazy-blocks' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';
		$entries = array();
		foreach ( $files as $name => $content ) {
			$entries[] = array(
				PCLZIP_ATT_FILE_NAME    => $name,
				PCLZIP_ATT_FILE_CONTENT => $content,
			);
		}

		$zip = new PclZip( $path );
		if ( ! $zip->create( $entries ) ) {
			wp_delete_file( $path );
			wp_die( esc_html__( 'Could not create the ZIP archive.', 'lazy-blocks' ) );
		}

		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename=lazy-blocks.zip' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $path );
		wp_delete_file( $path );
		exit;
	}

	/**
	 * Stop an export and name the block that cannot be exported.
	 *
	 * @param array  $block Block data.
	 * @param string $reason Why the block cannot be exported.
	 */
	private function refuse_export( $block, $reason ) {
		wp_die(
			esc_html(
				sprintf(
					/* translators: 1: block title, 2: block slug, 3: reason. */
					__( 'Could not export the block "%1$s" (%2$s). %3$s', 'lazy-blocks' ),
					$block['title'] ? $block['title'] : __( '(no title)', 'lazy-blocks' ),
					$block['slug'],
					$reason
				)
			)
		);
	}

	/**
	 * Export JSON.
	 *
	 * @param array  $items blocks/templates to export.
	 * @param string $type export type (blocks or templates).
	 * @param array  $file_names Full names of file-backed blocks.
	 */
	public function export_json( $items, $type = 'blocks', $file_names = array() ) {
		$result = array();

		// fix string ids to int.
		foreach ( $items as $k => $id ) {
			$items[ $k ] = (int) $id;
		}

		if ( 'blocks' === $type ) {
			$registry = lazyblocks()->blocks();
			$blocks   = $registry->get_blocks( true, false, true );

			$exported = array();
			foreach ( $blocks as $block ) {
				if ( in_array( $block['id'], $items, true ) && $this->can_edit_block( $block['id'] ) ) {
					$result[]   = $this->clean_block_to_export( $block );
					$exported[] = $block['id'];
				}
			}
			foreach ( array_diff( array_unique( $items ), $exported ) as $id ) {
				$post = $id > 0 ? get_post( $id ) : null;
				if ( $post && in_array( $post->post_status, array( 'draft', 'pending', 'private', 'future' ), true ) && $this->can_edit_block( $id ) ) {
					$block    = $registry->marshal_block_data_with_controls( $id, $post->post_title, null, lazyblocks()->controls()->get_controls() );
					$result[] = $this->clean_block_to_export( $block );
				}
			}
			foreach ( array_unique( $file_names ) as $slug ) {
				$registered = $registry->get_block( $slug );
				if ( empty( $registered['file_backed'] ) ) {
					wp_die(
						esc_html(
							sprintf(
								/* translators: %s: full block name. */
								__( 'The selected file block %s is no longer available for export.', 'lazy-blocks' ),
								$slug
							)
						),
						'',
						array( 'response' => 404 )
					);
				}
				$block = $this->get_file_export_block( $slug );
				if ( is_wp_error( $block ) ) {
					$this->refuse_export( $registered, $block->get_error_message() );
				}
				$result[] = $block;
			}
		} elseif ( 'templates' === $type ) {
			$templates = lazyblocks()->templates()->get_templates( true );

			foreach ( $templates as $template ) {
				if ( in_array( $template['id'], $items, true ) ) {
					$result[] = $template;
				}
			}
		}

		// A real export request reaches this before any output, so the guard
		// changes nothing in production. Under PHPUnit the runner has already
		// written to stdout, and each header() call would be promoted to a test
		// error ("headers already sent") before the assertions get a chance.
		if ( ! headers_sent() ) {
			header( 'Content-Description: File Transfer' );
			header( 'Content-disposition: attachment; filename=lzb-export-' . $type . '-' . date_i18n( 'Y-m-d' ) . '.json' );
			header( 'Content-type: application/json; charset=utf-8' );
		}

		echo wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );

		// Filterable so PHPUnit can survive the call: a test that reaches this
		// die() takes the whole runner with it, reporting a crashed process
		// instead of the failed assertion. Production always terminates.
		if ( apply_filters( 'lzb/export_json/die', true ) ) {
			die();
		}
	}

	/**
	 * Distinguish blocks from templates in a Site export.
	 *
	 * @param array $data Exported item.
	 * @return bool
	 */
	private function is_exported_block( $data ) {
		return isset( $data['icon'] ) || isset( $data['category'] ) || isset( $data['supports'] ) || isset( $data['controls'] );
	}

	/**
	 * Import block.
	 *
	 * @param array $data - new block data.
	 */
	public function import_block( $data ) {
		$blocks = lazyblocks()->blocks();
		$title  = wp_strip_all_tags( $data['title'] );
		$slug   = $data['slug'] ?? '';
		if ( str_starts_with( $slug, 'lazyblock/' ) ) {
			$slug = substr( $slug, strlen( 'lazyblock/' ) );
		}
		$slug = $blocks->sanitize_slug( $slug );
		if ( '' === $slug ) {
			$slug = $blocks->sanitize_slug( $title );
		}
		if ( '' === $slug ) {
			$slug = 'no-slug';
		}
		$name = str_contains( $slug, '/' ) ? $slug : 'lazyblock/' . $slug;

		if ( $blocks->get_block( $name ) || WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
			$this->add_notice(
				sprintf(
					/* translators: %s: block name. */
					esc_html__( 'A block named %s already exists. Choose a different name before importing this block.', 'lazy-blocks' ),
					$name
				),
				'warning'
			);
			return false;
		}

		$meta        = array( 'lazyblocks_slug' => $slug );
		$meta_prefix = 'lazyblocks_';
		$post_id     = wp_insert_post(
			array(
				'post_title'  => $title,
				'post_status' => 'publish',
				'post_type'   => 'lazyblocks',
			)
		);

		$default_control_attributes = LazyBlocks_Definition_Schema::control_defaults();

		if ( 0 < $post_id ) {
			// add 'lazyblocks_' prefix.
			foreach ( $data as $k => $val ) {
				if ( in_array( $k, array( 'code', 'supports', 'style', 'script' ), true ) && is_array( $val ) ) {
					foreach ( $val as $i => $inner_val ) {
						if ( 'supports' === $k && 'ghostkit' === $i && is_array( $inner_val ) ) {
							foreach ( $inner_val as $option => $enabled ) {
								$key          = $meta_prefix . 'supports_ghostkit_' . ( 'customCSS' === $option ? 'custom_css' : $option );
								$meta[ $key ] = $enabled;
							}
							continue;
						}
						$i                                    = 'supports' === $k && 'customClassName' === $i ? 'classname' : $i;
						$meta[ $meta_prefix . $k . '_' . $i ] = $inner_val;
					}
				} else {
					if ( 'slug' === $k ) {
						continue;
					} elseif ( 'category' === $k ) {
						// The export holds the slug of the category here, and its escaped name in the label.
						$label = $data['category_label'] ?? '';
						if ( is_string( $label ) && lazyblocks()->blocks()->sanitize_slug( $label ) === $val ) {
							$val = wp_specialchars_decode( $label, ENT_QUOTES );
						}
					} elseif ( 'condition' === $k ) {
						$k = 'condition_post_types';
					} elseif ( 'keywords' === $k ) {
						$val = implode( ',', (array) $val );
					} elseif ( 'controls' === $k ) {
						$controls = array();

						foreach ( $val as $i => $inner_val ) {
							$controls[ $i ] = array_merge( $default_control_attributes, $inner_val );
						}

						$val = $controls;
					}

					$meta[ $meta_prefix . $k ] = $val;
				}
			}

			lazyblocks()->blocks()->save_meta_boxes( $post_id, $meta, 'import' );

			do_action( 'lzb/import/block', $post_id, $data );

			return $post_id;
		}

		return false;
	}

	/**
	 * Import template.
	 *
	 * @param array $data - new template data.
	 */
	private function import_template( $data ) {
		if ( ! isset( $data['post_types'] ) || empty( $data['post_types'] ) ) {
			return false;
		}

		$templates = lazyblocks()->templates()->get_templates( true );

		// check if template already exists.
		foreach ( $templates as $template ) {
			if ( count( array_intersect( $data['post_types'], $template['post_types'] ) ) > 0 ) {
				// translators: %s - post type.
				$text = sprintf( esc_html__( 'Template for these post types \'%s\' already exists.', 'lazy-blocks' ), implode( ',', $data['post_types'] ) );
				$this->add_notice( $text, 'warning' );
				return false;
			}
		}

		$post_id = wp_insert_post(
			array(
				'post_title'  => wp_strip_all_tags( $data['title'] ),
				'post_status' => 'publish',
				'post_type'   => 'lazyblocks_templates',
			)
		);

		if ( 0 < $post_id ) {
			add_post_meta( $post_id, '_lzb_template_blocks', rawurlencode( wp_json_encode( $data['blocks'] ) ) );
			add_post_meta( $post_id, '_lzb_template_convert_blocks_to_content', true );
			add_post_meta( $post_id, '_lzb_template_lock', $data['template_lock'] );
			add_post_meta( $post_id, '_lzb_template_post_types', $data['post_types'] );

			do_action( 'lzb/import/template', $post_id, $data );

			return $post_id;
		}

		return false;
	}

	/**
	 * Maybe Duplicate Block.
	 */
	public function maybe_duplicate_block() {
		$block_id          = filter_input( INPUT_GET, 'lazyblocks_duplicate_block', FILTER_SANITIZE_NUMBER_INT );
		$block_id_complete = isset( $_GET['lazyblocks_duplicate_complete'] ) ? absint( $_GET['lazyblocks_duplicate_complete'] ) : 0;

		// Duplicate block.
		if ( isset( $block_id ) && current_user_can( 'edit_lazyblocks' ) ) {
			$this->duplicate_block( $block_id );
		}

		// Add notice for success duplicate.
		if ( $block_id_complete && $this->can_edit_block( $block_id_complete ) ) {
			$post = get_post( $block_id_complete );

			if ( $post ) {
				// translators: %s - post title.
				$text = sprintf( esc_html__( 'Added new block \'%s\'.', 'lazy-blocks' ), $post->post_title );
				$this->add_notice( $text, 'success' );
			}
		}
	}

	/**
	 * Duplicate Block.
	 *
	 * Thanks to:
	 * - https://wordpress.org/plugins/duplicate-post/
	 * - https://wordpress.org/plugins/duplicate-page/
	 *
	 * @param int $block_id block ID to duplicate.
	 */
	public function duplicate_block( $block_id ) {
		// Check for nonce security.
		// phpcs:ignore
		$nonce = isset( $_GET[ 'lazyblocks_duplicate_block_nonce' ] ) ? $_GET[ 'lazyblocks_duplicate_block_nonce' ] : false;

		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'lzb-duplicate-block-nonce' ) ) {
			return;
		}

		$post            = get_post( $block_id );
		$current_user    = wp_get_current_user();
		$new_post_author = $current_user->ID;

		if ( ! $post || ! $this->can_edit_block( $post->ID ) ) {
			return;
		}

		if ( isset( $post ) && $post ) {
			$post_name    = $post->post_name;
			$post_title   = $post->post_title;
			$copy_postfix = esc_html__( '(Copy)', 'lazy-blocks' );

			// Add (Copy) postfix to duplicated block title if needed.
			if ( ! empty( $post_title ) && ! str_contains( $post_title, $copy_postfix ) ) {
				$post_title = $post_title . ' ' . $copy_postfix;
			}

			// New post data array.
			$args = array(
				'comment_status' => $post->comment_status,
				'ping_status'    => $post->ping_status,
				'post_author'    => $new_post_author,
				'post_content'   => $post->post_content,
				'post_excerpt'   => $post->post_excerpt,
				'post_name'      => $post_name,
				'post_parent'    => $post->post_parent,
				'post_password'  => $post->post_password,
				// We must set the status to publish for the slug generation function (wp_unique_post_slug) to work correctly.
				'post_status'    => 'publish',
				'post_title'     => $post_title,
				'post_type'      => $post->post_type,
				'to_ping'        => $post->to_ping,
				'menu_order'     => $post->menu_order,
			);

			// Insert new post.
			$new_post_id = wp_insert_post( $args );

			// Get all current post terms ad set them to the new post.
			$taxonomies = get_object_taxonomies( $post->post_type );

			foreach ( $taxonomies as $taxonomy ) {
				$post_terms = wp_get_object_terms( $block_id, $taxonomy, array( 'fields' => 'slugs' ) );
				wp_set_object_terms( $new_post_id, $post_terms, $taxonomy, false );
			}

			// Duplicate all post meta.
			$meta_keys      = array();
			$post_meta_keys = get_post_custom_keys( $block_id );
			if ( ! empty( $post_meta_keys ) ) {
				// Default meta field names to be filtered out.
				$meta_exclude_list = array(
					'_edit_lock',
					'_edit_last',
					'_dp_original',
					'_dp_is_rewrite_republish_copy',
					'_dp_has_rewrite_republish_copy',
					'_dp_has_been_republished',
					'_dp_creation_date_gmt',
					LazyBlocks_Abilities::CREATED_META,
				);

				$meta_exclude_list_string = '(' . implode( ')|(', $meta_exclude_list ) . ')';

				if ( strpos( $meta_exclude_list_string, '*' ) !== false ) {
					$meta_exclude_list_string = str_replace( array( '*' ), array( '[a-zA-Z0-9_]*' ), $meta_exclude_list_string );

					$meta_keys = array();
					foreach ( $post_meta_keys as $meta_key ) {
						if ( ! preg_match( '#^' . $meta_exclude_list_string . '$#', $meta_key ) ) {
							$meta_keys[] = $meta_key;
						}
					}
				} else {
					$meta_keys = array_diff( $post_meta_keys, $meta_exclude_list );
				}
			}

			$slug = $this->get_duplicate_slug( $block_id, $post_name );
			$rows = array();
			if ( has_filter( 'lzb/block_data_before_write' ) ) {
				$rows      = $this->filter_duplicate_block_meta( $new_post_id, $block_id, $meta_keys, $slug );
				$meta_keys = array_unique( array_merge( $meta_keys, array_keys( $rows ) ) );
			}

			foreach ( $meta_keys as $meta_key ) {
				$filtered = isset( $rows[ $meta_key ] );
				if ( $filtered && ! $rows[ $meta_key ] ) {
					continue;
				}

				$meta_values = $rows[ $meta_key ] ?? get_post_custom_values( $meta_key, $post->ID );

				// Clear existing meta data so that add_post_meta() works properly with non-unique keys.
				delete_post_meta( $new_post_id, $meta_key );

				foreach ( $meta_values as $meta_value ) {
					if ( ! $filtered ) {
						$meta_value = 'lazyblocks_slug' === $meta_key ? $slug : maybe_unserialize( $meta_value );
						$meta_value = wp_slash( $meta_value );
					}

					add_post_meta( $new_post_id, $meta_key, $meta_value );
				}
			}

			// Change the status to draft after all manipulations with the slug.
			wp_update_post(
				array(
					'post_type'   => $post->post_type,
					'ID'          => $new_post_id,
					'post_status' => 'draft',
				)
			);

			// Redirect.
			wp_safe_redirect( admin_url( 'edit.php?post_type=lazyblocks&lazyblocks_duplicate_complete=' . $new_post_id ) );

			exit;
		}
	}

	/**
	 * Find a free name in the source block's namespace.
	 *
	 * @param int    $block_id Source block ID.
	 * @param string $post_name Fallback name for a legacy block without slug metadata.
	 * @return string
	 */
	private function get_duplicate_slug( $block_id, $post_name ) {
		$base = get_post_meta( $block_id, 'lazyblocks_slug', true );
		if ( '' === $base ) {
			$base = $post_name;
		}

		$names = array_fill_keys( array_column( lazyblocks()->blocks()->get_blocks(), 'slug' ), true );
		$posts = get_posts(
			array(
				'post_type'      => 'lazyblocks',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => -1,
			)
		);
		foreach ( $posts as $post ) {
			$slug = get_post_meta( $post->ID, 'lazyblocks_slug', true );
			$names[ str_contains( $slug, '/' ) ? $slug : 'lazyblock/' . $slug ] = true;
		}

		$prefix   = str_contains( $base, '/' ) ? '' : 'lazyblock/';
		$suffix   = 2;
		$registry = WP_Block_Type_Registry::get_instance();
		while ( isset( $names[ $prefix . $base . '-' . $suffix ] ) || $registry->is_registered( $prefix . $base . '-' . $suffix ) ) {
			++$suffix;
		}

		return $base . '-' . $suffix;
	}

	/**
	 * Filter every proposed row of known block meta.
	 *
	 * @param int    $post_id   Destination post ID.
	 * @param int    $source_id Source post ID.
	 * @param array  $meta_keys Meta keys eligible for the copy.
	 * @param string $slug      The copy's block slug.
	 * @return array Slashed values by key, with an empty list for keys skipped by the filter.
	 */
	private function filter_duplicate_block_meta( $post_id, $source_id, $meta_keys, $slug ) {
		$blocks    = lazyblocks()->blocks();
		$defaults  = $blocks->get_block_defaults();
		$proposals = array( array() );
		$rows      = array();

		foreach ( array_intersect( $meta_keys, array_keys( $defaults ) ) as $key ) {
			$values = get_post_custom_values( $key, $source_id );
			foreach ( $values ?? array() as $index => $value ) {
				$proposals[ $index ][ $key ] = 'lazyblocks_slug' === $key ? $slug : maybe_unserialize( $value );
				$rows[ $key ]                = array();
			}
		}

		foreach ( $proposals as $index => $data ) {
			$proposal    = array_replace( $proposals[0], $data );
			$row_indexes = array_fill_keys( array_keys( $data ), $index );
			$filtered    = $blocks->filter_block_data_before_write( $post_id, $proposal, 'duplicate', $row_indexes );
			foreach ( array_intersect_key( $filtered, 0 === $index ? $defaults : $data ) as $key => $value ) {
				$prepared = array_key_exists( $key, $data ) && $data[ $key ] === $value
					? wp_slash( $value )
					: $blocks->prepare_block_meta_value( $post_id, $key, $value );
				if ( null !== $prepared ) {
					$rows[ $key ][] = $prepared;
				}
			}
		}

		return $rows;
	}

	/**
	 * Add notice
	 *
	 * @param string $text - notice text.
	 * @param string $type - notice type [success, warning, error, info].
	 * @return void
	 */
	private function add_notice( $text, $type ) {
		$this->notices[] = array(
			'text' => $text,
			'type' => $type,
		);
	}

	/**
	 * Add admin notices if available
	 */
	public function admin_notices() {
		if ( ! empty( $this->notices ) ) {
			foreach ( $this->notices as $notice ) {
				?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible">
					<p><?php echo wp_kses_post( $notice['text'] ); ?></p>
				</div>
				<?php
			}
		}
	}
}
