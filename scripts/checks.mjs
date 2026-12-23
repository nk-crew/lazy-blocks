// Runs PHPUnit and Playwright on throwaway WordPress sites made from the stock
// Docker images. wp-env builds its own images on every fresh machine, which took
// longer than the tests.
//
//   node scripts/checks.mjs download
//   node scripts/checks.mjs phpunit [PHPUnit args...]
//   node scripts/checks.mjs playwright [Playwright args...]
//   node scripts/checks.mjs all, which also runs PHPCS
//
// WP_VERSION is `latest` (default), `previous`, `trunk` or a release such as 7.1.5.
// PHP_VERSION is a tag of the wordpress image, such as 8.4. E2E_WORKERS is the number
// of browsers, each with its own site.
//
// `download` runs before `pnpm install` in CI, so this file uses only Node itself.
import { execFile, spawn } from 'node:child_process';
import { createHash } from 'node:crypto';
import {
	chmodSync,
	cpSync,
	existsSync,
	mkdirSync,
	mkdtempSync,
	readFileSync,
	realpathSync,
	renameSync,
	rmSync,
	statSync,
	writeFileSync,
} from 'node:fs';
import { createServer } from 'node:net';
import { availableParallelism, tmpdir } from 'node:os';
import { basename, join, resolve } from 'node:path';
import { setTimeout as delay } from 'node:timers/promises';
import { promisify } from 'node:util';

// Lazy Blocks Pro runs this file from its `core-plugin` submodule.
const root = process.cwd();
const cache = join(root, 'node_modules/.cache/wordpress-checks');
const config = JSON.parse(readFileSync(join(root, '.wp-env.json')));
const { nkPluginToolkit } = JSON.parse(
	readFileSync(join(root, 'package.json'))
);
const html = '/var/www/html';
const plugin = `${html}/wp-content/plugins/${nkPluginToolkit.plugins[0]}`;
const image = `wordpress:${process.env.PHP_VERSION ? `php${process.env.PHP_VERSION}` : 'latest'}`;
const database = 'mariadb:lts';
const [uid, gid] = [process.getuid(), process.getgid()];

const [command, ...args] = process.argv.slice(2);
const id = `${nkPluginToolkit.plugins[0]}-checks-${process.pid}`;
const stop = new AbortController();
const execute = promisify(execFile);
function exec(bin, list) {
	const running = execute(bin, list, {
		maxBuffer: 2 ** 26,
		signal: stop.signal,
	});
	// A stopped program can still write to a folder that is about to be removed.
	const closed = new Promise((done) => running.child.on('close', done));
	return running.finally(() => closed);
}
// Docker finishes creating a container or a network after its client is killed.
// Ctrl+C reaches the whole process group, so each client gets its own, and a stopped
// run waits for the clients before it removes what they made. `docker exec` makes
// nothing and can take longer than nk-check waits, so it stops at once.
const clients = new Set();
async function docker(...list) {
	stop.signal.throwIfAborted();
	const creates = list[0] !== 'exec';
	const client = new Promise((done, fail) => {
		const child = spawn('docker', list, {
			detached: true,
			signal: creates ? undefined : stop.signal,
			stdio: ['ignore', 'pipe', 'pipe'],
		});
		const output = { stdout: '', stderr: '' };
		for (const name of ['stdout', 'stderr']) {
			child[name].setEncoding('utf8').on('data', (data) => {
				output[name] += data;
			});
		}
		child.on('error', fail).on('close', (code) => {
			if (code === 0) {
				done(output.stdout.trim());
			} else {
				const { stdout, stderr } = output;
				fail(new Error(`docker ${list.join(' ')}\n${stdout}${stderr}`));
			}
		});
	});
	if (creates) {
		clients.add(client);
	}
	return client;
}

function run(bin, list, env = process.env) {
	return new Promise((done, fail) => {
		spawn(bin, list, {
			cwd: root,
			env,
			stdio: 'inherit',
			signal: stop.signal,
		})
			.on('error', fail)
			.on('close', (code) => done(code ?? 1));
	});
}

const constants = `<?php
define( 'DB_NAME', getenv( 'DB_NAME' ) );
define( 'DB_USER', 'root' );
define( 'DB_PASSWORD', '' );
define( 'DB_HOST', 'database' );
define( 'DB_CHARSET', 'utf8' );
define( 'DB_COLLATE', '' );
$table_prefix = 'wp_';
foreach ( json_decode( getenv( 'WP_CONSTANTS' ), true ) as $name => $value ) {
	define( $name, $value );
}
`;

