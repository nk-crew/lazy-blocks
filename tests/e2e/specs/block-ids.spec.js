import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { createBlock } from '../utils/create-block';
import { createNewPost } from '../utils/create-new-post';
import { removeAllBlocks } from '../utils/remove-all-blocks';
import { removeReusableBlocks } from '../utils/remove-reusable-blocks';

const BLOCK = '[data-type="lazyblock/test"]';
const FIRST =
	'<!-- wp:lazyblock/test {"blockId":"first1","blockUniqueClass":"lazyblock-test-first1"} /-->';
const SECOND =
	'<!-- wp:lazyblock/test {"blockId":"second2","blockUniqueClass":"lazyblock-test-second2"} /-->';

/**
 * IDs of the test blocks, those inside patterns and template parts included,
 * once they stopped changing.
 *
 * @param {Object} page Playwright page.
 *
 * @return {string[]} IDs in document order.
 */
async function getSettledIds(page) {
	const read = () =>
		page.evaluate(() => {
			const { getClientIdsWithDescendants, getBlock } =
				window.wp.data.select('core/block-editor');

			return getClientIdsWithDescendants()
				.map(getBlock)
				.filter(({ name }) => name === 'lazyblock/test')
				.map(({ attributes }) => attributes.blockId);
		});

	let previous;

	await expect(async () => {
		const ids = await read();
		const settled = JSON.stringify(ids) === JSON.stringify(previous);

		previous = ids;
		expect(settled).toBe(true);
	}).toPass({ intervals: [500], timeout: 15000 });

	return previous;
}

/**
 * Duplicate test blocks at once, as the item of the block menu does.
 *
 * @param {Object} page    Playwright page.
 * @param {number[]} places Places of the blocks among the test blocks.
 */
function duplicate(page, places) {
	return page.evaluate((indexes) => {
		const { getClientIdsWithDescendants, getBlockName } =
			window.wp.data.select('core/block-editor');
		const ids = getClientIdsWithDescendants().filter(
			(clientId) => getBlockName(clientId) === 'lazyblock/test'
		);

		return window.wp.data
			.dispatch('core/block-editor')
			.duplicateBlocks(indexes.map((index) => ids[index]));
	}, places);
}

test.describe('block ids', () => {
	test.beforeEach(async ({ admin, page, requestUtils }) => {
		await createBlock({
			requestUtils,
			title: 'Simple Block',
			slug: 'test',
			code: '<p>Hello: there.</p>',
			codeSingleOutput: true,
		});
		await createNewPost({ admin, page });
	});

	test.afterEach(async ({ requestUtils }) => {
		await removeReusableBlocks({ requestUtils });
		await requestUtils.deleteAllTemplates('wp_template_part');
		await removeAllBlocks({ requestUtils });
	});

	test('two blocks duplicated at once take ids of their own', async ({
		editor,
		page,
	}) => {
		await editor.setContent(FIRST + SECOND);
		await duplicate(page, [0, 1]);
		await expect(editor.canvas.locator(BLOCK)).toHaveCount(4);

		const ids = await getSettledIds(page);

		expect(ids.slice(0, 2)).toEqual(['first1', 'second2']);
		expect(new Set(ids).size).toBe(4);
	});

	test('a block duplicated in a template part takes a new id in every copy of the part', async ({
		editor,
		page,
		requestUtils,
	}) => {
		const { slug, theme } = await requestUtils.rest({
			path: '/wp/v2/template-parts',
			method: 'POST',
			data: { slug: 'ids-part', title: 'IDs', content: FIRST },
		});
		const part = `<!-- wp:template-part {"slug":"${slug}","theme":"${theme}"} /-->`;

		// The theme is optional, both name the same part.
		await editor.setContent(
			`${part}<!-- wp:template-part {"slug":"${slug}"} /-->`
		);
		await expect(editor.canvas.locator(BLOCK)).toHaveCount(2);
		expect(await getSettledIds(page)).toEqual(['first1', 'first1']);

		// The editor opens a template part for its text only, until it is told
		// to edit the whole of it.
		await page.evaluate(() =>
			window.wp.data
				.dispatch('core/block-editor')
				.updateSettings({ disableContentOnlyForTemplateParts: true })
		);
		await duplicate(page, [1]);
		await expect(editor.canvas.locator(BLOCK)).toHaveCount(4);

		const ids = await getSettledIds(page);

		expect(ids[0]).toBe('first1');
		expect(ids[1]).not.toBe('first1');
		expect(ids.slice(2)).toEqual(ids.slice(0, 2));
	});

	test('copies of a synced pattern share ids until one is detached', async ({
		editor,
		page,
		requestUtils,
	}) => {
		const { id } = await requestUtils.rest({
			path: '/wp/v2/blocks',
			method: 'POST',
			data: { title: 'IDs', content: FIRST, status: 'publish' },
		});

		await editor.setContent(
			`<!-- wp:block {"ref":${id}} /--><!-- wp:block {"ref":${id}} /-->`
		);
		await expect(editor.canvas.locator(BLOCK)).toHaveCount(2);
		expect(await getSettledIds(page)).toEqual(['first1', 'first1']);

		// What Detach does: the copy turns into blocks of the page.
		await page.evaluate(() => {
			const { getBlockOrder, getBlocks } =
				window.wp.data.select('core/block-editor');
			const copy = getBlockOrder()[1];

			return window.wp.data.dispatch('core/block-editor').replaceBlocks(
				copy,
				getBlocks(copy).map((block) =>
					window.wp.blocks.cloneBlock(block)
				)
			);
		});

		const [synced, detached] = await getSettledIds(page);

		expect(synced).toBe('first1');
		expect(detached).not.toBe('first1');
	});
});
