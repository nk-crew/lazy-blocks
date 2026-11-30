/**
 * WordPress dependencies
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { openBlockBuilder } from '../utils/block-builder';
import { createBlock } from '../utils/create-block';
import { removeAllBlocks } from '../utils/remove-all-blocks';

function getBlockData(page) {
	return page.evaluate(() =>
		window.wp.data.select('lazy-blocks/block-data').getBlockData()
	);
}

function getSelectedControl(page) {
	return page.evaluate(() =>
		window.wp.data.select('lazy-blocks/block-data').getSelectedControl()
	);
}

test.describe('block builder interface', () => {
	test.afterEach(async ({ requestUtils }) => {
		await removeAllBlocks({ requestUtils });
	});

	test('adds controls from the type picker with search and keyboard', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Add Control Block',
			slug: 'test-add-control-block',
			code: '<p>Add</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		// An empty list shows only the add button.
		const emptyState = page.locator('.lzb-block-builder-controls-empty');
		await expect(emptyState).toHaveText('Add control');
		await emptyState
			.getByRole('button', { name: 'Add control', exact: true })
			.click();

		// The picker reuses the block inserter layout.
		await expect(
			page.locator(
				'.lzb-control-type-picker.block-editor-inserter__quick-inserter'
			)
		).toBeVisible();
		const search = page.getByRole('searchbox', {
			name: 'Search control types',
		});
		await expect(search).toBeFocused();
		await expect(
			page.getByRole('button', { name: 'Inner Blocks', exact: true })
		).toHaveCount(0);
		await search.fill('inner_blocks');
		await expect(page.getByText('No control types found.')).toBeVisible();
		await search.fill('gal');
		await page.keyboard.press('Enter');

		const label = page.locator('#lazyblocks-settings-row-label');
		await expect(label).toBeFocused();
		await expect(label).toHaveValue('Gallery');
		expect(
			await label.evaluate((el) => [el.selectionStart, el.selectionEnd])
		).toEqual([0, 'Gallery'.length]);

		let control = await getSelectedControl(page);
		expect(control.type).toBe('gallery');
		expect(control.name).toBe('gallery');
		expect(control.placement).toBe('inspector');

		// Typing a label renames the new control.
		await page.keyboard.type('Photos');
		await expect(
			page.getByRole('textbox', { name: 'Name', exact: true })
		).toHaveValue('photos');
		const inspector = page.locator('.lzb-block-builder-inspector');
		const back = inspector.getByRole('button', {
			name: 'Block',
			exact: true,
		});
		await back.click();
		await inspector
			.getByRole('button', { name: 'Add control', exact: true })
			.click();
		await expect(search).toBeFocused();
		await page.keyboard.press('ArrowDown');
		await expect(
			page.getByRole('button', { name: 'Text', exact: true }).first()
		).toBeFocused();
		await page.keyboard.press('ArrowRight');
		await page.keyboard.press('Enter');

		await expect(label).toBeFocused();
		await expect(label).toHaveValue('Image');
		control = await getSelectedControl(page);
		expect(control.type).toBe('image');

		const data = await getBlockData(page);
		expect(
			Object.values(data.controls).map((item) => [item.type, item.name])
		).toEqual([
			['gallery', 'photos'],
			['image', 'image'],
		]);

		await back.click();
		const photos = inspector.getByRole('button', {
			name: 'Edit Photos',
			exact: true,
		});
		await photos.focus();
		await page.keyboard.press('ArrowDown');
		await expect(label).toHaveValue('Image');
		await back.click();
		await expect(
			inspector.getByRole('button', { name: 'Edit Image', exact: true })
		).toBeFocused();
	});

	test('groups the control settings and labels the toggles', async ({
		page,
		context,
		editor,
		admin,
		requestUtils,
	}) => {
		await context.grantPermissions(['clipboard-read', 'clipboard-write']);

		const blockID = await createBlock({
			requestUtils,
			title: 'Test Control Inspector Block',
			slug: 'test-control-inspector-block',
			code: '<p>{{title}}</p>',
			controls: {
				control_title: {
					type: 'text',
					name: 'title',
					label: 'Title',
					placement: 'content',
					child_of: '',
					required: 'true',
				},
			},
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		await page
			.getByRole('tab', { name: 'Content Controls', exact: true })
			.click();
		await editor.canvas
			.locator('.lzb-block-builder-controls-item-label', {
				hasText: 'Title',
			})
			.click();

		const sidebar = page.locator(
			'.lzb-block-builder-controls-item-settings'
		);

		// Header: label and type.
		const header = sidebar.locator('.lzb-block-builder-control-card');
		await expect(header.getByRole('heading')).toHaveText('Title');
		await expect(header.locator('code')).toHaveCount(0);

		// The name in the list copies itself and shows a check for a second.
		const copyName = editor.canvas.getByRole('button', {
			name: 'Copy name title',
		});
		await copyName.click();
		await expect(
			editor.canvas.getByRole('button', { name: 'Copied' })
		).toBeVisible();
		expect(
			await page.evaluate(() => window.navigator.clipboard.readText())
		).toBe('title');
		await expect(copyName).toBeVisible({ timeout: 3000 });

		// Three groups instead of a panel per setting.
		await expect(
			sidebar.getByRole('button', { name: 'Settings', exact: true })
		).toBeVisible();
		await expect(
			sidebar.getByRole('button', { name: 'Layout', exact: true })
		).toBeVisible();
		await expect(
			sidebar.getByRole('heading', { name: 'Behavior' })
		).toBeVisible();
		await expect(
			sidebar.getByRole('radio', { name: 'Inspector', exact: true })
		).toBeVisible();
		await expect(sidebar).not.toContainText('Lazy Blocks Pro');

		// Behavior shows the toggles in use, the menu adds the others.
		await expect(
			sidebar.getByRole('checkbox', { name: 'Required' })
		).toBeChecked();
		await sidebar.getByRole('button', { name: 'Behavior options' }).click();
		await page
			.getByRole('menuitemcheckbox', {
				name: 'Hide until the block is selected',
			})
			.click();
		await page.keyboard.press('Escape');
		await sidebar
			.getByRole('checkbox', { name: 'Hide until the block is selected' })
			.check();

		let control = await getSelectedControl(page);
		expect(control.hide_if_not_selected).toBe('true');

		// Placement as a segmented control.
		await sidebar.getByRole('radio', { name: 'Both', exact: true }).click();
		control = await getSelectedControl(page);
		expect(control.placement).toBe('both');

		// The type changes from the header.
		await header.getByRole('button', { name: /Change type/ }).click();
		const typeSearch = page.getByRole('searchbox', {
			name: 'Search control types',
		});
		await typeSearch.fill('Inner Blocks');
		await expect(page.getByText('No control types found.')).toBeVisible();
		await typeSearch.fill('Text Area');
		await page
			.getByRole('button', { name: 'Text Area', exact: true })
			.click();
		control = await getSelectedControl(page);
		expect(control.type).toBe('textarea');
		expect(control.name).toBe('title');
	});

	test('shows changed supports only and resets them', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Supports Block',
			slug: 'test-supports-block',
			code: '<p>Supports</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		const supports = page.locator('.lzb-block-builder-supports');

		// All supports use their defaults, so no toggle is shown.
		await expect(supports.getByRole('checkbox')).toHaveCount(0);

		await supports
			.getByRole('button', { name: 'Supports options' })
			.click();

		// The menu lists the supports A-Z.
		const menuLabels = await page
			.getByRole('menuitemcheckbox')
			.allTextContents();
		expect(menuLabels.length).toBeGreaterThan(1);
		expect(menuLabels).toEqual(
			[...menuLabels].sort((a, b) => a.localeCompare(b))
		);

		await page.getByRole('menuitemcheckbox', { name: 'Anchor' }).click();
		await page.keyboard.press('Escape');

		await supports.getByRole('checkbox', { name: 'Anchor' }).check();
		expect((await getBlockData(page)).supports_anchor).toBe(true);

		await supports
			.getByRole('button', { name: 'Supports options' })
			.click();
		await page.getByRole('menuitem', { name: 'Reset all' }).click();
		await page.keyboard.press('Escape');

		expect((await getBlockData(page)).supports_anchor).toBe(false);
		await expect(supports.getByRole('checkbox')).toHaveCount(0);

		// Ghost Kit supports work the same way.
		await page
			.getByRole('button', { name: 'Edit block', exact: true })
			.click();
		const ghostKit = page.locator('.lzb-block-builder-supports-ghost-kit');
		await expect(ghostKit.getByRole('checkbox')).toHaveCount(0);
		await ghostKit
			.getByRole('button', { name: 'Supports Ghost Kit options' })
			.click();
		await page.getByRole('menuitemcheckbox', { name: 'Effects' }).click();
		await page.keyboard.press('Escape');
		await ghostKit.getByRole('checkbox', { name: 'Effects' }).check();
		expect((await getBlockData(page)).supports_ghostkit_effects).toBe(true);
	});

	test('edits the title and slug under Edit block', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Card Block',
			slug: 'test-card-block',
			description: 'Card description',
			code: '<p>Card</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		const inspector = page.locator('.lzb-block-builder-inspector');
		await expect(
			inspector.locator('.lzb-block-builder-block-summary')
		).toContainText('Card description');
		await inspector
			.getByRole('button', { name: 'Edit block', exact: true })
			.click();
		await inspector
			.getByRole('textbox', { name: 'Title', exact: true })
			.fill('Renamed card');
		await inspector
			.getByRole('textbox', { name: 'Slug' })
			.fill('renamed-card');
		await inspector
			.getByRole('button', { name: 'Block', exact: true })
			.click();
		await expect(
			inspector.locator('.lzb-block-builder-block-summary')
		).toContainText('Renamed card');
		expect((await getBlockData(page)).slug).toBe('renamed-card');
	});

	test('types into style variations and removes them', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Style Variations Block',
			slug: 'test-style-variations-block',
			code: '<p>Styles</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		await page
			.getByRole('button', { name: 'Edit block', exact: true })
			.click();
		await page
			.getByRole('button', { name: 'Style Variations', exact: true })
			.click();
		const addButton = page.getByRole('button', {
			name: '+ Add Style Variation',
		});
		const rows = page.locator(
			'.lzb-block-builder-controls-item-settings-choices-item'
		);

		// Type key by key: every keystroke must reach the input, not only the store.
		await addButton.click();
		await rows.nth(0).getByPlaceholder('Name').pressSequentially('outline');
		await rows
			.nth(0)
			.getByPlaceholder('Label')
			.pressSequentially('Outline');
		await addButton.click();
		await rows.nth(1).getByPlaceholder('Name').pressSequentially('solid');

		await expect(rows.nth(0).getByPlaceholder('Name')).toHaveValue(
			'outline'
		);
		await expect(rows.nth(0).getByPlaceholder('Label')).toHaveValue(
			'Outline'
		);
		await expect(rows.nth(1).getByPlaceholder('Name')).toHaveValue('solid');
		expect((await getBlockData(page)).styles).toEqual([
			{ name: 'outline', label: 'Outline' },
			{ name: 'solid', label: '' },
		]);

		await rows
			.nth(0)
			.locator(
				'.lzb-block-builder-controls-item-settings-choices-item-remove'
			)
			.click();

		await expect(rows).toHaveCount(1);
		await expect(rows.nth(0).getByPlaceholder('Name')).toHaveValue('solid');
		expect((await getBlockData(page)).styles).toEqual([
			{ name: 'solid', label: '' },
		]);
	});

	test('reopens settings for the same content control after closing the sidebar', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Reopen Inspector',
			slug: 'test-reopen-inspector',
			code: '<p>Settings preview</p>',
			codeSingleOutput: true,
			controls: {
				control_title: {
					type: 'text',
					name: 'title',
					label: 'Content title',
					placement: 'content',
					child_of: '',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		await page
			.getByRole('tab', { name: 'Content Controls', exact: true })
			.click();
		const control = editor.canvas.getByRole('button', {
			name: 'Content title',
			exact: true,
		});
		const inspector = page.locator('.lzb-block-builder-inspector');
		const label = inspector.getByRole('textbox', {
			name: 'Label',
			exact: true,
		});
		await control.click();
		await expect(label).toHaveValue('Content title');
		await inspector
			.getByRole('button', { name: 'Close settings', exact: true })
			.click();
		await expect(inspector).toBeHidden();

		await control.click();
		await expect(label).toHaveValue('Content title');
	});

	test('keeps the preview viewport stable for a full-height block', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Full Height Preview',
			slug: 'test-full-height-preview',
			code: '<div style="height:100vh"><h2>Full-height content</h2></div><p>Trailing text</p>',
			codeSingleOutput: true,
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const frame = editor.canvas.locator('iframe[title="Block preview"]');
		await expect(
			editor.canvas
				.frameLocator('iframe[title="Block preview"]')
				.getByRole('heading', { name: 'Full-height content' })
		).toBeVisible();
		const { heights, viewport } = await frame.evaluate(async (element) => {
			const view = element.ownerDocument.defaultView;
			const heights = [];
			for (let index = 0; index < 8; index++) {
				await new Promise((resolve) =>
					view.requestAnimationFrame(resolve)
				);
				heights.push(element.offsetHeight);
			}
			return { heights, viewport: view.innerHeight };
		});
		expect([...new Set(heights)]).toEqual([viewport]);
	});

	for (const [height, fittedHeight] of [
		['50vh', 1000],
		['round(down, 75vh, 1px)', 1997],
	]) {
		test(`continues auto-sizing when a viewport-height block converges (${height})`, async ({
			page,
			editor,
			admin,
			requestUtils,
		}) => {
			const blockID = await createBlock({
				requestUtils,
				title: 'Test Converging Preview',
				slug: 'test-converging-preview',
				code: `<div style="height:${height};display:flow-root"><h2>Viewport-height content</h2></div><div style="height:500px">Trailing content</div>`,
				codeSingleOutput: true,
			});
			await openBlockBuilder({ page, editor, admin, blockID });
			const frame = editor.canvas.locator(
				'iframe[title="Block preview"]'
			);
			await expect(
				editor.canvas
					.frameLocator('iframe[title="Block preview"]')
					.getByRole('heading', { name: 'Viewport-height content' })
			).toBeVisible();
			await expect
				.poll(() => frame.evaluate((element) => element.clientHeight))
				.toBe(fittedHeight);
		});
	}

	test('renders the block in a frameless preview', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		await page.route(
			/\/wp-admin\/css\/common(?:\.min)?\.css(?:\?|$)/,
			async (route) => {
				const response = await route.fetch();
				await route.fulfill({
					response,
					body: `${await response.text()}\n.preview-styles-proof { letter-spacing: 2px; }`,
				});
			}
		);

		const blockID = await createBlock({
			requestUtils,
			title: 'Test Preview Styles Block',
			slug: 'test-preview-styles-block',
			code: '<p class="preview-styles-proof">Preview paragraph</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		const paragraph = editor.canvas
			.frameLocator('iframe[title="Block preview"]')
			.getByText('Preview paragraph');
		await expect(paragraph).toBeVisible();
		await expect(paragraph).toHaveCSS('letter-spacing', '2px');

		const frame = editor.canvas.locator('iframe[title="Block preview"]');
		await expect(frame).toHaveCSS('border-top-width', '0px');
		await expect(frame.locator('..')).toHaveCSS('border-top-width', '0px');
		await expect(frame.locator('..')).toHaveCSS('padding-top', '0px');
	});
});
