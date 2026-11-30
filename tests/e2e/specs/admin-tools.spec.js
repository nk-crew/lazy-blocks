import { chmod, mkdir, mkdtemp, rm, writeFile } from 'node:fs/promises';
import { basename, join, resolve } from 'node:path';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { createBlock } from '../utils/create-block';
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

	await page.locator('#lzb-import-file').setInputFiles({
		name: 'selected.json',
		mimeType: 'application/json',
		buffer: Buffer.from('[]'),
	});
	await expect(submit).toBeEnabled();
	const invalidDrop = await page.evaluateHandle(() => {
		const transfer = new DataTransfer();
		transfer.items.add(new File(['Unsupported'], 'replacement.txt'));
		return transfer;
	});
	await page.locator('.lzb-import-dropzone').dispatchEvent('drop', {
		dataTransfer: invalidDrop,
	});
	await expect(submit).toBeDisabled();
	await expect(page.locator('#lzb-import-file')).toHaveValue('');
	await expect(page.locator('.lzb-import-file-name')).toBeEmpty();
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

test('keeps the export menu accessible with Site and theme blocks selected', async ({
	admin,
	page,
	requestUtils,
}) => {
	const blocks = resolve('tests/themes/empty-theme/blocks');
	await mkdir(blocks, { recursive: true });
	const directory = await mkdtemp(join(blocks, 'export-formats-'));
	try {
		await createBlock({
			requestUtils,
			title: 'Site export sample',
			slug: 'site-export-sample',
			code: '<p>Site export sample</p>',
		});
		await chmod(directory, 0o755);
		await writeFile(
			join(directory, 'lazy-block.json'),
			JSON.stringify({
				version: 1,
				title: 'Theme export sample',
				slug: `lazyblock/${basename(directory).toLowerCase()}`,
			})
		);
		await writeFile(
			join(directory, 'block.html'),
			'<p>Theme export sample</p>'
		);
		await admin.visitAdminPage(
			'edit.php',
			'post_type=lazyblocks&page=lazyblocks_tools'
		);
		const toggle = page.getByRole('button', {
			name: 'More export formats',
		});
		const format = page.getByRole('menuitem', { name: 'Generate PHP' });
		await expect(
			page.getByRole('link', { name: 'Export Block', exact: true })
		).toHaveAttribute('href', /lazyblocks_export_format=zip/);
		await expect(toggle).toBeEnabled();
		await toggle.focus();
		await page.keyboard.press('Enter');
		await expect(format).toBeDisabled();
		const firstFormat = page.getByRole('menuitem', { name: 'Export JSON' });
		await expect(firstFormat).toBeDisabled();
		await expect(firstFormat).toBeFocused();
		await page.keyboard.press('Escape');
		await expect(toggle).toBeFocused();
		await page
			.getByRole('checkbox', { name: 'Theme export sample', exact: true })
			.uncheck();
		await toggle.click();
		await expect(format).toBeEnabled();
		await format.click();
		await expect(page.locator('.lzb-export-code textarea')).toHaveValue(
			/Site export sample/
		);
	} finally {
		await rm(directory, { recursive: true, force: true });
		await removeAllBlocks({ requestUtils });
	}
});