const wpConfig = `${constants}defined( 'ABSPATH' ) || define( 'ABSPATH', '${html}/' );
require_once ABSPATH . 'wp-settings.php';
`;

const testsConfig = `${constants}define( 'ABSPATH', '${html}/' );
define( 'WP_DEFAULT_THEME', 'default' );
`;

// What WordPress writes for the permalink structure set below.
const htaccess = `RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteBase /
RewriteRule ^index\\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
`;

// Two processes, because WordPress loads plugins only once it is installed.
const install = `<?php
if ( 'install' === $argv[1] ) {
	define( 'WP_INSTALLING', true );
	function wp_new_blog_notification() {}
	require '${html}/wp-load.php';
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	add_filter( 'pre_http_request', fn() => new WP_Error( 'offline' ) );
	wp_install( 'Test site', 'admin', 'wordpress@example.com', true, '', 'password' );
	update_option( 'permalink_structure', '/%year%/%monthnum%/%day%/%postname%/' );
	exit;
}
require '${html}/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';
wp_set_current_user( 1 );
foreach ( array_slice( $argv, 2 ) as $name ) {
	// Lazy Blocks Pro carries the free plugin in a subfolder.
	$files  = preg_grep( '#/#', array_keys( get_plugins( '/' . $name ) ), PREG_GREP_INVERT );
	$result = activate_plugin( $name . '/' . current( $files ) );
	if ( is_wp_error( $result ) ) {
		exit( $result->get_error_message() . PHP_EOL );
	}
}
flush_rewrite_rules( false );
echo 'ready';
`;

async function resolveVersion(wanted = 'latest') {
	if (wanted === 'trunk') {
		const { stdout } = await exec('git', [
			'ls-remote',
			'https://github.com/WordPress/WordPress.git',
			'refs/heads/master',
		]);
		return { name: 'trunk', commit: stdout.split('\t')[0] };
	}
	if (/^\d/.test(wanted)) {
		return { name: wanted };
	}
	const { stdout } = await exec('curl', [
		...['-fsS', '--retry', '3', '--connect-timeout', '10'],
		'https://api.wordpress.org/core/stable-check/1.0/',
	]);
	const releases = JSON.parse(stdout);
	const names = Object.keys(releases);
	const latest = names.find((name) => releases[name] === 'latest');
	if (wanted === 'latest') {
		return { name: latest };
	}
	if (wanted !== 'previous') {
		throw new Error(`Unknown WP_VERSION: ${wanted}`);
	}
	const series = (name) => name.split('.').slice(0, 2).join('.');
	const parts = (name) => name.split('.').map(Number);
	const previous = names
		.filter((name) => series(name) !== series(latest))
		.sort((a, b) => {
			const [x, y] = [parts(a), parts(b)];
			return x[0] - y[0] || x[1] - y[1] || (x[2] || 0) - (y[2] || 0);
		})
		.at(-1);
	return { name: previous };
}

// Both trees land under their final name only when complete.
async function once(target, create) {
	if (existsSync(target)) {
		return target;
	}
	mkdirSync(cache, { recursive: true });
	const incoming = mkdtempSync(join(cache, '.incoming-'));
	try {
		await create(incoming);
		chmodSync(incoming, 0o755);
		try {
			renameSync(incoming, target);
		} catch (error) {
			// Another run can finish the same download first.
			if (!existsSync(target)) {
				throw error;
			}
		}
	} finally {
		rmSync(incoming, { recursive: true, force: true });
	}
	return target;
}

