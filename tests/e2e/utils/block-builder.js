/**
 * WordPress dependencies
 */
import { expect } from '@wordpress/e2e-test-utils-playwright';

/**
 * Opens an existing block in the block builder UI, ready to be edited.
 *
 * Navigating to an existing post is not the same as `admin.createNewPost()`:
 * that helper turns the welcome guide off for us, a plain navigation does not.
 * The guide renders a modal whose overlay covers the whole editor and swallows
 * every click on the canvas, so the builder must be opened through here.
 *
 * @param {Object} options         Options.
 * @param {Object} options.page    Playwright page.
 * @param {Object} options.editor  Block editor utils.
 * @param {Object} options.admin   Admin utils.
 * @param {number} options.blockID ID of the block post to open.
 * @param {string} options.tab     Sidebar tab to open.
 */
export async function openBlockBuilder({
	page,
	editor,
	admin,
	blockID,
	tab = 'Inspector',
}) {
	// Straight to the editor. This used to load the block list and click the row
	// title, which cost a full list-table render -- plus the `page.content()`
	// serialisation `visitAdminPage` runs to scan for PHP errors -- just to
	// reach a URL that `blockID` already determines. It also raced the list
	// render, so the click could fire before the row was there.
	//
	// That the block appears in the list and its title links here is still
	// asserted directly by editor-block-base-controls, editor-block-repeater-
	// control and block-builder-create-block.
	await admin.visitAdminPage('post.php', `post=${blockID}&action=edit`);

	await page.waitForFunction(() =>
		window.wp?.data?.select('core/editor')?.getCurrentPostId()
	);
	await editor.setPreferences('core', { welcomeGuide: false });
	await editor.setPreferences('core/edit-post', {
		welcomeGuide: false,
		fullscreenMode: false,
	});
	await expect(page.locator('.components-modal__screen-overlay')).toHaveCount(
		0
	);
	await expect(editor.canvas.locator('.lzb-block-builder')).toBeVisible();
	await selectSidebarTab(page, tab);
}

export async function selectSidebarTab(page, name) {
	await page
		.locator('.lzb-block-builder-inspector')
		.getByRole('tab', { name, exact: true })
		.click();
}

/**
 * Row of a control in the list on the left.
 *
 * @param {Object} page Playwright page.
 * @param {string} name Name of the control.
 */
export function listRow(page, name) {
	return page.locator(`.lzb-controls-list [data-control-name="${name}"]`);
}

/**
 * Saves the block currently open in the block builder, and waits for its data
 * to actually reach the database.
 *
 * The builder does not store controls with the post. It listens for the post
 * save to finish and only then POSTs the block data to
 * `/lazy-blocks/v1/update-block-data/` (see
 * `assets/block-builder/plugin/index.js`). Nothing in the editor UI reflects
 * that second request: the Save button is already disabled while it is still in
 * flight. Navigating away on the button alone aborts the write, and the next
 * page then registers the block without its controls — no frame, no inspector
 * controls, no rendered output.
 *
 * @param {Object} options      Options.
 * @param {Object} options.page Playwright page.
 */
export async function saveBlockBuilder({ page }) {
	await waitForBlockDataSave(page, async () => {
		await page.locator('role=button[name="Save"i]').click();
	});
}

/**
 * Publishes a new block from the block builder, and waits for its data to
 * reach the database, for the same reason as `saveBlockBuilder()`.
 *
 * @param {Object} options      Options.
 * @param {Object} options.page Playwright page.
 */
export async function publishBlockBuilder({ page }) {
	await waitForBlockDataSave(page, async () => {
		await page.locator('role=button[name="Publish"i]').click();
		await page
			.locator('role=region[name="Editor publish"]')
			.locator('role=button[name="Publish"i]')
			.click();
	});
}

async function waitForBlockDataSave(page, save) {
	// Subscribe before saving, so a fast response cannot be missed.
	const blockDataSaved = page.waitForResponse(
		(response) =>
			response.url().includes('update-block-data') &&
			response.request().method() === 'POST'
	);

	await save();

	await expect(page.locator('role=button[name="Save"i]')).toBeDisabled();

	const response = await blockDataSaved;

	expect(response.ok()).toBe(true);
}

/**
 * Inserts a block registered by Lazy Blocks into the current post.
 *
 * `editor.insertBlock()` only waits for `wp.blocks` to exist, which happens
 * before the Lazy Blocks bundle has run its `registerBlockType()` calls. Insert
 * too early and the block is created as an unregistered one, which renders
 * nothing and fails later on an unrelated-looking assertion.
 *
 * @param {Object} options        Options.
 * @param {Object} options.page   Playwright page.
 * @param {Object} options.editor Block editor utils.
 * @param {string} options.name   Block name, e.g. `lazyblock/test`.
 */
export async function insertLazyBlock({ page, editor, name }) {
	await expect
		.poll(
			() =>
				page.evaluate(
					(blockName) => !!window.wp?.blocks?.getBlockType(blockName),
					name
				),
			{
				message: `Block type "${name}" was never registered in the editor.`,
			}
		)
		.toBe(true);

	await editor.insertBlock({ name });
}

export function settingRow(page, label) {
	return page.locator('.lzb-block-builder-inspector').getByRole('button', {
		name: new RegExp(`^Change ${label}:`),
	});
}

export async function openSetting(page, label) {
	await settingRow(page, label).click();
	return page.getByRole('dialog', { name: label, exact: true });
}

export async function showOption(page, label) {
	await page
		.getByRole('button', { name: 'Options & values options', exact: true })
		.click();
	await page.getByRole('menu').getByText(label, { exact: true }).click();
	await page.keyboard.press('Escape');
}
