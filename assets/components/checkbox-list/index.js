import './editor.scss';

import { CheckboxControl } from '@wordpress/components';

/**
 * Checkboxes that set a list of values.
 *
 * @param {Object}   props          Component props.
 * @param {Array}    props.options  Options with `value` and `label`.
 * @param {Array}    props.selected Values of the checked options.
 * @param {Function} props.onChange Called with the new list of values.
 */
export default function CheckboxList({ options, selected, onChange }) {
	return (
		<div className="lzb-checkbox-list">
			{options.map(({ value, label }) => (
				<CheckboxControl
					key={value}
					label={label}
					checked={selected.includes(value)}
					onChange={(checked) =>
						onChange([
							...selected.filter((item) => item !== value),
							...(checked ? [value] : []),
						])
					}
					__nextHasNoMarginBottom
				/>
			))}
		</div>
	);
}
