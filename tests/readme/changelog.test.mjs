import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import {
	mkdirSync,
	mkdtempSync,
	readFileSync,
	rmSync,
	writeFileSync,
} from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

const cli = fileURLToPath(new URL('./changelog.mjs', import.meta.url));
const link = '[Full history](https://example.com/CHANGELOG.md)';
const before = '=== Example ===\n\nBrief description.\n\n';
const after = `\n\n== FAQ ==\n\n${'word '.repeat(5100).trim()}\n`;
const words = (count) => 'word '.repeat(count).trim();

function fixture(
	t,
	changelog,
	archive = changelog,
	section = '## Changelog ##',
	name = 'readme.txt'
) {
	const cwd = mkdtempSync(join(tmpdir(), 'changelog-test-'));
	t.after(() => rmSync(cwd, { recursive: true, force: true }));
	const readme = `${before}${section}\n\n${changelog}\n\n${link}${after}`;
	const file = join(cwd, name);
	mkdirSync(dirname(file), { recursive: true });
	writeFileSync(file, readme);
	writeFileSync(join(cwd, 'CHANGELOG.md'), `# Changelog\n\n${archive}\n`);

	return {
		readme,
		read: () => readFileSync(file, 'utf8'),
		run: (...args) =>
			spawnSync(process.execPath, [cli, ...args], {
				cwd,
				encoding: 'utf8',
			}),
	};
}

test('WordPress.org accepts 5000 words and rejects 5001', (t) => {
	const atLimit = fixture(
		t,
		`= 1.0.0 =\n\n* ${words(4994).replaceAll(' ', '\u00a0')}`,
		undefined,
		'== Change Log =='
	);
	const overLimit = fixture(
		t,
		`= 1.0.0 =\n\n* ${words(4995).replaceAll(' ', '\u180e')}`
	);
	const pass = atLimit.run();
	const fail = overLimit.run();

	assert.equal(pass.status, 0, pass.stderr);
	assert.match(pass.stdout, /5000\/5000/);
	assert.equal(fail.status, 1);
	assert.match(
		fail.stderr,
		/5001 words exceed the WordPress.org limit of 5000/
	);
	assert.equal(overLimit.read(), overLimit.readme);
});

test('trim retains a small patch and a large recent version and leaves other sections alone', (t) => {
	const patch = '= 2.1.1 =\n\n* Fixed it.';
	const release = `= 2.1.0 =\n\n* ${words(4850)}`;
	const old = `= 2.0.0 =\n\n* ${words(100)}`;
	const example = fixture(t, [patch, release, old].join('\n\n'));
	const lint = example.run();
	assert.equal(lint.status, 1);
	assert.match(lint.stderr, /target of 4950.*pnpm run changelog:trim/);

	const trim = example.run('--trim');
	assert.equal(trim.status, 0, trim.stderr);
	const expected = `${before}## Changelog ##\n\n${patch}\n\n${release}\n\n${link}${after}`;
	assert.equal(example.read(), expected);
	assert.equal(example.run().status, 0);
	assert.equal(example.run('--trim').status, 0);
	assert.equal(example.read(), expected);
});

test('trim keeps an oversized latest release and accepts a fuller archived entry', (t) => {
	const newest = `= 2.0.0 =\n\n* ${words(4960)}`;
	const older = '= 1.0.0 =\n\n* Readme summary.';
	const archive = `${newest}\n\n= 1.0.0 =\n\n* Detailed release notes.`;
	const example = fixture(t, `${newest}\n\n${older}`, archive);
	const trim = example.run('--trim');

	assert.equal(trim.status, 0, trim.stderr);
	assert.match(trim.stdout, /-> 4966 words/);
	assert.equal(
		example.read(),
		`${before}## Changelog ##\n\n${newest}\n\n${link}${after}`
	);
	assert.equal(example.run().status, 0);
});

test('trim refuses to remove a release missing from the archive', (t) => {
	const newest = `= 2.0.0 =\n\n* ${words(4960)}`;
	const example = fixture(
		t,
		`${newest}\n\n= 1.0.0 =\n\n* A full description.`,
		newest
	);
	const result = example.run('--trim');

	assert.equal(result.status, 1);
	assert.match(result.stderr, /complete 1\.0\.0 entry in CHANGELOG\.md/);
	assert.equal(example.read(), example.readme);
});

test('duplicate changelog headings fail instead of undercounting the combined section', (t) => {
	const latest = `= 2.0.0 =\n\n${words(2900)}\n\n${link}`;
	const old = `== Change Log ==\n\n= 1.0.0 =\n\n${words(2500)}`;
	const example = fixture(t, `${latest}\n\n${old}`);
	const result = example.run();

	assert.equal(result.status, 1);
	assert.match(result.stderr, /single Changelog section/);
});

test('trim works on a readme kept in src', (t) => {
	const newest = `= 2.0.0 =\n\n* ${words(4850)}`;
	const example = fixture(
		t,
		`${newest}\n\n= 1.0.0 =\n\n* ${words(100)}`,
		undefined,
		'## Changelog',
		'src/readme.md'
	);
	const trim = example.run('--trim');

	assert.equal(trim.status, 0, trim.stderr);
	assert.equal(
		example.read(),
		`${before}## Changelog\n\n${newest}\n\n${link}${after}`
	);
});
