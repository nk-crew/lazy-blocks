import {
	Button,
	DropdownMenu,
	MenuGroup,
	MenuItem,
	PanelBody,
	Path,
	SVG,
} from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { RawHTML, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import ProNotice from '../../components/pro-notice';
import RenderControls from '../../components/render-controls';
import { closeSmall, moreVertical } from '../../components/wordpress-icons';
import ControlsSettings, { isControlInPlacement } from '../boxes/controls';
import { RenderedControlPreview } from '../boxes/controls/control';
import { getInspectorGroup } from '../boxes/controls/groups';
import GeneralSettings, { BlockCard } from '../boxes/general';
import SelectedControlSettings from '../boxes/selected-control-settings';
import { getSupportsHint } from '../boxes/supports';
import { getGhostKitHint } from '../boxes/supports-ghost-kit';
import InspectorBack from './inspector-back';
import BuilderTabs from './tabs';

// A panel control groups the controls after it, so the list shows its header.
function PanelPreview({ control }) {
	if (control.endpoint === 'true') {
		return (
			<p className="lzb-block-builder-panel-end">
				{__('End of panel', 'lazy-blocks')}
			</p>
		);
	}
	return (
		<PanelBody
			title={
				decodeEntities(control.label || '') ||
				__('(no title)', 'lazy-blocks')
			}
			icon={
				control.icon ? (
					<RawHTML>{decodeEntities(control.icon)}</RawHTML>
				) : undefined
			}
			opened={control.initial_open === 'true'}
		/>
	);
}

const settingsIcon = (
	<SVG viewBox="0 0 24 24">
		<Path
			d="M10.3 4h3.4l.6 2.4 1 .6 2.4-.7 1.7 2.9-1.7 1.8v1.3l1.7 1.8-1.7 2.9-2.4-.7-1 .6-.6 2.4h-3.4l-.6-2.4-1-.6-2.4.7-1.7-2.9 1.7-1.8V11L4.5 9.2l1.7-2.9 2.4.7 1-.6zM12 9a3 3 0 100 6 3 3 0 000-6z"
			fillRule="evenodd"
		/>
	</SVG>
);
const stylesIcon = (
	<SVG viewBox="0 0 24 24">
		<Path
			d="M12 4a8 8 0 100 16 8 8 0 000-16zm0 1.5a6.5 6.5 0 010 13z"
			fillRule="evenodd"
		/>
	</SVG>
);
const noop = () => {};
const SIDEBAR_TABS = [
	{ name: 'block', title: __('Block', 'lazy-blocks') },
	{ name: 'inspector', title: __('Inspector', 'lazy-blocks') },
];

export default function BuilderInspector({
	data,
	updateData,
	panels,
	tab,
	onSelectTab,
	selectionOrigin,
	onBack,
	testing,
	onExitTesting,
	values,
	onSampleChange,
	onResetSamples,
	hasSamples,
	activeStyle,
	onSelectStyle,
}) {
	const selected = useSelect(
		(select) => select('lazy-blocks/block-data').getSelectedControlId(),
		[]
	);
	const revisionId = useSelect(
		(select) => select('core/editor').getCurrentPostLastRevisionId(),
		[]
	);
	const { clearSelectedControl } = useDispatch('lazy-blocks/block-data');
	const { closeGeneralSidebar } = useDispatch('core/edit-post');
	const { closeGeneralSidebar: closeEditorSidebar } =
		useDispatch('core/editor');
	const [group, setGroup] = useState('settings');
	const [openGroups, setOpenGroups] = useState({});
	const [expandedRepeaters, setExpandedRepeaters] = useState({});
	const backButton = useRef(null);
	const root = useRef(null);
	const returningControl = useRef(null);
	const scrollBeforeUpdate = useRef(null);
	const isControl = Boolean(data.controls[selected]);
	const topControl =
		data.controls[data.controls[selected]?.child_of] ||
		data.controls[selected];
	const selectedGroup =
		topControl && isControlInPlacement(topControl, 'inspector')
			? getInspectorGroup(topControl)
			: '';
	const inspectorControls = Object.values(data.controls).filter(
		(control) =>
			!control.child_of && isControlInPlacement(control, 'inspector')
	);

	useLayoutEffect(() => {
		// The list can select a control of the other group. Its settings return to its place.
		if (selectedGroup)
			setGroup(selectedGroup === 'styles' ? 'styles' : 'settings');
	}, [selected, selectedGroup]);

	useLayoutEffect(() => {
		const original = selectionOrigin.current;
		const originId =
			original?.closest('[data-control-id]')?.dataset.controlId;
		if (!isControl && returningControl.current) {
			const label = `[data-control-id="${CSS.escape(returningControl.current)}"] .lzb-block-builder-controls-item-label`;
			const isOriginal =
				original?.isConnected && originId === returningControl.current;
			const target = isOriginal
				? original
				: root.current?.querySelector(label) ||
					document.querySelector(label);
			target?.scrollIntoView({ block: 'nearest' });
			target?.focus({ preventScroll: true });
			returningControl.current = null;
			selectionOrigin.current = null;
		} else if (!isControl && original && !testing) {
			// The settings of the block took the place of the list.
			root.current?.querySelector('[role="tab"]')?.focus();
			selectionOrigin.current = null;
		} else if (
			(testing && !isControl) ||
			// The settings can replace the row they were opened from.
			(originId === selected &&
				(!original.isConnected || original.matches(':focus-visible')))
		) {
			backButton.current?.focus();
		}
	}, [isControl, selected, selectionOrigin, testing]);

	function goBack() {
		if (testing) {
			onExitTesting();
			return;
		}
		if (onBack(selected)) return;
		returningControl.current = selected;
		clearSelectedControl();
	}

	function toggleRepeater(id) {
		setExpandedRepeaters((previous) => ({
			...previous,
			[id]: !previous[id],
		}));
	}

	useLayoutEffect(() => {
		const positions = scrollBeforeUpdate.current;
		scrollBeforeUpdate.current = null;
		if (!positions) return;
		for (const [element, top] of positions) element.scrollTop = top;
	}, [data]);

	function updatePanelData(changes) {
		const positions = [];
		for (
			let element = root.current?.parentElement;
			element;
			element = element.parentElement
		) {
			if (element.scrollTop) positions.push([element, element.scrollTop]);
			if (element.matches('.interface-interface-skeleton__sidebar'))
				break;
		}
		scrollBeforeUpdate.current = positions;
		updateData(changes);
	}

	const supportsPanel = panels.find(({ name }) => name === 'supports');
	const ghostKitPanel = panels.find(
		({ name }) => name === 'supports-ghost-kit'
	);

	function renderPanel(panel, section = group, props) {
		const Component = panel.component;
		const pane = (
			<Component
				data={data}
				updateData={updatePanelData}
				section={section}
				{...props}
				{...(panel.name === 'style-variations'
					? { activeStyle, onSelectStyle }
					: {})}
			/>
		);
		return panel.hasPanelBody === false ? (
			<div key={`${panel.name}-${section}`}>{pane}</div>
		) : (
			<PanelBody
				key={`${panel.name}-${section}`}
				title={panel.title}
				initialOpen={panel.initialOpen}
			>
				{pane}
			</PanelBody>
		);
	}

	function renderControls(section, placement = 'inspector') {
		const groupName = section === 'settings' ? 'default' : section;
		const metaControls = Object.values(data.controls).filter(
			(control) => !control.child_of && control.save_in_meta === 'true'
		);
		const renderProps = {
			lazyBlockData: data,
			placement,
			group: groupName,
			attributes: values,
			meta: Object.fromEntries(
				metaControls.map((control) => [
					control.save_in_meta_name || control.name,
					values[control.name],
				])
			),
			setAttributes: testing ? onSampleChange : noop,
			isBuilderPreview: true,
			isLazyBlockSelected: true,
		};
		if (testing) return <RenderControls {...renderProps} />;

		return (
			<ControlsSettings
				data={data}
				group={section}
				placement={placement}
				expandedRepeaters={expandedRepeaters}
				onRepeaterToggle={toggleRepeater}
				onSelect={(_, target) => {
					selectionOrigin.current = target;
				}}
				renderPreview={(id, control) => {
					if (control.type === 'undefined') return null;
					if (control.type === 'panel') {
						return <PanelPreview control={control} />;
					}
					return (
						<RenderedControlPreview
							{...renderProps}
							controlId={id}
							control={control}
						/>
					);
				}}
			/>
		);
	}

	const showDetails = !testing && isControl;
	const editing = tab === 'block';
	const hideGroups = Boolean(showDetails || (!testing && editing));
	return (
		<div
			ref={root}
			className="lzb-block-builder-inspector"
			onKeyDown={(event) => {
				if (
					event.key === 'Escape' &&
					!event.defaultPrevented &&
					(showDetails || testing) &&
					root.current.contains(event.target)
				) {
					event.stopPropagation();
					goBack();
				}
			}}
		>
			<div className="lzb-block-builder-inspector-header">
				{showDetails || testing ? (
					<InspectorBack buttonRef={backButton} onClick={goBack}>
						{SIDEBAR_TABS.find(({ name }) => name === tab).title}
					</InspectorBack>
				) : (
					<BuilderTabs
						label={__('Settings', 'lazy-blocks')}
						active={tab}
						onSelect={(name) => {
							// The tabs also report the one they start with.
							if (name !== tab) onSelectTab(name);
						}}
						tabs={SIDEBAR_TABS}
					>
						{() => null}
					</BuilderTabs>
				)}
				<Button
					icon={closeSmall}
					size="compact"
					label={__('Close settings', 'lazy-blocks')}
					onClick={closeEditorSidebar || closeGeneralSidebar}
				/>
			</div>
			{!testing && isControl ? (
				<SelectedControlSettings key={selected} />
			) : null}
			{!showDetails ? (
				<>
					{!testing && editing
						? panels
								.filter(
									({ settingsGroup }) =>
										settingsGroup === 'header'
								)
								.map((panel) => (
									<div
										key={panel.name}
										className="lzb-block-builder-inspector-strip"
									>
										{renderPanel({
											...panel,
											hasPanelBody: false,
										})}
									</div>
								))
						: null}
					{!testing && !editing
						? [
								group === 'styles' &&
									supportsPanel &&
									getSupportsHint(data),
								ghostKitPanel && getGhostKitHint(data),
							]
								.filter(Boolean)
								.map((hint) => (
									<p
										key={hint}
										className="lzb-block-builder-inspector-strip"
									>
										{hint}
									</p>
								))
						: null}
					{testing ? (
						<div className="lzb-block-builder-test-heading">
							<strong>{__('Test values', 'lazy-blocks')}</strong>
							<Button
								variant="tertiary"
								onClick={onResetSamples}
								disabled={!hasSamples}
							>
								{__('Reset', 'lazy-blocks')}
							</Button>
							<p>
								{__(
									'Changes here apply only to the preview.',
									'lazy-blocks'
								)}
							</p>
						</div>
					) : (
						<BlockCard
							data={data}
							updateData={updateData}
							actions={
								revisionId ? (
									<DropdownMenu
										icon={moreVertical}
										label={__(
											'Block options',
											'lazy-blocks'
										)}
										toggleProps={{ size: 'small' }}
									>
										{() => (
											<MenuGroup>
												<MenuItem
													href={`revision.php?revision=${revisionId}`}
												>
													{__(
														'Revisions',
														'lazy-blocks'
													)}
												</MenuItem>
											</MenuGroup>
										)}
									</DropdownMenu>
								) : null
							}
						/>
					)}

					{!testing && editing ? (
						<>
							<GeneralSettings
								data={data}
								updateData={updateData}
							/>
							{supportsPanel &&
								renderPanel(supportsPanel, 'editor-behavior')}
							{supportsPanel &&
								renderPanel(supportsPanel, 'code')}
							{panels
								.filter(
									({ name, settingsGroup }) =>
										settingsGroup !== 'header' &&
										![
											'supports',
											'supports-ghost-kit',
											'style-variations',
										].includes(name)
								)
								.map((panel) => renderPanel(panel))}
							<ProNotice />
						</>
					) : null}
				</>
			) : null}
			<BuilderTabs
				hidden={hideGroups}
				className="lzb-block-builder-inspector-groups"
				label={__('Inspector groups', 'lazy-blocks')}
				active={group}
				onSelect={(nextGroup) => {
					if (!hideGroups) setGroup(nextGroup);
				}}
				tabs={[
					{
						name: 'settings',
						title: __('Settings', 'lazy-blocks'),
						icon: settingsIcon,
					},
					{
						name: 'styles',
						title: __('Styles', 'lazy-blocks'),
						icon: stylesIcon,
					},
				]}
			>
				{() =>
					!hideGroups ? (
						<>
							{testing &&
							group === 'settings' &&
							Object.values(data.controls).some(
								(control) =>
									!control.child_of &&
									isControlInPlacement(control, 'content')
							) ? (
								<PanelBody
									className="lzb-block-builder-test-content"
									title={__(
										'Content controls',
										'lazy-blocks'
									)}
								>
									{renderControls('settings', 'content')}
								</PanelBody>
							) : null}
							{!testing && group === 'styles'
								? panels
										.filter(
											({ name }) =>
												name === 'style-variations'
										)
										.map((panel) => renderPanel(panel))
								: null}
							{renderControls(group)}
							{!testing && group === 'styles'
								? panels
										.filter(
											({ name }) =>
												name === 'supports' ||
												name === 'supports-ghost-kit'
										)
										.map((panel) => renderPanel(panel))
								: null}
							{group === 'settings'
								? [
										[
											'content',
											__('Content', 'lazy-blocks'),
										],
										[
											'list',
											__('List view', 'lazy-blocks'),
										],
									]
										.filter(([section]) =>
											inspectorControls.some(
												(control) =>
													getInspectorGroup(
														control
													) === section
											)
										)
										.map(([section, label]) => (
											<PanelBody
												key={section}
												className="lzb-block-builder-inspector-group"
												title={label}
												opened={Boolean(
													openGroups[section]
												)}
												onToggle={(opened) =>
													setOpenGroups(
														(previous) => ({
															...previous,
															[section]: opened,
														})
													)
												}
											>
												{openGroups[section]
													? renderControls(section)
													: null}
											</PanelBody>
										))
								: null}
							{group === 'settings' &&
							testing &&
							inspectorControls.some(
								(control) =>
									getInspectorGroup(control) === 'advanced'
							) ? (
								<PanelBody
									title={__('Advanced', 'lazy-blocks')}
									initialOpen={false}
								>
									{renderControls('advanced')}
								</PanelBody>
							) : null}
							{group === 'settings' && !testing ? (
								<>
									{supportsPanel &&
										renderPanel(supportsPanel, 'advanced', {
											includeGhostKit:
												Boolean(ghostKitPanel),
										})}
									{renderControls('advanced')}
									{ghostKitPanel &&
										renderPanel(ghostKitPanel, 'advanced', {
											menuInAdvanced:
												Boolean(supportsPanel),
										})}
								</>
							) : null}
						</>
					) : null
				}
			</BuilderTabs>
		</div>
	);
}
