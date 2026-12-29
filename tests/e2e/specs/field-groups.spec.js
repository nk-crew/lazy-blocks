import { readFile } from 'node:fs/promises';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';

const postType = 'lzb_field_group';
const key = '_lzb_field_group';

test('hides the Color Picker output setting for field groups', async ({
	admin,
	editor,
	page,
}) => {
	await admin.visitAdminPage('post-new.php', `post_type=${postType}`);
	await page.waitForFunction(() =>
		wp.data.select('core/editor').__unstableIsEditorReady()
	);
	await editor.setPreferences('core/edit-post', { welcomeGuide: false });
	await page
		.getByRole('textbox', { name: 'Field group title', exact: true })
		.fill('Color fixtures');
	await openPanel(page, 'Panel');
	const panel = page
		.getByRole('button', { name: 'Panel', exact: true })
		.locator('xpath=../..');
	await panel.getByRole('button', { name: 'Add field' }).click();
	await pick(page, 'Color Picker');
	await page
		.getByRole('button', { name: 'Options & values options', exact: true })
		.click();
	const options = page.getByRole('menu');
	await expect(
		options.getByText('Color palette', { exact: true })
	).toBeVisible();
	await expect(
		options.getByText('Output format', { exact: true })
	).toHaveCount(0);
});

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
		panels: [
			{
				id: 'notes',
				location: 'document',
				title: 'Editorial notes',
				icon: 'plugins',
			},
		],
		controls: [
			{
				id: 'reading-note',
				name: 'lzb_import_reading_note',
				label: 'Reading note',
				type: 'text',
				location: 'document',
				field_group_panel_id: 'notes',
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
		const [chooser] = await Promise.all([
			page.waitForEvent('filechooser'),
			choose.press('Enter'),
		]);
		await chooser.setFiles({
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
		const phpDownload = page.waitForEvent('download');
		await row.getByRole('link', { name: 'Export PHP' }).click();
		const php = await readFile(await (await phpDownload).path(), 'utf8');
		expect(php).toContain("'field_group_panel_id' => 'notes'");
		expect(php).toContain("'title' => 'Editorial notes'");
		expect(php).toContain("'icon' => 'plugins'");

		await row.getByRole('link', { name: 'Duplicate', exact: true }).click();
		await expect(
			page.getByRole('row').filter({ hasText: `${updatedTitle} (copy)` })
		).toBeVisible();
		const copy = (await records()).find(({ id }) => id !== created.id);
		const copied = JSON.parse(copy.meta[key]);
		expect(copied.id).not.toBe(stored.id);
		expect(copied.panels).toEqual(stored.panels);
		expect(copied.controls[0]).toMatchObject({
			id: 'reading-note',
			field_group_panel_id: 'notes',
			name: `lzb_import_reading_note-${copied.id.slice(0, 8)}`,
		});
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

test('lists field groups like blocks and switches them on and off in bulk', async ({
	admin,
	page,
	requestUtils,
}) => {
	const records = [];
	for (const name of ['alpha', 'beta']) {
		records.push(
			await requestUtils.rest({
				method: 'POST',
				path: `/wp/v2/${postType}`,
				data: {
					title: `Shelf ${name}`,
					status: 'draft',
					meta: {
						[key]: JSON.stringify({
							id: `shelf-${name}`,
							version: 1,
							post_types: ['post'],
							controls: [
								{
									id: 'shelf',
									name: `lzb_shelf_${name}`,
									label: 'Shelf',
									type: 'text',
									location: 'document',
								},
							],
						}),
					},
				},
			})
		);
	}
	const row = (name) =>
		page.getByRole('row').filter({ hasText: `Shelf ${name}` });
	const bulk = async (action) => {
		for (const name of ['alpha', 'beta']) {
			await page
				.getByRole('checkbox', { name: `Shelf ${name}`, exact: true })
				.check();
		}
		await page.locator('#bulk-action-selector-top').selectOption(action);
		await page.locator('#doaction').click();
	};
	try {
		await admin.visitAdminPage('edit.php', `post_type=${postType}`);
		await expect(page.locator('.lzb-admin-toolbar .is-active')).toHaveText(
			'Field Groups'
		);
		await expect(
			page.getByRole('link', { name: /^Inactive \(\d+\)$/ })
		).toBeVisible();
		await expect(row('alpha').locator('.post-state')).toHaveText(
			'Inactive'
		);
		await row('alpha').hover();
		await expect(
			row('alpha').getByRole('link', { name: 'Deactivate' })
		).toHaveCount(0);

		await bulk('activate');
		await expect(page.locator('#message p')).toHaveText(
			'2 field groups activated.'
		);
		await expect(row('alpha').locator('.post-state')).toHaveCount(0);
		await expect(row('beta').locator('.post-state')).toHaveCount(0);

		await bulk('deactivate');
		await expect(page.locator('#message p')).toHaveText(
			'2 field groups deactivated.'
		);
		const statuses = await Promise.all(
			records.map(({ id }) =>
				requestUtils.rest({
					path: `/wp/v2/${postType}/${id}`,
					params: { context: 'edit' },
				})
			)
		);
		expect(statuses.map(({ status }) => status)).toEqual([
			'draft',
			'draft',
		]);
	} finally {
		for (const { id } of records) {
			await requestUtils.rest({
				method: 'DELETE',
				path: `/wp/v2/${postType}/${id}`,
				data: { force: true },
			});
		}
	}
});

async function openDocumentSettings(page) {
	await page.evaluate(() =>
		wp.data
			.dispatch('core/interface')
			.enableComplementaryArea(
				wp.editor.PluginSidebar ? 'core' : 'core/edit-post',
				'edit-post/document'
			)
	);
}

async function openAuthorPost(admin, page, title) {
	await admin.visitAdminPage('post-new.php');
	await page.waitForFunction(() =>
		wp.data.select('core/editor').getCurrentPostId()
	);
	const guide = page
		.locator('.components-guide')
		.getByRole('button', { name: 'Close', exact: true });
	if (await guide.isVisible()) await guide.click();
	await page.evaluate(
		(title) => wp.data.dispatch('core/editor').editPost({ title }),
		title
	);
}

// The inspector header returns to the place that holds the selection.
function back(page) {
	return page.locator(
		'.interface-complementary-area-header .lzb-block-builder-inspector-back'
	);
}

async function openPanel(page, name) {
	const toggle = page.getByRole('button', { name, exact: true });
	if ((await toggle.getAttribute('aria-expanded')) !== 'true') {
		await toggle.click();
	}
}

// Adds a panel through the Add control picker and names it in the inspector.
async function addPanel(page, add, title) {
	await add.click();
	await pick(page, 'Panel');
	const name = page
		.locator('.lzb-field-group-inspector')
		.getByRole('textbox', { name: 'Title', exact: true });
	await expect(name).toBeFocused();
	await name.fill(title);
	await back(page).click();
}

function panelMenu(page, title) {
	return page
		.getByRole('button', { name: title, exact: true })
		.locator('xpath=..')
		.getByRole('button', { name: 'Panel actions' });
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

test('builds configurable panels and publishes after completing a required field', async ({
	admin,
	page,
	requestUtils,
}) => {
	await admin.visitAdminPage('post-new.php', `post_type=${postType}`);
	const guide = page
		.locator('.components-guide')
		.getByRole('button', { name: 'Close', exact: true });
	await expect(page.locator('.lzb-field-group-canvas')).toBeVisible();
	if (await guide.isVisible()) await guide.click();
	const toolbar = page.locator('.interface-pinned-items');
	await expect(
		toolbar.getByRole('button', { name: 'Add plugin sidebar', exact: true })
	).toBeVisible();
	await expect(
		toolbar.getByRole('button', { name: 'Plugin sidebar', exact: true })
	).toHaveCount(0);

	// The group settings fill the canvas instead of a sidebar panel.
	await page
		.getByRole('textbox', { name: 'Field group title', exact: true })
		.fill('Book details');
	await expect(
		page.getByRole('button', { name: 'Field group', exact: true })
	).toHaveCount(0);
	await expect(
		page.getByRole('button', { name: 'Book details', exact: true })
	).toHaveCount(0);

	// An unsaved panel waits in Post settings with the panel menu in its header.
	await openPanel(page, 'Panel');
	const draftMenu = panelMenu(page, 'Panel');
	await draftMenu.focus();
	await page.keyboard.press('Shift+Tab');
	await expect(
		page.getByRole('button', { name: 'Panel', exact: true })
	).toBeFocused();
	await page.keyboard.press('Tab');
	await expect(draftMenu).toBeFocused();
	const documentPanel = page
		.getByRole('button', { name: 'Panel', exact: true })
		.locator('xpath=../..');
	const add = documentPanel.getByRole('button', { name: 'Add field' });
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
	await back(page).click();
	const isbnPreview = page.getByRole('button', { name: 'Edit ISBN' });
	await expect(isbnPreview).toBeFocused();
	await expect(
		page.locator('[inert] [data-lazyblocks-control-name="isbn"] input')
	).toBeVisible();
	await page.keyboard.press('Space');
	await expect(label).toHaveText('ISBN');
	await expect(back(page)).toHaveText('Panel');
	await expect(back(page)).toBeFocused();
	await page.keyboard.press('Escape');
	await expect(isbnPreview).toBeFocused();

	const panelTitle = page
		.locator('.lzb-field-group-inspector')
		.getByRole('textbox', { name: 'Title', exact: true });
	await panelMenu(page, 'Panel').click();
	await page.getByRole('menuitem', { name: 'Panel settings' }).click();
	await expect(back(page)).toBeFocused();
	await panelTitle.fill('Identifiers');
	await page.keyboard.press('Escape');
	const identifiersMenu = panelMenu(page, 'Identifiers');
	await expect(identifiersMenu).toBeFocused();

	await addPanel(
		page,
		page
			.locator('[data-location="document"]')
			.getByRole('button', { name: 'Add field' }),
		'Catalogue'
	);
	const otherPanel = page
		.getByRole('button', { name: 'Catalogue', exact: true })
		.locator('xpath=../..');
	await expect(
		otherPanel.getByRole('button', { name: 'Add field' })
	).toBeFocused();
	await otherPanel.getByRole('button', { name: 'Add field' }).click();
	await pick(page, 'Text');
	await label.fill('Shelf mark');
	await back(page).click();
	const catalogueMenu = panelMenu(page, 'Catalogue');
	// WordPress 7.2 moves focus into a menu only when it opens from the keyboard.
	await catalogueMenu.focus();
	await page.keyboard.press('Enter');
	await expect(
		page.getByRole('menuitem', { name: 'Panel settings' })
	).toBeFocused();
	await expect(
		page.getByRole('menuitem', { name: 'Remove panel' })
	).toBeDisabled();
	await page.keyboard.press('Escape');
	await expect(catalogueMenu).toBeFocused();

	await identifiersMenu.click();
	await page
		.getByRole('menuitem', { name: 'Move an existing control here' })
		.click();
	const move = page.getByRole('dialog', {
		name: 'Move an existing control here',
	});
	await move
		.getByRole('combobox', { name: 'Control' })
		.selectOption({ label: 'Shelf mark (shelf-mark)' });
	await move
		.getByRole('button', { name: 'Move control', exact: true })
		.click();
	await expect(
		page
			.getByRole('button', { name: 'Identifiers', exact: true })
			.locator('xpath=../..')
			.getByRole('button', { name: 'Edit Shelf mark' })
	).toBeFocused();
	await catalogueMenu.click();
	await page.getByRole('menuitem', { name: 'Remove panel' }).click();
	await expect(otherPanel).toHaveCount(0);
	await expect(identifiersMenu).toBeFocused();
	await page.getByRole('button', { name: 'Undo', exact: true }).click();
	await expect(otherPanel).toBeVisible();
	await openPanel(page, 'Catalogue');
	await otherPanel.getByRole('button', { name: 'Add field' }).click();
	await pick(page, 'Text');
	await label.fill('Edition');
	await back(page).click();

	const remove = otherPanel.getByRole('button', { name: 'Control actions' });
	await remove.click();
	page.once('dialog', async (dialog) => {
		expect(dialog.message()).toBe('Do you really want to remove control?');
		await dialog.dismiss();
	});
	await page.getByRole('menuitem', { name: 'Remove', exact: true }).click();
	await expect(remove).toBeFocused();
	await expect(
		otherPanel.getByRole('button', { name: 'Edit Edition' })
	).toBeVisible();

	const summary = page
		.locator('.lzb-field-group-summary')
		.getByRole('button', { name: 'Add field' });
	await summary.click();
	await expect(
		page.getByRole('button', { name: 'Image', exact: true })
	).toHaveCount(0);
	await expect(
		page.getByRole('button', { name: 'Panel', exact: true })
	).toHaveCount(0);
	await page.keyboard.press('Escape');
	await summary.click();
	await pick(page, 'Toggle');
	await label.fill('Featured');
	await back(page).click();

	// The dashed toolbar button adds a plugin sidebar and opens its settings.
	await toolbar
		.getByRole('button', { name: 'Add plugin sidebar', exact: true })
		.click();
	await expect(panelTitle).toBeFocused();
	await back(page).click();
	const sidebar = page.locator(
		'.lzb-field-group-placement[data-location="sidebar"]'
	);
	await expect(
		sidebar.getByRole('button', { name: 'Add field' })
	).toBeFocused();
	await sidebar.getByRole('button', { name: 'Add field' }).click();
	await pick(page, 'Text');
	await label.fill('Collection');
	await back(page).click();
	await expect(
		sidebar.getByRole('button', { name: 'Edit Collection' })
	).toBeFocused();
	const sidebarMenu = page
		.locator('.interface-complementary-area-header')
		.getByRole('button', { name: 'Sidebar actions' });
	await sidebarMenu.click();
	await page.getByRole('menuitem', { name: 'Sidebar settings' }).click();
	await panelTitle.fill('Collection notes <2024>');
	await page.getByRole('button', { name: 'Change icon' }).click();
	await page.getByRole('searchbox', { name: 'Search Icon' }).fill('archive');
	await page
		.locator('.lazyblocks-component-icon-picker-list')
		.getByRole('button', { name: 'archive', exact: true })
		.first()
		.click();
	await page.keyboard.press('Escape');
	await back(page).click();
	const collection = toolbar.getByRole('button', {
		name: 'Collection notes <2024>',
		exact: true,
	});
	await expect(collection).toHaveAttribute('aria-expanded', 'true');
	await expect(collection.locator('svg path').first()).toHaveAttribute(
		'fill',
		'none'
	);
	await expect(sidebarMenu).toBeFocused();
	// A panel added in a sidebar stays inside it.
	await page
		.locator('.interface-complementary-area')
		.getByRole('button', { name: 'Add panel', exact: true })
		.click();
	await expect(panelTitle).toBeFocused();
	await panelTitle.fill('Reading tools');
	await back(page).click();
	await expect(collection).toHaveAttribute('aria-expanded', 'true');
	await expect(
		page
			.getByRole('button', { name: 'Reading tools', exact: true })
			.locator('xpath=../..')
			.getByRole('button', { name: 'Add field' })
	).toBeFocused();
	await expect(
		toolbar.getByRole('button', { name: 'Reading tools', exact: true })
	).toHaveCount(0);

	await toolbar
		.getByRole('button', { name: 'Publish panels', exact: true })
		.click();
	const publication = page.locator('.lzb-field-group-publication-sidebar');
	await expect(
		publication.getByText('Are you ready to publish?')
	).toHaveCount(0);
	await expect(
		publication.getByRole('button', { name: 'Cancel', exact: true })
	).toHaveCount(0);
	await publication.getByRole('button', { name: 'Add field' }).click();
	await pick(page, 'Text');
	await label.fill('Editorial note');
	await back(page).click();
	await panelMenu(page, 'Panel').click();
	await page.getByRole('menuitem', { name: 'Panel settings' }).click();
	await panelTitle.fill('Editorial checklist');
	await back(page).click();
	await expect(
		publication.getByRole('button', {
			name: 'Editorial checklist',
			exact: true,
		})
	).toBeVisible();
	await page
		.getByRole('tab', { name: 'After publishing', exact: true })
		.click();
	await publication.getByRole('button', { name: 'Add field' }).click();
	await pick(page, 'Text');
	await label.fill('Release note');
	await back(page).click();
	await expect(publication.locator('.lzb-field-group-value dt')).toHaveText(
		'Release note'
	);

	const saved = await save(page, 'Save draft', `wp/v2/${postType}/`);
	expect(saved.ok()).toBe(true);
	const record = await saved.json();
	const group = JSON.parse(record.meta[key]);
	expect(
		group.panels.map(({ title, location }) => [title, location])
	).toEqual([
		['Identifiers', 'document'],
		['Catalogue', 'document'],
		['Collection notes &lt;2024>', 'sidebar'],
		['Reading tools', 'sidebar'],
		['Editorial checklist', 'pre_publish'],
		['Panel', 'post_publish'],
	]);
	expect(group.panels[2].icon).toMatch(/^<svg[^>]* fill="none"/);
	expect(group.panels[3].parent).toBe(group.panels[2].id);
	const panelOf = Object.fromEntries(
		group.panels.map(({ id, title }) => [id, title])
	);
	expect(
		group.controls.map(({ name, location, field_group_panel_id }) => [
			name,
			location,
			panelOf[field_group_panel_id],
		])
	).toEqual([
		['isbn', 'document', 'Identifiers'],
		['shelf-mark', 'document', 'Identifiers'],
		['edition', 'document', 'Catalogue'],
		['featured', 'summary', undefined],
		['collection', 'sidebar', 'Collection notes &lt;2024>'],
		['editorial-note', 'pre_publish', 'Editorial checklist'],
		['release-note', 'post_publish', 'Panel'],
	]);

	await requestUtils.rest({
		method: 'POST',
		path: `/wp/v2/${postType}/${record.id}`,
		data: {
			status: 'publish',
			meta: {
				[key]: JSON.stringify({
					...group,
					controls: group.controls.map((field) =>
						field.name === 'isbn'
							? { ...field, required: 'true' }
							: field
					),
				}),
			},
		},
	});

	let postId;
	try {
		await openAuthorPost(admin, page, 'Shoreline guide');
		postId = await page.evaluate(() =>
			wp.data.select('core/editor').getCurrentPostId()
		);
		await expect(
			toolbar.getByRole('button', {
				name: 'Collection notes <2024>',
				exact: true,
			})
		).toBeVisible();
		await expect(
			toolbar.getByRole('button', { name: 'Reading tools' })
		).toHaveCount(0);
		await page
			.locator('.editor-header, .edit-post-header')
			.getByRole('button', { name: 'Publish', exact: true })
			.click();
		const prepublish = page.getByRole('region', {
			name: 'Editor publish',
		});
		await openPanel(prepublish, 'Editorial checklist');
		await prepublish
			.getByRole('textbox', { name: 'Editorial note' })
			.fill('Checked against the proof');
		await prepublish
			.getByRole('button', { name: 'Cancel', exact: true })
			.click();

		await openDocumentSettings(page);
		await page.evaluate(() => {
			const editor = wp.data.dispatch('core/editor');
			(
				editor.disablePublishSidebar ||
				wp.data.dispatch('core/edit-post').disablePublishSidebar
			)();
		});
		const failed = await save(page, 'Publish', 'wp/v2/posts/');
		expect((await failed.json()).code).toBe('lzb_field_group_required');
		await page
			.locator('.lzb-field-group-summary')
			.getByRole('button', { name: 'ISBN', exact: true })
			.click();
		const isbn = page.locator(
			'[data-lazyblocks-control-name="isbn"] input'
		);
		await expect(isbn).toBeFocused();
		await isbn.fill('9780123456789');
		await page
			.locator('[data-lazyblocks-control-name="featured"] input')
			.check();

		await openPanel(page, 'Catalogue');
		await page.getByRole('textbox', { name: 'Edition' }).fill('Spring');
		await page
			.getByRole('button', {
				name: 'Collection notes <2024>',
				exact: true,
			})
			.click();
		await page
			.getByRole('textbox', { name: 'Collection' })
			.fill('Reference desk');
		const savedPost = await save(page, 'Publish', 'wp/v2/posts/');
		expect(savedPost.ok()).toBe(true);
		const post = await savedPost.json();
		expect(post.status).toBe('publish');
		expect(post.meta).toMatchObject({
			isbn: '9780123456789',
			featured: true,
			edition: 'Spring',
			collection: 'Reference desk',
			'editorial-note': 'Checked against the proof',
		});
		expect(post.content.raw).toBe('');

		await page.reload();
		await openDocumentSettings(page);
		await openPanel(page, 'Identifiers');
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

test('Undo and Redo remove and restore an added plugin sidebar', async ({
	admin,
	page,
}) => {
	await admin.visitAdminPage('post-new.php', `post_type=${postType}`);
	await expect(page.locator('.lzb-field-group-canvas')).toBeVisible();
	const guide = page
		.locator('.components-guide')
		.getByRole('button', { name: 'Close', exact: true });
	if (await guide.isVisible()) await guide.click();
	const toolbar = page.locator('.interface-pinned-items');
	await toolbar
		.getByRole('button', { name: 'Add plugin sidebar', exact: true })
		.click();
	await back(page).click();
	const sidebar = toolbar.getByRole('button', {
		name: 'Plugin sidebar',
		exact: true,
	});
	await expect(sidebar).toHaveAttribute('aria-expanded', 'true');

	await page.getByRole('button', { name: 'Undo', exact: true }).click();
	await expect(sidebar).toHaveCount(0);
	await page.getByRole('button', { name: 'Redo', exact: true }).click();
	await expect(sidebar).toHaveAttribute('aria-expanded', 'true');
});

test('reorders plugin sidebars and adds panels after the last one', async ({
	admin,
	page,
	requestUtils,
}) => {
	const record = await requestUtils.rest({
		method: 'POST',
		path: `/wp/v2/${postType}`,
		data: {
			title: 'Sidebar order',
			status: 'draft',
			meta: {
				[key]: JSON.stringify({
					id: 'sidebar-order',
					version: 1,
					post_types: ['post'],
					panels: [
						{ id: 'first', location: 'sidebar', title: 'First' },
						{ id: 'second', location: 'sidebar', title: 'Second' },
						{ id: 'notes', location: 'document', title: 'Notes' },
					],
					controls: [],
				}),
			},
		},
	});
	const order = () =>
		page.locator('.interface-pinned-items button').evaluateAll((buttons) =>
			buttons
				.map((button) => [
					button.getBoundingClientRect().x,
					button.getAttribute('aria-label'),
				])
				.sort((a, b) => a[0] - b[0])
				.map(([, name]) => name)
				.filter((name) =>
					[
						'First',
						'Second',
						'Add plugin sidebar',
						'Settings',
					].includes(name)
				)
		);
	// Before WordPress 6.6 the post editor shows Settings before plugin buttons.
	const settingsLast = () => page.evaluate(() => !!wp.editor.PluginSidebar);
	const expected = async (names) =>
		(await settingsLast())
			? [...names, 'Settings']
			: ['Settings', ...names];
	const meta = () =>
		page.evaluate(
			(name) =>
				JSON.parse(
					wp.data
						.select('core/editor')
						.getEditedPostAttribute('meta')[name]
				),
			key
		);
	try {
		await admin.visitAdminPage('post.php', `post=${record.id}&action=edit`);
		await expect(page.locator('.lzb-field-group-canvas')).toBeVisible();
		const guide = page
			.locator('.components-guide')
			.getByRole('button', { name: 'Close', exact: true });
		if (await guide.isVisible()) await guide.click();
		await expect
			.poll(order)
			.toEqual(await expected(['First', 'Second', 'Add plugin sidebar']));

		// Add field lists every place and opens the type picker there.
		await page
			.locator('.lzb-field-group-canvas')
			.getByRole('button', { name: 'Add field', exact: true })
			.click();
		await page
			.getByRole('menuitem', {
				name: 'Post settings · Notes',
				exact: true,
			})
			.click();
		await expect(
			page.getByRole('searchbox', { name: 'Search control types' })
		).toBeVisible();
		await page.keyboard.press('Escape');

		// The canvas marks the place whose sidebar is open.
		const place = page.locator('.lzb-field-group-canvas__place', {
			hasText: 'Second',
		});
		await place.click();
		await expect(place).toHaveAttribute('aria-current', 'true');
		// The first panel overlaps the header border instead of doubling it.
		const edges = await page.evaluate(() => {
			const area = document.querySelector('.lzb-field-group-sidebar');
			return [
				area
					.closest('.interface-complementary-area')
					.querySelector('.interface-complementary-area-header')
					.getBoundingClientRect().bottom,
				area
					.querySelector('.components-panel__body')
					.getBoundingClientRect().top,
			];
		});
		expect(Math.round(edges[0] - edges[1])).toBe(1);
		const menu = page
			.locator('.interface-complementary-area-header')
			.getByRole('button', { name: 'Sidebar actions' });
		await menu.click();
		await expect(
			page.getByRole('menuitem', { name: 'Move right' })
		).toBeDisabled();
		await page.getByRole('menuitem', { name: 'Move left' }).click();
		await expect(menu).toBeFocused();
		await expect
			.poll(order)
			.toEqual(await expected(['Second', 'First', 'Add plugin sidebar']));
		expect((await meta()).panels.map(({ id }) => id)).toEqual([
			'second',
			'first',
			'notes',
		]);

		await openDocumentSettings(page);
		await expect(place).not.toHaveAttribute('aria-current');
		// Post settings and Summary share a sidebar, so the mark follows the work in it.
		const current = page.locator(
			'.lzb-field-group-canvas__place[aria-current]'
		);
		await page
			.locator('.lzb-field-group-canvas__place', { hasText: 'Summary' })
			.click();
		await expect(current).toHaveText(/^Summary/);
		await page
			.locator('[data-location="document"]')
			.getByRole('button', { name: 'Add field', exact: true })
			.focus();
		await expect(current).toHaveText(/^Post settings/);
		// Pointing at a panel in the sidebar shows its place in the canvas.
		await page
			.locator('.lzb-field-group-canvas__place', { hasText: 'Summary' })
			.click();
		const picture = page.locator(
			'[data-kind="document"] .lzb-field-group-canvas__picture'
		);
		await expect(picture).toHaveCSS('--place', '0.1');
		await page
			.locator('.lzb-field-group-document', { hasText: 'Notes' })
			.hover();
		await expect(picture).toHaveCSS('--place', '0.16');
		// Summary rows keep the WordPress gap after the Add control button.
		await expect(
			page.locator('.lzb-field-group-summary .lzb-inspector-controls-add')
		).toHaveCSS('margin-bottom', '0px');
		await page
			.locator('.lzb-field-group-add-panel-host')
			.getByRole('button', { name: 'Add panel', exact: true })
			.click();
		await back(page).click();
		const panels = (await meta()).panels;
		expect(panels.map(({ location, title }) => [location, title])).toEqual([
			['sidebar', 'Second'],
			['sidebar', 'First'],
			['document', 'Notes'],
			['document', 'Panel'],
		]);
		const titles = await page
			.locator('.editor-sidebar, .edit-post-sidebar')
			.locator(
				'.components-panel__body-toggle, .lzb-field-group-add-panel button'
			)
			.allInnerTexts();
		expect(titles.slice(-3)).toEqual(['Notes', 'Panel', 'Add panel']);
	} finally {
		await requestUtils.rest({
			method: 'DELETE',
			path: `/wp/v2/${postType}/${record.id}`,
			data: { force: true },
		});
	}
});

test('stores an unsaved panel only when a control moves into it', async ({
	admin,
	page,
	requestUtils,
}) => {
	const record = await requestUtils.rest({
		method: 'POST',
		path: `/wp/v2/${postType}`,
		data: {
			title: 'Move into a new panel',
			status: 'draft',
			meta: {
				[key]: JSON.stringify({
					id: 'move-into-new-panel',
					version: 1,
					post_types: ['post'],
					controls: [
						{
							id: 'series',
							name: 'lzb_move_series',
							label: 'Series',
							type: 'text',
							location: 'summary',
						},
					],
				}),
			},
		},
	});
	try {
		await admin.visitAdminPage('post.php', `post=${record.id}&action=edit`);
		await expect(page.locator('.lzb-field-group-canvas')).toBeVisible();
		const guide = page
			.locator('.components-guide')
			.getByRole('button', { name: 'Close', exact: true });
		if (await guide.isVisible()) await guide.click();
		await openDocumentSettings(page);
		const meta = () =>
			page.evaluate(
				(name) =>
					wp.data
						.select('core/editor')
						.getEditedPostAttribute('meta')[name],
				key
			);
		const before = await meta();
		const toggle = page.getByRole('button', { name: 'Panel', exact: true });
		if ((await toggle.getAttribute('aria-expanded')) === 'true')
			await toggle.click();
		const menu = panelMenu(page, 'Panel');
		await menu.click();
		await page
			.getByRole('menuitem', { name: 'Move an existing control here' })
			.click();
		await page.getByRole('button', { name: 'Cancel', exact: true }).click();
		await expect(menu).toBeFocused();
		expect(await meta()).toBe(before);

		await menu.click();
		await page
			.getByRole('menuitem', { name: 'Move an existing control here' })
			.click();
		await page
			.getByRole('combobox', { name: 'Control' })
			.selectOption({ label: 'Series (lzb_move_series)' });
		await page
			.getByRole('button', { name: 'Move control', exact: true })
			.click();
		await expect(toggle).toHaveAttribute('aria-expanded', 'true');
		await expect(
			page.getByRole('button', { name: 'Edit Series' })
		).toBeFocused();
		const group = JSON.parse(await meta());
		expect(group.panels).toMatchObject([
			{ location: 'document', title: 'Panel' },
		]);
		expect(group.controls[0]).toMatchObject({
			location: 'document',
			field_group_panel_id: group.panels[0].id,
		});
	} finally {
		await requestUtils.rest({
			method: 'DELETE',
			path: `/wp/v2/${postType}/${record.id}`,
			data: { force: true },
		});
	}
});

test('the icon picker marks a saved panel icon as selected', async ({
	admin,
	page,
	requestUtils,
}) => {
	const { response: icons } = await requestUtils.rest({
		path: '/lazy-blocks/v1/get-icons/',
	});
	const panels = [
		['WordPress', 'megaphone'],
		['content', 'font_download'],
	].map(([category, name]) => ({
		id: name,
		location: 'sidebar',
		title: `Icon ${name}`,
		icon: icons[category][name],
	}));
	const record = await requestUtils.rest({
		method: 'POST',
		path: `/wp/v2/${postType}`,
		data: {
			title: 'Saved panel icons',
			status: 'draft',
			meta: {
				[key]: JSON.stringify({
					id: 'saved-panel-icons',
					version: 1,
					post_types: ['post'],
					panels,
					controls: [],
				}),
			},
		},
	});
	try {
		expect(JSON.parse(record.meta[key]).panels[1].icon).not.toContain(
			'baseProfile'
		);

		await admin.visitAdminPage('post.php', `post=${record.id}&action=edit`);
		await expect(page.locator('.lzb-field-group-canvas')).toBeVisible();
		const guide = page
			.locator('.components-guide')
			.getByRole('button', { name: 'Close', exact: true });
		if (await guide.isVisible()) await guide.click();
		for (const { id, title } of panels) {
			await page
				.locator('.interface-pinned-items')
				.getByRole('button', { name: title, exact: true })
				.click();
			await page
				.locator('.interface-complementary-area-header')
				.getByRole('button', { name: 'Sidebar actions' })
				.click();
			await page
				.getByRole('menuitem', { name: 'Sidebar settings' })
				.click();
			await page.getByRole('button', { name: 'Change icon' }).click();
			await page.getByRole('searchbox', { name: 'Search Icon' }).fill(id);
			await expect(
				page
					.locator('.lazyblocks-component-icon-picker-list')
					.getByRole('button', { name: id, exact: true })
			).toHaveAttribute('aria-pressed', 'true');
			await page.keyboard.press('Escape');
			await back(page).click();
		}
	} finally {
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
					panels: [
						{
							id: 'reference-panel',
							title: 'References',
							icon: 'plugins',
							location: 'sidebar',
						},
						{
							id: 'archive',
							title: 'Archived controls',
							icon: 'plugins',
							location: 'document',
						},
					],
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
		await expect(page.locator('.lzb-field-group-canvas')).toBeVisible();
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
		const backButton = back(page);
		await unavailable.click();
		await expect(
			page
				.locator('.lzb-field-group-inspector')
				.getByText(
					'This control is unavailable in your current edition of Lazy Blocks.',
					{ exact: false }
				)
		).toBeVisible();
		await expect(backButton).toBeFocused();
		await page.keyboard.press('Escape');
		await expect(unavailable).toBeFocused();
		await first.focus();
		await page.keyboard.press('ArrowDown');
		await expect(
			page.getByRole('textbox', { name: 'Label', exact: true })
		).toHaveText('Reference');
		await expect(backButton).toBeFocused();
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
		const places = page.getByRole('dialog', { name: 'Placement' });
		await places
			.getByRole('radio', { name: 'Post settings', exact: true })
			.focus();
		await page.keyboard.press('ArrowDown');
		await expect(
			places.getByRole('radio', {
				name: 'Post settings · Archived controls',
			})
		).toBeChecked();
		await page.keyboard.press('ArrowUp');
		await expect(
			places.getByRole('radio', { name: 'Post settings', exact: true })
		).toBeChecked();
		await page.keyboard.press('ArrowDown');
		await page.keyboard.press('ArrowDown');
		await expect(
			places.getByRole('radio', { name: 'Summary', exact: true })
		).toBeChecked();
		await page.keyboard.press('ArrowDown');
		await expect(
			places.getByRole('radio', { name: 'Plugin sidebar · References' })
		).toBeChecked();
		await page.keyboard.press('Escape');
		await expect(placement).toBeFocused();
		await page.keyboard.press('Escape');
		await expect(
			page
				.locator('[data-location="sidebar"]')
				.getByRole('button', { name: 'Edit Reference' })
		).toBeFocused();

		await openDocumentSettings(page);
		await unavailable.press('Enter');
		await placement.click();
		const archive = page
			.getByRole('dialog', { name: 'Placement' })
			.getByRole('radio', { name: 'Post settings · Archived controls' });
		await expect(
			page.getByRole('dialog', { name: 'Placement' }).getByRole('radio')
		).toHaveCount(2);
		await archive.check();
		await page.keyboard.press('Escape');
		await back(page).click();
		await expect(
			page
				.locator('[data-panel-id="archive"]')
				.getByRole('button', { name: 'Edit Imported repeater' })
		).toBeFocused();

		const saved = await save(page, /^(Save|Update)$/, `wp/v2/${postType}/`);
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
		expect(JSON.parse(record.meta[key]).controls[3]).toMatchObject({
			type: 'repeater',
			field_group_panel_id: 'archive',
		});
	} finally {
		await requestUtils.rest({
			method: 'DELETE',
			path: `/wp/v2/${postType}/${definition.id}`,
			data: { force: true },
		});
	}
});

test('removing the last legacy document field focuses the panel that replaces it', async ({
	admin,
	page,
	requestUtils,
}) => {
	const group = {
		id: 'legacy-removal',
		version: 1,
		title: 'Legacy fields',
		active: false,
		post_types: ['post'],
		controls: [
			{
				id: 'legacy',
				name: 'legacy_only',
				type: 'text',
				label: 'Legacy field',
				location: 'document',
			},
		],
	};
	const record = await requestUtils.rest({
		method: 'POST',
		path: `/wp/v2/${postType}`,
		data: {
			title: group.title,
			status: 'draft',
			meta: { [key]: JSON.stringify(group) },
		},
	});
	try {
		await admin.visitAdminPage('post.php', `post=${record.id}&action=edit`);
		await expect(page.locator('.lzb-field-group-canvas')).toBeVisible();
		const guide = page
			.locator('.components-guide')
			.getByRole('button', { name: 'Close', exact: true });
		if (await guide.isVisible()) await guide.click();
		await openDocumentSettings(page);
		await openPanel(page, group.title);
		await page
			.locator('[data-control-id="legacy"]')
			.getByRole('button', { name: 'Control actions' })
			.click();
		page.once('dialog', (dialog) => dialog.accept());
		await page
			.getByRole('menuitem', { name: 'Remove', exact: true })
			.click();
		await expect(
			page.getByRole('button', { name: group.title, exact: true })
		).toHaveCount(0);
		// Focus stays on the panel that takes the removed panel's place.
		await expect(
			page
				.getByRole('button', { name: 'Panel', exact: true })
				.locator('xpath=../..')
				.locator(':focus')
		).toHaveCount(1);
	} finally {
		await requestUtils.rest({
			method: 'DELETE',
			path: `/wp/v2/${postType}/${record.id}`,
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
				id: 'release-date',
				name: 'lzb_release_date',
				label: 'Release date',
				location: 'post_publish',
				type: 'date_time',
			},
			{
				id: 'release-quote',
				name: 'lzb_release_quote',
				label: 'Release quote',
				location: 'post_publish',
				type: 'rich_text',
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
		await openAuthorPost(admin, page, 'Release guide');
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
				.enableComplementaryArea(
					wp.editor.PluginSidebar ? 'core' : 'core/edit-post',
					'edit-post/document'
				);
		});

		await page
			.getByRole('button', { name: 'Custom Fields', exact: true })
			.click();
		await page
			.locator('[data-lazyblocks-control-name="lzb_collection"] input')
			.fill('Spring guides');
		await openDocumentSettings(page);
		await openPanel(
			page.locator('.lzb-field-group-document'),
			'Publication details'
		);
		await page
			.locator('[data-lazyblocks-control-name="lzb_release_note"] input')
			.fill('Ready for the library');
		await page.evaluate(() =>
			wp.data.dispatch('core/editor').editPost({
				meta: {
					lzb_release_date: '2026-12-17T10:30:00',
					lzb_release_quote: 'A <strong>quiet</strong> walk',
				},
			})
		);
		const failed = await save(page, 'Publish', 'wp/v2/posts/');
		expect(failed.status()).toBe(400);
		expect((await failed.json()).code).toBe('lzb_field_group_required');
		const time = page.locator(
			'[data-lazyblocks-control-name="lzb_reading_time"] input'
		);
		await expect(
			page
				.locator('.lzb-field-notice')
				.getByText('This field is required.')
		).toBeVisible();
		await expect(time).toHaveAccessibleDescription(
			/This field is required\./
		);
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
		await expect(
			page
				.locator('.lzb-field-group-value')
				.getByText(/December 17, 2026 \d+:\d+/)
		).toBeVisible();
		await expect(
			page
				.locator('.lzb-field-group-value')
				.getByText('A quiet walk', { exact: true })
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

test('formats a Rich Text field and hides the toolbar outside the field', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	const group = {
		id: 'review-notes',
		version: 1,
		title: 'Review notes',
		post_types: ['post'],
		controls: [
			{
				id: 'summary',
				name: 'lzb_review_summary',
				label: 'Summary',
				location: 'document',
				type: 'rich_text',
			},
			{
				id: 'reviewer',
				name: 'lzb_reviewer',
				label: 'Reviewer',
				location: 'document',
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
	try {
		await openAuthorPost(admin, page, 'Field guide');
		await openDocumentSettings(page);
		await openPanel(page.locator('.lzb-field-group-document'), group.title);

		const text = page.locator(
			'[data-lazyblocks-control-name="lzb_review_summary"] [contenteditable="true"]'
		);
		await text.click();
		await page.keyboard.type('Clear');
		await page.keyboard.press('ControlOrMeta+a');
		const toolbar = page.getByRole('toolbar', { name: 'Format tools' });
		await toolbar.getByRole('button', { name: 'Bold' }).click();
		await expect(text.locator('strong')).toHaveText('Clear');

		await page
			.locator('[data-lazyblocks-control-name="lzb_reviewer"] input')
			.click();
		await expect(toolbar).toHaveCount(0);

		await text.click();
		await expect(toolbar).toBeVisible();
		await editor.canvas.getByRole('textbox', { name: 'Add title' }).click();
		await expect(toolbar).toHaveCount(0);
	} finally {
		await requestUtils.rest({
			method: 'DELETE',
			path: `/wp/v2/${postType}/${definition.id}`,
			data: { force: true },
		});
	}
});

test('offers an empty field after a saved link is removed', async ({
	admin,
	page,
	requestUtils,
}) => {
	const group = {
		id: 'source-link',
		version: 1,
		title: 'Source link',
		post_types: ['post'],
		controls: [
			{
				id: 'source',
				name: 'lzb_source_link',
				label: 'Source',
				location: 'document',
				type: 'url',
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
	try {
		await openAuthorPost(admin, page, 'Field guide');
		await openDocumentSettings(page);
		await openPanel(page.locator('.lzb-field-group-document'), group.title);

		const field = page.locator(
			'[data-lazyblocks-control-name="lzb_source_link"]'
		);
		const address = field.getByRole('combobox');
		const remove = field.getByRole('button', { name: 'Remove link' });
		await address.fill('https://example.com/source');
		await address.press('Enter');
		await remove.click();
		await expect(address).toHaveValue('');

		await page.getByRole('button', { name: 'Undo', exact: true }).click();
		await expect(remove).toBeVisible();
		await expect(address).toHaveCount(0);
	} finally {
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
	await expect(page.locator('.lzb-field-group-canvas')).toBeVisible();
	const guide = page
		.locator('.components-guide')
		.getByRole('button', { name: 'Close', exact: true });
	if (await guide.isVisible()) await guide.click();
	await openDocumentSettings(page);
	const add = page
		.locator('.lzb-field-group-summary')
		.getByRole('button', { name: 'Add field' });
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
