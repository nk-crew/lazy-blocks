const assert = require('node:assert/strict');
const { spawnSync } = require('node:child_process');
const {
	mkdirSync,
	mkdtempSync,
	readFileSync,
	rmSync,
	statSync,
	writeFileSync,
} = require('node:fs');
const { tmpdir } = require('node:os');
const { join } = require('node:path');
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

test('restart after a stopped watcher requires a fresh build', (t) => {
	const cwd = mkdtempSync(join(tmpdir(), 'webpack-restart-'));
	t.after(() => rmSync(cwd, { recursive: true, force: true }));
	mkdirSync(join(cwd, 'build'));
	mkdirSync(join(cwd, 'node_modules'));
	writeFileSync(join(cwd, 'build/runtime.js'), 'runtime');
	const stamp = join(cwd, 'node_modules/.build-inputs');
	const script = require.resolve('../../scripts/required-assets.cjs');
	writeFileSync(stamp, `watch:${process.pid}`);
	const live = spawnSync(process.execPath, [script], { cwd });
	assert.equal(live.status, 0);
	writeFileSync(stamp, `watch:${live.pid}`);
	const stopped = spawnSync(process.execPath, [script], { cwd });
	assert.equal(stopped.stderr.toString(), '');
	assert.equal(stopped.status, 1);
});
