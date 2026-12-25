/**
 * WordPress dependencies
 */
import { chmod, mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises';
import { basename, join } from 'node:path';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { publishBlockBuilder } from '../utils/block-builder';
import { THEME_BLOCKS } from '../utils/config';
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

	test('goes through the setup wizard with the keyboard', async ({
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
		const press = async (name) => {
			const button = editor.canvas.getByRole('button', {
				name,
				exact: true,
			});
			await expect(async () => {
				await page.keyboard.press('Tab');
				await expect(button).toBeFocused({ timeout: 100 });
			}).toPass({ intervals: [10] });
			await page.keyboard.press('Enter');
		};
		const step = (name) => editor.canvas.getByRole('group', { name });

		await page
			.getByRole('region', { name: 'Editor top bar' })
			.getByRole('button', { name: 'Options', exact: true })
			.focus();
		await press('Alert');
		await press('Continue');
		await expect(step('Set Block Title')).toBeFocused();
		await press('Previous Step');
		await expect(step('Choose Template')).toBeFocused();
		await press('Continue');
		await press('Continue');
		await expect(step('Set Additional Options')).toBeFocused();
		await press('Finish');

		await expect(
			page.getByRole('heading', { name: 'Alert Block' })
		).toBeVisible();
		await expect(
			editor.canvas.locator('.lzb-block-builder-canvas')
		).toBeFocused();
	});

	test('uses the URL of the image in the Testimonials template', async ({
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
		await editor.canvas
			.getByRole('button', { name: 'Testimonials', exact: true })
			.click();
		await editor.canvas
			.getByRole('button', { name: 'Continue', exact: true })
			.click();
		await editor.canvas
			.getByRole('button', { name: 'Continue', exact: true })
			.click();
		await editor.canvas
			.getByRole('button', { name: 'Finish', exact: true })
			.click();
		await expect
			.poll(() =>
				page.evaluate(
					() =>
						wp.data.select('lazy-blocks/block-data').getBlockData()
							.code_frontend_html
				)
			)
			.toContain('src="{{avatar.url}}"');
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
		const filter = page.getByLabel('Filter by storage');
		const source = page.locator('thead .column-source');
		await admin.visitAdminPage(
			'edit.php',
			'post_type=lazyblocks&source=theme'
		);
		await expect(page.locator(`#post-${id}`)).toBeVisible();
		await expect(filter).toHaveCount(0);
		await expect(source).toHaveCount(0);

		await mkdir(THEME_BLOCKS, { recursive: true });
		const directory = await mkdtemp(join(THEME_BLOCKS, 'source-filter-'));
		try {
			await chmod(directory, 0o755);
			const slug = `lazyblock/${basename(directory).toLowerCase()}`;
			await writeFile(
				join(directory, 'lazy-block.json'),
				JSON.stringify({
					version: 1,
					slug,
					title: 'Theme source sample',
				})
			);
			await writeFile(
				join(directory, 'block.html'),
				'<p>Theme sample</p>'
			);
			await admin.visitAdminPage('edit.php', 'post_type=lazyblocks');
			await expect(source).toBeVisible();
			await expect(
				page.getByRole('link', { name: 'Theme source sample' })
			).toBeVisible();
			await filter.selectOption('site');
			await page
				.getByRole('button', { name: 'Filter', exact: true })
				.click();
			await expect(page).toHaveURL(/source=site/);
			await expect(
				page.getByRole('link', { name: 'Theme source sample' })
			).toHaveCount(0);
			await expect(page.locator(`#post-${id} .toggle-row`)).toHaveCount(
				1
			);
			await page.locator(`#post-${id} input[type="checkbox"]`).check();
			await page
				.locator('#bulk-action-selector-top')
				.selectOption('deactivate');
			await page.locator('#doaction').click();
			await expect(page.locator(`#post-${id} .post-state`)).toHaveText(
				'Inactive'
			);
		} finally {
			await rm(directory, { recursive: true, force: true });
		}
	});
});
