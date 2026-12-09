---
"lazy-blocks": patch
---

The block render REST endpoint returns 400 for invalid requests, 404 for unknown blocks, and 500 for render errors or missing output. Use 401 and 403 for sign-in and permission handling. Read `code` for WordPress request validation errors and `error_code` for render errors.
