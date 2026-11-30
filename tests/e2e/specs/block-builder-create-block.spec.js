/**
 * WordPress dependencies
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { publishBlockBuilder } from '../utils/block-builder';
import { createBlock } from '../utils/create-block';
import { createNewPost } from '../utils/create-new-post';
import { removeAllBlocks } from '../utils/remove-all-blocks';

test.describe('block builder create block', () => {
	test.afterEach(async ({ requestUtils }) => {
		await removeAllBlocks({ requestUtils });
	});

	test('make sure editor API is available in block builder UI', async ({
		page,
		admin,
	}) => {
		// We should add this API always even when no blocks available.
		// It is used in the Pro plugin controls.
		await admin.visitAdminPage('post-new.php?post_type=lazyblocks');

		const apiAvailable = await page.evaluate(async () => {
			return !!wp.data.select('lazy-blocks/components');
		});

		await expect(apiAvailable).toEqual(true);
	});

	test('create block manually in block builder UI', async ({
		page,
		editor,
		admin,
	}) => {
		await createNewPost({
			admin,
			page,
			postType: 'lazyblocks',
			title: '',
			status: 'publish',
		});

		await editor.canvas.getByRole('button', { name: 'Continue' }).click();

		await editor.canvas
			.getByLabel('Title', { exact: true })
			.fill('Test Block');

		await editor.canvas.getByRole('button', { name: 'Continue' }).click();

		await editor.canvas.getByRole('button', { name: 'Finish' }).click();

		await publishBlockBuilder({ page });

		let postID = await page.locator('input[name="post_ID"]').inputValue();
		postID = typeof postID === 'string' ? parseInt(postID, 10) : null;

		// Check for this block in the lazyblocks posts list admin.
		await admin.visitAdminPage('edit.php?post_type=lazyblocks');

		await expect(page.locator(`#post-${postID}`)).toBeVisible();
	});

	test('runs bulk actions after filtering the Site blocks', async ({
		admin,
		page,
		requestUtils,
	}) => {
		const id = await createBlock({
			requestUtils,
			title: 'Filtered Site block',
			slug: 'filtered-site-block',
			code: '<p>Site block</p>',
		});
		await admin.visitAdminPage('edit.php?post_type=lazyblocks');
		await page.getByLabel('Filter by storage').selectOption('site');
		await page.getByRole('button', { name: 'Filter', exact: true }).click();
		await expect(page).toHaveURL(/source=site/);
		await expect(page.locator(`#post-${id} .toggle-row`)).toHaveCount(1);
		await page.locator(`#post-${id} input[type="checkbox"]`).check();
		await page
			.locator('#bulk-action-selector-top')
			.selectOption('deactivate');
		await page.locator('#doaction').click();
		await expect(page.locator(`#post-${id} .post-state`)).toHaveText(
			'Inactive'
		);
	});
});
