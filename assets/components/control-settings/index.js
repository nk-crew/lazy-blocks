/**
 * Settings that several control types share in the builders.
 */
import {
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { __, _n, sprintf } from '@wordpress/i18n';
import Choices from '../choices';
import OptionalSetting from '../control-option';
import SettingRow from '../setting-row';

export function PlaceholderSetting({ data, updateData }) {
	const label = __('Placeholder', 'lazy-blocks');

	return (
		<OptionalSetting
			data={data}
			updateData={updateData}
			label={label}
			initial={{ placeholder: '' }}
		>
			<TextControl
				label={label}
				value={data.placeholder}
				onChange={(placeholder) => updateData({ placeholder })}
			/>
		</OptionalSetting>
	);
}

export function CharacterLimitSetting({ data, updateData }) {
	const label = __('Character limit', 'lazy-blocks');

	return (
		<OptionalSetting
			data={data}
			updateData={updateData}
			label={label}
			initial={{ characters_limit: '' }}
		>
			<TextControl
				label={label}
				help={__('Leave blank for no character limit.', 'lazy-blocks')}
				value={
					data.characters_limit
						? parseInt(data.characters_limit, 10)
						: ''
				}
				type="number"
				min={0}
				max={524288}
				onChange={(value) =>
					updateData({ characters_limit: `${value}` })
				}
			/>
		</OptionalSetting>
	);
}

/**
 * Limit or step of a number.
 *
 * @param {Object}   props            Component props.
 * @param {string}   props.name       Setting key: `min`, `max` or `step`.
 * @param {boolean}  props.isOptional Whether the setting can be hidden in the panel menu.
 * @param {Object}   props.data       Control data.
 * @param {Function} props.updateData Updates the control data.
 */
export function NumberSetting({ name, isOptional = true, data, updateData }) {
	const label = {
		min: __('Minimum value', 'lazy-blocks'),
		max: __('Maximum value', 'lazy-blocks'),
		step: __('Step size', 'lazy-blocks'),
	}[name];

	return (
		<OptionalSetting
			enabled={isOptional}
			data={data}
			updateData={updateData}
			label={label}
			initial={{ [name]: '' }}
		>
			<TextControl
				label={label}
				type="number"
				step={name === 'step' ? undefined : data.step}
				value={data[name]}
				onChange={(value) => updateData({ [name]: value })}
			/>
		</OptionalSetting>
	);
}

/**
 * Switch of a control. An optional one is kept in the panel menu until it is turned on.
 *
 * @param {Object}   props            Component props.
 * @param {string}   props.name       Setting key.
 * @param {string}   props.label      Label.
 * @param {string}   props.help       Help under the label.
 * @param {string}   props.initial    Value of a new control.
 * @param {boolean}  props.isOptional Whether the panel menu can hide it.
 * @param {boolean}  props.isShownByDefault Whether it shows before it is turned on.
 * @param {Object}   props.data       Control data.
 * @param {Function} props.updateData Updates the control data.
 */
export function ToggleSetting({
	name,
	label,
	help,
	initial = 'false',
	isOptional = true,
	isShownByDefault = false,
	data,
	updateData,
}) {
	return (
		<OptionalSetting
			enabled={isOptional}
			isShownByDefault={isShownByDefault}
			onSelect={
				initial === 'true'
					? undefined
					: () => updateData({ [name]: 'true' })
			}
			data={data}
			updateData={updateData}
			label={label}
			initial={{ [name]: initial }}
		>
			<ToggleControl
				label={label}
				help={help}
				checked={data[name] === 'true'}
				onChange={(value) =>
					updateData({ [name]: value ? 'true' : 'false' })
				}
				__nextHasNoMarginBottom
			/>
		</OptionalSetting>
	);
}

export function MultipleSetting(props) {
	return (
		<ToggleSetting
			{...props}
			name="multiple"
			label={__('Multiple', 'lazy-blocks')}
		/>
	);
}

function choicesSummary(data) {
	const choices = Array.isArray(data.choices) ? data.choices : [];
	const values = String(data.default ?? '')
		.split(',')
		.filter(Boolean);
	const defaults = values.map(
		(value) =>
			choices.find((choice) => String(choice.value) === value)?.label ||
			value
	);
	const count = sprintf(
		// translators: %d: number of choices.
		_n('%d choice', '%d choices', choices.length, 'lazy-blocks'),
		choices.length
	);
	return defaults.length ? `${count} · ${defaults.join(', ')}` : count;
}

/**
 * Row that opens the choices of a control.
 *
 * @param {Object}   props            Component props.
 * @param {Object}   props.data       Control data.
 * @param {Function} props.updateData Updates the control data.
 * @param {string}   props.notice     Text in place of choices that cannot be edited now.
 * @param {Object}   props.children   Settings under the choices.
 */
export function ChoicesSetting({ data, updateData, notice, children }) {
	return (
		<SettingRow
			label={__('Choices', 'lazy-blocks')}
			value={choicesSummary(data)}
		>
			{notice ? (
				<p>{notice}</p>
			) : (
				<>
					<Choices
						value={data.choices || []}
						onChange={(choices) => updateData({ choices })}
					/>
					{children}
				</>
			)}
		</SettingRow>
	);
}

export const choiceFormats = [
	{ label: __('Value', 'lazy-blocks'), value: '' },
	{ label: __('Label', 'lazy-blocks'), value: 'label' },
	{ label: __('Both (array)', 'lazy-blocks'), value: 'array' },
];

/**
 * Row that opens the format of the value in the template.
 *
 * @param {Object}   props            Component props.
 * @param {Array}    props.options    Formats with `value` and `label`. The first one has no value.
 * @param {string}   props.name       Setting key.
 * @param {Object}   props.data       Control data.
 * @param {Function} props.updateData Updates the control data.
 * @param {string}   props.notice     Text in place of a format that cannot be changed now.
 */
export function OutputFormatSetting({
	options = choiceFormats,
	name = 'output_format',
	data,
	updateData,
	notice,
}) {
	const label = __('Output format', 'lazy-blocks');
	const value = data[name] || '';

	return (
		<OptionalSetting
			data={data}
			updateData={updateData}
			label={label}
			initial={{ [name]: '' }}
		>
			<SettingRow
				label={label}
				value={
					options.find((option) => option.value === value)?.label ||
					value
				}
			>
				{notice ? (
					<p>{notice}</p>
				) : (
					<SelectControl
						label={label}
						help={__(
							'What the control returns to your block template.',
							'lazy-blocks'
						)}
						value={value}
						options={options}
						onChange={(format) => updateData({ [name]: format })}
						__next40pxDefaultSize
						__nextHasNoMarginBottom
					/>
				)}
			</SettingRow>
		</OptionalSetting>
	);
}
