import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { createBlock } from '../utils/create-block';
import { createNewPost } from '../utils/create-new-post';
import { removeAllBlocks } from '../utils/remove-all-blocks';

// `locator.click()` refuses a disabled button and scrolls a covered one into
// view. A person clicks what is on the screen.
async function clickOnScreen(page, locator) {
	const { x, y, width, height } = await locator.boundingBox();
	await page.mouse.click(x + width / 2, y + height / 2);
}

test.afterEach(async ({ requestUtils }) => {
	await removeAllBlocks({ requestUtils });
});

test('displays the CSV defaults of a multiple Checkbox in a new Repeater row', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	await createBlock({
		requestUtils,
		title: 'Repeater Checkbox defaults fixture',
		slug: 'repeater-checkbox-defaults',
		code: '<p>Repeater fixture</p>',
		controls: {
			rows: {
				type: 'repeater',
				name: 'rows',
				placement: 'content',
				rows_collapsible: 'false',
			},
			choices: {
				type: 'checkbox',
				name: 'choices',
				placement: 'content',
				child_of: 'rows',
				multiple: 'true',
				default: 'a,b',
				choices: [
					{ label: 'Alpha', value: 'a' },
					{ label: 'Beta', value: 'b' },
				],
			},
		},
	});
	await createNewPost({ admin, page });
	await editor.insertBlock({ name: 'lazyblock/repeater-checkbox-defaults' });
	await editor.canvas.getByRole('button', { name: 'Add row' }).click();
	await expect(
		editor.canvas.getByRole('checkbox', { name: 'Alpha' })
	).toBeChecked();
	await expect(
		editor.canvas.getByRole('checkbox', { name: 'Beta' })
	).toBeChecked();
	await expect(
		editor.canvas.getByRole('checkbox', { name: /Removed option/ })
	).toHaveCount(0);
});

test('lets editors clear an option removed from a multiple Checkbox', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	await createBlock({
		requestUtils,
		title: 'Removed checkbox fixture',
		slug: 'removed-checkbox-fixture',
		code: '<p>Checkbox fixture</p>',
		controls: {
			choices: {
				type: 'checkbox',
				name: 'choices',
				placement: 'content',
				multiple: 'true',
				choices: [{ label: 'Current choice', value: 'current' }],
			},
		},
	});
	await createNewPost({ admin, page });
	await editor.insertBlock({
		name: 'lazyblock/removed-checkbox-fixture',
		attributes: { choices: ['current', 'retired'] },
	});
	const removed = editor.canvas.getByRole('checkbox', {
		name: 'Removed option: retired',
	});
	await expect(removed).toBeChecked();
	await removed.click();
	await expect(removed).toHaveCount(0);
	const choices = await page.evaluate(
		() =>
			wp.data.select('core/block-editor').getSelectedBlock().attributes
				.choices
	);
	expect(choices).toEqual(['current']);
});

test('allows saving while a required control has Hidden placement', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	await createBlock({
		requestUtils,
		title: 'Hidden validation',
		slug: 'hidden-validation',
		controls: {
			message: {
				type: 'text',
				name: 'message',
				label: 'Message',
				required: 'true',
				placement: 'nowhere',
			},
		},
	});
	await createNewPost({ admin, page });
	await editor.insertBlock({ name: 'lazyblock/hidden-validation' });
	await page.evaluate(() =>
		wp.data.dispatch('core/block-editor').clearSelectedBlock()
	);
	await expect(
		page.getByText(
			'Some blocks on this page require attention before you can save.'
		)
	).toHaveCount(0);
});

test('validates a non-empty optional number against a fractional minimum', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	await createBlock({
		requestUtils,
		title: 'Number validation',
		slug: 'number-validation',
		controls: {
			amount: {
				type: 'number',
				name: 'amount',
				label: 'Amount',
				placement: 'content',
				min: '0.5',
				step: '0.1',
			},
		},
	});
	await createNewPost({ admin, page });
	await editor.insertBlock({ name: 'lazyblock/number-validation' });
	const amount = editor.canvas.getByRole('spinbutton', { name: 'Amount' });
	await amount.fill('0.4');
	await page.evaluate(() =>
		wp.data.dispatch('core/block-editor').clearSelectedBlock()
	);
	const notice = page
		.getByRole('region', { name: 'Editor content' })
		.getByText(
			'Some blocks on this page require attention before you can save.'
		);
	await expect(notice).toBeVisible();

	await amount.fill('0.5');
	await expect(notice).toHaveCount(0);

	await amount.clear();
	await expect(amount).toHaveValue('');
	await expect(notice).toHaveCount(0);
	await expect
		.poll(() =>
			page.evaluate(() =>
				wp.data.select('core/editor').isPostSavingLocked()
			)
		)
		.toBe(false);
});

