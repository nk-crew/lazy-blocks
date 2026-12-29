const TAGS = {
	'http://www.w3.org/1999/xhtml': new Set(
		'a abbr b bdi bdo big blockquote br cite code dd del dfn div dl dt em figcaption figure h1 h2 h3 h4 h5 h6 hr i img ins kbd li mark ol p picture pre q s samp small source span strike strong sub sup table tbody td tfoot th thead time tr u ul var wbr'.split(
			' '
		)
	),
	'http://www.w3.org/2000/svg': new Set(
		'svg g defs title desc clipPath mask path rect circle ellipse line polygon polyline linearGradient radialGradient stop'.split(
			' '
		)
	),
	'http://www.w3.org/1998/Math/MathML': new Set(
		'math semantics annotation menclose merror mfrac mi mmultiscripts mn mo mover mpadded mphantom mprescripts mroot mrow ms mspace msqrt mstyle msub msubsup msup mtable mtd mtext mtr munder munderover none'.split(
			' '
		)
	),
};

const isAllowed = ({ namespaceURI, localName }) =>
	!!TAGS[namespaceURI]?.has(localName);

/**
 * Check whether an address in an attribute can stay.
 *
 * @param {Element} element Element.
 * @param {string}  value   Address.
 *
 * @return {boolean} Whether it leads to a part of the page, or is a usual link.
 */
function isAllowedHref(element, value) {
	const link = document.createElement('a');
	link.href = value;

	return (
		value.startsWith('#') ||
		(element.localName === 'a' &&
			['http:', 'https:', 'mailto:', 'tel:'].includes(link.protocol))
	);
}

/**
 * Turn an icon into an image, where its styles and scripts cannot reach the page.
 *
 * @param {Element} svg Icon.
 *
 * @return {Element} Image.
 */
function getIconImage(svg) {
	// An image is XML, which refuses some of what HTML allows, such as names that design tools add.
	const isXmlName = (name) =>
		/^[a-z_][\w.-]*$/i.test(name) && name !== 'xmlns';
	// A form gives its fields as its own properties, `attributes` too.
	[svg, ...svg.querySelectorAll(':not(form)')].forEach((element) => {
		if (!isXmlName(element.localName)) {
			element.remove();
		}
		for (const { name, namespaceURI } of [...element.attributes]) {
			if (!namespaceURI && !isXmlName(name)) {
				element.removeAttribute(name);
			}
		}
	});
	const xml = new XMLSerializer()
		.serializeToString(svg)
		.replace(/<!--[\s\S]*?-->/g, '')
		// Control characters and halves of an emoji.
		.replace(/(?![\t\n\r])[\p{Cc}\p{Cs}]/gu, '');

	const image = svg.ownerDocument.createElement('img');
	image.alt = '';
	image.src = `data:image/svg+xml,${encodeURIComponent(xml)}`;
	if (svg.hasAttribute('style')) {
		image.setAttribute('style', svg.getAttribute('style'));
	}
	return image;
}

/**
 * Keep text formatting, images, icons and formulas of a value that the editor shows as HTML.
 *
 * Insert the result as nodes. Browsers can read other elements in it when it becomes a string again.
 *
 * @param {string} html Value.
 *
 * @return {DocumentFragment} Content.
 */
export default function cleanHtml(html) {
	// Nothing loads or runs in the document of a template. The value is parsed in a `span`, as in the title.
	const content = document
		.createElement('template')
		.content.ownerDocument.createElement('span');
	content.innerHTML = html;

	// Not `document.createRange()`: in Firefox an image with this name replaces it.
	const range = new Range();

	content.querySelectorAll('*').forEach((element) => {
		// It was inside an icon that is an image now.
		if (!content.contains(element)) {
			return;
		}

		if (
			element.localName === 'svg' &&
			![element, ...element.querySelectorAll('*')].every(isAllowed)
		) {
			range.selectNode(element);
			range.deleteContents();
			range.insertNode(getIconImage(element));
			return;
		}

		if (!isAllowed(element)) {
			// A form gives its fields as its own properties, so its content is taken through a range.
			range.selectNodeContents(element);
			const children = range.extractContents();
			range.selectNode(element);
			range.deleteContents();
			// Other elements leave their text, and this one is not for people.
			if (!['script', 'style'].includes(element.localName)) {
				range.insertNode(children);
			}
			return;
		}

		for (const { name, value } of [...element.attributes]) {
			if (
				// A named image replaces a property of the page with the same name.
				/^(on|name$)/i.test(name) ||
				(/(^|:)href$/i.test(name) && !isAllowedHref(element, value))
			) {
				element.removeAttribute(name);
			}
		}
	});

	range.selectNodeContents(content);
	return range.extractContents();
}
