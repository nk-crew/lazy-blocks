import { InspectorControls } from '@wordpress/block-editor';
import { Notice } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { NativeInspectorEditor } from '../supports/native-preview';
import { isEnabled } from '../supports/options';
import { SupportMenu, SupportPanel } from '../supports/panels';

const GHOSTKIT_SUPPORTS = [
	{
		key: 'supports_ghostkit_effects',
		legacyKey: 'supports_ghostkit_scroll_reveal',
		label: __('Effects', 'lazy-blocks'),
		help: __(
			'Add visual effects, reveal, scroll animations, etc.',
			'lazy-blocks'
		),
	},
	{
		key: 'supports_ghostkit_position',
		label: __('Position', 'lazy-blocks'),
		help: __(
			'Change block position to either absolute or fixed.',
			'lazy-blocks'
		),
		needsClassName: true,
	},
	{
		key: 'supports_ghostkit_spacings',
		label: __('Spacings', 'lazy-blocks'),
		help: __('Change block margins and paddings.', 'lazy-blocks'),
		needsClassName: true,
	},
	{
		key: 'supports_ghostkit_frame',
		label: __('Frame', 'lazy-blocks'),
		help: __('Add border and box shadow to block.', 'lazy-blocks'),
		needsClassName: true,
	},
	{
		key: 'supports_ghostkit_transform',
		label: __('Transform', 'lazy-blocks'),
		help: __('Add CSS transformations to block.', 'lazy-blocks'),
		needsClassName: true,
	},
	{
		key: 'supports_ghostkit_custom_css',
		label: __('Custom CSS', 'lazy-blocks'),
		help: __('Write custom CSS on each inserted blocks.', 'lazy-blocks'),
		needsClassName: true,
	},
	{
		key: 'supports_ghostkit_display',
		label: __('Display', 'lazy-blocks'),
		help: __(
			'Display / Hide blocks on different screen sizes.',
			'lazy-blocks'
		),
		needsClassName: true,
	},
	{
		key: 'supports_ghostkit_attributes',
		section: 'advanced',
		label: __('Attributes', 'lazy-blocks'),
		help: __(
			'Insert custom HTML attributes with custom content.',
			'lazy-blocks'
		),
	},
].map((support) => ({
	name: support.key
		.replace('supports_ghostkit_', '')
		.replace('custom_css', 'customCSS'),
	initial: true,
	off: false,
	defaultValue: false,
	section: 'styles',
	...support,
}));

export const advancedGhostKitSupports = GHOSTKIT_SUPPORTS.filter(
	({ section }) => section === 'advanced'
);

export default function SupportsGhostKitSettings({
	data,
	updateData,
	section = 'styles',
	menuInAdvanced = false,
}) {
	const options = GHOSTKIT_SUPPORTS.filter(
		(support) => support.section === section
	);
	const enabled = options.filter(
		({ key }) =>
			isEnabled(data[key]) ||
			(key === 'supports_ghostkit_effects' &&
				isEnabled(data.supports_ghostkit_scroll_reveal))
	);

	return (
		<section
			className={`lzb-block-builder-supports-ghost-kit lzb-block-builder-supports-ghost-kit--${section}`}
		>
			{!menuInAdvanced ? (
				<SupportMenu
					items={options}
					isChecked={(support) => enabled.includes(support)}
					label={__('Ghost Kit supports', 'lazy-blocks')}
					onReset={
						enabled.length
							? () =>
									updateData({
										...Object.fromEntries(
											options.map(({ key }) => [
												key,
												false,
											])
										),
										...(section === 'styles'
											? {
													supports_ghostkit_scroll_reveal: false,
												}
											: {}),
									})
							: undefined
					}
					onToggleSupport={(support) => {
						const checked = enabled.includes(support);
						updateData({
							[support.key]: !checked,
							...(support.legacyKey
								? { [support.legacyKey]: false }
								: {}),
							...(support.needsClassName && !checked
								? { supports_classname: true }
								: {}),
						});
					}}
				/>
			) : null}
			{options.map((support) => (
				<SupportPanel
					key={support.key}
					label={support.label}
					supports={enabled.includes(support) ? [support] : []}
					data={data}
					updateData={updateData}
				>
					{enabled.includes(support) && window.GHOSTKIT ? (
						<NativeInspectorEditor
							configuration={{
								ghostkit: Object.fromEntries(
									GHOSTKIT_SUPPORTS.map(({ name }) => [
										name,
										name === support.name,
									])
								),
								...(section === 'advanced'
									? {
											customClassName: false,
											customCSS: false,
										}
									: {
											customClassName: isEnabled(
												data.supports_classname
											),
										}),
							}}
						>
							{() => <InspectorControls.Slot group={section} />}
						</NativeInspectorEditor>
					) : null}
				</SupportPanel>
			))}
			{enabled.length && !window.GHOSTKIT ? (
				<Notice
					className="lzb-block-builder-supports-hint"
					isDismissible={false}
				>
					{__(
						'Activate Ghost Kit to see these controls in the editor.',
						'lazy-blocks'
					)}
				</Notice>
			) : null}
		</section>
	);
}
