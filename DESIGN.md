# Lazy Blocks design

## Block builder

The active tab underline overlaps the panel's bottom divider. Keep both on the same horizontal edge in the workspace toolbar and the inspector, including when the workspace tabs scroll. The 2 px indicator moves between active tabs with Gutenberg’s 200 ms ease-out timing. Hover fades in over 100 ms. Respect reduced motion. Check both visible pixels in the rendered inspector. An adjacent panel can cover part of the indicator.

Use Gutenberg’s tab component for editor navigation. Keep its typography, colors, hover, and selection transition. Focus rings are visible for keyboard navigation. Keep workspace and inspector header dividers aligned across inspector modes.

Reuse the block inspector’s panel headers and style controls. Inspector options open beside the sidebar on desktop and remain visible in the viewport on narrow screens. Keep field gutters and vertical rhythm consistent inside and outside Advanced. Use a background change for row hover and reserve the focus ring for keyboard focus. Inspector setting rows have one full-width target. Hover and open popovers use the editor accent for both text columns on a transparent background.

The builder has three columns: the list of controls, the workspace and the sidebar. The list is the List View of the block: it holds every control under the place where authors meet it, and it is where controls are found, added, sorted and moved. The sidebar has two tabs. Block holds the settings of the block. Inspector is the sidebar as an author sees it. A selected control replaces both tabs, and its back button carries the name of the tab the user came from. Opening or closing the list never changes the sidebar. Three columns need 1280 px, and below 960 px the list and the settings take turns.

Name a place of a control the same everywhere: in the list, in Placement and in the workspace tabs. The inspector is the default place. Do not promote Content controls: they show in the list and in the workspace only when a block has them, and stay available under the "+" of the workspace.

The tabs of the workspace start at the left edge and stand in the same place on every tab. Only the content below them changes. Code takes the whole canvas without a frame, with its tools in a 44 px row under the tabs. The preview and Content controls stand in a centered column of at most 800 px on the same white ground. The preview shows the block as the WordPress editor does, so its tools are the toolbar of the block: framed, at the left edge of the block and 8 px above it, never a row across the workspace. The size of a device changes the preview and its toolbar, never the code.

Undo covers everything stored with the block, so an action in the builder is undone instead of confirmed. Test values are not stored and are not a part of the history.

Block and control cards share one header component. Edit their titles and descriptions directly in the card. Rows that can be sorted, such as controls, choices and conditions, share one layout: the light dotted `DragHandle` before the fields, joined fields with a visible focus indicator inside the active one, and the `RemoveButton` after them.

Every editor that configures Lazy Blocks controls uses the Block Builder's appender, type picker, rendered control rows, and settings inspector. Share their styles and keyboard interactions. Pass each editor's allowed types, placements, and actions to those components.

Use the shared inspector header for return navigation and the shared control row menu for removal. The header is one row: a back button named after the place it returns to, and the WordPress small close icon. Every add action in a sidebar or settings list is the same dashed `AddButton`. Panels stacked in one place share a single border, as in WordPress. Keep sections on the WordPress 16 px sidebar gutter. Give related fields a consistent gap and remove their inherited bottom margin so consecutive sections do not double that space. Check the same settings in both builders with the narrow sidebar open.

A panel is a control. Add it from the Add control picker and edit its title, icon and placement in the control settings inspector. Every stored panel stays editable. Every builder shows a panel with the WordPress panel header, the same component in the Block Builder and in field groups. Put panel actions in the panel header beside the collapse toggle, or in the sidebar header for a sidebar, without a row of their own. Give each plugin sidebar its own toolbar button and Options menu entry. Preview publication stages with tabs and the real panels only; leave WordPress's own publish controls out of the builder.

Every place that holds panels ends with a dashed Add panel button, so adding a panel never means opening another one. A dashed square "+" at the end of the plugin buttons adds a plugin sidebar, which holds its own controls and panels. Plugin buttons sit before the Settings button, as in the post editor, and sidebars reorder from their header menu.

A notice about the settings of a control or of the block is one full-width strip, the first line of the inspector above the card: 16 px padding and a bottom border, the same in both builders. Do not repeat it inside a panel or a popover, and never put it between two settings. A message about the value of one field stays with that field.

A group of control settings that is longer than one row gets its own collapsible panel after Options & values. A setting with one value, like a code example, is a summary row under Placement. A setting that several control types have, such as Choices, Output format, Multiple or Placeholder, comes from `assets/components/control-settings` with one label and one help text, and Pro takes it from the components store. Required and Default value always show. Another setting that is off by default waits in the panel menu, and picking a switch there turns it on. The default value of a control whose value is not text, such as a color or a date, is picked with the control itself.

