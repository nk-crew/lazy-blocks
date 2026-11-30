import { expect } from '@wordpress/e2e-test-utils-playwright';
import { openSetting, showOption } from './block-builder';

export async function createControl({
	editor,
	page,
	type,
	label,
	options,
	checked,
	placement = 'inspector',
	isChild = false,
}) {
	const inspector = page.locator('.lzb-block-builder-inspector');
	const back = inspector.getByRole('button', { name: 'Block', exact: true });
	if (await back.isVisible()) await back.click();

	if (isChild) {
		await inspector
			.getByRole('button', { name: 'Add child control' })
			.first()
			.click();
	} else {
		await inspector
			.getByRole('button', { name: 'Add control', exact: true })
			.first()
			.click();
	}

	// Pick the type and open the new control’s label.
	await page
		.getByRole('searchbox', { name: 'Search control types' })
		.fill(type);
	await page.getByRole('button', { name: type, exact: true }).click();

	// Set label.
	const labelDialog = await openSetting(page, 'Label');
	const labelInput = labelDialog.getByRole('textbox', {
		name: 'Label',
		exact: true,
	});
	await expect(labelInput).toBeFocused();
	await labelInput.fill(label);
	await page.keyboard.press('Escape');

	// Set options
	if (options && Array.isArray(options)) {
		const choices = await openSetting(page, 'Choices');
		for (let i = 0; i < options.length; i++) {
			await choices.getByRole('button', { name: '+ Add Choice' }).click();

			await choices
				.getByPlaceholder('Label')
				.nth(i)
				.fill(options[i].label);
			await choices
				.getByPlaceholder('Value')
				.nth(i)
				.fill(options[i].value);
		}
		await page.keyboard.press('Escape');
	}

	// Set checked
	if (checked) {
		await showOption(page, 'Checked by default');
		await page
			.getByRole('checkbox', { name: 'Checked by default' })
			.check();
	}

	if (placement === 'content' || placement === 'both') {
		const layout = await openSetting(page, 'Placement');
		await layout
			.getByRole('combobox', { name: 'Placement', exact: true })
			.selectOption(placement);
		await page.keyboard.press('Escape');
	}
}
