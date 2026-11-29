/**
 * WordPress dependencies.
 */

import { InspectorControls } from '@wordpress/block-editor';
import { Spinner } from '@wordpress/components';
import { useEntityProp } from '@wordpress/core-data';
import { useDispatch, useSelect } from '@wordpress/data';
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
import CodePreview, { getPreviewValues } from '../boxes/code-preview';
import ConditionSettings from '../boxes/condition';
import ControlsSettings, { isControlInPlacement } from '../boxes/controls';
import StyleVariationsSettings from '../boxes/style-variations';
import SupportsSettings from '../boxes/supports';
import SupportsGhostKitSettings from '../boxes/supports-ghost-kit';
import Wizard from '../boxes/wizard';

import BuilderInspector from './inspector';
import '../../components/tab-panel';

export default function BlockBuilder({ clientId }) {
	const [codeContext, setCodeContext] = useState(null);
	const [setupWizardClosed, setSetupWizardClosed] = useState(false);
	const [testing, setTesting] = useState(false);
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
	const selectedExists = Boolean(controls?.[selected]);
	const values = useMemo(
		() => getPreviewValues(controls, sampleValues),
		[controls, sampleValues]
	);

	useEffect(() => {
		if (selectedExists) {
			selectBlock(clientId);
			(openEditorSidebar || openGeneralSidebar)?.('edit-post/block');
		}
	}, [
		selected,
		selectedExists,
		clientId,
		selectBlock,
		openEditorSidebar,
		openGeneralSidebar,
	]);

	const setWorkspace = useCallback((view) => {
		if (view === 'editor' || view === 'editor-style')
			setCodeContext('editor');
		if (view === 'frontend' || view === 'block-style')
			setCodeContext('frontend');
		if (view !== 'preview') setTesting(false);
	}, []);

	function exitTesting() {
		setTesting(false);
		testButton.current?.focus();
	}

	if (!blockData || typeof blockData.slug === 'undefined') {
		return (
			<div className="lzb-block-builder-loading">
				<Spinner />
			</div>
		);
	}

	const isSetupWizard =
		!postTitle &&
		!blockData.slug &&
		!blockData.icon &&
		!blockData.description &&
		!blockData.keywords &&
		!Object.keys(blockData.controls).length;

	if (isSetupWizard && !setupWizardClosed) {
		return <Wizard onClose={() => setSetupWizardClosed(true)} />;
	}

	// Define default panels
	const defaultPanels = [
		{
			name: 'style-variations',
			title: __('Style Variations', 'lazy-blocks'),
			component: StyleVariationsSettings,
			initialOpen: false,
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
			title: __('Supports Ghost Kit', 'lazy-blocks'),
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

	// Apply filters to allow extensions
	const panels = applyFilters('lzb.constructor.panels', defaultPanels, {
		blockData,
		updateBlockData,
	});

	const hasContent = Object.values(controls).some(
		(control) =>
			!control.child_of && isControlInPlacement(control, 'content')
	);
	const defaultContext =
		blockData.code_single_output ||
		blockData.code_editor_html ||
		blockData.code_output_method === 'template'
			? 'editor'
			: 'frontend';
	const renderContext =
		blockData.code_show_preview === 'never'
			? 'frontend'
			: codeContext || defaultContext;
	return (
		<>
			<InspectorControls>
				<BuilderInspector
					data={blockData}
					title={postTitle}
					updateData={updateBlockData}
					panels={panels}
					selectionOrigin={selectionOrigin}
					testing={testing}
					onExitTesting={exitTesting}
					values={testing ? values : getPreviewValues(controls)}
					onSampleChange={(changes) =>
						setSampleValues((previous) => ({
							...previous,
							...changes,
						}))
					}
					onResetSamples={() => setSampleValues({})}
					hasSamples={Boolean(Object.keys(sampleValues).length)}
				/>
			</InspectorControls>
			<StyleProviderWrapper>
				<div className="lzb-block-builder">
					<CustomCodeSettings
						data={blockData}
						updateData={updateBlockData}
						onTabChange={setWorkspace}
						content={
							hasContent ? (
								<ControlsSettings
									data={blockData}
									onSelect={(_, target) => {
										selectionOrigin.current = target;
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
									testing={testing}
									testButton={testButton}
									onToggleTesting={() => {
										if (testing) {
											exitTesting();
										} else {
											setTesting(true);
											selectBlock(clientId);
											(
												openEditorSidebar ||
												openGeneralSidebar
											)?.('edit-post/block');
										}
									}}
								/>
							</PreviewErrorBoundary>
						}
					/>
				</div>
			</StyleProviderWrapper>
		</>
	);
}
