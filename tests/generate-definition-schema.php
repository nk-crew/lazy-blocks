<?php
/**
 * Regenerate the bundled definition schema from an isolated WordPress site.
 */

$path = dirname( __DIR__ ) . '/schemas/lazy-block/v1.json';
$schema = lazyblocks()->file_blocks()->get_schema();
if ( false === file_put_contents( $path, wp_json_encode( $schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" ) ) {
	WP_CLI::error( 'Could not write schemas/lazy-block/v1.json.' );
}
WP_CLI::success( 'Generated schemas/lazy-block/v1.json.' );
