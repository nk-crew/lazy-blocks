export function fieldsAt(group, location, panelId = null) {
	return group.controls.filter(
		(field) =>
			field.location === location && (field.panel_id ?? null) === panelId
	);
}

export function moveField(group, id, location, panelId = null) {
	const field = group.controls.find((control) => control.id === id);
	if (
		!field ||
		(field.location === location && (field.panel_id ?? null) === panelId)
	) {
		return group.controls;
	}

	const moved = { ...field, location };
	if (panelId === null) delete moved.panel_id;
	else moved.panel_id = panelId;

	return [...group.controls.filter((control) => control.id !== id), moved];
}

export function removePanel(group, id) {
	if (group.controls.some((field) => field.panel_id === id))
		return group.panels;
	return group.panels.filter((panel) => panel.id !== id);
}

export function authorPanelName(groupId, panelId) {
	return panelId ? `group-${groupId}/panel-${panelId}` : `group-${groupId}`;
}

export function canPlace(field, location, catalog) {
	return (
		catalog[field.type]?.includes(location) &&
		(location !== 'summary' || field.multiple !== 'true')
	);
}