The field group builder calls a control a field, in its buttons and its texts.

Field group settings fill the canvas: the title, the post types and the places where fields appear, each opening its sidebar. Keep the sidebars for controls and panels, which already show the fields as authors see them, so the canvas has no preview. Lay the places out like the template grid of the site editor. The picture of a place is a small copy of the post editor with the place in the accent color. Take its lines, corners and buttons from the editor, keep the same base in every picture, and add a shape only when it tells one place from another. The open place has a 2 px accent outline. Opening it tints that part of the sidebar for a moment, and pointing at Post settings or Summary on one side shows it on the other.

Icon settings open the shared icon picker with the WordPress and Lazy Blocks sets. Store the chosen icon's sanitized SVG so it travels with exports.

## Control fields

Every control an author fills in stands in one frame, `assets/components/base-control`, built on the WordPress `BaseControl`: the label looks as WordPress draws it in that version, the help is 12 px and #757575, with 8 px above and below the field and 16 px between fields, in the block sidebar, the content area and field groups alike. The frame owns these gaps, so a control adds no outer margins. It also gives the field its accessible name and ties the help and the error to it. A single field takes those props from the frame, several fields together become a named group, and a WordPress control that draws its own label gets `label: false`.

A message about the value of a field is a `FieldNotice` right under its help, with the same words in a block and in a field group. The required star is `RequiredMark`.

Lazy Blocks Pro takes shared parts from the `lazy-blocks/components` store: `LinkField` for every link, `Select` for a list with search, `CheckboxList`, `SortableList` with `SortableItem` and `DragHandle` for every list that can be sorted, with the mouse and with the keyboard. Add a missing part there instead of copying it. Each control has a script of its own with its own copy of these files, so a counter or a React context in them is not shared between controls. Pass such data as props.

Image, Gallery and File are one `MediaField`: the same upload, drop zone, progress, message and menu, and only the look of a value differs. In a sidebar, a Repeater row or a field group it is one 40 px row, as WordPress shows a picture of a block: a click opens the menu and a cross removes the value. In a wide place, such as the content area, the preview is large and the actions are buttons with text. A gallery with images is the plain grid of thumbnails without a frame. The whole grid is a button that opens the same menu with Edit gallery, Upload more images and Remove. Nothing is available on hover only.

A row of a Repeater shows its drag handle, its title and a menu with Duplicate, Move up, Move down and Remove at all times. Expand all stands at the end of the line with the label, in the `action` of the frame. A list of choices with Multiple is the `Select` with search, and it saves the values in the order of the choices. A color shows its name in the palette or its code, and its opacity when it is see-through.

The formatting toolbar of a Rich Text follows the focus, the same in the block sidebar, a Repeater row, a panel, the content area and a field group. It shows while the focus is in the text, in the toolbar or in anything the toolbar opens, such as a menu, the link popover or the Media Library. It hides once the focus is anywhere else in the editor, the canvas and another field included.

A type whose saved value is not readable by itself, such as a date or an id, gives its text through the `lzb.editor.control.{type}.renderValue` filter.

Use logical properties or a `dir` attribute where a side must not change: the build mirrors `left`, `right` and `direction` in the right-to-left styles.

## WordPress admin

Every Lazy Blocks admin screen outside the editor shows the plugin header with its navigation and notices. The header stays on narrow screens too: its tabs keep one line and scroll sideways, as in the Block Builder, and the WordPress toolbar never covers them.

Heading buttons and search labels of every list screen use sentence case, such as Add block and Search field groups.

WordPress admin lists follow the core list table layout. Use its heading actions, views, search placement, table navigation, and row actions. Place source filters in the same top toolbar as the bulk actions. Lists of definitions that can be switched off share one list table: All, Active and Inactive views, an Inactive label after the title, and Activate and Deactivate bulk actions.

Both halves of a split action should use the same WordPress button component and size. Check icon alignment, the open menu, and keyboard focus at desktop and narrow widths.

Keep admin forms in one native section per task. Use the WordPress Media Library pattern for file selection and size native selects to their options.

Put file imports on the Export / Import screen. Share its file picker, drop zone, file feedback, and submit control across import types. List tables link to the importer through their toolbar.

Block definitions use the standard WordPress editor. Add controls and panels inside its existing canvas, inspector, and toolbar.
