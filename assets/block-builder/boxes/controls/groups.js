import { __ } from '@wordpress/i18n';
import getControlTypeData from '../../../utils/get-control-type-data';

/**
 * Places where authors meet a control, in the order of the list of controls. The groups of the
 * inspector are named as WordPress names its tabs and panels. An `isRare` one is not offered until
 * it has a control.
 */
export const CONTROL_GROUPS = [
	{
		key: 'content-controls',
		title: __('Content controls', 'lazy-blocks'),
		help: __('Authors fill it in inside the block.', 'lazy-blocks'),
		data: { placement: 'content', group: 'default' },
		isRare: true,
	},
	{
		key: 'settings',
		title: __('Settings', 'lazy-blocks'),
		data: { placement: 'inspector', group: 'default' },
	},
	{
		key: 'styles',
		title: __('Styles', 'lazy-blocks'),
		data: { placement: 'inspector', group: 'styles' },
	},
	{
		key: 'advanced',
		title: __('Advanced', 'lazy-blocks'),
		data: { placement: 'inspector', group: 'advanced' },
	},
	{
		key: 'content',
		title: __('Content tab', 'lazy-blocks'),
		data: { placement: 'inspector', group: 'content' },
		isRare: true,
	},
	{
		key: 'list',
		title: __('List view tab', 'lazy-blocks'),
		data: { placement: 'inspector', group: 'list' },
		isRare: true,
	},
	{
		key: 'hidden',
		title: __('Hidden', 'lazy-blocks'),
		help: __(
			'Authors do not see it. Code can still read it.',
			'lazy-blocks'
		),
		data: { placement: 'nowhere' },
		isRare: true,
	},
];

export function getInspectorGroup({ group }) {
	return !group || group === 'default' ? 'settings' : group;
}

/**
 * Group of the list a control stands in. One that shows in both places stands in the content.
 *
 * @param {Object} control Control data.
 *
 * @return {Object} Group.
 */
export function getControlGroup(control) {
	let key = 'content-controls';
	if (control.placement === 'nowhere') key = 'hidden';
	if (control.placement === 'inspector') key = getInspectorGroup(control);
	return (
		CONTROL_GROUPS.find((group) => group.key === key) ||
		CONTROL_GROUPS.find((group) => group.key === 'settings')
	);
}

/**
 * Whether a control can move to a group.
 *
 * @param {Object} control Control data.
 * @param {Object} group   Group.
 *
 * @return {boolean} True when its type allows the place.
 */
export function isGroupAllowed(control, group) {
	const { placement_settings: places, group_settings: hasGroups } =
		getControlTypeData(control.type).restrictions;
	const { placement, group: inspectorGroup } = group.data;

	if (!places?.length) return false;
	if (placement === 'nowhere') return true;
	return (
		places.includes(placement) &&
		(!inspectorGroup || inspectorGroup === 'default' || hasGroups !== false)
	);
}
