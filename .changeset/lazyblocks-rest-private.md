---
"lazy-blocks": patch
---

Reading the Lazy Blocks collection or an individual definition through `/wp/v2/lazyblocks` requires authentication with the `edit_lazyblocks` capability. Authenticate as a user with that capability to read published definitions. Anonymous reads return 401 and users without the capability receive 403.
