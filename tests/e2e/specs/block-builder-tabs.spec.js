/**
 * WordPress dependencies
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { openBlockBuilder } from '../utils/block-builder';
import { createBlock } from '../utils/create-block';
import { removeAllBlocks } from '../utils/remove-all-blocks';

test.describe('block builder tabs', () => {
	test.afterEach(async ({ requestUtils }) => {
		await removeAllBlocks({ requestUtils });
	});

	test('keeps each tab icon and label on one line', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Tabs Block',
			slug: 'test-tabs-block',
			code: '<p>Tabs</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		const tabs = page
			.getByRole('tablist', { name: 'Workspace' })
			.getByRole('tab');
		await expect(tabs.first()).toBeVisible();
		expect(await tabs.count()).toBeGreaterThanOrEqual(4);

		const layouts = await tabs.evaluateAll((elements) =>
			elements.map((tab) => {
				const svg = tab.querySelector('svg');
				const icon = svg.getBoundingClientRect();
				const label = document.createRange();
				label.selectNodeContents(svg.parentNode);
				label.setStartAfter(svg);

				return {
					text: tab.textContent.trim(),
					iconTop: icon.top,
					iconBottom: icon.bottom,
					lines: [...label.getClientRects()].map((rect) => ({
						top: rect.top,
						bottom: rect.bottom,
					})),
				};
			})
		);

		for (const { text, iconTop, iconBottom, lines } of layouts) {
			// Every line box of the label overlaps the icon vertically, so the
			// label sits beside the icon instead of wrapping below it.
			expect(lines.length, text).toBeGreaterThan(0);
			for (const line of lines) {
				expect(line.top, text).toBeLessThan(iconBottom);
				expect(line.bottom, text).toBeGreaterThan(iconTop);
			}
		}
	});

	test('opens Preview first and adds editor files and content controls on demand', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Workspace',
			slug: 'test-workspace',
			code: '<p>Workspace sample</p>',
			codeSingleOutput: true,
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const workspace = page.getByRole('tablist', { name: 'Workspace' });
		const preview = workspace.getByRole('tab', { name: 'Preview' });
		const content = workspace.getByRole('tab', {
			name: 'Content Controls',
		});
		const add = page.getByRole('button', { name: 'Add to workspace' });
		await expect(preview).toHaveAttribute('aria-selected', 'true');
		await expect(content).toHaveCount(0);
		await add.click();
		await page
			.getByRole('menuitem', { name: 'editor.html', exact: true })
			.click();
		await expect(
			workspace.getByRole('tab', { name: 'editor.html' })
		).toHaveAttribute('aria-selected', 'true');
		const code = editor.canvas.locator('.ace_editor');
		await expect(code).toBeVisible();
		expect(
			await code.evaluate((element) => element.env.editor.getValue())
		).toBe('');
		const visibility = editor.canvas.getByRole('button', {
			name: /Code Output in Editor/,
		});
		await visibility.click();
		await page
			.getByRole('menuitemradio', { name: 'Hidden', exact: true })
			.click();
		await expect(
			workspace.getByRole('tab', { name: 'editor.html' })
		).toHaveCount(0);
		await expect(preview).toHaveAttribute('aria-selected', 'true');
		await add.click();
		await page
			.getByRole('menuitem', { name: 'Content control', exact: true })
			.click();
		await page
			.getByRole('searchbox', { name: 'Search control types' })
			.fill('Text');
		await page.getByRole('button', { name: 'Text', exact: true }).click();
		await expect(content).toHaveAttribute('aria-selected', 'true');
		await expect(
			editor.canvas.locator('[data-control-name="text"]')
		).toBeVisible();
	});

	test('starts Preview with the published template and follows the editor file once selected', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Preview Context',
			slug: 'test-preview-context',
			code: '<figure useBlockProps>Published output</figure>',
			editorCode: '<figure>Editor output</figure>',
		});
		await openBlockBuilder({ page, editor, admin, blockID });

		const output = editor.canvas.frameLocator(
			'iframe[title="Block preview"]'
		);
		await expect(
			output.locator('figure.wp-block-lazyblock-test-preview-context')
		).toHaveText('Published output');

		await page
			.getByRole('tab', { name: 'editor.html', exact: true })
			.click();
		await page.getByRole('tab', { name: 'Preview', exact: true }).click();
		await expect(output.locator('figure')).toHaveText('Editor output');
	});

	test('uses temporary field values in Preview and restores the defaults', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Preview Values',
			slug: 'test-preview-values',
			code: '<h2>{{headline}}</h2>',
			codeSingleOutput: true,
			controls: {
				control_message: {
					type: 'text',
					name: 'headline',
					label: 'Message',
					placement: 'inspector',
					child_of: '',
					default: 'Default message',
					save_in_meta: 'true',
					save_in_meta_name: 'message',
				},
				control_other: {
					type: 'text',
					name: 'message',
					label: 'Other field',
					placement: 'inspector',
					child_of: '',
					default: 'Other message',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const output = editor.canvas
			.frameLocator('iframe[title="Block preview"]')
			.getByRole('heading');
		await expect(output).toHaveText('Default message');
		const inspector = page.locator('.lzb-block-builder-inspector');
		await expect(
			editor.canvas.getByRole('button', {
				name: 'Test values',
				exact: true,
			})
		).toHaveCount(0);
		await inspector
			.getByRole('button', { name: 'Test values', exact: true })
			.click();
		await inspector
			.getByRole('textbox', { name: 'Message', exact: true })
			.fill('Sample message');
		await expect(output).toHaveText('Sample message');
		await expect(
			inspector.getByRole('textbox', { name: 'Message', exact: true })
		).toHaveValue('Sample message');
		await expect(
			page.getByRole('button', { name: 'Save', exact: true })
		).toBeDisabled();
		await inspector
			.getByRole('button', { name: 'Reset', exact: true })
			.click();
		await expect(output).toHaveText('Default message');
	});

	test('keeps a new inspector control in the group that added it', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Inspector Groups',
			slug: 'test-inspector-groups',
			code: '<p>Groups</p>',
			codeSingleOutput: true,
			controls: {
				control_accent: {
					type: 'text',
					name: 'accent',
					label: 'Accent',
					placement: 'inspector',
					child_of: '',
					group: 'styles',
				},
				control_advanced: {
					type: 'text',
					name: 'advanced',
					label: 'Advanced field',
					placement: 'inspector',
					child_of: '',
					group: 'advanced',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const inspector = page.locator('.lzb-block-builder-inspector');
		await inspector
			.getByRole('button', { name: 'Styles', exact: true })
			.click();
		await expect(
			inspector.getByRole('button', { name: 'Edit Accent' })
		).toBeVisible();
		await inspector
			.getByRole('button', { name: 'Add control', exact: true })
			.click();
		await page
			.getByRole('searchbox', { name: 'Search control types' })
			.fill('Text');
		await page.getByRole('button', { name: 'Text', exact: true }).click();
		await inspector
			.getByRole('textbox', { name: 'Label', exact: true })
			.fill('Second style');
		await inspector
			.getByRole('button', { name: 'Block', exact: true })
			.click();
		await expect(
			inspector.getByRole('button', { name: 'Edit Second style' })
		).toBeVisible();
		await inspector
			.getByRole('button', { name: 'Settings', exact: true })
			.click();
		await expect(
			inspector.getByRole('button', { name: 'Edit Second style' })
		).toHaveCount(0);
		const advanced = inspector.getByRole('button', {
			name: 'Advanced',
			exact: true,
		});
		await advanced.click();
		const field = inspector.getByRole('button', {
			name: 'Edit Advanced field',
		});
		await expect(field).toBeVisible();
		await field.click();
		await inspector
			.getByRole('button', { name: 'Block', exact: true })
			.click();
		await expect(field).toBeFocused();
	});
});
