# Lazy Blocks design

## Block builder

The active tab underline overlaps the panel's bottom divider. Keep both on the same horizontal edge in the workspace toolbar and the inspector, including when the workspace tabs scroll. The 2 px indicator moves between active tabs with Gutenberg’s 200 ms ease-out timing. Hover fades in over 100 ms. Respect reduced motion.

Use Gutenberg’s tab component for editor navigation. Keep its typography, colors, hover, and selection transition. Focus rings are visible for keyboard navigation. Keep workspace and inspector header dividers aligned across inspector modes.

Reuse the block inspector’s panel headers and style controls. Inspector options open beside the sidebar on desktop and remain visible in the viewport on narrow screens. Keep field gutters and vertical rhythm consistent inside and outside Advanced. Use a background change for row hover and reserve the focus ring for keyboard focus.
