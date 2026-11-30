import {
	MenuGroup,
	MenuItem,
	Path,
	SVG,
	Toolbar,
	ToolbarDropdownMenu,
	ToolbarGroup,
} from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { checkIcon } from '../../block/icons';
import { IconSettingsControl } from '../general';
import { alignOptions, isEnabled } from '../supports/options';

const alignmentIcon = (
	<SVG viewBox="0 0 24 24">
		<Path d="M4 5h16v1.5H4zm3 4h10v6H7zm-3 8.5h16V19H4z" />
	</SVG>
);

export default function PreviewToolbar({ align, icon, updateData }) {
	const enabled = isEnabled(align);
	const allowed = Array.isArray(align) ? align : ['wide', 'full'];
	const title = __('Alignment', 'lazy-blocks');

	return (
		<Toolbar
			label={__('Block preview toolbar', 'lazy-blocks')}
			className="lzb-block-builder-preview-toolbar"
		>
			<ToolbarGroup>
				<IconSettingsControl
					value={icon}
					onChange={(value) => updateData({ icon: value })}
					toolbar
				/>
			</ToolbarGroup>
			<ToolbarGroup>
				<ToolbarDropdownMenu icon={alignmentIcon} label={title}>
					{() => (
						<MenuGroup label={title}>
							{Object.entries(alignOptions).map(
								([name, label]) => (
									<MenuItem
										key={name}
										role="menuitemcheckbox"
										isSelected={
											enabled && allowed.includes(name)
										}
										onClick={() => {
											const next = allowed.includes(name)
												? allowed.filter(
														(value) =>
															value !== name &&
															value !== 'none'
													)
												: [
														...allowed.filter(
															(value) =>
																value !== 'none'
														),
														name,
													];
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
								onClick={() =>
									updateData({
										supports_align: enabled
											? ['none']
											: ['wide', 'full'],
									})
								}
							>
								{__('Disable alignment', 'lazy-blocks')}
							</MenuItem>
						</MenuGroup>
					)}
				</ToolbarDropdownMenu>
			</ToolbarGroup>
		</Toolbar>
	);
}
