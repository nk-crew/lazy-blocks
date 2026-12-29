import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { createBlock } from '../utils/create-block';
import { createNewPost } from '../utils/create-new-post';
import { removeAllBlocks } from '../utils/remove-all-blocks';

const picture = (name) => ({
	name,
	mimeType: 'image/png',
	buffer: Buffer.from(
		'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
		'base64'
	),
});

const readAttribute = (page, name) =>
	page.evaluate((key) => {
		const value = window.wp.data.select('core/block-editor').getBlocks()[0]
			.attributes[key];
		return value ? JSON.parse(decodeURI(value)) : value;
	}, name);

test.afterEach(async ({ requestUtils }) => {
	await removeAllBlocks({ requestUtils });
	await requestUtils.deleteAllMedia();
});

async function insertFields({ admin, editor, page, requestUtils }, controls) {
	await createBlock({
		requestUtils,
		title: 'Media fields',
		slug: 'media-fields',
		code: '<p>Media fields</p>',
		controls,
	});
	await createNewPost({ admin, page });
	await editor.insertBlock({ name: 'lazyblock/media-fields' });
	await editor.openDocumentSettingsSidebar();
	return page.locator('.lzb-inspector-controls');
}

async function upload(page, openPicker, files) {
	const [chooser] = await Promise.all([
		page.waitForEvent('filechooser'),
		openPicker(),
	]);
	await chooser.setFiles(files);
}

test('a gallery keeps every uploaded image and edits them from one menu', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	const fields = await insertFields(
		{ admin, editor, page, requestUtils },
		{
			photos: {
				type: 'gallery',
				name: 'photos',
				label: 'Photos',
				placement: 'inspector',
			},
		}
	);
	const count = async () => (await readAttribute(page, 'photos'))?.length;
	const menuItem = (name) =>
		page.getByRole('menuitem', { name, exact: true });

	await fields.getByRole('button', { name: 'Add images' }).click();
	await upload(page, () => menuItem('Upload').click(), [
		picture('one.png'),
		picture('two.png'),
	]);
	await expect.poll(count).toBe(2);
	expect(await readAttribute(page, 'photos')).toMatchObject([
		{ title: 'one', description: '' },
		{ title: 'two', description: '' },
	]);

	await fields
		.getByRole('button', { name: '2 images, change' })
		.press('Enter');
	await expect(
		page.locator('.components-popover').getByRole('menuitem')
	).toHaveText(['Edit gallery', 'Upload more images', 'Remove']);
	await upload(page, () => menuItem('Upload more images').click(), [
		picture('three.png'),
	]);
	await expect.poll(count).toBe(3);

	await fields.getByRole('button', { name: '3 images, change' }).click();
	await menuItem('Remove').click();
	await expect(
		fields.getByRole('button', { name: 'Add images' })
	).toBeFocused();
	await page.getByRole('button', { name: 'Undo', exact: true }).click();
	await expect.poll(count).toBe(3);
});

test('a file of a wrong type leaves the value and says why', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	const fields = await insertFields(
		{ admin, editor, page, requestUtils },
		{
			cover: {
				type: 'image',
				name: 'cover',
				label: 'Cover',
				placement: 'inspector',
			},
		}
	);
	const menuItem = (name) =>
		page.getByRole('menuitem', { name, exact: true });

	await fields.getByRole('button', { name: 'Add image' }).click();
	await upload(
		page,
		() => menuItem('Upload').click(),
		picture('harbour.png')
	);
	const value = fields.getByRole('button', { name: 'harbour.png, change' });
	await expect(value).toBeVisible();

	await value.click();
	await upload(page, () => menuItem('Upload').click(), {
		name: 'notes.txt',
		mimeType: 'text/plain',
		buffer: Buffer.from('notes'),
	});
	await expect(fields.getByText(/^notes\.txt: Sorry/)).toBeVisible();
	await expect(value).toBeVisible();
});

test('an image asks for its own record only', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	const { id, source_url: url } = await requestUtils.rest({
		method: 'POST',
		path: '/wp/v2/media',
		headers: { 'content-disposition': 'attachment; filename="four.png"' },
		data: picture('four.png').buffer,
	});
	const fields = await insertFields(
		{ admin, editor, page, requestUtils },
		{
			photo: {
				type: 'image',
				name: 'photo',
				label: 'Photo',
				placement: 'inspector',
			},
		}
	);
	const requests = [];
	page.on('request', (request) => requests.push(request.url()));
	const setImage = (value) =>
		page.evaluate((image) => {
			const { select, dispatch } = window.wp.data;
			const [block] = select('core/block-editor').getBlocks();
			dispatch('core/block-editor').updateBlockAttributes(
				block.clientId,
				{ photo: encodeURI(JSON.stringify(image)) }
			);
		}, value);
	const shown = fields.locator('img');

	await setImage({ id: `${id}/../../types/page`, url: `${url}?changed` });
	await expect(shown).toBeVisible();
	// Imported content can hold the ID as a string.
	await setImage({ id: String(id), url });
	await expect(shown).toHaveAttribute('src', url);

	expect(requests.filter((item) => item.includes('types/page'))).toEqual([]);
});

test('several picked choices are saved in the order of the choices', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	const fields = await insertFields(
		{ admin, editor, page, requestUtils },
		{
			size: {
				type: 'select',
				name: 'size',
				label: 'Size',
				placement: 'inspector',
				multiple: 'true',
				choices: [
					{ label: 'Small', value: 'small' },
					{ label: 'Medium', value: 'medium' },
					{ label: 'Large', value: 'large' },
				],
			},
		}
	);
	const field = fields.getByRole('combobox', { name: 'Size' });

	await field.click();
	await fields.getByRole('option', { name: 'Large' }).click();
	await fields.getByRole('option', { name: 'Small' }).click();
	await expect
		.poll(() =>
			page.evaluate(
				() =>
					window.wp.data.select('core/block-editor').getBlocks()[0]
						.attributes.size
			)
		)
		.toEqual(['small', 'large']);
});
