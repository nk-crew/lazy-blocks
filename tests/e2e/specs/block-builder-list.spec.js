/**
 * WordPress dependencies
 */
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import {
	listRow,
	openBlockBuilder,
	openSetting,
	saveBlockBuilder,
	settingRow,
} from '../utils/block-builder';
import { createBlock } from '../utils/create-block';
import { removeAllBlocks } from '../utils/remove-all-blocks';

const control = (type, name, data) => ({
	type,
	name,
	label: name,
	placement: 'inspector',
	group: 'default',
	child_of: '',
	...data,
});

// Name, repeater, placement and group of every control, in the stored order.
function getPlaces(page) {
	return page.evaluate(() => {
		const { controls } = window.wp.data
			.select('lazy-blocks/block-data')
			.getBlockData();
		return Object.values(controls).map((item) =>
			[
				item.name,
				controls[item.child_of]?.name,
				item.placement,
				item.group,
			]
				.filter(Boolean)
				.join(' ')
		);
	});
}

async function dragRow(page, from, to) {
	await listRow(page, from).hover();
	const handle = await listRow(page, from)
		.getByRole('button', { name: `Reorder ${from}` })
		.boundingBox();
	const target = await to.boundingBox();
	const x = handle.x + handle.width / 2;
	await page.mouse.move(x, handle.y + handle.height / 2);
	await page.mouse.down();
	await page.mouse.move(x, target.y + target.height / 2 + 4, { steps: 12 });
	await page.mouse.up();
	// dnd-kit ignores a click right after a drag.
	await page.waitForTimeout(100);
}

