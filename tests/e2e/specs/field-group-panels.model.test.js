import { expect, test } from '@playwright/test';
import {
	fieldsAt,
	moveField,
	removePanel,
} from '../../../assets/field-groups/panels.mjs';

const original = {
	panels: [
		{ id: 'notes', location: 'document' },
		{ id: 'reference', location: 'sidebar' },
	],
	controls: [
		{
			id: 'isbn',
			name: 'isbn-meta',
			location: 'document',
			field_group_panel_id: 'notes',
		},
		{ id: 'edition', name: 'edition-meta', location: 'summary' },
	],
};

function actions(group) {
	const destinations = [
		...original.panels,
		{ id: null, location: 'summary' },
	];
	return [
		...group.controls.flatMap((field) =>
			destinations.map((panel) => [
				`Move ${field.id} to ${panel.id || panel.location}`,
				{
					...group,
					controls: moveField(
						group,
						field.id,
						panel.location,
						panel.id
					),
				},
			])
		),
		...group.panels.map((panel) => [
			`Remove ${panel.id}`,
			{ ...group, panels: removePanel(group, panel.id) },
		]),
	];
}

test('moving controls and removing empty panels preserves each field and its destination', () => {
	const depth = 5;
	const states = new Set();
	const queue = [{ group: original, path: [] }];
	let paths = 0;

	for (const { group, path } of queue) {
		paths++;
		const slots = [
			...group.panels.flatMap((panel) =>
				fieldsAt(group, panel.location, panel.id)
			),
			...fieldsAt(group, 'summary'),
		];
		expect(
			slots.map(({ id, name }) => [id, name]).sort(),
			path.join(' → ')
		).toEqual([
			['edition', 'edition-meta'],
			['isbn', 'isbn-meta'],
		]);
		expect(
			group.controls.map(({ id }) => id),
			path.join(' → ')
		).toEqual(['isbn', 'edition']);
		const fingerprint = JSON.stringify(group);
		if (states.has(fingerprint)) continue;
		states.add(fingerprint);
		if (path.length === depth) continue;
		for (const [action, next] of actions(group)) {
			queue.push({ group: next, path: [...path, action] });
		}
	}
	console.log(
		`Panel assignments hold to depth ${depth} (${states.size} states, ${paths} paths).`
	);
});
