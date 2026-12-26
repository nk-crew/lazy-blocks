/**
 * WordPress dependencies.
 */
import { CheckboxControl } from '@wordpress/components';
import { useInstanceId } from '@wordpress/compose';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import {
	CONTROL_GROUPS,
	getControlGroup,
	isGroupAllowed,
} from '../../controls/groups';

function Option({ group, name, isChecked, onChange }) {
	const id = `${name}-${group.key}`;

	return (
		<label className="lzb-placement-option" htmlFor={id}>
			<input
				type="radio"
				id={id}
				name={name}
				className="components-radio-control__input"
				checked={isChecked}
				onChange={onChange}
				aria-describedby={group.help ? `${id}-help` : undefined}
			/>
			{group.title}
			{group.help ? (
				<small id={`${id}-help`} aria-hidden="true">
					{group.help}
				</small>
			) : null}
		</label>
	);
}

/**
 * Place of the control, in the words of the list of controls.
 *
 * @param {Object}   props            Component props.
 * @param {Object}   props.data       Control data.
 * @param {Function} props.updateData Updates the control data.
 */
export default function PlacementRow({ data, updateData }) {
	const name = useInstanceId(PlacementRow, 'lzb-placement');
	const current = getControlGroup(data);
	const inspectorGroups = [];
	const otherGroups = [];

	// The current place stays listed even when a restriction excludes it.
	for (const group of CONTROL_GROUPS) {
		if (group !== current && !isGroupAllowed(data, group)) continue;
		(group.data.placement === 'inspector'
			? inspectorGroups
			: otherGroups
		).push(group);
	}

	if (inspectorGroups.length + otherGroups.length < 2) return null;

	const renderOption = (group) => (
		<Option
			key={group.key}
			group={group}
			name={name}
			isChecked={group === current}
			onChange={() => updateData(group.data)}
		/>
	);

	return (
		<>
			<div
				className="lzb-placement"
				role="radiogroup"
				aria-label={__('Placement', 'lazy-blocks')}
			>
				{inspectorGroups.length ? (
					<div className="lzb-placement-group">
						<h3>{__('Inspector', 'lazy-blocks')}</h3>
						{inspectorGroups.map(renderOption)}
					</div>
				) : null}
				<div className="lzb-placement-group">
					<h3>{__('Outside the inspector', 'lazy-blocks')}</h3>
					{otherGroups.map(renderOption)}
				</div>
			</div>
			{current.data.placement === 'content' && inspectorGroups.length ? (
				<div className="lzb-placement-both">
					<CheckboxControl
						label={__('Also show in the inspector', 'lazy-blocks')}
						checked={data.placement === 'both'}
						onChange={(checked) =>
							updateData({
								placement: checked ? 'both' : 'content',
							})
						}
						__nextHasNoMarginBottom
					/>
				</div>
			) : null}
		</>
	);
}
