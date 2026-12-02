import { readFile } from 'node:fs/promises';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

const postType = 'lzb_field_group';
const key = '_lzb_field_group';

test('imports field groups in Export / Import and replaces a matching group only when selected', async ({
	admin,
	page,
	requestUtils,
}) => {
	const title = 'Imported reading notes';
	const updatedTitle = 'Updated reading notes';
	const definition = {
		version: 1,
		id: 'field-group-import-test',
		title,
		active: false,
		post_types: ['post'],
		controls: [
			{
				id: 'reading-note',
				name: 'lzb_import_reading_note',
				label: 'Reading note',
				type: 'text',
				location: 'document',
			},
		],
	};
	const panel = page.getByRole('region', { name: 'Import Field Group' });
	const submit = panel.getByRole('button', { name: 'Import Field Group' });
	const replace = panel.getByRole('checkbox', {
		name: 'Update the existing group with this ID',
	});
	const records = () =>
		requestUtils.rest({
			path: `/wp/v2/${postType}`,
			params: {
				context: 'edit',
				status: 'draft',
				search: 'reading notes',
			},
		});
	const select = (data) =>
		panel.getByLabel('Field group file').setInputFiles({
			name: 'reading-notes.json',
			mimeType: 'application/json',
			buffer: Buffer.from(JSON.stringify(data)),
		});
	try {
		await admin.visitAdminPage('edit.php', `post_type=${postType}`);
		await expect(page.getByLabel('Import field group JSON')).toHaveCount(0);
		await page.getByRole('link', { name: 'Import Field Group' }).click();
		await expect(
			page.getByRole('heading', { name: 'Export / Import' })
		).toBeVisible();
		await expect(submit).toBeDisabled();
		await expect(replace).not.toBeChecked();
		await expect(replace).toBeDisabled();

		const choose = panel.getByRole('button', { name: 'Select file' });
		await choose.focus();
		const chooser = page.waitForEvent('filechooser');
		await page.keyboard.press('Enter');
		await (await chooser).setFiles({
			name: 'block.zip',
			mimeType: 'application/zip',
			buffer: Buffer.from('Wrong format'),
		});
		await expect(panel.getByRole('alert')).toHaveText(
			'Choose one JSON file.'
		);
		await expect(submit).toBeDisabled();

		await select({ ...definition, version: 99 });
		await submit.click();
		await expect(
			panel.getByText(/uses an unsupported version/)
		).toBeVisible();
		expect(await records()).toEqual([]);

		await select(definition);
		await expect(panel.getByRole('status')).toHaveText(
			'reading-notes.json'
		);
		await submit.click();
		await expect(
			page.getByRole('link', { name: title, exact: true })
		).toBeVisible();
		const [created] = await records();
		expect(JSON.parse(created.meta[key])).toMatchObject(definition);

		const updated = { ...definition, title: updatedTitle };
		await select(updated);
		await submit.click();
		await expect(
			panel.getByText(/A field group with this ID already exists/)
		).toBeVisible();
		expect(
			(await records()).map(({ id, title: item }) => [id, item.raw])
		).toEqual([[created.id, title]]);

		await select(updated);
		await replace.check();
		await select({ ...updated, title: 'Re-selected reading notes' });
		await expect(replace).not.toBeChecked();
		await select(updated);
		await replace.check();
		const imported = page.waitForResponse(
			(response) =>
				response.request().isNavigationRequest() &&
				response.request().method() === 'POST' &&
				response.url().includes('page=lazyblocks_tools')
		);
		await submit.click();
		expect((await imported).headers().location).toMatch(/^\/[^/]/);
		await expect(
			page.getByRole('link', { name: updatedTitle, exact: true })
		).toBeVisible();
		await expect(replace).not.toBeChecked();
		const updatedRecords = await records();
		expect(updatedRecords.map(({ id }) => id)).toEqual([created.id]);
		const stored = JSON.parse(updatedRecords[0].meta[key]);
		expect(stored).toMatchObject(updated);
		await expect(page).toHaveURL(
			new RegExp(`&lzb_field_group_imported=${created.id}(?:&|#|$)`)
		);
		const refreshed = await page.reload();
		expect(refreshed.request().method()).toBe('GET');
		await expect(
			panel.getByRole('link', { name: updatedTitle })
		).toBeVisible();
		const unsigned = new URL(page.url());
		unsigned.searchParams.delete('lzb_field_group_import_receipt');
		await page.goto(unsigned.href);
		await expect(submit).toBeDisabled();
		await expect(panel.getByText('Imported field group.')).toHaveCount(0);

		await admin.visitAdminPage('edit.php', `post_type=${postType}`);
		const row = page.getByRole('row').filter({ hasText: updatedTitle });
		await row.hover();
		const download = page.waitForEvent('download');
		await row.getByRole('link', { name: 'Export JSON' }).click();
		expect(
			JSON.parse(await readFile(await (await download).path(), 'utf8'))
		).toEqual(stored);
	} finally {
		for (const record of await records()) {
			await requestUtils.rest({
				method: 'DELETE',
				path: `/wp/v2/${postType}/${record.id}`,
				data: { force: true },
			});
		}
	}
});

