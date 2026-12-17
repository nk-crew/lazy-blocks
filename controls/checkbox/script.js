/**
 * WordPress dependencies.
 */

import {
	CheckboxControl,
	PanelBody,
	RadioControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import Choices from '../../assets/components/choices';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';
import getCheckedDefault, {
	getCheckedDefaultUpdate,
} from '../../assets/utils/get-checked-default';
import {
	getRemovedChoices,
	getSelectedValues,
	getTextChoices,
} from '../../assets/utils/saved-choices';

/**
 * Control render in editor.
 */
addFilter(
	'lzb.editor.control.checkbox.render',
	'lzb.editor',
	(render, props) => {
		const val = props.getValue();

		// Multiple checkbox.
		if (props.data.multiple === 'true') {
			const choices = getTextChoices(props.data.choices);
			const indexMap = new Map(choices.map(({ value }, i) => [value, i]));
			const selected = getSelectedValues(
				val,
				choices,
				!!props.data.child_of
			);
			const removedChoices = getRemovedChoices(selected, choices);
			const visibleChoices = [...choices, ...removedChoices];
			if (!visibleChoices.length) return null;

			return (
				<BaseControl {...useBlockControlProps(props)}>
					{visibleChoices.map((choice) => (
						<CheckboxControl
							key={choice.value}
							label={choice.label}
							checked={selected.includes(choice.value)}
							onChange={(checked) => {
								const newVal = checked
									? [...new Set([...selected, choice.value])]
									: selected.filter(
											(value) => value !== choice.value
										);

								newVal.sort((a, b) => {
									const indexA = indexMap.get(a) ?? 0;
									const indexB = indexMap.get(b) ?? 0;
									return indexA - indexB;
								});

								props.onChange(newVal);
							}}
						/>
					))}
				</BaseControl>
			);
		}

		return (
			<BaseControl {...useBlockControlProps(props)}>
				<CheckboxControl
					label={props.data.alongside_text}
					checked={!!val}
					onChange={props.onChange}
				/>
			</BaseControl>
		);
	}
);

/**
 * getValue filter in editor.
 * A checked box does not name an option, and a list of options is not a state, so a value saved
 * before the Multiple setting was changed gives the default, as in the template.
 */
addFilter(
	'lzb.editor.control.checkbox.getValue',
	'lzb.editor',
	(value, control) => {
		if (control.multiple === 'true') {
			return typeof value === 'boolean' ? control.default : value;
		}

		return Array.isArray(value) ? getCheckedDefault(control) : value;
	}
);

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
	if (!value || (data.multiple === 'true' && !value.length)) {
		return {
			valid: false,
			message:
				data.type === 'toggle'
					? __('Please turn on this toggle.', 'lazy-blocks')
					: data.multiple === 'true'
						? __(
								'Please select at least one option.',
								'lazy-blocks'
							)
						: __('Please check this box.', 'lazy-blocks'),
		};
	}

	return validationData;
}
addFilter('lzb.editor.control.checkbox.validate', 'lzb.editor', validate);
addFilter('lzb.editor.control.toggle.validate', 'lzb.editor', validate);

/**
 * Control settings render in block builder.
 */
addFilter(
	'lzb.constructor.control.checkbox.settings',
	'lzb.constructor',
	(render, props) => {
		if (props.optionsPanel) return render;
		const { updateData, data } = props;

		return (
			<>
				{data.multiple !== 'true' && (
					<PanelBody>
						<div className="lzb-block-builder-controls-item-settings-choices">
							<div className="lzb-block-builder-controls-item-settings-choices-items">
								<TextControl
									placeholder={__(
										'Alongside text',
										'lazy-blocks'
									)}
									value={data.alongside_text}
									onChange={(value) =>
										updateData({
											alongside_text: value,
										})
									}
								/>
							</div>
							<div>
								<CheckboxControl
									id="lazyblocks-control-checkbox-checked"
									label={
										getCheckedDefault(data)
											? __(
													'Checked by default',
													'lazy-blocks'
												)
											: __(
													'Unchecked by default',
													'lazy-blocks'
												)
									}
									checked={getCheckedDefault(data)}
									onChange={(value) =>
										updateData(
											getCheckedDefaultUpdate(data, value)
										)
									}
								/>
							</div>
						</div>
					</PanelBody>
				)}
				<PanelBody>
					<ToggleControl
						label={__('Multiple', 'lazy-blocks')}
						help={__(
							'Allows you to select multiple values',
							'lazy-blocks'
						)}
						checked={data.multiple === 'true'}
						onChange={(value) =>
							updateData({
								multiple: value ? 'true' : 'false',
							})
						}
						__nextHasNoMarginBottom
					/>
				</PanelBody>
				{data.multiple === 'true' && (
					<>
						<PanelBody>
							<Choices
								value={data.choices}
								onChange={(val) => updateData({ choices: val })}
							/>
						</PanelBody>
						<PanelBody>
							<BaseControl
								id="lzb-control-select-output-format"
								label={__('Output format', 'lazy-blocks')}
								help={__(
									'Choose what the control returns to your block template.',
									'lazy-blocks'
								)}
							>
								<RadioControl
									options={[
										{
											label: __('Value', 'lazy-blocks'),
											value: '',
										},
										{
											label: __('Label', 'lazy-blocks'),
											value: 'label',
										},
										{
											label: __(
												'Both (array)',
												'lazy-blocks'
											),
											value: 'array',
										},
									]}
									selected={data.output_format || ''}
									onChange={(value) =>
										updateData({ output_format: value })
									}
								/>
							</BaseControl>
						</PanelBody>
					</>
				)}
			</>
		);
	}
);
