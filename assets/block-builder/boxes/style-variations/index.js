import { BlockStyles } from '@wordpress/block-editor';
import { Notice, Popover } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { useLayoutEffect } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import Choices from '../../../components/choices';
import { moreVertical } from '../../../components/wordpress-icons';
import InspectorPopover, {
	InspectorPanel,
} from '../../block/inspector-popover';
import { NativeInspectorEditor } from '../supports/native-preview';

function StyleTiles({ block, activeStyle, unstyled, onSelectStyle, styles }) {
	const { clientId } = block;
	const { getBlockAttributes } = useSelect('core/block-editor');
	const { updateBlockAttributes } = useDispatch('core/block-editor');

	useLayoutEffect(() => {
		const attributes = getBlockAttributes(clientId);
		const className = `is-style-${activeStyle || unstyled}`;
		if (attributes && attributes.className !== className)
			updateBlockAttributes(clientId, { className });
	}, [
		activeStyle,
		clientId,
		getBlockAttributes,
		unstyled,
		updateBlockAttributes,
	]);

	return (
		<BlockStyles
			clientId={clientId}
			onSwitch={() => {
				const classes =
					getBlockAttributes(clientId)?.className?.split(/\s+/) || [];
				onSelectStyle(
					styles.find(({ name }) =>
						classes.includes(`is-style-${name}`)
					)?.name || ''
				);
			}}
		/>
	);
}

export default function StyleVariationsSettings({
	data,
	updateData,
	activeStyle,
	onSelectStyle,
}) {
	const { styles } = data;
	const registered = styles.filter(({ name }) => name);
	const names = new Set(registered.map(({ name }) => name));
	let unstyled = 'default';
	while (names.has(unstyled)) unstyled += '-unstyled';

	return (
		<section className="lzb-inspector-panel lzb-block-builder-variations">
			<div className="lzb-style-native">
				<InspectorPanel
					className="lzb-style-heading-fallback"
					label={__('Styles', 'lazy-blocks')}
				/>
				<NativeInspectorEditor
					styles={[
						{
							name: unstyled,
							label: __('Default', 'lazy-blocks'),
							isDefault: true,
						},
						...registered,
					]}
					initialAttributes={{
						className: activeStyle ? `is-style-${activeStyle}` : '',
					}}
				>
					{(block) => (
						<>
							<StyleTiles
								block={block}
								activeStyle={activeStyle}
								unstyled={unstyled}
								styles={registered}
								onSelectStyle={onSelectStyle}
							/>
							<Popover.Slot />
						</>
					)}
				</NativeInspectorEditor>
			</div>
			<InspectorPopover
				className="lzb-inspector-panel-action"
				contentClassName="lzb-style-variations-popover"
				icon={moreVertical}
				label={__('Style variation options', 'lazy-blocks')}
			>
				{() => (
					<div className="lzb-style-variations-fields">
						<Choices
							label={__('Styles', 'lazy-blocks')}
							labelAddChoice={__(
								'Add style variation',
								'lazy-blocks'
							)}
							value={styles}
							onChange={(val) => updateData({ styles: val })}
							options={[
								{
									name: 'label',
									label: __('Label', 'lazy-blocks'),
								},
								{
									name: 'name',
									label: __('Name', 'lazy-blocks'),
								},
							]}
						/>
						{styles.some(({ label, name }) => label && !name) ? (
							<Notice status="warning" isDismissible={false}>
								{__(
									'Enter a name to use this style variation.',
									'lazy-blocks'
								)}
							</Notice>
						) : null}
					</div>
				)}
			</InspectorPopover>
		</section>
	);
}
