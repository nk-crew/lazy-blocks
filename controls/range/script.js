import OptionalSetting from '../../assets/components/control-option';
/**
 * WordPress dependencies.
 */

import { PanelBody, RangeControl, TextControl } from '@wordpress/components';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';

/**
 * Control render in editor.
 */
addFilter('lzb.editor.control.range.render', 'lzb.editor', (render, props) => (
	<BaseControl {...useBlockControlProps(props, { label: false })}>
		<RangeControl
			label={props.data.label}
			min={props.data.min === '' ? -Infinity : parseFloat(props.data.min)}
			max={props.data.max === '' ? Infinity : parseFloat(props.data.max)}
			step={props.data.step === '' ? 1 : parseFloat(props.data.step)}
			value={props.getValue() ?? ''}
			onChange={(val) => {
				props.onChange(val === '' ? null : parseFloat(val));
			}}
		/>
	</BaseControl>
));

/**
 * Control settings render in block builder.
 */
addFilter(
	'lzb.constructor.control.range.settings',
	'lzb.constructor',
	(render, props) => {
		const { updateData, data } = props;

		return (
			<>
				<PanelBody>
					<TextControl
						label={__('Minimum value', 'lazy-blocks')}
						type="number"
						step={data.step}
						value={data.min}
						onChange={(value) => updateData({ min: value })}
					/>
				</PanelBody>
				<PanelBody>
					<TextControl
						label={__('Maximum value', 'lazy-blocks')}
						type="number"
						step={data.step}
						value={data.max}
						onChange={(value) => updateData({ max: value })}
					/>
				</PanelBody>
				<OptionalSetting
					enabled={props.optionsPanel}
					data={data}
					updateData={updateData}
					label={__('Step size', 'lazy-blocks')}
					initial={{ step: '' }}
				>
					<PanelBody>
						<TextControl
							label={__('Step size', 'lazy-blocks')}
							type="number"
							value={data.step}
							onChange={(value) => updateData({ step: value })}
						/>
					</PanelBody>
				</OptionalSetting>
			</>
		);
	}
);
