import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { removeAllBlocks } from '../utils/remove-all-blocks';

test('chooses an import file with the keyboard and reports an unsupported file', async ({
	admin,
	page,
}) => {
	await admin.visitAdminPage(
		'edit.php',
		'post_type=lazyblocks&page=lazyblocks_tools'
	);
	const submit = page.getByRole('button', {
		name: 'Import Block',
		exact: true,
	});
	await expect(page.getByLabel('Save blocks in')).toHaveValue('site');
	await expect(submit).toBeDisabled();

	const select = page.getByRole('button', {
		name: 'Select file',
		exact: true,
	});
	await select.focus();
	const chooser = page.waitForEvent('filechooser');
	await page.keyboard.press('Enter');
	await (await chooser).setFiles({
		name: 'example.txt',
		mimeType: 'text/plain',
		buffer: Buffer.from('Unsupported file'),
	});
	await expect(
		page
			.getByRole('alert')
			.filter({ hasText: 'Choose one ZIP or JSON file.' })
	).toBeVisible();
	await expect(submit).toBeDisabled();
});

test('drops a JSON file and imports it into Site', async ({
	admin,
	page,
	requestUtils,
}) => {
	const title = 'Dropped archive example';
	try {
		await admin.visitAdminPage(
			'edit.php',
			'post_type=lazyblocks&page=lazyblocks_tools'
		);
		const transfer = await page.evaluateHandle(
			({ title: blockTitle }) => {
				const data = new DataTransfer();
				const blocks = [
					{
						id: 1,
						title: blockTitle,
						slug: 'lazyblock/dropped-archive-example',
						controls: {},
						code: {
							output_method: 'html',
							frontend_html: '<p>Dropped example</p>',
						},
					},
				];
				data.items.add(
					new File([JSON.stringify(blocks)], 'dropped.json', {
						type: 'application/json',
					})
				);
				return data;
			},
			{ title }
		);
		await page
			.locator('.lzb-import-dropzone')
			.dispatchEvent('dragover', { dataTransfer: transfer });
		await page
			.locator('.lzb-import-dropzone')
			.dispatchEvent('drop', { dataTransfer: transfer });
		await expect(page.locator('.lzb-import-file-name')).toHaveText(
			'dropped.json'
		);
		await page
			.getByRole('button', { name: 'Import Block', exact: true })
			.click();
		await expect(
			page.getByRole('link', { name: title, exact: true })
		).toBeVisible();
		const imported = await requestUtils.rest({
			path: '/wp/v2/lazyblocks',
			params: { search: title },
		});
		expect(imported.map((block) => block.title.rendered)).toContain(title);
	} finally {
		await removeAllBlocks({ requestUtils });
	}
});
