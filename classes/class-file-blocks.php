<?php
/**
 * File-backed Lazy Blocks definitions.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Discover, register, edit and export file-backed block definitions.
 */
class LazyBlocks_File_Blocks {
	const MANIFEST = 'lazy-block.json';
	const VERSION  = 1;

	/**
	 * Plugin directories registered for the current request.
	 *
	 * @var array
	 */
	private $plugin_directories = array();

	/**
	 * Block bundles discovered for the current request.
	 *
	 * @var array|null
	 */
	private $bundles;

	/**
	 * Discovery diagnostics.
	 *
	 * @var string[]
	 */
	private $issues = array();

	/**
	 * Block types registered from discovered bundles.
	 *
	 * @var array
	 */
	private $registered_blocks = array();

	/**
	 * Register a directory of block folders from a plugin.
	 *
	 * @param string $directory Absolute directory in the plugin.
	 * @return bool Whether the directory was registered.
	 */
	public function add_plugin_directory( $directory ) {
		$root = realpath( WP_PLUGIN_DIR );
		$path = realpath( $directory );

		if ( ! $root || ! $path || $root === $path || ! is_dir( $path ) ) {
			return false;
		}

		$relative  = plugin_basename( $path );
		$installed = realpath( $root . '/' . $relative );
		if ( $path !== $installed ) {
			return false;
		}

		$this->plugin_directories[ $path ] = array(
			'url'        => plugins_url( $relative ),
			'capability' => 'edit_plugins',
			'label'      => strtok( $relative, '/' ),
		);
		$this->bundles                     = null;
		lazyblocks()->blocks()->clear_blocks_result_cache();

		return true;
	}

	/**
	 * Discover the available block definitions.
	 *
	 * @return array Definitions keyed by the full block name.
	 */
	public function get_bundles() {
		if ( null !== $this->bundles ) {
			return $this->bundles;
		}

		$this->bundles = array();
		$this->issues  = array();
		$directories   = array_column( $this->get_themes(), null, 'directory' ) + $this->plugin_directories;

		foreach ( $directories as $directory => $source ) {
			$root = realpath( $directory );

			if ( ! $root || is_link( $directory ) ) {
				continue;
			}

			$paths = glob( $root . '/*/' . self::MANIFEST );
			foreach ( is_array( $paths ) ? $paths : array() as $path ) {
				$folder = dirname( $path );

				if ( is_link( $folder ) || is_link( $path ) ) {
					continue;
				}

				$definition = $this->read_manifest( $path );
				if ( is_wp_error( $definition ) ) {
					$this->issues[] = $definition->get_error_message();
					continue;
				}

				$slug = $definition['slug'];
				if ( isset( $this->bundles[ $slug ] ) ) {
					if ( ! empty( $source['parent'] ) && ( $this->bundles[ $slug ]['theme'] ?? '' ) === get_stylesheet() ) {
						$this->bundles[ $slug ]['overrides_parent'] = true;
						continue;
					}

					$this->issues[] = sprintf(
						/* translators: %s: block name. */
						__( 'More than one folder defines the block %s.', 'lazy-blocks' ),
						$slug
					);
					$this->bundles[ $slug ]['duplicate'] = true;
					continue;
				}

				$this->bundles[ $slug ] = $source + array(
					'folder'     => $folder,
					'definition' => $definition,
					'asset_url'  => $source['url'] . '/' . rawurlencode( basename( $folder ) ),
					'duplicate'  => false,
				);
			}
		}

		return $this->bundles;
	}

	/**
	 * Get theme block directories, in registration order.
	 *
	 * @return array
	 */
	public function get_themes() {
		$themes = array();
		$roots  = array(
			array( get_stylesheet(), get_stylesheet_directory(), get_stylesheet_directory_uri(), false ),
		);

		if ( get_template() !== get_stylesheet() ) {
			$roots[] = array( get_template(), get_template_directory(), get_template_directory_uri(), true );
		}

		foreach ( $roots as list( $stylesheet, $path, $uri, $parent ) ) {
			$directory             = $path . '/blocks';
			$themes[ $stylesheet ] = array(
				'theme'      => $stylesheet,
				'label'      => wp_get_theme( $stylesheet )->get( 'Name' ),
				'directory'  => $directory,
				'url'        => $uri . '/blocks',
				'capability' => 'edit_themes',
				'parent'     => $parent,
				'writable'   => ! is_link( $directory ) && is_writable( is_dir( $directory ) ? $directory : $path ),
			);
		}

		return $themes;
	}

	/**
	 * Clear discovered definitions and the prepared runtime list.
	 */
	public function invalidate_discovery() {
		$this->bundles = null;
		lazyblocks()->blocks()->clear_blocks_result_cache();
	}

	/**
	 * Get the messages generated during discovery.
	 *
	 * @return string[]
	 */
	public function get_issues() {
		$this->get_bundles();
		return $this->issues;
	}

