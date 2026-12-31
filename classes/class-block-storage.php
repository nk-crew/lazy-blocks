<?php
/**
 * Lazy Blocks storage.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stored settings of blocks: defaults, reading, the right to block code, sanitizing and saving.
 */
class LazyBlocks_Block_Storage {
	/**
	 * Block code meta keys that save_meta_boxes() writes only for users allowed to post unfiltered HTML.
	 *
	 * @var array
	 */
	const UNFILTERED_BLOCK_META_KEYS = array(
		'lazyblocks_code_editor_html',
		'lazyblocks_code_frontend_html',
		'lazyblocks_script_view',
	);

	/**
	 * Block meta that turns PHP output on, with the value that does it. The 2.1.0 upgrade reads the second one.
	 *
	 * @var array
	 */
	const PHP_OUTPUT_META_VALUES = array(
		'lazyblocks_code_output_method' => 'php',
		'lazyblocks_code_use_php'       => 'true',
	);

	/**
	 * Default block data.
	 *
	 * @var array
	 */
	private $block_defaults;

	/**
	 * Whether save_meta_boxes() is writing settings that are sanitized already.
	 *
	 * @var bool
	 */
	private $is_saving = false;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->block_defaults = LazyBlocks_Definition_Schema::defaults();
	}

	/**
	 * Return default block data.
	 *
	 * @return array
	 */
	public function get_block_defaults() {
		return apply_filters( 'lzb/block_defaults', $this->block_defaults );
	}

	/**
	 * Get metabox value by name.
	 *
	 * @param string $name - meta name.
	 * @param mixed  $result - result of stored attribute.
	 *
	 * @return mixed
	 */
	public function get_meta_value( $name, $result ) {
		$defaults = $this->get_block_defaults();
		$default  = null;

		if ( isset( $defaults[ $name ] ) ) {
			$default = $defaults[ $name ];
		}

		if ( '' === $result && null !== $default ) {
			$result = $default;
		}

		if ( in_array( $name, self::UNFILTERED_BLOCK_META_KEYS, true ) || in_array( $name, array( 'lazyblocks_style_block', 'lazyblocks_style_editor' ), true ) ) {
			return $result;
		}

		if ( 'true' === $result ) {
			$result = true;
		} elseif ( 'false' === $result ) {
			$result = false;
		}

		return $result;
	}

	/**
	 * Get metabox value by name and post id.
	 *
	 * @param string      $name - meta name.
	 * @param int|boolean $id - post id.
	 * @return mixed
	 */
	public function get_meta_value_by_id( $name, $id = false ) {
		if ( ! $id ) {
			global $post;
			$id = $post->ID;
		}

		$result = get_post_meta( $id, $name, true );

		return $this->get_meta_value( $name, $result );
	}

	/**
	 * Get metabox value by name and block data.
	 *
	 * @param string $name - meta name.
	 * @param array  $block_data - supplied block data.
	 *
	 * @return mixed
	 */
	public function get_meta_value_by_block( $name, $block_data ) {
		$result = $block_data[ $name ] ?? null;

		return $this->get_meta_value( $name, $result );
	}

	/**
	 * Sanitize block slug name.
	 * Keep only alpha and numbers.
	 * Make it lowercase.
	 *
	 * Support also slugs with namespaces like:
	 * lazyblock/my-block
	 *
	 * @param string $slug - slug name.
	 *
	 * @return string
	 */
	public function sanitize_slug( $slug ) {
		// Split by namespace separator.
		$parts = explode( '/', $slug );

		// Sanitize each part.
		$sanitized_parts = array_map(
			function ( $part ) {
				return strtolower( preg_replace( '/[^a-zA-Z0-9\-]+/', '', $part ) );
			},
			$parts
		);

		// If we have 2 parts, join them with '/'.
		if ( count( $parts ) === 2 ) {
			return implode( '/', $sanitized_parts );
		}

		// Otherwise return just the sanitized string.
		return $sanitized_parts[0];
	}

	/**
	 * Returns true if the current user is allowed to save unfiltered HTML.
	 *
	 * @return bool
	 */
	public function is_allowed_unfiltered_html() {
		$allow_unfiltered_html = current_user_can( 'unfiltered_html' );

		return apply_filters( 'lzb/allow_unfiltered_html', $allow_unfiltered_html );
	}

	/**
	 * Block meta keys that only users allowed to post unfiltered HTML may write.
	 *
	 * @return array
	 */
	public function get_unfiltered_block_meta_keys() {
		return apply_filters( 'lzb/unfiltered_block_meta_keys', self::UNFILTERED_BLOCK_META_KEYS );
	}

	/**
	 * Whether a new value switches a block to or from PHP output, which takes the right to block code.
	 *
	 * @param string $meta   Meta key.
	 * @param mixed  $stored Stored value.
	 * @param mixed  $value  New value.
	 * @return bool
	 */
	public function is_php_output_switch( $meta, $stored, $value ) {
		$php = self::PHP_OUTPUT_META_VALUES[ $meta ] ?? null;

		return null !== $php && ( $php === $stored ) !== ( $php === $value );
	}

	/**
	 * Prevent unsafe block code fields from being written outside save_meta_boxes().
	 *
	 * WordPress XML-RPC and custom fields can write post meta directly, bypassing
	 * the block builder REST endpoint where these fields are normally checked.
	 *
	 * @param null|bool $check      Whether to short-circuit the metadata update.
	 * @param int       $object_id  Post ID.
	 * @param string    $meta_key   Meta key.
	 * @param mixed     $meta_value Metadata value to store.
	 * @param mixed     $_meta_arg  Unique flag for add_post_metadata or previous value for update_post_metadata.
	 *
	 * @return null|bool
	 */
	public function guard_unfiltered_block_meta( $check, $object_id, $meta_key, $meta_value, $_meta_arg ) {
		unset( $_meta_arg );

		$is_code = in_array( $meta_key, $this->get_unfiltered_block_meta_keys(), true );
		if ( ! $is_code && ! isset( self::PHP_OUTPUT_META_VALUES[ $meta_key ] ) ) {
			return $check;
		}

		$revision_of = wp_is_post_revision( $object_id );
		if ( 'lazyblocks' !== get_post_type( $revision_of ? $revision_of : $object_id ) ) {
			return $check;
		}

		if ( ! $is_code && ! $this->is_php_output_switch( $meta_key, get_post_meta( $object_id, $meta_key, true ), $meta_value ) ) {
			return $check;
		}

		if ( ! $this->is_allowed_unfiltered_html() ) {
			return false;
		}

		return $check;
	}

	/**
	 * Apply the same rule when WordPress updates a custom field by its ID.
	 *
	 * @param null|bool    $check      Whether to short-circuit the metadata update.
	 * @param int          $meta_id    Meta ID.
	 * @param mixed        $meta_value Metadata value to store.
	 * @param string|false $meta_key   New meta key, or false to keep it.
	 *
	 * @return null|bool
	 */
	public function guard_unfiltered_block_meta_by_id( $check, $meta_id, $meta_value, $meta_key ) {
		$meta = get_metadata_by_mid( 'post', $meta_id );

		return $meta ? $this->guard_unfiltered_block_meta( $check, $meta->post_id, false === $meta_key ? $meta->meta_key : $meta_key, $meta_value, null ) : $check;
	}

	/**
	 * Whether a user may remove or rename a custom field with block code.
	 *
	 * WordPress asks this for requests only, so deleting a block still deletes its settings.
	 *
	 * @param bool   $allowed  Whether the user may change the field.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id  Post ID.
	 * @return bool
	 */
	public function can_change_block_code_field( $allowed, $meta_key, $post_id ) {
		return $allowed && null === $this->guard_unfiltered_block_meta( null, $post_id, $meta_key, '', null );
	}

	/**
	 * Sanitize submitted metadata before combining it with stored values.
	 *
	 * @param array $data Unslashed submitted block meta.
	 * @return array
	 */
	public function sanitize_submitted_block_data( $data ) {
		if ( $this->is_allowed_unfiltered_html() ) {
			return $data;
		}

		$data = array_diff_key( $data, array_flip( self::UNFILTERED_BLOCK_META_KEYS ) );
		foreach ( $data as $key => $value ) {
			$data[ $key ] = $this->sanitize_block_setting( $value, $key );
		}

		return $data;
	}

	/**
	 * Keep the markup of a block setting to what users without unfiltered HTML may save.
	 *
	 * @param mixed  $value Unslashed value.
	 * @param string $meta  Meta key.
	 * @return mixed
	 */
	private function sanitize_block_setting( $value, $meta ) {
		if ( in_array( $meta, array( 'lazyblocks_style_editor', 'lazyblocks_style_block' ), true ) ) {
			return $value;
		}
		if ( 'lazyblocks_icon' === $meta ) {
			return is_string( $value ) ? $this->sanitize_icon( $value ) : $value;
		}

		$value = map_deep( $value, static fn ( $item ) => is_string( $item ) ? wp_kses_post( $item ) : $item );

		if ( 'lazyblocks_controls' === $meta && is_array( $value ) ) {
			// The builder offers no default for these types. Their values are encoded, so kses above does not see the markup.
			foreach ( $value as $id => $control ) {
				if ( ! is_array( $control ) || ! is_string( $control['default'] ?? null ) || ! in_array( $control['type'] ?? '', array( 'file', 'image', 'gallery' ), true ) ) {
					continue;
				}
				// The same check as a saved value of these controls, which both PHP and the editor read.
				if ( lazyblocks()->controls()->sanitize_encoded_value( $control['default'], array( '' => LazyBlocks_Controls::ADDRESS_KEYS ) ) !== $control['default'] ) {
					$value[ $id ]['default'] = '';
				}
			}

			foreach ( $value as $id => $control ) {
				if ( ! is_array( $control ) || ! is_string( $control['icon'] ?? null ) ) {
					continue;
				}
				// The icon of a panel is saved with entities, and the editor turns them into markup.
				$icon  = html_entity_decode( $control['icon'], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$clean = $this->sanitize_icon( $icon );
				// Lazy Blocks Pro reads these entities only, and has to get the same markup.
				$pro = str_replace( array( '&lt;', '&gt;', '&quot;', '&#39;', '&amp;' ), array( '<', '>', '"', "'", '&' ), $control['icon'] );
				if ( $clean !== $icon || $pro !== $icon ) {
					$value[ $id ]['icon'] = htmlspecialchars( $clean, ENT_COMPAT, 'UTF-8' );
				}
			}
		}

		return $value;
	}

	/**
	 * Keep only what icons need in the markup of an icon.
	 *
	 * @param string $icon Icon markup.
	 * @return string
	 */
	private function sanitize_icon( $icon ) {
		$clean = LazyBlocks_Block_Registry::sanitize_svg( $icon );

		// kses writes `viewBox` in lower case, which HTML reads the same.
		return 0 === strcasecmp( $clean, $icon ) ? $icon : $clean;
	}

	/**
	 * Apply the same rules when WordPress writes a block setting directly, such as a custom field.
	 *
	 * Not for save_meta_boxes(): it can get markup that was stored before and that this user did not change.
	 * A write without a current user comes from the code of the site and stays as it is.
	 *
	 * @param mixed  $value Meta value.
	 * @param string $meta  Meta key.
	 * @return mixed
	 */
	public function sanitize_block_meta( $value, $meta ) {
		return $this->is_saving || ! is_user_logged_in() || $this->is_allowed_unfiltered_html() ? $value : $this->sanitize_block_setting( $value, $meta );
	}

	/**
	 * Filter block meta before a write.
	 *
	 * @param int    $post_id Destination post ID.
	 * @param array  $data    Proposed block meta.
	 * @param string $source  Source of the write.
	 * @param array  $row_indexes Meta value indexes by key when duplicating multiple rows.
	 * @return array
	 */
	public function filter_block_data_before_write( $post_id, $data, $source, $row_indexes = array() ) {
		if ( ! has_filter( 'lzb/block_data_before_write' ) ) {
			return $data;
		}

		$stored = array();
		if ( $post_id ) {
			foreach ( array_intersect_key( get_post_meta( $post_id ), $this->get_block_defaults() ) as $key => $values ) {
				$row = $row_indexes[ $key ] ?? 0;
				if ( isset( $values[ $row ] ) ) {
					$stored[ $key ] = maybe_unserialize( $values[ $row ] );
				}
			}
		}

		/**
		 * Filters the proposed block meta before it is stored.
		 *
		 * @since 5.0.0
		 *
		 * @param array $data    Proposed block meta with prefixed keys and unslashed values.
		 * @param array $stored  Stored destination block meta with prefixed keys and unslashed values.
		 * @param array $context Write source and destination post ID, or 0 before creation.
		 */
		return apply_filters(
			'lzb/block_data_before_write',
			$data,
			$stored,
			array(
				'source'  => $source,
				'post_id' => $post_id,
			)
		);
	}

	/**
	 * Save Format metabox
	 *
	 * A setting missing from the submitted data keeps its stored value, and an empty value clears
	 * it. A setting that the `lzb/block_data_before_write` filter removes is cleared too.
	 *
	 * @param int         $post_id The post ID.
	 * @param array       $data    Metaboxes data for save.
	 * @param string|null $source  Write source, or null if the data is complete and already filtered.
	 * @return array The filtered proposal.
	 */
	public function save_meta_boxes( $post_id, $data, $source = 'direct' ) {
		$submitted = $data;

		if ( null !== $source ) {
			$data = $this->filter_block_data_before_write( $post_id, $this->sanitize_submitted_block_data( $data ), $source );
		}

		// WordPress saves a revision with the post, before its settings change. Without the first call, a
		// block whose revisions hold no settings yet would lose the state it had before this save.
		$is_update = metadata_exists( 'post', $post_id, 'lazyblocks_slug' );
		if ( $is_update ) {
			wp_save_post_revision( $post_id );
		}

		foreach ( $this->get_block_defaults() as $meta => $default ) {
			if ( null !== $source && ! array_key_exists( $meta, $submitted ) && ! array_key_exists( $meta, $data ) ) {
				// A block without a slug gets one from its title.
				if ( 'lazyblocks_slug' !== $meta || '' !== get_post_meta( $post_id, $meta, true ) ) {
					continue;
				}
			}

			$new_meta_value = $this->prepare_block_meta_value( $post_id, $meta, $data[ $meta ] ?? null );
			if ( null === $new_meta_value ) {
				continue;
			}

			/* Get the meta value of the custom field key. */
			$meta_value = get_post_meta( $post_id, $meta, true );

			$meta_value_to_check     = $meta_value;
			$new_meta_value_to_check = wp_unslash( $new_meta_value );

			if ( is_array( $meta_value_to_check ) ) {
				$meta_value_to_check = wp_json_encode( $meta_value_to_check );
			}
			if ( is_array( $new_meta_value_to_check ) ) {
				$new_meta_value_to_check = wp_json_encode( $new_meta_value_to_check );
			}

			/* If the new meta value does not match the old value, update it. */
			if ( '' !== $new_meta_value_to_check && $new_meta_value_to_check !== $meta_value_to_check ) {
				$this->is_saving = true;
				update_post_meta( $post_id, $meta, $new_meta_value );
				$this->is_saving = false;

				/* If there is no new meta value but an old value exists, delete it. */
			} elseif ( '' === $new_meta_value_to_check && '' !== $meta_value_to_check ) {
				delete_post_meta( $post_id, $meta );
			}
		}

		if ( $is_update ) {
			wp_save_post_revision( $post_id );
		}

		return $data;
	}

	/**
	 * Prepare a slashed block meta value for storage.
	 *
	 * @param int    $post_id Destination post ID.
	 * @param string $meta    Block meta key.
	 * @param mixed  $value   Unslashed value.
	 * @return mixed|null Slashed value, or null if the write is disallowed.
	 */
	public function prepare_block_meta_value( $post_id, $meta, $value ) {
		if (
			( in_array( $meta, self::UNFILTERED_BLOCK_META_KEYS, true ) || $this->is_php_output_switch( $meta, get_post_meta( $post_id, $meta, true ), $value ) ) &&
			! $this->is_allowed_unfiltered_html()
		) {
			return null;
		}

		if ( is_bool( $value ) ) {
			$value = $value ? 'true' : 'false';
		}
		$new_meta_value = wp_slash( $value ?? '' );

		// keep only alpha and numbers in slug.
		if ( 'lazyblocks_slug' === $meta ) {
			$new_meta_value = $this->sanitize_slug( $new_meta_value );

			// generate slug from title.
			if ( ! $new_meta_value ) {
				$new_meta_value = get_the_title( $post_id );
				$new_meta_value = $this->sanitize_slug( $new_meta_value );
			}

			// if no slug available.
			if ( ! $new_meta_value ) {
				$new_meta_value = 'no-slug';
			}
		}

		return $new_meta_value;
	}

	/**
	 * Get metabox data
	 *
	 * @param int $post_id The post ID.
	 *
	 * @return array|null
	 */
	public function get_meta_boxes( $post_id ) {
		$defaults    = $this->get_block_defaults();
		$result_meta = array();

		foreach ( $defaults as $meta => $default ) {
			$result_meta[ $meta ] = $this->get_meta_value_by_id( $meta, $post_id );
		}

		return $result_meta;
	}
}
