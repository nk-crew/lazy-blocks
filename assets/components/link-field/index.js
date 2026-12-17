import './editor.scss';

import {
	__experimentalLinkControl,
	LinkControl as StableLinkControl,
} from '@wordpress/block-editor';
import { Button, TextControl, VisuallyHidden } from '@wordpress/components';
import { useState } from '@wordpress/element';
import classnames from 'classnames/dedupe';
import Modal from '../modal';

// Stable since WordPress 6.8.
const LinkControl = StableLinkControl || __experimentalLinkControl;

/**
 * The link field of WordPress, sized for a sidebar and for the modal of the content area.
 *
 * @param {Object}   props           Props of `LinkControl`.
 * @param {string}   props.className Class of the field.
 * @param {Function} props.onRemove  Called when the link is removed.
 */
export default function LinkField({ className, onRemove, ...props }) {
	// LinkControl stays in its preview state when the link is removed, a new one starts empty.
	const [key, setKey] = useState(0);

	return (
		<div className={classnames('lzb-link-field', className)}>
			<LinkControl
				key={key}
				className="wp-block-navigation-link__inline-link-input"
				settings={[]}
				onRemove={() => {
					onRemove();
					setKey(key + 1);
				}}
				{...props}
			/>
		</div>
	);
}

/**
 * A link in the content area: a field that shows the address and opens the editor in a modal.
 *
 * @param {Object} props             Component props.
 * @param {Object} props.field       Props that `BaseControl` gives to a single field.
 * @param {string} props.value       Address of the link.
 * @param {string} props.placeholder Text of the empty field.
 * @param {string} props.title       Name of the button and of the modal.
 * @param {string} props.className   Class of the modal.
 * @param {Object} props.children    Link editor.
 */
export function LinkFieldInContent({
	field,
	value,
	placeholder,
	title,
	className,
	children,
}) {
	const [isOpen, setIsOpen] = useState(false);
	const {
		id,
		'aria-labelledby': labelId,
		'aria-describedby': descriptionId,
		...fieldProps
	} = field;

	return (
		<>
			<div className="lzb-link-field-in-content">
				<Button
					id={id}
					className="lzb-link-field-in-content__button"
					aria-label={title}
					aria-labelledby={labelId ? `${labelId} ${id}` : undefined}
					aria-describedby={[`${id}-value`, descriptionId]
						.filter(Boolean)
						.join(' ')}
					{...fieldProps}
					onClick={(event) => {
						// The click would open the modal again right after it closes.
						event.stopPropagation();
						setIsOpen(true);
					}}
					aria-expanded={isOpen}
					aria-haspopup="dialog"
				/>
				<VisuallyHidden id={`${id}-value`}>{value}</VisuallyHidden>
				<TextControl
					value={value}
					placeholder={placeholder}
					readOnly
					aria-hidden="true"
					// The button over the field is the one to focus.
					tabIndex={-1}
				/>
			</div>
			{isOpen && (
				<Modal
					title={title}
					onRequestClose={() => setIsOpen(false)}
					focusOnMount="firstContentElement"
					size="medium"
					className={className}
				>
					{children}
				</Modal>
			)}
		</>
	);
}
