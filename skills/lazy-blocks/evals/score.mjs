import { execFileSync } from 'node:child_process';
import { existsSync, readFileSync } from 'node:fs';
import { isAbsolute, relative, resolve } from 'node:path';
import process from 'node:process';
import { chromium } from '@playwright/test';

const [directory, origin, ...selected] = process.argv.slice(2);
const root = resolve(directory);
const scratch = relative(process.cwd(), root);
if (
	isAbsolute(scratch) ||
	!scratch.startsWith('node_modules/.cache/lazy-blocks-evals/')
) {
	throw new Error(
		'Use a theme directory under node_modules/.cache/lazy-blocks-evals/ in the plugin checkout.'
	);
}
const site = new URL(origin);
if (!['localhost', '127.0.0.1'].includes(site.hostname)) {
	throw new Error('Use the disposable local wp-env site.');
}

const cases = JSON.parse(
	readFileSync(new URL('./prompts.json', import.meta.url), 'utf8')
);
const wp = (...args) =>
	execFileSync(
		'pnpm',
		[
			'run',
			'--silent',
			'wp-env',
			'--',
			'run',
			process.env.LZB_EVAL_SERVICE || 'cli',
			'wp',
			...args,
		],
		{
			encoding: 'utf8',
			stdio: ['ignore', 'pipe', 'pipe'],
		}
	).trim();
const phpString = (value) =>
	`'${value.replaceAll('\\', '\\\\').replaceAll("'", "\\'")}'`;

async function openSettings(page) {
	const guide = page
		.locator('.components-guide')
		.getByRole('button', { name: 'Close', exact: true });
	if (await guide.isVisible()) await guide.click();
	await page.evaluate(() =>
		window.wp.data
			.dispatch('core/interface')
			.enableComplementaryArea(
				window.wp.editor.PluginSidebar ? 'core' : 'core/edit-post',
				'edit-post/document'
			)
	);
}

