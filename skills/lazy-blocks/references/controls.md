# Controls

The table covers the built-in controls in `controls/`. Use the live `lazy-blocks/list-controls` response for controls added by other plugins or newer releases.

| Type | Key settings | Attribute and template value |
| --- | --- | --- |
| `text` | `placeholder`, `characters_limit` | String. |
| `textarea` | `placeholder`, `characters_limit` | Multiline string. |
| `email` | `placeholder`, `characters_limit` | Email address string. |
| `url` | `placement` (`content` or `inspector`) | A URL string, including relative URLs. In content the editor opens the link picker in a modal. |
| `password` | `placeholder`, `characters_limit` | Plain string stored in post content by default. Use for password-style input only. |
| `rich_text` | Standard label, help and placement | HTML string. |
| `classic_editor` | Standard label, help and placement | HTML string. The plugin resolves auto-embeds before rendering. |
| `code_editor` | Standard label, help and placement | Code as a string. Render or escape it according to the purpose of the block. |
| `number` | `min`, `max`, `step`, `placeholder` | Number, including decimals. |
| `range` | `min`, `max`, `step` | Number. |
| `toggle` | `checked`, `alongside_text` | Boolean. |
| `checkbox` | `checked`, `alongside_text`, `multiple`, `choices`, `output_format` | Boolean for a single checkbox, array of choice values for multiple. |
| `radio` | `choices`, `allow_null`, `output_format` | Selected choice value string. |
| `select` | `choices`, `allow_null`, `multiple`, `output_format` | Selected choice value string or array of strings for multiple. |
| `color` | `alpha`, `palette`, `alongside_text`, `output_format` | Color string. With `output_format: "array"` the template receives `{color, slug}`. |
| `date_time` | `date_time_picker` (`date_time`, `date` or `time`) | Date/time string from the WordPress picker. |
| `image` | `insert_from_url`, `preview_size` | Image object, e.g. `{"url":"https://example.org/photo.jpg","alt":"Portrait"}`. Attachment objects can include `id`, `sizes`, `caption` and other media data. |
| `gallery` | `preview_rows`, `preview_columns` | Array of image objects. |
| `file` | `allowed_mime_types` | Media object with `url` and, for an attachment, `id`. |
| `repeater` | `rows_min`, `rows_max`, `rows_label`, `rows_add_button_label`, `rows_collapsible`, `rows_collapsed` | Array of row objects, keyed by child control name. |
| `inner_blocks` | Content placement, one per block, top level | WordPress stores nested blocks as inner content. Render them with `<InnerBlocks />`. The control's named render attribute is also populated with the rendered inner HTML. |
| `undefined` | Internal placeholder | String fallback for an unresolved control. Use a registered type for new definitions. |

## Shapes that matter in code

- Give choices as a list of objects such as `[{"value":"warning","label":"Warning"}]`. Use `"multiple": "true"` for multiple Select or Checkbox. A multi-choice control's definition default is a comma-separated string. For Radio, Select and multiple Checkbox, `output_format: "label"` resolves values to labels. `"array"` resolves each to a `{value, label}` object at render time. Pass the original values in the block comment or render request.
- A repeater keeps its children alongside the repeater in the definition. For example, if the repeater ID is `people_control` and its name is `people`, define a text control with `"name":"person","child_of":"people_control"`. Pass `{"people":[{"person":"Morgan"}]}` and render with `{{#each people}}<p>{{person}}</p>{{/each}}`. The editor stores media and repeater values as URI-encoded JSON strings. The registered attributes also accept the raw object or array in authored block comments. Templates receive decoded PHP arrays or Handlebars collections.
- Avoid control names reserved by block attributes, including `lazyblock`, `className`, `anchor`, `blockId` and `blockUniqueClass`. Required settings and placement are control-specific. For example, repeater and Inner Blocks controls cannot be nested in a repeater.
