import { applyFilters } from '@wordpress/hooks';
import { decodeEntities } from '@wordpress/html-entities';
import { __ } from '@wordpress/i18n';
import FieldNotice from '../components/field-notice';
import RenderControls from '../components/render-controls';
import { requiredMessage } from '../utils/check-control-validity';
import getControlTypeData from '../utils/get-control-type-data';

export function renderableFields(fields) {
	return Object.fromEntries(
		fields.map((field) => [
			field.id,
			{ ...field, placement: 'inspector', group: 'default' },
		])
	);
}

export function fieldAddress(group, field) {
	return `lzb-field-${group.id}-${field.id}`;
}

export function visibleField(field, group, values, terms) {
	return applyFilters(
		'lzb.fieldGroups.visible',
		true,
		field,
		group,
		values,
		terms
	);
}

export function metaValue(value, schema) {
	if (value === null || Number.isNaN(value)) return null;
	switch (schema.type) {
		case 'number':
		case 'integer':
			return value === '' ? null : Number(value);
		case 'array':
			return Array.isArray(value)
				? value.map((item) => metaValue(item, schema.items))
				: [];
		case 'object':
			if (!value) return null;
			return Object.fromEntries(
				Object.entries(value).flatMap(([key, item]) => {
					const property =
						schema.properties?.[key] || schema.additionalProperties;
					if (!property || item === '') return [];
					return [[key, metaValue(item, property)]];
				})
			);
		default:
			return value;
	}
}

function valueLabel(value, field) {
	if (value === null || value === undefined || value === '') return '—';
	if (typeof value === 'boolean') {
		return value ? __('Yes', 'lazy-blocks') : __('No', 'lazy-blocks');
	}
	if (Array.isArray(value)) {
		return value.map((item) => valueLabel(item, field)).join(', ') || '—';
	}
	if (typeof value === 'object') {
		return value.title || value.filename || value.url || '—';
	}
	return (
		field.choices?.find((choice) => choice.value === value)?.label ||
		String(value)
	);
}

export function FieldValue({ field, value }) {
	const defaults = getControlTypeData(field.type)?.attributes;

	return (
		<dl className="lzb-field-group-value">
			<dt>{decodeEntities(field.label || field.name)}</dt>
			<dd>
				{applyFilters(
					`lzb.editor.control.${field.type}.renderValue`,
					valueLabel(value, field),
					{ data: { ...defaults, ...field }, value }
				)}
			</dd>
		</dl>
	);
}

export default function GroupFields({
	group,
	fields,
	values,
	update,
	terms,
	readOnly,
	errors = [],
}) {
	const data = { controls: renderableFields(group.controls) };
	return fields.map((field) => {
		const invalid = errors.some((error) => error.id === field.id);
		if (!invalid && !visibleField(field, group, values, terms)) return null;

		return (
			<div className="lzb-field-group-field" key={field.id}>
				{readOnly || field.can_edit === false ? (
					<>
						<FieldValue field={field} value={values[field.name]} />
						{invalid && (
							<FieldNotice>{requiredMessage}</FieldNotice>
						)}
					</>
				) : (
					<RenderControls
						lazyBlockData={data}
						controlId={field.id}
						placement="inspector"
						attributes={
							values[field.name] === null
								? { ...values, [field.name]: '' }
								: values
						}
						isFieldGroup
						isInvalidField={invalid}
						onFieldValueChange={(key, value) =>
							update(
								key,
								field.value_schema
									? metaValue(value, field.value_schema)
									: value
							)
						}
					/>
				)}
			</div>
		);
	});
}
