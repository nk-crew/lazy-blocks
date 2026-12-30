/* eslint-disable jsdoc/no-undefined-types */
/**
 * WordPress dependencies
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import {
	insertLazyBlock,
	openBlockBuilder,
	saveBlockBuilder,
} from '../utils/block-builder';
import { createBlock } from '../utils/create-block';
import { createControl } from '../utils/create-control';
import { createNewPost } from '../utils/create-new-post';
import { removeAllBlocks } from '../utils/remove-all-blocks';

test.describe('editor block with Repeater control', () => {
	test.afterEach(async ({ requestUtils }) => {
		await removeAllBlocks({ requestUtils });
	});

	/**
	 * Manually add Repeater Block.
	 *
	 * @param {Page}         page         Provides methods to interact with a single tab in a Browser, or an extension background page in Chromium.
	 * @param {Editor}       editor       End to end test utilities for the WordPress Block Editor.
	 * @param {Admin}        admin        End to end test utilities for WordPress admin’s user interface.
	 * @param {RequestUtils} requestUtils Playwright utilities for interacting with the WordPress REST API.
	 * @return {number}      blockID      Block ID.
	 */
	async function manuallyAddRepeaterBlock(page, editor, admin, requestUtils) {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Repeater Block',
			slug: 'test-repeater-block',
			code: '<?php foreach( $attributes["test-repeater-control"] as $inner ): ?><p><?php echo $inner["text-control-nested-in-repeater"]; ?></p><?php endforeach; ?>',
			codeSingleOutput: true,
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		// Create.
		await createControl({
			page,
			editor,
			type: 'Repeater',
			label: 'Test Repeater Control',
		});

		await page
			.locator('.lzb-block-builder-inspector')
			.getByRole('button', { name: 'Inspector', exact: true })
			.click();
		await page.getByRole('button', { name: 'Show child controls' }).click();

		await createControl({
			page,
			editor,
			type: 'Text',
			label: 'Text control nested in repeater',
			isChild: true,
		});

		await page
			.getByRole('tab', { name: /^(block|frontend)\.html$/ })
			.click();
		await editor.canvas
			.locator(
				'.lazyblocks-component-select:has(#lazyblocks-boxes-code-output-method)'
			)
			.click();
		await editor.canvas.getByRole('option', { name: 'PHP' }).click();

		// Publish post.
		await saveBlockBuilder({ page });

		return blockID;
	}

	test('create Repeater block manually in block builder UI', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await manuallyAddRepeaterBlock(
			page,
			editor,
			admin,
			requestUtils
		);
		// Check for this block in the lazyblocks posts list admin.
		await admin.visitAdminPage('edit.php?post_type=lazyblocks');

		await expect(page.locator(`#post-${blockID}`)).toBeVisible();
	});

	test('toggles a row from the keyboard', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		await manuallyAddRepeaterBlock(page, editor, admin, requestUtils);

		await createNewPost({ admin, page });

		await insertLazyBlock({
			page,
			editor,
			name: 'lazyblock/test-repeater-block',
		});

		await page.getByRole('button', { name: 'Add row' }).click();
		await page.getByRole('button', { name: 'Add row' }).click();

		const rows = page.locator('.lzb-gutenberg-repeater-btn');
		await expect(rows).toHaveCount(2);

		// A new row opens itself, so the second row is the open one.
		await expect(rows.nth(1)).toHaveAttribute('aria-expanded', 'true');

		await rows.nth(0).focus();
		await page.keyboard.press('Enter');

		await expect(rows.nth(0)).toHaveAttribute('aria-expanded', 'true');
		await expect(rows.nth(1)).toHaveAttribute('aria-expanded', 'false');

		await page.keyboard.press('Space');

		await expect(rows.nth(0)).toHaveAttribute('aria-expanded', 'false');
		await expect(page.getByLabel('Text control nested in')).toHaveCount(0);

		await page.getByRole('button', { name: 'Expand all' }).click();
		await expect(rows.nth(0)).toHaveAttribute('aria-expanded', 'true');
		await expect(rows.nth(1)).toHaveAttribute('aria-expanded', 'true');

		await rows.nth(0).press('Enter');
		await expect(rows.nth(0)).toHaveAttribute('aria-expanded', 'false');
		await expect(rows.nth(1)).toHaveAttribute('aria-expanded', 'true');
		await rows.nth(0).press('Space');
		await expect(rows.nth(0)).toHaveAttribute('aria-expanded', 'true');
		await expect(rows.nth(1)).toHaveAttribute('aria-expanded', 'true');

		await page.getByRole('button', { name: 'Add row' }).click();
		await rows.nth(2).press('Enter');
		await expect(rows.nth(2)).toHaveAttribute('aria-expanded', 'false');
		await page.getByRole('button', { name: 'Undo', exact: true }).click();
		await expect(rows).toHaveCount(2);
		await page.getByRole('button', { name: 'Add row' }).click();
		await expect(rows.nth(2)).toHaveAttribute('aria-expanded', 'true');
	});

	test('moves a row from the keyboard and undoes it', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		await createBlock({
			requestUtils,
			title: 'Sorted rows',
			slug: 'sorted-rows',
			code: '<p>Sorted rows</p>',
			controls: {
				rows: {
					type: 'repeater',
					name: 'rows',
					placement: 'content',
					rows_label: 'Row {{title}}',
					rows_collapsible: 'true',
					rows_collapsed: 'true',
				},
				title: {
					type: 'text',
					name: 'title',
					placement: 'content',
					child_of: 'rows',
				},
			},
		});
		await createNewPost({ admin, page });
		await editor.insertBlock({
			name: 'lazyblock/sorted-rows',
			attributes: {
				rows: encodeURI(
					JSON.stringify([
						{ title: 'one' },
						{ title: 'two' },
						{ title: 'three' },
					])
				),
			},
		});
		const titles = editor.canvas.locator(
			'.lzb-gutenberg-repeater-btn-title'
		);
		const handles = editor.canvas.getByRole('button', {
			name: 'Reorder row',
			exact: true,
		});
		await expect(titles).toHaveText(['Row one', 'Row two', 'Row three']);

		await handles.first().focus();
		await page.keyboard.press('Space');
		await expect(
			editor.canvas.getByText('Position 1 of 3.')
		).toBeAttached();
		await page.keyboard.press('ArrowDown');
		await expect(
			editor.canvas.getByText('Position 2 of 3.')
		).toBeAttached();
		await page.keyboard.press('Space');
		await expect(titles).toHaveText(['Row two', 'Row one', 'Row three']);
		await expect(handles.nth(1)).toBeFocused();

		await page.getByRole('button', { name: 'Undo', exact: true }).click();
		await expect(titles).toHaveText(['Row one', 'Row two', 'Row three']);
	});

	test('shows formatting, icons and images in row titles', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		await createBlock({
			requestUtils,
			title: 'Titled rows',
			slug: 'titled-rows',
			code: '<p>Titled rows</p>',
			controls: {
				rows: {
					type: 'repeater',
					name: 'rows',
					placement: 'content',
					rows_label: '<em>{{#}}</em> {{title}} {{photo}}',
				},
				title: {
					type: 'text',
					name: 'title',
					placement: 'content',
					child_of: 'rows',
				},
				photo: {
					type: 'image',
					name: 'photo',
					placement: 'content',
					child_of: 'rows',
				},
			},
		});
		await createNewPost({ admin, page });
		await editor.insertBlock({
			name: 'lazyblock/titled-rows',
			attributes: {
				rows: encodeURI(
					JSON.stringify([
						{
							title: '<b style="color: red">Bold</b> 5 < 10 <svg viewBox="0 0 1 1"><path d="M0 0"></path></svg><lzb-probe>text</lzb-probe><td> <math><msup><mi>x</mi><mn>2</mn></msup></math><svg viewBox="0 0 1 1" data-x:y="1"><!-- icon -- outline --><style>path{fill:none}</style><path class="styled" d="M0 0"></path></svg><img name="body">',
							photo: {
								url: '/wp-includes/images/w-logo-blue.png',
							},
						},
						{
							title: '<i style="position: fixed; inset: 0; width: 100vw; height: 100vh; z-index: 9">Cover</i>',
						},
					])
				),
			},
		});

		const titles = editor.canvas.locator(
			'.lzb-gutenberg-repeater-btn-title'
		);
		const title = titles.first();
		await expect(title).toHaveText('1 Bold 5 < 10 text x2');
		await expect(title.locator('em')).toHaveText('1');
		await expect(title.locator('b')).toHaveAttribute('style', 'color: red');
		await expect(title.locator('svg[viewBox] path')).toHaveCount(1);
		await expect(title.locator('math msup')).toHaveCount(1);
		// The styles of an icon must not reach the page.
		await expect(title.locator('style, .styled')).toHaveCount(0);
		const icon = title.locator('img[src^="data:image/svg"]');
		await expect(icon).toHaveCount(1);
		await icon.evaluate((image) => image.decode());
		await expect(title.locator('img[name]')).toHaveCount(0);
		await expect(title.locator('img[src$=".png"]')).toHaveAttribute(
			'src',
			'/wp-includes/images/w-logo-blue.png'
		);
		await expect(title.locator('lzb-probe')).toHaveCount(0);

		// The styles of a value do not take the title out of its row.
		await expect(titles.nth(1)).toHaveText(/Cover/);
		expect(
			await titles
				.nth(1)
				.evaluate((element) =>
					element.contains(
						element.ownerDocument.elementFromPoint(2, 2)
					)
				)
		).toBe(false);
	});

	test('gives the arrow keys back when the row picked up is undone', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		await createBlock({
			requestUtils,
			title: 'Undone row',
			slug: 'undone-row',
			code: '<p>Undone row</p>',
			controls: {
				rows: { type: 'repeater', name: 'rows', placement: 'content' },
				title: {
					type: 'text',
					name: 'title',
					placement: 'content',
					child_of: 'rows',
				},
				note: {
					type: 'text',
					name: 'note',
					label: 'Note',
					placement: 'content',
				},
			},
		});
		await createNewPost({ admin, page });
		await editor.insertBlock({
			name: 'lazyblock/undone-row',
			attributes: { note: 'ab' },
		});
		const handle = editor.canvas.getByRole('button', {
			name: 'Reorder row',
			exact: true,
		});
		const note = editor.canvas.getByRole('textbox', { name: 'Note' });

		await editor.canvas.getByRole('button', { name: 'Add row' }).click();
		await handle.focus();
		await page.keyboard.press('Space');
		await expect(handle).toHaveAttribute('aria-pressed', 'true');
		await page.getByRole('button', { name: 'Undo', exact: true }).click();
		await expect(handle).toHaveCount(0);

		await note.click();
		await page.keyboard.press('Home');
		await page.keyboard.press('ArrowRight');
		await page.keyboard.type('-');
		await expect(note).toHaveValue('a-b');
	});

	test('moves, duplicates and removes rows from the row menu', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		await createBlock({
			requestUtils,
			title: 'Menu rows',
			slug: 'menu-rows',
			code: '<p>Menu rows</p>',
			controls: {
				rows: {
					type: 'repeater',
					name: 'rows',
					placement: 'content',
					rows_label: '{{title}}',
					rows_collapsible: 'true',
					rows_collapsed: 'true',
					rows_max: '3',
				},
				title: {
					type: 'text',
					name: 'title',
					placement: 'content',
					child_of: 'rows',
				},
			},
		});
		await createNewPost({ admin, page });
		await editor.insertBlock({
			name: 'lazyblock/menu-rows',
			attributes: {
				rows: encodeURI(
					JSON.stringify([{ title: 'one' }, { title: 'two' }])
				),
			},
		});
		const titles = editor.canvas.locator(
			'.lzb-gutenberg-repeater-btn-title'
		);
		const menus = editor.canvas.getByRole('button', {
			name: 'Row options',
			exact: true,
		});
		const choose = (name) =>
			page.getByRole('menuitem', { name, exact: true }).click();

		await menus.first().click();
		await expect(
			page.getByRole('menuitem', { name: 'Move up' })
		).toBeDisabled();
		await choose('Move down');
		await expect(titles).toHaveText(['two', 'one']);
		await expect(menus.nth(1)).toBeFocused();

		await menus.nth(1).click();
		await choose('Duplicate');
		await expect(titles).toHaveText(['two', 'one', 'one']);
		await expect(
			editor.canvas.getByRole('button', { name: 'Add row' })
		).toBeDisabled();

		await menus.nth(0).click();
		await expect(
			page.getByRole('menuitem', { name: 'Duplicate' })
		).toHaveCount(0);
		await choose('Remove');
		await expect(titles).toHaveText(['one', 'one']);
	});

	test('should render Repeater block correctly', async ({
		page,
		editor,
		admin,
		requestUtils,
		context,
	}) => {
		await manuallyAddRepeaterBlock(page, editor, admin, requestUtils);

		await createNewPost({ admin, page });

		await insertLazyBlock({
			page,
			editor,
			name: 'lazyblock/test-repeater-block',
		});

		await page.getByRole('button', { name: 'Add row' }).click();
		await page.getByLabel('Text control nested in').click();
		await page.getByLabel('Text control nested in').fill('Test Row 1');
		await page.getByRole('button', { name: 'Add row' }).click();
		await page.getByLabel('Text control nested in').click();
		await page.getByLabel('Text control nested in').fill('Test Row 2');
		await page.getByRole('button', { name: 'Add row' }).click();
		await page.getByLabel('Text control nested in').click();
		await page.getByLabel('Text control nested in').fill('Test Row 3');

		await expect(
			page.getByRole('button', { name: 'Row options', exact: true })
		).toHaveCount(3);

		// Editor render. The preview is rendered by PHP behind a REST request,
		// so give it the same budget as the other backend-rendered specs.
		await expect(
			editor.canvas
				.locator('.wp-block-lazyblock-test-repeater-block')
				.getByText('Test Row 1')
		).toBeVisible({ timeout: 15000 });

		await expect(
			editor.canvas
				.locator('.wp-block-lazyblock-test-repeater-block')
				.getByText('Test Row 2')
		).toBeVisible({ timeout: 15000 });

		await expect(
			editor.canvas
				.locator('.wp-block-lazyblock-test-repeater-block')
				.getByText('Test Row 3')
		).toBeVisible({ timeout: 15000 });

		// Publish.
		await page
			.getByRole('button', { name: 'Publish', exact: true })
			.click();
		await page
			.getByLabel('Editor publish')
			.getByRole('button', { name: 'Publish', exact: true })
			.click();

		// View Post opens in a new tab, so we need to handle it.
		const [frontendPage] = await Promise.all([
			context.waitForEvent('page'),
			page
				.getByLabel('Editor publish')
				.getByRole('link', { name: 'View Post' })
				.click(),
		]);

		await frontendPage.waitForLoadState('domcontentloaded');

		// Frontend render.
		await expect(frontendPage.getByText('Test Row 1')).toBeVisible();
		await expect(frontendPage.getByText('Test Row 2')).toBeVisible();
		await expect(frontendPage.getByText('Test Row 3')).toBeVisible();
	});
});
