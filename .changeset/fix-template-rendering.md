---
"lazy-blocks": patch
---

Show block editors the expected file when a theme template is missing. Fix ellipses and escaping in the Handlebars truncate helper, and use the saved alt text for images inserted from a URL. PHP previews follow the same permission setting as block saves.

Double braces escape the output of the Handlebars truncate helper. If your template passed formatted HTML to truncate, check how the result displays before updating.
