<?php
/**
 * Lazy Blocks render.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Output of a block on the frontend and in previews.
 */
class LazyBlocks_Block_Render {
	/**
	 * Stored settings of blocks.
	 *
	 * @var LazyBlocks_Block_Storage
	 */
	private $storage;

	/**
	 * List of blocks.
	 *
	 * @var LazyBlocks_Block_Registry
	 */
	private $registry;

	/**
	 * Object that `$this` means in the PHP code of a block and in theme templates.
	 *
	 * @var LazyBlocks_Blocks
	 */
	private $blocks;

	/**
	 * Constructor.
	 *
	 * @param LazyBlocks_Block_Storage  $storage  Stored settings of blocks.
	 * @param LazyBlocks_Block_Registry $registry List of blocks.
	 * @param LazyBlocks_Blocks         $blocks   Object that block code gets as `$this`.
	 */
	public function __construct( $storage, $registry, $blocks ) {
		$this->storage  = $storage;
		$this->registry = $registry;
		$this->blocks   = $blocks;
	}

	/**
	 * Return what a callback prints. When it throws, its unfinished output is discarded.
	 *
	 * @param callable $callback Prints the output.
	 *
	 * @return string
	 * @throws Throwable Error thrown by the callback.
	 */
	public function capture_output( $callback ) {
		$buffer_level = ob_get_level();
		ob_start();

		try {
			$callback();
			return ob_get_clean();
		} catch ( Throwable $error ) {
			while ( ob_get_level() > $buffer_level && ob_end_clean() ) {
				continue;
			}
			throw $error;
		}
	}

	/**
	 * Output of a block whose code or template has thrown an error.
	 *
	 * @param Throwable     $error Thrown error.
	 * @param array         $block Block data.
	 * @param callable|null $error_handler Handles the error for previews.
	 * @param bool          $is_block_code Whether the code of the block failed, not a template file, callback or filter.
	 *
	 * @return mixed Handler result, the message for users who can edit blocks, or null.
	 */
	private function get_render_error_output( $error, $block, $error_handler, $is_block_code = false ) {
		if ( null !== $error_handler ) {
			return $error_handler( $error, ! $is_block_code || 'php' === ( $block['code']['output_method'] ?? '' ) );
		}

		// Visitors only miss the block when a file fails, so the log is where a live site shows it.
		if ( WP_DEBUG || ! $is_block_code || ! empty( $block['file_backed'] ) ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( sprintf( 'Lazy Blocks: Could not render %s: %s in %s:%d', $block['slug'], $error->getMessage(), $error->getFile(), $error->getLine() ) );
		}

		return current_user_can( 'edit_lazyblocks' ) ? esc_html( $error->getMessage() ) : null;
	}

	/**
	 * Check if block content exists.
	 * We have to check for '0' string because it is a valid output.
	 *
	 * @param string $output - output string.
	 *
	 * @return bool
	 */
	public function is_block_content_exists( $output ) {
		return null !== $output && '' !== $output && false !== $output;
	}

	/**
	 * Render block custom frontend HTML.
	 *
	 * @param array         $attributes - The block attributes.
	 * @param array         $context - Data containing the block's context.
	 * @param string        $content - The block content.
	 * @param string        $render_location - block context [frontend, editor].
	 * @param array         $block - Data containing the block's specifications (mostly used for live block preview in the block builder).
	 * @param callable|null $handlebars_error_handler - Handles template exceptions for previews.
	 * @param bool          $is_builder_preview - Resolve the wrapper in the builder's standalone preview.
	 *
	 * @return string|null|WP_Error Rendered block content or an error.
	 */
	public function render_callback( $attributes, $context = null, $content = null, $render_location = 'frontend', $block = null, $handlebars_error_handler = null, $is_builder_preview = false ) {
		if ( ! $block && ( ! isset( $attributes['lazyblock'] ) || ! isset( $attributes['lazyblock']['slug'] ) ) ) {
			return null;
		}
		if ( ! $block ) {
			$block = $this->registry->get_block( $attributes['lazyblock']['slug'] );
		}

		$render_location = 'editor' === $render_location ? 'editor' : 'frontend';
		$running_filters = count( $GLOBALS['wp_current_filter'] ?? array() );
		$buffer_level    = ob_get_level();
		$is_block_code   = false;
		ob_start();

		// Callbacks, filters and template files of the site can throw, not only the code of the block.
		try {
			$output = $this->render_block_output( $attributes, $context, $content, $render_location, $block, $handlebars_error_handler, $is_builder_preview, $is_block_code );
			if ( ob_get_level() > $buffer_level ) {
				ob_end_flush();
			}
			return $output;
		} catch ( Throwable $error ) {
			while ( ob_get_level() > $buffer_level && ob_end_clean() ) {
				continue;
			}
			// WordPress removes a filter from this list only when it returns.
			array_splice( $GLOBALS['wp_current_filter'], $running_filters );
			return $this->get_render_error_output( $error, $block, $handlebars_error_handler, $is_block_code );
		}
	}