async function openPanel(page, name) {
	const toggle = page.getByRole('button', { name, exact: true });
	if ((await toggle.getAttribute('aria-expanded')) !== 'true') {
		await toggle.click();
	}
}

async function pick(page, label) {
	await page
		.getByRole('searchbox', { name: 'Search control types' })
		.fill(label);
	await page.getByRole('button', { name: label, exact: true }).last().click();
}

async function save(page, label, route) {
	const response = page.waitForResponse(
		(result) =>
			decodeURIComponent(result.url()).includes(route) &&
			['POST', 'PUT'].includes(result.request().method())
	);
	await page.getByRole('button', { name: label, exact: true }).click();
	return response;
}

test('builds fields in every editor placement and saves two values on a post', async ({
	admin,
	page,
	requestUtils,
}) => {
	await admin.visitAdminPage('post-new.php', `post_type=${postType}`);
	const guide = page
		.locator('.components-guide')
		.getByRole('button', { name: 'Close', exact: true });
	await expect(page.locator('.lzb-field-group-sample')).toBeVisible();
	if (await guide.isVisible()) await guide.click();
	await expect(
		page.getByRole('heading', { name: 'A Field Guide to Tides' })
	).toBeVisible();

	await openPanel(page, 'Field group');
	await page
		.getByRole('textbox', { name: 'Title', exact: true })
		.fill('Book details');
	await openPanel(page, 'Book details');

	const documentPanel = page
		.getByRole('button', { name: 'Book details', exact: true })
		.locator('xpath=../..');
	const add = documentPanel.getByRole('button', { name: 'Add control' });
	await add.focus();
	await page.keyboard.press('Enter');
	await expect(
		page.getByRole('searchbox', { name: 'Search control types' })
	).toBeVisible();
	await page.keyboard.press('Escape');
	await expect(add).toBeFocused();
	await page.keyboard.press('Enter');
	await pick(page, 'Text');
	const label = page.getByLabel('Label', { exact: true });
	await expect(label).toBeFocused();
	await label.fill('ISBN');
	await page.getByRole('button', { name: 'Back to placement' }).click();
	const isbnPreview = documentPanel.getByRole('button', {
		name: 'Edit ISBN',
	});
	await expect(isbnPreview).toBeFocused();
	await expect(
		documentPanel.locator(
			'[inert] [data-lazyblocks-control-name="isbn"] input'
		)
	).toBeVisible();
	await page.keyboard.press('Space');
	await expect(label).toHaveText('ISBN');
	await expect(
		page.getByRole('button', { name: 'Back to placement' })
	).toBeFocused();
	await page.keyboard.press('Escape');
	await expect(isbnPreview).toBeFocused();

	await page.getByLabel('Author preview').check();
	const sample = documentPanel.getByRole('textbox', { name: 'ISBN' });
	await sample.fill('Sample ISBN');
	await expect(sample).toHaveValue('Sample ISBN');
	await expect(isbnPreview).toHaveCount(0);
	await expect(add).toHaveCount(0);
	await page.getByLabel('Author preview').uncheck();
	await expect(
		documentPanel.locator(
			'[inert] [data-lazyblocks-control-name="isbn"] input'
		)
	).toHaveValue('');

	const summary = page
		.locator('.lzb-field-group-summary')
		.getByRole('button', { name: 'Add control' });
	await summary.click();
	await expect(
		page.getByRole('button', { name: 'Image', exact: true })
	).toHaveCount(0);
	await pick(page, 'Toggle');
	await label.fill('Featured');
	await page.getByRole('button', { name: 'Back to placement' }).click();

	await page
		.getByRole('button', { name: 'Custom Fields', exact: true })
		.click();
	await page
		.locator('.lzb-field-group-custom-fields')
		.getByRole('button', { name: 'Add control', exact: true })
		.click();
	await pick(page, 'Text');
	await label.fill('Collection');
	await page.getByRole('button', { name: 'Back to placement' }).click();

	await page
		.getByRole('button', { name: 'Publish panels', exact: true })
		.click();
	const beforePanel = page
		.getByRole('button', { name: 'Before publishing', exact: true })
		.locator('xpath=../..');
	await beforePanel.getByRole('button', { name: 'Add control' }).click();
	await pick(page, 'Text');
	await label.fill('Editorial note');
	await page.getByRole('button', { name: 'Back to placement' }).click();
	const afterPanel = page
		.getByRole('button', { name: 'After publishing', exact: true })
		.locator('xpath=../..');
	await afterPanel.getByRole('button', { name: 'Add control' }).click();
	await pick(page, 'Text');
	await label.fill('Release note');
	await page.getByRole('button', { name: 'Back to placement' }).click();

	const saved = await save(page, 'Save draft', `wp/v2/${postType}/`);
	expect(saved.ok()).toBe(true);
	const record = await saved.json();
	const group = JSON.parse(record.meta[key]);
	expect(
		group.controls.map(({ name, location }) => [name, location])
	).toEqual([
		['isbn', 'document'],
		['featured', 'summary'],
		['collection', 'sidebar'],
		['editorial-note', 'pre_publish'],
		['release-note', 'post_publish'],
	]);

	await requestUtils.rest({
		method: 'POST',
		path: `/wp/v2/${postType}/${record.id}`,
		data: { status: 'publish' },
	});

	let postId;
	try {
		await admin.createNewPost({
			title: 'Shoreline guide',
			showWelcomeGuide: false,
		});
		postId = await page.evaluate(() =>
			wp.data.select('core/editor').getCurrentPostId()
		);
		await page.evaluate(() =>
			wp.data
				.dispatch('core/interface')
				.enableComplementaryArea('core', 'edit-post/document')
		);
		await openPanel(page, 'Book details');
		const isbn = page.locator(
			'[data-lazyblocks-control-name="isbn"] input'
		);
		await isbn.fill('9780123456789');
		await page
			.locator('[data-lazyblocks-control-name="featured"] input')
			.check();

		const savedPost = await save(page, 'Save draft', 'wp/v2/posts/');
		expect(savedPost.ok()).toBe(true);
		const post = await savedPost.json();
		expect(post.meta).toMatchObject({
			isbn: '9780123456789',
			featured: true,
		});
		expect(post.content.raw).toBe('');

		await page.reload();
		await page.evaluate(() =>
			wp.data
				.dispatch('core/interface')
				.enableComplementaryArea('core', 'edit-post/document')
		);
		await openPanel(page, 'Book details');
		await expect(isbn).toHaveValue('9780123456789');
		await expect(
			page.locator('[data-lazyblocks-control-name="featured"] input')
		).toBeChecked();
	} finally {
		if (postId) {
			await requestUtils.rest({
				method: 'DELETE',
				path: `/wp/v2/posts/${postId}`,
				data: { force: true },
			});
		}
		await requestUtils.rest({
			method: 'DELETE',
			path: `/wp/v2/${postType}/${record.id}`,
			data: { force: true },
		});
	}
});