async function download() {
	const { name, commit } = await resolveVersion(process.env.WP_VERSION);
	const files = createHash('sha256').update(
		wpConfig + testsConfig + htaccess
	);
	const key = `${commit || name}-${files.digest('hex').slice(0, 8)}`;
	const core = once(join(cache, `core-${key}`), async (folder) => {
		const url = commit
			? `https://codeload.github.com/WordPress/WordPress/tar.gz/${commit}`
			: `https://wordpress.org/wordpress-${name}.tar.gz`;
		const archive = join(folder, 'wordpress.tar.gz');
		await exec('curl', ['-fsSL', '--retry', '3', '-o', archive, url]);
		await exec('tar', [
			...['-xzf', archive, '--strip-components=1', '-C', folder],
		]);
		rmSync(archive);
		writeFileSync(join(folder, 'wp-config.php'), wpConfig);
		writeFileSync(join(folder, '.htaccess'), htaccess);
	});
	const suite = once(join(cache, `phpunit-${key}`), async (folder) => {
		// Releases without a patch number are tagged X.Y.0 here.
		const ref = commit
			? 'trunk'
			: name.split('.').length > 2
				? name
				: `${name}.0`;
		const git = (...list) => exec('git', ['-C', folder, ...list]);
		await exec('git', [
			...['clone', '--quiet', '--depth=1', '--filter=blob:none'],
			...['--sparse', '--branch', ref],
			'https://github.com/WordPress/wordpress-develop.git',
			folder,
		]);
		await git('sparse-checkout', 'set', '--cone', 'tests/phpunit');
		writeFileSync(
			join(folder, 'tests/phpunit/wp-tests-config.php'),
			testsConfig
		);
	});
	const pull = async (name) => {
		if (!(await docker('images', '--quiet', name))) {
			await exec('docker', ['pull', '--quiet', name]);
		}
	};
	await Promise.all([core, suite, pull(image), pull(database)]);
	return { core: await core, suite: await suite };
}

function freePort() {
	return new Promise((done, fail) => {
		const server = createServer()
			.on('error', fail)
			.listen(0, '0.0.0.0', () => {
				const { port } = server.address();
				server.close(() => done(port));
			});
	});
}

async function startDatabase() {
	await docker(
		...['run', '--detach', '--rm', '--name', `${id}-database`],
		...['--network', id, '--network-alias', 'database'],
		...['--tmpfs', '/var/lib/mysql', '--entrypoint', 'sh', database, '-c'],
		`mariadb-install-db --user=mysql --skip-test-db >/dev/null &&
		exec mariadbd --user=mysql --skip-grant-tables --innodb-flush-log-at-trx-commit=0`
	);
	const deadline = Date.now() + 60_000;
	for (;;) {
		try {
			return await query('SELECT 1');
		} catch (error) {
			if (Date.now() > deadline) {
				throw error;
			}
			await delay(100, undefined, { signal: stop.signal });
		}
	}
}

function query(sql) {
	return docker('exec', `${id}-database`, 'mariadb', '-e', sql);
}

// Core is shared and read-only. Everything a test can write to belongs to one site.
function prepareSite(folder, { core, suite }, name, url) {
	const content = join(folder, name);
	cpSync(join(core, 'wp-content'), content, { recursive: true });
	const mounts = [
		`${core}:${html}:ro`,
		`${content}:${html}/wp-content`,
		`${suite}/tests/phpunit:/wordpress-phpunit:ro`,
		`${folder}:/checks:ro`,
	];
	const mappings = { ...config.mappings, ...config.env.tests.mappings };
	for (const [target, source] of Object.entries(mappings)) {
		// Docker would create a missing mount point as root.
		mkdirSync(join(content, target.replace('wp-content/', '')), {
			recursive: true,
		});
		mounts.push(`${resolve(root, source)}:${html}/${target}`);
	}
	const theme = join(content, 'themes', basename(config.themes[0]));
	cpSync(resolve(root, config.themes[0]), theme, { recursive: true });
	const values = {
		FS_METHOD: 'direct',
		WP_ENVIRONMENT_TYPE: 'local',
		WP_PHP_BINARY: 'php',
		WP_TESTS_EMAIL: 'admin@example.org',
		WP_TESTS_TITLE: 'Test Blog',
		WP_TESTS_DOMAIN: 'localhost',
		WP_SITEURL: url,
		WP_HOME: url,
		...config.env.tests.config,
	};
	return {
		url,
		theme,
		storageState: join(folder, `${name}.json`),
		options: [
			...['--rm', '--network', id, '--name', `${id}-${name}`],
			...['--user', `${uid}:${gid}`],
			...['--env', `DB_NAME=${name}`],
			...['--env', `WP_CONSTANTS=${JSON.stringify(values)}`],
			...['--env', 'WP_TESTS_DIR=/wordpress-phpunit'],
			...mounts.flatMap((mount) => ['--volume', mount]),
		],
	};
}

async function runInContainer(folder, sources, name, list) {
	const { options } = prepareSite(folder, sources, name, 'http://localhost');
	const container = await docker(
		...['create', ...options, '--workdir', plugin, image, ...list]
	);
	return run('docker', ['start', '--attach', container]);
}

function phpcs(folder, sources, list) {
	return runInContainer(folder, sources, 'phpcs', [
		...['vendor/bin/phpcs', '--standard=phpcs.xml.dist', ...list],
	]);
}

