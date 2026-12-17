/**
 * WordPress dependencies.
 */
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import BaseControl from '../../assets/components/base-control';
import LinkField, {
	LinkFieldInContent,
} from '../../assets/components/link-field';
import useBlockControlProps from '../../assets/hooks/use-block-control-props';

/**
 * Control render in editor.
 */
addFilter('lzb.editor.control.url.render', 'lzb.editor', (render, props) => (
	<BaseControl {...useBlockControlProps(props)}>
		<LinkField
			value={{ url: props.getValue() }}
			onChange={({ url = '' }) => props.onChange(url)}
			onRemove={() => props.onChange('')}
		/>
	</BaseControl>
));

/**
 * Content placement render - opens the control in a modal.
 * Priority 50 runs after the base render of this plugin and of Lazy Blocks Pro.
 */
addFilter(
	'lzb.editor.control.url.render',
	'lzb.editor.content',
	(render, props) =>
		props.placement === 'content' ? (
			<BaseControl {...useBlockControlProps(props)}>
				{(field) => (
					<LinkFieldInContent
						field={field}
						value={props.getValue()}
						placeholder={
							props.data.placeholder ||
							__('Add URL', 'lazy-blocks')
						}
						title={__('Edit URL', 'lazy-blocks')}
						className="lazyblocks-control-url-content-modal"
					>
						{render}
					</LinkFieldInContent>
				)}
			</BaseControl>
		) : (
			render
		),
	50
);

/**
 * Required check.
 * Just check for empty value. Previously we used advanced URL validation, but we can't restrict values like '#' or 'relative-url-string'.
 *
 * @param {Object} validationData
 * @param {number} value
 *
 * @return {Object} validation data.
 */
function validate(validationData, value) {
	if (!value) {
		return { valid: false };
	}

	return validationData;
}
addFilter('lzb.editor.control.url.validate', 'lzb.editor', validate);
