import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { createBlock } from '../utils/create-block';
import { createNewPost } from '../utils/create-new-post';
import { removeAllBlocks } from '../utils/remove-all-blocks';

// Accessible role and name of the field that each control type renders for its label.
const FIELDS = {
	text: ['textbox', 'The text'],
	range: ['slider', 'The range'],
	url: ['group', 'The url'],
	image: ['group', 'The image'],
	rich_text: ['textbox', 'The rich_text'],
	code_editor: ['textbox', 'The code_editor'],
	select: ['combobox', 'The select'],
	toggle: ['checkbox', 'The toggle'],
	color: ['button', 'The color Select color'],
	date_time: ['button', 'The date_time Select date and time'],
};

test.afterEach(async ({ requestUtils }) => {
	await removeAllBlocks({ requestUtils });
});

for (const placement of ['inspector', 'content']) {
	test(`names every field after its label and ties its help in the ${placement} placement`, async ({
		admin,
		editor,
		page,
		requestUtils,
	}) => {
		await createBlock({
			requestUtils,
			title: 'Named fields',
			slug: 'named-fields',
			code: '<p>Named fields</p>',
			controls: Object.fromEntries(
				Object.keys(FIELDS).map((type) => [
					type,
					{
						type,
						name: type,
						label: `The ${type}`,
						help: `Help of <em>${type}</em>`,
						placement,
						...(type === 'select'
							? { choices: [{ label: 'One', value: 'one' }] }
							: {}),
						...(type === 'range' ? { min: '0', max: '5' } : {}),
					},
				])
			),
		});
		await createNewPost({ admin, page });
		await editor.insertBlock({ name: 'lazyblock/named-fields' });
		await editor.openDocumentSettingsSidebar();
		const scope =
			placement === 'content'
				? editor.canvas
				: page.locator('.lzb-inspector-controls');

		for (const [type, [role, name]] of Object.entries(FIELDS)) {
			const control = scope.locator(
				`[data-lazyblocks-control-name="${type}"]`
			);
			const expected =
				type === 'url' && placement === 'content'
					? ['button', 'The url Edit URL']
					: [role, name];
			await expect(
				control
					.getByRole(expected[0], { name: expected[1], exact: true })
					.or(
						scope.getByRole(expected[0], {
							name: expected[1],
							exact: true,
						})
					)
					.first()
			).toBeVisible();
			// The help belongs to the field itself or to the group around it.
			expect(
				await control.evaluate((element) => {
					const described = [
						element,
						...element.querySelectorAll('[aria-describedby]'),
					].flatMap((node) =>
						(node.getAttribute('aria-describedby') || '').split(' ')
					);
					return described.map(
						(id) =>
							element.ownerDocument.getElementById(id)
								?.textContent
					);
				})
			).toContain(`Help of ${type}`);
		}
	});
}