test('locks saving while a required media field is empty', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	const field = { placement: 'inspector', required: 'true' };
	await createBlock({
		requestUtils,
		title: 'Required media',
		slug: 'required-media',
		code: '<p>Required media</p>',
		codeSingleOutput: true,
		controls: {
			image: { ...field, type: 'image', name: 'image', label: 'Image' },
			photos: {
				...field,
				type: 'gallery',
				name: 'photos',
				label: 'Photos',
			},
			brochure: {
				...field,
				type: 'file',
				name: 'brochure',
				label: 'Brochure',
			},
			body: {
				...field,
				type: 'classic_editor',
				name: 'body',
				label: 'Body',
			},
			embed: {
				...field,
				type: 'textarea',
				name: 'embed',
				label: 'Embed',
			},
		},
	});
	const isLocked = () =>
		page.evaluate(() => wp.data.select('core/editor').isPostSavingLocked());
	const inspector = page.locator('.lzb-inspector-controls');
	const errors = inspector.getByText('This field is required.');
	const media = { id: 5, url: 'https://example.com/a.jpg' };

	// The shapes that pages hold: encoded by the editor, written by hand and decoded by WPML.
	const filled = {
		image: encodeURI(JSON.stringify(media)),
		photos: [media],
		brochure: encodeURIComponent(JSON.stringify(media)),
		body: '<p><img src="https://example.com/a.jpg" alt="" /></p>',
		embed: '<iframe src="https://example.com"></iframe>',
	};
	await createNewPost({ admin, page });
	await editor.setContent(
		`<!-- wp:lazyblock/required-media ${JSON.stringify(filled)} /-->`
	);
	await editor.canvas.getByText('Required media').click();
	await editor.openDocumentSettingsSidebar();
	await expect(inspector.getByText('Brochure')).toBeVisible();
	await expect(errors).toHaveCount(0);
	expect(await isLocked()).toBe(false);

	const image = inspector.locator('.lazyblocks-control-image');
	await image.getByRole('button', { name: /^Remove/ }).click();
	await expect(errors).toHaveCount(1);
	await expect.poll(isLocked).toBe(true);

	await editor.setContent('<!-- wp:lazyblock/required-media /-->');
	await editor.canvas.getByText('Required media').click();
	await expect(errors).toHaveCount(5);
	await expect.poll(isLocked).toBe(true);
});

test.describe('optional choices', () => {
	test.beforeEach(async ({ admin, editor, page, requestUtils }) => {
		const choices = [
			{ value: 'blue', label: 'Blue' },
			{ value: 'green', label: 'Green' },
		];
		await createBlock({
			requestUtils,
			title: 'Optional colour choices',
			slug: 'optional-colour-choices',
			controls: {
				colour: {
					type: 'select',
					name: 'colour',
					label: 'Colour',
					placement: 'content',
					choices,
				},
				shade: {
					type: 'radio',
					name: 'shade',
					label: 'Shade',
					placement: 'content',
					allow_null: 'true',
					choices,
				},
			},
		});
		await createNewPost({ admin, page });
		await editor.insertBlock({ name: 'lazyblock/optional-colour-choices' });
	});

	test('shows an empty select until an option is chosen', async ({
		editor,
	}) => {
		const colour = editor.canvas.getByRole('combobox', { name: 'Colour' });
		await expect(colour).toHaveValue('');
		await colour.selectOption('green');
		await expect(colour).toHaveValue('green');
	});

	test('lets an optional radio field be cleared', async ({ editor }) => {
		await editor.canvas
			.getByRole('radio', { name: 'Blue', exact: true })
			.check();
		const empty = editor.canvas.getByRole('radio', {
			name: 'No selection',
			exact: true,
		});
		await expect(empty).toBeVisible();
		await empty.check();
		await expect(empty).toBeChecked();
	});
});