test('returns keyboard focus while reordering and moving an existing field', async ({
	admin,
	page,
	requestUtils,
}) => {
	const definition = await requestUtils.rest({
		method: 'POST',
		path: `/wp/v2/${postType}`,
		data: {
			title: 'Order and placement',
			status: 'publish',
			meta: {
				[key]: JSON.stringify({
					id: 'order-and-placement',
					version: 1,
					post_types: ['post'],
					controls: [
						{
							id: 'one',
							name: 'lzb_order_one',
							label: 'Reference',
							help: 'Record the archive reference exactly as printed. Include the volume, folio, and edition if listed. '.repeat(
								7
							),
							type: 'textarea',
							location: 'document',
						},
						{
							id: 'two',
							name: 'lzb_order_two',
							label: 'Summary',
							type: 'text',
							location: 'summary',
						},
						{
							id: 'three',
							name: 'lzb_order_three',
							label: 'Reference',
							type: 'text',
							location: 'document',
						},
						{
							id: 'unavailable',
							name: 'lzb_order_repeater',
							label: 'Imported repeater',
							type: 'repeater',
							location: 'document',
						},
					],
				}),
			},
		},
	});
	try {
		await admin.visitAdminPage(
			'post.php',
			`post=${definition.id}&action=edit`
		);
		await expect(page.locator('.lzb-field-group-sample')).toBeVisible();
		const guide = page
			.locator('.components-guide')
			.getByRole('button', { name: 'Close', exact: true });
		if (await guide.isVisible()) await guide.click();
		await openPanel(page, 'Order and placement');
		const firstRow = page.locator('[data-control-id="one"]');
		const secondRow = page.locator('[data-control-id="three"]');
		const first = firstRow.getByRole('button', { name: 'Edit Reference' });
		const second = secondRow.getByRole('button', {
			name: 'Edit Reference',
		});
		const firstKey = firstRow.getByRole('button', {
			name: 'Copy name lzb_order_one',
		});
		const secondKey = secondRow.getByRole('button', {
			name: 'Copy name lzb_order_three',
		});
		await expect(firstKey).toHaveText('lzb_order_one');
		await expect(secondKey).toHaveText('lzb_order_three');
		await expect(second).toHaveAccessibleDescription('lzb_order_three');
		const unavailable = page.getByRole('button', {
			name: 'Edit Imported repeater',
		});
		const back = page.getByRole('button', { name: 'Back to placement' });
		await unavailable.click();
		await expect(
			page
				.locator('.lzb-field-group-inspector')
				.getByText(
					'This control is unavailable in your current edition of Lazy Blocks.',
					{ exact: false }
				)
		).toBeVisible();
		await expect(back).toBeFocused();
		await page.keyboard.press('Escape');
		await expect(unavailable).toBeFocused();
		await first.focus();
		await page.keyboard.press('ArrowDown');
		await expect(
			page.getByRole('textbox', { name: 'Label', exact: true })
		).toHaveText('Reference');
		await expect(back).toBeFocused();
		await page.keyboard.press('Escape');
		await expect(second).toBeFocused();
		await page.keyboard.press('Tab');
		await expect(secondKey).toBeFocused();
		await page.keyboard.press('Tab');
		await expect(
			secondRow.getByRole('button', { name: 'Control actions' })
		).toBeFocused();
		await page.keyboard.press('Enter');
		await page.getByRole('menuitem', { name: 'Move up' }).press('Enter');
		const documentRows = page.locator(
			'[data-location="document"] [data-control-id]'
		);
		await expect(documentRows.first()).toHaveAttribute(
			'data-control-id',
			'three'
		);

		const firstHandle = firstRow.getByRole('button', {
			name: 'Reorder lzb_order_one',
		});
		expect((await firstRow.boundingBox()).height).toBeGreaterThan(
			3 * (await secondRow.boundingBox()).height
		);
		await firstHandle.hover();
		await expect(firstHandle).toHaveCSS('opacity', '1');
		const announcements = page.locator('[id^="DndLiveRegion-"]');
		await firstHandle.press('Space');
		await expect(firstRow).toHaveClass(/controls-item-dragging/);
		await expect(
			announcements.filter({ hasText: 'Position 2 of 3.' })
		).toHaveCount(1);
		await page.keyboard.press('ArrowUp');
		await expect(
			announcements.filter({ hasText: 'Position 1 of 3.' })
		).toHaveCount(1);
		await page.keyboard.press('Space');
		await expect(documentRows.first()).toHaveAttribute(
			'data-control-id',
			'one'
		);
		await firstHandle.press('Space');
		await expect(firstRow).toHaveClass(/controls-item-dragging/);
		await expect(
			announcements.filter({ hasText: 'Position 1 of 3.' })
		).toHaveCount(1);
		await page.keyboard.press('ArrowDown');
		await expect(
			announcements.filter({ hasText: 'Position 2 of 3.' })
		).toHaveCount(1);
		await page.keyboard.press('Space');
		await expect(documentRows.first()).toHaveAttribute(
			'data-control-id',
			'three'
		);

		await second.click();
		const placement = page.getByRole('button', {
			name: /^Change Placement:/,
		});
		await placement.click();
		await page
			.getByRole('dialog', { name: 'Placement' })
			.getByLabel('Placement')
			.selectOption('sidebar');
		await page.keyboard.press('Escape');
		await expect(placement).toBeFocused();
		await page.keyboard.press('Escape');
		await expect(
			page
				.locator('[data-location="sidebar"]')
				.getByRole('button', { name: 'Edit Reference' })
		).toBeFocused();

		const saved = await save(page, 'Save', `wp/v2/${postType}/`);
		expect(saved.ok()).toBe(true);
		const record = await saved.json();
		expect(
			JSON.parse(record.meta[key]).controls.map(
				({ id, name, location }) => [id, name, location]
			)
		).toEqual([
			['three', 'lzb_order_three', 'sidebar'],
			['two', 'lzb_order_two', 'summary'],
			['one', 'lzb_order_one', 'document'],
			['unavailable', 'lzb_order_repeater', 'document'],
		]);
	} finally {
		await requestUtils.rest({
			method: 'DELETE',
			path: `/wp/v2/${postType}/${definition.id}`,
			data: { force: true },
		});
	}
});

