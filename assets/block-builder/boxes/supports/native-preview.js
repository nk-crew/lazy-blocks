import {
	BlockEditorProvider,
	BlockList,
	InspectorControls,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import {
	createBlock,
	registerBlockType,
	unregisterBlockType,
} from '@wordpress/blocks';
import { Button, SlotFillProvider } from '@wordpress/components';
import { useInstanceId } from '@wordpress/compose';
import { useDispatch, useSelect } from '@wordpress/data';
import { useEffect, useMemo, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';

function PreviewBlock() {
	const blockProps = useBlockProps();
	return <div {...useInnerBlocksProps(blockProps)} />;
}

const panelLabels = {
	color: __('Color', 'lazy-blocks'),
	typography: __('Typography', 'lazy-blocks'),
	dimensions: __('Dimensions', 'lazy-blocks'),
	border: __('Border & Shadow', 'lazy-blocks'),
	background: __('Background', 'lazy-blocks'),
	layout: __('Layout', 'lazy-blocks'),
};

function PreviewPanels({ block, groups, onConfigure }) {
	const { selectBlock } = useDispatch('core/block-editor');
	useEffect(() => {
		selectBlock(block.clientId);
	}, [block.clientId, selectBlock]);

	return (
		<>
			<div hidden>
				<BlockList />
			</div>
			{Object.entries(groups).map(([group, supports]) => (
				<div className="lzb-support-native-panel" key={group}>
					<div
						ref={(node) => {
							if (node) node.inert = true;
						}}
						aria-hidden="true"
					>
						<InspectorControls.Slot
							group={group}
							label={panelLabels[group]}
						/>
					</div>
					<div className="lzb-support-native-actions">
						{supports.map((support) => (
							<Button
								key={support.key}
								variant="tertiary"
								size="small"
								data-support-key={support.key}
								onClick={(event) =>
									onConfigure(support, event.detail === 0)
								}
							>
								{sprintf(
									__('Configure %s', 'lazy-blocks'),
									support.label
								)}
							</Button>
						))}
					</div>
				</div>
			))}
		</>
	);
}

export default function NativeSupportPreview({
	configuration,
	groups,
	onConfigure,
}) {
	const id = useInstanceId(NativeSupportPreview);
	const name = `lzb-block-builder/support-preview-${id}`;
	const settings = useSelect(
		(select) => select('core/block-editor').getSettings(),
		[]
	);

	const [block, setBlock] = useState(null);
	const config = JSON.stringify(configuration);

	useEffect(() => {
		registerBlockType(name, {
			apiVersion: 3,
			title: __('Support preview', 'lazy-blocks'),
			category: 'design',
			supports: {
				...JSON.parse(config),
				inserter: false,
				html: false,
			},
			edit: PreviewBlock,
			save: () => null,
		});
		setBlock(createBlock(name));
		return () => unregisterBlockType(name);
	}, [config, name]);

	const blocks = useMemo(() => (block ? [block] : []), [block]);
	if (!block) return null;

	return (
		<SlotFillProvider>
			<BlockEditorProvider
				useSubRegistry
				value={blocks}
				settings={settings}
			>
				<PreviewPanels
					block={block}
					groups={groups}
					onConfigure={onConfigure}
				/>
			</BlockEditorProvider>
		</SlotFillProvider>
	);
}
