---
"lazy-blocks": patch
---

Fixed the `math` helper in Handlebars hiding the whole block when a number is empty or the block divides by zero. An empty number counts as 0, and a division by zero prints nothing.