test('blocks first publication without confirmation and shows saved post-publish values', async ({
	admin,
	page,
	requestUtils,
}) => {
	const group = {
		id: 'publication-details',
		version: 1,
		title: 'Publication details',
		post_types: ['post', 'page'],
		controls: [
			{
				id: 'notes',
				name: 'lzb_release_note',
				label: 'Release note',
				location: 'post_publish',
				type: 'text',
			},
			{
				id: 'reading-time',
				name: 'lzb_reading_time',
				label: 'Reading time',
				location: 'pre_publish',
				type: 'number',
				required: 'true',
			},
			{
				id: 'collection',
				name: 'lzb_collection',
				label: 'Collection',
				location: 'sidebar',
				type: 'text',
			},
		],
	};
	const definition = await requestUtils.rest({
		method: 'POST',
		path: `/wp/v2/${postType}`,
		data: {
			title: group.title,
			status: 'publish',
			meta: { [key]: JSON.stringify(group) },
		},
	});
	let postId;
	try {
		await admin.createNewPost({
			title: 'Release guide',
			showWelcomeGuide: false,
		});
		postId = await page.evaluate(() =>
			wp.data.select('core/editor').getCurrentPostId()
		);
		await page.evaluate(() => {
			const editor = wp.data.dispatch('core/editor');
			(
				editor.disablePublishSidebar ||
				wp.data.dispatch('core/edit-post').disablePublishSidebar
			)();
			wp.data
				.dispatch('core/interface')
				.enableComplementaryArea('core', 'edit-post/document');
		});

		await page
			.getByRole('button', { name: 'Custom Fields', exact: true })
			.click();
		await page
			.locator('[data-lazyblocks-control-name="lzb_collection"] input')
			.fill('Spring guides');
		await page.evaluate(() =>
			wp.data
				.dispatch('core/interface')
				.enableComplementaryArea('core', 'edit-post/document')
		);
		await openPanel(
			page.locator('.lzb-field-group-document'),
			'Publication details'
		);
		await page
			.locator('[data-lazyblocks-control-name="lzb_release_note"] input')
			.fill('Ready for the library');
		const failed = await save(page, 'Publish', 'wp/v2/posts/');
		expect(failed.status()).toBe(400);
		expect((await failed.json()).code).toBe('lzb_field_group_required');
		const time = page.locator(
			'[data-lazyblocks-control-name="lzb_reading_time"] input'
		);
		await expect(
			page.getByText('Complete this field before publishing.')
		).toBeVisible();
		await time.fill('0');

		await page.evaluate(() => {
			const editor = wp.data.dispatch('core/editor');
			(
				editor.enablePublishSidebar ||
				wp.data.dispatch('core/edit-post').enablePublishSidebar
			)();
		});
		await page
			.getByRole('button', { name: 'Publish', exact: true })
			.click();
		const panel = page.getByRole('region', { name: 'Editor publish' });
		const response = page.waitForResponse(
			(result) =>
				decodeURIComponent(result.url()).includes('wp/v2/posts/') &&
				['POST', 'PUT'].includes(result.request().method())
		);
		await panel
			.getByRole('button', { name: 'Publish', exact: true })
			.click();
		const published = await response;
		expect(published.ok()).toBe(true);
		const post = await published.json();
		expect(post.status).toBe('publish');
		expect(post.meta).toMatchObject({
			lzb_reading_time: 0,
			lzb_release_note: 'Ready for the library',
			lzb_collection: 'Spring guides',
		});
		await expect(
			page
				.locator('.lzb-field-group-value')
				.getByText('Ready for the library')
		).toBeVisible();
	} finally {
		if (postId) {
			await requestUtils.rest({
				method: 'DELETE',
				path: `/wp/v2/posts/${postId}`,
				data: { force: true },
			});
		}
		await requestUtils.rest({
			method: 'DELETE',
			path: `/wp/v2/${postType}/${definition.id}`,
			data: { force: true },
		});
	}
});

