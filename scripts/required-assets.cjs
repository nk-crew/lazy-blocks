const { createHash } = require('node:crypto');
const {
	existsSync,
	statSync,
	readFileSync,
	writeFileSync,
} = require('node:fs');
const { globSync } = require('glob');

const assets = [
	'build/block-builder.asset.php',
	'build/block-builder.css',
	'build/block-builder.js',
	'build/controls-vendor.asset.php',
	'build/controls-vendor.js',
	'build/editor.asset.php',
	'build/editor.css',
	'build/editor.js',
];

if (require.main === module) {
	const recording = process.argv[2] === '--record';
	const missing = assets.find(
		(file) => !statSync(file, { throwIfNoEntry: false })?.size
	);
	if (missing && recording) {
		throw new Error(`Missing build output: ${missing}`);
	}
	if (!recording && existsSync('build/runtime.js')) {
		// WordPress uses this file to detect the hot reload server.
		process.exit(0);
	}

	const stamp = 'node_modules/.build-inputs';
	const hash = createHash('sha256');
	for (const file of globSync(
		[
			'package.json',
			'package-lock.json',
			'webpack.config.js',
			'{assets,controls}/**/*.{js,jsx,ts,tsx,json,scss,svg}',
		],
		{
			nodir: true,
			ignore: [
				'**/node_modules/**',
				'**/vendor/**',
				'**/vendors/**',
				'**/build/**',
			],
		}
	).sort()) {
		hash.update(file).update(readFileSync(file));
	}
	const inputs = hash.digest('hex');
	if (recording) {
		writeFileSync(stamp, inputs);
	} else if (
		missing ||
		!existsSync(stamp) ||
		readFileSync(stamp, 'utf8') !== inputs
	) {
		process.exitCode = 1;
	}
}

module.exports = assets;
