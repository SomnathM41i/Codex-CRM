import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import type { CustomFieldUi } from '@/types';

export type CustomValue = string | number | boolean | string[] | null;

/** One input for a custom field, matching its type. The server validates the value again. */
export function CustomFieldInput({
    field,
    value,
    onChange,
    id,
}: {
    field: CustomFieldUi;
    value: CustomValue;
    onChange: (value: CustomValue) => void;
    id: string;
}) {
    const text = value === null || value === undefined ? '' : String(value);

    switch (field.type) {
        case 'textarea':
            return (
                <Textarea
                    id={id}
                    value={text}
                    maxLength={field.validation.max_length}
                    onChange={(e) => onChange(e.target.value)}
                />
            );
        case 'number':
        case 'decimal':
            return (
                <Input
                    id={id}
                    type="number"
                    step={field.type === 'number' ? 1 : 'any'}
                    min={field.validation.min}
                    max={field.validation.max}
                    value={text}
                    onChange={(e) => onChange(e.target.value)}
                />
            );
        case 'date':
            return (
                <Input
                    id={id}
                    type="date"
                    value={text}
                    onChange={(e) => onChange(e.target.value)}
                />
            );
        case 'datetime':
            return (
                <Input
                    id={id}
                    type="datetime-local"
                    value={text}
                    onChange={(e) => onChange(e.target.value)}
                />
            );
        case 'boolean':
            return (
                <NativeSelect
                    id={id}
                    value={value === null ? '' : value ? '1' : '0'}
                    onChange={(e) =>
                        onChange(
                            e.target.value === ''
                                ? null
                                : e.target.value === '1',
                        )
                    }
                >
                    <option value="">—</option>
                    <option value="1">Yes</option>
                    <option value="0">No</option>
                </NativeSelect>
            );
        case 'select':
            return (
                <NativeSelect
                    id={id}
                    value={text}
                    onChange={(e) => onChange(e.target.value || null)}
                >
                    <option value="">—</option>
                    {field.options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </NativeSelect>
            );
        case 'multi_select': {
            const selected = Array.isArray(value) ? value : [];

            return (
                <div id={id} className="flex flex-wrap gap-x-4 gap-y-2">
                    {field.options.map((option) => (
                        <label
                            key={option.value}
                            className="flex items-center gap-2 text-sm"
                        >
                            <Checkbox
                                checked={selected.includes(option.value)}
                                onCheckedChange={(checked) =>
                                    onChange(
                                        checked
                                            ? [...selected, option.value]
                                            : selected.filter(
                                                  (v) => v !== option.value,
                                              ),
                                    )
                                }
                            />
                            {option.label}
                        </label>
                    ))}
                </div>
            );
        }
        default:
            return (
                <Input
                    id={id}
                    type={
                        field.type === 'email'
                            ? 'email'
                            : field.type === 'url'
                              ? 'url'
                              : field.type === 'phone'
                                ? 'tel'
                                : 'text'
                    }
                    maxLength={field.validation.max_length}
                    value={text}
                    onChange={(e) => onChange(e.target.value)}
                />
            );
    }
}
