import {
	Button,
	CheckboxControl,
	Icon,
	PanelBody,
	TextControl,
} from '@wordpress/components';
import { useSelect } from '@wordpress/data';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import { closeSmall, external, wordpress } from '../components/wordpress-icons';

export const sampleTitle = __('A Field Guide to Tides', 'lazy-blocks');

function inert(node) {
	if (node) node.inert = true;
}

export default function PublicationPreview({ after, children }) {
	const site =
		useSelect(
			(select) =>
				select('core').getEntityRecord('root', '__unstableBase'),
			[]
		) || {};
	const address = `${(site.home || window.location.origin).replace(/\/$/, '')}/a-field-guide-to-tides/`;

	return (
		<section
			className="lzb-field-group-publication-preview"
			aria-label={__('Publication preview', 'lazy-blocks')}
		>
			<div
				className="editor-post-publish-panel__header"
				ref={inert}
				aria-hidden="true"
			>
				{after ? (
					<Button
						icon={closeSmall}
						size="compact"
						label={__('Close panel')}
					/>
				) : (
					<>
						<div className="editor-post-publish-panel__header-cancel-button">
							<Button variant="secondary" size="compact">
								{__('Cancel')}
							</Button>
						</div>
						<div className="editor-post-publish-panel__header-publish-button">
							<Button variant="primary" size="compact">
								{__('Publish')}
							</Button>
						</div>
					</>
				)}
			</div>
			{after ? (
				<div className="post-publish-panel__postpublish">
					<PanelBody className="post-publish-panel__postpublish-header">
						<span className="lzb-field-group-mock-link">
							{sampleTitle} <Icon icon={external} size={16} />
						</span>{' '}
						{__('is now live.')}
					</PanelBody>
					<PanelBody>
						<div ref={inert} aria-hidden="true">
							<p className="post-publish-panel__postpublish-subheader">
								<strong>{__('What’s next?')}</strong>
							</p>
							<div className="post-publish-panel__postpublish-post-address-container">
								<TextControl
									className="post-publish-panel__postpublish-post-address"
									readOnly
									label={__('Post address', 'lazy-blocks')}
									value={address}
									__nextHasNoMarginBottom
								/>
								<div className="post-publish-panel__postpublish-post-address__copy-button-wrap">
									<Button
										variant="secondary"
										__next40pxDefaultSize
									>
										{__('Copy')}
									</Button>
								</div>
							</div>
							<div className="post-publish-panel__postpublish-buttons">
								<Button
									variant="primary"
									icon={external}
									iconPosition="right"
									__next40pxDefaultSize
								>
									{__('View Post')}
								</Button>
								<Button
									variant="secondary"
									__next40pxDefaultSize
								>
									{__('Add Post', 'lazy-blocks')}
								</Button>
							</div>
						</div>
					</PanelBody>
					{children}
				</div>
			) : (
				<div className="editor-post-publish-panel__prepublish">
					<div>
						<strong>{__('Are you ready to publish?')}</strong>
					</div>
					<p>{__('Double-check your settings before publishing.')}</p>
					<div className="components-site-card">
						{site.site_icon_url ? (
							<img
								className="components-site-icon"
								src={site.site_icon_url}
								alt=""
							/>
						) : (
							<Icon
								className="components-site-icon"
								icon={wordpress}
								size={36}
							/>
						)}
						<div className="components-site-info">
							<span className="components-site-name">
								{decodeEntities(site.name) || __('(Untitled)')}
							</span>
							<span className="components-site-home">
								{(site.home || window.location.origin).replace(
									/^https?:\/\//,
									''
								)}
							</span>
						</div>
					</div>
					<div ref={inert} aria-hidden="true">
						<PanelBody
							initialOpen={false}
							title={[
								__('Visibility:'),
								<span
									key="label"
									className="editor-post-publish-panel__link"
								>
									{__('Public')}
								</span>,
							]}
						/>
						<PanelBody
							initialOpen={false}
							title={[
								__('Publish:'),
								<span
									key="label"
									className="editor-post-publish-panel__link"
								>
									{__('Immediately')}
								</span>,
							]}
						/>
					</div>
					{children}
				</div>
			)}
			<div
				className="editor-post-publish-panel__footer"
				ref={inert}
				aria-hidden="true"
			>
				<CheckboxControl
					label={__('Always show pre-publish checks.')}
					checked
					onChange={() => {}}
					__nextHasNoMarginBottom
				/>
			</div>
		</section>
	);
}
