import { __ } from '@wordpress/i18n';

const dimensionOptions = {
	aspectRatio: __('Aspect ratio', 'lazy-blocks'),
	minHeight: __('Minimum height', 'lazy-blocks'),
	width: __('Width', 'lazy-blocks'),
	height: __('Height', 'lazy-blocks'),
};
const spacingOptions = {
	padding: __('Padding', 'lazy-blocks'),
	margin: __('Margin', 'lazy-blocks'),
	blockGap: __('Block spacing', 'lazy-blocks'),
};
export const alignOptions = {
	wide: __('Wide', 'lazy-blocks'),
	full: __('Full width', 'lazy-blocks'),
	left: __('Left', 'lazy-blocks'),
	center: __('Center', 'lazy-blocks'),
	right: __('Right', 'lazy-blocks'),
};

export const coreSupports = [
	{
		name: 'color',
		label: __('Color', 'lazy-blocks'),
		panel: 'color',
		options: {
			text: __('Text', 'lazy-blocks'),
			background: __('Background', 'lazy-blocks'),
			gradients: __('Gradients', 'lazy-blocks'),
			link: __('Link', 'lazy-blocks'),
			heading: __('Heading', 'lazy-blocks'),
			button: __('Button', 'lazy-blocks'),
			enableContrastChecker: __('Contrast checker', 'lazy-blocks'),
		},
		initial: { text: true, background: true, gradients: true },
	},
	{
		name: 'typography',
		label: __('Typography', 'lazy-blocks'),
		panel: 'typography',
		options: {
			fontSize: __('Font size', 'lazy-blocks'),
			lineHeight: __('Line height', 'lazy-blocks'),
			textAlign: __('Text alignment', 'lazy-blocks'),
			fontFamily: __('Font family', 'lazy-blocks'),
			textDecoration: __('Text decoration', 'lazy-blocks'),
			fontStyle: __('Font style', 'lazy-blocks'),
			fontWeight: __('Font weight', 'lazy-blocks'),
			letterSpacing: __('Letter spacing', 'lazy-blocks'),
			textTransform: __('Letter case', 'lazy-blocks'),
			writingMode: __('Writing mode', 'lazy-blocks'),
			textColumns: __('Text columns', 'lazy-blocks'),
			textShadow: __('Text shadow', 'lazy-blocks'),
		},
		initial: { fontSize: true, lineHeight: true, textAlign: true },
	},
	{
		name: 'spacing',
		label: __('Spacing', 'lazy-blocks'),
		panel: 'dimensions',
		options: spacingOptions,
		initial: { padding: true, margin: true },
	},
	{
		name: 'dimensions',
		label: __('Dimensions', 'lazy-blocks'),
		panel: 'dimensions',
		options: dimensionOptions,
		initial: { aspectRatio: true, minHeight: true },
	},
	{
		name: 'border',
		label: __('Border', 'lazy-blocks'),
		panel: 'border',
		wpKey: '__experimentalBorder',
		options: {
			color: __('Color', 'lazy-blocks'),
			radius: __('Radius', 'lazy-blocks'),
			style: __('Style', 'lazy-blocks'),
			width: __('Width', 'lazy-blocks'),
		},
		initial: { color: true, radius: true, style: true, width: true },
	},
	{
		name: 'background',
		label: __('Background', 'lazy-blocks'),
		panel: 'background',
		options: {
			backgroundImage: __('Background image', 'lazy-blocks'),
			backgroundSize: __('Background size', 'lazy-blocks'),
		},
		initial: { backgroundImage: true, backgroundSize: true },
	},
	{ name: 'shadow', label: __('Shadow', 'lazy-blocks'), panel: 'border' },
	{
		name: 'filter',
		label: __('Duotone', 'lazy-blocks'),
		panel: 'color',
		initial: { duotone: true },
	},
	{
		name: 'position',
		label: __('Sticky Position', 'lazy-blocks'),
		panel: 'position',
		initial: { sticky: true },
	},
	{
		name: 'layout',
		label: __('Layout', 'lazy-blocks'),
		panel: 'layout',
		options: {
			allowSwitching: __('Switch layout types', 'lazy-blocks'),
			allowEditing: __('Edit layout', 'lazy-blocks'),
			allowInheriting: __('Inherit dimensions', 'lazy-blocks'),
			allowSizingOnChildren: __('Resize child blocks', 'lazy-blocks'),
			allowVerticalAlignment: __('Vertical alignment', 'lazy-blocks'),
			allowJustification: __('Justification', 'lazy-blocks'),
			allowOrientation: __('Orientation', 'lazy-blocks'),
			allowCustomContentAndWideSize: __(
				'Custom content and wide widths',
				'lazy-blocks'
			),
		},
		initial: {
			allowEditing: true,
			allowInheriting: true,
			allowVerticalAlignment: true,
			allowJustification: true,
			allowOrientation: true,
			allowCustomContentAndWideSize: true,
		},
	},
	{
		name: 'align',
		section: 'toolbar',
		label: __('Alignment', 'lazy-blocks'),
		options: alignOptions,
		initial: ['wide', 'full'],
		defaultValue: ['wide', 'full'],
		off: ['none'],
	},
	{
		name: 'anchor',
		label: __('HTML Anchor', 'lazy-blocks'),
		section: 'advanced',
	},
	{
		name: 'classname',
		section: 'advanced',
		label: __('Additional CSS classes', 'lazy-blocks'),
		wpKey: 'customClassName',
		defaultValue: true,
	},
	{
		name: 'inserter',
		label: __('Show in inserter', 'lazy-blocks'),
		section: 'editor-behavior',
		defaultValue: true,
	},
	{
		name: 'multiple',
		label: __('Allow multiple instances', 'lazy-blocks'),
		help: __(
			'Allow more than one insertion per post or page.',
			'lazy-blocks'
		),
		section: 'editor-behavior',
		defaultValue: true,
	},
	{
		name: 'lock',
		label: __('Allow locking', 'lazy-blocks'),
		help: __(
			'Let editors with permission lock and unlock instances of this block.',
			'lazy-blocks'
		),
		section: 'editor-behavior',
		defaultValue: true,
	},
	{
		name: 'reusable',
		label: __('Allow pattern creation', 'lazy-blocks'),
		help: __(
			'Let editors create a pattern from this block.',
			'lazy-blocks'
		),
		section: 'editor-behavior',
		defaultValue: true,
	},
	{
		name: 'interactivity',
		label: __('Interactivity API', 'lazy-blocks'),
		help: __(
			'Enable support for WordPress Interactivity API directives in the block markup.',
			'lazy-blocks'
		),
		section: 'code',
	},
].map((support) => ({
	key: `supports_${support.name}`,
	initial: true,
	off: false,
	defaultValue: false,
	...support,
}));

export function isEnabled(value) {
	return Array.isArray(value)
		? value.some((entry) => entry !== 'none')
		: Boolean(value) && value !== 'false';
}
