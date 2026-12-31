<?php
/**
 * Data of a block in a Handlebars template.
 *
 * @package lazyblocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * LazyBlocks_Handlebars_Context class. When a row or an image has no value with a name, Handlebars looks for it in the
 * values around. Such a value follows the rules of its own control.
 */
class LazyBlocks_Handlebars_Context extends Handlebars\Context {
	/**
	 * Data of the block without the part that comes from outer blocks.
	 *
	 * @var array
	 */
	private $data;

	/**
	 * Controls of the block.
	 *
	 * @var array
	 */
	private $controls;

	/**
	 * Names the block uses for addresses.
	 *
	 * @var array
	 */
	private $addresses = LazyBlocks_Controls::ADDRESS_KEYS;

	/**
	 * Names of lists that a row or an image can take from another control.
	 *
	 * @var array
	 */
	private $lists = array( 'sizes' => true );

	/**
	 * What was found once, the same for all contexts of a template.
	 *
	 * @var stdClass
	 */
	private $cache;

	/**
	 * Context for `../`.
	 *
	 * @var Handlebars\Context|null
	 */
	private $parent_context = null;

	/**
	 * LazyBlocks_Handlebars_Context constructor.
	 *
	 * @param array $data - data for the template.
	 * @param array $controls - controls of the block.
	 * @param array $outer - part of the data that comes from outer blocks.
	 */
	public function __construct( $data, $controls, $outer ) {
		parent::__construct( $data );

		$this->data     = is_array( $data ) ? array_diff_key( $data, $outer ) : array();
		$this->controls = $controls;
		$this->lists   += array_fill_keys( array_keys( $outer ), true );
		$this->cache    = new stdClass();

		$parents = array();
		foreach ( $controls as $control ) {
			$name   = $control['name'];
			$parent = $control['child_of'] ?? '';
			if ( 'url' === $control['type'] ) {
				$this->addresses[ $name ] = true;
			}
			if ( ( $parents[ $name ] ?? $parent ) !== $parent ) {
				$this->lists[ $name ] = true;
			}
			$parents[ $name ] = $parent;
		}
	}

	/**
	 * Create a context for the data that a helper or a partial gives to a template.
	 *
	 * @param mixed                   $data - data for the template.
	 * @param Handlebars\Context|null $parent_context - context for `../`.
	 *
	 * @return self
	 */
	public function createChild( $data, $parent_context = null ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- A method of the library.
		$child                   = clone $this;
		$child->stack            = null === $data ? array() : array( $data );
		$child->specialVariables = array(); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- A property of the library.
		$child->parent_context   = $parent_context;
		return $child;
	}

	/**
	 * Get a value by its name in a template.
	 *
	 * @param string $variable_name - name, such as `photo.url` or `../link`.
	 * @param bool   $strict - whether to throw when there is no value.
	 *
	 * @return mixed
	 */
	public function get( $variable_name, $strict = false ) {
		if ( $this->parent_context && is_string( $variable_name ) && str_starts_with( $variable_name, '../' ) ) {
			return $this->parent_context->get( substr( $variable_name, 3 ), $strict );
		}

		$value = parent::get( $variable_name, $strict );
		if ( ! is_string( $variable_name ) || ! is_array( $value ) && ! lazyblocks()->controls()->is_script_address( $value ) ) {
			return $value;
		}

		$name = trim( $variable_name );
		$top  = count( $this->stack ) - 1;
		while ( str_starts_with( $name, '../' ) ) {
			$name = trim( substr( $name, 3 ) );
			--$top;
		}

		$keys = array_values( array_diff( (array) preg_split( '/[.\[\]]+/', $name, -1, PREG_SPLIT_NO_EMPTY ), array( 'this' ) ) );
		if ( ! $keys || '@' === $name[0] || is_array( $value ) && ! isset( $this->lists[ $keys[0] ] ) && ! isset( $this->addresses[ end( $keys ) ] ) ) {
			return $value;
		}

		$level = $top;
		while ( $level > 0 && null === ( new parent( $this->stack[ $level ] ) )->get( $name ) ) {
			--$level;
		}
		if ( $level === $top ) {
			return $value;
		}

		$key = end( $keys );
		if ( ! is_array( $value ) ) {
			return $this->filter_addresses( array( $key => $value ) )[ $key ];
		}

		// Each row can look for the same list.
		if ( ( $this->cache->lists[ $name ][ $level ][0] ?? null ) !== $value ) {
			$this->cache->lists[ $name ][ $level ] = array( $value, $this->filter_addresses( array( $key => $value ) )[ $key ] );
		}
		return $this->cache->lists[ $name ][ $level ][1];
	}

	/**
	 * Keep the script addresses that a control for addresses has.
	 *
	 * @param array $values - values by name.
	 * @param bool  $is_list - whether these can be a list of addresses.
	 *
	 * @return array
	 */
	private function filter_addresses( $values, $is_list = false ) {
		foreach ( $values as $name => $value ) {
			if ( is_array( $value ) ) {
				$values[ $name ] = $this->filter_addresses( $value, isset( $this->addresses[ $name ] ) );
			} elseif ( ( isset( $this->addresses[ $name ] ) || $is_list && is_int( $name ) ) && lazyblocks()->controls()->is_script_address( $value ) ) {
				if ( ! isset( $this->cache->addresses ) ) {
					$this->cache->addresses = array();
					$this->find_addresses( $this->data );
				}
				$values[ $name ] = isset( $this->cache->addresses[ $value ] ) ? $value : '';
			}
		}

		return $values;
	}

	/**
	 * Remember the script addresses in values that are checked when they are saved.
	 *
	 * @param array    $values - values of the block, or a row.
	 * @param string[] $parents - IDs of the repeaters with this row. The builder allows two with one name.
	 */
	private function find_addresses( $values, $parents = array( '' ) ) {
		$types = array();
		foreach ( $this->controls as $id => $control ) {
			$parent = $control['child_of'] ?? '';
			if ( is_scalar( $parent ) && in_array( (string) $parent, $parents, true ) ) {
				$types[ $control['name'] ][ $id ] = $control['type'];
			}
		}

		foreach ( $values as $name => $value ) {
			$repeaters = array_keys( $types[ $name ] ?? array(), 'repeater', true );
			if ( $repeaters && is_array( $value ) ) {
				foreach ( array_filter( $value, 'is_array' ) as $row ) {
					$this->find_addresses( $row, array_map( 'strval', $repeaters ) );
				}
				// Another control can have this name. Deeper than its own addresses are the texts of the repeater.
				$value = array_map( static fn( $item ) => is_array( $item ) ? array_filter( $item, 'is_string' ) : $item, $value );
			}

			if ( ! isset( $types[ $name ] ) ) {
				// The code of the site can add values to a block.
				$names = array( '' ) === $parents ? $this->addresses : array();
			} elseif ( array_diff( array_intersect( $types[ $name ], LazyBlocks_Controls::ENCODED_TYPES ), array( 'repeater' ) ) ) {
				$names = array_fill_keys( is_array( $value ) ? array( 'url', 'link' ) : array( $name ), true );
			} else {
				continue;
			}
			$value = array( $name => $value );
			array_walk_recursive(
				$value,
				function ( $item, $key ) use ( $names ) {
					if ( isset( $names[ $key ] ) && lazyblocks()->controls()->is_script_address( $item ) ) {
						$this->cache->addresses[ $item ] = true;
					}
				}
			);
		}
	}
}
