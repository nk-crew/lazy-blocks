---
"lazy-blocks": patch
---

Fixed upgrades from versions before 2.5.0 skipping inactive blocks and templates. Such a block printed its PHP code on the page once it was activated. The upgrade keeps data it cannot read, and the template editor opens an upgraded template with its blocks.
