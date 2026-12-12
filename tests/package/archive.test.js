const assert = require('node:assert/strict');
const { readFileSync, statSync } = require('node:fs');
const { test } = require('node:test');
const AdmZip = require('adm-zip');
const { globSync } = require('glob');

const assets = require('../../scripts/required-assets.cjs');

const plugin = 'lazy-blocks';
const stage = `dist-zip/${plugin}`;
const entries = new AdmZip(`${stage}.zip`)
	.getEntries()
	.filter((entry) => !entry.isDirectory);

test('the release archive matches the staged plugin byte for byte', () => {
	const files = globSync('**/*', { cwd: stage, nodir: true, posix: true })
		.map((file) => `${plugin}/${file}`)
		.sort();
	assert.deepEqual(entries.map((entry) => entry.entryName).sort(), files);
	for (const entry of entries) {
		const staged = readFileSync(`dist-zip/${entry.entryName}`);
		assert(
			entry.getData().equals(staged),
			`Wrong contents in ${entry.entryName}`
		);
	}
});

test('the release includes runtime assets and translations', () => {
	for (const file of [
		...assets,
		'lazy-blocks.php',
		'languages/lazy-blocks.json',
		'languages/lazy-blocks.pot',
	]) {
		assert(statSync(`${stage}/${file}`).size, `Empty ${file}`);
	}
});