	/**
	 * Get the allowed source filenames for a block.
	 *
	 * @param string $method Output method.
	 * @return array Filenames keyed by builder setting.
	 */
	private function get_source_files( $method ) {
		return array(
			'code_frontend_html' => 'block.' . $method,
			'code_editor_html'   => 'editor.' . $method,
			'style_block'        => 'block.css',
			'style_editor'       => 'editor.css',
			'script_view'        => 'view.js',
		);
	}

	/**
	 * Get the schema of the versioned definition.
	 *
	 * @return array
	 */
	public function get_schema() {
		return LazyBlocks_Definition_Schema::get( $this->get_source_files( 'html' ), $this->get_source_files( 'php' ) );
	}

	/**
	 * Read and validate a manifest.
	 *
	 * @param string $path Manifest file path.
	 * @return array|WP_Error
	 */
	private function read_manifest( $path ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$content = file_get_contents( $path );
		return $this->decode_manifest( $content, dirname( $path ) );
	}

	/**
	 * Validate the definition from a discovery read or editor snapshot.
	 *
	 * @param string|false|null $content Manifest contents.
	 * @param string            $folder Block folder.
	 * @return array|WP_Error
	 */
	public function decode_manifest( $content, $folder ) {
		$data  = is_string( $content ) ? json_decode( $content ) : null;
		$valid = LazyBlocks_Definition_Schema::validate( $data, $this->get_schema() );
		if ( is_wp_error( $valid ) ) {
			return new WP_Error(
				'lazy_blocks_invalid_file_definition',
				sprintf(
					/* translators: 1: folder name, 2: validation error. */
					__( 'Invalid block definition in %1$s: %2$s', 'lazy-blocks' ),
					basename( $folder ),
					$valid->get_error_message()
				)
			);
		}

		return json_decode( $content, true );
	}

	/**
	 * Validate the settings used for registration and write-back.
	 *
	 * @param mixed $definition Decoded definition.
	 * @return true|WP_Error
	 */
	private function validate_manifest( $definition ) {
		return LazyBlocks_Definition_Schema::validate( $this->manifest_objects( $definition ), $this->get_schema() );
	}

	/**
	 * Validate the portable settings in a Site JSON or PHP export.
	 *
	 * @param array $definition Exported definition.
	 * @param bool  $registration Whether the definition is for add_block().
	 * @return true|WP_Error
	 */
	public function validate_exported_definition( $definition, $registration = false ) {
		$schema = $this->get_schema();
		if ( $registration ) {
			$schema['required'] = array( 'slug' );
		} else {
			unset( $schema['properties']['slug']['pattern'] );
		}

		$definition += array( 'version' => self::VERSION );
		if ( is_array( $definition['keywords'] ?? null ) ) {
			$definition['keywords'] = implode( ',', array_filter( $definition['keywords'], 'is_scalar' ) );
		}
		if ( isset( $definition['condition'] ) ) {
			$definition['condition_post_types'] = $definition['condition'];
		}
		if ( is_array( $definition['code'] ?? null ) ) {
			if ( 'template' === ( $definition['code']['output_method'] ?? null ) ) {
				$definition['code']['output_method'] = 'php';
			}
		}
		if ( ! $registration && is_array( $definition['controls'] ?? null ) ) {
			foreach ( $definition['controls'] as &$control ) {
				if ( is_array( $control ) ) {
					$control += LazyBlocks_Definition_Schema::control_defaults();
				}
			}
			unset( $control );
		}

		return LazyBlocks_Definition_Schema::validate( $this->manifest_objects( $definition ), $schema );
	}

	/**
	 * Convert a manifest to the builder data format.
	 *
	 * @param array $definition A validated definition.
	 * @return array
	 */
	private function get_builder_data( $definition ) {
		$data = array(
			'slug'               => $definition['slug'],
			'title'              => $definition['title'],
			'code_output_method' => 'html',
			'controls'           => array(),
		);

		foreach ( lazyblocks()->blocks()->get_block_defaults() as $meta_key => $default ) {
			$key = substr( $meta_key, strlen( 'lazyblocks_' ) );
			if ( str_starts_with( $key, 'supports_' ) ) {
				$data[ $key ] = $definition['supports'][ substr( $key, strlen( 'supports_' ) ) ] ?? $default;
			} elseif ( str_starts_with( $key, 'code_' ) ) {
				$code_key     = substr( $key, strlen( 'code_' ) );
				$data[ $key ] = in_array( $code_key, array( 'output_method', 'single_output', 'show_preview' ), true ) ? ( $definition['code'][ $code_key ] ?? $default ) : $default;
			} elseif ( ! in_array( $key, array( 'style_block', 'style_editor', 'script_view' ), true ) ) {
				$data[ $key ] = $definition[ $key ] ?? $default;
			}

			if ( ! is_array( $data[ $key ] ?? null ) && in_array( $default, array( 'true', 'false' ), true ) ) {
				$data[ $key ] = rest_sanitize_boolean( $data[ $key ] );
			}
		}

		$data['controls'] = lazyblocks()->blocks()->prepare_block_controls( $data['controls'], lazyblocks()->controls()->get_controls() ) + $data['controls'];

		return $data;
	}

