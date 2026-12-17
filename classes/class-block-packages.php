<?php
/**
 * Portable block packages and storage transitions.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read and install the same package format used by ZIP export.
 */
class LazyBlocks_Block_Packages {
	/**
	 * Read an archive without extracting any files to disk.
	 *
	 * @param string $path Uploaded ZIP path.
	 * @return array|WP_Error
	 */
	public function read_zip( $path ) {
		if ( ! class_exists( 'ZipArchive' ) ) {
			return new WP_Error( 'lzb_zip_unavailable', __( 'ZIP import requires the PHP ZIP extension.', 'lazy-blocks' ) );
		}

		$zip = new ZipArchive();
		if ( true !== $zip->open( $path, ZipArchive::RDONLY ) ) {
			return new WP_Error( 'lzb_invalid_zip', __( 'This file is not a readable ZIP archive.', 'lazy-blocks' ) );
		}

		try {
			$files = array();
			$total = 0;
			$limit = wp_max_upload_size();
			// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- ZipArchive's public property.
			$count = $zip->numFiles;
			for ( $index = 0; $index < $count; ++$index ) {
				$entry      = $zip->statIndex( $index );
				$name       = $entry['name'] ?? '';
				$platform   = null;
				$attributes = null;
				$zip->getExternalAttributesIndex( $index, $platform, $attributes );
				if ( ZipArchive::OPSYS_UNIX === $platform && 0120000 === ( ( $attributes >> 16 ) & 0170000 ) ) {
					return new WP_Error( 'lzb_invalid_zip_entry', $name . ': ' . __( 'The archive contains a symbolic link.', 'lazy-blocks' ) );
				}
				// macOS adds __MACOSX and .DS_Store to the archives it makes.
				if ( preg_match( '~^blocks/(?:[a-z][a-z0-9-]*/)?$|^__MACOSX/|(?:^|/)\.DS_Store$~D', $name ) ) {
					continue;
				}
				if ( ! $this->is_package_path( $name ) ) {
					return new WP_Error(
						'lzb_invalid_zip_entry',
						sprintf(
							/* translators: %s: file name. */
							__( 'The archive contains a file that does not belong to a block: %s', 'lazy-blocks' ),
							$name
						)
					);
				}
				if ( isset( $files[ $name ] ) ) {
					return new WP_Error(
						'lzb_invalid_zip_entry',
						sprintf(
							/* translators: %s: file name. */
							__( 'The archive contains the same file twice: %s', 'lazy-blocks' ),
							$name
						)
					);
				}
				if ( $entry['size'] > $limit - $total ) {
					return new WP_Error(
						'lzb_invalid_zip_entry',
						sprintf(
							/* translators: 1: size limit, 2: file name. */
							__( 'The unpacked files are larger than the %1$s upload limit of this site. Reading stopped at: %2$s', 'lazy-blocks' ),
							size_format( $limit ),
							$name
						)
					);
				}

				$stream = $zip->getStreamIndex( $index );
				if ( ! $stream ) {
					return new WP_Error( 'lzb_unreadable_zip_entry', $name . ': ' . __( 'A source file in the archive could not be read.', 'lazy-blocks' ) );
				}
				$content = stream_get_contents( $stream, $entry['size'] + 1 );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				fclose( $stream );
				if ( ! is_string( $content ) || strlen( $content ) !== $entry['size'] ) {
					return new WP_Error( 'lzb_unreadable_zip_entry', $name . ': ' . __( 'A source file has an unexpected size.', 'lazy-blocks' ) );
				}

				$files[ $name ] = $content;
				$total         += $entry['size'];
			}

			return $this->group_files( $files );
		} finally {
			$zip->close();
		}
	}

	/**
	 * Check a package member name.
	 *
	 * @param string $name Archive member.
	 * @return bool
	 */
	private function is_package_path( $name ) {
		return (bool) preg_match( '~^blocks/[a-z][a-z0-9-]*/(?:lazy-block\.json|(?:block|editor)\.(?:html|php|css)|view\.js)$~D', $name );
	}

