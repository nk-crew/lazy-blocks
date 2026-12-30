---
"lazy-blocks": patch
---

The settings of a Password control in the block builder say that its value is saved as plain text in the post, where anyone who can edit the post can read it, so it should not hold real passwords, API keys or other secrets. Saved values do not change.