	/**
	 * Find a source belonging to the bundle.
	 *
	 * @param array  $bundle Block bundle.
	 * @param string $key Builder field.
	 * @return string|null
	 */
	public function get_source_path( $bundle, $key ) {
		$files = $this->get_source_files( $bundle['definition']['code']['output_method'] ?? 'html' );
		if ( ! isset( $files[ $key ] ) ) {
			return null;
		}

		$path = $bundle['folder'] . '/' . $files[ $key ];

		return ! is_link( $path ) && is_file( $path ) && is_readable( $path ) ? $path : null;
	}

	/**
	 * Prepare file-backed definitions for the normal block registry.
	 *
	 * @return array
	 */
	public function get_runtime_blocks() {
		$blocks = array();
		foreach ( $this->get_bundles() as $slug => $bundle ) {
			if ( $this->has_native_registration( $slug ) ) {
				continue;
			}

			$definition = $bundle['definition'];
			$data       = $this->get_builder_data( $definition );

			if ( 'html' === $data['code_output_method'] ) {
				foreach ( array( 'code_frontend_html', 'code_editor_html' ) as $key ) {
					$path = $this->get_source_path( $bundle, $key );
					if ( $path ) {
						// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
						$data[ $key ] = file_get_contents( $path );
					}
				}
			}

			if ( null === $this->get_source_path( $bundle, 'code_editor_html' ) ) {
				$data['code_single_output'] = true;
			}

			$metadata = array( 'lazyblocks_file_backed' => true );
			foreach ( $data as $key => $value ) {
				$metadata[ 'lazyblocks_' . $key ] = $value;
			}

			$block                = lazyblocks()->blocks()->marshal_block_data( $metadata );
			$block['slug']        = $slug;
			$block['title']       = $definition['title'];
			$block['file_backed'] = true;
			$block['edit_url']    = current_user_can( 'edit_lazyblocks' ) ? $this->get_editor_url( $slug ) : null;
			$blocks[]             = $block;
		}

		return $blocks;
	}

	/**
	 * Track successful registrations to distinguish them from other block types.
	 *
	 * @param WP_Block_Type $type The newly registered block type.
	 */
	public function remember_registration( $type ) {
		$this->registered_blocks[ $type->name ] = $type;
	}

	/**
	 * Check whether WordPress already has another registration for this name.
	 *
	 * @param string $slug Full block name.
	 * @return bool
	 */
	private function has_native_registration( $slug ) {
		$type       = WP_Block_Type_Registry::get_instance()->get_registered( $slug );
		$registered = $this->registered_blocks[ $slug ] ?? null;
		return $type && $registered !== $type;
	}

	/**
	 * Register optional Pro assets against this block type.
	 *
	 * @param array $data Block type arguments.
	 * @param array $block Registered block data.
	 * @return array
	 */
	public function prepare_assets( $data, $block ) {
		if ( ! lazyblocks()->is_pro() || empty( $block['file_backed'] ) ) {
			return $data;
		}

		$bundle = $this->get_bundles()[ $block['slug'] ];
		$fields = array(
			'style_block'  => 'style',
			'style_editor' => 'editor_style',
			'script_view'  => 'view_script',
		);

		foreach ( $fields as $key => $field ) {
			$path = $this->get_source_path( $bundle, $key );
			if ( ! $path ) {
				continue;
			}

			$handle  = 'lazyblocks-file-' . md5( $block['slug'] ) . '-' . str_replace( '_', '-', $key );
			$url     = $bundle['asset_url'] . '/' . basename( $path );
			$version = (string) filemtime( $path );
			if ( 'view_script' === $field ) {
				wp_register_script( $handle, $url, array(), $version, true );
			} else {
				wp_register_style( $handle, $url, array(), $version );
			}
			$data[ $field ] = array_merge( (array) ( $data[ $field ] ?? array() ), array( $handle ) );
		}

		return $data;
	}
	/**
	 * Get the definition and source contents for a builder session.
	 *
	 * @param string $slug Full block name.
	 * @return array|WP_Error
	 */
	public function open( $slug ) {
		$bundle = $this->get_bundles()[ $slug ] ?? null;
		if ( ! $bundle ) {
			return new WP_Error( 'lazy_blocks_file_not_found', __( 'Block folder not found.', 'lazy-blocks' ), array( 'status' => 404 ) );
		}

		$files      = $this->snapshot( $bundle );
		$definition = $this->decode_manifest( $files[ self::MANIFEST ], $bundle['folder'] );
		if ( is_wp_error( $definition ) || $slug !== $definition['slug'] ) {
			return $this->changed_on_disk();
		}

		$data = $this->get_editor_data( $definition, $files );
		if ( ! current_user_can( $bundle['capability'] ) ) {
			foreach ( array_keys( $this->get_source_files( $data['code_output_method'] ) ) as $key ) {
				$data[ $key ] = '';
			}
		}

		$write_error = $this->get_write_error( $bundle );
		return array(
			'data'              => $data,
			'revision'          => $this->get_revision( $files ),
			'can_write'         => null === $write_error,
			'read_only_message' => $write_error ? $write_error->get_error_message() : '',
			'folder'            => basename( $bundle['folder'] ),
			'source'            => 'edit_themes' === $bundle['capability'] ? __( 'Theme files', 'lazy-blocks' ) : __( 'Plugin files', 'lazy-blocks' ),
		);
	}

