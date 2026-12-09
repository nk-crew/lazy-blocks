import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { createBlock } from '../utils/create-block';
import { createNewPost } from '../utils/create-new-post';

test('hides link settings the URL control cannot store', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	await createBlock({
		requestUtils,
		title: 'URL settings fixture',
		slug: 'url-settings-fixture',
		code: '<p>URL settings fixture</p>',
		controls: {
			url: { type: 'url', name: 'url', placement: 'content' },
		},
	});
	await createNewPost({ admin, page });
	await editor.insertBlock({
		name: 'lazyblock/url-settings-fixture',
		attributes: { url: 'https://example.com/fixture' },
	});
	await editor.canvas.getByRole('button', { name: 'Edit URL' }).click();
	const dialog = page.getByRole('dialog', { name: 'URL Editor' });
	await expect(dialog).toBeVisible();
	await dialog.getByRole('button', { name: /edit/i }).click();
	await expect(dialog.getByText('Advanced', { exact: true })).toHaveCount(0);
});

test('clears a color stored in post meta', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	await createBlock({
		requestUtils,
		title: 'Saved color fixture',
		slug: 'saved-color-fixture',
		code: '<p>Saved color fixture</p>',
		controls: {
			color: {
				type: 'color',
				name: 'color',
				label: 'Fixture color',
				placement: 'content',
				save_in_meta: 'true',
				save_in_meta_name: 'fixture_color',
			},
		},
	});
	const fixture = await requestUtils.rest({
		path: '/wp/v2/posts',
		method: 'POST',
		data: {
			title: 'Saved color fixture',
			status: 'draft',
			content: '<!-- wp:lazyblock/saved-color-fixture /-->',
			meta: { fixture_color: '#123456' },
		},
	});
	await admin.visitAdminPage('post.php', `action=edit&post=${fixture.id}`);
	await page.waitForFunction(() =>
		wp.data.select('core/editor').__unstableIsEditorReady()
	);
	await editor.setPreferences('core/edit-post', { welcomeGuide: false });
	const color = editor.canvas.locator(
		'[data-lazyblocks-control-name="color"]'
	);
	await color.getByRole('button').click();
	await page.getByRole('button', { name: 'Clear', exact: true }).click();
	await expect
		.poll(() =>
			page.evaluate(
				() =>
					wp.data.select('core/editor').getEditedPostAttribute('meta')
						.fixture_color
			)
		)
		.toBe('');
	await editor.saveDraft();
	await expect
		.poll(async () => {
			const post = await requestUtils.rest({
				path: `/wp/v2/posts/${fixture.id}`,
				params: { context: 'edit' },
			});
			return post.meta.fixture_color;
		})
		.toBe('');
});
