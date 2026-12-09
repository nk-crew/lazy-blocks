import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import { createBlock } from '../utils/create-block';
import { createNewPost } from '../utils/create-new-post';
import { removeAllBlocks } from '../utils/remove-all-blocks';

test.afterEach(async ({ requestUtils }) => {
	await removeAllBlocks({ requestUtils });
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
	const notice = page.getByText(
		'Some blocks on this page require attention before you can save.'
	);
	await expect(notice).toBeVisible();

	await amount.fill('0.5');
	await expect(notice).toHaveCount(0);
});
