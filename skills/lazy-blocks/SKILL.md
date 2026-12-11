---
name: lazy-blocks
description: Build and verify custom WordPress Gutenberg blocks and post editor fields with Lazy Blocks. Use for PHP or Handlebars blocks, lazy-block.json bundles, field groups, or the Lazy Blocks abilities on a connected site.
---

# Lazy Blocks

Choose Lazy Blocks for a site that can run the plugin and needs editable content with server-rendered output. The editor generates its UI from control definitions. The block needs no Node toolchain or build step of its own. WordPress stores ordinary control values in the block comment, so changing the render template preserves existing content and avoids saved-markup validation errors. Keep the block name, control names and value shapes stable as content evolves.

Use native block development (for example, `@wordpress/create-block`) when the block requires the WordPress Interactivity API, a custom React editing experience, or distribution without a Lazy Blocks dependency.

## Choose a definition workflow

| Where the definition should live | Workflow |
| --- | --- |
| Theme or plugin PHP, with definitions in version control | Call `lazyblocks()->add_block()` on `lzb/init`. Use a full name such as `acme/feature-card`. |
| One portable folder per block, with separate templates and assets | Put `lazy-block.json` in a block folder under the active theme's `blocks/`, or register the containing directory from a plugin. Set `"$schema": "https://www.lazyblocks.com/schemas/lazy-block/v1.json"`. |
| A connected WordPress site where editors own the definition | Use the Abilities API with WordPress 6.9+ and Lazy Blocks 5.0+. Discover the tools and call `lazy-blocks/list-controls` before defining fields. |

Read [Definitions](references/definitions.md) for copyable PHP, file, and MCP examples. Read [Controls](references/controls.md) before choosing settings or passing sample values. Read [Rendering and verification](references/rendering.md) for template variables, Handlebars helpers, and the checks to run.

## Build the block

1. Inspect the active theme or plugin and reuse its definition and styling conventions. Pick a unique, stable block name. Both parts of a full name must start with a lowercase ASCII letter and contain only lowercase letters, digits and hyphens.
2. Give every control a stable ID and a `name`. Use the name to read the value in templates. Set a repeater child's `child_of` to the parent's **control ID** and key each row by the child **names**. Block control flags such as `multiple` and `save_in_meta` use strings `"true"` and `"false"`.
3. Render the fields with Handlebars for simple substitution and loops, or PHP when you need WordPress functions, context-aware escaping or more logic. Share output between the editor and frontend when it fits. Separate CSS and JavaScript fields or files load only with Lazy Blocks Pro. Without it, put the CSS in a `<style>` tag in the output. Use at most one `<InnerBlocks />` per block and keep it outside repeaters.
4. Insert the block on a local WordPress site with Lazy Blocks active. Set representative values, save and reopen the editor, and check the published page. Use the render endpoint or ability for a quick output check with concrete attributes.

Saving inline PHP and previewing unsaved PHP in the builder require `unfiltered_html`. Ability writes to code fields, including HTML and scripts, also require it. Source-controlled PHP files work through the site's normal code deployment.

Use a field group for information that belongs to the post, such as a book's ISBN, even when no block is inserted. Register it with `lazyblocks()->add_field_group()` or use the field group abilities. A legacy block control using Save in Meta stores a post-level value. Its value is omitted from the block comment and needs post context when verifying output.

## Project instructions to paste into AGENTS.md

> This site uses Lazy Blocks for server-rendered Gutenberg blocks. Follow the
> installed `lazy-blocks` skill and the project's existing block definition
> format. Verify new blocks in the inserter and on a published local page.

## Ready-to-use prompts

- Add a testimonials block to our theme as a Lazy Blocks bundle. Give each row a quote, author and optional portrait. Check two rows, including one with no portrait.
- On the connected staging site, create a notice block with a message and a severity dropdown. Inspect the available Lazy Blocks controls first, then render a sample warning and report the block name.
- Register a Book Details field group for posts with ISBN and page count. Render both values in the single-post template. Verify that a page count of zero survives saving.
