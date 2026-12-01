import { RichText } from '@wordpress/block-editor';
import { escapeHTML } from '@wordpress/escape-html';
import { __ } from '@wordpress/i18n';
import { create, getTextContent } from '@wordpress/rich-text';

export default function HelpRow({ updateData, data }) {
	return (
		<RichText
			tagName="p"
			className="block-editor-block-card__description lzb-control-help"
			aria-label={__('Help text', 'lazy-blocks')}
			placeholder={__('Add help text', 'lazy-blocks')}
			allowedFormats={[]}
			value={escapeHTML(data.help || '').replace(/\r?\n/g, '<br>')}
			onChange={(html) =>
				updateData({
					help: getTextContent(create({ html })).replace(
						/\u2028/g,
						'\n'
					),
				})
			}
		/>
	);
}
