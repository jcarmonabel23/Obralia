import { Checkbox, ColorInput, NumberInput, Select, SimpleGrid, Switch, Textarea, TextInput, MultiSelect } from '@mantine/core';

export type FieldType = 'text' | 'number' | 'select' | 'switch' | 'textarea' | 'color' | 'date' | 'email' | 'multiselect' | 'checkbox';
export interface Field {
  name: string;
  label: string;
  type?: FieldType;
  required?: boolean;
  options?: { value: string; label: string }[];
  placeholder?: string;
  description?: string;
  decimals?: number;
  min?: number;
  max?: number;
  span?: 1 | 2;
  upper?: boolean;
  disabledOnEdit?: boolean;
  hidden?: (values: Record<string, any>) => boolean;
}

/** Formulario a partir de una definición de campos (los errores vienen de la validación de la API). */
export function Fields({ fields, values, onChange, errors, editing }: {
  fields: Field[]; values: Record<string, any>; onChange: (name: string, value: any) => void; errors?: Record<string, string>; editing?: boolean;
}) {
  return (
    <SimpleGrid cols={{ base: 1, sm: 2 }} spacing="sm">
      {fields.filter((f) => !f.hidden?.(values)).map((f) => {
        const common = {
          label: f.label, required: f.required, error: errors?.[f.name], description: f.description,
          placeholder: f.placeholder, disabled: !!(editing && f.disabledOnEdit),
          style: { gridColumn: f.span === 2 || f.type === 'textarea' ? '1 / -1' : undefined },
        };
        const v = values[f.name];
        switch (f.type) {
          case 'number':
            return <NumberInput key={f.name} {...common} value={v ?? ''} decimalScale={f.decimals ?? 4} min={f.min} max={f.max} thousandSeparator="." decimalSeparator="," onChange={(x) => onChange(f.name, x === '' ? null : x)} />;
          case 'select':
            return <Select key={f.name} {...common} data={f.options ?? []} value={v ?? null} onChange={(x) => onChange(f.name, x)} searchable clearable={!f.required} comboboxProps={{ withinPortal: true }} />;
          case 'multiselect':
            return <MultiSelect key={f.name} {...common} data={f.options ?? []} value={v ?? []} onChange={(x) => onChange(f.name, x)} searchable comboboxProps={{ withinPortal: true }} />;
          case 'switch':
            return <Switch key={f.name} {...common} mt="md" checked={!!v} onChange={(e) => onChange(f.name, e.currentTarget.checked)} />;
          case 'checkbox':
            return <Checkbox key={f.name} {...common} mt="md" checked={!!v} onChange={(e) => onChange(f.name, e.currentTarget.checked)} />;
          case 'textarea':
            return <Textarea key={f.name} {...common} autosize minRows={2} maxRows={8} value={v ?? ''} onChange={(e) => onChange(f.name, e.currentTarget.value)} />;
          case 'color':
            return <ColorInput key={f.name} {...common} value={v ?? ''} onChange={(x) => onChange(f.name, x || null)} format="hex" />;
          case 'date':
            return <TextInput key={f.name} {...common} type="date" value={v ?? ''} onChange={(e) => onChange(f.name, e.currentTarget.value || null)} />;
          default:
            return <TextInput key={f.name} {...common} type={f.type === 'email' ? 'email' : 'text'} value={v ?? ''}
              onChange={(e) => onChange(f.name, f.upper ? e.currentTarget.value.toUpperCase() : e.currentTarget.value)} />;
        }
      })}
    </SimpleGrid>
  );
}