	/**
	 * Render the output of a block. Takes the arguments of `render_callback()`.
	 *
	 * @param array         $attributes - The block attributes.
	 * @param array         $context - Data containing the block's context.
	 * @param string        $content - The block content.
	 * @param string        $render_location - block context [frontend, editor].
	 * @param array         $block - Data containing the block's specifications.
	 * @param callable|null $handlebars_error_handler - Handles template exceptions for previews.
	 * @param bool          $is_builder_preview - Resolve the wrapper in the builder's standalone preview.
	 * @param bool          $is_block_code - Set to true while the code of the block runs.
	 *
	 * @return string|null|WP_Error Rendered block content or an error.
	 */
	private function render_block_output( $attributes, $context, $content, $render_location, $block, $handlebars_error_handler, $is_builder_preview, &$is_block_code ) {
		$result = null;

		if ( isset( $block['controls'] ) && ! empty( $block['controls'] ) ) {
			$all_controls = lazyblocks()->controls()->get_controls();

			foreach ( $block['controls'] as $control ) {
				// The saved value of an unregistered control type goes to the template as it is.
				if ( ! isset( $all_controls[ $control['type'] ] ) ) {
					continue;
				}

				if ( ! isset( $control['child_of'] ) || ! $control['child_of'] ) {
					$control_val = $attributes[ $control['name'] ] ?? null;

					if ( 'true' === ( $control['save_in_meta'] ?? '' ) ) {
						$meta_key     = ! empty( $control['save_in_meta_name'] ) ? $control['save_in_meta_name'] : $control['name'];
						$current_post = get_post();

						$use_saved_meta = $current_post && 'frontend' === $render_location && ! $is_builder_preview &&
							null === $handlebars_error_handler && metadata_exists( 'post', $current_post->ID, $meta_key );
						// A list of posts or a template can print the block outside the content that the password hides.
						if ( $current_post && post_password_required( $current_post ) && ! current_user_can( 'edit_post', $current_post->ID ) ) {
							$control_val ??= get_metadata_default( 'post', $current_post->ID, $meta_key, true );
						} elseif ( $current_post && ( null === $control_val || $use_saved_meta ) ) {
							$control_val = get_post_meta( $current_post->ID, $meta_key, true );
							if ( $use_saved_meta && is_scalar( $control_val ) ) {
								$type = $all_controls[ $control['type'] ]['type'] ?? null;
								if ( 'number' === $type && is_numeric( $control_val ) ) {
									$control_val = (float) $control_val;
								} elseif ( 'boolean' === $type ) {
									$control_val = rest_sanitize_boolean( $control_val );
								}
							}
						}
					}

					// apply filters for control values.
					$control_val = lazyblocks()->controls()->filter_control_value( $control_val, $control, $block, $render_location );

					if ( null !== $control_val ) {
						$attributes[ $control['name'] ] = $control_val;
					} elseif ( 'object' === ( $control[ $control['type'] . '_output_format' ] ?? '' ) && isset( $attributes[ $control['name'] ] ) ) {
						// An empty string keeps Handlebars from looking up fields in the parent context.
						$attributes[ $control['name'] ] = '';
					}
				}
			}
		}

		// phpcs:disable

		// apply filter for block attributes.
		$attributes = apply_filters( 'lzb/block_render/attributes', $attributes, $content, $block, $render_location, $context );
		$attributes = apply_filters( $block['slug'] . '/' . $render_location . '_attributes', $attributes, $content, $block, $context );
		$attributes = apply_filters( $block['slug'] . '/attributes', $attributes, $content, $block, $render_location, $context );

		// apply filter for custom output callback.
		$result = apply_filters( 'lzb/block_render/callback', $result, $attributes, $render_location, $context );
		$result = apply_filters( $block['slug'] . '/' . $render_location . '_callback', $result, $attributes );
		$result = apply_filters( $block['slug'] . '/callback', $result, $attributes, $render_location, $context );

		// phpcs:enable

		// Custom render name.
		$custom_render_name = $render_location . '_html';
		if ( isset( $block['code']['output_method'] ) && isset( $block['code']['single_output'] ) && $block['code']['single_output'] ) {
			$custom_render_name = 'frontend_html';
		}

		// Custom output.
		if ( ! $this->is_block_content_exists( $result ) && isset( $block['code'] ) ) {
			$code = $block['code'];

			// Theme template file.
			if ( ! empty( $block['file_backed'] ) && 'php' === $code['output_method'] ) {
				$bundle = lazyblocks()->file_blocks()->get_bundles()[ $block['slug'] ];
				$source = lazyblocks()->file_blocks()->get_source_path( $bundle, 'code_' . $render_location . '_html' );
				if ( 'frontend' === $render_location || ! $source || ! empty( $code['single_output'] ) ) {
					$source = lazyblocks()->file_blocks()->get_source_path( $bundle, 'code_frontend_html' );
				}

				if ( $source ) {
					$args   = array(
						'attributes'      => $attributes,
						'block'           => $block,
						'render_location' => $render_location,
						'context'         => $context,
					);
					$result = $this->capture_output(
						Closure::bind(
							// phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- The included PHP template can read these variables.
							function () use ( $source, $args, $attributes, $block, $render_location, $context, $content ) {
								include $source;
							},
							$this->blocks,
							LazyBlocks_Blocks::class
						)
					);
				}
			} elseif ( isset( $code['output_method'] ) && 'template' === $code['output_method'] ) {
				$template_slug        = str_replace( '/', '-', $block ? $block['slug'] : $attributes['lazyblock']['slug'] );
				$template_path_editor = '/blocks/' . $template_slug . '/editor.php';
				$template_path        = '/blocks/' . $template_slug . '/block.php';
				$template_fallback    = '';
				$template_args        = array(
					'attributes'      => $attributes,
					'block'           => $block,
					'render_location' => $render_location,
					'context'         => $context,
				);

				// Editor template.
				if ( 'editor' === $render_location && $this->template_exists( $template_path_editor, $template_args ) ) {
					$template_path = $template_path_editor;

					// Template not found.
				} elseif ( ! $this->template_exists( $template_path, $template_args ) ) {
					$template_args['template_path'] = $template_path;
					$template_path                  = lazyblocks()->plugin_path() . 'templates/template-not-found.php';
					$template_fallback              = current_user_can( 'edit_lazyblocks' ) ? $template_path : '';
				}

				$result = $this->capture_output(
					function () use ( $template_path, $template_args, $template_fallback ) {
						$this->blocks->include_template( $template_path, $template_args, $template_fallback );
					}
				);

				// Callback function.
			} elseif ( isset( $code[ $render_location . '_callback' ] ) && ! empty( $code[ $render_location . '_callback' ] ) && is_callable( $code[ $render_location . '_callback' ] ) ) {
				ob_start();
				call_user_func( $code[ $render_location . '_callback' ], $attributes );
				$result = ob_get_clean();

				// Custom code.
				// Previously we checked for empty, but we should output even an empty string
				// to prevent error message in the editor block preview.
			} elseif ( isset( $code[ $custom_render_name ] ) ) {
				$is_block_code = true;

				// PHP output.
				if ( isset( $code['output_method'] ) && 'php' === $code['output_method'] ) {
					// Only check capabilities when in block builder preview context (creating/editing unsaved blocks).
					// Saved blocks should render for all users regardless of who is viewing.
					global $lzb_block_builder_preview;
					if ( ! empty( $lzb_block_builder_preview ) && ! $this->storage->is_allowed_unfiltered_html() ) {
						return new WP_Error( 'lazy_block_cannot_execute_php', __( 'Not allowed to execute PHP code.', 'lazy-blocks' ) );
					}
					$args   = array(
						'attributes'      => $attributes,
						'block'           => $block,
						'render_location' => $render_location,
						'context'         => $context,
					);
					$result = $this->blocks->php_eval( $code[ $custom_render_name ], $attributes, $context, $args );

					// Handlebars.
				} else {
					$data     = $attributes;
					$controls = empty( $block['controls'] ) ? array() : $block['controls'];
					$outer    = array();

					if ( is_array( $context ) && ! empty( $context ) ) {
						// A field wins over context of its name. A repeater gives its fields to the rows only.
						$fields = array_filter( $controls, static fn( $control ) => empty( $control['child_of'] ) );
						$outer  = array_diff_key( $context, array_column( $fields, 'name', 'name' ) );
						$data   = array_merge( $attributes, $outer );
					}

					$data   = new LazyBlocks_Handlebars_Context( $data, $controls, $outer );
					$result = lazyblocks()->handlebars()->object->render( $code[ $custom_render_name ], $data );
				}

				$is_block_code = false;
			}
		}

		// If block render is empty, we should not render anything.
		if ( 'frontend' === $render_location && ! $this->is_block_content_exists( $result ) ) {
			return null;
		}

		// Rendered inner blocks are swapped in after the useBlockProps parsing, so the parser only
		// walks the template output. Inner content with its own marker keeps the old order.
		$inner_blocks_html = array();

		// Replace the <InnerBlocks /> with the block content.
		if ( 'frontend' === $render_location ) {
			// Add inner-blocks wrapper with class lazyblock-inner-blocks.
			$allow_inner_blocks_wrapper = apply_filters( 'lzb/block_render/allow_inner_blocks_wrapper', true, $attributes, $context );
			// phpcs:ignore
			$allow_inner_blocks_wrapper = apply_filters( $block['slug'] . '/allow_inner_blocks_wrapper', $allow_inner_blocks_wrapper, $attributes, $context );

			if ( $allow_inner_blocks_wrapper ) {
				$content = '<div class="' . $this->get_inner_blocks_class( $result ) . '">' . $content . '</div>';
			}

			// $content is null when the render is called without inner blocks content
			// and the wrapper above is disabled by a filter (null is deprecated since PHP 8.1).
			$content = (string) $content;

			$inner_blocks_output = $content;
			if ( false === stripos( $content, 'useblockprops' ) ) {
				$inner_blocks_output                       = 'lzb-inner-blocks-' . bin2hex( random_bytes( 6 ) );
				$inner_blocks_html[ $inner_blocks_output ] = $content;
			}

			$result = $this->replace_inner_blocks_tag( $result, $inner_blocks_output );
		}

		// DEPRECATED filter to remove wrapper from block frontend code.
		// We keep it to support legacy user code https://wordpress.org/support/topic/forcing-blocks-to-auto-have-wrappers-useblockprops/.
		$allow_wrapper = true;

		if ( 'frontend' === $render_location ) {
			$allow_wrapper = apply_filters_deprecated(
				'lzb/block_render/allow_wrapper',
				array( $allow_wrapper, $attributes, $render_location ),
				'4.0.0',
				'',
				'Use `useBlockProps` attribute in your blocks to control the block wrapper - https://www.lazyblocks.com/docs/use-block-props-b6n6p'
			);

			// phpcs:ignore
			$allow_wrapper = apply_filters_deprecated(
				$block['slug'] . '/' . $render_location . '_allow_wrapper',
				array( $allow_wrapper, $attributes ),
				'4.0.0',
				'',
				'Use `useBlockProps` attribute in your blocks to control the block wrapper - https://www.lazyblocks.com/docs/use-block-props-b6n6p'
			);

			// phpcs:ignore
			$allow_wrapper = apply_filters_deprecated(
				$block['slug'] . '/allow_wrapper',
				array( $allow_wrapper, $attributes, $render_location ),
				'4.0.0',
				'',
				'Use `useBlockProps` attribute in your blocks to control the block wrapper - https://www.lazyblocks.com/docs/use-block-props-b6n6p'
			);
		}

		// If user didn't add useBlockProps, add our wrapper with useBlockProps attribute to parse it later.
		$is_own_wrapper = $allow_wrapper && ! $this->has_block_props_marker( $result );
		if ( $is_own_wrapper ) {
			$result = '<div useBlockProps>' . $result . '</div>';
		}

		if ( 'frontend' === $render_location || $is_builder_preview ) {
			$result = $this->apply_block_props_marker( $result, $attributes, $is_own_wrapper );
		}

		if ( ! empty( $inner_blocks_html ) ) {
			$result = strtr( $result, $inner_blocks_html );
		}

		// add filter for block output.
		$result = apply_filters( 'lzb/block_render/output', $result, $attributes, $render_location, $block, $context, $content );
		// phpcs:ignore
		$result = apply_filters( $block['slug'] . '/' . $render_location . '_output', $result, $attributes, $block, $context, $content );
		// phpcs:ignore
		$result = apply_filters( $block['slug'] . '/output', $result, $attributes, $render_location, $block, $context, $content );

		return $result;
	}

