export default function getCheckedDefault(control) {
	return typeof control.default === 'boolean'
		? control.default
		: control.checked === 'true';
}

export function getCheckedDefaultUpdate(control, checked) {
	return {
		checked: checked ? 'true' : 'false',
		...(typeof control.default === 'boolean' ? { default: checked } : {}),
	};
}
