---
"lazy-blocks": patch
---

Code Editor controls with "Save in Meta" keep the same HTML as post content for authors, contributors and others who may not post unfiltered HTML. When such a person saves a new value, scripts, iframes and other tags that posts do not allow are removed from it, and the control says so before the save. Administrators and editors of a single site see no change. On a network, ask the network administrator to add an embed or a script. A value that a person does not change keeps all its markup, also in Rich Text, Classic Editor and other controls saved in post meta.
