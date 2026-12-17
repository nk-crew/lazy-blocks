/**
 * External dependencies
 */

import {
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalToggleGroupControl,
	// eslint-disable-next-line @wordpress/no-unsafe-wp-apis
	__experimentalToggleGroupControlOption,
	PanelBody,
	ToggleGroupControl as StableToggleGroupControl,
	ToggleGroupControlOption as StableToggleGroupControlOption,
} from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';
/**
 * WordPress dependencies.
 */
import { __ } from '@wordpress/i18n';

const ToggleGroupControl =
	StableToggleGroupControl || __experimentalToggleGroupControl;
const ToggleGroupControlOption =
	StableToggleGroupControlOption || __experimentalToggleGroupControlOption;

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';
import DateTimeControl, { formatDateTime } from './date-time-control';

/**
 * Required check.
 *
 * @param {Object} validationData
 * @param {number} value
 * @param {Object} data
 *
 * @return {Object} validation data.
 */
function validate(validationData, value, data) {
	if (!value) {
		if ('date' === data.date_time_picker) {
			return {
				valid: false,
				message: __('Please select a date.', 'lazy-blocks'),
			};
		} else if ('time' === data.date_time_picker) {
			return {
				valid: false,
				message: __('Please select a time.', 'lazy-blocks'),
			};
		}

		return {
			valid: false,
			message: __('Please select a date and time.', 'lazy-blocks'),
		};
	}

	return validationData;
}
addFilter('lzb.editor.control.date_time.validate', 'lzb.editor', validate);

/**
 * Control render in editor.
 */
addFilter(
	'lzb.editor.control.date_time.render',
	'lzb.editor',
	(render, props) => (
		<BaseControl {...useBlockControlProps(props)}>
			{(field) => (
				<DateTimeControl
					field={field}
					mode={props.data.date_time_picker}
					value={props.getValue()}
					onChange={props.onChange}
				/>
			)}
		</BaseControl>
	)
);

/**
 * Saved value for reading.
 */
addFilter(
	'lzb.editor.control.date_time.renderValue',
	'lzb.editor',
	(render, { value, data }) =>
		value ? formatDateTime(value, data.date_time_picker) : render
);

/**
 * Control settings render in block builder.
 */
addFilter(
	'lzb.constructor.control.date_time.settings',
	'lzb.constructor',
	(render, props) => {
		const { updateData, data } = props;

		const { date_time_picker: dateTimePicker } = data;

		return (
			<PanelBody>
				<ToggleGroupControl
					value={dateTimePicker}
					onChange={(value) => {
						updateData({
							date_time_picker: value,
						});
					}}
					className="lzb-date-time-picker-mode-control"
					isBlock
				>
					<ToggleGroupControlOption
						value="date"
						label={__('Date', 'lazy-blocks')}
					/>
					<ToggleGroupControlOption
						value="date_time"
						label={__('Date & Time', 'lazy-blocks')}
					/>
					<ToggleGroupControlOption
						value="time"
						label={__('Time', 'lazy-blocks')}
					/>
				</ToggleGroupControl>
			</PanelBody>
		);
	}
);
