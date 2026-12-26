import {
	Button,
	Dropdown,
	MenuGroup,
	MenuItem,
	NavigableMenu,
	Path,
	SVG,
} from '@wordpress/components';
import { createPortal, useLayoutEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { plus } from '../../../components/wordpress-icons';
import BuilderTabs from '../../block/tabs';
import { useAddControl } from '../controls/add-control';
import ControlTypePicker from '../controls/type-picker';

export const contentIcon = (
	<SVG viewBox="0 0 24 24">
		<Path
			d="M5 4h14v16H5zm1.5 1.5v13h11v-13zM8 7h7v10H8z"
			fillRule="evenodd"
		/>
	</SVG>
);

export const eyeIcon = (
	<SVG viewBox="0 0 24 24">
		<Path
			d="M12 5c-4.6 0-8.2 2.8-10 7 1.8 4.2 5.4 7 10 7s8.2-2.8 10-7c-1.8-4.2-5.4-7-10-7zm0 1.5c3.6 0 6.5 2 8.3 5.5-1.8 3.5-4.7 5.5-8.3 5.5s-6.5-2-8.3-5.5C5.5 8.5 8.4 6.5 12 6.5zM12 9a3 3 0 100 6 3 3 0 000-6z"
			fillRule="evenodd"
		/>
	</SVG>
);

function WorkspaceAppender({ additions, onAddContent }) {
	const [choosingType, setChoosingType] = useState(false);
	const addControl = useAddControl();

	return (
		<Dropdown
			contentClassName={
				choosingType
					? 'lzb-control-type-picker-popover block-editor-inserter__popover is-quick'
					: 'lzb-workspace-add-menu'
			}
			popoverProps={{ placement: 'bottom-end', shift: true }}
			onToggle={(open) => {
				if (!open) setChoosingType(false);
			}}
			renderToggle={({ isOpen, onToggle }) => (
				<Button
					className="lzb-workspace-appender"
					icon={plus}
					label={__('Add to workspace', 'lazy-blocks')}
					showTooltip
					aria-haspopup={choosingType ? 'dialog' : 'menu'}
					aria-expanded={isOpen}
					onClick={onToggle}
				/>
			)}
			renderContent={({ onClose }) =>
				choosingType ? (
					<ControlTypePicker
						data={{ placement: 'content' }}
						onPick={(type) => {
							onClose();
							addControl(type, {
								placement: 'content',
								child_of: '',
							});
							onAddContent();
						}}
					/>
				) : (
					<NavigableMenu
						role="menu"
						aria-label={__('Add to workspace', 'lazy-blocks')}
					>
						<MenuGroup
							label={__('Add to workspace', 'lazy-blocks')}
						>
							{additions.map(({ name, label, add }) => (
								<MenuItem
									key={name}
									onClick={() => {
										onClose();
										add();
									}}
								>
									<span className="lzb-workspace-tab-label">
										{label}
									</span>
								</MenuItem>
							))}
							<MenuItem onClick={() => setChoosingType(true)}>
								<span className="lzb-workspace-tab-label">
									{contentIcon}
									{__('Content control', 'lazy-blocks')}
								</span>
							</MenuItem>
						</MenuGroup>
					</NavigableMenu>
				)
			}
		/>
	);
}

export default function Workspace({
	tabs,
	active,
	onSelect,
	additions,
	tools,
	children,
}) {
	const [host, setHost] = useState(null);

	useLayoutEffect(() => {
		const canvas = document.querySelector(
			'.interface-interface-skeleton__content, .block-editor-editor-skeleton__content'
		);
		if (!canvas) return;
		const header = document.createElement('div');
		header.className = 'lzb-workspace-header';
		canvas.prepend(header);
		setHost(header);
		return () => header.remove();
	}, []);

	const header = (
		<div
			role="presentation"
			onKeyDown={(event) => {
				// WordPress 6.4 would clear the selection of the block and close its settings.
				if (event.key === 'Escape') event.stopPropagation();
			}}
		>
			<div className="lzb-workspace-toolbar">
				<div className="lzb-workspace-tools">
					<BuilderTabs
						className="lzb-workspace-tabs"
						synchronize
						label={__('Workspace', 'lazy-blocks')}
						active={active}
						onSelect={onSelect}
						tabs={tabs.map(({ name, label, icon }) => ({
							name,
							title: (
								<span className="lzb-workspace-tab-label">
									{icon}
									{label}
								</span>
							),
						}))}
					>
						{() => null}
					</BuilderTabs>
					<WorkspaceAppender
						additions={additions}
						onAddContent={() => onSelect('content')}
					/>
				</div>
			</div>
			{tools}
		</div>
	);

	return (
		<>
			{host ? createPortal(header, host) : header}
			<div
				className="lzb-workspace-panel"
				role="tabpanel"
				aria-label={tabs.find(({ name }) => name === active)?.label}
			>
				{children}
			</div>
		</>
	);
}