test('keeps the Rich Text toolbar open only while it is used', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	await createBlock({
		requestUtils,
		title: 'Rich text toolbar',
		slug: 'rich-text-toolbar',
		controls: {
			text: {
				type: 'rich_text',
				name: 'text',
				label: 'Text',
				placement: 'inspector',
			},
			note: {
				type: 'text',
				name: 'note',
				label: 'Note',
				placement: 'inspector',
			},
			intro: {
				type: 'rich_text',
				name: 'intro',
				label: 'Intro',
				placement: 'content',
			},
			caption: {
				type: 'text',
				name: 'caption',
				label: 'Caption',
				placement: 'content',
			},
		},
	});
	await createNewPost({ admin, page });
	await editor.insertBlock({ name: 'lazyblock/rich-text-toolbar' });
	await editor.openDocumentSettingsSidebar();
	const text = page.getByRole('textbox', { name: 'Text', exact: true });
	const note = page.getByRole('textbox', { name: 'Note' });
	const intro = editor.canvas.getByRole('textbox', { name: 'Intro' });
	const caption = editor.canvas.getByRole('textbox', { name: 'Caption' });
	const toolbar = page.getByRole('toolbar', { name: 'Format tools' });
	const more = toolbar.getByRole('button', { name: 'More' });

	await text.click();
	await page.keyboard.type('Hello');
	await page.keyboard.press('ControlOrMeta+a');
	await expect(toolbar).toBeVisible();
	await clickOnScreen(
		page,
		toolbar.getByRole('button', { name: 'Bold', exact: true })
	);
	await expect(text.locator('strong')).toHaveText('Hello');

	await toolbar.getByRole('button', { name: /^Link/ }).click();
	await page
		.getByPlaceholder('Search or type URL')
		.fill('https://example.com');
	await page.keyboard.press('Enter');
	await expect(text.locator('a')).toHaveAttribute(
		'href',
		'https://example.com'
	);
	await expect(toolbar).toBeVisible();

	await note.focus();
	await expect(toolbar).toHaveCount(0);

	// The text that was selected before must not be selected again.
	await text.click();
	await expect(toolbar).toBeVisible();
	await page.keyboard.type('!');
	await expect(text).toHaveText('Hello!');

	await page.keyboard.press('ControlOrMeta+a');
	await page.keyboard.press('Alt+F10');
	await page.keyboard.press('ArrowRight');
	await page.keyboard.press('Enter');
	await expect(text.locator('em')).toHaveText('Hello!');

	await more.click();
	await page.keyboard.press('Escape');
	await expect(more).toBeFocused();

	await caption.click();
	await expect(toolbar).toHaveCount(0);

	await intro.click();
	await expect(toolbar).toBeVisible();
	await note.click();
	await expect(toolbar).toHaveCount(0);
});

test('locks saving of a new block and says why once the user tries to save', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	await createBlock({
		requestUtils,
		title: 'New block validation',
		slug: 'new-block-validation',
		controls: {
			mail: {
				type: 'email',
				name: 'mail',
				label: 'Contact',
				placement: 'inspector',
			},
		},
	});
	await createNewPost({ admin, page, title: 'Contacts' });
	await editor.insertBlock({ name: 'lazyblock/new-block-validation' });
	await editor.openDocumentSettingsSidebar();
	const mail = page.getByRole('textbox', { name: 'Contact' });
	const save = page.getByRole('button', { name: 'Save draft', exact: true });
	const error = page.getByText('Please enter a valid email address.').first();

	await mail.fill('shop@example');
	await expect(save).toBeDisabled();
	await expect(error).toHaveCount(0);

	await clickOnScreen(page, save);
	await expect(error).toBeVisible();
	await expect(
		page
			.getByRole('region', { name: 'Editor content' })
			.getByText(
				'Some blocks on this page require attention before you can save.'
			)
	).toBeVisible();

	await mail.fill('shop@example.com');
	await expect(error).toHaveCount(0);
	await save.click();
	await expect(
		page.getByRole('button', { name: 'Saved', exact: true })
	).toBeVisible();
});

