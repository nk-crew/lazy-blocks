// Import CSS
import './editor.scss';

import { BaseControl as WPBaseControl } from '@wordpress/components';
import { useInstanceId } from '@wordpress/compose';
import { useLayoutEffect, useRef } from '@wordpress/element';
// External Dependencies
import classnames from 'classnames/dedupe';

/**
 * Frame of a field: label, help and gaps.
 *
 * A function in `children` gets the props that tie a single field to the frame: `id`,
 * `aria-labelledby`, `aria-describedby` and `aria-invalid`. Any other children with a label
 * become a named group. Without a label the field draws its own.
 *
 * The help is drawn here, because it may hold HTML and WordPress wraps it in a paragraph.
 *
 * @param {Object}          props          Component props.
 * @param {Object}          props.label    Label.
 * @param {Object}          props.help     Help under the field.
 * @param {Object}          props.action   Button at the end of the line with the label.
 * @param {string}          props.errorId  Id of the message that says why the value is not valid.
 * @param {Object|Function} props.children Field.
 */
export default function BaseControl(props) {
	const { label, help, action, errorId, className, children, ...allProps } =
		props;
	// Every control has a script of its own with a copy of this file. Only a component of WordPress
	// is the same in all of them and counts the instances together.
	const id = useInstanceId(WPBaseControl, 'lazyblocks-base-control');
	const frame = useRef();

	const isSingleField = typeof children === 'function';
	const isGroup = !isSingleField && !!label && !!children;
	const labelId = label ? `${id}-label` : undefined;
	const helpId = help ? `${id}-help` : undefined;
	const description = {
		'aria-describedby':
			[helpId, errorId].filter(Boolean).join(' ') || undefined,
		'aria-invalid': errorId ? true : undefined,
	};

	// SelectControl, ToggleControl and FormTokenField drop the attributes they are given, so a
	// field with its own label gets them in the document.
	const describedBy = description['aria-describedby'];
	useLayoutEffect(() => {
		const fields = [
			...frame.current.querySelectorAll('input, select, textarea'),
		];
		const field = fields[0];
		if (
			isSingleField ||
			isGroup ||
			!describedBy ||
			field?.closest('.lazyblocks-component-base-control') !==
				frame.current
		) {
			return;
		}

		const isRadio = field.type === 'radio';
		const described = isRadio ? fields : [field];
		const invalid = (isRadio && field.closest('fieldset')) || field;

		for (const item of described) {
			item.setAttribute('aria-describedby', describedBy);
		}
		if (errorId) invalid.setAttribute('aria-invalid', 'true');

		return () => {
			for (const item of described) {
				item.removeAttribute('aria-describedby');
			}
			invalid.removeAttribute('aria-invalid');
		};
	}, [describedBy, errorId, isSingleField, isGroup]);

	const content = isSingleField
		? children({ id, 'aria-labelledby': labelId, ...description })
		: children;

	return (
		<div
			{...(isGroup
				? { role: 'group', 'aria-labelledby': labelId, ...description }
				: {})}
			{...allProps}
			ref={frame}
			className={classnames(
				'lazyblocks-component-base-control',
				className
			)}
		>
			{label || action ? (
				<WPBaseControl
					id={isSingleField ? id : undefined}
					label={
						<>
							<span
								id={labelId}
								className="lazyblocks-component-base-control__label"
							>
								{label}
							</span>
							{action}
						</>
					}
					__nextHasNoMarginBottom
				>
					{content}
				</WPBaseControl>
			) : (
				content
			)}
			{help ? (
				<div
					id={helpId}
					className="lazyblocks-component-base-control__help"
				>
					{help}
				</div>
			) : null}
		</div>
	);
}
