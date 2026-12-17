/**
 * WordPress dependencies.
 */
import {
	Button,
	DatePicker,
	Dropdown,
	TimePicker,
} from '@wordpress/components';
import { dateI18n, getSettings } from '@wordpress/date';
import { __ } from '@wordpress/i18n';
/**
 * External dependencies.
 */
import classnames from 'classnames/dedupe';

/**
 * Internal dependencies.
 */
import { besideSidebar } from '../../assets/components/popover-props';

const currentTimezone =
	typeof Intl !== 'undefined'
		? Intl.DateTimeFormat().resolvedOptions().timeZone
		: 0;

function getFormat(mode) {
	const { formats } = getSettings();

	if (!/time/.test(mode)) return formats.date || 'F j, Y';
	if (!/date/.test(mode)) return formats.time || 'g:i a';
	return formats.datetime || 'F j, Y g:i a';
}

/**
 * Show a saved value in the format of the site.
 *
 * @param {string} value Saved value.
 * @param {string} mode  `date`, `time` or `date_time`.
 */
export function formatDateTime(value, mode) {
	return dateI18n(getFormat(mode), value, currentTimezone);
}

/**
 * Button that shows the date and opens the date and time pickers of WordPress.
 *
 * @param {Object}   props          Component props.
 * @param {Object}   props.field    Props that `BaseControl` gives to a single field.
 * @param {string}   props.value    Saved value.
 * @param {string}   props.mode     `date`, `time` or `date_time`.
 * @param {Function} props.onChange Called with the new value, or `null`.
 */
export default function DateTimeControl({ field = {}, value, mode, onChange }) {
	const allowTimePicker = /time/.test(mode);
	const allowDatePicker = /date/.test(mode);
	const settings = getSettings();

	// To know if the current timezone is a 12 hour time with look for an "a" in the time format.
	// We also make sure this a is not escaped by a "/".
	const is12Hour = /a(?!\\)/i.test(
		settings.formats.time
			.toLowerCase() // Test only the lower case a
			.replace(/\\\\/g, '') // Replace "//" with empty strings
			.split('')
			.reverse()
			.join('') // Reverse the string and test for "a" not followed by a slash
	);

	// Date.
	let buttonLabel = __('Select date', 'lazy-blocks');

	// Date + Time.
	if (allowTimePicker && allowDatePicker) {
		buttonLabel = __('Select date and time', 'lazy-blocks');

		// Time.
	} else if (allowTimePicker) {
		buttonLabel = __('Select time', 'lazy-blocks');
	}

	const formattedDate = value ? formatDateTime(value, mode) : buttonLabel;

	return (
		<Dropdown
			popoverProps={besideSidebar}
			renderToggle={({ isOpen, onToggle }) => (
				<Button
					variant="tertiary"
					aria-expanded={isOpen}
					onClick={onToggle}
					className="lzb-date-time-picker-toggle"
					{...field}
					aria-labelledby={
						field['aria-labelledby'] &&
						`${field['aria-labelledby']} ${field.id}`
					}
				>
					{allowDatePicker ? (
						<svg
							xmlns="http://www.w3.org/2000/svg"
							height="24"
							viewBox="0 0 24 24"
							width="24"
						>
							<path d="M0 0h24v24H0V0z" fill="none" />
							<path d="M7 11h2v2H7v-2zm14-5v14c0 1.1-.9 2-2 2H5c-1.11 0-2-.9-2-2l.01-14c0-1.1.88-2 1.99-2h1V2h2v2h8V2h2v2h1c1.1 0 2 .9 2 2zM5 8h14V6H5v2zm14 12V10H5v10h14zm-4-7h2v-2h-2v2zm-4 0h2v-2h-2v2z" />
						</svg>
					) : (
						<svg
							xmlns="http://www.w3.org/2000/svg"
							enableBackground="new 0 0 24 24"
							height="24"
							viewBox="0 0 24 24"
							width="24"
						>
							<g>
								<rect
									fill="none"
									height="24"
									width="24"
									x="0"
								/>
							</g>
							<g>
								<g>
									<path d="M12,2C6.5,2,2,6.5,2,12s4.5,10,10,10s10-4.5,10-10S17.5,2,12,2z M12,20c-4.41,0-8-3.59-8-8s3.59-8,8-8s8,3.59,8,8 S16.41,20,12,20z M12.5,7H11v6l5.2,3.2l0.8-1.3l-4.5-2.7V7z" />
								</g>
							</g>
						</svg>
					)}

					{formattedDate}
				</Button>
			)}
			renderContent={() => (
				<div
					className={classnames(
						'components-datetime',
						'lzb-gutenberg-date-time-picker',
						allowTimePicker
							? 'lzb-gutenberg-date-time-picker-allowed-time'
							: '',
						allowDatePicker
							? 'lzb-gutenberg-date-time-picker-allowed-date'
							: ''
					)}
				>
					<TimePicker
						currentTime={value}
						onChange={onChange}
						is12Hour={is12Hour}
					/>
					{allowDatePicker ? (
						<DatePicker
							currentDate={value}
							onChange={onChange}
							onMonthPreviewed={() => {}}
						/>
					) : (
						''
					)}
					{value ? (
						<div className="lzb-date-time-picker-reset">
							<Button
								variant="tertiary"
								onClick={() => {
									onChange(null);
								}}
							>
								{__('Reset', 'lazy-blocks')}
							</Button>
						</div>
					) : (
						''
					)}
				</div>
			)}
		/>
	);
}