	/**
	 * Read the manifest and sources of each package.
	 *
	 * @param array $files Contents keyed by ZIP path.
	 * @param bool  $portable Whether the inputs must travel without a source directory.
	 * @return array|WP_Error
	 */
	public function group_files( $files, $portable = true ) {
		$folders = array();
		foreach ( $files as $path => $content ) {
			if ( ! $this->is_package_path( $path ) ) {
				return new WP_Error( 'lzb_invalid_package', __( 'The package contains an unsupported file.', 'lazy-blocks' ) );
			}
			if ( ! is_string( $content ) ) {
				return new WP_Error( 'lzb_invalid_source', __( 'A block source file has invalid contents.', 'lazy-blocks' ) );
			}
			if ( $portable && str_ends_with( $path, '.php' ) ) {
				$supported = lazyblocks()->file_blocks()->check_portable_php( $content );
				if ( is_wp_error( $supported ) ) {
					return new WP_Error( $supported->get_error_code(), $path . ': ' . $supported->get_error_message() );
				}
			}
			$folders[ dirname( $path ) ][ basename( $path ) ] = $content;
		}

		$packages = array();
		foreach ( $folders as $folder => $contents ) {
			$definition = lazyblocks()->file_blocks()->decode_manifest( $contents[ LazyBlocks_File_Blocks::MANIFEST ] ?? null, $folder );
			if ( is_wp_error( $definition ) ) {
				return $definition;
			}
			$slug   = $definition['slug'];
			$method = $definition['code']['output_method'] ?? 'html';
			if ( isset( $packages[ $slug ] ) || ! isset( $contents[ 'block.' . $method ] ) || isset( $contents[ 'block.' . ( 'php' === $method ? 'html' : 'php' ) ] ) || isset( $contents[ 'editor.' . ( 'php' === $method ? 'html' : 'php' ) ] ) ) {
				return new WP_Error( 'lzb_invalid_package', $folder . ': ' . __( 'The archive contains duplicate block names or a template that does not match its manifest.', 'lazy-blocks' ) );
			}
			$packages[ $slug ] = array(
				'definition' => $definition,
				'files'      => $contents,
			);
		}

		return $packages ? $packages : new WP_Error( 'lzb_empty_package', __( 'The archive does not contain any blocks.', 'lazy-blocks' ) );
	}

	/**
	 * Convert supported legacy JSON definitions when the destination is a theme.
	 *
	 * @param array $items Legacy export items.
	 * @return array|WP_Error
	 */
	public function from_legacy_json( $items ) {
		$files         = array();
		$legacy_source = static fn( $value ) => is_bool( $value ) ? ( $value ? 'true' : 'false' ) : $value;
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				return new WP_Error( 'lzb_invalid_package', __( 'The file contains an invalid block definition.', 'lazy-blocks' ) );
			}
			$slug   = $item['slug'] ?? '';
			$method = $item['code']['output_method'] ?? 'html';
			$single = rest_sanitize_boolean( $item['code']['single_output'] ?? false );
			if ( ! is_string( $slug ) || ! in_array( $method, array( 'html', 'php' ), true ) || isset( $item['post_types'] ) || ! empty( $item['code']['editor_callback'] ) || ! empty( $item['code']['frontend_callback'] ) ) {
				return new WP_Error( 'lzb_legacy_theme_incompatible', __( 'This JSON includes templates or blocks without their source files. Choose Site to use the existing JSON importer.', 'lazy-blocks' ) );
			}

			$folder = 'blocks/' . str_replace( '/', '-', $slug ) . '/';
			if ( isset( $files[ $folder . LazyBlocks_File_Blocks::MANIFEST ] ) ) {
				return new WP_Error( 'lzb_duplicate_package', __( 'Two blocks in the export would use the same folder.', 'lazy-blocks' ) );
			}
			$files[ $folder . 'block.' . $method ] = $legacy_source( $item['code']['frontend_html'] ?? '' );
			$editor_source                         = $legacy_source( $item['code']['editor_html'] ?? '' );
			if ( ! $single || '' !== $editor_source ) {
				$files[ $folder . 'editor.' . $method ] = $editor_source;
			}
			foreach ( array(
				'block.css'  => $item['style']['block'] ?? '',
				'editor.css' => $item['style']['editor'] ?? '',
				'view.js'    => $item['script']['view'] ?? '',
			) as $file => $source ) {
				$source = $legacy_source( $source );
				if ( '' !== $source ) {
					$files[ $folder . $file ] = $source;
				}
			}

