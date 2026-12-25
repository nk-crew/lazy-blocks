# Custom Block Builder and Custom Fields - Lazy Blocks

* Contributors: nko
* Tags: custom fields, custom blocks, gutenberg, blocks, post meta
* Donate link: https://www.lazyblocks.com/pro/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=donate
* Requires at least: 6.4
* Tested up to: 7.2
* Requires PHP: 8.3
* Stable tag: 5.1.0
* License: GPLv2 or later
* License URI: <http://www.gnu.org/licenses/gpl-2.0.html>

Create custom blocks and custom fields for Gutenberg in a visual builder. Write block output in HTML or PHP, and save field values in post meta.

## Description

[**Lazy Blocks**](https://www.lazyblocks.com/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=head) is a visual builder for custom blocks and custom fields in the WordPress block editor (Gutenberg). Build a block from ready-made controls and write its output in HTML or PHP. Add fields to posts, pages and custom post types, and read their values in your theme. The free plugin does both.

[Official Site](https://www.lazyblocks.com/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=head) | [Documentation](https://www.lazyblocks.com/docs?utm_source=wordpress.org&utm_medium=readme&utm_campaign=head) | [GitHub](https://github.com/nk-crew/lazy-blocks)

### 🧱 Custom Blocks

Build a block in three steps, with a live preview as you go:

**1. Configure the Block** <br> Give your block a name, an icon and a category.

**2. Add Controls** <br> Add the controls authors fill in, such as text, an image or a repeater.

**3. Write the Output Code** <br> Write the block output in HTML with Handlebars or in PHP.

### 📝 Custom Fields

Use a field group when a value belongs to the whole post, such as the cooking time of a recipe or the date of an event:

**1. Create a Field Group** <br> Choose the post types that get the fields.

**2. Add Fields** <br> Pick from 18 field types and choose where authors see each field, such as a panel in the post settings or a sidebar of its own.

**3. Use the Values** <br> Each value is saved in post meta. Read it in your theme with `get_post_meta()` or query posts by it with `WP_Query`.

[WordPress custom fields](https://www.lazyblocks.com/wordpress-custom-fields/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=custom_fields) | [How to add custom fields to posts](https://www.lazyblocks.com/docs/create-field-group-lrdwv?utm_source=wordpress.org&utm_medium=readme&utm_campaign=custom_fields)

### ✨ New in Lazy Blocks 5

* **Field groups** - Custom fields for posts, pages and custom post types, without a block
* **Blocks as files** - Keep a block in your theme or plugin, edit it in the same builder and track it in Git
* **New block builder** - It opens on a live preview of the block, with the settings in the sidebar as in the post editor
* **AI agents** - Claude Code, Cursor and other agents can build blocks and field groups on your site through the WordPress [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) plugin (WordPress 6.9+), or write them as files with the [Lazy Blocks skill](https://www.lazyblocks.com/docs/ai-coding-agent-auqzs?utm_source=wordpress.org&utm_medium=readme&utm_campaign=ai_skill)

### 🌟 Features

* Custom blocks
  * 20 controls, shown in the block content, in the inspector, or in both
  * Output as custom PHP, as custom HTML + Handlebars, or from template files in your theme folder
  * Blocks stored in the database or as files in a theme or plugin
  * Control values can be saved in post meta
  * Export as ZIP, JSON or PHP, import from ZIP or JSON
* Custom fields
  * 18 field types for posts, pages and custom post types
  * Required fields that authors have to fill in before they publish
  * Values available in the REST API
  * Field groups registered from PHP in a theme or plugin
  * Export as JSON or PHP, import from JSON

### 🔥 Controls and Field Types

Blocks and field groups use the same controls. Field groups support every built-in one except Password and Repeater:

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

Lazy Blocks is built by developers, for developers. Keep block templates in your theme, register blocks and field groups from PHP, and change how blocks are registered and rendered with PHP filters and actions.

For anything more complex than a simple block or field group, [read our extensive documentation](https://www.lazyblocks.com/docs?utm_source=wordpress.org&utm_medium=readme&utm_campaign=developers).

See the [Lazy Blocks 5.0 integration upgrade guide](https://github.com/nk-crew/lazy-blocks/blob/master/docs/upgrade-5.0.md) for legacy hooks and block exports.

**Lazy Blocks 5.0:** Use the WordPress `block_categories_all` filter to add or rename categories in the Lazy Blocks list.

### 🔥 Lazy Blocks Pro

> The Lazy Blocks plugin is also available in a professional version which includes more controls and features! [**Learn more about Lazy Blocks Pro**](https://www.lazyblocks.com/pro/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=pro)
>
> In order to maintain the free version of the plugin on an ongoing basis, and to provide quick and effective support for free, we offer a Pro version of the plugin. The Pro version allows you to:

* **Additional Controls**
The first six also work in field groups.

  * **Posts** - Search and select posts based on post type or taxonomy
  * **Taxonomy** - Search and select categories, tags and any other custom taxonomies
  * **Users** - Search and select users based on user roles
  * **Link** - Select a link with its title and target
  * **Token Field** - Select several values from a list of suggestions
  * **Units** - Advanced number input with possibility to select any CSS unit
  * **Message** - Display a helpful message between controls

* **Code Editor languages**
Choose the syntax highlighting language for the Code Editor control.

* **Conditional Logic**
Show a block control or a custom field only when other controls have the values you set. In a field group, a condition can also check the categories, tags and other terms of the post.

* **Styles & Scripts**
Add custom CSS and JavaScript to your blocks. Define styles for editor and frontend, and script for interactive frontend functionality. Assets are automatically loaded only when needed for optimal performance.

* **Panels and Dividers**
The Panels and Dividers provides a way to structure controls into groups. It assists in better organizing the block panel UI.

* **Blocks Preloading**
Display blocks preview immediately once the page editor loaded.

* **SEO Enhancements**
Additional support for content analysis in Rank Math and Yoast SEO plugins.

[**See everything in Lazy Blocks Pro**](https://www.lazyblocks.com/pro/?utm_source=wordpress.org&utm_medium=readme&utm_campaign=pro)

## Installation

### Automatic installation

Automatic installation is the easiest option as WordPress handles the file transfers itself and you don’t need to leave your web browser. To do an automatic install of Lazy Blocks, log in to your WordPress dashboard, navigate to the Plugins menu and click Add New.

In the search field type “Lazy Blocks” and click Search Plugins. Once you’ve found our plugin you can view details about it such as the point release, rating and description. Most importantly of course, you can install it by simply clicking “Install Now”.

### Manual installation

The manual installation method involves downloading our Lazy Blocks plugin and uploading it to your webserver via your favourite FTP application. The WordPress codex contains [instructions on how to do this here](https://codex.wordpress.org/Managing_Plugins#Manual_Plugin_Installation).

## Frequently Asked Questions

= Are custom fields part of the free plugin? =

Yes. The free plugin has field groups with 18 field types. Lazy Blocks Pro adds six more and conditional logic.

= Should I use a custom field or a block control? =

Use a custom field for a value of the whole post, such as a price or an event date. It stays when you delete a block. Use a block control for a value of one block, such as a card title or a button link. A block control can save its value in post meta too.

= Do custom fields work with custom post types? =

Yes, if the post type uses the block editor. Register it with `show_in_rest` set to `true`, and with `editor` and `custom-fields` in `supports`. If something is missing, the field group editor tells you.

= Can a field group have a repeater or an options page? =

No. For repeating rows, use the Repeater control in a custom block. Options pages are not supported.

= Do I need to know React? =

No. You write the output of a block in HTML or PHP, and a field group needs no code until you show its values in your theme.

## Screenshots

1. Block builder with a live preview of the block
2. Custom fields in the post editor
3. Field group with its post types, fields and their places in the editor
4. Custom block on a page, with its settings in the sidebar
5. Controls you can add to a block

## Migrating legacy block definitions and post templates

To migrate the legacy Inner Blocks control, keep the block slug and add `<InnerBlocks />` to the PHP, Handlebars, or theme template where the children should appear. Then remove the old control. Move any logic that reads the old PHP attribute or passes its value to a Handlebars helper by hand. Carry over any label and wrapper CSS you need. WordPress stores the nested blocks in the post, so you can keep the existing post content.

For the initial blocks of new posts, export the legacy template and use its `blocks` as the WordPress `template` argument. Keep `template_lock` and any required `custom-fields` support. Set these arguments through `register_post_type_args` for an existing post type or in your own `register_post_type()` call. Copy the exported blocks in order, including their attributes and nesting. On a staging site, disable the legacy definition and check the initial blocks and editing restrictions on a new post before updating the live site. For a page layout in a block theme, use the Site Editor.

## Upgrade Notice

= 5.1.0 =

A post can no longer be saved while a required Image, Gallery or File control is empty. Updating from 4.x? Back up your site first and test custom Lazy Blocks code on a staging copy. In Lazy Blocks Pro, editing Pro settings needs an active license.

= 5.0.0 =

Major release. Back up your site first. If your Handlebars code uses truncate, or your theme or plugins have custom code for Lazy Blocks, test on a staging copy. In Lazy Blocks Pro, editing Pro settings needs an active license. Your blocks keep working without one.

## Changelog

**[See the full, up-to-date changelog](https://www.lazyblocks.com/docs/updates?utm_source=wordpress.org&utm_medium=readme&utm_campaign=changelog)**

= 5.1.0 - Dec 17, 2026 =

* improved all controls: they share one look in blocks and in field groups, with the same labels, spacing, help and error messages
* improved Image, Gallery and File controls: each is a compact field, and everything you can do with it is in one menu, which also works with the keyboard and on touch screens. The field shows that a file is uploading and says why a file was refused
* improved Repeater control: each row has a menu with **Duplicate**, **Move up**, **Move down** and **Remove**, and you can sort rows with the keyboard
* improved Select control with **Multiple**: it is a list with search, where one click adds a choice
* improved Color Picker control: it shows the name or the code of the color, and its opacity
* improved the settings of controls: the same setting looks and reads the same in every control type. You pick the default value of Color Picker and Date Time Picker controls instead of typing it
* improved field groups after a post is published: dates and formatted text are easy to read
* improved the **Blocks** list: when two blocks share a slug, it says which one is active
* improved `editor.php` and `editor.html` in the block builder: a new editor file starts with the code of the block
* improved the errors of ZIP export and import: they name the block or the file. Files that macOS adds to an archive are skipped
* changed required controls: a post cannot be saved while a required Image, Gallery or File control is empty, or while a required control has only spaces. This includes posts published before: if a block has an empty required image, fill it in before you save the post. Your own controls that save a list or an object follow the same rule. [Required controls](https://www.lazyblocks.com/docs/control-settings-r9kd8)
* changed blocks with more than one `<InnerBlocks />` in the output: only the first one prints the nested blocks. Before, the page showed them twice. The editor shows a message in place of the others. [Nested blocks](https://www.lazyblocks.com/docs/inner-blocks-7qjk6)
* added the `lzb.editor.control.{type}.renderValue` filter, which changes how a field group shows a saved value that cannot be edited
* fixed a block that was just added being saved with a wrong Email or an empty required control. Saving is off until you correct it, and a click on the save button shows the reason
* fixed errors in a theme template file, a render callback or a filter of the block output stopping the whole page and the post editor. Users who can edit blocks see the error, and visitors see the rest of the page
* fixed errors in the PHP files of a block stored in a theme or plugin not being shown to administrators
* fixed the saved values of Select and Checkbox controls after **Multiple** is turned on or off, also when they are saved in post meta
* fixed Select and Radio controls not showing a saved option that was removed from the choices
* fixed an empty value in the list of Select control with **Multiple** and **Allow null**
* fixed Gallery control keeping only one of several images uploaded at once on WordPress 7
* fixed posts with a field group that could not be saved after you upload an image to its Image or Gallery field
* fixed field groups deleting a mistyped Email when the post is saved, and not explaining a wrong Email or Number
* fixed required Rich Text and Classic Editor fields of a field group refusing a value with only an image
* fixed the formatting toolbar of Rich Text control: the settings sidebar covered it, and field groups did not have it
* fixed URL control being cut off in field groups and in **Test values**, and not updating after you remove the link in a field group, or undo that in a block
* fixed the area for nested blocks disappearing when you select a block whose **Preview in editor** is **Only when not selected**
* fixed the `wp_get_attachment_image` Handlebars helper printing the attributes as the alt text of images inserted from a URL
* fixed **Move to Theme…** for a block whose template is already in that theme. When other files are in the way, the message names them
* fixed bulk actions in the **Blocks** list ending on an error page when a theme or plugin block is selected
* fixed the block builder crashing on WordPress 6.3 to 6.9 when **Content controls** opens, and opening broken on WordPress 6.6
* fixed the plugin header, which was hidden on phones and missing on the **Templates** screen
* fixed the plugin screens and editors in right-to-left languages
* fixed the plugin activating from an uploaded ZIP on WordPress older than 6.2 or PHP older than 8.3
* **Pro:**
* improved Pro controls: they share the look, the labels and the messages of the other controls, and Posts control groups its choices by the name of the post type
* improved sorting: conditions, and the items picked in Posts, Taxonomy and Users controls, can be moved with the keyboard
* improved field groups after a post is published: they show post titles, term names and user names instead of IDs
* changed Panel control with conditional logic: when a condition hides the panel, its controls hide too. Their values stay saved, and a required control in a hidden panel does not stop a post from being saved. [Conditional logic](https://www.lazyblocks.com/docs/conditional-logic-5cuy4)
* changed required Posts, Taxonomy and Users controls with **Multiple**, and required Units control: a post cannot be saved while nothing is selected, or while Units has no number. Posts published before need this too the next time you edit them
* fixed the "Has any value" and "Has no value" conditions for Link control, and for Number and Date Time Picker controls that were cleared
* fixed conditions that check the style or the CSS class of a block: they passed on a block without a chosen style or without a class. A block without a chosen style counts as having the default one
* fixed the saved values of Posts, Taxonomy, Users and Token Field controls after **Multiple** is turned on or off, also when a child block reads them from its parent
* fixed Taxonomy control losing terms with a number as the slug after the output format is changed from a slug to an object
* fixed the code example of Link control, which printed only the address. It prints the whole link with its text and settings
* fixed Link control not updating after you remove the link in a field group, or undo that in a block
* fixed the block builder crashing on WordPress 6.2 to 6.4 when the settings of Posts control open
* fixed the missing language setting and highlighting of Code Editor control on WordPress 6.2 to 6.5

= 5.0.3 - Dec 11, 2026 =

* fixed blocks made by an AI agent coming out without styles in the free version: the agent saved the CSS where only Lazy Blocks Pro loads it. Now it puts the CSS in the output code of the block. If you already have such a block, ask the agent to fix its styles. [Build blocks with an AI agent](https://www.lazyblocks.com/docs/ai-agent-build-vimjo)

= 5.0.2 - Dec 11, 2026 =

* updated the WordPress.org listing to explain custom fields alongside custom blocks, with a new banner and screenshots

= 5.0.0 - Dec 10, 2026 =

* added field groups: your own fields for posts, pages and custom post types, without a block. Authors fill them in the post editor, and each value is saved in post meta. [Add custom fields to posts](https://www.lazyblocks.com/docs/create-field-group-lrdwv)
* added blocks stored as files in your theme or plugin. The **Blocks** list shows them next to the blocks of your site, and you edit them in the same block builder. You can move a block to your theme, and the pages that use it keep it. [Where blocks are stored](https://www.lazyblocks.com/docs/block-storage-32nn1)
* added ZIP export with the settings and the code of each block as separate files. When you import it, you choose between your site and your theme. JSON files from version 4 still import. [Export and import](https://www.lazyblocks.com/docs/export-import-9u7sf)
* added more tools for AI agents on WordPress 6.9+, which connect through the official MCP Adapter plugin: find, create, preview and trash blocks, build field groups, and fill in the fields of posts. [Build blocks with an AI agent](https://www.lazyblocks.com/docs/ai-agent-build-vimjo)
* added a skill that teaches coding agents, such as Claude Code, Cursor and Codex, to write blocks and field groups as files. [Use the Lazy Blocks skill](https://www.lazyblocks.com/docs/ai-coding-agent-auqzs)
* added a JSON schema, so your code editor can complete and check the definition of a block. [Block definition schema](https://www.lazyblocks.com/docs/developers/definition-schema-j3igm)
* added a "Created by AI agent" label to the **Blocks** list
* added block builder warnings about reserved and duplicate control names, a new slug for a published block, and code that your account cannot save
* added the `lzb/block_data_before_write` filter, which changes the settings of a block before they are saved
* added the `lzb/include_within/allow` filter, which keeps the asset URLs of the active plugin when another copy is loaded
* redesigned the block builder: it opens on a preview of the block, the settings are in the sidebar as in the post editor, and one **+** menu adds editor files and content controls. [The block builder](https://www.lazyblocks.com/docs/block-builder-qji33)
* improved JSON import: the message names the block setting that is wrong, and a file with nothing to import is reported
* changed the `truncate` Handlebars helper: it adds three dots to the text it cuts, and two braces print HTML in that text as plain text. If you pass formatted HTML to it, check how your block looks. [Handlebars helpers](https://www.lazyblocks.com/docs/handlebars-helpers-ucj5w)
* changed controls with **Save in post meta**: the page shows the value saved in post meta, even when the block still holds an older one
* changed JSON import: a block is not imported when an active block already uses its name, and a message says so. Before, a second block with the same name was added
* changed the abilities that create and update blocks: saving the code of a block needs a user with the `unfiltered_html` permission. Others now get an error, where the code was left out before without a message
* changed the `lazy-blocks/update-block` ability to run with a `POST` request over the REST API
* changed reading block definitions at `/wp/v2/lazyblocks` in the REST API, the list and a single one: it needs a user who can edit Lazy Blocks
* changed the REST API errors of block rendering: `400` for a wrong request, `404` for an unknown block and `500` when the block fails to render, instead of `401` for all of them
* deprecated several hooks, functions and export keys. They still work. With `WP_DEBUG` on, PHP ones leave a message in the debug log, and JavaScript ones leave it in the browser console. [Update your code for Lazy Blocks 5](https://www.lazyblocks.com/docs/developers/update-code-5-jbfr0)
* removed the legacy Inner Blocks control from the list of control types. Blocks that have it keep working. [Replace the Inner Blocks control](https://www.lazyblocks.com/docs/legacy-inner-blocks-control-h1kun)
* removed **Add New** from the legacy **Templates** screens. Your templates keep working, and you can still edit, import and export them. [Move Templates to WordPress templates](https://www.lazyblocks.com/docs/legacy-templates-1bgaa)
* security fix: Password values saved in post meta are available through the REST API only to users who can edit the post. If you saved a password this way on a public post, change it
* fixed editing a post deleting the values of controls whose plugin is not active, such as Lazy Blocks Pro. These controls now say that their type is unavailable, in the block builder and in the post editor
* fixed an error in the PHP code saved in the block builder breaking the rest of the page and the post editor. An error in a theme template file still stops the page
* fixed hidden required controls preventing a post from being saved
* fixed missing checks of optional Email, Number and Range controls that are filled in, except numbers saved in post meta
* fixed the minimum and maximum of Number and Range controls ignoring decimals
* fixed Color Picker: clearing the color did not clear its post meta, and colors added in the Site Editor had no slug in the block output
* fixed blocks with a URL control crashing in the post editor on WordPress 6.2 to 6.7
* fixed the URL control showing an "Open in new tab" option that was never saved
* fixed Select without a placeholder for an empty value, and Radio that could not be cleared when an empty value is allowed
* fixed a saved Checkbox option that could not be unchecked after it was removed from the choices
* fixed Repeater closing every open row when you close one
* fixed JSON import losing styles, scripts, post type rules and custom namespaces, and inactive blocks missing from JSON export
* fixed PHP export changing the template code of a block
* fixed a duplicated block losing the namespace of the original and getting an unrelated slug. The copy of `my-block` is now `my-block-2`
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
* changed license rules: Pro settings need an active license. Without one, they become read-only after 14 days, or 14 days after the license expired. A refunded or disabled license has no 14 days. Your blocks keep working on the site, and nothing is deleted. [What happens when your license is not active](https://www.lazyblocks.com/docs/license-not-active-1i9tz)
* changed Taxonomy control with object output: with nothing selected, it returns no terms. It returned terms nobody had selected before, so check blocks that rely on that
* security fix: text that a block prints as plain text stays plain text in the previews that load with the post editor, also released in Pro 4.6.2
* fixed Link control not saving its value to post meta
* fixed Taxonomy and Users controls ignoring the order of the selected items, and the output of Posts, Taxonomy and Users controls when a selected item no longer exists
* fixed blocks exported as PHP losing their relationships with other blocks
* fixed Posts control with object output returning nothing for public posts of a type that is excluded from search
* fixed a PHP error when a second, updated copy of Lazy Blocks Pro is loaded from a theme or plugin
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

Further changelog entries can be found in the [CHANGELOG.md](https://github.com/nk-crew/lazy-blocks/blob/master/CHANGELOG.md) file.