	/**
	 * Build the editor settings from one manifest and its source files.
	 *
	 * @param array $definition Block definition.
	 * @param array $files File snapshot.
	 * @return array
	 */
	public function get_editor_data( $definition, $files ) {
		$data         = $this->get_builder_data( $definition );
		$source_files = $this->get_source_files( $data['code_output_method'] );
		foreach ( $source_files as $key => $file ) {
			$data[ $key ] = $files[ $file ] ?? '';
			if ( ! is_string( $data[ $key ] ) ) {
				$data[ $key ] = '';
			}
		}
		if ( ! is_string( $files[ $source_files['code_editor_html'] ] ?? null ) ) {
			$data['code_single_output'] = true;
		}

		return $data;
	}

	/**
	 * Build a new theme package from the standard builder fields.
	 *
	 * @param array $data Submitted builder data.
	 * @return array
	 */
	public function build_package( $data ) {
		$data = $this->filter_before_write( array(), $data );
		$name = $data['slug'] ?? '';
		if ( ! $name ) {
			$name = sanitize_title( $data['title'] ?? '' );
		}
		$slug       = str_contains( $name, '/' ) ? $name : 'lazyblock/' . $name;
		$definition = $this->merge_builder_data(
			array(
				'version' => self::VERSION,
				'slug'    => $slug,
			),
			$data
		);
		$method     = $definition['code']['output_method'] ?? 'html';
		$folder     = 'blocks/' . str_replace( '/', '-', $slug ) . '/';
		$files      = array( $folder . self::MANIFEST => $this->encode_manifest( $definition, true ) );
		foreach ( $this->get_source_files( $method ) as $key => $file ) {
			if ( ! str_starts_with( $key, 'code_' ) && ! lazyblocks()->is_pro() ) {
				continue;
			}
			if ( 'code_frontend_html' === $key || ! empty( $data[ $key ] ) || ( 'code_editor_html' === $key && false === ( $data['code_single_output'] ?? true ) ) ) {
				$files[ $folder . $file ] = $data[ $key ] ?? '';
			}
		}

		return $files;
	}

