---
"lazy-blocks": patch
---

Fixed a request to `update-block-data` with only some settings of a block erasing all the others, code and controls included. A setting missing from the request now keeps its value, and an empty value clears it. The value `0` is saved, and a value with a backslash can be cleared.
