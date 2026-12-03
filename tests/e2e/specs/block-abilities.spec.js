import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { createBlock } from '../utils/create-block';
import { createNewPost } from '../utils/create-new-post';

test('renders a fixture block through the Abilities API', async ({
	requestUtils,
}) => {
	const { namespaces } = await requestUtils.rest({ path: '/' });
	test.skip(
		!namespaces.includes('wp-abilities/v1'),
		'Requires WordPress 6.9+'
	);

	const blockID = await createBlock({
		requestUtils,
		title: 'Ability Render Fixture',
		slug: 'ability-render-fixture',
		code: '<p useBlockProps class="fixture">Hello, {{heading}}.</p>',
		codeSingleOutput: true,
		controls: {
			control_1: { type: 'text', name: 'heading', label: 'Heading' },
		},
	});

	try {
		const result = await requestUtils.rest({
			path: '/wp-abilities/v1/abilities/lazy-blocks/render-block/run',
			params: {
				'input[name]': 'lazyblock/ability-render-fixture',
				'input[attributes][heading]': 'WordPress',
			},
		});

		expect(result).toEqual({
			html: '<p class="fixture">Hello, WordPress.</p>',
		});
	} finally {
		await requestUtils.rest({
			path: `/wp/v2/lazyblocks/${blockID}`,
			method: 'DELETE',
			params: { force: true },
		});
	}
});

test('inserts and renders a block created through the Abilities API', async ({
	admin,
	context,
	editor,
	page,
	requestUtils,
}) => {
	const { namespaces } = await requestUtils.rest({ path: '/' });
	test.skip(
		!namespaces.includes('wp-abilities/v1'),
		'Requires WordPress 6.9+'
	);

	const title = 'Ability Created Fixture';
	const { id: blockId } = await requestUtils.rest({
		path: '/wp-abilities/v1/abilities/lazy-blocks/create-block/run',
		method: 'POST',
		data: {
			input: {
				title,
				data: {
					slug: 'ability-created-fixture',
					controls: {
						control_1: {
							type: 'text',
							name: 'heading',
							label: 'Heading',
						},
					},
					code_output_method: 'html',
					code_frontend_html:
						'<p class="ability-created-fixture">Hello, {{heading}}.</p>',
				},
			},
		},
	});

	let postId;
	try {
		await createNewPost({
			admin,
			page,
			title: 'Ability-created block post',
		});
		postId = await page.evaluate(() =>
			wp.data.select('core/editor').getCurrentPostId()
		);

		await page
			.getByRole('button', { name: 'Block Inserter', exact: true })
			.click();
		await page.getByRole('searchbox', { name: 'Search' }).fill(title);
		await page.getByRole('option', { name: title, exact: true }).click();
		await editor.canvas
			.getByRole('textbox', { name: 'Heading' })
			.fill('WordPress');

		await editor.publishPost();
		const [frontendPage] = await Promise.all([
			context.waitForEvent('page'),
			page
				.getByLabel('Editor publish')
				.getByRole('link', { name: 'View Post' })
				.click(),
		]);
		await expect(
			frontendPage.locator('p.ability-created-fixture')
		).toHaveText('Hello, WordPress.');
	} finally {
		await Promise.all([
			postId &&
				requestUtils.rest({
					path: `/wp/v2/posts/${postId}`,
					method: 'DELETE',
					params: { force: true },
				}),
			requestUtils.rest({
				path: `/wp/v2/lazyblocks/${blockId}`,
				method: 'DELETE',
				params: { force: true },
			}),
		]);
	}
});