	/**
	 * Read the files that can change while an editor is open.
	 *
	 * @param array $bundle Block bundle.
	 * @return array
	 */
	private function snapshot( $bundle ) {
		$files  = array_unique(
			array_merge(
				array( self::MANIFEST ),
				array_values( $this->get_source_files( 'php' ) ),
				array_values( $this->get_source_files( 'html' ) )
			)
		);
		$result = array();

		foreach ( $files as $file ) {
			$path = $bundle['folder'] . '/' . $file;
			if ( is_link( $path ) ) {
				$result[ $file ] = false;
			} elseif ( is_file( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$result[ $file ] = file_get_contents( $path );
			} else {
				$result[ $file ] = null;
			}
		}

		return $result;
	}

	/**
	 * Calculate a revision from the entire bundle.
	 *
	 * @param array $files File contents keyed by filename.
	 * @return string
	 */
	private function get_revision( $files ) {
		return hash( 'sha256', serialize( $files ) );
	}

	/**
	 * Explain which permission or folder condition prevents writing.
	 *
	 * @param array $bundle Block bundle.
	 * @return WP_Error|null
	 */
	private function get_write_error( $bundle ) {
		if ( ! current_user_can( $bundle['capability'] ) ) {
			$message = __( 'WordPress does not allow editing these plugin or theme files. Their code is hidden in the editor.', 'lazy-blocks' );
		} elseif ( ! current_user_can( 'edit_lazyblocks' ) || ! lazyblocks()->blocks()->is_allowed_unfiltered_html() ) {
			$message = __( 'Your account does not have permission to change this block folder.', 'lazy-blocks' );
		} else {
			$slug       = $bundle['definition']['slug'];
			$registered = lazyblocks()->blocks()->get_block( $slug );
			if ( $bundle['duplicate'] || $this->has_native_registration( $slug ) || empty( $registered['file_backed'] ) ) {
				$message = __( 'Another block or folder uses this block name. This folder is read-only.', 'lazy-blocks' );
			} elseif ( ! is_writable( $bundle['folder'] ) ) {
				$message = __( 'WordPress cannot write to this block folder.', 'lazy-blocks' );
			} else {
				return null;
			}
		}
		return new WP_Error( 'lazy_blocks_file_read_only', $message, array( 'status' => 403 ) );
	}

	/**
	 * Convert builder inputs into a versioned manifest.
	 *
	 * @param array $definition Original manifest.
	 * @param array $data Builder field values.
	 * @return array
	 */
	private function merge_builder_data( $definition, $data ) {
		if ( isset( $data['title'] ) ) {
			$definition['title'] = $data['title'];
		}

		$metadata = lazyblocks()->blocks()->get_block_defaults();
		foreach ( $data as $key => $value ) {
			if ( ! array_key_exists( 'lazyblocks_' . $key, $metadata ) || 'slug' === $key ) {
				continue;
			}

			if ( str_starts_with( $key, 'supports_' ) ) {
				$definition['supports'][ substr( $key, strlen( 'supports_' ) ) ] = $value;
			} elseif ( 'code_output_method' === $key || 'code_show_preview' === $key || 'code_single_output' === $key ) {
				$definition['code'][ substr( $key, strlen( 'code_' ) ) ] = $value;
			} elseif ( ! str_starts_with( $key, 'code_' ) && ! in_array( $key, array( 'style_block', 'style_editor', 'script_view' ), true ) ) {
				$definition[ $key ] = $value;
			}
		}

		return $definition;
	}

	/**
	 * Save changes to one file-backed block.
	 *
	 * @param string $slug Full block name.
	 * @param array  $data Submitted builder fields.
	 * @param string $revision Revision loaded into the editor.
	 * @return array|WP_Error
	 */
	public function save( $slug, $data, $revision ) {
		$bundle      = $this->get_bundles()[ $slug ] ?? null;
		$write_error = $bundle
			? $this->get_write_error( $bundle )
			: new WP_Error( 'lazy_blocks_file_read_only', __( 'This block folder is read-only.', 'lazy-blocks' ), array( 'status' => 403 ) );
		if ( $write_error ) {
			return $write_error;
		}

		$lock_name = 'lazy-blocks-' . hash( 'sha256', $bundle['folder'] ) . '.lock';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$lock = fopen( trailingslashit( get_temp_dir() ) . $lock_name, 'c' );
		if ( ! $lock ) {
			return new WP_Error( 'lazy_blocks_file_write_failed', __( 'Could not lock the block folder.', 'lazy-blocks' ), array( 'status' => 500 ) );
		}

		try {
			if ( ! flock( $lock, LOCK_EX ) ) {
				return new WP_Error( 'lazy_blocks_file_write_failed', __( 'Could not lock the block folder.', 'lazy-blocks' ), array( 'status' => 500 ) );
			}

			clearstatcache();
			$files = $this->snapshot( $bundle );
			if ( ! hash_equals( $this->get_revision( $files ), $revision ) ) {
				return $this->changed_on_disk();
			}

			$original_definition = $this->decode_manifest( $files[ self::MANIFEST ], $bundle['folder'] );
			if ( is_wp_error( $original_definition ) || $slug !== $original_definition['slug'] ) {
				return $this->changed_on_disk();
			}

			$stored     = $this->get_editor_data( $original_definition, $files );
			$data       = $this->filter_before_write( $stored, $data );
			$definition = $this->merge_builder_data( $original_definition, $data );
			$valid      = $this->validate_manifest( $definition );
			if ( is_wp_error( $valid ) ) {
				$valid->add_data( array( 'status' => 400 ) );
				return $valid;
			}

			$method        = $definition['code']['output_method'] ?? 'html';
			$single_output = $data['code_single_output'] ?? $stored['code_single_output'];
			$changes       = array();
			foreach ( $this->get_source_files( $method ) as $key => $file ) {
				$empty_editor = 'code_editor_html' === $key && false === $single_output && null === $files[ $file ];
				if ( $empty_editor && ! isset( $data[ $key ] ) ) {
					$data[ $key ] = '';
				}
				if ( ! array_key_exists( $key, $data ) || ! is_string( $data[ $key ] ) || ( ! $empty_editor && ( $files[ $file ] ?? '' ) === $data[ $key ] ) ) {
					continue;
				}

				if ( ! str_starts_with( $key, 'code_' ) && ! lazyblocks()->is_pro() ) {
					continue;
				}

				$changes[ $file ] = $data[ $key ];
			}

			if ( $definition !== $original_definition ) {
				$changes[ self::MANIFEST ] = $this->encode_manifest( $definition );
			}

			$saved = $this->write_files( $bundle, $files, $changes );
			if ( is_wp_error( $saved ) ) {
				return $saved;
			}

			$this->bundles = null;
			return $this->open( $slug );
		} finally {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $lock );
		}
	}

