import { execFileSync, execSync } from 'node:child_process';
import { mkdtempSync, readdirSync, readFileSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { basename, join, relative } from 'node:path';

const hasNotes = readdirSync(new URL('.', import.meta.url)).some(
	(name) => name.endsWith('.md') && name !== 'README.md'
);
if (!hasNotes) {
	console.log('## Unreleased');
	process.exit(0);
}

const isWindows = process.platform === 'win32';
const temp = mkdtempSync(
	join(isWindows ? process.cwd() : tmpdir(), 'changeset-preview-')
);

try {
	const output = join(temp, 'status.json');
	const outputPath = isWindows
		? basename(temp) + '/status.json'
		: relative(process.cwd(), output);
	const args = [
		'dlx',
		'--package=@changesets/cli@2.29.8',
		'changeset',
		'status',
		'--output=' + outputPath,
	];
	// pnpm reports its progress on stdout, which carries only the Markdown.
	const options = { stdio: ['ignore', 2, 'inherit'] };
	if (isWindows) {
		// cmd.exe needs the pnpm shim. Every argument is fixed or generated here.
		execSync('pnpm ' + args.join(' '), options);
	} else {
		execFileSync('pnpm', args, options);
	}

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
