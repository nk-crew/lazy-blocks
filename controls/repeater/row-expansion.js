export function isRowExpanded(expansion, index) {
	return expansion instanceof Set
		? !expansion.has(index)
		: expansion === index;
}

function movedIndex(index, from, to) {
	if (index === from) return to;
	if (index > from && index <= to) return index - 1;
	if (index < from && index >= to) return index + 1;
	return index;
}

export default function updateRowExpansion(expansion, { type, index, to }) {
	const expandedMode = expansion instanceof Set;
	switch (type) {
		case 'toggle-all':
			return expandedMode && !expansion.size ? -1 : new Set();
		case 'toggle-row': {
			if (!expandedMode) return expansion === index ? -1 : index;
			const closed = new Set(expansion);
			if (!closed.delete(index)) closed.add(index);
			return closed;
		}
		case 'append':
			return expandedMode
				? new Set([...expansion].filter((row) => row !== index))
				: index;
		case 'external-count-change':
			return expandedMode ? new Set() : expansion;
		case 'duplicate':
			return expandedMode
				? new Set(
						[...expansion].map((row) =>
							row > index ? row + 1 : row
						)
					)
				: expansion >= index
					? expansion + 1
					: expansion;
		case 'remove':
			return expandedMode
				? new Set(
						[...expansion]
							.filter((row) => row !== index)
							.map((row) => (row > index ? row - 1 : row))
					)
				: expansion === index
					? -1
					: expansion > index
						? expansion - 1
						: expansion;
		case 'move':
			return expandedMode
				? new Set(
						[...expansion].map((row) => movedIndex(row, index, to))
					)
				: expansion > -1
					? movedIndex(expansion, index, to)
					: expansion;
		default:
			return expansion;
	}
}
