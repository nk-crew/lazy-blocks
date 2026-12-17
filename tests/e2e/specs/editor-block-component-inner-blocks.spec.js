/**
 * WordPress dependencies
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { createBlock } from '../utils/create-block';
import { createNewPost } from '../utils/create-new-post';
import { removeAllBlocks } from '../utils/remove-all-blocks';

test.describe('editor block component <InnerBlocks />', () => {
	// One block for the file. All three tests created a byte-identical one and
	// none of them mutates it, so the only thing per-test creation bought was
	// three extra REST round trips. The teardown stays -- leaving a
	// `lazyblock/test` registration behind would follow the worker into the next
	// spec file.
	test.beforeAll(async ({ requestUtils }) => {
		await createBlock({
			requestUtils,
			title: 'Block with InnerBlocks',
			slug: 'test',
			code: '<p>Hello:</p><InnerBlocks /><p>there.</p>',
			codeSingleOutput: true,
		});
	});

	test.afterAll(async ({ requestUtils }) => {
		await removeAllBlocks({ requestUtils });
	});

	test('should render block template correctly', async ({
		page,
		editor,
		admin,
	}) => {
		await createNewPost({ admin, page });

		await editor.insertBlock({
			name: 'lazyblock/test',
		});

		await expect(editor.canvas.locator('text="Hello:"')).toBeVisible();
		await expect(editor.canvas.locator('text="there."')).toBeVisible();
	});

	test('should hide the appender if block is not selected', async ({
		page,
		editor,
		admin,
	}) => {
		await createNewPost({ admin, page });

		await editor.insertBlock({
			name: 'lazyblock/test',
		});

		const $appender = editor.canvas.locator(
			'.lazyblock-inner-blocks .block-editor-button-block-appender'
		);
		await expect($appender).toBeAttached();

		// When block is just inserted, it is focused by default, so we have to check if appended is visible.
		await expect($appender).toBeVisible();

		// Add random paragraph.
		await editor.insertBlock({ name: 'core/paragraph' });
		await page.keyboard.type('Just a random paragraph');

		// Once random paragraph added, our block should hide the InnerBlocks appender.
		await expect($appender).toBeHidden();
	});

	test('nested inner blocks should keep hidden appender if parent block is selected', async ({
		page,
		editor,
		admin,
	}) => {
		await createNewPost({ admin, page });

		await editor.insertBlock({
			name: 'lazyblock/test',
			innerBlocks: [{ name: 'lazyblock/test' }],
		});

		const $innerAppender = editor.canvas.locator(
			'.lazyblock-inner-blocks .lazyblock-inner-blocks .block-editor-button-block-appender'
		);
		await expect($innerAppender).toBeAttached();

		// When block is just inserted, it is focused by default, so we have to check if inner block appended is hidden.
		await expect($innerAppender).toBeHidden();

		// Select the inner block.
		await editor.canvas
			.locator('.wp-block-lazyblock-test .wp-block-lazyblock-test')
			.click();

		// Once inner block focused, our block should show the InnerBlocks appender.
		await expect($innerAppender).toBeVisible();
	});
});

test('keeps saved children of a legacy Inner Blocks control editable and visible', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	const blockID = await createBlock({
		requestUtils,
		title: 'Legacy nested block',
		slug: 'legacy-nested',
		code: '<div class="legacy-children">{{{children}}}</div>',
		codeSingleOutput: true,
		controls: {
			children: {
				type: 'inner_blocks',
				name: 'children',
				label: 'Children',
				placement: 'content',
			},
		},
	});

	try {
		const post = await requestUtils.createPost({
			title: 'Legacy nested block fixture',
			status: 'publish',
			content:
				'<!-- wp:lazyblock/legacy-nested -->' +
				'<!-- wp:paragraph --><p>Saved child</p><!-- /wp:paragraph -->' +
				'<!-- /wp:lazyblock/legacy-nested -->',
		});

		try {
			await admin.visitAdminPage(
				'post.php',
				`post=${post.id}&action=edit`
			);
			await expect(
				editor.canvas
					.locator('.lazyblock-inner-blocks')
					.getByText('Saved child')
			).toBeEditable();
			await page.goto(post.link);
			await expect(page.locator('.legacy-children')).toHaveText(
				'Saved child'
			);
		} finally {
			await requestUtils.rest({
				path: `/wp/v2/posts/${post.id}`,
				method: 'DELETE',
				params: { force: true },
			});
		}
	} finally {
		await requestUtils.rest({
			path: `/wp/v2/lazyblocks/${blockID}`,
			method: 'DELETE',
			params: { force: true },
		});
	}
});

test.describe('InnerBlocks area and the preview settings', () => {
	test.afterEach(async ({ requestUtils }) => {
		await removeAllBlocks({ requestUtils });
	});

	test('keeps the area of a selected block when the preview shows only when not selected', async ({
		admin,
		editor,
		page,
		requestUtils,
	}) => {
		await createBlock({
			requestUtils,
			title: 'Unselected preview',
			slug: 'unselected-preview',
			code: '<div><InnerBlocks /></div>',
			codeSingleOutput: true,
			showPreview: 'unselected',
		});
		await createNewPost({ admin, page });
		await editor.insertBlock({ name: 'lazyblock/unselected-preview' });
		const block = editor.canvas.locator(
			'[data-type="lazyblock/unselected-preview"]'
		);
		await block.getByRole('button', { name: 'Add block' }).click();
		await page
			.getByRole('listbox', { name: 'Blocks' })
			.getByRole('option', { name: 'Paragraph', exact: true })
			.click();
		await page.keyboard.type('Nested text');
		await expect(block.getByText('Nested text')).toBeVisible();

		await block
			.getByRole('heading', { name: 'Unselected preview' })
			.click();
		await expect(block).toHaveClass(/is-selected/);
		await expect(block.getByText('Nested text')).toBeVisible();
	});

	test('hides the preview of a selected block without the area', async ({
		admin,
		editor,
		page,
		requestUtils,
	}) => {
		await createBlock({
			requestUtils,
			title: 'Plain preview',
			slug: 'plain-preview',
			code: '<p>Plain output</p><!-- <InnerBlocks /> -->',
			codeSingleOutput: true,
			showPreview: 'unselected',
		});
		await createNewPost({ admin, page });
		await editor.insertBlock({ name: 'lazyblock/plain-preview' });
		const output = editor.canvas.getByText('Plain output');
		await editor.canvas.getByRole('textbox', { name: 'Add title' }).click();
		await expect(output).toBeVisible();
		await editor.canvas
			.getByRole('heading', { name: 'Plain preview' })
			.click();
		await expect(output).toHaveCount(0);
	});

	test('says why a second area stays empty', async ({
		admin,
		editor,
		page,
		requestUtils,
	}) => {
		await createBlock({
			requestUtils,
			title: 'Two areas',
			slug: 'two-areas',
			code: '<div><InnerBlocks /><p>Between</p><InnerBlocks /><p>After</p></div>',
			codeSingleOutput: true,
		});
		await createNewPost({ admin, page });
		await editor.insertBlock({ name: 'lazyblock/two-areas' });
		const block = editor.canvas.locator(
			'[data-type="lazyblock/two-areas"]'
		);
		await expect(
			block.getByText('Nested blocks work only in the first')
		).toBeVisible();
		await expect(block.locator('.lazyblock-inner-blocks')).toHaveCount(1);
		await expect(block.getByText('After', { exact: true })).toBeVisible();
	});
});
