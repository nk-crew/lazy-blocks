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
		await expect(editor.canvas.locator('.ace_content')).toContainText(
			'Workspace sample'
		);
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
			code: '<h2>{{message}}</h2>',
			codeSingleOutput: true,
			controls: {
				control_message: {
					type: 'text',
					name: 'message',
					label: 'Message',
					placement: 'inspector',
					child_of: '',
					default: 'Default message',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const output = editor.canvas
			.frameLocator('iframe[title="Block preview"]')
			.getByRole('heading');
		await expect(output).toHaveText('Default message');
		await editor.canvas
			.getByRole('button', { name: 'Test values', exact: true })
			.click();
		const inspector = page.locator('.lzb-block-builder-inspector');
		await inspector
			.getByRole('textbox', { name: 'Message', exact: true })
			.fill('Sample message');
		await expect(output).toHaveText('Sample message');
		await expect(
			page.getByRole('button', { name: 'Save', exact: true })
		).toBeDisabled();
		await inspector
			.getByRole('button', { name: 'Reset', exact: true })
			.click();
		await expect(output).toHaveText('Default message');
	});
});
