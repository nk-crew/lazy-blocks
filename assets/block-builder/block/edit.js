/**
 * WordPress dependencies.
 */

import { InspectorControls } from '@wordpress/block-editor';
import { Spinner } from '@wordpress/components';
import {
	useMergeRefs,
	useRefEffect,
	useViewportMatch,
} from '@wordpress/compose';
import { useEntityProp } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
import { focus } from '@wordpress/dom';
import {
	useCallback,
	useEffect,
	useLayoutEffect,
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
import PreviewToolbar from '../boxes/code-preview/toolbar';
import ConditionSettings from '../boxes/condition';
import ControlsSettings, { isControlInPlacement } from '../boxes/controls';
import StyleVariationsSettings from '../boxes/style-variations';
import SupportsSettings from '../boxes/supports';
import SupportsGhostKitSettings from '../boxes/supports-ghost-kit';
import Wizard from '../boxes/wizard';

import ControlsList from '../controls-list';
import { fileEditor } from '../file-editor';
import HistoryButtons from './history-buttons';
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
	const [isTestOpen, setTesting] = useState(false);
	const [styleSelection, setStyleSelection] = useState('');
	const [sampleValues, setSampleValues] = useState({});
	// The preview comes back from another tab with its last output.
	const [previewOutput, setPreviewOutput] = useState({ loading: true });
	const selectionOrigin = useRef(null);
	const returningControl = useRef(null);
	const testButton = useRef(null);

	const {
		blockData,
		selected,
		postType,
		isListPreferred,
		savedTab,
		isSidebarOpen,
	} = useSelect((select) => {
		const { get } = select('core/preferences');
		return {
			isSidebarOpen: Boolean(
				select('core/edit-post').getActiveGeneralSidebarName()
			),
			blockData: select('lazy-blocks/block-data').getBlockData(),
			selected: select('lazy-blocks/block-data').getSelectedControlId(),
			postType: select('core/editor').getCurrentPostType(),
			isListPreferred: get('lazy-blocks', 'controlsList') ?? true,
			savedTab: get('lazy-blocks', 'inspectorTab'),
		};
	}, []);
	const { set: setPreference } = useDispatch('core/preferences');
	const { clearSelectedControl, updateBlockData, updateTitle } = useDispatch(
		'lazy-blocks/block-data'
	);
	const { selectBlock } = useDispatch('core/block-editor');
	const { openGeneralSidebar, closeGeneralSidebar } =
		useDispatch('core/edit-post');
	const {
		openGeneralSidebar: openEditorSidebar,
		closeGeneralSidebar: closeEditorSidebar,
	} = useDispatch('core/editor');
	// Three columns need a wide screen. A narrow one shows the list or the settings.
	const isWide = useViewportMatch('wide');
	const isNarrow = useViewportMatch('large', '<');
	const [isListOpen, setIsListOpen] = useState(isWide && isListPreferred);
	const [isNarrowListOpen, setIsNarrowListOpen] = useState(false);
	// Without the list, the inspector is the place to add controls. A new block of a theme asks
	// for the theme first.
	const [sidebarTab, setSidebarTab] = useState(() =>
		fileEditor?.themes?.length
			? 'block'
			: savedTab || (isListOpen ? 'block' : 'inspector')
	);
	const [postTitle] = useEntityProp('postType', postType, 'title');
	const controls = blockData?.controls;
	const activeStyle = blockData?.styles?.some(
		({ name }) => name === styleSelection
	)
		? styleSelection
		: '';
	const selectedExists = Boolean(controls?.[selected]);
	// The settings of a new control show at once, so that its label can take the focus.
	const testing = isTestOpen && !selectedExists;
	const isListShown = isNarrow
		? isNarrowListOpen && !isSidebarOpen
		: isListOpen;
	const defaults = useMemo(() => getPreviewValues(controls), [controls]);
	const values = useMemo(
		() => getPreviewValues(controls, sampleValues),
		[controls, sampleValues]
	);

	useEffect(() => {
		setSampleValues((samples) => retainPreviewSamples(controls, samples));
	}, [controls]);

	useEffect(() => {
		updateTitle(postTitle);
	}, [postTitle, updateTitle]);

	const showControlSettings = useCallback(() => {
		selectBlock(clientId);
		(openEditorSidebar || openGeneralSidebar)?.('edit-post/block');
	}, [clientId, selectBlock, openEditorSidebar, openGeneralSidebar]);

	useEffect(() => {
		if (!selectedExists) return;
		setTesting(false);
		showControlSettings();
	}, [selected, selectedExists, showControlSettings]);

	useEffect(() => {
		// The settings of a control return to the list they were opened from.
		if (!isNarrow || (isSidebarOpen && !selectedExists))
			setIsNarrowListOpen(false);
	}, [isNarrow, isSidebarOpen, selectedExists]);

	function toggleList() {
		if (!isNarrow) {
			setIsListOpen(!isListOpen);
			setPreference('lazy-blocks', 'controlsList', !isListOpen);
			return;
		}
		setIsNarrowListOpen(!isListShown);
		if (isListShown) return;
		(closeEditorSidebar || closeGeneralSidebar)?.();
		clearSelectedControl();
	}

	function returnToNarrowList(id) {
		if (!isNarrow || !isNarrowListOpen) return false;
		returningControl.current = id;
		toggleList();
		return true;
	}

	const isCode = !['preview', 'content'].includes(workspaceTab);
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

	const isSetupWizard =
		!setupWizardClosed &&
		!fileEditor &&
		!postTitle &&
		blockData?.slug === '' &&
		!blockData.icon &&
		!blockData.description &&
		!blockData.keywords &&
		!Object.keys(blockData.controls).length;

	useLayoutEffect(() => {
		const { classList } = document.body;
		classList.toggle('lzb-is-setup', isSetupWizard);
		classList.toggle('lzb-is-code', isCode);
	}, [isCode, isSetupWizard]);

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

	function selectSidebarTab(name) {
		setSidebarTab(name);
		setPreference('lazy-blocks', 'inspectorTab', name);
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

	if (isSetupWizard) {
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
			<HistoryButtons canvas={canvas} testing={testing} />
			<ControlsList
				isOpen={isListShown}
				onToggle={toggleList}
				returningControl={returningControl}
				canvas={canvas}
				data={blockData}
				title={postTitle}
				onSelect={(id, target) => {
					selectionOrigin.current = target;
					if (id === selected) showControlSettings();
				}}
				onSelectBlock={(target) => {
					if (isNarrow) selectionOrigin.current = target;
					setTesting(false);
					selectSidebarTab('block');
					showControlSettings();
				}}
			/>
			<InspectorControls>
				<BuilderInspector
					data={blockData}
					updateData={updateBlockData}
					panels={panels}
					tab={sidebarTab}
					onSelectTab={selectSidebarTab}
					selectionOrigin={selectionOrigin}
					onBack={returnToNarrowList}
					testing={testing}
					onExitTesting={exitTesting}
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
						previewTools={
							<PreviewToolbar
								data={blockData}
								updateData={updateBlockData}
								testing={testing}
								testButton={testButton}
								onTest={
									Object.keys(controls).length
										? () => {
												clearSelectedControl();
												setTesting(!testing);
												showControlSettings();
											}
										: undefined
								}
							/>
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
									output={previewOutput}
									setOutput={setPreviewOutput}
								/>
							</PreviewErrorBoundary>
						}
					/>
				</div>
			</StyleProviderWrapper>
		</>
	);
}
