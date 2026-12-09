<?php
/**
 * Asset URLs used by included copies of Lazy Blocks.
 *
 * @package LazyBlocks
 */

class EmbeddedAssetsTest extends WP_UnitTestCase {
	public function test_embedding_integration_can_keep_the_existing_asset_url() {
		$url = lazyblocks()->plugin_url();
		add_filter( 'lzb/include_within/allow', '__return_false' );

		try {
			lazyblocks()->include_within( 'https://example.com/nested-copy/' );
			$this->assertSame( $url, lazyblocks()->plugin_url() );
		} finally {
			remove_filter( 'lzb/include_within/allow', '__return_false' );
		}
	}
}
