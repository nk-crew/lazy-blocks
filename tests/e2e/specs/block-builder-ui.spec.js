/**
 * WordPress dependencies
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import {
	openBlockBuilder,
	openSetting,
	saveBlockBuilder,
	settingRow,
	showOption,
} from '../utils/block-builder';
import { createBlock } from '../utils/create-block';
import { removeAllBlocks } from '../utils/remove-all-blocks';

function getBlockData(page) {
	return page.evaluate(() =>
		window.wp.data.select('lazy-blocks/block-data').getBlockData()
	);
}

function getSelectedControl(page) {
	return page.evaluate(() =>
		window.wp.data.select('lazy-blocks/block-data').getSelectedControl()
	);
}

test.describe('block builder interface', () => {
	test.afterEach(async ({ page, requestUtils }) => {
		await removeAllBlocks({ requestUtils });
		// WordPress saves a closed settings sidebar for the user a few seconds later,
		// and the next tests would open the editor without it.
		await page.close();
		await requestUtils.resetPreferences();
	});

	test('Tab goes through every workspace of the canvas and leaves it', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const errors = [];
		page.on('pageerror', ({ message }) => errors.push(message));
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Tab Block',
			slug: 'test-tab-block',
			code: '<p>Text with a <a href="#link">link</a></p>',
			controls: {
				control_text: {
					type: 'text',
					name: 'text',
					label: 'Text',
					placement: 'content',
				},
			},
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		const canvas = editor.canvas.locator('.lzb-block-builder-canvas');
		const enterCanvas = async () => {
			await page
				.getByRole('button', { name: 'Add to workspace' })
				.focus();
			await page.keyboard.press('Tab');
			await expect(canvas).toBeFocused();
			await page.keyboard.press('Tab');
		};
		const inCanvas = (name) => editor.canvas.getByRole('button', { name });
		const sidebarTab = page.getByRole('tab', {
			name: 'Inspector',
			exact: true,
		});

		// The preview has its tools above the canvas and nothing to focus in it.
		await page.getByRole('button', { name: 'Add to workspace' }).focus();
		await page.keyboard.press('Tab');
		await expect(
			page
				.getByRole('toolbar', { name: 'Block preview toolbar' })
				.getByRole('button', { name: 'Change icon' })
		).toBeFocused();
		await page.keyboard.press('Tab');
		await expect(canvas).toBeFocused();
		await page.keyboard.press('Tab');
		await expect(sidebarTab).toBeFocused();

		await page.getByRole('tab', { name: 'Content controls' }).click();
		await enterCanvas();
		for (const name of ['Reorder Text', /^Text$/, 'Copy name text']) {
			await expect(inCanvas(name)).toBeFocused();
			await page.keyboard.press('Tab');
		}
		await inCanvas('Add control').focus();
		await page.keyboard.press('Tab');
		await expect(sidebarTab).toBeFocused();

		// Another workspace has no element that had the focus, so the canvas itself gets it.
		await page.getByRole('tab', { name: 'Preview' }).click();
		await page.getByRole('tab', { name: 'Content controls' }).click();
		await sidebarTab.focus();
		await expect(async () => {
			await page.keyboard.press('Shift+Tab');
			await expect(canvas).toBeFocused({ timeout: 100 });
		}).toPass({ intervals: [10] });
		await page.keyboard.press('Shift+Tab');
		await expect(inCanvas('Add control')).toBeFocused();
		expect(errors).toEqual([]);
	});

	test('adds controls from the type picker with search and keyboard', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Add Control Block',
			slug: 'test-add-control-block',
			code: '<p>Add</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		// An empty list shows only the add button.
		const emptyState = page
			.locator('.lzb-block-builder-controls-empty')
			.filter({
				has: page.getByRole('button', {
					name: 'Add control',
					exact: true,
				}),
			});
		await expect(emptyState).toHaveText('Add control');
		await emptyState
			.getByRole('button', { name: 'Add control', exact: true })
			.click();

		// The picker reuses the block inserter layout.
		await expect(
			page.locator(
				'.lzb-control-type-picker.block-editor-inserter__quick-inserter'
			)
		).toBeVisible();
		const search = page.getByRole('searchbox', {
			name: 'Search control types',
		});
		await expect(search).toBeFocused();
		await expect(
			page.getByRole('button', { name: 'Inner Blocks', exact: true })
		).toHaveCount(0);
		await search.fill('inner_blocks');
		await expect(page.getByText('No control types found.')).toBeVisible();
		await search.fill('gal');
		await page.keyboard.press('Enter');

		const label = page.locator('#lazyblocks-settings-row-label');
		await expect(label).toBeFocused();
		await expect(label).toHaveText('Gallery');
		expect(await page.evaluate(() => getSelection().toString())).toBe(
			'Gallery'
		);

		let control = await getSelectedControl(page);
		expect(control.type).toBe('gallery');
		expect(control.name).toBe('gallery');
		expect(control.placement).toBe('inspector');

		// Typing a label renames the new control.
		await page.keyboard.type('Photos');
		await expect(settingRow(page, 'Name')).toHaveAccessibleName(
			'Change Name: photos'
		);
		const inspector = page.locator('.lzb-block-builder-inspector');
		const back = inspector.getByRole('button', {
			name: 'Inspector',
			exact: true,
		});
		await back.click();
		await inspector
			.getByRole('button', { name: 'Add control', exact: true })
			.click();
		await expect(search).toBeFocused();
		await page.keyboard.press('ArrowDown');
		await expect(
			page.getByRole('button', { name: 'Text', exact: true }).first()
		).toBeFocused();
		await page.keyboard.press('ArrowRight');
		await page.keyboard.press('Enter');

		await expect(label).toBeFocused();
		await expect(label).toHaveText('Image');
		control = await getSelectedControl(page);
		expect(control.type).toBe('image');

		const data = await getBlockData(page);
		expect(
			Object.values(data.controls).map((item) => [item.type, item.name])
		).toEqual([
			['gallery', 'photos'],
			['image', 'image'],
		]);

		await back.click();
		const photos = inspector.getByRole('button', {
			name: 'Edit Photos',
			exact: true,
		});
		await photos.focus();
		await page.keyboard.press('ArrowDown');
		await expect(page.locator('#lazyblocks-settings-row-label')).toHaveText(
			'Image'
		);
		await back.click();
		await expect(
			inspector.getByRole('button', { name: 'Edit Image', exact: true })
		).toBeFocused();
	});

	test('groups the control settings and labels the toggles', async ({
		page,
		context,
		editor,
		admin,
		requestUtils,
	}) => {
		await context.grantPermissions(['clipboard-read', 'clipboard-write']);

		const blockID = await createBlock({
			requestUtils,
			title: 'Test Control Inspector Block',
			slug: 'test-control-inspector-block',
			code: '<p>{{title}}</p>',
			controls: {
				control_title: {
					type: 'text',
					name: 'title',
					label: 'Title',
					placement: 'content',
					child_of: '',
					required: 'true',
				},
			},
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		await page
			.getByRole('tab', { name: 'Content controls', exact: true })
			.click();
		await editor.canvas
			.locator('.lzb-block-builder-controls-item-label', {
				hasText: 'Title',
			})
			.click();

		const sidebar = page.locator(
			'.lzb-block-builder-controls-item-settings'
		);

		await expect(page.locator('#lazyblocks-settings-row-label')).toHaveText(
			'Title'
		);
		await expect(settingRow(page, 'Type')).toHaveAccessibleName(
			'Change Type: Text'
		);

		// The name in the list copies itself and shows a check for a second.
		const copyName = editor.canvas.getByRole('button', {
			name: 'Copy name title',
		});
		await copyName.click();
		await expect(
			editor.canvas.getByRole('button', { name: 'Copied' })
		).toBeVisible();
		expect(
			await page.evaluate(() => window.navigator.clipboard.readText())
		).toBe('title');
		await expect(copyName).toBeVisible({ timeout: 3000 });

		await expect(
			sidebar.getByRole('region', { name: 'Settings' })
		).toBeVisible();
		await expect(
			sidebar.getByRole('heading', { name: 'Options & values' })
		).toBeVisible();
		await expect(
			sidebar.getByRole('heading', { name: 'Behavior' })
		).toBeVisible();
		await expect(settingRow(page, 'Placement')).toHaveAccessibleName(
			/Content/
		);
		const help = sidebar.getByRole('textbox', { name: 'Help text' });
		await expect(help).toBeVisible();
		await help.fill('First line');
		await help.press('End');
		await help.press('Shift+Enter');
		await page.keyboard.insertText('Second line');
		await expect
			.poll(async () => (await getSelectedControl(page)).help)
			.toBe('First line\nSecond line');

		await expect(sidebar).not.toContainText('Lazy Blocks Pro');

		// Behavior shows the toggles in use, the menu adds the others.
		await expect(
			sidebar.getByRole('checkbox', { name: 'Required' })
		).toBeChecked();
		await sidebar.getByRole('button', { name: 'Behavior options' }).click();
		await page
			.getByRole('menuitemcheckbox', {
				name: 'Only when selected',
			})
			.click();
		await page.keyboard.press('Escape');
		await sidebar
			.getByRole('checkbox', {
				name: 'Only when selected',
			})
			.check();

		let control = await getSelectedControl(page);
		expect(control.hide_if_not_selected).toBe('true');

		const placement = await openSetting(page, 'Placement');
		await placement
			.getByRole('checkbox', { name: 'Also show in the inspector' })
			.check();
		await page.keyboard.press('Escape');
		control = await getSelectedControl(page);
		expect(control.placement).toBe('both');

		await settingRow(page, 'Type').click();
		const typeSearch = page.getByRole('searchbox', {
			name: 'Search control types',
		});
		await typeSearch.fill('Inner Blocks');
		await expect(page.getByText('No control types found.')).toBeVisible();
		await typeSearch.fill('Text Area');
		await page
			.getByRole('button', { name: 'Text Area', exact: true })
			.click();
		control = await getSelectedControl(page);
		expect(control.type).toBe('textarea');
		expect(control.name).toBe('title');
	});

	test('renders a header settings row above the control card', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const control = {
			type: 'text',
			placement: 'inspector',
			child_of: '',
		};
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Header Row Block',
			slug: 'test-header-row-block',
			code: '<p>{{title}}</p>',
			controls: {
				control_title: { ...control, name: 'title', label: 'Title' },
				control_plain: { ...control, name: 'plain', label: 'Plain' },
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		await page.evaluate(() => {
			const { element, hooks } = window.wp;
			const HeaderRow = ({ data }) =>
				element.createElement('p', null, `About ${data.label}`);
			HeaderRow.settingsGroup = 'header';
			hooks.addFilter(
				'lzb.constructor.control.settings-rows',
				'lzb-e2e/header-row',
				(rows, { data }) =>
					data.name === 'title'
						? { ...rows, test_header: HeaderRow }
						: rows
			);
		});

		const inspector = page.locator('.lzb-block-builder-inspector');
		const cardBelowRow = page.locator(
			':has(> p:text-is("About Title")) ~ .lzb-hybrid-definition'
		);
		const label = page.locator('#lazyblocks-settings-row-label');

		await inspector.locator('[data-control-id="control_title"]').click();
		await expect(label).toHaveText('Title');
		await expect(cardBelowRow).toBeVisible();

		await inspector
			.getByRole('button', { name: 'Inspector', exact: true })
			.click();
		await inspector.locator('[data-control-id="control_plain"]').click();
		await expect(label).toHaveText('Plain');
		await expect(inspector.getByText('About')).toHaveCount(0);
	});

	test('renders a header panel above the block card in the Block tab', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Header Panel Block',
			slug: 'test-header-panel-block',
			code: '<p>Header panel</p>',
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		await page.evaluate(() => {
			const { data: store, element, hooks } = window.wp;
			const HeaderPanel = ({ data }) =>
				element.createElement('p', null, `About ${data.slug}`);
			hooks.addFilter(
				'lzb.constructor.panels',
				'lzb-e2e/header-panel',
				(panels) => [
					...panels,
					{
						name: 'test-header',
						component: HeaderPanel,
						settingsGroup: 'header',
					},
				]
			);
			// The builder applies the filter when it renders.
			store
				.dispatch('lazy-blocks/block-data')
				.updateBlockData({ description: 'Rendered again' });
		});

		const inspector = page.locator('.lzb-block-builder-inspector');
		const notice = inspector.getByText('About test-header-panel-block');
		const card = inspector.locator('.lzb-block-builder-block-summary');

		await inspector
			.getByRole('tab', { name: 'Block', exact: true })
			.click();
		await expect(notice).toHaveCount(1);
		expect((await notice.boundingBox()).y).toBeLessThan(
			(await card.boundingBox()).y
		);

		await inspector
			.getByRole('tab', { name: 'Inspector', exact: true })
			.click();
		await expect(card).toBeVisible();
		await expect(notice).toHaveCount(0);
	});

	test('turns on a switch picked in the menu and resets only optional fields', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Optional Control Settings',
			slug: 'test-optional-control-settings',
			code: '<p>Options</p>',
			controls: {
				control_options: {
					type: 'select',
					name: 'options',
					label: 'Options',
					placement: 'inspector',
					child_of: '',
					choices: [{ label: 'One', value: 'one' }],
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		await page
			.getByRole('button', { name: 'Edit Options', exact: true })
			.click();

		const allowNull = page.getByRole('checkbox', { name: 'Allow null' });
		await expect(allowNull).toHaveCount(0);
		await showOption(page, 'Allow null');
		await expect(allowNull).toBeChecked();
		await expect
			.poll(async () => (await getSelectedControl(page)).allow_null)
			.toBe('true');
		const options = page.getByRole('button', {
			name: 'Options & values options',
			exact: true,
		});
		await options.click();
		await page.getByRole('menuitem', { name: 'Reset all' }).click();
		if ((await options.getAttribute('aria-expanded')) === 'true')
			await options.click();
		await expect(allowNull).toHaveCount(0);
		expect(await getSelectedControl(page)).toMatchObject({
			allow_null: 'false',
			choices: [{ label: 'One', value: 'one' }],
		});
		const choices = await openSetting(page, 'Choices');
		await expect(choices.getByPlaceholder('Value')).toHaveCSS(
			'border-top-width',
			'1px'
		);
		await choices.getByPlaceholder('Value').focus();
		await expect(choices.getByPlaceholder('Value')).toHaveCSS(
			'outline-style',
			'none'
		);
	});

	test('picks the default value of a color with the control itself', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Color Default',
			slug: 'test-color-default',
			code: '<p>Color</p>',
			controls: {
				control_color: {
					type: 'color',
					name: 'color',
					label: 'Color',
					placement: 'inspector',
					child_of: '',
					default: '#123456',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		await page
			.getByRole('button', { name: 'Edit Color', exact: true })
			.click();
		const value = page.getByRole('button', { name: /^Default value/ });
		await expect(value).toHaveAccessibleName('Default value #123456');
		await value.click();
		await page.getByRole('button', { name: 'Clear', exact: true }).click();
		await expect
			.poll(async () => (await getSelectedControl(page)).default)
			.toBe('');
	});

	test('keeps a default value that its picker cannot read as text', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const shared = { placement: 'inspector', child_of: '' };
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Text Defaults',
			slug: 'test-text-defaults',
			code: '<p>Defaults</p>',
			controls: {
				control_color: {
					...shared,
					type: 'color',
					name: 'color',
					label: 'Color',
					default: 'var(--accent)',
				},
				control_time: {
					...shared,
					type: 'date_time',
					name: 'time',
					label: 'Time',
					date_time_picker: 'time',
					default: '10:30',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const value = page.getByRole('textbox', { name: 'Default value' });
		await page
			.getByRole('button', { name: 'Edit Color', exact: true })
			.click();
		await expect(value).toHaveValue('var(--accent)');
		await page
			.locator('.lzb-block-builder-inspector-header')
			.getByRole('button', { name: 'Inspector' })
			.click();
		await page
			.getByRole('button', { name: 'Edit Time', exact: true })
			.click();
		await expect(value).toHaveValue('10:30');
	});

	test('keeps range limits visible before configuring step size', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Range Settings',
			slug: 'test-range-settings',
			code: '<p>Range</p>',
			controls: {
				control_range: {
					type: 'range',
					name: 'range',
					label: 'Range',
					placement: 'inspector',
					child_of: '',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		await page
			.getByRole('button', { name: 'Edit Range', exact: true })
			.click();
		const sidebar = page.locator('.lzb-block-builder-inspector');
		await expect(
			sidebar.getByLabel('Minimum value', { exact: true })
		).toBeVisible();
		await expect(
			sidebar.getByLabel('Maximum value', { exact: true })
		).toBeVisible();
		await expect(
			sidebar.getByLabel('Step size', { exact: true })
		).toHaveCount(0);
		await showOption(page, 'Step size');
		await expect(
			sidebar.getByLabel('Step size', { exact: true })
		).toBeVisible();
	});

	test('labels a checkbox control before its choices are configured', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const label = 'Terms &amp; conditions';
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Empty Checkbox Choices',
			slug: 'test-empty-checkbox-choices',
			code: '<p>Plans</p>',
			controls: {
				control_plans: {
					type: 'checkbox',
					name: 'plans',
					label,
					placement: 'both',
					child_of: '',
					multiple: 'true',
					choices: [],
				},
				control_backup_plan: {
					type: 'checkbox',
					name: 'backup-plan',
					label: '',
					placement: 'inspector',
					child_of: '',
					multiple: 'true',
					required: 'true',
					choices: [],
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });

		const inspector = page.locator('.lzb-block-builder-inspector');
		await expect(
			inspector.locator(
				'[data-control-name="backup-plan"] .lazyblocks-component-base-control__label'
			)
		).toHaveText(/backup-plan\s*\*/);
		const visibleLabel = inspector.getByText('Terms & conditions', {
			exact: true,
		});
		await expect(visibleLabel).toBeVisible();
		await inspector
			.getByRole('button', {
				name: 'Edit Terms & conditions',
				exact: true,
			})
			.click();
		await expect(page.locator('#lazyblocks-settings-row-label')).toHaveText(
			'Terms & conditions'
		);
		const labelInput = inspector.getByRole('textbox', {
			name: 'Label',
			exact: true,
		});
		await labelInput.fill('Terms & <conditions>');
		await expect(labelInput).toHaveText('Terms & <conditions>');
		await inspector
			.getByRole('button', { name: 'Inspector', exact: true })
			.click();
		await expect(
			inspector.getByText('Terms & <conditions>', { exact: true })
		).toBeVisible();
		await page
			.getByRole('tab', { name: 'Content controls', exact: true })
			.click();
		const savedLabel = (await getBlockData(page)).controls.control_plans
			.label;
		expect(savedLabel).toContain('&lt;conditions');
		const canvasLabel = editor.canvas.getByRole('button', {
			name: 'Terms & <conditions>',
			exact: true,
		});
		await canvasLabel.dblclick();
		const canvasInput = editor.canvas.getByRole('textbox', {
			name: 'Control label',
		});
		await expect(canvasInput).toHaveValue('Terms & <conditions>');
		await canvasInput.press('Enter');
		await expect(canvasLabel).toHaveText('Terms & <conditions>');
		expect((await getBlockData(page)).controls.control_plans.label).toBe(
			savedLabel
		);
	});

	test('adds native spacing controls and edits their registration options', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Supports Block',
			slug: 'test-supports-block',
			code: '<div useBlockProps>Supports</div>',
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const inspector = page.locator('.lzb-block-builder-inspector');
		const initialInspector = await inspector.elementHandle();
		await page.evaluate(() => {
			window.GHOSTKIT ??= {};
			const { blocks, blockEditor, data, element, hooks } = window.wp;
			data.dispatch('core/block-editor').updateSettings({
				canEditCSS: true,
			});
			hooks.addFilter(
				'editor.BlockEdit',
				'lzb-e2e/ghost-kit-attributes',
				(BlockEdit) => (props) =>
					element.createElement(
						element.Fragment,
						null,
						element.createElement(BlockEdit, props),
						props.isSelected &&
							blocks.hasBlockSupport(props.name, [
								'ghostkit',
								'attributes',
							])
							? element.createElement(
									blockEditor.InspectorControls,
									{ group: 'advanced' },
									element.createElement(
										'p',
										null,
										'Ghost Kit test attributes'
									)
								)
							: null
					)
			);
		});
		// The new filter rebuilds the block, which selects the first tab again.
		await initialInspector.waitForElementState('hidden');
		await inspector
			.getByRole('tab', { name: 'Styles', exact: true })
			.click();
		await inspector
			.getByRole('button', { name: 'Add Supports', exact: true })
			.click();
		const addSupport = page.getByRole('dialog', {
			name: 'Add Supports',
			exact: true,
		});
		const spacing = addSupport.getByRole('menuitemcheckbox', {
			name: 'Spacing',
			exact: true,
		});
		await spacing.click();
		await expect(spacing).toBeChecked();
		await page.keyboard.press('Escape');

		const dimensions = inspector.locator('.lzb-support-native-panel');
		await expect(
			dimensions.getByText('Padding', { exact: true })
		).toBeVisible();
		const panel = dimensions.getByRole('button', {
			name: 'Configure Dimensions',
			exact: true,
		});
		await panel.click();
		const options = page.getByRole('dialog', {
			name: 'Configure Dimensions',
			exact: true,
		});
		await options
			.getByRole('checkbox', { name: 'Block spacing', exact: true })
			.check();
		expect((await getBlockData(page)).supports_spacing).toEqual({
			padding: true,
			margin: true,
			blockGap: true,
		});
		const inspectorBox = await inspector.boundingBox();
		const optionsBox = await options.boundingBox();
		expect(optionsBox.x + optionsBox.width).toBeLessThan(inspectorBox.x);
		await page.keyboard.press('Escape');
		await expect(options).toHaveCount(0);
		await expect(panel).toBeFocused();
		await expect(panel).toHaveAttribute('aria-expanded', 'false');
		await panel.press('Enter');
		await expect(panel).toHaveAttribute('aria-expanded', 'true');
		await options
			.getByRole('checkbox', { name: 'Spacing', exact: true })
			.click();
		await expect(
			options.getByRole('checkbox', { name: 'Spacing', exact: true })
		).not.toBeChecked();
		await page.locator('.lzb-workspace-toolbar').click({
			position: { x: 4, y: 5 },
		});
		await expect(options).toHaveCount(0);
		await expect(panel).toHaveCount(0);
		await expect(
			inspector.getByRole('tab', { name: 'Styles', exact: true })
		).toHaveAttribute('aria-selected', 'true');
		expect((await getBlockData(page)).supports_spacing).toBe(false);

		const ghostPicker = inspector.getByRole('button', {
			name: 'Add Ghost Kit supports',
			exact: true,
		});
		const ghostOptions = page.getByRole('dialog', {
			name: 'Add Ghost Kit supports',
			exact: true,
		});
		await ghostPicker.click();
		await ghostOptions
			.getByRole('menuitemcheckbox', { name: 'Effects', exact: true })
			.click();
		await expect(
			ghostOptions.getByRole('menuitemcheckbox', {
				name: 'Effects',
				exact: true,
			})
		).toBeChecked();
		expect((await getBlockData(page)).supports_ghostkit_effects).toBe(true);
		await page.keyboard.press('Escape');
		await inspector
			.getByRole('tab', { name: 'Settings', exact: true })
			.click();
		await expect(ghostPicker).toHaveCount(0);
		await inspector
			.getByRole('button', { name: 'Add Advanced', exact: true })
			.click();
		const advanced = page.getByRole('dialog', {
			name: 'Add Advanced',
			exact: true,
		});
		await expect(
			advanced.getByText('Ghost Kit', { exact: true })
		).toBeVisible();
		const attributes = advanced.getByRole('menuitemcheckbox', {
			name: 'Attributes',
			exact: true,
		});
		await attributes.click();
		await expect(attributes).toBeChecked();
		expect((await getBlockData(page)).supports_ghostkit_attributes).toBe(
			true
		);
		const ghostFields = inspector.locator(
			'.lzb-block-builder-supports-ghost-kit .lzb-support-rendered'
		);
		await expect(
			ghostFields.getByText('Ghost Kit test attributes', { exact: true })
		).toBeVisible();
		await expect(ghostFields.getByText(/^Additional CSS/i)).toHaveCount(0);
		await advanced.getByRole('menuitem', { name: 'Reset all' }).click();
		expect((await getBlockData(page)).supports_ghostkit_attributes).toBe(
			false
		);
		expect((await getBlockData(page)).supports_ghostkit_effects).toBe(true);
	});

	test('shows editor permissions and code support in the Block tab and saves changes', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Block Support Settings',
			slug: 'test-block-support-settings',
			code: '<p>Supports</p>',
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const inspector = page.locator('.lzb-block-builder-inspector');
		const edit = inspector.getByRole('tab', {
			name: 'Block',
			exact: true,
		});
		const multiple = inspector.getByRole('checkbox', {
			name: 'Allow multiple instances',
			exact: true,
		});
		const locking = inspector.getByRole('checkbox', {
			name: 'Allow locking',
			exact: true,
		});
		const patterns = inspector.getByRole('checkbox', {
			name: 'Allow pattern creation',
			exact: true,
		});
		const behavior = inspector.locator('.components-panel__body').filter({
			has: page.getByRole('button', {
				name: 'Editor behavior',
				exact: true,
			}),
		});
		const inserter = behavior.getByRole('checkbox', {
			name: 'Show in inserter',
			exact: true,
		});
		const interactivity = inspector.getByRole('checkbox', {
			name: 'Interactivity API',
			exact: true,
		});

		await expect(
			inspector.getByRole('button', { name: 'Add Supports', exact: true })
		).toHaveCount(0);
		await expect(multiple).toHaveCount(0);
		await edit.click();
		await expect(multiple).toBeChecked();
		await expect(locking).toBeChecked();
		await expect(patterns).toBeChecked();
		await expect(inserter).toBeChecked();
		await expect(interactivity).not.toBeChecked();

		await multiple.uncheck();
		await locking.uncheck();
		await patterns.uncheck();
		await inserter.uncheck();
		await interactivity.check();
		await saveBlockBuilder({ page });

		await openBlockBuilder({ page, editor, admin, blockID });
		await edit.click();
		await expect(multiple).not.toBeChecked();
		await expect(locking).not.toBeChecked();
		await expect(patterns).not.toBeChecked();
		await expect(inserter).not.toBeChecked();
		await expect(interactivity).toBeChecked();
	});

	test('configures alignment in the preview toolbar and enables anchor in Advanced', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Block Tools',
			slug: 'test-block-tools',
			code: '<p>Block tools</p>',
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const toolbar = page.getByRole('toolbar', {
			name: 'Block preview toolbar',
		});
		await page.evaluate(() =>
			window.wp.data.dispatch('lazy-blocks/block-data').updateBlockData({
				icon: 'dashicons-megaphone',
			})
		);
		const icon = toolbar.getByRole('button', { name: 'Change icon' });
		const dashicon = icon.locator('.dashicons-megaphone');
		expect(
			await dashicon.evaluate(
				(element) => getComputedStyle(element, '::before').content
			)
		).toBe('""');
		await icon.click();
		const icons = page.getByRole('dialog', { name: 'Change icon' });
		await expect(
			icons.getByRole('searchbox', { name: 'Search Icon' })
		).toBeFocused();
		await page.keyboard.press('Escape');
		await expect(icons).toHaveCount(0);

		const alignmentButton = toolbar.getByRole('button', {
			name: 'Alignment',
			exact: true,
		});
		await alignmentButton.click();
		const alignment = page.getByRole('menuitemcheckbox', {
			name: 'Left',
			exact: true,
		});
		await expect(alignment.locator('svg')).toHaveCount(0);
		await alignment.click();
		await expect(alignment).toBeChecked();
		await expect(alignment.locator('svg')).toBeVisible();
		expect((await getBlockData(page)).supports_align).toContain('left');
		await page
			.getByRole('menuitemcheckbox', {
				name: 'Disable alignment',
				exact: true,
			})
			.click();
		await expect(alignment).not.toBeChecked();
		await expect(alignment.locator('svg')).toHaveCount(0);
		await expect(alignmentButton.locator('svg')).toHaveAttribute(
			'opacity',
			'0.45'
		);
		expect((await getBlockData(page)).supports_align).toEqual(['none']);
		const setLegacyAlignment = (supports_align) =>
			page.evaluate(
				(value) =>
					window.wp.data
						.dispatch('lazy-blocks/block-data')
						.updateBlockData({
							supports_align: value,
						}),
				supports_align
			);
		const wide = page.getByRole('menuitemcheckbox', {
			name: 'Wide',
			exact: true,
		});
		await setLegacyAlignment(false);
		await expect(wide).not.toBeChecked();
		await wide.click();
		await expect(alignmentButton.locator('svg')).toHaveAttribute(
			'opacity',
			'1'
		);
		expect((await getBlockData(page)).supports_align).toEqual(['wide']);
		await setLegacyAlignment(true);
		await expect(alignment).toBeChecked();
		await alignment.click();
		expect((await getBlockData(page)).supports_align).toEqual([
			'wide',
			'full',
			'center',
			'right',
		]);
		await page.keyboard.press('Escape');

		const inspector = page.locator('.lzb-block-builder-inspector');
		const advanced = inspector.locator(
			'.lzb-block-builder-supports--advanced'
		);
		await advanced
			.getByRole('button', { name: 'Add Advanced', exact: true })
			.click();
		const anchor = page.getByRole('menuitemcheckbox', {
			name: 'HTML anchor',
			exact: true,
		});
		await anchor.click();
		await expect(anchor).toBeChecked();
		expect((await getBlockData(page)).supports_anchor).toBe(true);
		await page.keyboard.press('Escape');
		await expect(
			advanced.locator('.lzb-support-rendered input')
		).toHaveCount(2);
		await expect(
			advanced.getByRole('button', { name: 'Configure HTML anchor' })
		).toHaveCount(0);
		await page.evaluate(() => {
			window.wp.hooks.addFilter(
				'lzb.constructor.general-settings.icon',
				'lzb-e2e/hide-icon-setting',
				() => null
			);
			window.wp.data.dispatch('lazy-blocks/block-data').updateBlockData({
				icon: 'dashicons-admin-home',
			});
		});
		await expect(icon).toHaveCount(0);
		await expect(
			inspector.getByRole('button', { name: 'Change icon' })
		).toHaveCount(0);
	});

	test('places inspector popovers on the canvas side in RTL', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'RTL Inspector',
			slug: 'test-rtl-inspector',
			code: '<p>RTL</p>',
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		await page.evaluate(() => {
			document.documentElement.dir = 'rtl';
			document.body.dir = 'rtl';
			window.wp.i18n.setLocaleData({
				'text direction\u0004ltr': ['rtl'],
			});
		});
		const sidebar = page.locator('.lzb-block-builder-inspector');
		await sidebar.getByRole('tab', { name: 'Styles', exact: true }).click();
		await sidebar
			.getByRole('button', {
				name: 'Style variation options',
				exact: true,
			})
			.click();
		const popover = page.getByRole('dialog', {
			name: 'Style variation options',
			exact: true,
		});
		await expect(popover).toBeVisible();
		const side = await sidebar.boundingBox();
		const bounds = await popover.boundingBox();
		expect(side.x + side.width).toBeLessThan(bounds.x);
	});

	test('edits the block card inline and the slug in the Block tab', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Card Block',
			slug: 'test-card-block',
			description: 'Card description',
			code: '<p>Card</p>',
			controls: {
				control_url: {
					type: 'url',
					name: 'url',
					label: 'MaximumNumberOfColumnsForWideScreens',
					placement: 'inspector',
					child_of: '',
				},
			},
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		const inspector = page.locator('.lzb-block-builder-inspector');
		await expect(
			inspector.locator('.lzb-block-builder-block-summary')
		).toContainText('Card description');
		const url = inspector.locator('.block-editor-link-control');
		await expect(url.locator('input')).toBeVisible();
		expect(
			await url.evaluate((field) => field.scrollWidth - field.clientWidth)
		).toBe(0);
		const row = inspector.locator('[data-control-type="url"]');
		await row.hover();
		await expect(row).toHaveCSS('box-shadow', 'none');
		const positions = await row.evaluate((element) => {
			const label = element.querySelector(
				'.lazyblocks-component-base-control__label'
			);
			const menu = element.querySelector(
				'.lzb-block-builder-controls-item-buttons svg'
			);
			const range = document.createRange();
			range.selectNodeContents(label);
			return {
				labelRight: Math.max(
					...Array.from(range.getClientRects(), (rect) => rect.right)
				),
				menuLeft: menu.getBoundingClientRect().left,
			};
		});
		expect(positions.labelRight).toBeLessThanOrEqual(positions.menuLeft);

		const addControl = inspector.getByRole('button', {
			name: 'Add control',
			exact: true,
		});
		await expect(addControl).toHaveCSS('border-top-style', 'dashed');
		await addControl.click();
		const picker = page.getByRole('dialog', {
			name: 'Add control',
			exact: true,
		});
		await expect(picker.getByRole('searchbox')).toBeVisible();
		const pickerBox = await picker.boundingBox();
		const inspectorBox = await inspector.boundingBox();
		expect(pickerBox.x + pickerBox.width).toBeLessThan(inspectorBox.x);
		await page.locator('.lzb-workspace-toolbar').click({
			position: { x: 4, y: 5 },
		});
		await expect(picker).toHaveCount(0);

		const divider = (selector) =>
			page
				.locator(selector)
				.evaluate((element) => element.getBoundingClientRect().bottom);
		const toolbarDivider = await divider('.lzb-workspace-toolbar');
		expect(await divider('.lzb-block-builder-inspector-header')).toBe(
			toolbarDivider
		);
		const title = inspector.getByRole('textbox', {
			name: 'Title',
			exact: true,
		});
		await title.fill('Renamed card');
		await inspector.getByRole('button', { name: 'Change icon' }).click();
		const icons = page.getByRole('dialog', { name: 'Change icon' });
		await expect(
			icons.getByRole('searchbox', { name: 'Search Icon' })
		).toBeVisible();
		await page.locator('.lzb-workspace-toolbar').click({
			position: { x: 4, y: 5 },
		});
		await expect(icons).toHaveCount(0);

		await inspector
			.getByRole('textbox', { name: 'Description', exact: true })
			.fill('Updated description');
		expect((await getBlockData(page)).description).toBe(
			'Updated description'
		);
		await inspector
			.getByRole('tab', { name: 'Block', exact: true })
			.click();
		expect(await divider('.lzb-block-builder-inspector-header')).toBe(
			toolbarDivider
		);

		const category = await openSetting(page, 'Category');
		await expect(
			category.getByText('Category', { exact: true })
		).toBeVisible();
		await expect(
			category.getByRole('textbox', { name: 'Slug' })
		).toHaveCount(0);
		await category.getByRole('combobox').click();
		await category
			.getByRole('option', { name: 'Widgets', exact: true })
			.click();
		expect((await getBlockData(page)).category).toBe('widgets');
		await page.keyboard.press('Escape');
		const keywords = await openSetting(page, 'Keywords');
		await expect(
			keywords.getByText('Keywords', { exact: true })
		).toBeVisible();
		await expect(
			keywords.getByRole('textbox', { name: 'Slug' })
		).toHaveCount(0);
		await keywords.getByRole('combobox').fill('sidebar');
		await keywords.getByRole('combobox').press('Enter');
		expect((await getBlockData(page)).keywords).toBe('sidebar');
		await page.keyboard.press('Escape');
		const slug = await openSetting(page, 'Slug');
		await expect(
			slug.getByText(
				'Changing the slug or namespace can make this block unavailable in content that already uses it.'
			)
		).toBeVisible();
		await slug.getByRole('textbox', { name: 'Slug' }).fill('renamed-card');
		await page.keyboard.press('Escape');
		await inspector
			.getByRole('tab', { name: 'Inspector', exact: true })
			.click();
		await expect(
			inspector.locator('.lzb-block-builder-block-summary')
		).toContainText('Renamed card');
		expect((await getBlockData(page)).slug).toBe('renamed-card');
	});

	test('types into style variations and removes them', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Style variations Block',
			slug: 'test-style-variations-block',
			code: '<p useBlockProps>Styles</p>',
			editorCode: '<p useBlockProps>Editor styles</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		const inspector = page.locator('.lzb-block-builder-inspector');
		await inspector
			.getByRole('tab', { name: 'Styles', exact: true })
			.click();
		await inspector
			.getByRole('button', { name: 'Style variation options' })
			.click();
		const stylesPopover = page.getByRole('dialog', {
			name: 'Style variation options',
		});
		const addButton = stylesPopover.getByRole('button', {
			name: 'Add style variation',
		});
		const rows = stylesPopover.locator(
			'.lzb-block-builder-controls-item-settings-choices-item'
		);
		await expect(addButton).toBeVisible();
		const panelY = await inspector
			.locator('.lzb-block-builder-variations')
			.evaluate((element) => element.getBoundingClientRect().top);
		const controlsY = await inspector
			.locator('.lzb-block-builder-controls-inspector')
			.evaluate((element) => element.getBoundingClientRect().top);
		expect(panelY).toBeLessThan(controlsY);

		// Type key by key: every keystroke must reach the input, not only the store.
		await addButton.click();
		const firstName = rows.nth(0).getByPlaceholder('Name');
		const firstLabel = rows.nth(0).getByPlaceholder('Label');
		await expect(firstName).toBeVisible();
		await expect(firstLabel).toBeVisible();
		const handle = rows.first().locator('.lzb-drag-handle');
		const handleBox = await handle.boundingBox();
		const labelBox = await firstLabel.boundingBox();
		const nameBox = await firstName.boundingBox();
		expect(labelBox.x).toBeGreaterThan(handleBox.x + handleBox.width);
		// Both fields share one border.
		expect(nameBox.x).toBe(labelBox.x + labelBox.width - 1);
		expect(nameBox.y).toBe(labelBox.y);
		await expect(firstName).toHaveCSS('border-top-width', '1px');
		await firstLabel.focus();
		await expect(firstLabel).toHaveCSS('outline-style', 'none');
		await page.emulateMedia({ forcedColors: 'active' });
		await expect(firstLabel).toHaveCSS('outline-width', '2px');
		await expect(firstLabel).toHaveCSS('outline-offset', '-2px');
		await page.emulateMedia({ forcedColors: 'none' });

		const previewBlock = inspector
			.locator('.lzb-style-native [data-block]')
			.first();
		const previewId = await previewBlock.getAttribute('data-block');
		await rows
			.nth(0)
			.getByPlaceholder('Label')
			.pressSequentially('Outline');
		await expect(
			stylesPopover.getByText('Enter a name to use this style variation.')
		).toBeVisible();
		await rows.nth(0).getByPlaceholder('Name').pressSequentially('outline');
		await expect(
			stylesPopover.getByText('Enter a name to use this style variation.')
		).toHaveCount(0);
		await expect(previewBlock).toHaveAttribute('data-block', previewId);

		await addButton.click();
		await rows.nth(1).getByPlaceholder('Name').pressSequentially('solid');

		await expect(rows.nth(0).getByPlaceholder('Name')).toHaveValue(
			'outline'
		);
		await expect(rows.nth(0).getByPlaceholder('Label')).toHaveValue(
			'Outline'
		);
		await expect(rows.nth(1).getByPlaceholder('Name')).toHaveValue('solid');
		expect((await getBlockData(page)).styles).toEqual([
			{ name: 'outline', label: 'Outline' },
			{ name: 'solid', label: '' },
		]);

		const moveFirstChoice = async () => {
			await handle.focus();
			const { y, height } = await handle.boundingBox();
			await page.keyboard.press('Space', { delay: 80 });
			await expect(handle).toHaveAttribute('aria-pressed', 'true');
			await page.keyboard.press('ArrowDown');
			await expect
				.poll(async () => (await handle.boundingBox()).y)
				.toBeGreaterThan(y + height / 2);
		};
		await moveFirstChoice();
		await page.keyboard.press('Escape');
		await expect(handle).not.toHaveAttribute('aria-pressed', 'true');
		await expect(stylesPopover).toBeVisible();
		await expect(rows.first().getByPlaceholder('Name')).toHaveValue(
			'outline'
		);

		await moveFirstChoice();
		await page.keyboard.press('Space');
		await expect(rows.first().getByPlaceholder('Name')).toHaveValue(
			'solid'
		);
		await expect(
			rows.last().getByRole('button', { name: 'Reorder choice' })
		).toBeFocused();
		await expect(rows.last().getByPlaceholder('Name')).toHaveValue(
			'outline'
		);

		await rows
			.last()
			.getByRole('button', { name: 'Remove choice' })
			.click();

		await expect(addButton).toBeFocused();
		await expect(rows).toHaveCount(1);
		await expect(rows.nth(0).getByPlaceholder('Name')).toHaveValue('solid');
		expect((await getBlockData(page)).styles).toEqual([
			{ name: 'solid', label: '' },
		]);
		await page.keyboard.press('Escape');
		await expect(stylesPopover).toHaveCount(0);
		const styledBlock = editor.canvas
			.frameLocator('iframe[title="Block preview"]')
			.getByText('Styles', { exact: true });
		const tiles = inspector.locator('.block-editor-block-styles__item');
		const solid = tiles.filter({ hasText: /^solid$/ });
		await solid.hover();
		const emptyPreview = inspector
			.locator('.lzb-style-native')
			.locator(
				'.block-editor-block-switcher__popover-preview, .block-editor-block-styles__preview-panel'
			);
		await expect(emptyPreview).toBeAttached();
		await expect(emptyPreview).not.toBeVisible();
		await solid.click();
		await expect(styledBlock).toHaveClass(/(?:^| )is-style-solid(?: |$)/);
		await inspector
			.getByRole('tab', { name: 'Settings', exact: true })
			.click();
		await inspector
			.getByRole('tab', { name: 'Styles', exact: true })
			.click();
		await expect(
			solid.and(
				inspector.locator(
					'[aria-checked="true"], [aria-current="true"]'
				)
			)
		).toHaveCount(1);
		const defaultTile = tiles.filter({ hasText: /^Default$/ });
		await defaultTile.click();
		const styleOptions = inspector.getByRole('button', {
			name: 'Style variation options',
		});
		await styleOptions.click();
		await addButton.click();
		await rows.nth(1).getByPlaceholder('Name').fill('default');
		await rows.nth(1).getByPlaceholder('Label').fill('Theme default');
		await page.keyboard.press('Escape');
		await expect(
			defaultTile.and(
				inspector.locator(
					'[aria-checked="true"], [aria-current="true"]'
				)
			)
		).toHaveCount(1);
		await expect(styledBlock).not.toHaveClass(
			/(?:^| )is-style-default(?: |$)/
		);
		await tiles.filter({ hasText: /^Theme default$/ }).click();
		await expect(styledBlock).toHaveClass(/(?:^| )is-style-default(?: |$)/);
		await tiles.filter({ hasText: /^Default$/ }).click();
		await expect(styledBlock).not.toHaveClass(
			/(?:^| )is-style-default(?: |$)/
		);
		await solid.click();
		await page
			.getByRole('tab', { name: 'editor.html', exact: true })
			.click();
		await page.getByRole('tab', { name: 'Preview', exact: true }).click();
		await expect(
			editor.canvas
				.frameLocator('iframe[title="Block preview"]')
				.getByText('Editor styles', { exact: true })
		).toHaveClass(/(?:^| )is-style-solid(?: |$)/);
	});

	test('keeps content control labels readable on a narrow screen without changing their saved widths', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const longLabel = 'ExtraordinarilyLongControlLabelWithoutSpaces';
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Narrow Content controls',
			slug: 'test-narrow-content-controls',
			code: '<p>Narrow controls</p>',
			controls: {
				control_label: {
					type: 'text',
					name: 'button-label',
					label: longLabel,
					placement: 'content',
					width: '50',
					child_of: '',
				},
				control_url: {
					type: 'url',
					name: 'button-url',
					label: 'Button URL',
					placement: 'content',
					width: '50',
					child_of: '',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		await page
			.locator('.lzb-block-builder-inspector')
			.getByRole('button', { name: 'Close settings', exact: true })
			.click();
		await page.setViewportSize({ width: 320, height: 900 });
		await page
			.getByRole('tab', { name: 'Content controls', exact: true })
			.click();

		const label = editor.canvas.getByRole('button', {
			name: longLabel,
			exact: true,
		});
		const url = editor.canvas.getByRole('button', {
			name: 'Button URL',
			exact: true,
		});
		for (const item of [label, url]) {
			await expect(item).toBeVisible();
			expect(await item.evaluate((element) => element.scrollWidth)).toBe(
				await item.evaluate((element) => element.clientWidth)
			);
		}
		const lines = await label.evaluate((element) => {
			const range = document.createRange();
			range.selectNodeContents(element);
			return new Set(
				[...range.getClientRects()].map(({ top }) => Math.round(top))
			).size;
		});
		expect(lines).toBeGreaterThan(1);
		expect((await url.boundingBox()).y).toBeGreaterThan(
			(await label.boundingBox()).y
		);
		expect((await getBlockData(page)).controls.control_url.width).toBe(
			'50'
		);
	});

	test('reopens settings for the same content control after closing the sidebar', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Reopen Inspector',
			slug: 'test-reopen-inspector',
			code: '<p>Settings preview</p>',
			codeSingleOutput: true,
			controls: {
				control_title: {
					type: 'text',
					name: 'title',
					label: 'Content title',
					placement: 'content',
					child_of: '',
				},
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		await page
			.getByRole('tab', { name: 'Content controls', exact: true })
			.click();
		const control = editor.canvas.getByRole('button', {
			name: 'Content title',
			exact: true,
		});
		const inspector = page.locator('.lzb-block-builder-inspector');
		const label = page.locator('#lazyblocks-settings-row-label');
		await control.click();
		await expect(label).toHaveText('Content title');
		await inspector
			.getByRole('button', { name: 'Close settings', exact: true })
			.click();
		await expect(inspector).toBeHidden();

		await control.click();
		await expect(label).toHaveText('Content title');
	});

	for (const [description, trailingContent] of [
		['with trailing content', '<p>Trailing text</p>'],
		['standalone', ''],
	]) {
		test(`keeps the preview viewport stable for a full-height block (${description})`, async ({
			page,
			editor,
			admin,
			requestUtils,
		}) => {
			const blockID = await createBlock({
				requestUtils,
				title: 'Test Full Height Preview',
				slug: 'test-full-height-preview',
				code: `<div style="height:100vh;display:flow-root"><h2>Full-height content</h2></div>${trailingContent}`,
				codeSingleOutput: true,
			});
			await openBlockBuilder({ page, editor, admin, blockID });
			const frame = editor.canvas.locator(
				'iframe[title="Block preview"]'
			);
			await expect(
				editor.canvas
					.frameLocator('iframe[title="Block preview"]')
					.getByRole('heading', { name: 'Full-height content' })
			).toBeVisible();
			const { heights, viewport } = await frame.evaluate(
				async (element) => {
					const view = element.ownerDocument.defaultView;
					const heights = [];
					for (let index = 0; index < 8; index++) {
						await new Promise((resolve) =>
							view.requestAnimationFrame(resolve)
						);
						heights.push(element.offsetHeight);
					}
					return { heights, viewport: view.innerHeight };
				}
			);
			expect([...new Set(heights)]).toEqual([viewport]);

			const size = page.viewportSize();
			await page.setViewportSize({ ...size, height: size.height + 150 });
			await expect
				.poll(() =>
					frame.evaluate((element, initialViewport) => {
						const height =
							element.ownerDocument.defaultView.innerHeight;
						return (
							height > initialViewport &&
							element.clientHeight === height
						);
					}, viewport)
				)
				.toBe(true);
		});
	}

	test('refits a fixed-height preview when the editor viewport resizes', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Preview Resize',
			slug: 'test-preview-resize',
			code: '<p>Initial preview</p>',
			codeSingleOutput: true,
		});
		await openBlockBuilder({ page, editor, admin, blockID });

		const frame = editor.canvas.locator('iframe[title="Block preview"]');
		const readViewport = () =>
			frame.evaluate(
				(element) => element.ownerDocument.defaultView.innerHeight
			);
		const viewport = await readViewport();
		await page.evaluate(
			(height) =>
				window.wp.data
					.dispatch('lazy-blocks/block-data')
					.updateBlockData({
						code_frontend_html: `<div style="height:${height}px;display:flow-root"><h2>Fixed preview</h2></div>`,
					}),
			viewport
		);
		await expect(
			editor.canvas
				.frameLocator('iframe[title="Block preview"]')
				.getByRole('heading', { name: 'Fixed preview' })
		).toBeVisible();
		await expect
			.poll(() => frame.evaluate((element) => element.clientHeight))
			.toBe(viewport);
		const size = page.viewportSize();
		await page.setViewportSize({ ...size, height: size.height + 150 });
		await expect.poll(readViewport).toBeGreaterThan(viewport);
		await expect
			.poll(() => frame.evaluate((element) => element.clientHeight))
			.toBe(viewport);
	});

	for (const [height, fittedHeight] of [
		['50vh', 1000],
		['round(down, 75vh, 1px)', 1997],
	]) {
		test(`continues auto-sizing when a viewport-height block converges (${height})`, async ({
			page,
			editor,
			admin,
			requestUtils,
		}) => {
			const blockID = await createBlock({
				requestUtils,
				title: 'Test Converging Preview',
				slug: 'test-converging-preview',
				code: `<div style="height:${height};display:flow-root"><h2>Viewport-height content</h2></div><div style="height:500px">Trailing content</div>`,
				codeSingleOutput: true,
			});
			await openBlockBuilder({ page, editor, admin, blockID });
			const frame = editor.canvas.locator(
				'iframe[title="Block preview"]'
			);
			await expect(
				editor.canvas
					.frameLocator('iframe[title="Block preview"]')
					.getByRole('heading', { name: 'Viewport-height content' })
			).toBeVisible();
			await expect
				.poll(() => frame.evaluate((element) => element.clientHeight))
				.toBe(fittedHeight);
		});
	}

	test('resumes fitting after a full-height preview switches to a smaller layout', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test Responsive Preview',
			slug: 'test-responsive-preview',
			code: '<p>Initial preview</p>',
			codeSingleOutput: true,
		});
		await openBlockBuilder({ page, editor, admin, blockID });

		const frame = editor.canvas.locator('iframe[title="Block preview"]');
		const currentWidth = await frame.evaluate(
			(element) => element.clientWidth
		);
		await page.evaluate(
			(breakpoint) =>
				window.wp.data
					.dispatch('lazy-blocks/block-data')
					.updateBlockData({
						code_frontend_html: `<style>@media (min-width:${breakpoint}px){.responsive{height:100vh}}@media (max-width:${breakpoint - 1}px){.responsive{height:50vh}}</style><div class="responsive" style="display:flow-root"><h2>Responsive preview</h2></div><div style="height:500px"></div>`,
					}),
			currentWidth - 100
		);
		await expect(
			editor.canvas
				.frameLocator('iframe[title="Block preview"]')
				.getByRole('heading', { name: 'Responsive preview' })
		).toBeVisible();
		await expect
			.poll(() => frame.evaluate((element) => element.style.height))
			.toBe('100vh');
		const size = page.viewportSize();
		await page.setViewportSize({ ...size, width: size.width - 260 });
		await expect
			.poll(() => frame.evaluate((element) => element.clientHeight))
			.toBe(1000);
	});

	test('renders the block in a frameless preview', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		await page.route(
			/\/wp-admin\/css\/common(?:\.min)?\.css(?:\?|$)/,
			async (route) => {
				const response = await route.fetch();
				await route.fulfill({
					response,
					body: `${await response.text()}\n.preview-styles-proof { letter-spacing: 2px; }`,
				});
			}
		);

		const blockID = await createBlock({
			requestUtils,
			title: 'Test Preview Styles Block',
			slug: 'test-preview-styles-block',
			code: '<p class="preview-styles-proof">Preview paragraph</p>',
		});

		await openBlockBuilder({ page, editor, admin, blockID });

		const paragraph = editor.canvas
			.frameLocator('iframe[title="Block preview"]')
			.getByText('Preview paragraph');
		await expect(paragraph).toBeVisible();
		await expect(paragraph).toHaveCSS('letter-spacing', '2px');

		const frame = editor.canvas.locator('iframe[title="Block preview"]');
		await expect(frame).toHaveCSS('border-top-width', '0px');
		await expect(frame.locator('..')).toHaveCSS('border-top-width', '0px');
		await expect(frame.locator('..')).toHaveCSS('padding-top', '0px');
	});
});
