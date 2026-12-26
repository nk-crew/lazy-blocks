/**
 * WordPress dependencies
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import {
	openBlockBuilder,
	openSetting,
	showOption,
} from '../utils/block-builder';
import { createBlock } from '../utils/create-block';
import { removeAllBlocks } from '../utils/remove-all-blocks';

test.describe('block builder tabs', () => {
	test.afterEach(async ({ requestUtils }) => {
		await removeAllBlocks({ requestUtils });
	});

	test('a locked stylesheet remains focusable without file actions', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Code lock fixture',
			slug: 'code-lock-fixture',
			code: '<p>Copyable source</p>',
		});
		await requestUtils.rest({
			path: '/lazy-blocks/v1/update-block-data',
			method: 'POST',
			data: {
				post_id: blockID,
				data: { style_editor: 'p { color: teal; }' },
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		await page.evaluate(() =>
			wp.hooks.addFilter(
				'lzb.constructor.code-settings.read-only',
				'test/code-lock',
				(locked, tab) => locked || tab === 'editor-style'
			)
		);
		await page
			.getByRole('tab', { name: 'editor.css', exact: true })
			.click();
		await expect(
			editor.canvas.getByRole('button', { name: 'File actions' })
		).toHaveCount(0);
		const code = editor.canvas.locator('.ace_editor');
		await expect(code).toBeVisible();
		const input = code.locator('.ace_text-input');
		await expect(input).toHaveJSProperty('readOnly', true);
		await input.focus();
		await expect(input).toBeFocused();
	});

	test('keeps each tab icon and label on one line', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Tabs Block',
			slug: 'test-tabs-block',
			code: '<p>Tabs</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		const tabs = page
			.getByRole('tablist', { name: 'Workspace' })
			.getByRole('tab');
		await expect(tabs.first()).toBeVisible();
		expect(await tabs.count()).toBeGreaterThanOrEqual(4);

		const layouts = await tabs.evaluateAll((elements) =>
			elements.map((tab) => {
				const svg = tab.querySelector('svg');
				const icon = svg.getBoundingClientRect();
				const label = document.createRange();
				label.selectNodeContents(svg.parentNode);
				label.setStartAfter(svg);

				return {
					text: tab.textContent.trim(),
					iconTop: icon.top,
					iconBottom: icon.bottom,
					lines: [...label.getClientRects()].map((rect) => ({
						top: rect.top,
						bottom: rect.bottom,
					})),
				};
			})
		);

		for (const { text, iconTop, iconBottom, lines } of layouts) {
			// Every line box of the label overlaps the icon vertically, so the
			// label sits beside the icon instead of wrapping below it.
			expect(lines.length, text).toBeGreaterThan(0);
			for (const line of lines) {
				expect(line.top, text).toBeLessThan(iconBottom);
				expect(line.bottom, text).toBeGreaterThan(iconTop);
			}
		}
	});

	test('keeps the underline under the active tab in a right-to-left language', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Right To Left Tabs',
			slug: 'test-right-to-left-tabs',
			code: '<p>Tabs</p>',
		});
		await openBlockBuilder({ page, editor, admin, blockID });

		await page.evaluate(async () => {
			document.documentElement.dir = 'rtl';
			const link = document.querySelector(
				'link[href*="/block-builder.css"]'
			);
			await new Promise((resolve) => {
				link.addEventListener('load', resolve);
				link.href = link.href.replace('.css', '-rtl.css');
			});
		});
		const workspace = page.getByRole('tablist', { name: 'Workspace' });
		const tab = workspace.getByRole('tab', { name: 'block.css' });
		await tab.click();
		await expect(tab).toHaveAttribute('aria-selected', 'true');

		await expect
			.poll(() =>
				workspace.evaluate((list) => {
					const line = window.getComputedStyle(list, '::after');
					const selected = list.querySelector(
						'[aria-selected="true"]'
					);
					return Math.abs(
						list.getBoundingClientRect().left +
							parseFloat(line.left) +
							new DOMMatrix(line.transform).m41 -
							list.scrollLeft -
							selected.getBoundingClientRect().left
					);
				})
			)
			.toBeLessThan(1);
	});

	test('opens Preview first and adds editor files and content controls on demand', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Workspace',
			slug: 'test-workspace',
			code: '<p>Workspace sample</p>',
			codeSingleOutput: true,
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const workspace = page.getByRole('tablist', { name: 'Workspace' });
		const preview = workspace.getByRole('tab', { name: 'Preview' });
		const content = workspace.getByRole('tab', {
			name: 'Content controls',
		});
		const add = page.getByRole('button', { name: 'Add to workspace' });
		await expect(preview).toHaveAttribute('aria-selected', 'true');
		await expect(content).toHaveCount(0);
		await expect(add).toHaveAttribute('aria-haspopup', 'menu');
		await add.press('Enter');
		const menu = page.getByRole('menu', { name: 'Add to workspace' });
		const addEditor = menu.getByRole('menuitem', {
			name: 'editor.html',
			exact: true,
		});
		await expect(addEditor).toBeFocused();
		await page.keyboard.press('ArrowDown');
		await expect(
			menu.getByRole('menuitem', { name: 'editor.css', exact: true })
		).toBeFocused();
		await page.keyboard.press('ArrowUp');
		await expect(addEditor).toBeFocused();
		await page.keyboard.press('Enter');
		await expect(
			workspace.getByRole('tab', { name: 'editor.html' })
		).toHaveAttribute('aria-selected', 'true');
		const code = editor.canvas.locator('.ace_editor');
		await expect(code).toBeVisible();
		const editorCode = () =>
			code.evaluate((element) => element.env.editor.getValue());
		expect(await editorCode()).toBe('<p>Workspace sample</p>');

		await code.evaluate((element) =>
			element.env.editor.setValue('<p>Editor sample</p>')
		);
		await editor.canvas
			.getByRole('button', { name: 'File actions', exact: true })
			.click();
		await page
			.getByRole('menuitem', { name: 'Use block code in the editor' })
			.click();
		await expect(
			workspace.getByRole('tab', { name: 'editor.html' })
		).toHaveCount(0);
		await add.click();
		await addEditor.click();
		await expect.poll(editorCode).toBe('<p>Editor sample</p>');

		const visibility = editor.canvas.getByRole('button', {
			name: /Preview in editor/,
		});
		await visibility.click();
		await page
			.getByRole('menuitemradio', { name: 'Never', exact: true })
			.click();
		await expect(
			workspace.getByRole('tab', { name: 'editor.html' })
		).toHaveCount(0);
		await expect(preview).toHaveAttribute('aria-selected', 'true');
		await add.click();
		await page
			.getByRole('menuitem', { name: 'Content control', exact: true })
			.click();
		await page
			.getByRole('searchbox', { name: 'Search control types' })
			.fill('Text');
		await page.getByRole('button', { name: 'Text', exact: true }).click();
		await expect(content).toHaveAttribute('aria-selected', 'true');
		await expect(
			editor.canvas.locator('[data-control-name="text"]')
		).toBeVisible();
	});

	test('keeps the tabs in place on every tab', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		await page.setViewportSize({ width: 1920, height: 1080 });
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Workspace Rows',
			slug: 'test-workspace-rows',
			code: '<p>Workspace sample</p>',
			codeSingleOutput: true,
			controls: {
				control_note: {
					type: 'text',
					name: 'note',
					label: 'Note',
					placement: 'content',
					child_of: '',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const workspace = page.getByRole('tablist', { name: 'Workspace' });
		const tab = (name) => workspace.getByRole('tab', { name });
		const { canvas } = editor;
		const frame = canvas.locator('iframe[title="Block preview"]');
		const place = async (locator) => {
			const { x, y, width, height } = await locator.boundingBox();
			return [x, y, width, height].map(Math.round);
		};
		await expect(frame).toBeVisible();
		const tabs = await place(tab('Preview'));
		const area = await place(page.locator('iframe[name="editor-canvas"]'));
		const [previewX, previewY, previewWidth] = await place(frame);
		expect(previewWidth).toBe(800);
		// The preview is in the middle of the canvas.
		expect(
			Math.abs(previewX - area[0] - (area[2] - previewWidth) / 2)
		).toBeLessThanOrEqual(1);
		// The toolbar stands above the block, as in the WordPress editor.
		const [toolbarX, toolbarY, , toolbarHeight] = await place(
			canvas.getByRole('toolbar', { name: 'Block preview toolbar' })
		);
		expect([toolbarX, toolbarY + toolbarHeight + 8]).toEqual([
			previewX,
			previewY,
		]);

		await tab('block.html').click();
		expect(await place(tab('Preview'))).toEqual(tabs);
		const codeTools = canvas.locator(
			'.lzb-block-builder-output-code-toolbar'
		);
		const tools = await place(codeTools);
		expect(tools.slice(0, 3)).toEqual(area.slice(0, 3));
		expect((await place(canvas.locator('.ace_editor')))[2]).toBe(area[2]);

		await tab('Content controls').click();
		expect(await place(tab('Preview'))).toEqual(tabs);
		const [contentX, , contentWidth] = await place(
			canvas.locator('.lzb-block-builder-controls')
		);
		expect([contentX, contentWidth]).toEqual([previewX, previewWidth]);

		// The last output shows at once, before the block is rendered again.
		await page.route(/block-builder-preview/, () => {});
		await tab('Preview').click();
		await expect(frame.contentFrame().locator('p')).toHaveText(
			'Workspace sample'
		);

		// A notice stands above the tabs, not between them and the tools of the code.
		await tab('block.html').click();
		await page.evaluate(() =>
			window.wp.data
				.dispatch('core/notices')
				.createErrorNotice('Could not save', { id: 'test-notice' })
		);
		await expect
			.poll(async () => (await place(tab('Preview')))[1])
			.toBeGreaterThan(tabs[1]);
		expect((await place(codeTools))[1] - tools[1]).toBe(
			(await place(tab('Preview')))[1] - tabs[1]
		);
		await page.evaluate(() =>
			window.wp.data.dispatch('core/notices').removeNotice('test-notice')
		);
		await expect.poll(() => place(codeTools)).toEqual(tools);

		// The size of a device changes the preview, not the code.
		await tab('Preview').click();
		await page.evaluate(() =>
			window.wp.data.dispatch('core/editor').setDeviceType('Mobile')
		);
		await expect
			.poll(async () => (await place(frame))[2])
			.toBeLessThan(480);
		expect(await place(tab('Preview'))).toEqual(tabs);
		await tab('block.html').click();
		expect(await place(codeTools)).toEqual(tools);
		expect((await place(canvas.locator('.ace_editor')))[2]).toBe(area[2]);
	});

	test('starts Preview with the published template and follows the editor file once selected', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Preview Context',
			slug: 'test-preview-context',
			code: '<figure useBlockProps>Published output</figure>',
			editorCode: '<figure>Editor output</figure>',
		});
		await openBlockBuilder({ page, editor, admin, blockID });

		const output = editor.canvas.frameLocator(
			'iframe[title="Block preview"]'
		);
		await expect(
			output.locator('figure.wp-block-lazyblock-test-preview-context')
		).toHaveText('Published output');

		await page
			.getByRole('tab', { name: 'editor.html', exact: true })
			.click();
		await page.getByRole('tab', { name: 'Preview', exact: true }).click();
		await expect(output.locator('figure')).toHaveText('Editor output');
		await page.getByRole('tab', { name: 'view.js', exact: true }).click();
		await page.getByRole('tab', { name: 'Preview', exact: true }).click();
		await expect(output.locator('figure')).toHaveText('Published output');
	});

	test('uses temporary field values in Preview and restores the defaults', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Preview Values',
			slug: 'test-preview-values',
			code: '<h2>{{headline}}</h2><p>{{secondary}}</p>',
			codeSingleOutput: true,
			controls: {
				control_message: {
					type: 'text',
					name: 'headline',
					label: 'Message',
					placement: 'inspector',
					child_of: '',
					default: 'Default message',
					save_in_meta: 'true',
					save_in_meta_name: 'message',
				},
				control_other: {
					type: 'text',
					name: 'message',
					label: 'Other field',
					placement: 'inspector',
					child_of: '',
					default: 'Other message',
				},
				control_secondary: {
					type: 'text',
					name: 'secondary',
					label: 'Secondary note',
					placement: 'inspector',
					child_of: '',
					default: 'Second default',
					save_in_meta: 'true',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const output = editor.canvas
			.frameLocator('iframe[title="Block preview"]')
			.getByRole('heading');
		await expect(output).toHaveText('Default message');
		const inspector = page.locator('.lzb-block-builder-inspector');
		await editor.canvas
			.getByRole('button', { name: 'Test values', exact: true })
			.click();
		await inspector
			.getByRole('textbox', { name: 'Message', exact: true })
			.fill('Sample message');
		await expect(output).toHaveText('Sample message');
		await expect(
			inspector.getByRole('textbox', { name: 'Message', exact: true })
		).toHaveValue('Sample message');
		await expect(
			page.getByRole('button', { name: 'Save', exact: true })
		).toBeDisabled();
		const back = inspector.getByRole('button', {
			name: 'Inspector',
			exact: true,
		});
		await back.click();
		await inspector
			.getByRole('button', { name: 'Edit Secondary note', exact: true })
			.click();
		await inspector
			.getByRole('textbox', { name: /Default Value/i })
			.fill('Second changed');
		await back.click();
		await expect(
			editor.canvas
				.frameLocator('iframe[title="Block preview"]')
				.getByText('Second changed', { exact: true })
		).toBeVisible();
		await expect(output).toHaveText('Sample message');
		await editor.canvas
			.getByRole('button', { name: 'Test values', exact: true })
			.click();
		await inspector
			.getByRole('button', { name: 'Reset', exact: true })
			.click();
		await expect(output).toHaveText('Default message');
	});

	test('uses registered defaults for checkboxes and multiple selects', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Typed Preview Defaults',
			slug: 'test-typed-preview-defaults',
			code: '<p>{{#if enabled}}Enabled{{else}}Disabled{{/if}}</p><ul>{{#each palette}}<li>{{this}}</li>{{/each}}</ul>',
			codeSingleOutput: true,
			controls: {
				control_flag: {
					type: 'checkbox',
					name: 'enabled',
					label: 'Flag',
					alongside_text: 'Enable flag',
					placement: 'inspector',
					child_of: '',
					checked: 'true',
				},
				control_palette: {
					type: 'select',
					name: 'palette',
					label: 'Palette',
					placement: 'inspector',
					child_of: '',
					multiple: 'true',
					default: 'red,blue',
					choices: [
						{ label: 'Red', value: 'red' },
						{ label: 'Blue', value: 'blue' },
					],
				},
				control_zero: {
					type: 'select',
					name: 'zero',
					label: 'Zero option',
					placement: 'inspector',
					child_of: '',
					multiple: 'true',
					default: '0',
					choices: [{ label: 'Zero', value: '0' }],
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const output = editor.canvas.frameLocator(
			'iframe[title="Block preview"]'
		);
		await expect(
			output.getByText('Enabled', { exact: true })
		).toBeVisible();
		await expect(output.locator('li')).toHaveText(['red', 'blue']);

		const inspector = page.locator('.lzb-block-builder-inspector');
		await editor.canvas
			.getByRole('button', { name: 'Test values', exact: true })
			.click();
		const flag = inspector.getByRole('checkbox', { name: 'Enable flag' });
		await expect(flag).toBeChecked();
		const picked = (name) =>
			inspector
				.locator(`[data-lazyblocks-control-name="${name}"]`)
				.getByRole('button', { name: /^Remove / });
		await expect(picked('palette')).toHaveCount(2);
		await expect(picked('zero')).toHaveCount(0);
		await flag.uncheck();
		await expect(
			output.getByText('Disabled', { exact: true })
		).toBeVisible();
		await inspector
			.getByRole('button', { name: 'Reset', exact: true })
			.click();
		await expect(flag).toBeChecked();
		await expect(
			output.getByText('Enabled', { exact: true })
		).toBeVisible();
	});

	test('keeps the toggle default visible and updates a legacy boolean in Preview', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Toggle Default',
			slug: 'test-toggle-default',
			code: '<p>{{#if enabled}}Enabled{{else}}Disabled{{/if}}</p>',
			codeSingleOutput: true,
			controls: {
				control_flag: {
					type: 'toggle',
					name: 'enabled',
					label: 'Flag',
					placement: 'inspector',
					child_of: '',
					default: true,
					checked: 'true',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const preview = editor.canvas.frameLocator(
			'iframe[title="Block preview"]'
		);
		await expect(
			preview.getByText('Enabled', { exact: true })
		).toBeVisible();

		const inspector = page.locator('.lzb-block-builder-inspector');
		const editFlag = inspector.getByRole('button', {
			name: 'Edit Flag',
			exact: true,
		});
		const checked = inspector.getByRole('checkbox', {
			name: 'Checked by default',
			exact: true,
		});
		await editFlag.click();
		await expect(checked).toBeChecked();
		await checked.uncheck();
		await expect(
			preview.getByText('Disabled', { exact: true })
		).toBeVisible();

		await inspector
			.getByRole('button', { name: 'Inspector', exact: true })
			.click();
		await editFlag.click();
		await expect(checked).not.toBeChecked();
		await checked.check();
		await expect(
			preview.getByText('Enabled', { exact: true })
		).toBeVisible();
	});

	test('discards a test value after changing a checkbox to multiple', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Checkbox Mode',
			slug: 'test-checkbox-mode',
			code: '<p>{{#if enabled}}Enabled{{else}}Disabled{{/if}}</p>',
			codeSingleOutput: true,
			controls: {
				control_flag: {
					type: 'checkbox',
					name: 'enabled',
					label: 'Flag',
					alongside_text: 'Enable flag',
					placement: 'inspector',
					child_of: '',
					checked: 'false',
					multiple: 'false',
					choices: [{ label: 'Choice one', value: 'one' }],
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const inspector = page.locator('.lzb-block-builder-inspector');
		const openTestValues = async () => {
			await editor.canvas
				.getByRole('button', { name: 'Test values', exact: true })
				.click();
		};
		const back = inspector.getByRole('button', {
			name: 'Inspector',
			exact: true,
		});
		const flag = inspector.getByRole('checkbox', { name: 'Enable flag' });
		const editFlag = inspector.getByRole('button', {
			name: 'Edit Flag',
			exact: true,
		});
		const multiple = inspector.getByRole('checkbox', {
			name: 'Multiple',
			exact: true,
		});

		await openTestValues();
		await flag.check();
		await back.click();
		await editFlag.click();
		await showOption(page, 'Multiple');
		await multiple.check();
		await back.click();
		await openTestValues();
		await expect(
			inspector.getByRole('checkbox', { name: 'Choice one' })
		).not.toBeChecked();
		await back.click();
		await editFlag.click();
		await multiple.uncheck();
		await back.click();
		await openTestValues();
		await expect(flag).not.toBeChecked();
	});

	test('discards a repeater test row when a child checkbox changes to multiple', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Repeater Checkbox Mode',
			slug: 'test-repeater-checkbox-mode',
			code: '<p>{{#each rows}}{{#if enabled}}Enabled{{else}}Disabled{{/if}}{{else}}No rows{{/each}}</p>',
			codeSingleOutput: true,
			controls: {
				control_repeater: {
					type: 'repeater',
					name: 'rows',
					label: 'Rows',
					placement: 'inspector',
					child_of: '',
				},
				control_flag: {
					type: 'checkbox',
					name: 'enabled',
					label: 'Nested flag',
					alongside_text: 'Enable flag',
					placement: 'inspector',
					child_of: 'control_repeater',
					checked: 'false',
					multiple: 'false',
					choices: [{ label: 'Choice one', value: 'one' }],
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const inspector = page.locator('.lzb-block-builder-inspector');
		const output = editor.canvas.frameLocator(
			'iframe[title="Block preview"]'
		);
		const openTestValues = async () => {
			await editor.canvas
				.getByRole('button', { name: 'Test values', exact: true })
				.click();
		};
		const addRow = inspector.getByRole('button', { name: 'Add row' });
		const back = inspector.getByRole('button', {
			name: 'Inspector',
			exact: true,
		});
		const flag = inspector.getByRole('checkbox', { name: 'Enable flag' });
		await openTestValues();
		await addRow.click();
		await flag.check();
		await expect(
			output.getByText('Enabled', { exact: true })
		).toBeVisible();
		await back.click();
		await inspector
			.getByRole('button', { name: 'Show 1 child control', exact: true })
			.click();
		await inspector
			.getByRole('button', { name: 'Nested flag', exact: true })
			.click();
		await showOption(page, 'Multiple');
		await inspector
			.getByRole('checkbox', { name: 'Multiple', exact: true })
			.check();
		await back.click();
		await openTestValues();
		await expect(
			output.getByText('No rows', { exact: true })
		).toBeVisible();
		await addRow.click();
		const option = inspector.getByRole('checkbox', { name: 'Choice one' });
		await expect(option).not.toBeChecked();
		await option.check();
		await expect(
			output.getByText('Enabled', { exact: true })
		).toBeVisible();
	});

	test('closes an empty optional editor stylesheet without saving an edit', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Optional Editor Stylesheet',
			slug: 'test-optional-editor-stylesheet',
			code: '<p>Stylesheet preview</p>',
			codeSingleOutput: true,
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const add = page.getByRole('button', { name: 'Add to workspace' });
		const styleTab = page.getByRole('tab', {
			name: 'editor.css',
			exact: true,
		});
		await add.click();
		await page
			.getByRole('menuitem', { name: 'editor.css', exact: true })
			.click();
		await expect(styleTab).toHaveAttribute('aria-selected', 'true');
		await editor.canvas
			.getByRole('button', { name: 'File actions', exact: true })
			.click();
		await page
			.getByRole('menuitem', { name: 'Close editor.css', exact: true })
			.click();
		await expect(styleTab).toHaveCount(0);
		await expect(
			page.getByRole('tab', { name: 'block.css', exact: true })
		).toHaveAttribute('aria-selected', 'true');
		await expect(
			page.getByRole('button', { name: 'Save', exact: true })
		).toBeDisabled();
	});

	test('removes a saved editor stylesheet in Free', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		test.skip(
			Boolean(process.env.CORE),
			'Free stylesheet actions without Pro'
		);

		const blockID = await createBlock({
			requestUtils,
			title: 'Test Saved Editor CSS',
			slug: 'test-saved-editor-css',
			code: '<p>Stylesheet preview</p>',
		});
		await requestUtils.rest({
			path: '/lazy-blocks/v1/update-block-data',
			method: 'POST',
			data: {
				post_id: blockID,
				data: { style_editor: 'p { color: teal; }' },
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const styleTab = page.getByRole('tab', {
			name: 'editor.css',
			exact: true,
		});
		await styleTab.click();
		await editor.canvas
			.getByRole('button', { name: 'File actions', exact: true })
			.click();
		page.once('dialog', (dialog) => dialog.accept());
		await page
			.getByRole('menuitem', { name: 'Remove editor.css', exact: true })
			.click();
		await expect(styleTab).toHaveCount(0);
		expect(
			await page.evaluate(
				() =>
					window.wp.data
						.select('lazy-blocks/block-data')
						.getBlockData().style_editor
			)
		).toBe('');
	});

	test('keeps a repeater expanded and restores focus to its child field', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Repeater Focus',
			slug: 'test-repeater-focus',
			code: '<p>Repeater preview</p>',
			codeSingleOutput: true,
			controls: {
				control_repeater: {
					type: 'repeater',
					name: 'rows',
					label: 'Rows',
					placement: 'inspector',
					child_of: '',
				},
				control_child: {
					type: 'text',
					name: 'nested',
					label: 'Nested field',
					placement: 'inspector',
					child_of: 'control_repeater',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const inspector = page.locator('.lzb-block-builder-inspector');
		await inspector
			.getByRole('button', { name: 'Show 1 child control', exact: true })
			.click();
		const child = inspector.getByRole('button', {
			name: 'Nested field',
			exact: true,
		});
		const trailingInset = await child.evaluate((label) => {
			const item = label.closest('.lzb-block-builder-controls-item');
			const sidebar = label.closest('.lzb-block-builder-inspector');
			return (
				sidebar.getBoundingClientRect().right -
				item.getBoundingClientRect().right
			);
		});
		expect(trailingInset).toBeGreaterThanOrEqual(16);
		await child.click();
		await expect(page.locator('#lazyblocks-settings-row-label')).toHaveText(
			'Nested field'
		);
		await inspector
			.getByRole('button', { name: 'Inspector', exact: true })
			.click();
		await expect(child).toBeFocused();
	});

	test('warns about block attribute names that would collide', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Control names fixture',
			slug: 'control-names-fixture',
			code: '<p>Control names fixture</p>',
			controls: {
				first: {
					type: 'text',
					name: 'first',
					label: 'First field',
					placement: 'inspector',
				},
				second: {
					type: 'text',
					name: 'second',
					label: 'Second field',
					placement: 'inspector',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		await page
			.locator('.lzb-block-builder-inspector')
			.getByRole('button', { name: 'Edit First field', exact: true })
			.click();
		const name = await openSetting(page, 'Name');
		const input = name.getByRole('textbox', { name: 'Name', exact: true });

		await input.fill('anchor');
		await expect(
			name.getByText(
				'This name is reserved for block settings. Choose a different name.'
			)
		).toBeVisible();
		await input.fill('align');
		await expect(
			name.getByText(
				'This name is reserved for block settings. Choose a different name.'
			)
		).toBeVisible();
		await input.fill('second');
		await expect(
			name.getByText(
				'Another control already uses this name here. Choose a different name.'
			)
		).toBeVisible();
		await input.fill('first');
		await expect(
			name.getByText(
				'Another control already uses this name here. Choose a different name.'
			)
		).toHaveCount(0);
	});

	test('keeps a new inspector control in the group that added it', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Inspector Groups',
			slug: 'test-inspector-groups',
			code: '<p>Groups</p>',
			codeSingleOutput: true,
			controls: {
				control_accent: {
					type: 'text',
					name: 'accent',
					label: 'Accent',
					placement: 'inspector',
					child_of: '',
					group: 'styles',
				},
				control_advanced: {
					type: 'text',
					name: 'advanced',
					label: 'Advanced field',
					placement: 'inspector',
					child_of: '',
					group: 'advanced',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const inspector = page.locator('.lzb-block-builder-inspector');
		await inspector
			.getByRole('tab', { name: 'Styles', exact: true })
			.click();
		await expect(
			inspector.getByRole('button', { name: 'Edit Accent' })
		).toBeVisible();
		await inspector
			.getByRole('button', { name: 'Add control', exact: true })
			.click();
		await page
			.getByRole('searchbox', { name: 'Search control types' })
			.fill('Text');
		await page.getByRole('button', { name: 'Text', exact: true }).click();
		await inspector
			.getByRole('textbox', { name: 'Label', exact: true })
			.fill('Second style');
		await inspector
			.getByRole('button', { name: 'Inspector', exact: true })
			.click();
		await expect(
			inspector.getByRole('button', { name: 'Edit Second style' })
		).toBeVisible();
		await inspector
			.getByRole('tab', { name: 'Settings', exact: true })
			.click();
		await expect(
			inspector.getByRole('button', { name: 'Edit Second style' })
		).toHaveCount(0);
		// An empty group keeps the panel gutter above its Add control.
		const tabs = await inspector.getByRole('tablist').last().boundingBox();
		const empty = await inspector
			.locator('.lzb-block-builder-controls-empty button:visible')
			.boundingBox();
		expect(Math.round(empty.y - (tabs.y + tabs.height))).toBe(16);
		const field = inspector.getByRole('button', {
			name: 'Edit Advanced field',
		});
		await expect(field).toBeVisible();
		await field.click();
		await inspector
			.getByRole('button', { name: 'Inspector', exact: true })
			.click();
		await expect(field).toBeFocused();
	});
});
