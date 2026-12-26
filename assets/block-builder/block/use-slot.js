import { useLayoutEffect, useState } from '@wordpress/element';

export const HEADER_TOOLS =
	'.editor-document-tools__left, .edit-post-header-toolbar__left';

/**
 * Element for a portal into the layout of WordPress, which can render after the builder and be
 * replaced, such as in the distraction free mode.
 *
 * @param {string}  selector  Selector of the parent.
 * @param {string}  className Class of the element.
 * @param {boolean} prepend   Whether the element stands first in the parent.
 *
 * @return {Element|null} Element.
 */
export default function useSlot(selector, className, prepend = false) {
	const [slot, setSlot] = useState(null);

	useLayoutEffect(() => {
		const element = document.createElement('div');
		element.className = className;

		function attach() {
			if (element.isConnected) return;
			const parent = document.querySelector(selector);
			if (prepend) parent?.prepend(element);
			else parent?.append(element);
		}

		attach();
		const observer = new MutationObserver(attach);
		observer.observe(document.body, { childList: true, subtree: true });
		setSlot(element);
		return () => {
			observer.disconnect();
			element.remove();
		};
	}, [selector, className, prepend]);

	return slot;
}
