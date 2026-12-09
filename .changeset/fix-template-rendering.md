---
"lazy-blocks": patch
---

Show block editors the expected file when a theme template is missing. Fix ellipses and escaping in the Handlebars truncate helper, and use the saved alt text for images inserted from a URL. PHP previews follow the same permission setting as block saves.

Double braces escape the output of the Handlebars truncate helper. If your template passed formatted HTML to truncate, check how the result displays before updating.

An error in saved inline PHP leaves the rest of the page and post editor available. Empty dates no longer display today, and frontend REST previews use the registered block wrapper.

Block output uses saved post meta in preference to older values in the block when Save in post meta is enabled.