async function score(editor, frontend, name, testCase) {
	const source = `${scratch}/${name}`;
	const slug = `lzb-eval-${name}-${process.pid}`;
	const result = { name, editor: false, frontend: false, lazyBlocks: false };
	const commandLog = readFileSync(resolve(root, `${name}.jsonl`), 'utf8');
	if (!commandLog.includes('"type":"turn.completed"')) {
		return { ...result, error: 'Codex did not complete the run.' };
	}
	const blockName = `lzb-eval/${testCase.id}`;
	let mounted = false;
	let postId;
	try {
		wp(
			'eval',
			`$source = WP_PLUGIN_DIR . '/lazy-blocks/' . ${phpString(source)}; $target = get_theme_root() . '/' . ${phpString(slug)}; if (!is_dir($source) || file_exists($target) || is_link($target) || !symlink($source, $target)) { WP_CLI::error('Cannot mount eval theme.'); }`,
			'--skip-themes'
		);
		mounted = true;
		wp('theme', 'activate', slug, '--skip-themes');
		postId = wp(
			'eval',
			"$sample = get_stylesheet_directory() . '/sample.html'; $id = wp_insert_post(wp_slash(['post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'Eval post', 'post_content' => is_readable($sample) ? file_get_contents($sample) : '']), true); if (is_wp_error($id)) { WP_CLI::error($id->get_error_message()); } echo $id;"
		)
			.split('\n')
			.at(-1);
		if (!/^\d+$/.test(postId))
			throw new Error('WordPress did not create an eval post.');

		await editor.goto(
			new URL(`/wp-admin/post.php?post=${postId}&action=edit`, site).href
		);
		await editor.waitForFunction(() =>
			window.wp?.data?.select('core/editor')?.getCurrentPostId()
		);
		if (testCase.meta) {
			await openSettings(editor);
			const isbn = editor.getByLabel('ISBN', { exact: true });
			const pages = editor.getByLabel('Page count', { exact: true });
			const panel = editor.getByRole('button', {
				name: /^(Toggle panel: )?Book Details$/i,
			});
			if (!(await isbn.isVisible())) {
				await panel
					.or(isbn)
					.first()
					.waitFor({ timeout: 5000 })
					.catch(() => {});
				if (await panel.isVisible()) await panel.click();
			}
			result.editor =
				(await isbn.isVisible()) && (await pages.isVisible());
			if (!result.editor)
				result.error =
					'Book Details inputs are missing from the post editor.';
			result.lazyBlocks = wp(
				'eval',
				"foreach (lazyblocks()->field_groups()->groups_for('post') as $group) { if (in_array('eval_isbn', array_column($group['controls'], 'name'), true)) { echo 'yes'; break; } }"
			).endsWith('yes');
			await editor.evaluate(
				({ id, meta }) =>
					window.wp.apiFetch({
						path: `/wp/v2/posts/${id}`,
						method: 'POST',
						data: { meta },
					}),
				{ id: postId, meta: testCase.meta }
			);
		} else {
			const insertion = await editor.evaluate((block) => {
				const candidates = window.wp.data
					.select('core/block-editor')
					.getInserterItems();
				const content = window.wp.data
					.select('core/block-editor')
					.getBlocks();
				const definition = window.lazyblocksGutenberg?.blocks || [];
				return {
					editor: candidates.some((item) => item.name === block),
					sample: content.length === 1 && content[0].name === block,
					lazyBlocks: Object.values(definition).some(
						(item) => item.slug === block
					),
				};
			}, blockName);
			result.editor = insertion.editor;
			result.lazyBlocks = insertion.lazyBlocks;
			if (!insertion.sample)
				throw new Error(
					'Sample must contain one instance of the requested block.'
				);
		}
		const response = await frontend.goto(
			new URL(`/?p=${postId}`, site).href
		);
		if (!response?.ok())
			throw new Error('The published page did not return HTTP 200.');
		const disclosures = await frontend.locator('details > summary').all();
		for (const summary of disclosures) {
			if (
				await summary.evaluate((element) => !element.parentElement.open)
			) {
				await summary.click({ timeout: 5000 });
			}
		}
		const body = frontend.locator('body');
		let visibleText = await body.innerText();
		if (testCase.id === 'gallery-slider') {
			const next = frontend
				.getByRole('button', { name: /next/i })
				.first();
			await next.click({ timeout: 5000 });
			visibleText += `
${await body.innerText()}`;
		}
		const missing = testCase.expected.filter((value) =>
			/^\d+$/.test(value)
				? !new RegExp(`\\b${value}\\b`).test(visibleText)
				: !visibleText.includes(value)
		);
		result.frontend = !missing.length;
		if (missing.length)
			result.error = `Missing visible text: ${missing.join(', ')}`;
	} catch (error) {
		result.error = error.message.split('\n')[0];
	} finally {
		if (mounted) {
			wp('theme', 'activate', originalTheme, '--skip-themes');
			wp(
				'eval',
				`unlink(get_theme_root() . '/' . ${phpString(slug)});`,
				'--skip-themes'
			);
		}
		if (postId && /^\d+$/.test(postId))
			wp('post', 'delete', postId, '--force');
	}
	return result;
}

const browser = await chromium.launch();
const editor = await browser.newPage();
const frontend = await browser.newPage();
await frontend.route('**/*', (route) =>
	new URL(route.request().url()).origin === site.origin
		? route.continue()
		: route.abort()
);
const originalTheme = wp('option', 'get', 'stylesheet').split('\n').at(-1);
try {
	await editor.goto(new URL('/wp-login.php', site).href);
	await editor
		.locator('#user_login')
		.fill(process.env.WP_USERNAME || 'admin');
	await editor
		.locator('#user_pass')
		.fill(process.env.WP_PASSWORD || 'password');
	await editor.locator('#wp-submit').click();
	await editor.waitForURL(/\/wp-admin\//);
	for (const testCase of cases) {
		for (const variant of ['without', 'with']) {
			const name = `${variant}-${testCase.id}`;
			if (
				(!selected.length || selected.includes(name)) &&
				existsSync(resolve(root, name))
			) {
				console.log(
					JSON.stringify(
						await score(editor, frontend, name, testCase)
					)
				);
			}
		}
	}
} finally {
	await browser.close();
}
