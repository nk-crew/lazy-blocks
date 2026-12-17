import { execFileSync } from 'node:child_process';
import {
	chmod,
	mkdir,
	mkdtemp,
	readFile,
	rm,
	writeFile,
} from 'node:fs/promises';
import { basename, join, resolve } from 'node:path';
import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import Ajv2020 from 'ajv/dist/2020';
import schema from '../../../schemas/lazy-block/v1.json';
import { createBlock } from '../utils/create-block';
import { removeAllBlocks } from '../utils/remove-all-blocks';

async function writeThemeBlock(directory, slug, title) {
	await mkdir(directory, { recursive: true });
	await writeFile(
		join(directory, 'lazy-block.json'),
		JSON.stringify({ version: 1, slug: `lazyblock/${slug}`, title })
	);
	await writeFile(join(directory, 'block.html'), `<p>${title}</p>`);
}

test('opens another screen from the plugin header on a phone', async ({
	admin,
	page,
}) => {
	await page.setViewportSize({ width: 480, height: 800 });
	await admin.visitAdminPage(
		'edit.php',
		'post_type=lazyblocks&page=lazyblocks_tools'
	);
	await page
		.locator('.lzb-admin-toolbar-tab', { hasText: 'Field Groups' })
		.click();
	await expect(
		page.getByRole('heading', { name: 'Field Groups', exact: true })
	).toBeVisible();
});

