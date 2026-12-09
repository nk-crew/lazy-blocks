---
"lazy-blocks": patch
---

Reading the Lazy Blocks collection or an individual definition through `/wp/v2/lazyblocks` requires authentication with the `edit_lazyblocks` capability. Authenticate as a user with that capability to read published definitions. Requests with `context=edit` for one definition can also use an account that can edit that block. Anonymous reads return 401 and users without the required permission receive 403.
