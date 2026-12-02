export function fieldsAt(group, location, panelId = null) {
	return group.controls.filter(
		(field) =>
			field.location === location &&
			(field.field_group_panel_id ?? null) === panelId
	);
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