test('keeps the control picker on screen and restores focus on a phone', async ({
	admin,
	page,
}) => {
	await page.setViewportSize({ width: 390, height: 844 });
	await admin.visitAdminPage('post-new.php', `post_type=${postType}`);
	await expect(page.locator('.lzb-field-group-sample')).toBeVisible();
	const guide = page
		.locator('.components-guide')
		.getByRole('button', { name: 'Close', exact: true });
	if (await guide.isVisible()) await guide.click();
	await page.evaluate(() =>
		wp.data
			.dispatch('core/interface')
			.enableComplementaryArea('core', 'edit-post/document')
	);
	const add = page
		.locator('.lzb-field-group-summary')
		.getByRole('button', { name: 'Add control' });
	await add.focus();
	await page.keyboard.press('Enter');

	const picker = page.locator('.lzb-control-type-picker');
	await expect(picker).toBeVisible();
	await expect
		.poll(async () => {
			const bounds = await picker.boundingBox();
			return (
				bounds &&
				bounds.x >= 0 &&
				bounds.x + bounds.width <= 390 &&
				bounds.y + bounds.height <= 844
			);
		})
		.toBe(true);
	await page.keyboard.press('Escape');
	await expect(add).toBeFocused();
	await page.keyboard.press('Enter');
	await pick(page, 'Text');
	const label = page.getByLabel('Label', { exact: true });
	await expect(label).toBeFocused();
	await label.fill('Phone title');
	await expect(label).toHaveText('Phone title');
});