	/**
	 * Put the nested blocks in place of the first <InnerBlocks /> tag and remove the other ones.
	 *
	 * @param string $html - block output.
	 * @param string $content - nested blocks.
	 *
	 * @return string
	 */
	private function replace_inner_blocks_tag( $html, $content ) {
		if ( false === stripos( (string) $html, '<innerblocks' ) ) {
			return $html;
		}

		// Mark the real tags, so the same text in a comment or an attribute does not take the content.
		$marker    = 'lzb' . bin2hex( random_bytes( 6 ) );
		$processor = new WP_HTML_Tag_Processor( $html );
		while ( $processor->next_tag( 'INNERBLOCKS' ) ) {
			$processor->set_attribute( $marker, true );
		}
		$marked = $processor->get_updated_html();

		// The callback inserts $content verbatim, a preg_replace replacement would expand "$1" and "\1" in it.
		$result = preg_replace_callback(
			'/<!--[\S\s]*?-->(*SKIP)(*FAIL)|<InnerBlocks' . ( $marked === $html ? '' : '\s+' . $marker ) . '([\S\s]*?)\/>/i',
			function () use ( &$content ) {
				$output  = $content;
				$content = '';

				return $output;
			},
			$marked
		);

		return str_replace( ' ' . $marker, '', $result );
	}

