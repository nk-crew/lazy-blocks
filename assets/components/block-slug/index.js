/**
 * Styles.
 */
import './editor.scss';

/**
 * WordPress dependencies.
 */
import {
	BaseControl,
	Button,
	Dropdown,
	TextControl,
} from '@wordpress/components';

import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import { besideSidebar } from '../popover-props';

export default function BlockSlug(props) {
	return (
		<BaseControl
			id={props.label}
			label={props.label || ''}
			hideLabelFromVision={props.hideLabelFromVision}
		>
			<div className="lazyblocks-component-block-slug">
				<Dropdown
					className="lazyblocks-component-block-slug-prefix-dropdown"
					contentClassName="lazyblocks-component-block-slug-prefix-dropdown-content"
					popoverProps={besideSidebar}
					renderToggle={({ isOpen, onToggle }) => (
						<Button
							className="lazyblocks-component-block-slug-prefix"
							aria-expanded={isOpen}
							onClick={onToggle}
						>
							lazyblock
							<span>/</span>
						</Button>
					)}
					renderContent={() => (
						<div className="lazyblocks-component-pro-notice">
							{__(
								'Custom block collections and slug namespaces are available in Lazy Blocks Pro.',
								'lazy-blocks'
							)}
							{window?.lazyblocksBlockBuilderData?.pro_url && (
								<a
									className="lazyblocks-component-pro-notice-btn"
									target="_blank"
									rel="noreferrer"
									href={
										window.lazyblocksBlockBuilderData
											.pro_url
									}
								>
									{__('Upgrade now', 'lazy-blocks')}
								</a>
							)}
						</div>
					)}
				/>
				<TextControl
					{...{
						...props,
						...{ label: '', 'aria-label': props.label },
					}}
				/>
			</div>
		</BaseControl>
	);
}
