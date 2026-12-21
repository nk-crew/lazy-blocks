# Rendering and verification

## Handlebars

HTML output uses Handlebars. Use `{{heading}}` for text and `{{#each rows}}…{{/each}}` for repeaters or galleries. Use triple braces only where you intend to output HTML and trust or sanitize the value. For dynamic URLs and HTML attributes that require contextual validation, use a PHP template with the relevant WordPress escaping function.

Lazy Blocks registers these helpers:

| Helper | Example |
| --- | --- |
| `truncate` | `{{truncate description 120}}` |
| `compare` | `{{#compare severity "===" "warning"}}Warning{{else}}Notice{{/compare}}` |
| `math` | `{{math subtotal "*" 2}}` |
| `do_shortcode` | `{{{do_shortcode "my_shortcode" this}}}` |
| `date_i18n` | `{{date_i18n "M j, Y" date_string}}` |
| `wp_get_attachment_image` | `{{{wp_get_attachment_image portrait.id "thumbnail"}}}` |
| `var_dump` | `{{var_dump rows}}` for local debugging. Remove it before publishing. |

Use `==` to compare a Number control with a numeric literal, for example `{{#compare years "==" 5}}`. The parser passes the literal as text, so strict equality compares it as a different type.

For another condition in an `else` branch, put a new `#if` inside that branch. The PHP Handlebars parser supports separate `else` and `#if` tags.

## PHP

A simple file-backed template:

```php
<article useBlockProps>
    <h2><?php echo esc_html( $attributes['heading'] ?? '' ); ?></h2>
</article>
```

- `$attributes` holds the prepared values, keyed by control name. `$block` is the Lazy Blocks definition array. `$render_location` is `frontend` or `editor`. Inline PHP and file templates also have access to `$context`.
- In a file-backed PHP bundle, `$content` holds rendered inner block content on the frontend. Use `<InnerBlocks />` in the template for both editor and frontend, including inline PHP and Theme Template output where `$content` is outside the template scope. Use the marker once.
- For a separately registered block using the Theme Template method, replace the slash in its full name with a hyphen. For `acme/feature-card`, use `blocks/acme-feature-card/block.php`. The editor prefers `editor.php` in that folder and falls back to `block.php`. A file-backed PHP block looks beside its own manifest.
- Use `useBlockProps` on a template element to receive the wrapper attributes. Lazy Blocks supplies a wrapper when needed if there is no marker.

## Styles and scripts

The block's own CSS and JavaScript load only with Lazy Blocks Pro: `style_block`, `style_editor` and `script_view` in builder data, the `style` and `script` keys of a PHP definition, and `block.css`, `editor.css` and `view.js` next to a template. The free plugin keeps them and loads nothing.

Without Pro, put the CSS in a `<style>` tag in the block output, and in the separate editor output when the block has one. CSS for the editor only goes in the editor output. In a theme or plugin you can enqueue your own stylesheet instead. JavaScript can go in a `<script>` tag in the output. It prints again for every copy of the block on a page, so let it set up only its own copy and declare no global variables, or enqueue one script from the theme. Check on the published page that the styles apply, with two copies of the block when it has a script. The HTML from `render-block` does not include the Pro files.

## Verify with WordPress

1. Start the project's local WordPress environment and activate Lazy Blocks and the theme or plugin that contains the definitions. For the Lazy Blocks source checkout, install dependencies, build with `pnpm run build` and start wp-env with `pnpm run env:start`. A project using the released plugin can use its existing `wp-env` configuration.
2. Open the editor for the target post type. Find the block by title in the inserter, insert it, fill its controls, and save. For field groups check the configured panel and save the post. Reopen to check persistence, then verify the published frontend with the same values. Test a non-default choice, zero for numeric controls and an empty optional field where applicable.
3. For a quick render check, send an authenticated `POST /wp-json/lazy-blocks/v1/block-render/` with the body below. Use the full name and `render_location: "editor"` to test editor output. Include `post_id` for context-dependent rendering.
4. Via MCP, inspect `lazy-blocks/get-block` for the attribute schema and execute `lazy-blocks/render-block` with `name`, `attributes` and optionally `post_id`. Check the returned `html`. Verify actual nested content on a saved post.

```json
{
  "name": "acme/feature-card",
  "attributes": { "heading": "Summer workshops" },
  "render_location": "frontend"
}
```

For missing output, check the exact registered name, the selected output method, the control names and value types, and whether the template is actually on the active theme's path. For a block missing from the inserter, check that the definition source is active, its name is valid and unique, and the block supports insertion in that post type.
