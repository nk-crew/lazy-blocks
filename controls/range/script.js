/**
 * WordPress dependencies.
 */

import { RangeControl } from '@wordpress/components';
import { renderToString } from '@wordpress/element';
import { addFilter } from '@wordpress/hooks';
import { create, getTextContent } from '@wordpress/rich-text';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import { NumberSetting } from '../../assets/components/control-settings';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';

/**
 * Control render in editor.
 */
addFilter('lzb.editor.control.range.render', 'lzb.editor', (render, props) => (
	<BaseControl {...useBlockControlProps(props)}>
		<RangeControl
			// The label goes into an attribute of both fields, so it has to be a text.
			label={getTextContent(
				create({ html: renderToString(props.data.label || '') })
			)}
			hideLabelFromVision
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
	(render, props) => (
		<>
			<NumberSetting name="min" isOptional={false} {...props} />
			<NumberSetting name="max" isOptional={false} {...props} />
			<NumberSetting name="step" {...props} />
		</>
	)
);
