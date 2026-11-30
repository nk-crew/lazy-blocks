import { RichText } from '@wordpress/block-editor';
import { escapeHTML } from '@wordpress/escape-html';
import { create, getTextContent } from '@wordpress/rich-text';

export function InspectorCardTitle({ value, onChange, ...props }) {
	return (
		<RichText
			tagName="h2"
			className="block-editor-block-card__title lzb-block-builder-block-heading"
			allowedFormats={[]}
			disableLineBreaks
			value={escapeHTML(value || '')}
			onChange={(html) => onChange(getTextContent(create({ html })))}
			{...props}
		/>
	);
}

export default function InspectorCard({
	icon,
	title,
	description,
	actions,
	children,
}) {
	return (
		<div className="block-editor-block-card lzb-block-builder-block-summary">
			<div className="lzb-block-builder-block-card-header">
				<span className="block-editor-block-icon">{icon}</span>
				{title}
				{actions}
			</div>
			{description}
			{children}
		</div>
	);
}
