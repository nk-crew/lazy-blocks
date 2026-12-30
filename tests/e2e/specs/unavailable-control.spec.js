/**
 * WordPress dependencies
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { openBlockBuilder, saveBlockBuilder } from '../utils/block-builder';
import { createBlock } from '../utils/create-block';
import { removeAllBlocks } from '../utils/remove-all-blocks';

const MESSAGE =
	'This control type is unavailable. Activate the plugin that provides it.';

// No plugin registers these types, so the spec also holds with Pro active.
const controls = {
	control_picker: {
		type: 'missing_picker',
		name: 'picked',
		label: 'Picked items',
		placement: 'content',
		multiple: 'true',
		picker_source: 'recent',
	},
	control_separator: {
		type: 'missing_separator',
		name: '',
		label: '',
		placement: 'inspector',
	},
	control_rows: {
		type: 'repeater',
		name: 'rows',
		label: 'Rows',
		placement: 'content',
		rows_collapsible: 'false',
	},
	control_rows_picker: {
		type: 'missing_picker',
		name: 'row_picked',
		label: 'Row items',
		child_of: 'control_rows',
	},
	control_code: {
		type: 'code_editor',
		name: 'snippet',
		label: 'Snippet',
		placement: 'content',
	},
	control_title: {
		type: 'text',
		name: 'title',
		label: 'Title',
		placement: 'content',
	},
};

test.describe('control of an unregistered type', () => {
	let blockID;

	test.beforeEach(async ({ requestUtils }) => {
		blockID = await createBlock({
			requestUtils,
			title: 'Unavailable control',
			slug: 'unavailable-control',
			code: '<p>{{title}}</p>',
			codeSingleOutput: true,
			controls,
		});
	});

	test.afterEach(async ({ requestUtils }) => {
		await removeAllBlocks({ requestUtils });
	});

	test('shows the message in the builder and keeps its settings', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		await openBlockBuilder({ page, editor, admin, blockID });

		const inspector = page.locator('.lzb-block-builder-inspector');
		const settings = page.locator(
			'.lzb-block-builder-controls-item-settings'
		);

		for (const [id, shown] of [
			['control_picker', 1],
			['control_separator', 1],
			['control_code', 0],
			['control_title', 0],
		]) {
			await page.evaluate(
				(controlId) =>
					window.wp.data
						.dispatch('lazy-blocks/block-data')
						.selectControl(controlId),
				id
			);
			await expect(settings).toBeVisible();
			await expect(settings.getByText(MESSAGE)).toHaveCount(shown);
			await inspector.getByRole('button', { name: 'Inspector' }).click();
		}

		await page.evaluate(() =>
			window.wp.data
				.dispatch('lazy-blocks/block-data')
				.updateControlData('control_title', { label: 'New title' })
		);
		await saveBlockBuilder({ page });

		const saved = await requestUtils.rest({
			path: '/lazy-blocks/v1/get-block-data/',
			params: { post_id: blockID },
		});
		const savedControls = saved.response.controls;
		expect(savedControls.control_title.label).toBe('New title');
		for (const id of [
			'control_picker',
			'control_separator',
			'control_rows_picker',
		]) {
			expect(savedControls[id]).toMatchObject(controls[id]);
		}
	});

	test('shows the message in the post editor and keeps its values', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const attributes = {
			picked: ['12', '7'],
			rows: encodeURI(JSON.stringify([{ row_picked: ['3'] }])),
			title: 'Old title',
		};
		const post = await requestUtils.rest({
			path: '/wp/v2/posts',
			method: 'POST',
			data: {
				title: 'Post with an unavailable control',
				status: 'draft',
				content: `<!-- wp:lazyblock/unavailable-control ${JSON.stringify(attributes)} /-->`,
			},
		});

		await admin.visitAdminPage('post.php', `post=${post.id}&action=edit`);
		await page.waitForFunction(() =>
			window.wp.data.select('core/editor').__unstableIsEditorReady()
		);
		await editor.setPreferences('core/edit-post', { welcomeGuide: false });
		await editor.openDocumentSettingsSidebar();

		const block = editor.canvas.locator(
			'[data-type="lazyblock/unavailable-control"]'
		);
		await editor.selectBlocks(block);

		// The picker and the one inside the repeater row.
		await expect(block.getByText(MESSAGE)).toHaveCount(2);
		await expect(
			page
				.getByRole('region', { name: 'Editor settings' })
				.getByText(MESSAGE)
		).toHaveCount(1);

		await expect(block.getByText('Picked items')).toBeVisible();

		await block.getByRole('textbox', { name: 'Title' }).fill('New title');
		await editor.saveDraft();

		const { content } = await requestUtils.rest({
			path: `/wp/v2/posts/${post.id}`,
			params: { context: 'edit' },
		});
		expect(content.raw).toContain('"title":"New title"');
		expect(content.raw).toContain('"picked":["12","7"]');
		expect(content.raw).toContain(`"rows":"${attributes.rows}"`);
	});
});
