/**
 * WordPress dependencies
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { openBlockBuilder, saveBlockBuilder } from '../utils/block-builder';
import { createBlock } from '../utils/create-block';
import { removeAllBlocks } from '../utils/remove-all-blocks';

test.describe('block revisions', () => {
	test.afterEach(async ({ requestUtils }) => {
		await removeAllBlocks({ requestUtils });
	});

	test('an earlier version of the code can be restored from the builder', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Revisions Block',
			slug: 'test-revisions-block',
			code: '<p>First</p>',
			codeSingleOutput: true,
		});
		const preview = editor.canvas.frameLocator(
			'iframe[title="Block preview"]'
		);

		await openBlockBuilder({ page, editor, admin, blockID });
		await page.evaluate(() =>
			window.wp.data
				.dispatch('lazy-blocks/block-data')
				.updateBlockData({ code_frontend_html: '<p>Second</p>' })
		);
		await expect(
			page.getByRole('button', { name: 'Save', exact: true })
		).toBeEnabled();
		await saveBlockBuilder({ page });
		await page.reload();
		await expect(
			preview.getByText('Second', { exact: true })
		).toBeVisible();

		await page.getByRole('button', { name: 'Block options' }).click();
		await page
			.getByRole('menuitem', { name: 'Revisions', exact: true })
			.click();
		await page.getByRole('button', { name: 'Previous' }).click();
		await page
			.getByRole('button', { name: 'Restore This Revision' })
			.click();
		await page.waitForURL(/post\.php/);

		await expect(preview.getByText('First', { exact: true })).toBeVisible();
	});
});
