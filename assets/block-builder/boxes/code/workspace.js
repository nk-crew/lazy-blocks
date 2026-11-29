import {
	Button,
	Dropdown,
	MenuGroup,
	MenuItem,
	Path,
	SVG,
} from '@wordpress/components';
import {
	createPortal,
	useLayoutEffect,
	useRef,
	useState,
} from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { plusIcon, useAddControl } from '../controls/add-control';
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
					: undefined
			}
			popoverProps={{ placement: 'bottom-end', shift: true }}
			onToggle={(open) => {
				if (!open) setChoosingType(false);
			}}
			renderToggle={({ isOpen, onToggle }) => (
				<Button
					className="lzb-workspace-appender"
					icon={plusIcon}
					label={__('Add to workspace', 'lazy-blocks')}
					showTooltip
					aria-haspopup="dialog"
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
					<MenuGroup label={__('Add to workspace', 'lazy-blocks')}>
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
	children,
}) {
	const [host, setHost] = useState(null);
	const rail = useRef(null);

	useLayoutEffect(() => {
		const canvas = document.querySelector(
			'.interface-interface-skeleton__content, .block-editor-editor-skeleton__content'
		);
		if (!canvas) return;
		const toolbar = document.createElement('div');
		toolbar.className = 'lzb-workspace-toolbar';
		canvas.prepend(toolbar);
		setHost(toolbar);
		return () => toolbar.remove();
	}, []);

	useLayoutEffect(() => {
		const container = rail.current;
		if (!container) return;
		function reveal() {
			const current = container.querySelector('[aria-selected="true"]');
			if (!current) return;
			const viewport = container.getBoundingClientRect();
			const tab = current.getBoundingClientRect();
			if (tab.right > viewport.right)
				container.scrollLeft += tab.right - viewport.right;
			if (tab.left < viewport.left)
				container.scrollLeft -= viewport.left - tab.left;
		}
		reveal();
		const observer = new ResizeObserver(reveal);
		observer.observe(container);
		return () => observer.disconnect();
	}, [active, host, tabs.length]);

	const toolbar = (
		<div className="lzb-workspace-tools">
			<div
				className="lzb-workspace-tabs"
				ref={rail}
				role="tablist"
				aria-label={__('Workspace', 'lazy-blocks')}
				onKeyDown={(event) => {
					const index = tabs.findIndex(({ name }) => name === active);
					const next = {
						ArrowLeft: (index + tabs.length - 1) % tabs.length,
						ArrowRight: (index + 1) % tabs.length,
						Home: 0,
						End: tabs.length - 1,
					}[event.key];
					if (next === undefined) return;
					event.preventDefault();
					event.stopPropagation();
					onSelect(tabs[next].name);
					rail.current
						.querySelectorAll('[role="tab"]')
						[next]?.focus({ preventScroll: true });
				}}
			>
				{tabs.map(({ name, label, icon }) => (
					<Button
						key={name}
						role="tab"
						aria-selected={name === active}
						tabIndex={name === active ? 0 : -1}
						onClick={() => onSelect(name)}
					>
						<span className="lzb-workspace-tab-label">
							{icon}
							{label}
						</span>
					</Button>
				))}
			</div>
			<WorkspaceAppender
				additions={additions}
				onAddContent={() => onSelect('content')}
			/>
		</div>
	);

	return (
		<>
			{host ? createPortal(toolbar, host) : toolbar}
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
