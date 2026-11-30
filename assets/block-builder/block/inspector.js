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
import {
	useEffect,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import ProNotice from '../../components/pro-notice';
import RenderControls from '../../components/render-controls';
import ControlsSettings, {
	getInspectorGroup,
	isControlInPlacement,
} from '../boxes/controls';
import GeneralSettings, { BlockCard } from '../boxes/general';
import SelectedControlSettings from '../boxes/selected-control-settings';
import { SupportDetails } from '../boxes/supports';
import TitleSettings from '../boxes/title';
import { moreVertical } from './icons';
import BuilderTabs from './tabs';

const backIcon = (
	<SVG viewBox="0 0 24 24">
		<Path d="m14.5 6-6 6 6 6 1-1-5-5 5-5z" />
	</SVG>
);
const closeIcon = (
	<SVG viewBox="0 0 24 24">
		<Path d="M6.5 5.5 12 11l5.5-5.5 1 1L13 12l5.5 5.5-1 1L12 13l-5.5 5.5-1-1L11 12 5.5 6.5z" />
	</SVG>
);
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

export default function BuilderInspector({
	data,
	title,
	updateData,
	panels,
	selectionOrigin,
	testing,
	onExitTesting,
	onStartTesting,
	testButton,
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
	const { clearSelectedControl } = useDispatch('lazy-blocks/block-data');
	const { closeGeneralSidebar } = useDispatch('core/edit-post');
	const { closeGeneralSidebar: closeEditorSidebar } =
		useDispatch('core/editor');
	const [editing, setEditing] = useState(false);
	const [support, setSupport] = useState(null);
	const supportKeyboard = useRef(false);
	const [group, setGroup] = useState('settings');
	const [openGroups, setOpenGroups] = useState({});
	const [expandedRepeaters, setExpandedRepeaters] = useState({});
	const backButton = useRef(null);
	const root = useRef(null);
	const returningControl = useRef(null);
	const isControl = Boolean(data.controls[selected]);
	const hasHidden = Object.values(data.controls).some(
		(control) =>
			!control.child_of && isControlInPlacement(control, 'nowhere')
	);
	const inspectorControls = Object.values(data.controls).filter(
		(control) =>
			!control.child_of && isControlInPlacement(control, 'inspector')
	);

	useEffect(() => {
		if (isControl || testing) setSupport(null);
	}, [isControl, testing]);

	useLayoutEffect(() => {
		if (!isControl && returningControl.current) {
			const id = returningControl.current;
			const original = selectionOrigin.current;
			const replacement = root.current?.querySelector(
				`[data-control-id="${CSS.escape(id)}"] .lzb-block-builder-controls-item-label`
			);
			const target = original?.isConnected ? original : replacement;
			target?.scrollIntoView({ block: 'nearest' });
			target?.focus({ preventScroll: true });
			returningControl.current = null;
			selectionOrigin.current = null;
		} else if (
			testing ||
			(support && supportKeyboard.current) ||
			(isControl && selectionOrigin.current?.matches(':focus-visible'))
		) {
			backButton.current?.focus();
		}
	}, [editing, isControl, selected, selectionOrigin, support, testing]);

	function goBack() {
		if (support) {
			setSupport(null);
			const panel = support.key.startsWith('supports_ghostkit_')
				? '.lzb-block-builder-supports-ghost-kit'
				: '.lzb-block-builder-supports';
			requestAnimationFrame(() => {
				const target =
					root.current?.querySelector(
						`[data-support-key="${support.key}"]`
					) ||
					root.current?.querySelector(
						`${panel} .lzb-support-header button`
					);
				target?.focus();
			});
			return;
		}
		if (testing) {
			onExitTesting();
			return;
		}
		if (isControl) {
			returningControl.current = selected;
			clearSelectedControl();
			return;
		}
		setEditing(false);
	}

	function toggleRepeater(id) {
		setExpandedRepeaters((previous) => ({
			...previous,
			[id]: !previous[id],
		}));
	}

	function configureSupport(item, keyboard) {
		supportKeyboard.current = keyboard;
		setSupport(item);
	}

	function renderPanel(panel, section = group) {
		const Component = panel.component;
		const pane = (
			<Component
				data={data}
				updateData={updateData}
				section={section}
				onConfigure={configureSupport}
				{...(panel.name === 'style-variations'
					? { activeStyle, onSelectStyle }
					: {})}
			/>
		);
		return panel.hasPanelBody === false ? (
			<div key={panel.name}>{pane}</div>
		) : (
			<PanelBody
				key={panel.name}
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
				renderPreview={(id, control) =>
					['panel', 'undefined'].includes(control.type) ? null : (
						<RenderControls {...renderProps} controlId={id} />
					)
				}
			/>
		);
	}

	const showDetails = !testing && (isControl || support);
	const hideGroups = Boolean(showDetails || (!testing && editing));
	const blockLabel = __('Block', 'lazy-blocks');
	return (
		<div
			ref={root}
			className="lzb-block-builder-inspector"
			onKeyDown={(event) => {
				if (
					event.key === 'Escape' &&
					!event.defaultPrevented &&
					(showDetails || testing || editing) &&
					root.current.contains(event.target)
				) {
					event.stopPropagation();
					goBack();
				}
			}}
		>
			<div className="lzb-block-builder-inspector-header">
				{showDetails || testing ? (
					<Button
						className="lzb-block-builder-inspector-back"
						ref={backButton}
						icon={backIcon}
						onClick={goBack}
					>
						{__('Block', 'lazy-blocks')}
					</Button>
				) : (
					<BuilderTabs
						label={blockLabel}
						tabs={[{ name: 'block', title: blockLabel }]}
					>
						{() => null}
					</BuilderTabs>
				)}
				<Button
					icon={closeIcon}
					label={__('Close settings', 'lazy-blocks')}
					onClick={closeEditorSidebar || closeGeneralSidebar}
				/>
			</div>
			{!testing && isControl ? (
				<SelectedControlSettings key={selected} />
			) : null}
			{support ? (
				<SupportDetails
					support={support}
					data={data}
					updateData={updateData}
				/>
			) : null}
			{!showDetails ? (
				<>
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
							title={title}
							editing={editing}
							onEdit={() => setEditing((previous) => !previous)}
							actions={
								onStartTesting && !editing ? (
									<DropdownMenu
										icon={moreVertical}
										label={__(
											'Block options',
											'lazy-blocks'
										)}
										toggleProps={{ ref: testButton }}
									>
										{({ onClose }) => (
											<MenuGroup>
												<MenuItem
													onClick={() => {
														onClose();
														onStartTesting();
													}}
												>
													{__(
														'Test values',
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
								title={
									<TitleSettings
										data={data}
										updateData={updateData}
									/>
								}
							/>
							{hasHidden ? (
								<PanelBody
									title={__('Hidden controls', 'lazy-blocks')}
									opened={Boolean(openGroups.hidden)}
									onToggle={(hidden) =>
										setOpenGroups((previous) => ({
											...previous,
											hidden,
										}))
									}
								>
									<ControlsSettings
										data={data}
										placement="nowhere"
										expandedRepeaters={expandedRepeaters}
										onRepeaterToggle={toggleRepeater}
									/>
								</PanelBody>
							) : null}
							{panels
								.filter(
									({ name }) =>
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
									title={__(
										'Content Controls',
										'lazy-blocks'
									)}
									initialOpen={false}
								>
									{renderControls('settings', 'content')}
								</PanelBody>
							) : null}
							{renderControls(group)}
							{!testing
								? panels
										.filter(
											({ name }) =>
												name === 'supports' ||
												(group === 'styles' &&
													[
														'style-variations',
														'supports-ghost-kit',
													].includes(name))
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
											__('List View', 'lazy-blocks'),
										],
										[
											'advanced',
											__('Advanced', 'lazy-blocks'),
										],
									]
										.filter(
											([section]) =>
												(!testing &&
													section === 'advanced') ||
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
												{!testing &&
												section === 'advanced' &&
												openGroups[section]
													? panels
															.filter(
																({ name }) =>
																	name ===
																	'supports-ghost-kit'
															)
															.map((panel) =>
																renderPanel(
																	panel,
																	section
																)
															)
													: null}
											</PanelBody>
										))
								: null}
						</>
					) : null
				}
			</BuilderTabs>
		</div>
	);
}