test.describe('block builder list of controls', () => {
	test.use({ viewport: { width: 1440, height: 1100 } });

	test.beforeEach(async ({ requestUtils }) => {
		await requestUtils.resetPreferences();
	});

	test.afterEach(async ({ page, requestUtils }) => {
		await removeAllBlocks({ requestUtils });
		await page.close();
		await requestUtils.resetPreferences();
	});

	test('moves controls between the places and undoes it', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test List Drag',
			slug: 'test-list-drag',
			code: '<p>List</p>',
			controls: {
				control_a: control('text', 'first'),
				control_b: control('text', 'shared', { placement: 'both' }),
				control_c: control('text', 'second'),
				control_d: control('repeater', 'rows'),
				control_e: control('text', 'inner', { child_of: 'control_d' }),
				control_f: control('color', 'accent', { group: 'styles' }),
				control_g: control('inner_blocks', 'blocks', {
					placement: 'content',
				}),
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const start = [
			'first inspector default',
			'shared both default',
			'second inspector default',
			'rows inspector default',
			'inner rows inspector default',
			'accent inspector styles',
			'blocks content default',
		];
		const list = page.locator('.lzb-controls-list');
		const undo = page.getByRole('button', { name: 'Undo', exact: true });
		expect(await getPlaces(page)).toEqual(start);
		await expect(list.getByRole('heading', { level: 3 })).toHaveText([
			'Content controls',
			'Settings',
			'Styles',
			'Advanced',
		]);

		// A control that shows in both places keeps its position in the inspector.
		await dragRow(page, 'first', listRow(page, 'second'));
		await expect
			.poll(() => getPlaces(page))
			.toEqual([
				'shared both default',
				'second inspector default',
				'first inspector default',
				...start.slice(3),
			]);
		await undo.click();
		expect(await getPlaces(page)).toEqual(start);

		await dragRow(page, 'second', listRow(page, 'accent'));
		await expect
			.poll(() => getPlaces(page))
			.toContain('second inspector styles');
		await undo.click();

		await dragRow(page, 'inner', listRow(page, 'first'));
		await expect
			.poll(async () => (await getPlaces(page)).slice(0, 2))
			.toEqual(['inner inspector default', 'first inspector default']);
		await undo.click();

		// Inner blocks have no place in the inspector.
		await dragRow(page, 'blocks', listRow(page, 'second'));
		expect(await getPlaces(page)).toEqual(start);

		// A control released outside the list stays where it was.
		await listRow(page, 'first').hover();
		const grip = await listRow(page, 'first')
			.getByRole('button', { name: 'Reorder first' })
			.boundingBox();
		const accent = await listRow(page, 'accent').boundingBox();
		await page.mouse.move(grip.x + 5, grip.y + 5);
		await page.mouse.down();
		await page.mouse.move(700, accent.y, { steps: 12 });
		await page.mouse.up();
		await expect(page.locator('.lzb-controls-list-dragged')).toHaveCount(0);
		expect(await getPlaces(page)).toEqual(start);

		// The keys move a control into a repeater, and the focus stays on it.
		const handle = listRow(page, 'second').getByRole('button', {
			name: 'Reorder second',
		});
		await handle.focus();
		await page.keyboard.press('Space');
		await expect(handle).toHaveAttribute('aria-pressed', 'true');
		// dnd-kit listens to the arrows a moment after it picks up the row.
		await page.waitForTimeout(100);
		await page.keyboard.press('ArrowDown');
		await page.keyboard.press('ArrowDown');
		await expect(list.locator('.is-drop-child')).toHaveCount(1);
		await page.keyboard.press('Space');
		await expect
			.poll(() => getPlaces(page))
			.toContain('second rows inspector default');
		await expect(handle).toBeFocused();
		await undo.click();
		expect(await getPlaces(page)).toEqual(start);
	});

	test('moves a control into an empty repeater with the keyboard', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test List Empty Repeater',
			slug: 'test-list-empty-repeater',
			code: '<p>List</p>',
			controls: {
				control_a: control('text', 'first'),
				control_b: control('repeater', 'rows'),
				control_c: control('text', 'last'),
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const handle = listRow(page, 'first').getByRole('button', {
			name: 'Reorder first',
		});
		await handle.focus();
		await page.keyboard.press('Space');
		await expect(handle).toHaveAttribute('aria-pressed', 'true');
		// dnd-kit listens to the arrows a moment after it picks up the row.
		await page.waitForTimeout(100);
		await page.keyboard.press('ArrowDown');
		await expect(page.locator('.is-drop-child')).toHaveCount(1);
		await page.keyboard.press('Space');
		await expect
			.poll(() => getPlaces(page))
			.toContain('first rows inspector default');
	});

	test('adds, removes and restores a control with the title and the settings', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test List Undo',
			slug: 'test-list-undo',
			code: '<p>List</p>',
			controls: {
				control_a: control('repeater', 'rows'),
				control_b: control('text', 'inner', { child_of: 'control_a' }),
			},
		});
		await openBlockBuilder({ page, editor, admin, blockID, tab: 'Block' });
		const inspector = page.locator('.lzb-block-builder-inspector');
		const undo = page.getByRole('button', { name: 'Undo', exact: true });
		const redo = page.getByRole('button', { name: 'Redo', exact: true });
		await expect(undo).toBeDisabled();

		// The settings of the new control take the place of the test values.
		await editor.canvas
			.getByRole('button', { name: 'Test values', exact: true })
			.click();
		await page
			.getByRole('button', { name: 'Add control to Styles' })
			.click();
		await page
			.getByRole('searchbox', { name: 'Search control types' })
			.fill('Text');
		await expect(
			page.getByRole('button', { name: 'Text', exact: true })
		).toBeVisible();
		await page.keyboard.press('Enter');
		await expect(
			page.locator('#lazyblocks-settings-row-label')
		).toBeFocused();
		// Changes made at once are one step.
		await page.waitForTimeout(100);
		await page.keyboard.type('Note');
		await expect
			.poll(() => getPlaces(page))
			.toContain('note inspector styles');
		await undo.click();
		await expect
			.poll(() => getPlaces(page))
			.toContain('text inspector styles');
		await undo.click();
		expect(await getPlaces(page)).toHaveLength(2);
		await redo.click();
		await redo.click();
		expect(await getPlaces(page)).toContain('note inspector styles');

		// Typing that is not in the block yet has the undo of the browser.
		await listRow(page, 'inner').getByText('inner').first().dblclick();
		await page.keyboard.type('Renamed');
		await page.keyboard.press('ControlOrMeta+z');
		await expect(
			page.getByRole('textbox', { name: 'Control label' })
		).not.toHaveValue('Renamed');
		expect(await getPlaces(page)).toHaveLength(3);
		expect(await getPlaces(page)).toContain('note inspector styles');
		await page.keyboard.press('Escape');
		const inner = listRow(page, 'inner').getByRole('button', {
			name: 'inner',
			exact: true,
		});
		await expect(inner).toBeFocused();
		// The next Escape closes the settings and leaves the focus in the list.
		await page.keyboard.press('Escape');
		await expect(
			inspector.getByRole('tab', { name: 'Block', exact: true })
		).toBeVisible();
		await expect(inner).toBeFocused();

		await page
			.locator('.lzb-controls-list')
			.getByRole('button', { name: 'Test List Undo', exact: true })
			.click();
		const keywords = await openSetting(page, 'Keywords');
		await keywords.getByRole('combobox').fill('photo');
		await page.keyboard.press('ControlOrMeta+z');
		expect(await getPlaces(page)).toContain('note inspector styles');
		await page.keyboard.press('Escape');
		await page.keyboard.press('Escape');

		// A repeater goes and comes back with its controls, without a question.
		await listRow(page, 'rows').hover();
		await listRow(page, 'rows')
			.getByRole('button', { name: 'Control actions' })
			.click();
		await page.getByRole('menuitem', { name: 'Remove' }).click();
		expect(await getPlaces(page)).toEqual(['note inspector styles']);
		await undo.click();
		expect(await getPlaces(page)).toHaveLength(3);

		await page
			.locator('.lzb-controls-list')
			.getByRole('button', { name: 'Test List Undo', exact: true })
			.click();
		const title = inspector.getByRole('textbox', {
			name: 'Title',
			exact: true,
		});
		await title.fill('Renamed');
		// Changes made at once are one step.
		await page.waitForTimeout(100);
		await inspector
			.getByRole('checkbox', { name: 'Allow locking' })
			.uncheck();
		await page.keyboard.press('ControlOrMeta+z');
		await expect(
			inspector.getByRole('checkbox', { name: 'Allow locking' })
		).toBeChecked();
		await expect(title).toHaveText('Renamed');
		await page.keyboard.press('ControlOrMeta+z');
		await expect(title).toHaveText('Test List Undo');
	});

	test('names the place of a control as the list does', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test List Placement',
			slug: 'test-list-placement',
			code: '<p>List</p>',
			controls: { control_a: control('text', 'note') },
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const list = page.locator('.lzb-controls-list');
		await listRow(page, 'note')
			.getByRole('button', { name: 'note', exact: true })
			.click();
		const placement = await openSetting(page, 'Placement');
		const both = placement.getByRole('checkbox', {
			name: 'Also show in the inspector',
		});
		await expect(both).toHaveCount(0);

		await placement.getByRole('radio', { name: 'Styles' }).check();
		expect(await getPlaces(page)).toEqual(['note inspector styles']);
		await expect(both).toHaveCount(0);

		await placement
			.getByRole('radio', { name: 'Content controls' })
			.check();
		expect(await getPlaces(page)).toEqual(['note content default']);
		await expect(
			page.getByRole('tab', { name: 'Content controls' })
		).toBeVisible();
		await both.check();
		expect(await getPlaces(page)).toEqual(['note both default']);
		await expect(
			list.getByRole('region', { name: 'Content controls' })
		).toContainText('note');

		await placement.getByRole('radio', { name: 'Hidden' }).check();
		expect(await getPlaces(page)).toEqual(['note nowhere default']);
		await expect(
			list.getByRole('region', { name: 'Hidden' })
		).toContainText('note');
		await expect(
			page.getByRole('tab', { name: 'Content controls' })
		).toHaveCount(0);

		await placement.getByRole('radio', { name: 'Advanced' }).check();
		await page.keyboard.press('Escape');
		await expect(settingRow(page, 'Placement')).toHaveAccessibleName(
			'Change Placement: Advanced'
		);
		await saveBlockBuilder({ page });
		await openBlockBuilder({ page, editor, admin, blockID });
		expect(await getPlaces(page)).toEqual(['note inspector advanced']);
	});

	test('returns to the tab the control was opened from and remembers the panels', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		const blockID = await createBlock({
			requestUtils,
			title: 'Test List Tabs',
			slug: 'test-list-tabs',
			code: '<p>List</p>',
			controls: { control_a: control('text', 'note') },
		});
		await openBlockBuilder({ page, editor, admin, blockID, tab: 'Block' });
		const inspector = page.locator('.lzb-block-builder-inspector');
		const list = page.locator('.lzb-controls-list');
		const note = listRow(page, 'note').getByRole('button', {
			name: 'note',
			exact: true,
		});

		await note.focus();
		await page.keyboard.press('Enter');
		const back = inspector.getByRole('button', {
			name: 'Block',
			exact: true,
		});
		await expect(back).toBeFocused();
		await page.keyboard.press('Escape');
		await expect(note).toBeFocused();
		await expect(
			inspector.getByRole('tab', { name: 'Block', exact: true })
		).toHaveAttribute('aria-selected', 'true');

		// Required is always there, the menu turns a rare switch on.
		await inspector
			.getByRole('tab', { name: 'Inspector', exact: true })
			.click();
		await note.click();
		await expect(
			inspector.getByRole('checkbox', { name: 'Required' })
		).not.toBeChecked();
		await inspector
			.getByRole('button', { name: 'Behavior options' })
			.click();
		await page
			.getByRole('menuitemcheckbox', { name: 'Save in post meta' })
			.click();
		await page.keyboard.press('Escape');
		await expect(
			inspector.getByRole('checkbox', { name: 'Save in post meta' })
		).toBeChecked();
		await inspector
			.getByRole('button', { name: 'Inspector', exact: true })
			.click();

		await page.getByRole('button', { name: 'List of controls' }).click();
		await expect(list).toHaveCount(0);
		await page.waitForResponse(
			(response) =>
				response.url().includes('users%2Fme') ||
				response.url().includes('users/me')
		);
		await admin.visitAdminPage('post.php', `post=${blockID}&action=edit`);
		await expect(
			inspector.getByRole('tab', { name: 'Inspector', exact: true })
		).toHaveAttribute('aria-selected', 'true');
		await expect(list).toHaveCount(0);
	});

	test('shows the list or the settings on a narrow screen', async ({
		page,
		editor,
		admin,
		requestUtils,
	}) => {
		await page.setViewportSize({ width: 820, height: 1000 });
		const blockID = await createBlock({
			requestUtils,
			title: 'Test List Narrow',
			slug: 'test-list-narrow',
			code: '<p>List</p>',
			controls: { control_a: control('text', 'note') },
		});
		await openBlockBuilder({ page, editor, admin, blockID });
		const inspector = page.locator('.lzb-block-builder-inspector');
		const list = page.locator('.lzb-controls-list');
		await expect(list).toHaveCount(0);

		await page.getByRole('button', { name: 'List of controls' }).click();
		await expect(list).toBeVisible();
		await expect(inspector).toHaveCount(0);
		await listRow(page, 'note')
			.getByRole('button', { name: 'note', exact: true })
			.click();
		await expect(inspector).toBeVisible();
		await expect(list).toHaveCount(0);
		await inspector
			.getByRole('button', { name: 'Inspector', exact: true })
			.click();
		await expect(list).toBeVisible();
		await expect(inspector).toHaveCount(0);

		// The keyboard keeps its place on the way there and back.
		const note = listRow(page, 'note').getByRole('button', {
			name: 'note',
			exact: true,
		});
		await expect(note).toBeFocused();
		await page.keyboard.press('Enter');
		await expect(
			inspector.getByRole('button', { name: 'Inspector', exact: true })
		).toBeFocused();
		await page.keyboard.press('Escape');
		await expect(note).toBeFocused();

		await page
			.getByRole('region', { name: 'Editor top bar' })
			.getByRole('button', { name: 'Settings', exact: true })
			.click();
		await expect(inspector).toBeVisible();
		await expect(list).toHaveCount(0);
	});
});
