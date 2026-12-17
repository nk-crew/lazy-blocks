/**
 * WordPress dependencies.
 */

import { PanelBody, TextareaControl, TextControl } from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import ColorControl from '../../../../../controls/color/color-control';
import DateTimeControl from '../../../../../controls/date_time/date-time-control';
import BaseControl from '../../../../components/base-control';

// Template code may rely on a color variable, or on a time without a date. The
// pickers read neither, so such a value keeps its text field.
const pickerReads = {
	color: (value) => /^(#|rgb|hsl)/i.test(value),
	date_time: (value) => !Number.isNaN(new Date(value).getTime()),
};

function DefaultField({ updateData, data }) {
	const label = __('Default value', 'lazy-blocks');
	const help = data.child_of
		? __('Used when adding a repeater row.', 'lazy-blocks')
		: __(
				'Used when no value has been saved for this control.',
				'lazy-blocks'
			);
	const update = (value) => updateData({ default: value ?? '' });

	const [hasPicker] = useState(
		() =>
			pickerReads[data.type] &&
			(!data.default || pickerReads[data.type](data.default))
	);

	if (hasPicker) {
		return (
			<PanelBody>
				<BaseControl label={label} help={help}>
					{(field) =>
						data.type === 'color' ? (
							<ColorControl
								field={field}
								alpha={data.alpha === 'true'}
								palette={data.palette === 'true'}
								value={data.default}
								onChange={update}
							/>
						) : (
							<DateTimeControl
								field={field}
								mode={data.date_time_picker}
								value={data.default}
								onChange={update}
							/>
						)
					}
				</BaseControl>
			</PanelBody>
		);
	}

	const Field = [
		'classic_editor',
		'code_editor',
		'rich_text',
		'textarea',
	].includes(data.type)
		? TextareaControl
		: TextControl;

	return (
		<PanelBody>
			<Field
				label={label}
				help={help}
				value={data.default}
				onChange={update}
				__next40pxDefaultSize
				__nextHasNoMarginBottom
			/>
		</PanelBody>
	);
}

export default function DefaultRow(props) {
	return <DefaultField key={props.data.type} {...props} />;
}
