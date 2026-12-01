import {
	BlockEditorProvider,
	BlockList,
	InspectorControls,
	useBlockProps,
	useInnerBlocksProps,
} from '@wordpress/block-editor';
import {
	createBlock,
	registerBlockStyle,
	registerBlockType,
	unregisterBlockStyle,
	unregisterBlockType,
} from '@wordpress/blocks';
import { SlotFillProvider } from '@wordpress/components';
import { useInstanceId } from '@wordpress/compose';
import { useDispatch, useSelect } from '@wordpress/data';
import {
	useEffect,
	useLayoutEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { SupportPanel } from './panels';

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
	position: __('Position', 'lazy-blocks'),
	styles: '',
	advanced: '',
};

function PreviewPanels({ groups, data, updateData }) {
	return Object.entries(groups).map(([group, supports]) => (
		<SupportPanel
			key={group}
			label={panelLabels[group] || supports[0]?.label}
			supports={supports}
			data={data}
			updateData={updateData}
		>
			{supports.length > 0 ? (
				<InspectorControls.Slot
					group={group}
					label={panelLabels[group]}
				/>
			) : null}
		</SupportPanel>
	));
}

function SelectPreviewBlock({ id, children }) {
	const loaded = useSelect(
		(select) => Boolean(select('core/block-editor').getBlock(id)),
		[id]
	);
	const { selectBlock } = useDispatch('core/block-editor');
	useEffect(() => {
		if (loaded) selectBlock(id, null);
	}, [id, loaded, selectBlock]);

	return (
		<>
			<div hidden>
				<BlockList />
			</div>
			{children}
		</>
	);
}

export function NativeInspectorEditor({
	configuration = {},
	styles,
	initialAttributes,
	children,
}) {
	const id = useInstanceId(NativeInspectorEditor);
	const name = `lzb-block-builder/support-preview-${id}`;
	const settings = useSelect(
		(select) => select('core/block-editor').getSettings(),
		[]
	);

	const attributes = useRef(initialAttributes);
	useLayoutEffect(() => {
		attributes.current = initialAttributes;
	}, [initialAttributes]);
	const [block, setBlock] = useState(null);
	const config = JSON.stringify(configuration);
	const registeredStyles = JSON.stringify(styles ?? []);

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
			attributes: { className: { type: 'string' } },
			edit: PreviewBlock,
			save: () => null,
		});
		setBlock(createBlock(name, attributes.current));
		return () => unregisterBlockType(name);
	}, [config, name]);

	useEffect(() => {
		const list = JSON.parse(registeredStyles);
		if (!block || !list.length) return;
		registerBlockStyle(name, list);
		return () =>
			unregisterBlockStyle(
				name,
				list.map(({ name: style }) => style)
			);
	}, [block, name, registeredStyles]);

	const blocks = useMemo(() => (block ? [block] : []), [block]);
	if (!block) return null;

	return (
		<SlotFillProvider>
			<BlockEditorProvider
				useSubRegistry
				value={blocks}
				settings={settings}
			>
				<SelectPreviewBlock id={block.clientId}>
					{children(block)}
				</SelectPreviewBlock>
			</BlockEditorProvider>
		</SlotFillProvider>
	);
}

export default function NativeSupportPreview({
	configuration,
	groups,
	data,
	updateData,
}) {
	return (
		<NativeInspectorEditor configuration={configuration}>
			{() => (
				<PreviewPanels
					groups={groups}
					data={data}
					updateData={updateData}
				/>
			)}
		</NativeInspectorEditor>
	);
}
