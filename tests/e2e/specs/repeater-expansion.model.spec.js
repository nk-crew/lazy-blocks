import { expect, test } from '@wordpress/e2e-test-utils-playwright';
import updateRowExpansion, {
	isRowExpanded,
} from '../../../controls/repeater/row-expansion';
import { explore } from '../utils/explore';

test('models Repeater expansion through row edits and repeated toggles', async () => {
	const result = await explore(() => {
		let expansion = new Set();
		let expandedMode = true;
		let rows = [true, true, true];

		function selectRow(index) {
			rows = rows.map((_, row) => row === index);
		}

		function toggleRow(index) {
			expansion = updateRowExpansion(expansion, {
				type: 'toggle-row',
				index,
			});
			if (expandedMode) rows[index] = !rows[index];
			else selectRow(rows[index] ? -1 : index);
		}

		return {
			steps: {
				'toggle first row': () => rows.length && toggleRow(0),
				'toggle last row': () =>
					rows.length && toggleRow(rows.length - 1),
				'toggle all rows': () => {
					if (rows.length < 2) return;
					expansion = updateRowExpansion(expansion, {
						type: 'toggle-all',
					});
					expandedMode = !rows.every(Boolean);
					rows = rows.map(() => expandedMode);
				},
				'remove a row from another placement': () => {
					if (!expandedMode || !rows.length) return;
					expansion = updateRowExpansion(expansion, {
						type: 'external-count-change',
					});
					rows.pop();
					rows = rows.map(() => true);
				},
				'add a row': () => {
					if (rows.length >= 5) return;
					const index = rows.length;
					expansion = updateRowExpansion(expansion, {
						type: 'append',
						index,
					});
					rows.push(true);
					if (!expandedMode) selectRow(index);
				},
				'remove first row': () => {
					if (!rows.length) return;
					expansion = updateRowExpansion(expansion, {
						type: 'remove',
						index: 0,
					});
					rows.shift();
				},
				'duplicate first row': () => {
					if (!rows.length || rows.length >= 5) return;
					expansion = updateRowExpansion(expansion, {
						type: 'duplicate',
						index: 0,
					});
					// One row is open at a time, so an open row passes that to its copy.
					rows.splice(1, 0, expandedMode || rows[0]);
					if (!expandedMode) rows[0] = false;
				},
				'move last row to the start': () => {
					if (rows.length < 2) return;
					expansion = updateRowExpansion(expansion, {
						type: 'move',
						index: rows.length - 1,
						to: 0,
					});
					rows.unshift(rows.pop());
				},
				'move first row to the end': () => {
					if (rows.length < 2) return;
					expansion = updateRowExpansion(expansion, {
						type: 'move',
						index: 0,
						to: rows.length - 1,
					});
					rows.push(rows.shift());
				},
			},
			checks: {
				'expanded rows stay with their own fields': () =>
					rows.every(
						(open, index) =>
							open === isRowExpanded(expansion, index)
					),
			},
			fingerprint: () =>
				JSON.stringify([
					rows,
					expandedMode,
					expansion instanceof Set
						? [...expansion].sort((a, b) => a - b)
						: expansion,
				]),
		};
	}, 5);

	expect(result.ok, JSON.stringify(result)).toBe(true);
	console.log(JSON.stringify(result));
});
