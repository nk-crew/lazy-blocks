# Changelog notes

Add a short English note for each change people will notice. Include it in the
pull request that makes the change. Open a terminal at the repository root and
run:

```sh
npm exec --yes --ignore-scripts --package=@changesets/cli@2.29.8 -- changeset add
```

Select the change type and describe the result for someone using the plugin.
You can also create a uniquely named Markdown file in this directory with the
same format:

```markdown
---
"lazy-blocks": patch
---

Fixed the preview when the source image is missing.
```

To collect all pending notes under an Unreleased heading, run this command
from the repository root with an up-to-date local `master` branch:

```sh
node .changeset/preview.mjs
```

The preview prints Markdown and keeps the notes and version files intact.
Use it as a draft for `CHANGELOG.md` and the WordPress readme.
During the separately approved release, remove the notes included in the
release changelog. Follow the existing WordPress release process for versioning
and publishing.
