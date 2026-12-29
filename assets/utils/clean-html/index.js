const TAGS = {
	'http://www.w3.org/1999/xhtml': new Set(
		'a abbr b bdi bdo big blockquote br cite code dd del dfn div dl dt em figcaption figure h1 h2 h3 h4 h5 h6 hr i img ins kbd li mark ol p picture pre q s samp small source span strike strong sub sup table tbody td tfoot th thead time tr u ul var wbr'.split(
			' '
		)
	),
	'http://www.w3.org/2000/svg': new Set(
		'svg g defs clipPath mask path rect circle ellipse line polygon polyline linearGradient radialGradient stop'.split(
			' '
		)
	),
};

/**
 * Keep text formatting, images and icons of a value that the editor shows as HTML.
 *
 * @param {string} html Value.
 *
 * @return {string} HTML.
 */
export default function cleanHtml(html) {
	const doc = new DOMParser().parseFromString(html, 'text/html');
	const range = doc.createRange();

	doc.body.querySelectorAll('*').forEach((element) => {
		if (!TAGS[element.namespaceURI]?.has(element.localName)) {
			// A form gives its fields as its own properties, so its content is taken through a range.
			range.selectNodeContents(element);
			const content = range.extractContents();
			range.selectNode(element);
			range.deleteContents();
			// The title of an icon would become visible text.
			if (element.namespaceURI !== 'http://www.w3.org/2000/svg') {
				range.insertNode(content);
			}
			return;
		}

		for (const { name } of [...element.attributes]) {
			if (/^on/i.test(name)) {
				element.removeAttribute(name);
			}
		}

		if (
			element.localName === 'a' &&
			!['http:', 'https:', 'mailto:', 'tel:'].includes(element.protocol)
		) {
			element.removeAttribute('href');
		}
	});

	return doc.body.innerHTML;
}
