import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { createNewPost } from '../utils/create-new-post';

test('keeps existing templates editable and hides admin creation', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	const path = '/wp/v2/lazyblocks_templates';
	const title = 'Legacy page starter';
	const template = await requestUtils.rest({
		path,
		method: 'POST',
		data: {
			title,
			status: 'publish',
			content:
				'<!-- wp:paragraph --><p>Saved starter</p><!-- /wp:paragraph -->',
			meta: {
				_lzb_template_post_types: ['page'],
				_lzb_template_lock: 'all',
				_lzb_template_blocks: encodeURIComponent(
					JSON.stringify([
						['core/paragraph', { content: 'Saved starter' }],
					])
				),
			},
		},
	});

	try {
		await admin.visitAdminPage(
			'edit.php',
			'post_type=lazyblocks_templates'
		);
		await expect(
			page.getByRole('link', { name: title, exact: true })
		).toBeVisible();
		await expect(
			page.locator('.lzb-admin-toolbar-tab.is-active')
		).toHaveText('Templates');
		await expect(
			page.getByRole('link', { name: 'Add New Template' })
		).toHaveCount(0);
		await expect(
			page.locator(
				'a[href*="post-new.php?post_type=lazyblocks_templates"]'
			)
		).toHaveCount(0);
		await expect(
			page.getByText('Lazy Blocks post templates are deprecated.', {
				exact: false,
			})
		).toBeVisible();

		const response = await page.goto(
			'/wp-admin/post-new.php?post_type=lazyblocks_templates'
		);
		expect(response.status()).toBe(403);

		await admin.visitAdminPage(
			'post.php',
			`post=${template.id}&action=edit`
		);
		await expect(editor.canvas.getByText('Saved starter')).toBeEditable();

		await createNewPost({ admin, page, postType: 'page' });
		await expect(editor.canvas.getByText('Saved starter')).toBeVisible();
		await expect
			.poll(() =>
				page.evaluate(() =>
					window.wp.data.select('core/block-editor').getTemplateLock()
				)
			)
			.toBe('all');

		await page.goto('/');
		await expect(page.locator('#wp-admin-bar-new-content')).toBeAttached();
		await expect(
			page.locator('#wp-admin-bar-new-lazyblocks_templates')
		).toHaveCount(0);
	} finally {
		await requestUtils.rest({
			path: `${path}/${template.id}`,
			method: 'DELETE',
			params: { force: true },
		});
	}
});

test('keeps a setting changed before the content', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	const path = '/wp/v2/lazyblocks_templates';
	const template = await requestUtils.rest({
		path,
		method: 'POST',
		data: {
			title: 'Locked starter',
			status: 'draft',
			content:
				'<!-- wp:paragraph --><p>Starter</p><!-- /wp:paragraph -->',
			meta: { _lzb_template_lock: 'all' },
		},
	});

	try {
		await admin.visitAdminPage(
			'post.php',
			`post=${template.id}&action=edit`
		);
		await editor.setPreferences('core/edit-post', { welcomeGuide: false });
		await editor.openDocumentSettingsSidebar();
		await page.getByRole('button', { name: 'Template Settings' }).click();
		await page.getByLabel('Template Lock').selectOption('insert');
		await editor.canvas
			.getByText('Starter', { exact: true })
			.fill('Changed starter');
		// The editor copies the blocks to the meta half a second after a change.
		await page.waitForTimeout(700);
		await editor.saveDraft();

		const { meta } = await requestUtils.rest({
			path: `${path}/${template.id}`,
			params: { context: 'edit' },
		});
		expect(meta._lzb_template_lock).toBe('insert');
		expect(decodeURIComponent(meta._lzb_template_blocks)).toContain(
			'Changed starter'
		);
	} finally {
		await requestUtils.rest({
			path: `${path}/${template.id}`,
			method: 'DELETE',
			params: { force: true },
		});
	}
});

test('keeps blocks of a template that has them in the meta only', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	const path = '/wp/v2/lazyblocks_templates';
	const template = await requestUtils.rest({
		path,
		method: 'POST',
		data: {
			title: 'Imported starter',
			status: 'draft',
			meta: {
				_lzb_template_post_types: ['page'],
				_lzb_template_blocks: encodeURIComponent(
					JSON.stringify([
						[
							'core/group',
							{},
							[
								[
									'core/paragraph',
									{ content: 'Imported text' },
								],
								['acme/not-installed', {}],
							],
						],
						['core/separator'],
					])
				),
			},
		},
	});

	try {
		await admin.visitAdminPage(
			'post.php',
			`post=${template.id}&action=edit`
		);
		await editor.setPreferences('core/edit-post', { welcomeGuide: false });
		await expect(editor.canvas.getByText('Imported text')).toBeEditable();
		// The editor copies the blocks to the meta half a second after a change.
		await page.waitForTimeout(700);
		await editor.saveDraft();

		const saved = await requestUtils.rest({
			path: `${path}/${template.id}`,
			params: { context: 'edit' },
		});
		const [group, separator] = JSON.parse(
			decodeURIComponent(saved.meta._lzb_template_blocks)
		);
		expect(group[0]).toBe('core/group');
		expect(group[2].map(([name]) => name)).toEqual(['core/paragraph']);
		expect(separator[0]).toBe('core/separator');
		expect(saved.content.raw).toContain('Imported text');
	} finally {
		await requestUtils.rest({
			path: `${path}/${template.id}`,
			method: 'DELETE',
			params: { force: true },
		});
	}
});

test('a template saved without blocks opens with nothing to save', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	const path = '/wp/v2/lazyblocks_templates';
	const template = await requestUtils.rest({
		path,
		method: 'POST',
		data: {
			title: 'Empty starter',
			status: 'publish',
			meta: { _lzb_template_blocks: encodeURIComponent('[]') },
		},
	});

	try {
		await admin.visitAdminPage(
			'post.php',
			`post=${template.id}&action=edit`
		);
		await editor.setPreferences('core/edit-post', { welcomeGuide: false });
		await editor.openDocumentSettingsSidebar();
		await expect(
			page.getByRole('button', { name: 'Template Settings' })
		).toBeVisible();
		expect(
			await page.evaluate(() =>
				window.wp.data.select('core/editor').isEditedPostDirty()
			)
		).toBe(false);
	} finally {
		await requestUtils.rest({
			path: `${path}/${template.id}`,
			method: 'DELETE',
			params: { force: true },
		});
	}
});
