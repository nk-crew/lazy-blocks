import {
	chmod,
	mkdir,
	mkdtemp,
	readFile,
	rm,
	writeFile,
} from 'node:fs/promises';
import { basename, join } from 'node:path';
/**
 * WordPress dependencies
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { openBlockBuilder, saveBlockBuilder } from '../utils/block-builder';
import { THEME_BLOCKS } from '../utils/config';
import { createBlock } from '../utils/create-block';
import { removeAllBlocks } from '../utils/remove-all-blocks';

function exampleControl(type, name, label) {
	return {
		type,
		name,
		default: '',
		label,
		help: '',
		child_of: '',
		placement: 'inspector',
		width: '100',
		hide_if_not_selected: 'false',
		save_in_meta: 'false',
		save_in_meta_name: '',
		required: 'false',
		placeholder: '',
		characters_limit: '',
	};
}

const EXAMPLE_CONTROLS = {
	control_005ad74de2: exampleControl('image', 'image', 'Image'),
	control_1729664f06: exampleControl('text', 'button-label', 'Button Label'),
	control_8b591545a2: exampleControl('url', 'button-url', 'Button URL'),
};

function getEditorState(page) {
	return page.evaluate(() => ({
		dirty: window.wp.data.select('core/editor').isEditedPostDirty(),
		undo: window.wp.data.select('core/editor').hasEditorUndo(),
	}));
}

test.describe('block builder unsaved changes', () => {
	test.afterEach(async ({ requestUtils }) => {
		await removeAllBlocks({ requestUtils });
	});

	for (const [name, controls] of [
		['without controls', undefined],
		['with the example block controls', EXAMPLE_CONTROLS],
	]) {
		test(`a block ${name} opens with nothing to save or undo`, async ({
			page,
			editor,
			admin,
			requestUtils,
		}) => {
			const blockID = await createBlock({
				requestUtils,
				title: 'Test Clean Open Block',
				slug: 'test-clean-open-block',
				code: '<p>Clean</p>',
				controls,
			});

			if (!controls) {
				await requestUtils.setPreferences('core', {
					welcomeGuide: true,
				});
				await requestUtils.setPreferences('core/edit-post', {
					welcomeGuide: true,
				});
			}

			await openBlockBuilder({ page, editor, admin, blockID });

			// The builder reports a block data change to the editor 150 ms after
			// it happens, so a change made while loading needs that long to show.
			await page.waitForTimeout(500);

			expect(await getEditorState(page)).toEqual({
				dirty: false,
				undo: false,
			});
			const builderBlockSelected = await page.evaluate(() => {
				const blockEditor = window.wp.data.select('core/block-editor');
				const blocks = blockEditor.getBlocks();
				return (
					blocks.length === 1 &&
					blockEditor.getSelectedBlockClientId() ===
						blocks[0].clientId
				);
			});
			expect(builderBlockSelected).toBe(true);
		});
	}

	test('a block data change after opening still asks to save', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Dirty Edit block',
			slug: 'test-dirty-edit-block',
			code: '<p>Dirty</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		await page.evaluate(() =>
			window.wp.data
				.dispatch('lazy-blocks/block-data')
				.updateBlockData({ description: 'Changed' })
		);

		await expect
			.poll(async () => (await getEditorState(page)).dirty)
			.toBe(true);
		await expect(
			page.getByRole('button', { name: 'Save', exact: true })
		).toBeEnabled();
	});

	test('block data that could not be saved stays unsaved until a retry', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Failed Save Block',
			slug: 'test-failed-save-block',
			code: '<p>Failed</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		await page.evaluate(() =>
			window.wp.data
				.dispatch('lazy-blocks/block-data')
				.updateBlockData({ description: 'Changed' })
		);

		const save = page.getByRole('button', { name: 'Save', exact: true });
		await expect(save).toBeEnabled();

		await page.route(/update-block-data/, (route) =>
			route.fulfill({
				status: 500,
				contentType: 'application/json',
				body: JSON.stringify({
					code: 'failed',
					message: 'Settings request failed.',
				}),
			})
		);
		await save.click();

		const error = page
			.getByRole('region', { name: 'Editor content' })
			.getByText('Settings request failed.');
		await expect(error).toBeVisible();
		await expect(save).toBeEnabled();

		await page.unroute(/update-block-data/);
		await saveBlockBuilder({ page });
		await expect(error).toBeHidden();
		expect((await getEditorState(page)).dirty).toBe(false);

		await page.reload();
		await expect
			.poll(() =>
				page.evaluate(
					() =>
						window.wp?.data
							?.select('lazy-blocks/block-data')
							?.getBlockData()?.description
				)
			)
			.toBe('Changed');
	});

	test('a block data change stays unsaved through undo', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Undo Block',
			slug: 'test-undo-block',
			code: '<p>Undo</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		await page.evaluate(() =>
			window.wp.data
				.dispatch('lazy-blocks/block-data')
				.updateBlockData({ description: 'Changed' })
		);
		await expect
			.poll(async () => (await getEditorState(page)).dirty)
			.toBe(true);

		await page.evaluate(() =>
			window.wp.data.dispatch('core/editor').undo()
		);

		expect(await getEditorState(page)).toEqual({
			dirty: true,
			undo: false,
		});
	});

	test('a removed builder block comes back selected', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Restore Block',
			slug: 'test-restore-block',
			code: '<p>Restore</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		const removedClientId = await page.evaluate(() => {
			const blockEditor = window.wp.data.select('core/block-editor');
			const [block] = blockEditor.getBlocks();
			window.wp.data
				.dispatch('core/block-editor')
				.removeBlock(block.clientId);
			return block.clientId;
		});

		await expect
			.poll(() =>
				page.evaluate(() => {
					const selected = window.wp.data
						.select('core/block-editor')
						.getSelectedBlock();
					return selected && [selected.name, selected.clientId];
				})
			)
			.toEqual([
				'lzb-block-builder/main',
				expect.not.stringMatching(`^${removedClientId}$`),
			]);
	});

	test('a selection of a block that no longer exists moves back to the builder block', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Stale Selection Block',
			slug: 'test-stale-selection-block',
			code: '<p>Stale</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		await page.evaluate(() =>
			window.wp.data
				.dispatch('core/block-editor')
				.selectBlock('replaced-builder-block')
		);

		await expect
			.poll(() =>
				page.evaluate(
					() =>
						window.wp.data
							.select('core/block-editor')
							.getSelectedBlock()?.name
				)
			)
			.toBe('lzb-block-builder/main');
	});

	test('keeps the builder inspector available after WordPress clears the block selection', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Cleared Selection Block',
			slug: 'test-cleared-selection-block',
			code: '<p>Cleared</p>',
			codeSingleOutput: true,
		});
		await openBlockBuilder({ page, editor, admin, blockID });

		const sidebar = page.locator('.lzb-block-builder-inspector');
		const settings = page.getByRole('button', {
			name: 'Settings',
			exact: true,
		});
		const clearSelection = () =>
			page.evaluate(() =>
				window.wp.data
					.dispatch('core/block-editor')
					.clearSelectedBlock()
			);
		const selection = () =>
			page.evaluate(
				() =>
					window.wp.data
						.select('core/block-editor')
						.getSelectedBlock()?.name ?? null
			);

		await page.evaluate(() =>
			window.wp.data
				.dispatch('core/interface')
				.enableComplementaryArea('core', 'edit-post/block')
		);
		await expect(sidebar).toBeVisible();
		await page
			.getByRole('tab', { name: 'block.html', exact: true })
			.click();
		const code = editor.canvas.locator('.ace_text-input');
		await code.focus();
		await expect(code).toBeFocused();
		const selectedCode = () =>
			editor.canvas
				.locator('.ace_editor')
				.evaluate((element) => element.env.editor.getSelectedText());
		await code.press('ControlOrMeta+a');
		expect(await selectedCode()).toBe('<p>Cleared</p>');
		await clearSelection();
		await expect.poll(selection).toBe('lzb-block-builder/main');
		await expect(sidebar).toBeVisible();
		await expect(code).toBeFocused();
		expect(await selectedCode()).toBe('<p>Cleared</p>');

		await sidebar
			.getByRole('button', { name: 'Close settings', exact: true })
			.click();
		await clearSelection();
		await expect.poll(selection).toBeNull();
		await expect(sidebar).toBeHidden();
		await settings.click();
		await expect(sidebar).toBeVisible();
		await expect.poll(selection).toBe('lzb-block-builder/main');
	});
});

test('a file block uses the native editor and Save writes the files', async ({
	page,
	admin,
	editor,
	requestUtils,
}) => {
	await mkdir(THEME_BLOCKS, { recursive: true });
	const directory = await mkdtemp(
		join(THEME_BLOCKS, 'lazyblock-file-editor-')
	);
	const slug =
		'lazyblock/' +
		basename(directory).slice('lazyblock-'.length).toLowerCase();
	const title = 'Native File Block';
	const manifest = join(directory, 'lazy-block.json');
	const template = join(directory, 'block.html');

	try {
		await chmod(directory, 0o777);
		await writeFile(manifest, JSON.stringify({ version: 1, slug, title }));
		await writeFile(template, '<p>Original</p>');
		await chmod(manifest, 0o666);
		await chmod(template, 0o666);

		await admin.visitAdminPage('edit.php', 'post_type=lazyblocks');
		await page.getByRole('link', { name: title, exact: true }).click();
		await expect(
			page.locator('#editor.block-editor__container')
		).toBeVisible();
		await page.waitForFunction(
			() => !!window.wp?.data?.dispatch('core/preferences')
		);
		await editor.setPreferences('core', { welcomeGuide: false });
		await editor.setPreferences('core/edit-post', { welcomeGuide: false });
		await expect(
			page.getByRole('tab', { name: 'Preview', exact: true })
		).toBeVisible();
		await expect(
			page.locator('.components-modal__screen-overlay')
		).toHaveCount(0);

		const preview = editor.canvas.frameLocator(
			'iframe[title="Block preview"]'
		);
		await expect(
			preview.getByText('Original', { exact: true })
		).toBeVisible();
		const save = page.getByRole('button', { name: 'Save', exact: true });
		await expect(save).toBeDisabled();
		await page.evaluate(() =>
			window.wp.data
				.dispatch('core/edit-post')
				.openGeneralSidebar('edit-post/block')
		);
		const nameField = page
			.locator('.lzb-block-builder-block-summary')
			.getByRole('textbox', { name: 'Title', exact: true });
		await nameField.fill('Saved File Block');
		await page.evaluate(() =>
			window.wp.data.dispatch('lazy-blocks/block-data').updateBlockData({
				code_frontend_html: '<p>Saved through WordPress</p>',
			})
		);
		const waitForFileSave = () =>
			page.waitForResponse((response) => {
				const url = new URL(response.url());
				const route =
					url.searchParams.get('rest_route') || url.pathname;
				return (
					response.request().method() === 'POST' &&
					route.endsWith(`/file-blocks/${slug}`)
				);
			});
		const written = waitForFileSave();
		await save.click();
		expect((await written).status()).toBe(200);
		await expect(save).toBeDisabled();
		expect(JSON.parse(await readFile(manifest, 'utf8')).title).toBe(
			'Saved File Block'
		);
		expect(await readFile(template, 'utf8')).toBe(
			'<p>Saved through WordPress</p>'
		);
		expect(
			await requestUtils.rest({
				path: '/wp/v2/lazyblocks',
				params: { search: 'Saved File Block' },
			})
		).toEqual([]);

		await page.reload();
		await expect(nameField).toHaveText('Saved File Block');

		await writeFile(template, '<p>Written outside WordPress</p>');
		await nameField.fill('Conflicting Edit');
		const rejected = waitForFileSave();
		await save.click();
		expect((await rejected).status()).toBe(409);
		await expect(nameField).toHaveText('Conflicting Edit');
		expect(JSON.parse(await readFile(manifest, 'utf8')).title).toBe(
			'Saved File Block'
		);
		expect(await readFile(template, 'utf8')).toBe(
			'<p>Written outside WordPress</p>'
		);
	} finally {
		await rm(directory, { recursive: true, force: true });
	}
});
