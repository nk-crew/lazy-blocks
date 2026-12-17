/**
 * WordPress dependencies.
 */
import { Button, Dropdown } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';
import '../../../components/add-button/editor.scss';
/**
 * Internal dependencies.
 */
import { plus } from '../../../components/wordpress-icons';
import InspectorPopover from '../../block/inspector-popover';
import { getNewControlData, markNewControl } from './control-types';
import ControlTypePicker from './type-picker';

/**
 * Returns a function that adds a control of a type, selects it and moves the
 * focus to its label in the Control tab.
 *
 * @return {Function} Callback taking the type name and extra control data.
 */
export function useAddControl() {
	const controls = useSelect(
		(select) =>
			select('lazy-blocks/block-data').getBlockData()?.controls || {},
		[]
	);
	const { addControl } = useDispatch('lazy-blocks/block-data');
	const { getSelectedControlId } = useSelect(
		(select) => select('lazy-blocks/block-data'),
		[]
	);

	return (type, extra) => {
		// The reducer selects the new control, which opens the Control tab.
		addControl(getNewControlData(type, controls, extra));
		markNewControl(getSelectedControlId());

		setTimeout(focusControlLabel);
	};
}

export function focusControlLabel() {
	const label = document.getElementById('lazyblocks-settings-row-label');
	if (!label?.isContentEditable) return;
	label.focus({ preventScroll: true });
	const range = document.createRange();
	range.selectNodeContents(label);
	const selection = document.getSelection();
	selection.removeAllRanges();
	selection.addRange(range);
}

/**
 * "Add control" button with the control type picker, a black "+" like the
 * block appender of the editor.
 *
 * @param {Object} props
 * @param {string} props.placement Placement of the new control.
 * @param {string} props.childOf   Parent repeater id for child controls.
 * @param {string} props.label     Button label.
 */
export default function AddControl(props) {
	const addControl = useAddControl();
	return <ControlAppender {...props} onAdd={addControl} />;
}

export function ControlAppender({
	placement = 'content',
	group,
	fieldGroup,
	onAdd,
	types,
	extraTypes,
	childOf = '',
	label = fieldGroup
		? __('Add field', 'lazy-blocks')
		: group === 'advanced'
			? __('Add advanced control', 'lazy-blocks')
			: __('Add control', 'lazy-blocks'),
}) {
	const inInspector = fieldGroup || placement === 'inspector';

	function renderPicker(onClose) {
		return (
			<ControlTypePicker
				data={{
					placement: fieldGroup ? '' : placement,
					child_of: childOf,
				}}
				allowedTypes={types}
				extraTypes={extraTypes}
				onPick={(type) => {
					onClose();
					onAdd(type, {
						placement,
						...(group ? { group } : {}),
						child_of: childOf,
					});
				}}
			/>
		);
	}

	const pickerClass =
		'lzb-control-type-picker-popover block-editor-inserter__popover is-quick';
	if (inInspector) {
		return (
			<InspectorPopover
				className="lzb-block-builder-controls-add lzb-inspector-controls-add"
				contentClassName={pickerClass}
				toggleClassName="lzb-add-button lzb-block-builder-inspector-appender"
				buttonText={label}
				label={label}
			>
				{renderPicker}
			</InspectorPopover>
		);
	}

	return (
		<Dropdown
			className="lzb-block-builder-controls-add"
			contentClassName={pickerClass}
			popoverProps={{ placement: 'bottom-start' }}
			renderToggle={({ isOpen, onToggle }) => (
				<Button
					className="lzb-block-builder-controls-item-appender"
					icon={plus}
					label={label}
					showTooltip
					onClick={onToggle}
					aria-expanded={isOpen}
					aria-haspopup="dialog"
				/>
			)}
			renderContent={({ onClose }) => renderPicker(onClose)}
		/>
	);
}

/**
 * Placeholder of an empty controls list.
 *
 * @param {Object} props
 * @param {string} props.placement Placement of the list.
 */
export function ControlsEmptyState({ placement, group }) {
	return (
		<div className="lzb-block-builder-controls-empty">
			<AddControl placement={placement} group={group} />
		</div>
	);
}