	/**
	 * Report an editor session whose on-disk definition changed.
	 *
	 * @return WP_Error
	 */
	private function changed_on_disk() {
		return new WP_Error( 'lazy_blocks_file_changed', __( 'These block files changed on disk. Copy any unsaved edits before reloading the editor.', 'lazy-blocks' ), array( 'status' => 409 ) );
	}

	/**
	 * Run the same extension write policy as other block edits.
	 *
	 * @param array $stored_data Stored builder fields.
	 * @param array $changes Submitted builder fields.
	 * @return array
	 */
	private function filter_before_write( $stored_data, $changes ) {
		$stored = array();
		foreach ( $stored_data as $key => $value ) {
			$stored[ 'lazyblocks_' . $key ] = $value;
		}

		$proposed = $stored;
		foreach ( $changes as $key => $value ) {
			$proposed[ 'lazyblocks_' . $key ] = $value;
		}

		$filtered = apply_filters(
			'lzb/block_data_before_write',
			$proposed,
			$stored,
			array(
				'source'  => 'file',
				'post_id' => 0,
			)
		);
		$result   = array();
		foreach ( array_keys( $changes ) as $key ) {
			$meta_key = 'lazyblocks_' . $key;
			if ( array_key_exists( $meta_key, $filtered ) ) {
				$result[ $key ] = $filtered[ $meta_key ];
			}
		}

		return $result;
	}

	/**
	 * Preserve map fields when encoding builder arrays as JSON.
	 *
	 * @param array $definition Block definition.
	 * @return object
	 */
	private function manifest_objects( $definition ) {
		foreach ( array( 'controls', 'supports', 'code' ) as $key ) {
			if ( is_array( $definition[ $key ] ?? null ) ) {
				$definition[ $key ] = (object) $definition[ $key ];
			}
		}

		return (object) $definition;
	}