	/**
	 * Get the wrapper class for the inner blocks from the `class` or `className`
	 * attribute of the <InnerBlocks /> tag in the block output.
	 *
	 * @param string $html - block output.
	 *
	 * @return string Escaped class.
	 */
	public function get_inner_blocks_class( $html ) {
		if ( false === stripos( (string) $html, '<innerblocks' ) ) {
			return 'lazyblock-inner-blocks';
		}

		$processor = new WP_HTML_Tag_Processor( (string) $html );

		// Uppercase: before WP 6.7 the processor matched the tag name only against an uppercase query.
		if ( $processor->next_tag( 'INNERBLOCKS' ) ) {
			foreach ( $processor->get_attribute_names_with_prefix( '' ) as $name ) {
				if ( 'class' !== $name && 'classname' !== $name ) {
					continue;
				}

				$class = $processor->get_attribute( $name );

				if ( is_string( $class ) && '' !== $class ) {
					// A call expression like `{ fn('x') }` gives `x`, as 4.4.2 did.
					if ( preg_match( '/^\W+\s*\w+\(["\']([^\'"]+)["\']/', $class, $matches ) ) {
						$class = $matches[1];
					}

					return esc_attr( $class );
				}
			}
		}

		return 'lazyblock-inner-blocks';
	}