test('chooses an import file with the keyboard and reports an unsupported file', async ({
	admin,
	page,
}) => {
	await admin.visitAdminPage(
		'edit.php',
		'post_type=lazyblocks&page=lazyblocks_tools'
	);
	const panel = page.getByRole('region', { name: 'Import', exact: true });
	const submit = panel.getByRole('button', {
		name: 'Import Block',
		exact: true,
	});
	const destination = page.getByRole('button', {
		name: 'Import destination, Site',
	});
	await expect(destination).toBeVisible();
	await expect(page.getByText('Available with any theme.')).toHaveCount(0);
	await destination.click();
	await expect(
		page.getByRole('menuitemradio', {
			name: /Site.*Available with any theme/,
		})
	).toBeChecked();
	const theme = page.getByRole('menuitemradio', {
		name: /Theme: Empty theme for tests.*blocks folder/,
	});
	await expect(theme).toBeVisible();
	await theme.click();
	await expect(
		page.locator('input[name="lzb_import_destination"]')
	).toHaveValue('theme:empty-theme');
	await expect(
		page.getByRole('button', {
			name: /Import destination, Theme: Empty theme for tests/,
		})
	).toContainText('Empty theme for tests');
	await expect(submit).toBeDisabled();

	const select = panel.getByRole('button', {
		name: 'Select file',
		exact: true,
	});
	const chooser = page.waitForEvent('filechooser');
	await select.press('Enter');
	await (await chooser).setFiles({
		name: 'example.txt',
		mimeType: 'text/plain',
		buffer: Buffer.from('Unsupported file'),
	});
	await expect(
		panel
			.getByRole('alert')
			.filter({ hasText: 'Choose one ZIP or JSON file.' })
	).toBeVisible();
	await expect(submit).toBeDisabled();

	await panel.getByLabel('Block file').setInputFiles({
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
	await panel.locator('.lzb-import-dropzone').dispatchEvent('drop', {
		dataTransfer: invalidDrop,
	});
	await expect(submit).toBeDisabled();
	await expect(panel.getByLabel('Block file')).toHaveValue('');
	await expect(panel.getByRole('status')).toBeEmpty();
});

test('explains when a JSON file contains no importable items', async ({
	admin,
	page,
}) => {
	await admin.visitAdminPage(
		'edit.php',
		'post_type=lazyblocks&page=lazyblocks_tools'
	);
	const panel = page.getByRole('region', { name: 'Import', exact: true });
	await panel.getByLabel('Block file').setInputFiles({
		name: 'nothing.json',
		mimeType: 'application/json',
		buffer: Buffer.from('[{"title":"No importable item"}]'),
	});
	await panel
		.getByRole('button', { name: 'Import Block', exact: true })
		.click();
	await expect(
		page.getByText('Nothing to import in this file.', { exact: true })
	).toBeVisible();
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
		const panel = page.getByRole('region', { name: 'Import', exact: true });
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
		await panel
			.locator('.lzb-import-dropzone')
			.dispatchEvent('dragover', { dataTransfer: transfer });
		await panel
			.locator('.lzb-import-dropzone')
			.dispatchEvent('drop', { dataTransfer: transfer });
		await expect(panel.getByRole('status')).toHaveText('dropped.json');
		await panel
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

test('exports mixed blocks in name order and round-trips a file definition through JSON', async ({
	admin,
	page,
	requestUtils,
}) => {
	const blocks = resolve('tests/themes/empty-theme/blocks');
	await mkdir(blocks, { recursive: true });
	const directory = await mkdtemp(join(blocks, 'export-formats-'));
	const slug = `lazyblock/${basename(directory).toLowerCase()}`;
	const themeTitle = 'Format sample 2';
	const siteTitle = 'Format sample 10';
	const source = '<p>Keep  two spaces</p>';
	try {
		await createBlock({
			requestUtils,
			title: siteTitle,
			slug: 'site-export-sample',
			code: '<p>Site export sample</p>',
		});
		await chmod(directory, 0o755);
		await writeFile(
			join(directory, 'lazy-block.json'),
			JSON.stringify({ version: 1, title: themeTitle, slug })
		);
		await writeFile(join(directory, 'block.html'), source);
		await admin.visitAdminPage('edit.php', 'post_type=lazyblocks');
		await expect(
			page
				.locator('tbody .row-title')
				.filter({ hasText: /^Format sample / })
		).toHaveText([themeTitle, siteTitle]);
		await admin.visitAdminPage(
			'edit.php',
			'post_type=lazyblocks&page=lazyblocks_tools#lzb-import-field-group'
		);
		const choices = page.getByRole('checkbox', { name: /^Format sample / });
		await expect(choices).toHaveCount(2);
		expect(
			await choices.evaluateAll((inputs) =>
				inputs.map((input) => input.labels[0].textContent.trim())
			)
		).toEqual([themeTitle, siteTitle]);

		const toggle = page.getByRole('button', {
			name: 'More export formats',
		});
		const exportZip = page.getByRole('link', {
			name: 'Export Block (ZIP)',
			exact: true,
		});
		await expect(exportZip).toHaveAttribute(
			'href',
			/lazyblocks_export_format=zip/
		);
		const zipDownload = page.waitForEvent('download');
		await exportZip.click();
		const zip = await (await zipDownload).path();
		const validate = new Ajv2020({
			strict: true,
			allowUnionTypes: true,
		}).compile(schema);
		for (const name of [slug, 'lazyblock/site-export-sample']) {
			const member = `blocks/${name.replace('/', '-')}/lazy-block.json`;
			const manifest = JSON.parse(
				execFileSync('unzip', ['-p', zip, member], { encoding: 'utf8' })
			);
			expect(manifest.$schema).toBe(
				'https://www.lazyblocks.com/schemas/lazy-block/v1.json'
			);
			expect(manifest.slug).toBe(name);
			expect(validate(manifest), JSON.stringify(validate.errors)).toBe(
				true
			);
		}
		await toggle.focus();
		await page.keyboard.press('Enter');
		const json = page.getByRole('menuitem', { name: 'Export JSON' });
		await expect(json).toBeFocused();
		const download = page.waitForEvent('download');
		await json.click();
		const payload = JSON.parse(
			await readFile(await (await download).path(), 'utf8')
		);
		expect(payload.map(({ slug: name }) => name)).toEqual(
			expect.arrayContaining([slug, 'lazyblock/site-export-sample'])
		);
		const themeBlock = payload.find(({ slug: name }) => name === slug);
		expect(themeBlock.code.frontend_html).toBe(source);

		await toggle.click();
		await page.getByRole('menuitem', { name: 'Generate PHP' }).click();
		const php = await page
			.locator('.lzb-export-code textarea')
			.inputValue();
		expect(php).toContain(themeTitle);
		expect(php).toContain(siteTitle);
		expect(php).toContain(source);
		expect(php).not.toContain('file_backed');

		await rm(directory, { recursive: true, force: true });
		await page.locator('#lzb-import-file').setInputFiles({
			name: 'theme-export.json',
			mimeType: 'application/json',
			buffer: Buffer.from(JSON.stringify([themeBlock])),
		});
		await page
			.getByRole('button', { name: 'Import Block', exact: true })
			.click();
		await expect(
			page.getByRole('link', { name: themeTitle, exact: true })
		).toBeVisible();
		const imported = await requestUtils.rest({
			path: '/wp/v2/lazyblocks',
			params: { search: themeTitle },
		});
		expect(imported.map((block) => block.title.rendered)).toContain(
			themeTitle
		);
	} finally {
		await rm(directory, { recursive: true, force: true });
		await removeAllBlocks({ requestUtils });
	}
});

test('names the active block when a site block and a theme block share a slug', async ({
	admin,
	page,
	requestUtils,
}) => {
	const directory = resolve(
		'tests/themes/empty-theme/blocks/lazyblock-shared-slug'
	);
	try {
		await createBlock({
			requestUtils,
			title: 'Shared site block',
			slug: 'shared-slug',
			code: '<p>Site</p>',
		});
		await writeThemeBlock(directory, 'shared-slug', 'Shared theme block');
		await admin.visitAdminPage('edit.php', 'post_type=lazyblocks');
		await expect(
			page
				.getByRole('row', { name: 'Shared site block' })
				.getByText(
					'Active instead of the block with the same slug in Empty theme for tests.'
				)
				.first()
		).toBeVisible();
	} finally {
		await rm(directory, { recursive: true, force: true });
		await removeAllBlocks({ requestUtils });
	}
});

test('applies a bulk action to site blocks when a theme block is also selected', async ({
	admin,
	page,
	requestUtils,
}) => {
	const directory = resolve(
		'tests/themes/empty-theme/blocks/lazyblock-bulk-theme'
	);
	const row = (name) => page.getByRole('row', { name });
	const apply = async (action) => {
		await row('Bulk site block').getByRole('checkbox').check();
		await row('Bulk theme block').getByRole('checkbox').check();
		await page
			.locator('#bulk-action-selector-top')
			.selectOption({ label: action });
		await page.locator('#doaction').click();
	};
	const skipped = page.getByText(
		'1 selected block was not changed, because its files are in a theme or plugin.'
	);
	try {
		await createBlock({
			requestUtils,
			title: 'Bulk site block',
			slug: 'bulk-site',
			code: '<p>Site</p>',
		});
		await writeThemeBlock(directory, 'bulk-theme', 'Bulk theme block');
		await admin.visitAdminPage('edit.php', 'post_type=lazyblocks');

		await apply('Deactivate');
		await expect(skipped).toBeVisible();
		await expect(row('Bulk site block')).toContainText('Inactive');
		await expect(row('Bulk theme block')).not.toContainText('Inactive');

		await apply('Move to Trash');
		await expect(skipped).toBeVisible();
		await expect(row('Bulk site block')).toHaveCount(0);

		await page.getByRole('link', { name: /^Active/ }).click();
		await expect(row('Bulk theme block')).toBeVisible();
		await expect(skipped).toHaveCount(0);
	} finally {
		await rm(directory, { recursive: true, force: true });
		await removeAllBlocks({ requestUtils });
	}
});
