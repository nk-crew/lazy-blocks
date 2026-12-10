# Custom Block Builder - Lazy Blocks

* Contributors: nko
* Tags: gutenberg, blocks, custom, meta, fields
* Donate link: https://www.lazyblocks.com/pro/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=donate
* Requires at least: 6.2
* Tested up to: 7.2
* Requires PHP: 8.3
* Stable tag: 5.0.0
* License: GPLv2 or later
* License URI: <http://www.gnu.org/licenses/gpl-2.0.html>

Easily create custom blocks and custom meta fields for Gutenberg without hard coding.

## Description

**Custom Blocks Plugin For WordPress**
★★★★★<br>

**Developers magic wand for WordPress custom blocks.** We created [**Lazy Blocks WordPress plugin**](https://www.lazyblocks.com/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=head), to help every developer get access to the powerful tools they need to quickly run websites based on WordPress block editor (called Gutenberg).

[Official Site](https://www.lazyblocks.com/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=head) | [Documentation](https://www.lazyblocks.com/docs?utm_source=wordpress.org&utm_medium=readme&utm_campaign=head) | [GitHub](https://github.com/nk-crew/lazy-blocks)

Create custom blocks visually, add controls to your blocks using drag & drop, write blocks output using HTML or PHP code. You can create custom blocks as well as custom fields for posts, pages and custom post types.

### ✨ New in Lazy Blocks 5

* **Field groups** - Add your own fields to posts, pages and custom post types. Authors fill them in the post editor, and the values are saved as post meta
* **Blocks as files** - Keep a block in your theme or plugin, edit it in the same builder and track it in Git
* **New block builder** - It opens on a live preview of the block, with the settings in the sidebar as in the post editor
* **AI agents** - Claude Code, Cursor and other agents can build blocks and field groups on your site through the WordPress [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) plugin (WordPress 6.9+), or write them as files with the [Lazy Blocks skill](https://www.lazyblocks.com/docs/ai-coding-agent-auqzs?utm_source=wordpress.org&utm_medium=readme&utm_campaign=ai_skill)

### 🚀 Easy To Start

This everything you need to deploy your custom block in WordPress editor:

**1. Configure Custom Block** <br> Give a name to your custom block, set icon, category, etc.

**2. Add Controls** <br> Add control fields like simple text and complex image selectors.

**3. Write Output Code** <br> Output code for your custom block with HTML and PHP support.

### 🌟 Features

* Custom blocks with output code
* Custom fields for posts, pages and custom post types, with 18 field types
* 20 block controls
* Show controls in block content / inspector
* Multiple output methods allowed
  * Custom PHP
  * Custom HTML + Handlebars
  * Template files in theme folder
* Blocks stored in the database or as files in a theme or plugin
* Export / Import blocks as ZIP, JSON or PHP

### 🔥 Controls

To manage custom blocks attributes you need to use Controls. Lazy Blocks have a large set of controls predefined for you:

* Basic
  * Text
  * Textarea
  * Number
  * Range
  * URL
  * Email
  * Password
* Content
  * Image
  * Gallery
  * File
  * Rich Text
  * Classic Editor
  * Code Editor
* Choice
  * Select
  * Radio
  * Checkbox
  * Toggle
* Advanced
  * Color Picker
  * Date Time Picker
* Layout
  * Repeater
* Custom Controls [read our extensive documentation](https://www.lazyblocks.com/docs/developers/custom-control-32ipn?utm_source=wordpress.org&utm_medium=readme&utm_campaign=custom_controls)

### 🏳️ Multilingual

Lazy Blocks adds a new layer of compatibility for [WPML](https://wpml.org/). All text controls of custom blocks are compatible with WPML and ready for translation. [https://www.lazyblocks.com/docs/wpml-uw33e](https://www.lazyblocks.com/docs/wpml-uw33e?utm_source=wordpress.org&utm_medium=readme&utm_campaign=wpml)

### 🛠 Built For Developers

Lazy Blocks built by developers, for developers and gives you unlimited freedom to create custom blocks. Furthermore, there are PHP filters and actions to customize every part of your custom blocks from the backend. Possibility to use PHP and theme templates system.

Every UI part should be intuitive for simple custom blocks, but if you want to create something more complex, you may be required to [read our extensive documentation](https://www.lazyblocks.com/docs?utm_source=wordpress.org&utm_medium=readme&utm_campaign=developers).

See the [Lazy Blocks 5.0 integration upgrade guide](https://github.com/nk-crew/lazy-blocks/blob/master/docs/upgrade-5.0.md) for legacy hooks and block exports.

**Lazy Blocks 5.0:** Use the WordPress `block_categories_all` filter to add or rename categories in the Lazy Blocks list.

### 🔥 Lazy Blocks Pro

> The Lazy Blocks plugin is also available in a professional version which includes more controls and features! [**Learn more about Lazy Blocks Pro**](https://www.lazyblocks.com/pro/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=pro)
>
> In order to maintain the free version of the plugin on an ongoing basis, and to provide quick and effective support for free, we offer a Pro version of the plugin. The Pro version allows you to:

* **Additional Controls**

  * **Posts** - Search and select posts based on post type or taxonomy
  * **Taxonomy** - Search and select categories, tags and any other custom taxonomies
  * **Users** - Search and select users based on user roles
  * **Link** - Select a link with its title and target
  * **Token Field** - Select several values from a list of suggestions
  * **Units** - Advanced number input with possibility to select any CSS unit
  * **Message** - Display a helpful message between controls

* **Code Editor languages**
Choose the syntax highlighting language for the Code Editor control.

* **Controls Conditions**
Works for the controls of a block and for the fields of a field group. Conditionally display/hide controls. In order not to overload your block with a huge list of controls, you can hide some of them depending on the values of other controls.

* **Styles & Scripts**
Add custom CSS and JavaScript to your blocks. Define styles for editor and frontend, and script for interactive frontend functionality. Assets are automatically loaded only when needed for optimal performance.

* **Panels and Dividers**
The Panels and Dividers provides a way to structure controls into groups. It assists in better organizing the block panel UI.

* **Blocks Preloading**
Display blocks preview immediately once the page editor loaded.

* **SEO Enhancements**
Additional support for content analysis in Rank Math and Yoast SEO plugins.

[**Find much more custom blocks features of Lazy Blocks Pro today!**](https://www.lazyblocks.com/pro/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=pro)

## Installation

### Automatic installation

Automatic installation is the easiest option as WordPress handles the file transfers itself and you don’t need to leave your web browser. To do an automatic install of Lazy Blocks, log in to your WordPress dashboard, navigate to the Plugins menu and click Add New.

In the search field type “Lazy Blocks” and click Search Plugins. Once you’ve found our plugin you can view details about it such as the point release, rating and description. Most importantly of course, you can install it by simply clicking “Install Now”.

### Manual installation

The manual installation method involves downloading our Lazy Blocks plugin and uploading it to your webserver via your favourite FTP application. The WordPress codex contains [instructions on how to do this here](https://codex.wordpress.org/Managing_Plugins#Manual_Plugin_Installation).

## Screenshots

1. Custom block example in Block Builder UI
2. Custom block example in WordPress editor
3. Available block controls

## Migrating legacy block definitions and post templates

To migrate the legacy Inner Blocks control, keep the block slug and add `<InnerBlocks />` to the PHP, Handlebars, or theme template where the children should appear. Then remove the old control. Move any logic that reads the old PHP attribute or passes its value to a Handlebars helper by hand. Carry over any label and wrapper CSS you need. WordPress stores the nested blocks in the post, so you can keep the existing post content.

For the initial blocks of new posts, export the legacy template and use its `blocks` as the WordPress `template` argument. Keep `template_lock` and any required `custom-fields` support. Set these arguments through `register_post_type_args` for an existing post type or in your own `register_post_type()` call. Copy the exported blocks in order, including their attributes and nesting. On a staging site, disable the legacy definition and check the initial blocks and editing restrictions on a new post before updating the live site. For a page layout in a block theme, use the Site Editor.

## Upgrade Notice

= 5.0.0 =

Major release. Back up your site first. If your Handlebars code uses truncate, or your theme or plugins have custom code for Lazy Blocks, test on a staging copy. In Lazy Blocks Pro, editing Pro settings needs an active license. Your blocks keep working without one.

## Changelog

= 5.0.0 - Dec 10, 2026 =

* added field groups: your own fields for posts, pages and custom post types, without a block. Authors fill them in the post editor, and each value is saved in post meta. [Add custom fields to posts](https://www.lazyblocks.com/docs/create-field-group-lrdwv)
* added blocks stored as files in your theme or plugin. The **Blocks** list shows them next to the blocks of your site, and you edit them in the same block builder. You can move a block to your theme, and the pages that use it keep it. [Where blocks are stored](https://www.lazyblocks.com/docs/block-storage-32nn1)
* added ZIP export with the settings and the code of each block as separate files. When you import it, you choose between your site and your theme. JSON files from version 4 still import. [Export and import](https://www.lazyblocks.com/docs/export-import-9u7sf)
* added more tools for AI agents on WordPress 6.9+, which connect through the official MCP Adapter plugin: find, create, preview and trash blocks, build field groups, and fill in the fields of posts. [Build blocks with an AI agent](https://www.lazyblocks.com/docs/ai-agent-build-vimjo)
* added a skill that teaches coding agents, such as Claude Code, Cursor and Codex, to write blocks and field groups as files. [Use the Lazy Blocks skill](https://www.lazyblocks.com/docs/ai-coding-agent-auqzs)
* added a JSON schema, so your code editor can complete and check the definition of a block. [Block definition schema](https://www.lazyblocks.com/docs/developers/definition-schema-j3igm)
* added a "Created by AI agent" label to the **Blocks** list
* added block builder warnings about reserved and duplicate control names, and about code that your account cannot save
* added the `lzb/block_data_before_write` filter, which changes the settings of a block before they are saved
* added the `lzb/include_within/allow` filter, which keeps the asset URLs of the active plugin when another copy is loaded
* redesigned the block builder: it opens on a preview of the block, the settings are in the sidebar as in the post editor, and one **+** menu adds editor files and content controls. [The block builder](https://www.lazyblocks.com/docs/block-builder-qji33)
* improved JSON import: the message names the block setting that is wrong, and a file with nothing to import is reported
* changed the `truncate` Handlebars helper: it adds three dots to the text it cuts, and two braces print HTML in that text as plain text. If you pass formatted HTML to it, check how your block looks. [Handlebars helpers](https://www.lazyblocks.com/docs/handlebars-helpers-ucj5w)
* changed controls with **Save in post meta**: the page shows the value saved in post meta, even when the block still holds an older one
* changed JSON import: a block is skipped with a message when its name is already in use, and no second block with the same name is added
* changed saving of block code by AI agents and scripts: it needs a user with the `unfiltered_html` permission. Others now get an error, where the code was left out before without a message
* changed the `lazy-blocks/update-block` ability to run with a `POST` request over the REST API
* changed the REST API list of blocks at `/wp/v2/lazyblocks`: only users who can edit Lazy Blocks can read it
* changed the REST API errors of block rendering: `400` for a wrong request, `404` for an unknown block and `500` when the block fails to render, instead of `401` for all of them
* deprecated several hooks, functions and export keys. They still work and leave a message in the debug log. [Update your code for Lazy Blocks 5](https://www.lazyblocks.com/docs/developers/update-code-5-jbfr0)
* removed the legacy Inner Blocks control from the list of control types. Blocks that have it keep working. [Replace the Inner Blocks control](https://www.lazyblocks.com/docs/legacy-inner-blocks-control-h1kun)
* removed **Add New** from the legacy **Templates** screens. Your templates keep working, and you can still edit, import and export them. [Move Templates to WordPress templates](https://www.lazyblocks.com/docs/legacy-templates-1bgaa)
* security fix: Password values saved in post meta are available through the REST API only to users who can edit the post. If you saved a password this way on a public post, change it
* fixed an error in the PHP code of a block breaking the rest of the page and the post editor
* fixed hidden required controls preventing a post from being saved
* fixed missing checks of optional Number, Range and Email controls that are filled in, and number limits that did not accept decimals
* fixed Color Picker: clearing the color did not clear its post meta, and colors added in the Site Editor had no slug in the block output
* fixed Select without a placeholder for an empty value, and Radio that could not be cleared when an empty value is allowed
* fixed a saved Checkbox option that could not be unchecked after it was removed from the choices
* fixed Repeater closing every open row when you close one
* fixed JSON import losing styles, scripts, post type rules and custom namespaces, and inactive blocks missing from JSON export
* fixed PHP export changing the template code of a block
* fixed a duplicated block not keeping the slug and namespace of the original
* fixed the `date_i18n` Handlebars helper showing today's date for an empty value
* fixed the `wp_get_attachment_image` Handlebars helper ignoring the alt text of images inserted from a URL
* fixed the missing theme template message, which now names the expected file
* fixed the **Templates** menu disappearing when every template is in the Trash, and post types with a saved template losing the title and editor
* fixed avatars in the Testimonials preset
* fixed Repeater and Gallery buttons that had no name for screen readers
* **Pro:**
* added Pro controls and conditional logic to field groups, with rules that check the categories, tags and other terms of a post
* added Pro controls and block relationships to blocks stored as files
* added a code example, ready to copy, to the settings of a control
* improved Posts, Users and Token Field controls: Posts and Users suggest other choices when something is already selected, and Token Field finds choices by their label
* improved editor loading: code highlighting loads only when a block uses the Code Editor control
* changed license rules: Pro settings need an active license. Without one, they become read-only after 14 days, or 14 days after the license expired. Your blocks keep working on the site, and nothing is deleted. [What happens when your license is not active](https://www.lazyblocks.com/docs/license-not-active-1i9tz)
* changed Taxonomy control with object output: with nothing selected, it returns no terms. It returned terms nobody had selected before, so check blocks that rely on that
* security fix: text that a block prints as plain text stays plain text in the previews that load with the post editor, also released in Pro 4.6.2
* fixed Link control not saving its value to post meta
* fixed Taxonomy and Users controls ignoring the order of the selected items, and the output of Posts, Taxonomy and Users controls when a selected item no longer exists
* fixed conditional logic with numbers and with Checkbox controls that allow several choices
* fixed blocks moving into a collection when you edit that collection, and a custom namespace that could not be cleared

= 4.6.1 - Nov 26, 2026 =

* fixed invalid Handlebars templates breaking the page and the editor preview

= 4.6.0 - Nov 23, 2026 =

* patched security vulnerabilities in build dependencies
* **Pro:**
* added a license screen with your license status, expiry date, and steps to find your key, clarified update messages in the Plugins list, and hid license notices in copies embedded in a theme or plugin

= 4.5.2 - Nov 17, 2026 =

* added a Live Preview button on the WordPress.org plugin page, with a sample Hero block to try
* fixed a fatal error with WPML when a block has a Repeater inside another Repeater with translatable controls
* fixed inline styles with a colon or semicolon inside a value, such as a background image URL, being cut in the editor when the block output uses `useBlockProps`
* fixed the block builder marking a block as changed and offering Undo as soon as it opens
* fixed the block builder sidebar staying empty after creating a block on sites with `SCRIPT_DEBUG` enabled
* **Pro:**
* fixed Undo in the block builder making a block look saved while a collection change stayed unsaved

= 4.5.1 - Oct 26, 2026 =

* fixed style variations in the block builder ignoring typing in the Name and Label fields and staying in the list after removal

= 4.5.0 - Oct 24, 2026 =

* added WordPress 7.2 compatibility
* requires PHP version 8.3 or higher
* redesigned the block builder: a block card with the icon, title, description and an editable slug, a control picker laid out like the block inserter, and control settings grouped into Settings, Layout and Behavior
* improved the block builder controls list: one actions menu per control, double-click to rename, arrow keys to move the selection, and a button to copy the control name
* added border, background, duotone, sticky position, interactivity, text columns, text shadow (WordPress 7.2), width and height supports to the block builder, all off by default
* added a block builder notice when style supports are enabled but the frontend output has no `useBlockProps` wrapper
* added abilities for AI agents on WordPress 6.9+ to list, read, create and update blocks: `lazy-blocks/list-blocks`, `lazy-blocks/get-block`, `lazy-blocks/create-block`, `lazy-blocks/update-block`
* added block context to PHP output, so a block that uses context such as `postId` and `postType` receives it in `$context`
* added an editor notice when saving block data in the block builder fails
* improved post editor loading: the icon list loads only when an icon picker opens, and control scripts are a third smaller
* removed the `date_i18n` script that loaded on every admin screen; code that enqueued this handle needs to load its own copy
* security fix: users who cannot edit Lazy Blocks could save block data, preview blocks in the block builder, and activate, deactivate or duplicate blocks
* fixed the `useBlockProps` wrapper and InnerBlocks output losing unquoted classes, boolean attributes, Interactivity API directives, JSON values and custom element names
* fixed block icons losing circle, line and polygon shapes and stroke attributes
* fixed InnerBlocks content not keeping `\1`, `$1` and backslashes as written
* fixed Repeater rows not opening with the Enter and Space keys
* fixed Image, File and Gallery controls picking up a file's temporary preview while it is still uploading
* **Pro:**
* added editing of a custom slug namespace in the block card
* added a "Where is my license key?" link next to the license key field
* security fix: Collections, the Posts and Users controls and license activation did not check user permissions, and showed user emails and names to users who cannot list users
* security fix: custom CSS could close the tag it is printed in
* fixed a malformed saved collection breaking the editor for every user

= 4.4.2 - Oct 12, 2026 =

* improved page and editor loading speed on sites with many blocks
* fixed WPML offering block settings such as select values, colors and block IDs for translation when no control of the block is marked **Translate**
* **Pro:**
* improved page loading speed on sites with a few dozen blocks or more, which could take several seconds since Pro 4.1
* fixed a failed plugin update on the Plugins screen holding back the other updates queued after it until the page was reloaded

= 4.4.1 - Aug 31, 2026 =

* changed Lazy Blocks to stay active next to Lazy Blocks Pro instead of being deactivated

= 4.4.0 - Aug 26, 2026 =

* added WordPress 7.1 compatibility
* added filters for extending how a block renders in the editor preview
* improved the Gallery control in the block builder, which now previews its images in a grid
* improved Gallery control loading speed on galleries with many images, fetching image data in one request instead of one per image
* fixed dragging values in a multi-select control inside the editor canvas
* fixed Image, File and Gallery values not being read when written as raw JSON in block markup
* fixed Repeater values not being read when written as a raw array in block markup
* **Pro:**
* added a Rich Text control that edits inline the way a core block does, and rebuilt the wizard presets on it
* fixed the update notice still offering a version already installed

= 4.3.1 - Jun 11, 2026 =

* improved performance by caching prepared `get_blocks()` results within a single request
* fixed Lazy Blocks role capability sync to run once on plugin upgrade instead of on every admin request
* **Pro:**
* fixed SEO frontend preload performance by batching initial block renders in a single request
* fixed code editor syntax highlighting when system dark mode is enabled

= 4.3.0 - May 4, 2026 =

* added compatibility for WordPress 7.0
* added support Groups **Content** and **List** groups for controls in Inspector
* fixed Checkbox with multiple options and **Save in Meta** error
* fixed possible vulnerability - stronger checks on who can change block code (editor, front-end output, and scripts), so permissions are respected even if something tries to update block meta outside the normal editor
* fixed displaying unfinished block drafts with an empty slug
* minor fixes and changes

= 4.2.1 - Feb 4, 2026 =

* fixed context-aware capability check for PHP block rendering (resolves XSS)

= 4.2.0 - Dec 3, 2025 =

* added caching for the get_blocks() function to prevent loading block custom posts on every page load. This fixes the issue with heavy SQL calls on sites using a large number of blocks (20+)
* fixed URL control inside the 'content' placement. Since you asked to keep it working in Content, we restored the control here and now display settings in a Modal - this is a workaround for Gutenberg limitations with URL components inside iframe preview
* fixed required control check and post locking when a block is rendered inside a preview example
* **Pro:**
* added Link control: <https://www.lazyblocks.com/docs/blocks-controls/link/>
* added Token Field control: <https://www.lazyblocks.com/docs/blocks-controls/token-field/>
* added Token Field appearance for Taxonomy control
* fixed incorrect path display for theme template code folder for blocks with custom namespace

= 4.1.1 - Sep 25, 2025 =

* security fix: prevent unauthorized block export access
* added `$content` attribute to `lzb/block_render/output` filters
* **Pro:**
* fixed rendering blocks in widgets screen when Rank Math is active

= 4.1.0 - Aug 18, 2025 =

* !breaking change - in Theme Templates renamed `$context` to `$render_location` to use `$context` for Gutenberg blocks Context feature instead: <https://www.lazyblocks.com/docs/blocks-code/relationships/>
* requires PHP version 8.0 or higher, with version 8.3 and above recommended
* added JS filter for devs: `lzb.registerBlockType.args`
* added PHP filters for devs: `lzb/register_blocks`, `lzb/get_blocks`
* fixed content wrapper controls color inheritance from parent
* fixed losing focus from input fields in the inspector controls when block render preview updated
* fixed URL control rendering in Content - display fallback Text control
* disable possibility to add URL control inside Repeater inserted inside Content
* remove child controls when the repeater control removed
* minor fixes
* **Pro:**
* added support for block relations and context
* improved block content retrieval for SEO plugins to enable accurate analysis and added preload to prevent multiple fetches on editor page load. Learn more -> <https://www.lazyblocks.com/docs/blocks-code/relationships/>

= 4.0.3 - Jul 7, 2025 =

* **Pro:**
* fixed incorrect displaying controls in inspector inside different groups

= 4.0.2 - Jun 26, 2025 =

* fixed displaying block border in editor when used repeater in inspector

= 4.0.1 - Jun 4, 2025 =

* restored `lzb/block_render/allow_wrapper` filter to prevent existing user blocks from breaking, but we now deprecate this hook and display a notice to migrate to the useBlockProps attribute
* **Pro:**
* fixed updater caching issue that sometimes caused Forbidden errors

= 4.0.0 - Jun 2, 2025 =

* deprecated Templates feature. You need to migrate to the WordPress FSE theme and use Template editor natively. Learn more -> [https://wordpress.org/documentation/article/template-editor/](https://wordpress.org/documentation/article/template-editor/). Our implementation will still work for existing sites, but it is deprecated for future use.
* improved Block Builder UI and reworked some option names and placement
* added possibility to control the block wrapper and remove the block border from the editor <https://www.lazyblocks.com/docs/blocks-code/use-block-props/>
* added setup wizard with predefined blocks for quick start your custom blocks <https://www.lazyblocks.com/docs/create-block/#setup-wizard>
* added more Supports options: color, layout, shadow, spacing, dimensions, typography <https://www.lazyblocks.com/docs/create-block/#block-settings>
* added `lzb/register_block_type_data` filter to override block registration data
* removed `lzb/block_render/allow_wrapper` PHP filter, because user can now provide their own wrapper in block code
* rename "Styles" to "Style Variations" to prevent collision with block custom CSS options
* fixed saving Ghost Kit supports settings
* fixed duplicated block IDs after duplicating 2 and more blocks at once
* fixed URL control size in Inspector
* fixed block render if output is '0' string
* fixed block attribute display in the block builder preview
* fixed render context when inside block builder preview
* minor fixes and improvements
* **Pro**
* added possibility to add Styles and Scripts for your block <https://www.lazyblocks.com/docs/blocks-code/styles-scripts/>
* added support for Posts Statuses in Posts control settings
* added support for Meta controls in conditional logic
* added in SEO plugins proper handling of blocks content, which does not have Editor code output but only Frontend
* display options in posts and users controls by default when no search text added
* removed Native Blocks Style feature in favour of use `useBlockProps` attribute
* fixed default value in multiple Posts, Taxonomy and Users controls
* fixed SEO plugins don't count blocks content length
* fixed $wpdb->prepare syntax error in Maria DB

Further changelog entries can be found in the [CHANGELOG.md](https://github.com/nk-crew/lazy-blocks/blob/master/CHANGELOG.md) file.
