import {
	MenuGroup,
	MenuItem,
	Path,
	SVG,
	Toolbar,
	ToolbarButton,
	ToolbarDropdownMenu,
	ToolbarGroup,
} from '@wordpress/components';
import { useRefEffect } from '@wordpress/compose';
import { __, isRTL } from '@wordpress/i18n';
import { checkIcon } from '../../block/icons';
import { renderBlockIconSetting } from '../general';
import { alignOptions, isEnabled } from '../supports/options';

export default function PreviewToolbar({
	data,
	updateData,
	testing,
	testButton,
	onTest,
}) {
	const align = data.supports_align;
	const icon = renderBlockIconSetting(data, updateData, true);
	const allowed = Array.isArray(align)
		? align.filter((value) => value !== 'none')
		: isEnabled(align)
			? Object.keys(alignOptions)
			: [];
	const enabled = allowed.length > 0;
	const title = __('Alignment', 'lazy-blocks');
	const alignmentIcon = (
		<SVG viewBox="0 0 24 24" opacity={enabled ? 1 : 0.45}>
			<Path d="M4 5h16v1.5H4zm3 4h10v6H7zm-3 8.5h16V19H4z" />
		</SVG>
	);

	// The canvas takes the arrow keys before React gets the event, so the toolbar moves the focus itself.
	const ref = useRefEffect((node) => {
		function onKeyDown(event) {
			if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
			if (event.altKey || event.ctrlKey || event.metaKey) return;
			event.preventDefault();
			const buttons = [...node.querySelectorAll('button')];
			const step = (event.key === 'ArrowRight') === isRTL() ? -1 : 1;
			const index = buttons.indexOf(event.target) + step;
			buttons.at(index % buttons.length).focus();
		}

		node.addEventListener('keydown', onKeyDown);
		return () => node.removeEventListener('keydown', onKeyDown);
	}, []);

	return (
		<Toolbar
			ref={ref}
			label={__('Block preview toolbar', 'lazy-blocks')}
			className="lzb-block-builder-preview-toolbar"
		>
			{icon ? <ToolbarGroup>{icon}</ToolbarGroup> : null}
			<ToolbarGroup>
				<ToolbarDropdownMenu icon={alignmentIcon} label={title}>
					{() => (
						<MenuGroup label={title}>
							{Object.entries(alignOptions).map(
								([name, label]) => (
									<MenuItem
										key={name}
										role="menuitemcheckbox"
										isSelected={allowed.includes(name)}
										icon={
											allowed.includes(name)
												? checkIcon
												: undefined
										}
										onClick={() => {
											const next = allowed.includes(name)
												? allowed.filter(
														(value) =>
															value !== name
													)
												: [...allowed, name];
											updateData({
												supports_align: next.length
													? next
													: ['none'],
											});
										}}
									>
										{label}
									</MenuItem>
								)
							)}
							<MenuItem
								role="menuitemcheckbox"
								isSelected={!enabled}
								icon={!enabled ? checkIcon : null}
								disabled={!enabled}
								onClick={() =>
									updateData({ supports_align: ['none'] })
								}
							>
								{__('Disable alignment', 'lazy-blocks')}
							</MenuItem>
						</MenuGroup>
					)}
				</ToolbarDropdownMenu>
			</ToolbarGroup>
			{onTest ? (
				<ToolbarGroup>
					<ToolbarButton
						ref={testButton}
						isPressed={testing}
						onClick={onTest}
					>
						{__('Test values', 'lazy-blocks')}
					</ToolbarButton>
				</ToolbarGroup>
			) : null}
		</Toolbar>
	);
}
