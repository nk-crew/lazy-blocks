<h1 align="center">
  <a href="https://www.lazyblocks.com/">
    <picture>
      <source media="(prefers-color-scheme: dark)" srcset="https://www.lazyblocks.com/logo-white.svg">
      <img src="https://www.lazyblocks.com/logo.svg" height="40" alt="Lazy Blocks - Custom Blocks Builder">
    </picture>
  </a>
</h1>

<p align="center">
  <a href="https://wordpress.org/plugins/lazy-blocks/"><img alt="WordPress Plugin Version" src="https://img.shields.io/wordpress/plugin/v/lazy-blocks"></a>
  <a href="https://wordpress.org/plugins/lazy-blocks/"><img alt="WordPress Plugin Rating" src="https://img.shields.io/wordpress/plugin/rating/lazy-blocks"></a>
  <a href="https://wordpress.org/plugins/lazy-blocks/"><img alt="WordPress Plugin Downloads" src="https://img.shields.io/wordpress/plugin/dt/lazy-blocks"></a>
  <a href="https://github.com/nk-crew/lazy-blocks/blob/master/LICENSE"><img alt="License" src="https://img.shields.io/github/license/nk-crew/lazy-blocks"></a>
</p>

<p align="center">Build custom blocks for WordPress block editor (Gutenberg) without coding.</p>

<p align="center">
  <a href="https://www.lazyblocks.com/">Website</a> &nbsp; <a href="https://www.lazyblocks.com/docs">Documentation</a> &nbsp; <a href="https://wordpress.org/plugins/lazy-blocks/">WordPress Plugin</a> &nbsp; <a href="https://www.lazyblocks.com/pro/">Pro Version</a>
</p>

## Overview

Lazy Blocks is a WordPress plugin that helps you create custom blocks for the Gutenberg editor without coding. Key features:

- 📝 Visual block builder with drag & drop interface
- 🎛️ Rich set of controls (Text, Image, Gallery, etc.)
- 🔄 Output blocks with PHP, HTML, or theme templates
- ⚡ Extensive filters and actions for developers

## Use with AI agents

Install the [Lazy Blocks skill](skills/lazy-blocks/SKILL.md) for Claude Code, Cursor or Codex from your WordPress project:

```bash
npx skills add nk-crew/lazy-blocks
```

On WordPress 6.9+ with Lazy Blocks 5.0+, an agent connected through the WordPress MCP Adapter can also inspect, create, update and render blocks using the plugin's abilities.

## Development

### Prerequisites

- PHP >= 8.3
- Node.js 22 LTS, at least 22.22.2
- Composer >= 2.0

### Getting Started

Run `pnpm install` and `pnpm run build` in a fresh checkout. Git tracks the sources.
Both `pnpm run zip` and `pnpm run build:prod` regenerate translations and assets, then check the release archive.

### Development Commands

```bash
# Start development with file watcher
pnpm run dev

# Build for development
pnpm run build

# Build for production (with zip file)
pnpm run build:prod
```

### Code Quality

We use automated tools to ensure code quality. Pre-commit and pre-push hooks are configured for:
- PHP CodeSniffer
- ESLint
- Stylelint

```bash
# Linting
pnpm run lint:php    # Check PHP code
pnpm run lint:js     # Check JavaScript code
pnpm run lint:css    # Check CSS code

# Auto-fixing
pnpm run format:php  # Fix PHP code
pnpm run format:js   # Fix JavaScript code
pnpm run format:css  # Fix CSS code
```

### Testing

We use WordPress's official testing environment powered by Docker and wp-env.

1. [Install Docker](https://www.docker.com/) on your machine
2. Start the server:
   ```bash
   pnpm run env:start
   ```
3. Run tests:
   ```bash
   # End-to-end tests (Playwright)
   pnpm run test:e2e

   # PHP Unit tests
   pnpm run test:unit:php
   ```

## License

This project is licensed under the GPL-2.0-or-later License - see the [LICENSE](LICENSE.txt) file for details.

## Changelog notes

See [Changelog notes](.changeset/README.md) for adding and previewing notes for future releases.
