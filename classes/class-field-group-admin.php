<?php
/**
 * Field group editor assets and definition transfer.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds field group actions to the WordPress list table and editor.
 */
class LazyBlocks_Field_Group_Admin {
	/**
	 * Definition registry.
	 *
	 * @var LazyBlocks_Field_Groups
	 */
	private $groups;

	/**
	 * Connect the editor and list-table actions.
	 *
	 * @param LazyBlocks_Field_Groups $groups Field group registry.
	 */
	public function __construct( $groups ) {
		$this->groups = $groups;
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue' ), 10 );
		add_filter( 'block_editor_settings_all', array( $this, 'builder_settings' ), 10, 2 );
		add_filter( 'allowed_block_types_all', array( $this, 'allowed_blocks' ), 10, 2 );
		add_action(
			'add_meta_boxes_' . LazyBlocks_Field_Groups::POST_TYPE,
			static function () {
				remove_meta_box( 'postcustom', LazyBlocks_Field_Groups::POST_TYPE, 'normal' );
			}
		);
		add_action( 'load-edit.php', array( $this, 'load_list' ) );
		add_action( 'admin_post_lzb_field_group', array( $this, 'list_action' ) );
		add_filter( 'rest_request_before_callbacks', array( $this, 'protect_definitions' ), 10, 3 );
	}

