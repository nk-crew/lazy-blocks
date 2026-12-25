/**
 * WordPress dependencies.
 */

import { InspectorControls } from '@wordpress/block-editor';
import { Spinner } from '@wordpress/components';
import { useMergeRefs, useRefEffect } from '@wordpress/compose';
import { useEntityProp } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { focus } from '@wordpress/dom';
import {
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import { applyFilters } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import PreviewErrorBoundary from '../../components/preview-error-boundary';
/**
 * Internal dependencies.
 */
import StyleProviderWrapper from '../../components/select/style-provider';
import CustomCodeSettings from '../boxes/code';
import CodePreview, {
	getPreviewSampleSchema,
	getPreviewValues,
	retainPreviewSamples,
} from '../boxes/code-preview';
import ConditionSettings from '../boxes/condition';
import ControlsSettings, { isControlInPlacement } from '../boxes/controls';
import StyleVariationsSettings from '../boxes/style-variations';
import SupportsSettings from '../boxes/supports';
import SupportsGhostKitSettings from '../boxes/supports-ghost-kit';
import Wizard from '../boxes/wizard';

import { fileEditor } from '../file-editor';
import BuilderInspector from './inspector';
import '../../components/tab-panel';

/**
 * WordPress focuses the selected block by `data-block` when the user tabs into the canvas.
 * `useBlockProps` is not used, because it removes the block on Backspace.
 */
export default function BlockEdit({ clientId }) {
	const canvas = useRef(null);
	const tabRef = useRefEffect((node) => {
		// WordPress focuses the canvas itself, also when the user comes back from the sidebar.
		// The key that moved the focus is released here and tells the direction.
		let cameBackwards = false;
		function onFocus() {
			cameBackwards = false;
		}
		function onKeyUp(event) {
			if (event.key === 'Tab' && event.target === node)
				cameBackwards = event.shiftKey;
		}
		// WordPress leaves the canvas on Tab unless the next element is a form element.
		function onKeyDown(event) {
			if (event.key !== 'Tab' || event.defaultPrevented) return;
			const direction = event.shiftKey ? 'findPrevious' : 'findNext';
			const next =
				event.shiftKey && event.target === node && cameBackwards
					? focus.tabbable.find(node).at(-1)
					: focus.tabbable[direction](event.target);
			if (!node.contains(next)) return;
			event.preventDefault();
			next.focus();
			if (next.tagName === 'INPUT') next.select();
		}
		node.addEventListener('focus', onFocus);
		node.addEventListener('keyup', onKeyUp);
		node.addEventListener('keydown', onKeyDown);
		return () => {
			node.removeEventListener('focus', onFocus);
			node.removeEventListener('keyup', onKeyUp);
			node.removeEventListener('keydown', onKeyDown);
		};
	}, []);
	const ref = useMergeRefs([canvas, tabRef]);

	return (
		<div
			ref={ref}
			className="lzb-block-builder-canvas"
			data-block={clientId}
			tabIndex={-1}
		>
			<BlockBuilder clientId={clientId} canvas={canvas} />
		</div>
	);
}

function BlockBuilder({ clientId, canvas }) {
	const [codeContext, setCodeContext] = useState('frontend');
	const [workspaceTab, setWorkspaceTab] = useState('preview');
	const [setupWizardClosed, setSetupWizardClosed] = useState(false);
	const [testing, setTesting] = useState(false);
	const [styleSelection, setStyleSelection] = useState('');
	const [sampleValues, setSampleValues] = useState({});
	const selectionOrigin = useRef(null);
	const testButton = useRef(null);

	const { blockData, selected, postType } = useSelect(
		(select) => ({
			blockData: select('lazy-blocks/block-data').getBlockData(),
			selected: select('lazy-blocks/block-data').getSelectedControlId(),
			postType: select('core/editor').getCurrentPostType(),
		}),
		[]
	);
	const { updateBlockData } = useDispatch('lazy-blocks/block-data');
	const { selectBlock } = useDispatch('core/block-editor');
	const { openGeneralSidebar } = useDispatch('core/edit-post');
	const { openGeneralSidebar: openEditorSidebar } =
		useDispatch('core/editor');
	const [postTitle] = useEntityProp('postType', postType, 'title');
	const controls = blockData?.controls;
	const activeStyle = blockData?.styles?.some(
		({ name }) => name === styleSelection
	)
		? styleSelection
		: '';
	const selectedExists = Boolean(controls?.[selected]);
	const defaults = useMemo(() => getPreviewValues(controls), [controls]);
	const values = useMemo(
		() => getPreviewValues(controls, sampleValues),
		[controls, sampleValues]
	);

	useEffect(() => {
		setSampleValues((samples) => retainPreviewSamples(controls, samples));
	}, [controls]);

	const showControlSettings = useCallback(() => {
		selectBlock(clientId);
		(openEditorSidebar || openGeneralSidebar)?.('edit-post/block');
	}, [clientId, selectBlock, openEditorSidebar, openGeneralSidebar]);

	useEffect(() => {
		if (selectedExists) showControlSettings();
	}, [selected, selectedExists, showControlSettings]);

	const setWorkspace = useCallback((view) => {
		setWorkspaceTab(view);
		if (view === 'editor' || view === 'editor-style')
			setCodeContext('editor');
		if (
			view === 'frontend' ||
			view === 'block-style' ||
			view === 'view-script'
		)
			setCodeContext('frontend');
		if (view !== 'preview') setTesting(false);
	}, []);

	useEffect(() => {
		// WordPress returns the focus to the element that had it last in the canvas. Another
		// workspace does not have that element, so make it the canvas itself.
		canvas.current.dispatchEvent(
			new window.FocusEvent('focusout', { bubbles: true })
		);
	}, [canvas, workspaceTab]);

	function updateSamples(changes) {
		setSampleValues((previous) => {
			const next = { ...previous };
			for (const [id, control] of Object.entries(controls)) {
				if (
					!control.child_of &&
					control.name &&
					Object.hasOwn(changes, control.name)
				) {
					next[id] = {
						schema: getPreviewSampleSchema(controls, id),
						value: changes[control.name],
					};
				}
			}
			return next;
		});
	}

	function exitTesting() {
		setTesting(false);
		requestAnimationFrame(() => testButton.current?.focus());
	}

	if (!blockData || typeof blockData.slug === 'undefined') {
		return (
			<div className="lzb-block-builder-loading">
				<Spinner />
			</div>
		);
	}

	const isSetupWizard =
		!fileEditor &&
		!postTitle &&
		!blockData.slug &&
		!blockData.icon &&
		!blockData.description &&
		!blockData.keywords &&
		!Object.keys(blockData.controls).length;

	if (isSetupWizard && !setupWizardClosed) {
		return (
			<Wizard
				onClose={() => {
					setSetupWizardClosed(true);
					canvas.current.focus();
				}}
			/>
		);
	}

	// Define default panels
	const defaultPanels = [
		{
			name: 'style-variations',
			title: __('Style variations', 'lazy-blocks'),
			component: StyleVariationsSettings,
			initialOpen: false,
			hasPanelBody: false,
		},
		{
			name: 'supports',
			title: __('Supports', 'lazy-blocks'),
			component: SupportsSettings,
			initialOpen: false,
			// SupportsSettings renders its own ToolsPanel.
			hasPanelBody: false,
		},
		{
			name: 'supports-ghost-kit',
			title: __('Ghost Kit supports', 'lazy-blocks'),
			component: SupportsGhostKitSettings,
			initialOpen: false,
			// SupportsGhostKitSettings renders its own ToolsPanel.
			hasPanelBody: false,
		},
		{
			name: 'condition',
			title: __('Condition', 'lazy-blocks'),
			component: ConditionSettings,
			initialOpen: false,
		},
	];

	// Apply filters to allow extensions. A panel can set `settingsGroup` to
	// 'header' to render in a strip above the block card while it is edited.
	const panels = applyFilters('lzb.constructor.panels', defaultPanels, {
		blockData,
		updateBlockData,
	});

	const hasContent = Object.values(controls).some(
		(control) =>
			!control.child_of && isControlInPlacement(control, 'content')
	);
	const renderContext =
		blockData.code_show_preview === 'never' ? 'frontend' : codeContext;
	return (
		<>
			<InspectorControls>
				<BuilderInspector
					data={blockData}
					updateData={updateBlockData}
					panels={panels}
					selectionOrigin={selectionOrigin}
					testing={testing}
					onExitTesting={exitTesting}
					testButton={testButton}
					onStartTesting={
						workspaceTab === 'preview' &&
						Object.keys(controls).length
							? () => setTesting(true)
							: undefined
					}
					values={testing ? values : defaults}
					onSampleChange={updateSamples}
					onResetSamples={() => setSampleValues({})}
					hasSamples={Boolean(Object.keys(sampleValues).length)}
					activeStyle={activeStyle}
					onSelectStyle={setStyleSelection}
				/>
			</InspectorControls>
			<StyleProviderWrapper>
				<div className="lzb-block-builder">
					<CustomCodeSettings
						data={blockData}
						updateData={updateBlockData}
						onTabChange={setWorkspace}
						fileBacked={!!fileEditor}
						content={
							hasContent ? (
								<ControlsSettings
									data={blockData}
									onSelect={(id, target) => {
										selectionOrigin.current = target;
										if (id === selected)
											showControlSettings();
									}}
								/>
							) : null
						}
						preview={
							<PreviewErrorBoundary>
								<CodePreview
									data={blockData}
									attributes={values}
									context={renderContext}
									styleVariation={activeStyle}
									fileBacked={Boolean(
										fileEditor && !fileEditor.themes?.length
									)}
									updateData={updateBlockData}
								/>
							</PreviewErrorBoundary>
						}
					/>
				</div>
			</StyleProviderWrapper>
		</>
	);
}
