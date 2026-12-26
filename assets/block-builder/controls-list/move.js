import getControlTypeData from '../../utils/get-control-type-data';
import { isTypeDisabled } from '../boxes/controls/control-types';

const INDENT = 24;

export function isPanelStart({ type, endpoint }) {
	return type === 'panel' && endpoint !== 'true';
}

/**
 * Where a dragged control lands.
 *
 * @param {Object}   event             Event of dnd-kit.
 * @param {Object}   list              State of the list.
 * @param {Object}   list.controls     Controls of the block.
 * @param {Array}    list.groups       Groups with their visible rows.
 * @param {Function} list.isOpen       Whether a control is a repeater with its rows shown.
 * @param {boolean}  list.isRTL        Whether the list is mirrored.
 * @param {Function} list.isAllowed    Whether a control can move to a group.
 *
 * @return {Object|null} The row or the group `after` which it lands, the `parent` repeater, the
 *                       `group`, the `position` for a screen reader and whether it `isSame` place.
 */
export function getDropTarget(
	{ active, over, delta, activatorEvent },
	{ controls, groups, isOpen, isRTL, isAllowed }
) {
	const dragged = controls[active.id];
	if (!over || !dragged) return null;

	const rows = groups.flatMap((group) => [
		{ id: `group:${group.key}`, group },
		...group.rows.map((row) => ({ ...row, group })),
	]);
	const from = rows.findIndex(({ id }) => id === active.id);
	const rest = rows.filter(({ id }) => id !== active.id);
	const own = dragged.child_of || '';
	// Nothing stands above the first group.
	let index = Math.max(
		rows.findIndex(({ id }) => id === over.id),
		1
	);
	let parent = '';

	if (isPanelStart(dragged)) {
		// It would split the panel it lands in, so it goes after that panel.
		while (rest[index]?.isInPanel || rest[index]?.isChild) index++;
	} else if (getControlTypeData(dragged.type).restrictions.as_child) {
		const above = rest[index - 1].id;
		const repeater = isOpen(above)
			? above
			: controls[above]?.child_of || '';
		const isBetweenChildren =
			repeater && controls[rest[index]?.id]?.child_of === repeater;
		// The keys choose a row, the pointer also chooses the level.
		const isNested =
			activatorEvent.type === 'keydown'
				? over.id === repeater ||
					controls[over.id]?.child_of === repeater
				: delta.x * (isRTL ? -1 : 1) + (own ? INDENT : 0) > INDENT / 2;
		if (repeater && (isBetweenChildren || isNested)) parent = repeater;
	} else {
		while (rest[index]?.isChild) index++;
	}

	const { id: after, group } = rest[index - 1];
	const fromGroup = own ? null : rows[from].group;
	const isRefused = parent
		? parent !== own &&
			isTypeDisabled(
				getControlTypeData(dragged.type),
				{ child_of: parent, placement: controls[parent].placement },
				{ controls: { [parent]: controls[parent] } }
			)
		: group !== fromGroup && !isAllowed(active.id, group);
	if (isRefused) return null;

	return {
		after,
		parent,
		group,
		position:
			rest
				.slice(0, index)
				.filter(
					(row) =>
						row.group === group &&
						controls[row.id] &&
						(controls[row.id].child_of || '') === parent
				).length + 1,
		isSame: from === index && own === parent,
	};
}

/**
 * Moves a control and leaves the others in their order, because one that shows in both places has
 * its position in the inspector too.
 *
 * @param {Object} controls     Controls of the block.
 * @param {string} id           Id of the control.
 * @param {Array}  panelContent Ids of the controls that move with it.
 * @param {Object} target       Result of `getDropTarget`.
 *
 * @return {Object} Controls.
 */
export function moveControl(controls, id, panelContent, target) {
	const { after, parent, group } = target;
	const moved = [id, ...panelContent];
	const rest = Object.keys(controls).filter((key) => !moved.includes(key));
	const isInPlace = (key) => {
		const control = controls[key];
		if (parent) return control.child_of === parent;
		return group.rows.some((row) => row.id === key && !row.isChild);
	};

	const isFirst = after === parent || !controls[after];
	const sibling = parent ? after : controls[after]?.child_of || after;
	let index = isFirst ? rest.findIndex(isInPlace) : rest.indexOf(sibling) + 1;
	if (index === -1) index = parent ? rest.indexOf(parent) + 1 : rest.length;
	while (!parent && controls[rest[index]]?.child_of === sibling) index++;

	let place = {};
	if (parent && parent !== controls[id].child_of) {
		place = {
			child_of: parent,
			placement: controls[parent].placement,
			group: 'default',
		};
	} else if (!parent && !isInPlace(id)) {
		place = { child_of: '', ...group.data };
	}

	// A control of a panel that shows in both places keeps both.
	const getPlace = (key) => {
		if (key === id || controls[key].placement !== 'both') return place;
		if (place.placement === 'inspector') return { group: place.group };
		return place.placement === 'content' ? {} : place;
	};

	const order = [...rest.slice(0, index), ...moved, ...rest.slice(index)];
	return Object.fromEntries(
		order.map((key) => [
			key,
			moved.includes(key)
				? { ...controls[key], ...getPlace(key) }
				: controls[key],
		])
	);
}