	/**
	 * Encode a portable manifest.
	 *
	 * @param array $definition Block definition.
	 * @param bool  $export Whether to include the published schema reference.
	 * @return string
	 */
	public function encode_manifest( $definition, $export = false ) {
		if ( $export ) {
			$definition = array( '$schema' => LazyBlocks_Definition_Schema::ID ) + $definition;
		}

		return wp_json_encode( $this->manifest_objects( $definition ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n";
	}

	/**
	 * Replace changed files, restoring the previous contents if replacement fails.
	 *
	 * @param array $bundle Block bundle.
	 * @param array $original File contents read before saving.
	 * @param array $changes New file contents keyed by filename.
	 * @return true|WP_Error
	 */
	private function write_files( $bundle, $original, $changes ) {
		$folder  = $bundle['folder'];
		$staged  = array();
		$backups = array();
		$applied = array();
		$error   = new WP_Error( 'lazy_blocks_file_write_failed', __( 'Could not save the block files.', 'lazy-blocks' ), array( 'status' => 500 ) );

		try {
			foreach ( $changes as $file => $content ) {
				$path = $folder . '/' . $file;
				if ( false === $original[ $file ] || is_link( $path ) || ( file_exists( $path ) && ( ! is_file( $path ) || ! is_writable( $path ) ) ) ) {
					return $error;
				}

				$staged[ $file ] = tempnam( $folder, '.lzb-' );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				if ( ! $staged[ $file ] || strlen( $content ) !== file_put_contents( $staged[ $file ], $content ) ) {
					return $error;
				}

				if ( str_ends_with( $file, '.php' ) ) {
					$valid = $this->check_php( $staged[ $file ], $file );
					if ( is_wp_error( $valid ) ) {
						return $valid;
					}
				}

				if ( null !== $original[ $file ] ) {
					$backups[ $file ] = tempnam( $folder, '.lzb-' );
					if ( ! $backups[ $file ] || ! copy( $path, $backups[ $file ] ) ) {
						return $error;
					}
				}

				$mode = file_exists( $path ) ? fileperms( $path ) & 0777 : 0644;
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
				if ( ! chmod( $staged[ $file ], $mode ) ) {
					return $error;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
				if ( isset( $backups[ $file ] ) && ! chmod( $backups[ $file ], $mode ) ) {
					return $error;
				}
			}

			clearstatcache();
			$current = $this->snapshot( $bundle );
			if ( $original !== $current ) {
				return $this->changed_on_disk();
			}

			foreach ( $staged as $file => $temp ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
				if ( ! rename( $temp, $folder . '/' . $file ) ) {
					foreach ( array_reverse( $applied ) as $applied_file ) {
						$path = $folder . '/' . $applied_file;
						if ( isset( $backups[ $applied_file ] ) ) {
							// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
							rename( $backups[ $applied_file ], $path );
						} else {
							wp_delete_file( $path );
						}
					}
					return $error;
				}
				$applied[] = $file;
			}

			return true;
		} finally {
			foreach ( array_merge( array_values( $staged ), array_values( $backups ) ) as $temp ) {
				if ( $temp && is_file( $temp ) ) {
					wp_delete_file( $temp );
				}
			}
		}
	}

	/**
	 * Compile-check a staged PHP template before publishing it.
	 *
	 * @param string $path Temporary file.
	 * @param string $name Display name of the template.
	 * @return true|WP_Error
	 */
	public function check_php( $path, $name ) {
		$binary         = PHP_BINDIR . DIRECTORY_SEPARATOR . ( 'Windows' === PHP_OS_FAMILY ? 'php.exe' : 'php' );
		$short_open_tag = filter_var( ini_get( 'short_open_tag' ), FILTER_VALIDATE_BOOLEAN ) ? '1' : '0';

		if ( ! function_exists( 'proc_open' ) || ! is_executable( $binary ) ) {
			return new WP_Error(
				'lazy_blocks_php_check_unavailable',
				__( 'This server cannot validate PHP files. Edit the template in your project files.', 'lazy-blocks' ),
				array( 'status' => 422 )
			);
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open
		$process = proc_open(
			array( $binary, '-n', '-d', 'short_open_tag=' . $short_open_tag, '-l', $path ),
			array(
				0 => array( 'pipe', 'r' ),
				1 => array( 'pipe', 'w' ),
				2 => array( 'redirect', 1 ),
			),
			$pipes
		);
		if ( ! is_resource( $process ) ) {
			return new WP_Error(
				'lazy_blocks_php_check_unavailable',
				__( 'This server cannot validate PHP files. Edit the template in your project files.', 'lazy-blocks' ),
				array( 'status' => 422 )
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $pipes[0] );
		$output = stream_get_contents( $pipes[1] );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $pipes[1] );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_close
		if ( 0 !== proc_close( $process ) ) {
			return new WP_Error( 'lazy_blocks_invalid_php', trim( str_replace( $path, $name, $output ) ), array( 'status' => 400 ) );
		}

		return true;
	}

	/**
	 * Build the portable files for an existing database-backed block.
	 *
	 * @param WP_Post $post Block post.
	 * @param string  $slug Full block name.
	 * @return array|WP_Error
	 */
	public function get_export_files( $post, $slug ) {
		$data = array();
		foreach ( lazyblocks()->blocks()->get_meta_boxes( $post->ID ) as $key => $value ) {
			$data[ substr( $key, strlen( 'lazyblocks_' ) ) ] = $value;
		}

		$data['title'] = $post->post_title;
		$is_template   = 'template' === $data['code_output_method'];
		$method        = $is_template ? 'php' : $data['code_output_method'];
		$files         = array();
		$folder        = 'blocks/' . str_replace( '/', '-', $slug );
		$template      = $is_template ? lazyblocks()->blocks()->marshal_block_data_with_controls( $post->ID, $post->post_title, null, lazyblocks()->controls()->get_controls() ) : null;

		foreach ( $this->get_source_files( $method ) as $key => $file ) {
			if ( $is_template ) {
				$content = $this->read_theme_source( $folder, $file, $template );
				if ( is_wp_error( $content ) ) {
					return $content;
				}
				if ( null === $content && 'block.php' === $file ) {
					return new WP_Error( 'lazy_blocks_export_missing_template', __( 'The block template could not be located for ZIP export.', 'lazy-blocks' ) );
				}
			} else {
				$content = $data[ $key ];
			}

			$required = 'code_frontend_html' === $key || ( 'code_editor_html' === $key && ( $is_template || empty( $data['code_single_output'] ) ) );
			if ( is_string( $content ) && ( '' !== $content || $required ) ) {
				if ( str_ends_with( $file, '.php' ) ) {
					$portable = $this->check_portable_php( $content );
					if ( is_wp_error( $portable ) ) {
						return $portable;
					}
				}
				$files[ $folder . '/' . $file ] = $content;
			}
		}

		$data['code_output_method'] = $method;
		if ( $is_template ) {
			$data['code_single_output'] = ! isset( $files[ $folder . '/editor.php' ] );
		}
		$definition = $this->merge_builder_data(
			array(
				'version' => self::VERSION,
				'slug'    => $slug,
			),
			$data
		);
		$valid      = $this->validate_manifest( $definition );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$files[ $folder . '/' . self::MANIFEST ] = $this->encode_manifest( $definition, true );

		return $files;
	}

	/**
	 * Package the effective files for one registered definition.
	 *
	 * @param string $slug Full block name.
	 * @return array|WP_Error
	 */
	public function get_bundle_files( $slug ) {
		$package = $this->get_bundle_export_package( $slug );
		if ( is_wp_error( $package ) ) {
			return $package;
		}

		$folder = 'blocks/' . str_replace( '/', '-', $slug ) . '/';
		$result = array();
		foreach ( $package['files'] as $file => $content ) {
			$result[ $folder . $file ] = $content;
		}
		return $result;
	}

	/**
	 * Read the portable definition and sources as one authorized snapshot.
	 *
	 * @param string $slug Full block name.
	 * @return array|WP_Error
	 */
	public function get_bundle_export_package( $slug ) {
		$bundle = $this->get_bundles()[ $slug ] ?? null;
		if ( ! $bundle || ! current_user_can( $bundle['capability'] ) ) {
			return new WP_Error( 'lazy_blocks_file_access', __( 'You are not allowed to export this block’s source files.', 'lazy-blocks' ) );
		}

		$snapshot   = $this->snapshot( $bundle );
		$definition = $this->decode_manifest( $snapshot[ self::MANIFEST ], $bundle['folder'] );
		if ( is_wp_error( $definition ) || $slug !== $definition['slug'] ) {
			return $this->changed_on_disk();
		}

		$files = array( self::MANIFEST => $this->encode_manifest( (array) json_decode( $snapshot[ self::MANIFEST ] ), true ) );
		foreach ( $this->get_source_files( $definition['code']['output_method'] ?? 'html' ) as $key => $file ) {
			if ( false === $snapshot[ $file ] ) {
				return new WP_Error( 'lazy_blocks_file_unreadable', __( 'A block source file could not be read.', 'lazy-blocks' ) );
			}
			if ( is_string( $snapshot[ $file ] ) ) {
				if ( str_ends_with( $file, '.php' ) ) {
					$portable = $this->check_portable_php( $snapshot[ $file ] );
					if ( is_wp_error( $portable ) ) {
						return $portable;
					}
				}
				$files[ $file ] = $snapshot[ $file ];
			} elseif ( 'code_frontend_html' === $key ) {
				$files[ $file ] = '';
			}
		}

		return array(
			'definition' => $definition,
			'files'      => $files,
		);
	}

	/**
	 * Verify that a PHP template can travel without its directory.
	 *
	 * @param string $source Template source.
	 * @return true|WP_Error
	 */
	public function check_portable_php( $source ) {
		foreach ( token_get_all( $source ) as $token ) {
			if ( is_array( $token ) && in_array( $token[0], array( T_DIR, T_FILE, T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE ), true ) ) {
				return new WP_Error( 'lzb_template_not_portable', __( 'This PHP template uses its file location or loads other PHP files. Copy the files as part of the theme or plugin project.', 'lazy-blocks' ) );
			}
		}
		return true;
	}

	/**
	 * Link to the standard editor for a file block.
	 *
	 * @param string $slug Full block name.
	 * @return string
	 */
	public function get_editor_url( $slug ) {
		return add_query_arg(
			array(
				'post_type'       => 'lazyblocks',
				'action'          => 'edit',
				'lazyblocks_file' => rawurlencode( $slug ),
			),
			admin_url( 'post.php' )
		);
	}
	/**
	 * Read a Theme Template source for an authorized export.
	 *
	 * @param string $folder Theme block folder.
	 * @param string $file Bundle filename.
	 * @param array  $block Runtime block data.
	 * @return string|null|WP_Error
	 */
	private function read_theme_source( $folder, $file, $block ) {
		$relative = $folder . '/' . $file;
		if ( str_ends_with( $file, '.php' ) ) {
			$args   = array(
				'attributes'      => array(),
				'block'           => $block,
				'render_location' => 'editor.php' === $file ? 'editor' : 'frontend',
				'context'         => null,
			);
			$blocks = lazyblocks()->blocks();
			$path   = $blocks->template_exists( '/' . $relative, $args ) ? $blocks->resolve_template_path( '/' . $relative, $args ) : '';
		} else {
			$path = locate_template( array( $relative ) );
			$path = apply_filters( 'lzb/file_block_export_asset', $path, $relative, $block, $file );
		}

		$path = $path ? realpath( $path ) : false;
		if ( ! $path || ! is_file( $path ) ) {
			return null;
		}

		$directories = array(
			realpath( get_stylesheet_directory() ) => 'edit_themes',
			realpath( get_template_directory() )   => 'edit_themes',
			realpath( WP_PLUGIN_DIR )              => 'edit_plugins',
		);
		foreach ( $directories as $root => $capability ) {
			if ( $root && str_starts_with( $path, $root . DIRECTORY_SEPARATOR ) && current_user_can( $capability ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$content = file_get_contents( $path );
				if ( is_string( $content ) ) {
					return $content;
				}
				break;
			}
		}

		return new WP_Error( 'lazy_blocks_export_template_read_denied', __( 'ZIP export requires permission to read the block template files.', 'lazy-blocks' ) );
	}
}
