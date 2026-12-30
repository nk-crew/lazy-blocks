---
"lazy-blocks": patch
---

Code Editor fields of field groups keep the same HTML as post content for authors, contributors and others who may not post unfiltered HTML. When such a person saves a new value, scripts, iframes and other tags that posts do not allow are removed from it, and the field says so before the save. Administrators and editors of a single site see no change. On a network, ask the network administrator to add an embed or a script. A value that a person does not change keeps all its markup. Autosaves and revisions of field group values now follow the same rules as the post, so a preview shows what a save would keep.
