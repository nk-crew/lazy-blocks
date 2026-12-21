import { existsSync, readFileSync, writeFileSync } from 'node:fs';

const target = 4950;
const directoryLimit = 5000;
const file = existsSync('src/readme.md') ? 'src/readme.md' : 'readme.txt';
const sectionHeading = /^[ \t]*(?:==[^\r\n]*|##(?!#)[^\r\n]+)/gm;
const releaseHeading =
	/^=[ \t]+(\d+(?:\.\d+)+(?:-[\w.-]+)?)(?=[ \t=])[^\r\n]*$/gm;

function changelogSection(readme) {
	const headings = [...readme.matchAll(sectionHeading)];
	const changelogs = headings.filter(([heading]) => {
		const name = heading.replace(/^[#= \t]+|[#= \t]+$/g, '').toLowerCase();
		return name === 'changelog' || name === 'change log';
	});

	if (changelogs.length === 0) {
		throw new Error('Add a Changelog section with a link to CHANGELOG.md.');
	}

	if (changelogs.length > 1) {
		throw new Error(
			'Combine the release notes into a single Changelog section.'
		);
	}

	const [heading] = changelogs;
	const index = headings.indexOf(heading);
	const start = heading.index + heading[0].length;
	const end = headings[index + 1]?.index ?? readme.length;

	return { start, end, body: readme.slice(start, end) };
}

function wordCount(body) {
	const text = body.replace(/^[\0\t\n\v\r ]+|[\0\t\n\v\r ]+$/g, '');
	// WordPress.org counts the Markdown source with PHP's Unicode whitespace split.
	return text === ''
		? 0
		: Math.ceil(text.split(/([\t-\r\u0085\u180e\p{Z}]+)/u).length / 2);
}

function releases(body) {
	return [...body.matchAll(releaseHeading)].map((match) => ({
		version: match[1],
		start: match.index,
	}));
}

function trimChangelog(body) {
	const link = body.trimEnd().split('\n').at(-1);
	if (!/\]\(https:\/\/[^)\r\n]+\/CHANGELOG\.md\)/i.test(link)) {
		throw new Error(
			'End the Changelog section with a link to the full CHANGELOG.md.'
		);
	}

	const linkStart = body.lastIndexOf(link);
	const entries = releases(body.slice(0, linkStart));
	if (entries.length === 0) {
		throw new Error('Add a release heading such as "= 1.0.0 =".');
	}

	const footer = body.slice(linkStart);
	let kept = entries.length;
	let trimmed = body;
	while (kept > 1 && wordCount(trimmed) > target) {
		kept -= 1;
		trimmed = body.slice(0, entries[kept].start) + footer;
	}

	return { trimmed, removed: entries.slice(kept) };
}

function verifyArchive(removed) {
	const archive = readFileSync('CHANGELOG.md', 'utf8');
	const archivedVersions = new Set(
		releases(archive).map(({ version }) => version)
	);

	for (const { version } of removed) {
		if (!archivedVersions.has(version)) {
			throw new Error(
				`Preserve the complete ${version} entry in CHANGELOG.md before trimming it.`
			);
		}
	}
}

try {
	const trim = process.argv[2] === '--trim';
	const readme = readFileSync(file, 'utf8');
	const { start, end, body } = changelogSection(readme);
	const { trimmed, removed } = trimChangelog(body);
	const count = wordCount(body);
	const trimmedCount = wordCount(trimmed);

	if (trimmedCount > directoryLimit) {
		throw new Error(
			`${trimmedCount} words exceed the WordPress.org limit of ${directoryLimit}. Shorten the latest entry in the readme and keep its full notes in CHANGELOG.md.`
		);
	}

	if (!trim && removed.length > 0) {
		throw new Error(
			`${count} words exceed the ${count > directoryLimit ? `WordPress.org limit of ${directoryLimit}` : `target of ${target}`}. Run pnpm run changelog:trim.`
		);
	}

	if (trim && removed.length > 0) {
		verifyArchive(removed);
		writeFileSync(
			file,
			readme.slice(0, start) + trimmed + readme.slice(end)
		);
		console.log(
			`${file} Changelog: ${count} -> ${trimmedCount} words. See CHANGELOG.md for older releases.`
		);
	} else {
		console.log(
			`${file} Changelog: ${count}/${directoryLimit} words (target ${target}).`
		);
	}
} catch (error) {
	console.error(`${file} Changelog: ${error.message}`);
	process.exitCode = 1;
}
