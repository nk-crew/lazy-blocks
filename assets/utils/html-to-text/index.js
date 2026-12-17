/**
 * Get the text of a formatted value, with a line for each paragraph.
 *
 * @param {string} html Formatted value.
 *
 * @return {string} Text.
 */
export default function htmlToText(html) {
	const lines = html.replace(/<\/(p|div|li|h[1-6])>|<br\s*\/?>/gi, '$&\n');

	return new DOMParser()
		.parseFromString(lines, 'text/html')
		.body.textContent.replace(/\n{2,}/g, '\n')
		.trim();
}