			$definition             = $item;
			$definition['version']  = LazyBlocks_File_Blocks::VERSION;
			$definition['keywords'] = implode( ',', array_filter( (array) ( $item['keywords'] ?? array() ), 'is_string' ) );
			$definition['category'] = $item['category_label'] ?? $item['category'] ?? '';
			$definition['code']     = array(
				'output_method' => $method,
				'single_output' => $single,
				'show_preview'  => $item['code']['show_preview'] ?? 'always',
			);
			if ( is_array( $definition['supports'] ?? null ) ) {
				if ( isset( $item['supports']['customClassName'] ) ) {
					$definition['supports']['classname'] = $item['supports']['customClassName'];
					unset( $definition['supports']['customClassName'] );
				}
				foreach ( array( 'effects', 'position', 'spacings', 'frame', 'transform', 'customCSS', 'display', 'attributes' ) as $key ) {
					if ( isset( $item['supports']['ghostkit'][ $key ] ) ) {
						$manifest_key                            = 'ghostkit_' . ( 'customCSS' === $key ? 'custom_css' : $key );
						$definition['supports'][ $manifest_key ] = $item['supports']['ghostkit'][ $key ];
					}
				}
				unset( $definition['supports']['ghostkit'] );
			}
			$definition['condition_post_types'] = $item['condition'] ?? array();
			unset( $definition['id'], $definition['edit_url'], $definition['style'], $definition['script'], $definition['condition'], $definition['file_backed'] );
			$files[ $folder . LazyBlocks_File_Blocks::MANIFEST ] = lazyblocks()->file_blocks()->encode_manifest( $definition, true );
		}

		return $this->group_files( $files );
	}

	/**
	 * Install packages in the chosen storage.
	 *
	 * @param array  $packages Validated block packages.
	 * @param string $destination Site or a theme-prefixed stylesheet.
	 * @param int    $moving Current Site source during a move.
	 * @param string $overriding Parent-only definition selected for a child override.
	 * @return array|WP_Error New post IDs or theme folders.
	 */
	public function install( $packages, $destination, $moving = 0, $overriding = '' ) {
		$blocks = lazyblocks()->blocks();
		if ( ! current_user_can( 'edit_lazyblocks' ) || ! current_user_can( 'publish_lazyblocks' ) || ! $blocks->is_allowed_unfiltered_html() ) {
			return new WP_Error( 'lzb_import_denied', __( 'You do not have permission to install block source files.', 'lazy-blocks' ) );
		}

		$site       = 'site' === $destination;
		$stylesheet = str_starts_with( $destination, 'theme:' ) ? substr( $destination, 6 ) : '';
		$theme      = lazyblocks()->file_blocks()->get_themes()[ $stylesheet ] ?? null;
		if ( ! $site && ( ! $theme || ! $theme['writable'] || ! current_user_can( 'edit_themes' ) ) ) {
			return new WP_Error( 'lzb_theme_read_only', __( 'The selected theme cannot be edited.', 'lazy-blocks' ) );
		}

		// Serialize publishing definitions so another request cannot claim a checked name or theme folder first.
		// Sites of a network can share a theme, so they share the lock.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$lock = fopen( trailingslashit( get_temp_dir() ) . 'lzb-packages-' . hash( 'sha256', ABSPATH ) . '.lock', 'c' );
		if ( ! $lock || ! flock( $lock, LOCK_EX ) ) {
			if ( $lock ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
				fclose( $lock );
			}
			return new WP_Error( 'lzb_package_lock', __( 'Block storage is busy. Try again.', 'lazy-blocks' ) );
		}

		$created  = array();
		$in_place = array();
		$keep     = false;
		try {
			lazyblocks()->file_blocks()->invalidate_discovery();
			$bundles = lazyblocks()->file_blocks()->get_bundles();
			if ( $overriding && ( $site || get_stylesheet() !== $stylesheet || empty( $bundles[ $overriding ]['parent'] ) || $bundles[ $overriding ]['duplicate'] || empty( $blocks->get_block( $overriding )['file_backed'] ) ) ) {
				return new WP_Error( 'lzb_override_unavailable', __( 'This block cannot be customized in the child theme.', 'lazy-blocks' ) );
			}
			$existing = array_column(
				array_filter(
					$blocks->get_blocks( false, true, true ),
					static fn( $item ) => ( ! $moving || (int) ( $item['id'] ?? 0 ) !== $moving ) && ( $overriding !== $item['slug'] || empty( $item['file_backed'] ) )
				),
				'slug'
			);
			$existing = array_merge( $existing, array_diff( array_keys( $bundles ), array( $overriding ) ) );
			foreach ( $packages as $slug => $package ) {
				$check = $this->check_package( $slug, $package, $site );
				if ( is_wp_error( $check ) ) {
					return $check;
				}
				if ( in_array( $slug, $existing, true ) || ( ! $moving && $overriding !== $slug && WP_Block_Type_Registry::get_instance()->is_registered( $slug ) ) || $this->has_site_definition( $slug, $moving, $overriding === $slug ) ) {
					return new WP_Error(
						'lzb_package_name_exists',
						sprintf(
							/* translators: %s: block name. */
							__( 'A block named %s already exists. No blocks were installed.', 'lazy-blocks' ),
							$slug
						)
					);
				}
			}

			foreach ( $packages as $slug => $package ) {
				if ( ! $site ) {
					$in_place[ $slug ] = $this->get_files_in_place( $this->get_theme_folder( $theme, $slug ), $package['files'] );
					if ( is_wp_error( $in_place[ $slug ] ) ) {
						return $in_place[ $slug ];
					}
				}
				$result = $site ? $this->write_site( $package ) : $this->write_theme( $theme, $slug, array_diff_key( $package['files'], $in_place[ $slug ] ) );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
				$created[ $slug ] = $result;
			}

			if ( $moving ) {
				lazyblocks()->file_blocks()->invalidate_discovery();
				$slug       = array_key_first( $packages );
				$discovered = lazyblocks()->file_blocks()->get_bundles()[ $slug ]['folder'] ?? null;
				if ( realpath( $created[ $slug ] ) !== $discovered ) {
					return new WP_Error( 'lzb_move_theme_failed', __( 'The theme copy could not be read. The Site block is still active.', 'lazy-blocks' ) );
				}
				$saved = wp_update_post(
					array(
						'ID'          => $moving,
						'post_status' => 'draft',
					),
					true
				);
				if ( is_wp_error( $saved ) || 'draft' !== get_post_status( $moving ) ) {
					return new WP_Error( 'lzb_move_site_failed', __( 'The Site block could not be switched to the theme.', 'lazy-blocks' ) );
				}
				update_post_meta( $moving, '_lazyblocks_theme_backup', array_key_first( $packages ) );
				if ( ! get_post_meta( $moving, '_lazyblocks_theme_backup', true ) ) {
					wp_update_post(
						array(
							'ID'          => $moving,
							'post_status' => 'publish',
						)
					);
					return new WP_Error( 'lzb_move_backup_failed', __( 'The Site recovery copy could not be marked. The block was not moved.', 'lazy-blocks' ) );
				}
			}

			$keep = true;
			return $created;
		} finally {
			if ( ! $keep ) {
				foreach ( $created as $slug => $result ) {
					if ( $site ) {
						wp_delete_post( $result, true );
					} else {
						$this->discard_folder( $result, array_diff_key( $packages[ $slug ]['files'], $in_place[ $slug ] ) );
					}
				}
			}
			lazyblocks()->file_blocks()->invalidate_discovery();
			$blocks->clear_blocks_cache();
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $lock );
		}
	}

	/**
	 * Check for an inactive or active Site definition with this name.
	 *
	 * @param string $slug Full block name.
	 * @param int    $except Post being moved.
	 * @param bool   $allow_backup Whether a recovery copy may already exist.
	 * @return bool
	 */
	private function has_site_definition( $slug, $except, $allow_backup ) {
		$short = str_starts_with( $slug, 'lazyblock/' ) ? substr( $slug, strlen( 'lazyblock/' ) ) : $slug;
		$posts = get_posts(
			array(
				'post_type'      => 'lazyblocks',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'posts_per_page' => $allow_backup ? -1 : 1,
				'fields'         => 'ids',
				'post__not_in'   => $except ? array( $except ) : array(),
				'meta_key'       => 'lazyblocks_slug',
				'meta_value'     => array( $slug, $short ),
				'meta_compare'   => 'IN',
			)
		);
		foreach ( $posts as $id ) {
			if ( ! $allow_backup || 'draft' !== get_post_status( $id ) || get_post_meta( $id, '_lazyblocks_theme_backup', true ) !== $slug ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Validate the source and its compatibility with the selected storage.
	 *
	 * @param string $slug Full block name.
	 * @param array  $package Parsed package.
	 * @param bool   $site Whether installing in Site.
	 * @return true|WP_Error
	 */
	private function check_package( $slug, $package, $site ) {
		if ( $site ) {
			$meta_slug = $this->site_slug( $slug );
			$block     = lazyblocks()->blocks()->marshal_block_data( array( 'lazyblocks_slug' => $meta_slug ) );
			if ( $slug !== $block['slug'] ) {
				return new WP_Error( 'lzb_site_name_incompatible', __( 'Site cannot store this block’s full name. Choose a theme to keep its namespace.', 'lazy-blocks' ) );
			}
			foreach ( array( 'block.css', 'editor.css', 'view.js' ) as $asset ) {
				if ( ! lazyblocks()->is_pro() && ! empty( $package['files'][ $asset ] ) ) {
					return new WP_Error( 'lzb_site_assets_incompatible', __( 'This package has CSS or JavaScript that requires Pro. Choose a theme to keep the source files.', 'lazy-blocks' ) );
				}
			}
		}

		foreach ( $package['files'] as $name => $source ) {
			if ( ! str_ends_with( $name, '.php' ) ) {
				continue;
			}
			require_once ABSPATH . 'wp-admin/includes/file.php';
			$temporary = wp_tempnam( $name );
			if ( ! $temporary ) {
				return new WP_Error( 'lzb_package_temp', __( 'Could not stage a PHP template for validation.', 'lazy-blocks' ) );
			}
			try {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				if ( strlen( $source ) !== file_put_contents( $temporary, $source ) ) {
					return new WP_Error( 'lzb_package_temp', __( 'Could not stage a PHP template for validation.', 'lazy-blocks' ) );
				}
				$valid = lazyblocks()->file_blocks()->check_php( $temporary, str_replace( '/', '-', $slug ) . '/' . $name );
				if ( is_wp_error( $valid ) ) {
					return $valid;
				}
			} finally {
				wp_delete_file( $temporary );
			}
		}

		return true;
	}

	/**
	 * Convert a full name to Site metadata.
	 *
	 * @param string $slug Full block name.
	 * @return string
	 */
	private function site_slug( $slug ) {
		return str_starts_with( $slug, 'lazyblock/' ) ? substr( $slug, strlen( 'lazyblock/' ) ) : $slug;
	}

	/**
	 * Save a package through the existing Site editor storage.
	 *
	 * @param array $package Parsed package.
	 * @return int|WP_Error
	 */
	private function write_site( $package ) {
		$data = lazyblocks()->file_blocks()->get_editor_data( $package['definition'], $package['files'] );
		$id   = wp_insert_post(
			array(
				'post_type'   => 'lazyblocks',
				'post_status' => 'draft',
				'post_title'  => wp_slash( $data['title'] ),
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$data['slug'] = $this->site_slug( $data['slug'] );
		$meta         = array();
		foreach ( $data as $key => $value ) {
			$meta[ 'lazyblocks_' . $key ] = $value;
		}

		$blocks   = lazyblocks()->blocks();
		$expected = $blocks->sanitize_submitted_block_data( $meta );
		$written  = $blocks->save_meta_boxes( $id, $meta, 'import' );
		$stored   = $blocks->get_meta_boxes( $id );
		foreach ( $blocks->get_block_defaults() as $key => $default ) {
			if ( ! array_key_exists( $key, $expected ) ) {
				continue;
			}
			if ( in_array( $default, array( 'true', 'false' ), true ) ) {
				$default = rest_sanitize_boolean( $default );
			}
			$value = $expected[ $key ];
			if ( ( $written[ $key ] ?? $default ) !== $value || ( $stored[ $key ] !== $value && ( '' !== $value || in_array( $key, LazyBlocks_Blocks::UNFILTERED_BLOCK_META_KEYS, true ) ) ) ) {
				wp_delete_post( $id, true );
				return new WP_Error( 'lzb_site_fields_incompatible', __( 'Site could not store all the block settings. Choose a theme to keep the original files.', 'lazy-blocks' ) );
			}
		}

		$published = wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'publish',
			),
			true
		);
		if ( is_wp_error( $published ) || 'publish' !== get_post_status( $id ) ) {
			wp_delete_post( $id, true );
			return new WP_Error( 'lzb_site_publish_failed', __( 'Could not publish the imported block.', 'lazy-blocks' ) );
		}

		return $id;
	}

	/**
	 * Folder of a block in a theme.
	 *
	 * @param array  $theme Destination theme.
	 * @param string $slug Full block name.
	 * @return string
	 */
	private function get_theme_folder( $theme, $slug ) {
		return $theme['directory'] . '/' . str_replace( '/', '-', $slug );
	}

	/**
	 * Report a block folder that cannot be read or written.
	 *
	 * @return WP_Error
	 */
	private function get_folder_error() {
		return new WP_Error( 'lzb_package_folder', __( 'Could not write the block folder. Check the theme’s permissions and existing folders.', 'lazy-blocks' ) );
	}

	/**
	 * Find the files of a package that its folder already has, as a Theme Template block does.
	 *
	 * @param string $folder Destination folder.
	 * @param array  $files File contents keyed by name.
	 * @return array|WP_Error Contents already in place, or an error that names the other files.
	 */
	private function get_files_in_place( $folder, $files ) {
		$in_place = array();
		$others   = array();
		if ( is_link( $folder ) || ! is_dir( $folder ) ) {
			return $in_place;
		}

		$names = is_readable( $folder ) ? scandir( $folder ) : false;
		if ( ! $names ) {
			return $this->get_folder_error();
		}
		foreach ( array_diff( $names, array( '.', '..', '.DS_Store' ) ) as $name ) {
			$path = $folder . '/' . $name;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( isset( $files[ $name ] ) && ! is_link( $path ) && is_file( $path ) && file_get_contents( $path ) === $files[ $name ] ) {
				$in_place[ $name ] = $files[ $name ];
			} elseif ( isset( $files[ $name ] ) || ! in_array( $name, array( 'block.css', 'editor.css', 'view.js' ), true ) || is_link( $path ) || ! is_file( $path ) || filesize( $path ) ) {
				// A package leaves out an empty style or script, so such a file is not a foreign one.
				$others[] = $name;
			}
		}

		return $others ? new WP_Error(
			'lzb_package_folder',
			sprintf(
				/* translators: 1: folder name, 2: comma-separated file names. */
				__( 'The folder blocks/%1$s in the theme already has other files: %2$s. Move them out of the folder, then try again.', 'lazy-blocks' ),
				basename( $folder ),
				implode( ', ', $others )
			)
		) : $in_place;
	}

	/**
	 * Write the missing files of a block folder and publish its manifest last.
	 *
	 * @param array  $theme Destination theme.
	 * @param string $slug Full block name.
	 * @param array  $files Contents of the files to write.
	 * @return string|WP_Error
	 */
	private function write_theme( $theme, $slug, $files ) {
		$directory = $theme['directory'];
		$folder    = $this->get_theme_folder( $theme, $slug );
		$manifest  = $files[ LazyBlocks_File_Blocks::MANIFEST ];
		unset( $files[ LazyBlocks_File_Blocks::MANIFEST ] );
		$error = $this->get_folder_error();

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
		if ( is_link( $directory ) || ! wp_mkdir_p( $directory ) || is_link( $folder ) || ( ! is_dir( $folder ) && ! mkdir( $folder, 0755 ) ) || ! is_writable( $folder ) ) {
			return $error;
		}

		foreach ( $files as $name => $source ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			if ( strlen( $source ) !== file_put_contents( $folder . '/' . $name, $source ) ) {
				$this->discard_folder( $folder, $files );
				return $error;
			}
		}

		$temporary = tempnam( $folder, '.lzb-' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.rename_rename,WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		if ( ! $temporary || strlen( $manifest ) !== file_put_contents( $temporary, $manifest ) || ! chmod( $temporary, 0644 ) || ! rename( $temporary, $folder . '/' . LazyBlocks_File_Blocks::MANIFEST ) ) {
			if ( $temporary ) {
				wp_delete_file( $temporary );
			}
			$this->discard_folder( $folder, $files );
			return $error;
		}

		return $folder;
	}

	/**
	 * Roll back files created by the current operation.
	 *
	 * @param string $folder Created folder.
	 * @param array  $files Written files.
	 */
	private function discard_folder( $folder, $files ) {
		foreach ( array_unique( array_merge( array( LazyBlocks_File_Blocks::MANIFEST ), array_keys( $files ) ) ) as $name ) {
			$path = $folder . '/' . $name;
			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
		if ( ! array_diff( scandir( $folder ), array( '.', '..' ) ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
			rmdir( $folder );
		}
	}
}
