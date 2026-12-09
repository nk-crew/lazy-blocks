# File-backed blocks

Export a block from **Lazy Blocks → Export / Import → Export Block (ZIP)** and extract the archive in your active theme. For a plugin, extract the same archive in the plugin and register the directory from its main PHP file.

```php
add_action( 'lzb/init', function () {
	lazyblocks()->file_blocks()->add_plugin_directory( __DIR__ . '/blocks' );
} );
```

A bundle looks like this:

```text
blocks/lazyblock-testimonial/
  lazy-block.json
  block.html
  editor.html
  block.css
  editor.css
  view.js
```

`lazy-block.json` contains the definition. The file format starts at `version: 1`. Keep the full `slug` stable across deployments so existing posts continue to reference the block. Use `code.output_method` to choose `html` (Handlebars) or `php`. A PHP bundle uses `block.php` and can include `editor.php`. The editor template is optional. CSS and JavaScript support require Pro.

Open **Lazy Blocks → Blocks** and use **Source** to find blocks stored in a theme or plugin. The editor’s standard **Save** button writes the manifest and sources to the project folder. The save fails if the files changed on disk after you opened the editor. Commit saved changes in your project before other deployments replace those files.

WordPress requires permission to edit the owning theme or plugin and the directory must be writable. The builder checks PHP templates before saving them, which requires the server's PHP CLI and access to `proc_open()`. A read-only deployment can still register and render the block. A database or PHP registration with the same full name takes precedence. To move a block from the database, extract and verify the bundle, then deactivate the database definition. Page content continues to reference the same block name.

ZIP export of a Theme Template also requires permission to access the source theme or plugin files.
