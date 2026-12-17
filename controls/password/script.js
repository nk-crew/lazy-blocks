import OptionalSetting from '../../assets/components/control-option';
/**
 * WordPress dependencies.
 */

import { PanelBody, TextControl } from '@wordpress/components';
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
addFilter(
	'lzb.editor.control.password.render',
	'lzb.editor',
	(render, props) => {
		const maxlength = props.data.characters_limit
			? parseInt(props.data.characters_limit, 10)
			: '';

		return (
			<BaseControl {...useBlockControlProps(props, { label: false })}>
				<TextControl
					type="password"
					label={props.data.label}
					maxLength={maxlength}
					placeholder={props.data.placeholder}
					value={props.getValue()}
					onChange={props.onChange}
				/>
			</BaseControl>
		);
	}
);

/**
 * Control settings render in block builder.
 */
addFilter(
	'lzb.constructor.control.password.settings',
	'lzb.constructor',
	(render, props) => {
		const { updateData, data } = props;

		return (
			<>
				<OptionalSetting
					enabled={props.optionsPanel}
					data={data}
					updateData={updateData}
					label={__('Placeholder', 'lazy-blocks')}
					initial={{ placeholder: '' }}
				>
					<PanelBody>
						<TextControl
							label={__('Placeholder', 'lazy-blocks')}
							value={data.placeholder}
							onChange={(value) =>
								updateData({ placeholder: value })
							}
						/>
					</PanelBody>
				</OptionalSetting>
				<OptionalSetting
					enabled={props.optionsPanel}
					data={data}
					updateData={updateData}
					label={__('Character limit', 'lazy-blocks')}
					initial={{ characters_limit: '' }}
				>
					<PanelBody>
						<TextControl
							label={__('Character limit', 'lazy-blocks')}
							help={__(
								'Leave blank for no character limit.',
								'lazy-blocks'
							)}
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
					</PanelBody>
				</OptionalSetting>
			</>
		);
	}
);

/**
 * Saved value for reading.
 */
addFilter(
	'lzb.editor.control.password.renderValue',
	'lzb.editor',
	(render, { value }) => (value ? '••••••••' : render)
);
