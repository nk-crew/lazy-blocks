const LIMIT = 100;

// Field that an action edits.
function fieldOf({ type, id, data }) {
	if (type === 'UPDATE_TITLE') return 'title';
	return ['UPDATE_CONTROL_DATA', 'UPDATE_BLOCK_DATA'].includes(type)
		? `${id}:${Object.keys(data).join()}`
		: '';
}

function move(state, from, to) {
	const step = state[from]?.at(-1);
	if (!step) return state;
	return {
		...state,
		...step,
		selectedControlId: step.data.controls?.[step.selectedControlId]
			? step.selectedControlId
			: null,
		[from]: state[from].slice(0, -1),
		[to]: [...(state[to] || []), snapshot(state)],
		changed: null,
	};
}

function snapshot({ data, title, selectedControlId }) {
	return { data, title, selectedControlId };
}

/**
 * Undo and redo of the block data and the title, which WordPress keeps apart from them.
 *
 * Typing in one field is one step. So is a change together with those it causes at once, otherwise
 * undo would only bring the second one back.
 *
 * @param {Function} reducer Reducer of the block data.
 *
 * @return {Function} Reducer.
 */
export default function withHistory(reducer) {
	return (state, action = {}) => {
		switch (action.type) {
			case 'UNDO':
				return move(state, 'past', 'future');
			case 'REDO':
				return move(state, 'future', 'past');
			case 'RESET_HISTORY':
				return { ...state, past: [], future: [], changed: null };
			// no default
		}

		const next =
			action.type === 'UPDATE_TITLE' && state.title !== action.title
				? { ...state, title: action.title }
				: reducer(state, action);
		const isLoading =
			!state?.data ||
			(action.type === 'UPDATE_TITLE' && state.title === undefined);
		// A saved block of a theme comes back in the shape of its file.
		if (isLoading || action.type === 'SET_BLOCK_DATA') return next;
		if (next.data === state.data && next.title === state.title) return next;

		const changed = { field: fieldOf(action), at: Date.now() };
		const age = changed.at - (state.changed?.at || 0);
		const isSameStep =
			age < 60 ||
			(age < 1200 &&
				changed.field &&
				changed.field === state.changed.field);
		return {
			...next,
			past: isSameStep
				? state.past
				: [...(state.past || []), snapshot(state)].slice(-LIMIT),
			future: [],
			changed,
		};
	};
}
