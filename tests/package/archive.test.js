const assert = require('node:assert/strict');
const { execFile } = require('node:child_process');
const { createServer } = require('node:http');
const { promisify } = require('node:util');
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

test('right-to-left styles are mirrored', () => {
	const styles = (name) => readFileSync(`${stage}/build/${name}.css`, 'utf8');
	assert.notEqual(styles('editor-rtl'), styles('editor'));
});

test('local startup reuses only the active webpack server', async (t) => {
	const cwd = mkdtempSync(join(tmpdir(), 'webpack-restart-'));
	t.after(() => rmSync(cwd, { recursive: true, force: true }));
	mkdirSync(join(cwd, 'build'));
	mkdirSync(join(cwd, 'node_modules'));
	const stamp = join(cwd, 'node_modules/.webpack-watch');
	const script = require.resolve('../../scripts/required-assets.cjs');
	const probe = () =>
		promisify(execFile)(process.execPath, [script], { cwd });
	const server = createServer((request, response) => {
		assert.equal(request.method, 'HEAD');
		assert.equal(request.url, '/runtime.js');
		response.writeHead(204, { 'X-Webpack-Build': 'abc123' });
		response.end();
	});
	await new Promise((resolve) => server.listen(0, '127.0.0.1', resolve));
	t.after(() => server.close());
	const { port } = server.address();
	writeFileSync(stamp, `watch:${port}:abc123`);
	await probe();
	writeFileSync(join(cwd, 'node_modules/.build-inputs'), 'other build');
	writeFileSync(join(cwd, 'build/runtime.js'), 'runtime');
	await probe();
	writeFileSync(stamp, `watch:${port}:def456`);
	await assert.rejects(probe, { code: 1, stderr: '' });
	writeFileSync(stamp, `watch:${port}:abc123`);
	await new Promise((resolve) => server.close(resolve));
	await assert.rejects(probe, { code: 1, stderr: '' });
});