	/**
	 * Check if the block output has a tag with the `useBlockProps` attribute.
	 *
	 * @param string $html - block output.
	 *
	 * @return bool
	 */
	public function has_block_props_marker( $html ) {
		if ( false === stripos( (string) $html, 'useblockprops' ) ) {
			return false;
		}

		$processor = new WP_HTML_Tag_Processor( (string) $html );

		while ( $processor->next_tag() ) {
			if ( null !== $processor->get_attribute( 'useblockprops' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Replace every tag with the `useBlockProps` attribute by the same tag with
	 * the block wrapper attributes merged into its own attributes.
	 *
	 * @param string $html - block output.
	 * @param array  $attributes - block attributes.
	 * @param bool   $first_only - stop after the first marked tag, for the wrapper this class adds around a template without markers.
	 *
	 * @return string
	 */
	public function apply_block_props_marker( $html, $attributes, $first_only = false ) {
		if ( false === stripos( (string) $html, 'useblockprops' ) ) {
			return $html;
		}

		$processor = new WP_HTML_Tag_Processor( (string) $html );
		$token     = 'lzb' . bin2hex( random_bytes( 6 ) );
		$wrappers  = array();

		while ( $processor->next_tag() ) {
			if ( null === $processor->get_attribute( 'useblockprops' ) ) {
				continue;
			}

			// Order is class, id, then the rest as in the source, the order 4.x printed them in.
			$array_atts = array(
				'class' => '',
			);
			$names      = $processor->get_attribute_names_with_prefix( '' );

			if ( in_array( 'id', $names, true ) ) {
				$array_atts['id'] = '';
			}

			foreach ( $names as $name ) {
				if ( 'useblockprops' === $name ) {
					continue;
				}

				$value = $processor->get_attribute( $name );

				// A boolean attribute (no value) is printed as name="".
				$value = true === $value ? '' : $value;

				// WordPress does not escape an entity again, so one that the template printed as text would be read
				// as its character. Values of authors have `&`, `<` and `>` as entities, and those keep their look.
				// WordPress before 6.6 does not read the numbers 128 to 159, such as the dash `&#150;`.
				$array_atts[ $name ] = 'style' === $name ? $value : preg_replace( '/&(?=#?\w+;)(?!(?:amp|lt|gt|#0*1(?:2[89]|[34]\d|5\d)|#x0*[89][0-9a-f]);)/i', '&#038;', $value );
			}

			// Add block unique class.
			if ( isset( $attributes['blockUniqueClass'] ) && $attributes['blockUniqueClass'] ) {
				$array_atts['class'] .= ( $array_atts['class'] ? ' ' : '' ) . $attributes['blockUniqueClass'];
			}

			if ( isset( $attributes['align'] ) && $attributes['align'] ) {
				$array_atts['class'] .= ' align' . $attributes['align'];
			}

			// The anchor rendering was removed in v3.4.0 because of Gutenberg added support for automatic anchor render.
			// Then they are removed this option and we reverted this anchor render back
			//
			// @link https://github.com/WordPress/gutenberg/pull/51288.
			// Check if WordPress will add the id via apply_block_supports() to avoid duplication.
			// get_block_wrapper_attributes() merges extra_attributes with block supports, concatenating duplicate ids.
			$wp_block_supports_attrs = array();
			if ( class_exists( 'WP_Block_Supports' ) && ! empty( WP_Block_Supports::$block_to_render ) ) {
				$wp_block_supports_attrs = WP_Block_Supports::get_instance()->apply_block_supports();
			}

			// Only set anchor if:
			// 1. id is not already set from useBlockProps attributes.
			// 2. anchor attribute exists and has a value.
			// 3. WordPress block supports won't add it (would cause duplication).
			if ( isset( $attributes['anchor'] ) && $attributes['anchor'] && ! isset( $array_atts['id'] ) && empty( $wp_block_supports_attrs['id'] ) ) {
				$array_atts['id'] = esc_attr( $attributes['anchor'] );
			}

			// The tag processor can edit attributes but not rewrite a whole tag, so strip
			// the tag down to a sentinel attribute and swap the whole tag below.
			foreach ( $names as $name ) {
				$processor->remove_attribute( $name );
			}
			$processor->set_attribute( 'data-lzb-block-props', $token . '-' . count( $wrappers ) );

			$wrappers[] = $array_atts;

			if ( $first_only ) {
				break;
			}
		}

		if ( empty( $wrappers ) ) {
			return $html;
		}

		return preg_replace_callback(
			// Before WP 6.3 remove_attribute() leaves duplicate attributes, so skip quoted values to find the tag end.
			'/<([^\s\/>]+)\s+data-lzb-block-props="' . preg_quote( $token, '/' ) . '-(\d+)"(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/',
			function ( $matches ) use ( $wrappers ) {
				$outside_block_render = null === WP_Block_Supports::$block_to_render;

				if ( $outside_block_render ) {
					// WordPress through 7.0 reads the block name even outside a block render.
					WP_Block_Supports::$block_to_render = array( 'blockName' => '' );
				}

				try {
					return '<' . $matches[1] . ' ' . get_block_wrapper_attributes( $wrappers[ (int) $matches[2] ] ) . '>';
				} finally {
					if ( $outside_block_render ) {
						WP_Block_Supports::$block_to_render = null;
					}
				}
			},
			$processor->get_updated_html()
		);
	}

	/**
	 * Check if template exists.
	 *
	 * @param string $template_name file name.
	 * @param array  $args args for template.
	 */
	public function template_exists( $template_name, $args = array() ) {
		if ( ! empty( $args ) && is_array( $args ) ) {
			// phpcs:ignore
			extract( $args );
		}

		// template in theme folder.
		$template = locate_template( array( $template_name ) );

		// Allow 3rd party plugin filter template file from their plugin.
		$template = apply_filters( 'lzb/block_render/template_exists', $template, $template_name, $args['attributes'], $args['block'], $args['render_location'], $args['context'] );
		// phpcs:ignore
		$template = apply_filters( $args['block']['slug'] . '/' . $args['render_location'] . '_template_exists', $template, $template_name, $args['attributes'], $args['block'], $args['context'] );
		// phpcs:ignore
		$template = apply_filters( $args['block']['slug'] . '/template_exists', $template, $template_name, $args['attributes'], $args['block'], $args['render_location'], $args['context'] );

		$template = LazyBlocks_Deprecations::with_logged_deprecation(
			'hook',
			'lzb/template_exists',
			static function () use ( $template, $template_name, $args ) {
				return apply_filters_deprecated(
					'lzb/template_exists',
					array( $template, $template_name, $args ),
					'5.0.0',
					'lzb/block_render/template_exists'
				);
			}
		);

		return file_exists( $template );
	}

	/**
	 * Resolve the PHP source used by a Theme Template.
	 *
	 * @param string $template_name Template path relative to the theme.
	 * @param array  $args Render arguments.
	 * @return string Template path.
	 */
	public function resolve_template_path( $template_name, $args ) {
		// template in theme folder.
		$template = locate_template( array( $template_name ) );

		// Allow 3rd party plugin filter template file from their plugin.
		$template = apply_filters( 'lzb/block_render/include_template', $template, $args['attributes'], $args['block'], $args['render_location'], $args['context'] );
		// phpcs:ignore
		$template = apply_filters( $args['block']['slug'] . '/' . $args['render_location'] . '_include_template', $template, $args['attributes'], $args['block'], $args['context'] );
		// phpcs:ignore
		$template = apply_filters( $args['block']['slug'] . '/include_template', $template, $args['attributes'], $args['block'], $args['render_location'], $args['context'] );

		$template = LazyBlocks_Deprecations::with_logged_deprecation(
			'hook',
			'lzb/include_template',
			static function () use ( $template, $template_name, $args ) {
				return apply_filters_deprecated(
					'lzb/include_template',
					array( $template, $template_name, $args ),
					'5.0.0',
					'lzb/block_render/include_template'
				);
			}
		);

		return $template;
	}
}
