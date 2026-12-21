// Generates assets/icons/wordpress.json from an unpacked @wordpress/icons package:
// pnpm pack @wordpress/icons@20.0.0 && tar xzf wordpress-icons-20.0.0.tgz
// node scripts/wordpress-icons.mjs package
import { readFileSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';

const root = process.argv[2];
if (!root) {
	throw new Error('Pass the unpacked @wordpress/icons package directory.');
}

const { version } = JSON.parse(readFileSync(join(root, 'package.json')));
const manifest = JSON.parse(readFileSync(join(root, 'src/manifest.json')));

// Gutenberg keeps stroke icons unfilled with an inline style, which the
// stored icon sanitizer removes. Presentation attributes survive it.
function normalize(svg) {
	const markup = svg.replace(/\s*\n\s*/g, '').trim();
	const stroked = markup.includes('style="fill: none"');
	return markup
		.replace(/^<svg[^>]*>/, (open) =>
			open
				.replace(' style="fill: none"', stroked ? ' fill="none"' : '')
				.replace('<svg', '<svg width="24" height="24"')
		)
		.replace(/<(path|rect|circle)\b(?![^>]*\sfill=)/g, (tag) =>
			stroked ? `${tag} fill="none"` : tag
		);
}

const icons = Object.fromEntries(
	manifest.map(({ slug, filePath }) => [
		slug,
		normalize(readFileSync(join(root, 'src', filePath), 'utf8')),
	])
);

writeFileSync(
	new URL('../assets/icons/wordpress.json', import.meta.url),
	`${JSON.stringify({ version, icons }, null, '\t')}\n`
);
console.log(
	`${Object.keys(icons).length} icons from @wordpress/icons ${version}`
);
