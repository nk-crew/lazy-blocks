/**
 * WordPress dependencies
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { insertLazyBlock, openBlockBuilder } from '../utils/block-builder';
import { createBlock } from '../utils/create-block';
import { createNewPost } from '../utils/create-new-post';
import { removeAllBlocks } from '../utils/remove-all-blocks';

test.describe('URL control before WordPress 6.8', () => {
	test.beforeEach(async ({ page }) => {
		// WordPress 6.2 to 6.7 exports the link field only as
		// `__experimentalLinkControl`. The suite runs on a newer version, so
		// give the control the exports it gets there.
		await page.route('**/build/control-url.js*', async (route) => {
			const response = await route.fetch();
			await route.fulfill({
				response,
				body: `(() => {
					const { LinkControl, ...exports } = window.wp.blockEditor;
					window.wp.blockEditor = {
						...exports,
						__experimentalLinkControl: LinkControl,
					};
				})();
				${await response.text()}`,
			});
		});
	});

	test.afterEach(async ({ requestUtils }) => {
		await removeAllBlocks({ requestUtils });
	});

	test('opens in the builder and saves a link in the post editor', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test URL',
			slug: 'test-url',
			code: '<a class="test-url" href="{{link}}">Open</a>',
			codeSingleOutput: true,
			controls: {
				control_url: {
					type: 'url',
					name: 'link',
					label: 'Link',
					placement: 'inspector',
				},
			},
		});

		await openBlockBuilder({ page, editor, admin, blockID });
		await expect(
			page
				.locator('.lzb-block-builder-inspector')
				.locator('.block-editor-link-control')
		).toBeVisible();

		await createNewPost({ admin, page, title: 'Post with a link' });
		expect(
			await page.evaluate(() => 'LinkControl' in window.wp.blockEditor)
		).toBe(false);
		await insertLazyBlock({ page, editor, name: 'lazyblock/test-url' });
		await editor.openDocumentSettingsSidebar();

		const search = page
			.getByRole('region', { name: 'Editor settings' })
			.locator('.block-editor-link-control')
			.getByRole('combobox');
		await search.fill('https://example.com/page');
		await search.press('Enter');

		const postID = await editor.publishPost();
		await page.goto(`/?p=${postID}`);
		await expect(page.locator('.test-url')).toHaveAttribute(
			'href',
			'https://example.com/page'
		);
	});
});
