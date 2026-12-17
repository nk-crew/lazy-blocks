/**
 * WordPress dependencies.
 */
import { useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import SettingRow from '../../../../components/setting-row';
import getControlTypeData from '../../../../utils/get-control-type-data';
import ControlTypePicker from '../../controls/type-picker';

/**
 * Type of the selected control, with the picker that changes it.
 *
 * @param {Object} props
 */
export default function TypeRow(props) {
	const { updateData, data, allowedTypes } = props;
	const { type = '' } = data;

	const parentLabel = useSelect(
		(select) => {
			if (!data.child_of) {
				return '';
			}

			const parent = select('lazy-blocks/block-data').getBlockData()
				?.controls?.[data.child_of];

			return parent?.label || '';
		},
		[data.child_of]
	);

	const controlTypeData = getControlTypeData(type);

	let text = controlTypeData.label;
	if (parentLabel) {
		text = sprintf(
			// translators: 1: control type, 2: parent repeater label.
			__('%1$s in %2$s', 'lazy-blocks'),
			controlTypeData.label,
			parentLabel
		);
	}

	return (
		<SettingRow
			label={__('Type', 'lazy-blocks')}
			value={text}
			contentClass="lzb-hybrid-type-menu lzb-control-type-picker-popover block-editor-inserter__popover is-quick"
		>
			{(onClose) => (
				<ControlTypePicker
					allowedTypes={allowedTypes}
					data={data}
					current={type}
					onPick={(newType) => {
						updateData({ type: newType });
						onClose();
					}}
				/>
			)}
		</SettingRow>
	);
}
