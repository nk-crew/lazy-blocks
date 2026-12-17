/**
 * Styles.
 */
import './editor.scss';

/**
 * WordPress dependencies.
 */
import { Button, ExternalLink } from '@wordpress/components';
import { useDispatch, useSelect } from '@wordpress/data';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies.
 */
import { closeSmall } from '../wordpress-icons';

const { lazyblocksBlockBuilderData } = window;

/**
 * One line about Lazy Blocks Pro. Dismissing it is stored in the user
 * preferences, so it stays hidden on every block.
 */
export default function ProNotice() {
	const isDismissed = useSelect(
		(select) =>
			!!select('core/preferences').get(
				'lazy-blocks',
				'proNoticeDismissed'
			),
		[]
	);
	const { set: setPreference } = useDispatch('core/preferences');

	if (lazyblocksBlockBuilderData.is_pro || isDismissed) {
		return null;
	}

	return (
		<div className="lazyblocks-component-pro-notice-line">
			<p>
				{__(
					'Lazy Blocks Pro adds conditional logic, panels, and post, taxonomy and user controls.',
					'lazy-blocks'
				)}{' '}
				<ExternalLink href={lazyblocksBlockBuilderData.pro_url}>
					{__('Learn more', 'lazy-blocks')}
				</ExternalLink>
			</p>
			<Button
				size="small"
				icon={closeSmall}
				label={__('Dismiss', 'lazy-blocks')}
				onClick={() =>
					setPreference('lazy-blocks', 'proNoticeDismissed', true)
				}
			/>
		</div>
	);
}
