export const panelLocations = [
	'document',
	'sidebar',
	'pre_publish',
	'post_publish',
];

export function fieldsAt(group, location, panelId = null) {
	return group.controls.filter(
		(field) =>
			field.location === location &&
			(field.field_group_panel_id ?? null) === panelId
	);
}

export function panelsAt(group, location) {
	return (group.panels || []).filter((panel) => panel.location === location);
}

export function moveField(group, id, location, panelId = null) {
	const field = group.controls.find((control) => control.id === id);
	if (
		!field ||
		(panelId !== null &&
			!group.panels?.some(
				(panel) => panel.id === panelId && panel.location === location
			)) ||
		(field.location === location &&
			(field.field_group_panel_id ?? null) === panelId)
	) {
		return group.controls;
	}

	const moved = { ...field, location };
	if (panelId === null) delete moved.field_group_panel_id;
	else moved.field_group_panel_id = panelId;

	return group.controls.map((control) =>
		control.id === id ? moved : control
	);
}

export function addPanel(group, panel, afterId = null) {
	const panels = group.panels || [];
	let index = panels.findIndex(({ id }) => id === afterId);
	if (index >= 0) index += 1;
	else if (afterId === null) {
		index = panels.findIndex(({ location }) => location === panel.location);
	}
	return index < 0
		? [...panels, panel]
		: [...panels.slice(0, index), panel, ...panels.slice(index)];
}

// Gives the controls of a group-titled legacy panel a panel of their own.
export function adoptLegacy(group, panel) {
	return {
		panels: addPanel(group, panel),
		controls: group.controls.map((field) =>
			field.location === panel.location && !field.field_group_panel_id
				? { ...field, field_group_panel_id: panel.id }
				: field
		),
	};
}

export function newPanelTitle(group, label) {
	const titles = (group.panels || []).map(({ title }) => title);
	let title = label;
	for (let i = 2; titles.includes(title); i++) title = `${label} ${i}`;
	return title;
}

export function placePanel(group, id, location) {
	const panel = group.panels?.find((item) => item.id === id);
	if (!panel || panel.location === location) return {};
	return {
		panels: group.panels.map((item) =>
			item.id === id ? { ...item, location } : item
		),
		controls: group.controls.map((field) =>
			field.field_group_panel_id === id ? { ...field, location } : field
		),
	};
}

export function removePanel(group, id) {
	if (group.controls.some((field) => field.field_group_panel_id === id))
		return group.panels;
	return group.panels?.filter((panel) => panel.id !== id);
}

export function authorPanelName(groupId, panelId) {
	return panelId ? `group-${groupId}/panel-${panelId}` : `group-${groupId}`;
}

export function canPlace(field, location, catalog) {
	const placements =
		Object.hasOwn(catalog, field.type) && catalog[field.type];
	return placements
		? placements.includes(location) &&
				(location !== 'summary' || field.multiple !== 'true')
		: field.location === location;
}
