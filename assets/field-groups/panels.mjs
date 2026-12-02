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

// Panels of a placement. In the sidebar placement a panel without a parent is
// a plugin sidebar, and a panel with a parent sits inside that sidebar.
export function panelsAt(group, location, parent = null) {
	return (group.panels || []).filter(
		(panel) =>
			panel.location === location && (panel.parent ?? null) === parent
	);
}

export function childPanels(group, id) {
	return (group.panels || []).filter((panel) => panel.parent === id);
}

function isSidebar(group, id) {
	return (group.panels || []).some(
		(panel) =>
			panel.id === id && panel.location === 'sidebar' && !panel.parent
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

function sameContainer(a, b) {
	return (
		a.location === b.location && (a.parent ?? null) === (b.parent ?? null)
	);
}

export function addPanel(group, panel, afterId = null) {
	const panels = group.panels || [];
	let index = panels.findIndex(({ id }) => id === afterId);
	if (index >= 0) index += 1;
	else if (afterId === null) {
		index = panels.findIndex((item) => sameContainer(item, panel));
	}
	return index < 0
		? [...panels, panel]
		: [...panels.slice(0, index), panel, ...panels.slice(index)];
}

// Adds a panel after the last panel of its container.
export function appendPanel(group, panel) {
	const panels = group.panels || [];
	const last = panels.findLastIndex((item) => sameContainer(item, panel));
	return last < 0
		? [...panels, panel]
		: [...panels.slice(0, last + 1), panel, ...panels.slice(last + 1)];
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

// Moves a panel to another placement, or into a plugin sidebar as `parent`.
// A sidebar that holds panels stays a sidebar.
export function placePanel(group, id, location, parent = null) {
	const panel = group.panels?.find((item) => item.id === id);
	if (
		!panel ||
		(panel.location === location && (panel.parent ?? null) === parent) ||
		childPanels(group, id).length ||
		(parent !== null &&
			(location !== 'sidebar' ||
				parent === id ||
				!isSidebar(group, parent)))
	) {
		return {};
	}
	const moved = { ...panel, location };
	if (parent === null) delete moved.parent;
	else moved.parent = parent;
	return {
		panels: appendPanel(
			{ panels: group.panels.filter((item) => item.id !== id) },
			moved
		),
		controls: group.controls.map((field) =>
			field.field_group_panel_id === id ? { ...field, location } : field
		),
	};
}

// Swaps a panel with its neighbour in the same container.
export function movePanel(group, id, offset) {
	const panels = group.panels || [];
	const panel = panels.find((item) => item.id === id);
	if (!panel) return panels;
	const siblings = panels.filter((item) => sameContainer(item, panel));
	const target = siblings[siblings.indexOf(panel) + offset];
	if (!target) return panels;
	return panels.map((item) => {
		if (item === panel) return target;
		return item === target ? panel : item;
	});
}

export function removePanel(group, id) {
	if (
		group.controls.some((field) => field.field_group_panel_id === id) ||
		childPanels(group, id).length
	)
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
