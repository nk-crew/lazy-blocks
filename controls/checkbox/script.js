/**
 * WordPress dependencies.
 */

import { CheckboxControl, VisuallyHidden } from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import CheckboxList from '../../assets/components/checkbox-list';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';
import getCheckedDefault from '../../assets/utils/get-checked-default';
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
					<CheckboxList
						options={visibleChoices}
						selected={selected}
						onChange={(values) =>
							props.onChange(
								values.sort(
									(a, b) =>
										(indexMap.get(a) ?? 0) -
										(indexMap.get(b) ?? 0)
								)
							)
						}
					/>
				</BaseControl>
			);
		}

		return (
			<BaseControl {...useBlockControlProps(props)}>
				<CheckboxControl
					label={
						props.data.alongside_text || (
							<VisuallyHidden>{props.data.label}</VisuallyHidden>
						)
					}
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