	/**
	 * Exclude the definition endpoints from users without builder access.
	 *
	 * @param mixed           $response REST response.
	 * @param array           $handler  Matched route handler.
	 * @param WP_REST_Request $request  Incoming request.
	 * @return mixed
	 */
	public function protect_definitions( $response, $handler, $request ) {
		// WordPress matches routes in any letter case, and with a line break at the end.
		if ( preg_match( '#^/wp/v2/' . LazyBlocks_Field_Groups::POST_TYPE . '(?:/|$)#i', $request->get_route() ) && ! current_user_can( 'edit_lazyblocks' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You cannot manage field groups.', 'lazy-blocks' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return $response;
	}

	/**
	 * Restrict definition canvases to the post preview.
	 *
	 * @param bool|array              $allowed Allowed block types.
	 * @param WP_Block_Editor_Context $context Editor context.
	 * @return bool|array
	 */
	public function allowed_blocks( $allowed, $context ) {
		return LazyBlocks_Field_Groups::POST_TYPE === ( $context->post->post_type ?? '' ) ? array() : $allowed;
	}

	/**
	 * Set the preview canvas to read-only editing settings.
	 *
	 * @param array                   $settings Editor settings.
	 * @param WP_Block_Editor_Context $context  Editor context.
	 * @return array
	 */
	public function builder_settings( $settings, $context ) {
		if ( LazyBlocks_Field_Groups::POST_TYPE === ( $context->post->post_type ?? '' ) ) {
			$settings['codeEditingEnabled'] = false;
			$settings['richEditingEnabled'] = true;
		}
		return $settings;
	}

	/**
	 * Load shared control assets in an eligible post editor.
	 */
	public function enqueue() {
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base ) {
			return;
		}

		$type     = $screen->post_type;
		$builder  = LazyBlocks_Field_Groups::POST_TYPE === $type;
		$post_id  = get_the_ID();
		$groups   = $this->groups->groups_for( $type );
		$settings = array(
			'placements' => LazyBlocks_Field_Groups::placements(),
			'groups'     => array(),
		);

		$protected = $this->groups->protected_keys( $type );
		if ( $protected ) {
			wp_add_inline_script( 'lazyblocks-editor', 'window.lazyblocksFieldGroupKeys = ' . wp_json_encode( $protected ) . ';', 'before' );
		}
		if ( ! $builder && ! $groups ) {
			return;
		}

		LazyBlocks_Assets::enqueue_script( 'lazyblocks-editor' );
		LazyBlocks_Assets::enqueue_style( 'lazyblocks-editor' );
		LazyBlocks_Assets::enqueue_script( 'lazyblocks-field-groups', 'build/field-groups' );
		LazyBlocks_Assets::enqueue_style( 'lazyblocks-field-groups', 'build/field-groups' );
		wp_style_add_data( 'lazyblocks-field-groups', 'rtl', 'replace' );

		if ( $builder ) {
			$stored              = $this->groups->database_groups()[ $post_id ] ?? null;
			$settings           += array(
				'metaKey'      => LazyBlocks_Field_Groups::META_KEY,
				'catalog'      => LazyBlocks_Field_Group_Controls::catalog( true ),
				'postTypes'    => $this->groups->post_types(),
				'definition'   => $stored,
				'error'        => $this->groups->registration_error( $post_id ),
				'codeConflict' => $stored && isset( $this->groups->code_groups()[ $stored['id'] ] ),
			);
			$settings['schemas'] = array();
			foreach ( array_keys( $settings['catalog'] ) as $type ) {
				$settings['schemas'][ $type ] = LazyBlocks_Field_Group_Controls::schema( array( 'type' => $type ) );
			}
			LazyBlocks_Assets::enqueue_style( 'lazyblocks-block-builder', 'build/block-builder' );
			wp_style_add_data( 'lazyblocks-block-builder', 'rtl', 'replace' );
			wp_localize_script(
				'lazyblocks-field-groups',
				'lazyblocksBlockBuilderData',
				array(
					'controls'            => lazyblocks()->controls()->get_controls(),
					'controls_categories' => lazyblocks()->controls()->get_controls_categories(),
					'allowed_mime_types'  => get_allowed_mime_types(),
					'is_pro'              => lazyblocks()->is_pro(),
				)
			);
		} else {
			foreach ( $groups as &$group ) {
				foreach ( $group['controls'] as &$field ) {
					$field['can_edit'] = current_user_can( 'edit_post_meta', $post_id, $field['name'] );
				}
				unset( $field );
			}
			unset( $group );
			$settings['groups']   = $groups;
			$settings['taxonomy'] = $this->groups->post_types()[ $type ]['taxonomy'];
		}
		wp_localize_script( 'lazyblocks-field-groups', 'lazyblocksFieldGroups', $settings );
	}

	/**
	 * Render the field group list in the layout of the Blocks list.
	 */
	public function load_list() {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . LazyBlocks_Field_Groups::POST_TYPE !== $screen->id || ! current_user_can( 'edit_lazyblocks' ) ) {
			return;
		}

		require_once __DIR__ . '/class-definitions-list-table.php';
		require_once __DIR__ . '/class-field-groups-list-table.php';
		$table = new LazyBlocks_Field_Groups_List_Table( $this->groups, array( $this, 'definition_actions' ) );
		$this->handle_bulk_action( $table );
		add_screen_option(
			'per_page',
			array(
				'default' => 20,
				'option'  => 'edit_lzb_field_group_per_page',
			)
		);
		$table->prepare_items();

		global $title, $parent_file, $submenu_file;
		$title        = __( 'Field Groups', 'lazy-blocks' );
		$parent_file  = 'edit.php?post_type=lazyblocks';
		$submenu_file = 'edit.php?post_type=' . LazyBlocks_Field_Groups::POST_TYPE;
		$status       = LazyBlocks_Definitions_List_Table::requested_status();
		$notice       = $this->list_notice();
		require ABSPATH . 'wp-admin/admin-header.php';
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Field Groups', 'lazy-blocks' ); ?></h1>
			<?php if ( current_user_can( 'edit_lazyblocks' ) ) : ?>
				<a class="page-title-action" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . LazyBlocks_Field_Groups::POST_TYPE ) ); ?>"><?php esc_html_e( 'Add field group', 'lazy-blocks' ); ?></a>
			<?php endif; ?>
			<hr class="wp-header-end">
			<?php if ( $notice ) : ?>
				<div id="message" class="notice notice-success is-dismissible"><p><?php echo esc_html( $notice ); ?></p></div>
			<?php endif; ?>
			<?php $table->views(); ?>
			<form id="lzb-field-group-filters" method="get" action="<?php echo esc_url( admin_url( 'edit.php' ) ); ?>">
				<input type="hidden" name="post_type" value="<?php echo esc_attr( LazyBlocks_Field_Groups::POST_TYPE ); ?>">
				<input type="hidden" name="post_status" value="<?php echo esc_attr( $status ); ?>">
				<?php $table->search_box( __( 'Search field groups', 'lazy-blocks' ), 'lzb-field-group' ); ?>
			</form>
			<form id="posts-filter" method="post" action="<?php echo esc_url( remove_query_arg( array( 'lzb_bulk', 'lzb_count', 'trashed', 'untrashed', 'deleted', 'ids' ) ) ); ?>">
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
		require ABSPATH . 'wp-admin/admin-footer.php';
		exit;
	}

	/**
	 * Result of the last list action, including the core Trash links.
	 *
	 * @return string
	 */
	private function list_notice() {
		$messages = array(
			/* translators: %s: number of field groups. */
			'activate'   => _n_noop( '%s field group activated.', '%s field groups activated.', 'lazy-blocks' ),
			/* translators: %s: number of field groups. */
			'deactivate' => _n_noop( '%s field group deactivated.', '%s field groups deactivated.', 'lazy-blocks' ),
			/* translators: %s: number of field groups. */
			'trash'      => _n_noop( '%s field group moved to the Trash.', '%s field groups moved to the Trash.', 'lazy-blocks' ),
			/* translators: %s: number of field groups. */
			'untrash'    => _n_noop( '%s field group restored from the Trash.', '%s field groups restored from the Trash.', 'lazy-blocks' ),
			/* translators: %s: number of field groups. */
			'delete'     => _n_noop( '%s field group permanently deleted.', '%s field groups permanently deleted.', 'lazy-blocks' ),
		);
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only result of a redirect.
		$action = sanitize_key( wp_unslash( $_GET['lzb_bulk'] ?? '' ) );
		$count  = absint( $_GET['lzb_count'] ?? 0 );
		foreach ( array(
			'trashed'   => 'trash',
			'untrashed' => 'untrash',
			'deleted'   => 'delete',
		) as $param => $core ) {
			if ( ! empty( $_GET[ $param ] ) ) {
				$action = $core;
				$count  = absint( $_GET[ $param ] );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $count || ! isset( $messages[ $action ] ) ) {
			return '';
		}
		return sprintf( translate_nooped_plural( $messages[ $action ], $count, 'lazy-blocks' ), number_format_i18n( $count ) );
	}

	/**
	 * Apply a bulk action to the selected saved field groups.
	 *
	 * @param LazyBlocks_Field_Groups_List_Table $table Field group list.
	 */
	private function handle_bulk_action( $table ) {
		$action = $table->current_action();
		if ( ! $action || empty( $_POST['post'] ) ) {
			return;
		}
		check_admin_referer( 'bulk-posts' );

		$ids    = array_filter(
			array_map( 'absint', (array) wp_unslash( $_POST['post'] ) ),
			static fn( $id ) => LazyBlocks_Field_Groups::POST_TYPE === get_post_type( $id ) && current_user_can( 'edit_post', $id )
		);
		$done   = 0;
		$errors = array();
		foreach ( $ids as $id ) {
			$status = get_post_status( $id );
			switch ( $action ) {
				case 'activate':
					$group = $this->groups->database_groups()[ $id ] ?? null;
					if ( 'publish' === $status ) {
						break;
					}
					$result = $group ? $this->store( array( 'active' => true ) + $group, $id ) : new WP_Error( 'lzb_field_group_invalid', $this->groups->registration_error( $id ) );
					if ( is_wp_error( $result ) ) {
						$errors[] = get_the_title( $id ) . ': ' . $result->get_error_message();
						break;
					}
					++$done;
					break;
				case 'deactivate':
					$result = 'publish' === $status ? wp_update_post(
						array(
							'ID'          => $id,
							'post_status' => 'draft',
						),
						true
					) : 0;
					if ( $result && ! is_wp_error( $result ) ) {
						++$done;
					}
					break;
				case 'trash':
					if ( current_user_can( 'delete_post', $id ) && wp_trash_post( $id ) ) {
						++$done;
					}
					break;
				case 'untrash':
					if ( current_user_can( 'delete_post', $id ) && wp_untrash_post( $id ) ) {
						++$done;
					}
					break;
				case 'delete':
					if ( current_user_can( 'delete_post', $id ) && 'trash' === $status && wp_delete_post( $id, true ) ) {
						++$done;
					}
					break;
			}
		}

		if ( $errors ) {
			wp_die(
				'<p>' . esc_html__( 'These field groups were not activated:', 'lazy-blocks' ) . '</p><ul><li>' . implode( '</li><li>', array_map( 'esc_html', $errors ) ) . '</li></ul>',
				'',
				array(
					'back_link' => true,
					'response'  => 400,
				)
			);
		}
		wp_safe_redirect(
			add_query_arg(
				array(
					'lzb_bulk'  => $action,
					'lzb_count' => $done,
				),
				LazyBlocks_Field_Groups_List_Table::list_url()
			)
		);
		exit;
	}

	/**
	 * Make nonce-protected links for definition actions.
	 *
	 * @param string $id     Numeric post ID or PHP definition ID.
	 * @param array  $group  Definition.
	 * @param bool   $source Whether this group is defined in PHP.
	 * @return array
	 */
	public function definition_actions( $id, $group, $source ) {
		$labels = array(
			'json' => __( 'Export JSON', 'lazy-blocks' ),
			'php'  => __( 'Export PHP', 'lazy-blocks' ),
		);
		if ( ! $source ) {
			$labels['duplicate'] = __( 'Duplicate', 'lazy-blocks' );
		}
		$actions = array();
		foreach ( $labels as $operation => $label ) {
			$url                   = add_query_arg(
				array(
					'action'    => 'lzb_field_group',
					'operation' => $operation,
					'id'        => $id,
					'source'    => $source ? 'php' : 'database',
				),
				admin_url( 'admin-post.php' )
			);
			$actions[ $operation ] = sprintf( '<a href="%s">%s</a>', esc_url( wp_nonce_url( $url, 'lzb-field-group-' . $operation . '-' . $id ) ), esc_html( $label ) );
		}
		return $actions;
	}

	/**
	 * Run a transfer or a list-table action.
	 */
	public function list_action() {
		if ( ! current_user_can( 'edit_lazyblocks' ) ) {
			wp_die( esc_html__( 'You cannot manage field groups.', 'lazy-blocks' ), '', array( 'response' => 403 ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
		$operation = sanitize_key( $_POST['operation'] ?? $_GET['operation'] ?? '' );
		$id        = sanitize_key( $_GET['id'] ?? '' );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.NonceVerification.Missing
		check_admin_referer( 'lzb-field-group-' . $operation . '-' . $id );

		$code  = 'php' === ( $_GET['source'] ?? '' );
		$group = $code ? ( $this->groups->code_groups()[ $id ] ?? null ) : ( $this->groups->database_groups()[ (int) $id ] ?? null );
		if ( ! $group || ( ! $code && ! current_user_can( 'edit_post', (int) $id ) ) ) {
			wp_die( esc_html__( 'Field group not available.', 'lazy-blocks' ), '', array( 'response' => 404 ) );
		}

		if ( 'json' === $operation || 'php' === $operation ) {
			$this->export( $group, $operation );
		}

		if ( ! $code && 'duplicate' === $operation ) {
			$group['id']    = wp_generate_uuid4();
			$group['title'] = sprintf(
				/* translators: %s: field group title. */
				__( '%s (copy)', 'lazy-blocks' ),
				$group['title']
			);
			$group['active'] = false;
			$suffix          = substr( $group['id'], 0, 8 );
			foreach ( $group['controls'] as &$field ) {
				$field['name']          = substr( $field['name'], 0, 245 ) . '-' . $suffix;
				$field['existing_meta'] = false;
			}
			unset( $field );
			$this->finish_action( $this->store( $group ) );
		}

		wp_die( esc_html__( 'Unknown field group action.', 'lazy-blocks' ), '', array( 'response' => 400 ) );
	}

	/**
	 * Download a portable definition.
	 *
	 * @param array  $group  Definition.
	 * @param string $format Download format.
	 */
	private function export( $group, $format ) {
		nocache_headers();
		header( 'Content-Disposition: attachment; filename=lzb-field-group-' . sanitize_file_name( $group['id'] ) . '.' . $format );
		if ( 'php' === $format ) {
			header( 'Content-Type: text/plain; charset=utf-8' );
			// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_var_export, WordPress.Security.EscapeOutput.OutputNotEscaped
			echo "<?php\nadd_action( 'lzb/init', static function () {\n";
			echo '    lazyblocks()->add_field_group( ' . var_export( $group, true ) . " );\n} );\n";
			// phpcs:enable WordPress.PHP.DevelopmentFunctions.error_log_var_export, WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			header( 'Content-Type: application/json; charset=utf-8' );
			echo wp_json_encode( $group, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		}
		exit;
	}

	/**
	 * Import or explicitly update a definition from a verified upload.
	 *
	 * @param array $upload  Uploaded file.
	 * @param bool  $replace Whether to replace a matching definition.
	 * @return int|WP_Error
	 */
	public function import_json( $upload, $replace ) {
		$file = isset( $upload['tmp_name'] ) && is_string( $upload['tmp_name'] ) ? $upload['tmp_name'] : '';
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data = is_uploaded_file( $file ) && UPLOAD_ERR_OK === ( $upload['error'] ?? null ) && filesize( $file ) <= MB_IN_BYTES
			? json_decode( file_get_contents( $file ), true )
			: null;
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$group = $this->groups->normalize( $data );
		if ( is_wp_error( $group ) ) {
			return $group;
		}
		$id = 0;
		foreach ( $this->groups->database_groups() as $post_id => $stored ) {
			if ( $stored['id'] === $group['id'] ) {
				$id = $post_id;
				break;
			}
		}
		if ( $id && ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'lzb_field_group_forbidden', __( 'You cannot edit this field group.', 'lazy-blocks' ) );
		}
		if ( $id && ! $replace ) {
			return $this->groups->check( $group );
		}
		return $this->store( $group, $id );
	}

	/**
	 * Validate and save an imported or copied definition.
	 *
	 * @param array $group Definition.
	 * @param int   $id    Existing database post ID, if any.
	 * @return int|WP_Error
	 */
	private function store( $group, $id = 0 ) {
		$stored     = $this->groups->database_groups()[ $id ] ?? array();
		$validation = apply_filters( 'lzb/field_groups/validate_definition_write', null, $group, $stored );
		if ( is_wp_error( $validation ) ) {
			return $validation;
		}
		$group = apply_filters( 'lzb/field_groups/definition_before_write', $group, $stored );
		$group = $this->groups->normalize( $group, $stored );
		if ( is_wp_error( $group ) ) {
			return $group;
		}
		$valid = $this->groups->check( $group, $id );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		if ( $group['active'] && ! current_user_can( 'publish_lazyblocks' ) ) {
			return new WP_Error( 'lzb_field_group_forbidden', __( 'You cannot activate field groups.', 'lazy-blocks' ) );
		}

		$result = wp_insert_post(
			wp_slash(
				array(
					'ID'          => $id,
					'post_title'  => $group['title'],
					'post_status' => $group['active'] ? 'publish' : 'draft',
					'post_type'   => LazyBlocks_Field_Groups::POST_TYPE,
					'meta_input'  => array( LazyBlocks_Field_Groups::META_KEY => wp_json_encode( $group ) ),
				)
			),
			true
		);
		return $result;
	}

	/**
	 * Redirect to the list or display a definition error.
	 *
	 * @param mixed $result Operation result.
	 */
	private function finish_action( $result ) {
		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				array(
					'back_link' => true,
					'response'  => 400,
				)
			);
		}
		wp_safe_redirect( admin_url( 'edit.php?post_type=' . LazyBlocks_Field_Groups::POST_TYPE ) );
		exit;
	}
}
