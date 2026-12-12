const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { readdirSync, statSync } = require('node:fs');
const { relative, join, sep } = require('node:path');
const { test } = require('node:test');

const assets = require('../../scripts/required-assets.cjs');

const plugin = 'lazy-blocks';
const stage = `dist-zip/${plugin}`;
const zip = `${stage}.zip`;
const entries = execFileSync('unzip', ['-Z1', zip], { encoding: 'utf8' })
	.trimEnd()
	.split(/\r?\n/)
	.filter((name) => !name.endsWith('/'))
	.sort();

test('the release archive matches the staged plugin', () => {
	execFileSync('unzip', ['-tq', zip]);
	const files = readdirSync(stage, { recursive: true, withFileTypes: true })
		.filter((entry) => entry.isFile())
		.map((entry) =>
			relative('dist-zip', join(entry.parentPath, entry.name))
				.split(sep)
				.join('/')
		)
		.sort();
	assert.deepEqual(entries, files);
});

test('the release includes runtime assets and translations', () => {
	const files = new Set(entries);
	for (const file of [
		...assets,
		'lazy-blocks.php',
		'languages/lazy-blocks.json',
		'languages/lazy-blocks.pot',
	]) {
		assert(files.has(`${plugin}/${file}`), `Missing ${file}`);
		assert(statSync(`${stage}/${file}`).size, `Empty ${file}`);
	}
});
