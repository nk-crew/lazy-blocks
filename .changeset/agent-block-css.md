---
"lazy-blocks": patch
---

Fixed blocks made by an AI agent coming out without styles. The agent put the CSS in a field that only Lazy Blocks Pro loads, and nothing told it. Now the agent is told to put the CSS in the block output, and an agent asked to fix such a block sees what is wrong with it.