test('shows a saved Select or Radio value that is no longer a choice', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	const choices = [
		{ value: 'blue', label: 'Blue' },
		{ value: 'green', label: 'Green' },
	];
	const control = { placement: 'content', choices };
	await createBlock({
		requestUtils,
		title: 'Removed choices',
		slug: 'removed-choices',
		controls: {
			one: { ...control, type: 'select', name: 'one', label: 'One' },
			many: {
				...control,
				type: 'select',
				name: 'many',
				label: 'Many',
				multiple: 'true',
				allow_null: 'true',
			},
			shade: { ...control, type: 'radio', name: 'shade', label: 'Shade' },
			size: {
				...control,
				type: 'select',
				name: 'size',
				label: 'Size',
				choices: [{ value: 1, label: 'Small' }],
			},
			boxes: {
				...control,
				type: 'checkbox',
				name: 'boxes',
				label: 'Boxes',
				multiple: 'true',
				choices: [{ value: 1, label: 'Small box' }],
			},
		},
	});
	await createNewPost({ admin, page });
	await editor.insertBlock({
		name: 'lazyblock/removed-choices',
		attributes: {
			one: 'red',
			many: ['blue', 'red'],
			shade: 'red',
			size: '1',
			boxes: ['1'],
		},
	});

	const one = editor.canvas.getByRole('combobox', { name: 'One' });
	await expect(one).toHaveValue('red');
	await expect(one.locator('option')).toHaveText([
		'Blue',
		'Green',
		'Removed option: red',
	]);
	await one.selectOption('green');
	await expect(one.locator('option')).toHaveText(['Blue', 'Green']);

	const many = editor.canvas.locator('[data-lazyblocks-control-name="many"]');
	for (const name of ['Remove Blue', 'Remove Removed option: red']) {
		await expect(many.getByRole('button', { name })).toBeVisible();
	}
	await many.getByRole('combobox', { name: 'Many' }).click();
	await expect(many.getByRole('option')).toHaveText(['Green']);

	await expect(
		editor.canvas.getByRole('radio', { name: 'Removed option: red' })
	).toBeChecked();

	// A block registered in code can have numbers as choices.
	await expect(
		editor.canvas.getByRole('combobox', { name: 'Size' }).locator('option')
	).toHaveText(['Small']);
	await expect(
		editor.canvas.getByRole('checkbox', { name: 'Small box' })
	).toBeChecked();
});

test('keeps a Select value saved before Multiple was turned on', async ({
	admin,
	editor,
	page,
	requestUtils,
}) => {
	await createBlock({
		requestUtils,
		title: 'Now multiple',
		slug: 'now-multiple',
		code: '<p>Picked:{{#each colours}} {{this}}{{/each}}</p>',
		codeSingleOutput: true,
		controls: {
			colours: {
				type: 'select',
				name: 'colours',
				label: 'Colours',
				placement: 'inspector',
				multiple: 'true',
				choices: [
					{ value: 'blue', label: 'Blue' },
					{ value: 'green', label: 'Green' },
				],
			},
		},
	});
	await createNewPost({ admin, page });
	await editor.setContent(
		'<!-- wp:lazyblock/now-multiple {"colours":"green"} /-->'
	);
	await editor.canvas.getByText('Picked: green').click();
	await editor.openDocumentSettingsSidebar();
	await expect(
		page
			.locator('.lzb-inspector-controls')
			.getByRole('button', { name: 'Remove Green' })
	).toBeVisible();
	expect(await editor.getEditedPostContent()).toContain('"colours":"green"');
});

test('says what is wrong with a field group value before it is saved', async ({
	admin,
	page,
	requestUtils,
}) => {
	const path = '/wp/v2/lzb_field_group';
	const group = await requestUtils.rest({
		method: 'POST',
		path,
		data: {
			title: 'Contact details',
			status: 'publish',
			meta: {
				_lzb_field_group: JSON.stringify({
					id: 'contact-details',
					title: 'Contact details',
					version: 1,
					post_types: ['post'],
					controls: [
						{
							id: 'mail',
							name: 'lzb_contact_mail',
							label: 'Contact',
							type: 'email',
							location: 'document',
						},
					],
				}),
			},
		},
	});
	try {
		await createNewPost({ admin, page });
		const panel = page.getByRole('button', { name: 'Contact details' });
		if ((await panel.getAttribute('aria-expanded')) === 'false') {
			await panel.click();
		}
		const mail = page.getByRole('textbox', { name: 'Contact' });
		const error = page
			.locator('.lzb-field-group-field')
			.getByText('Please enter a valid email address.')
			.first();
		await mail.fill('shop@example');
		await expect(error).toHaveCount(0);
		await mail.press('Tab');
		await expect(error).toBeVisible();
		await mail.fill('shop@example.com');
		await expect(error).toHaveCount(0);
	} finally {
		await requestUtils.rest({
			method: 'DELETE',
			path: `${path}/${group.id}`,
			data: { force: true },
		});
	}
});
