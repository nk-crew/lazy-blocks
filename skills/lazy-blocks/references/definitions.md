# Definitions

## PHP in a theme or plugin

Attach to `lzb/init` from the theme's `functions.php` or the plugin bootstrap. Lazy Blocks fires this action before it registers the blocks.

```php
add_action( 'lzb/init', static function () {
    lazyblocks()->add_block( array(
        'slug'     => 'acme/feature-card',
        'title'    => 'Feature Card',
        'category' => 'design',
        'icon'     => 'dashicons dashicons-star-filled',
        'supports' => array( 'anchor' => true ),
        'controls' => array(
            'card_title' => array(
                'type'      => 'text',
                'name'      => 'heading',
                'label'     => 'Heading',
                'placement' => 'content',
            ),
        ),
        'code'     => array(
            'output_method' => 'html',
            'single_output' => true,
            'frontend_html' => '<h2 useBlockProps>{{heading}}</h2>',
        ),
    ) );
} );
```

Choose a category registered in the editor and the Dashicon classes, such as `dashicons dashicons-star-filled`. Pass keywords as an array of strings. For theme templates set `code.output_method` to `template`. For inline PHP use `php` with PHP tags around executable code in `frontend_html`. For a callback set `frontend_callback` and optionally `editor_callback` under `code`. Callbacks receive the prepared attributes and must echo markup.

## File-backed block

Save this as `blocks/feature-card/lazy-block.json` in the active theme. Lazy Blocks scans one folder level under `blocks/` in the active child and parent themes. From a plugin, attach a callback to `lzb/init` and call `lazyblocks()->file_blocks()->add_plugin_directory( __DIR__ . '/blocks' )`. Place it in the installed plugin and use ordinary files and directories.

```json
{
  "$schema": "https://www.lazyblocks.com/schemas/lazy-block/v1.json",
  "version": 1,
  "slug": "acme/feature-card",
  "title": "Feature Card",
  "category": "design",
  "icon": "dashicons-star-filled",
  "supports": { "anchor": true },
  "controls": {
    "card_title": {
      "type": "text",
      "name": "heading",
      "label": "Heading",
      "placement": "content"
    }
  },
  "code": { "output_method": "html" }
}
```

Save `<h2 useBlockProps>{{heading}}</h2>` as `block.html` in that folder. Add `editor.html` when the editor needs different output. For `"output_method": "php"` use `block.php` and optionally `editor.php`. With no editor file the block shares the frontend template. Optional siblings are `block.css`, `editor.css` and `view.js`. Only Lazy Blocks Pro loads these three, see [Styles and scripts](rendering.md#styles-and-scripts). The folder name is independent of the full block name. Pick one source for a block name to avoid collisions. This manifest defines a Lazy Blocks bundle and differs from WordPress `block.json` and the builder's JSON Import/Export format.

## Abilities on a connected site

1. Call the WordPress MCP Adapter's `mcp-adapter-discover-abilities`.
2. Call `mcp-adapter-execute-ability` with `{"ability_name":"lazy-blocks/list-controls","parameters":{}}`. The response contains each installed control's settings, restrictions and attribute schema.
3. Inspect the ability you need via `mcp-adapter-get-ability-info`. Use `lazy-blocks/list-blocks` and `lazy-blocks/get-block` to inspect existing definitions. Check `source` before editing. Update code or file definitions in their source.
4. To create a database-backed block, pass the following to `mcp-adapter-execute-ability`. This creates and publishes the definition, making it available in the inserter. Insert an instance separately from the editor.

```json
{
  "ability_name": "lazy-blocks/create-block",
  "parameters": {
    "title": "Feature Card",
    "data": {
      "slug": "feature-card",
      "category": "design",
      "controls": {
        "card_title": { "type": "text", "name": "heading", "label": "Heading" }
      },
      "code_output_method": "html",
      "code_single_output": true,
      "code_frontend_html": "<h2 useBlockProps>{{heading}}</h2>"
    }
  }
}
```

Here the short slug becomes `lazyblock/feature-card`. Use the full name returned by the site when inserting or rendering. `lazy-blocks/update-block` takes the database post ID. Read the current definition first because a supplied `data` key such as `controls` replaces its whole value. Use the returned ID on later edits instead of sending create a second time. A `notice` in the answer names saved data that has no effect on the site, such as `style_block` without Lazy Blocks Pro.

## Post fields

Register a field group on `lzb/init` with `lazyblocks()->add_field_group()`.

```php
add_action( 'lzb/init', static function () {
    lazyblocks()->add_field_group( array(
        'id'         => 'book-details',
        'version'    => 1,
        'title'      => 'Book Details',
        'post_types' => array( 'post' ),
        'controls'   => array(
            array(
                'id'       => 'isbn',
                'name'     => 'acme_isbn',
                'type'     => 'text',
                'label'    => 'ISBN',
                'location' => 'document',
            ),
        ),
    ) );
} );
```

Field group controls form a list, each with its own `id`. Here `name` is the post meta key and `document` places the control in Post settings. Read the value with `get_post_meta( get_the_ID(), 'acme_isbn', true )` and escape it where it appears. Use a post type that supports custom fields and the REST API.

On a connected site use `lazy-blocks/list-field-groups`, `get-field-group`, `create-field-group`, `update-field-group` and `delete-field-group` (all prefixed `lazy-blocks/`) for definitions. The create and update abilities take a `definition` object. Use `get-field-group` to read the per-key value schemas and `lazy-blocks/get-post-fields` or `lazy-blocks/update-post-fields` to work with values. Pass `post_id` and, on writes, a `values` object keyed by meta name. PHP groups can be read through the abilities and edited in source.
