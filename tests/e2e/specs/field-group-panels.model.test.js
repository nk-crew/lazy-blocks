import { expect, test } from '@playwright/test';
import {
	addPanel,
	adoptLegacy,
	fieldsAt,
	moveField,
	movePanel,
	panelLocations,
	placePanel,
	removePanel,
} from '../../../assets/field-groups/panels.mjs';

const original = {
	panels: [
		{ id: 'notes', location: 'document' },
		{ id: 'reference', location: 'sidebar' },
		{ id: 'details', location: 'sidebar', parent: 'reference' },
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
		...group.panels.flatMap((panel) =>
			panelLocations.map((location) => [
				`Place ${panel.id} in ${location}`,
				{ ...group, ...placePanel(group, panel.id, location) },
			])
		),
		...group.panels.flatMap((panel) =>
			original.panels.map((parent) => [
				`Place ${panel.id} inside ${parent.id}`,
				{
					...group,
					...placePanel(group, panel.id, 'sidebar', parent.id),
				},
			])
		),
		...group.panels.flatMap((panel) =>
			[-1, 1].map((offset) => [
				`Move ${panel.id} by ${offset}`,
				{ ...group, panels: movePanel(group, panel.id, offset) },
			])
		),
	];
}

test('moving controls and removing empty panels preserves each field and its destination', () => {
	const depth = 4;
	const states = new Set();
	const queue = [{ group: original, path: [] }];
	let paths = 0;

	for (const { group, path } of queue) {
		paths++;
		const fingerprint = JSON.stringify(group);
		if (states.has(fingerprint)) continue;
		states.add(fingerprint);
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
		for (const panel of group.panels.filter(({ parent }) => parent)) {
			const parent = group.panels.find(({ id }) => id === panel.parent);
			expect(
				[panel.location, parent?.location, parent?.parent],
				path.join(' → ')
			).toEqual(['sidebar', 'sidebar', undefined]);
		}
		for (const field of group.controls) {
			const panel = group.panels.find(
				({ id }) => id === field.field_group_panel_id
			);
			if (field.field_group_panel_id) {
				expect(panel?.location, path.join(' → ')).toBe(field.location);
			}
		}
		if (path.length === depth) continue;
		for (const [action, next] of actions(group)) {
			queue.push({ group: next, path: [...path, action] });
		}
	}
	console.log(
		`Panel assignments hold to depth ${depth} (${states.size} states, ${paths} paths).`
	);
});

test('a legacy panel becomes the first stored panel of its placement', () => {
	const group = {
		panels: [
			{ id: 'notes', location: 'sidebar' },
			{ id: 'identifiers', location: 'document' },
		],
		controls: [
			{ id: 'isbn', location: 'document' },
			{
				id: 'series',
				location: 'document',
				field_group_panel_id: 'identifiers',
			},
			{ id: 'audience', location: 'sidebar' },
		],
	};
	const adopted = adoptLegacy(group, { id: 'book', location: 'document' });

	expect(adopted.panels.map(({ id }) => id)).toEqual([
		'notes',
		'book',
		'identifiers',
	]);
	expect(
		adopted.controls.map(({ id, field_group_panel_id }) => [
			id,
			field_group_panel_id,
		])
	).toEqual([
		['isbn', 'book'],
		['series', 'identifiers'],
		['audience', undefined],
	]);
	expect(
		addPanel(group, { id: 'after', location: 'sidebar' }, 'notes').map(
			({ id }) => id
		)
	).toEqual(['notes', 'after', 'identifiers']);
	expect(
		addPanel(group, { id: 'first', location: 'pre_publish' }).map(
			({ id }) => id
		)
	).toEqual(['notes', 'identifiers', 'first']);
});
