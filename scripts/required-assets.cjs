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

async function checkBuild() {
	const recording = process.argv[2] === '--record';
	const missing = assets.find(
		(file) => !statSync(file, { throwIfNoEntry: false })?.size
	);
	if (missing && recording) {
		throw new Error(`Missing build output: ${missing}`);
	}

	const stamp = 'node_modules/.build-inputs';
	const previous = existsSync(stamp) ? readFileSync(stamp, 'utf8') : '';
	// Requesting the runtime waits for webpack's first compilation. Another checkout can reuse its port.
	const marker = 'node_modules/.webpack-watch';
	if (!recording && existsSync(marker)) {
		const watch = /^watch:(\d+):([a-f0-9-]+)$/.exec(
			readFileSync(marker, 'utf8')
		);
		if (watch) {
			const [, port, id] = watch;
			try {
				const response = await fetch(
					`http://localhost:${port}/runtime.js`,
					{
						method: 'HEAD',
						redirect: 'error',
					}
				);
				if (
					response.ok &&
					response.headers.get('X-Webpack-Build') === id
				)
					return;
			} catch {
				// The dev server has stopped.
			}
		}
	}
	const hash = createHash('sha256');
	for (const file of globSync(
		[
			'package.json',
			'package-lock.json',
			'webpack.config.js',
			'babel.config.js',
			'{assets,controls}/**/*.{js,jsx,mjs,cjs,ts,tsx,json,scss,svg}',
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
	if (existsSync('build/runtime.js'))
		hash.update(readFileSync('build/runtime.js'));
	const inputs = hash.digest('hex');
	if (recording) {
		writeFileSync(stamp, inputs);
	} else if (missing || previous !== inputs) {
		process.exitCode = 1;
	}
}

if (require.main === module) {
	checkBuild();
}

module.exports = assets;