async function phpunit(folder, sources, list) {
	await query('CREATE DATABASE phpunit');
	const code = await runInContainer(folder, sources, 'phpunit', [
		...['vendor/bin/phpunit', '-c', 'phpunit.xml.dist'],
		...['--testdox-xml', `${html}/wp-content/finished.xml`, ...list],
	]);
	// PHPUnit creates this report when it starts and fills it when it ends. A die() in
	// the tested code stops it in between with status 0.
	const report = join(folder, 'phpunit/finished.xml');
	if (existsSync(report) && !statSync(report).size) {
		console.error('PHPUnit stopped before the end of the run.');
		return code || 1;
	}
	return code;
}

async function startSite(folder, sources, index) {
	const name = `site${index}`;
	const port = await freePort();
	const { options, ...site } = prepareSite(
		folder,
		sources,
		name,
		`http://localhost:${port}`
	);
	await Promise.all([
		query(`CREATE DATABASE ${name}`),
		docker(
			...['run', '--detach', ...options],
			...['--publish', `127.0.0.1:${port}:${port}`, image],
			// WordPress calls itself at its public address, for example for cron.
			...['apache2-foreground', '-c', `Listen ${port}`],
			...['-c', `DocumentRoot ${html}`],
			// Compressing the editor's scripts took most of PHP's CPU time.
			...['-c', 'SetEnv no-gzip 1']
		),
	]);
	const php = (...list) =>
		docker(
			...['exec', `${id}-${name}`, 'php', '/checks/install.php'],
			...list
		);
	await php('install');
	const result = await php('activate', ...nkPluginToolkit.plugins);
	if (result !== 'ready') {
		throw new Error(`Could not prepare WordPress: ${result}`);
	}
	return site;
}

function runPlaywright(list, env = process.env) {
	return run(
		join(root, 'node_modules/.bin/playwright'),
		['test', '--config', 'tests/e2e/playwright.config.js', ...list],
		env
	);
}

async function playwright(folder, sources, list, others) {
	const count =
		Number(process.env.E2E_WORKERS) || Math.min(6, availableParallelism());
	const sites = await Promise.all(
		Array.from({ length: count }, (_, index) =>
			startSite(folder, sources, index)
		)
	);
	// While PHPUnit and PHPCS ran, the first pages timed out on slow machines.
	await others;
	return runPlaywright(list, {
		...process.env,
		E2E_SITES: JSON.stringify(sites),
	});
}

async function all(folder, sources) {
	const others = Promise.all([
		phpcs(folder, sources, []),
		phpunit(folder, sources, []),
	]);
	const codes = await Promise.all([
		others,
		playwright(folder, sources, [], others),
	]);
	return Math.max(...codes.flat());
}

async function cleanup() {
	stop.abort();
	await Promise.allSettled(clients);
	const { stdout } = await execute('docker', [
		...['ps', '--all', '--quiet', '--filter', `name=^${id}-`],
	]);
	const left = stdout.split('\n').filter(Boolean);
	if (left.length) {
		await execute('docker', ['rm', '--force', '--volumes', ...left]);
	}
	await execute('docker', ['network', 'rm', '--force', id]);
}

const check = { phpunit, playwright, all }[command];

for (const signal of ['SIGINT', 'SIGTERM', 'SIGHUP']) {
	process.on(signal, () => {
		process.exitCode = 1;
		stop.abort();
	});
}

if (command === 'download') {
	try {
		await download();
	} catch (error) {
		// The other downloads stop and remove their folders before Node exits.
		stop.abort();
		console.error(error);
		process.exitCode = 1;
	}
} else if (command === 'playwright' && args.includes('--list')) {
	process.exitCode = await runPlaywright(args);
} else if (check) {
	// The physical path, because Docker Desktop does not follow macOS's /tmp link.
	const folder = realpathSync(mkdtempSync(join(tmpdir(), `${id}-`)));
	try {
		writeFileSync(join(folder, 'install.php'), install);
		const [sources] = await Promise.all([
			download(),
			docker('network', 'create', id),
		]);
		await startDatabase();
		process.exitCode = await check(folder, sources, args);
	} catch (error) {
		console.error(error);
		process.exitCode = 1;
	} finally {
		try {
			await cleanup();
		} finally {
			rmSync(folder, { recursive: true, force: true });
		}
	}
} else {
	console.error('Usage: checks.mjs download|phpunit|playwright|all [args]');
	process.exitCode = 1;
}
