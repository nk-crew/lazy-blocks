import { execFileSync } from 'node:child_process';
import { mkdtempSync, readdirSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, relative } from 'node:path';

const hasNotes = readdirSync(new URL('.', import.meta.url)).some(
	(name) => name.endsWith('.md') && name !== 'README.md'
);
if (!hasNotes) {
	console.log('## Unreleased');
	process.exit(0);
}

const temp = mkdtempSync(join(tmpdir(), 'changeset-preview-'));

try {
	const output = join(temp, 'status.json');
	const npmCli = join(
		dirname(process.execPath),
		'node_modules/npm/bin/npm-cli.js'
	);
	const [command, ...npmArgs] =
		process.platform === 'win32' ? [process.execPath, npmCli] : ['npm'];
	execFileSync(
		command,
		[
			...npmArgs,
			'exec',
			'--yes',
			'--ignore-scripts',
			'--package=@changesets/cli@2.29.8',
			'--',
			'changeset',
			'status',
			`--output=${relative(process.cwd(), output)}`,
		],
		{ stdio: ['ignore', 'inherit', 'inherit'] }
	);

	const { changesets } = JSON.parse(readFileSync(output, 'utf8'));
	const notes = changesets
		.filter(({ releases }) => releases.length > 0)
		.map(
			({ summary }) => `- ${summary.trim().replace(/\n(?=.)/g, '\n  ')}`
		);

	console.log(['## Unreleased', '', ...notes].join('\n').trimEnd());
} finally {
	rmSync(temp, { recursive: true, force: true });
}
