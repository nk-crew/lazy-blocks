<?php
/**
 * Upgrades of blocks and templates that old versions stored.
 */
class StoredDataUpgradeTest extends WP_UnitTestCase {
	private const STATUSES = array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' );

	/**
	 * Run the upgrade on a page view of a visitor.
	 */
	private function migrate( $from = '5.1.0' ) {
		wp_set_current_user( 0 );
		update_option( 'lzb_db_version', $from );
		( new ReflectionClass( 'LazyBlocks_Migration' ) )->newInstanceWithoutConstructor()->init();
	}

	private function create( $post_type, $status, $meta ) {
		$id = self::factory()->post->create(
			array(
				'post_type' => $post_type,
				'post_date' => 'future' === $status ? '2099-01-01 00:00:00' : '',
			)
		);
		// The plugin turns other statuses into drafts when it saves a block.
		$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_status' => $status ), array( 'ID' => $id ) );
		clean_post_cache( $id );
		foreach ( $meta as $key => $value ) {
			add_post_meta( $id, $key, $value );
		}
		return $id;
	}

	private function old_template( $data ) {
		return array( 'lzb_template_data' => rawurlencode( wp_json_encode( $data ) ) );
	}

	public function test_php_setting_is_converted_in_every_status() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$ids = array();
		foreach ( self::STATUSES as $status ) {
			$ids[ $status ] = $this->create( 'lazyblocks', $status, array( 'lazyblocks_code_use_php' => 'true' ) );
		}
		$html  = $this->create( 'lazyblocks', 'draft', array( 'lazyblocks_code_use_php' => 'false' ) );
		$saved = $this->create(
			'lazyblocks',
			'draft',
			array(
				'lazyblocks_code_use_php'       => 'true',
				'lazyblocks_code_output_method' => 'template',
			)
		);

		$this->migrate();

		foreach ( $ids as $status => $id ) {
			$this->assertSame( 'php', get_post_meta( $id, 'lazyblocks_code_output_method', true ), $status );
		}
		$this->assertSame( 'html', get_post_meta( $html, 'lazyblocks_code_output_method', true ) );
		$this->assertSame( 'template', get_post_meta( $saved, 'lazyblocks_code_output_method', true ), 'A method chosen later stays.' );
	}

	public function test_templates_are_converted_in_every_status() {
		$data = array(
			'post_type'     => 'page',
			'template_lock' => 'all',
			'blocks'        => array( array( 'name' => 'core/quote' ), array( 'name' => 'lazyblock/hero' ) ),
		);
		$ids  = array();
		foreach ( self::STATUSES as $status ) {
			$ids[ $status ] = $this->create( 'lazyblocks_templates', $status, $this->old_template( $data ) );
		}

		$this->migrate();

		foreach ( $ids as $status => $id ) {
			$this->assertSame( array( 'page' ), get_post_meta( $id, '_lzb_template_post_types', true ), $status );
			$this->assertSame( 'all', get_post_meta( $id, '_lzb_template_lock', true ), $status );
			$this->assertSame(
				array( array( 'core/quote' ), array( 'lazyblock/hero' ) ),
				json_decode( rawurldecode( get_post_meta( $id, '_lzb_template_blocks', true ) ), true ),
				$status
			);
			$this->assertFalse( metadata_exists( 'post', $id, 'lzb_template_data' ), $status );
		}
	}

	public function test_template_data_that_cannot_be_read_is_kept() {
		$page   = array( 'post_type' => 'page' );
		$stored = array(
			array( 'lzb_template_data' => '%7B%22post_type%22%3A%22pa' ),
			array( 'lzb_template_data' => $page ),
			$this->old_template( array( 'blocks' => array() ) ),
			$this->old_template( $page + array( 'blocks' => 'core/quote' ) ),
			$this->old_template( $page + array( 'blocks' => array( array( 'id' => 1 ) ) ) ),
			$this->old_template( $page + array( 'blocks' => array( array( 'name' => null ) ) ) ),
			// Saved in the new format after the upgrade skipped it.
			$this->old_template( $page ) + array( '_lzb_template_post_types' => array( 'post' ) ),
			$this->old_template( $page ) + array( '_lzb_template_lock' => 'insert' ),
		);
		$ids    = array();
		foreach ( $stored as $meta ) {
			$ids[] = $this->create( 'lazyblocks_templates', 'publish', $meta );
		}

		$this->migrate( '2.4.0' );

		foreach ( $ids as $index => $id ) {
			$left = array_map( static fn( $values ) => maybe_unserialize( $values[0] ), get_post_meta( $id ) );
			$this->assertSame( $stored[ $index ], $left );
		}
	}

	public function test_upgrade_reaches_blocks_that_are_already_cached() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->create(
			'lazyblocks',
			'publish',
			array(
				'lazyblocks_slug'         => 'old-php',
				'lazyblocks_code_use_php' => 'true',
			)
		);
		$blocks = lazyblocks()->blocks();
		$blocks->clear_blocks_cache();
		$this->assertSame( 'html', $blocks->get_block( 'lazyblock/old-php' )['code']['output_method'] );

		$this->migrate();

		$this->assertSame( 'php', $blocks->get_block( 'lazyblock/old-php' )['code']['output_method'] );
		$blocks->clear_blocks_cache();
	}
}
