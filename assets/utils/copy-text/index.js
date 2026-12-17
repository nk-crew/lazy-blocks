/**
 * Copy text to the clipboard.
 *
 * `useCopyToClipboard` of WordPress 6.3 to 6.9 throws for an element inside the editor
 * iframe. Use it again once the plugin requires WordPress 7.0.
 *
 * @param {string}      text    Text to copy.
 * @param {HTMLElement} trigger Clicked element.
 *
 * @return {Promise<boolean>} Whether the text was copied.
 */
export default async function copyText(text, trigger) {
	const { ownerDocument } = trigger;

	try {
		await ownerDocument.defaultView.navigator.clipboard.writeText(text);
		return true;
	} catch {
		// Browsers have no Clipboard API on a site without HTTPS, and can refuse the write.
	}

	const { activeElement } = ownerDocument;
	const textarea = ownerDocument.createElement('textarea');
	textarea.value = text;
	textarea.style.position = 'fixed';
	textarea.style.opacity = 0;
	ownerDocument.body.appendChild(textarea);
	textarea.select();
	const isCopied = ownerDocument.execCommand('copy');
	textarea.remove();
	activeElement?.focus();
	return isCopied;
}
