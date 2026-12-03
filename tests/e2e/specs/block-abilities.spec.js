import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { createBlock } from '../utils/create-block';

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
