import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, X } from 'lucide-react';
import CustomFieldController from '@/actions/App/Http/Controllers/Organization/CustomFieldController';
import { FormField, FormSection } from '@/components/form-field';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import AppLayout from '@/layouts/app-layout';

type Option = { key: string | null; label: string; archived: boolean };

type Field = {
    id: number;
    key: string;
    label: string;
    type: string;
    options: Option[];
    validation: { min?: number; max?: number; max_length?: number };
    is_required: boolean;
    is_filterable: boolean;
    is_importable: boolean;
    telecaller_access: string;
    sort_order: number;
    values_count: number;
};

type Props = {
    field: Field | null;
    types: { value: string; label: string; has_options: boolean }[];
    accessLevels: { value: string; label: string }[];
};

export default function CustomFieldForm({ field, types, accessLevels }: Props) {
    const form = useForm({
        label: field?.label ?? '',
        key: field?.key ?? '',
        type: field?.type ?? 'text',
        options: field?.options ?? ([] as Option[]),
        validation: {
            min: field?.validation.min ?? '',
            max: field?.validation.max ?? '',
            max_length: field?.validation.max_length ?? '',
        } as Record<'min' | 'max' | 'max_length', number | ''>,
        is_required: field?.is_required ?? false,
        is_filterable: field?.is_filterable ?? false,
        is_importable: field?.is_importable ?? true,
        telecaller_access: field?.telecaller_access ?? 'edit',
        sort_order: field?.sort_order ?? 0,
    });
    const errors = form.errors as Partial<Record<string, string>>;
    const type = types.find((t) => t.value === form.data.type);
    const locked = (field?.values_count ?? 0) > 0;
    const isNumber =
        form.data.type === 'number' || form.data.type === 'decimal';
    const isText = form.data.type === 'text' || form.data.type === 'textarea';
    const title = field ? `Edit ${field.label}` : 'New custom field';

    const setOption = (index: number, changes: Partial<Option>) =>
        form.setData(
            'options',
            form.data.options.map((o, i) =>
                i === index ? { ...o, ...changes } : o,
            ),
        );

    const setValidation = (key: 'min' | 'max' | 'max_length', value: string) =>
        form.setData('validation', {
            ...form.data.validation,
            [key]: value === '' ? '' : Number(value),
        });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Custom fields', href: CustomFieldController.index() },
                {
                    title,
                    href: field
                        ? CustomFieldController.edit(field.id)
                        : CustomFieldController.create(),
                },
            ]}
        >
            <Head title={title} />
            <PageBody>
                <PageHeader title={title} />
                <form
                    className="space-y-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.transform((data) => ({
                            ...data,
                            options: type?.has_options ? data.options : [],
                            validation: Object.fromEntries(
                                Object.entries(data.validation).filter(
                                    ([, v]) => v !== '',
                                ),
                            ),
                        }));

                        if (field) {
                            form.put(
                                CustomFieldController.update.url(field.id),
                            );
                        } else {
                            form.post(CustomFieldController.store.url());
                        }
                    }}
                >
                    <FormSection
                        title="Field"
                        description={
                            locked
                                ? 'Leads already have values, so the key and type are fixed.'
                                : 'The key is used in imports and cannot contain spaces.'
                        }
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField
                                label="Label"
                                htmlFor="label"
                                error={errors.label}
                            >
                                <Input
                                    id="label"
                                    value={form.data.label}
                                    onChange={(e) =>
                                        form.setData('label', e.target.value)
                                    }
                                    required
                                    maxLength={100}
                                />
                            </FormField>
                            <FormField
                                label="Key"
                                htmlFor="key"
                                error={errors.key}
                                hint={
                                    field
                                        ? undefined
                                        : 'Leave empty to create it from the label.'
                                }
                            >
                                <Input
                                    id="key"
                                    className="font-mono"
                                    value={form.data.key}
                                    onChange={(e) =>
                                        form.setData(
                                            'key',
                                            e.target.value.toLowerCase(),
                                        )
                                    }
                                    disabled={locked}
                                    maxLength={60}
                                />
                            </FormField>
                            <FormField
                                label="Type"
                                htmlFor="type"
                                error={errors.type}
                            >
                                <NativeSelect
                                    id="type"
                                    value={form.data.type}
                                    onChange={(e) =>
                                        form.setData('type', e.target.value)
                                    }
                                    disabled={locked}
                                >
                                    {types.map((t) => (
                                        <option key={t.value} value={t.value}>
                                            {t.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>
                            <FormField
                                label="Order"
                                htmlFor="sort_order"
                                error={errors.sort_order}
                            >
                                <Input
                                    id="sort_order"
                                    type="number"
                                    min={0}
                                    value={form.data.sort_order}
                                    onChange={(e) =>
                                        form.setData(
                                            'sort_order',
                                            Number(e.target.value),
                                        )
                                    }
                                />
                            </FormField>
                        </div>
                    </FormSection>

                    {type?.has_options && (
                        <FormSection
                            title="Options"
                            description="Removed options are archived, not deleted, so existing values still show."
                        >
                            <InputError message={errors.options} />
                            {form.data.options.map((option, index) => (
                                <div
                                    key={index}
                                    className="flex items-center gap-2"
                                >
                                    <Input
                                        value={option.label}
                                        onChange={(e) =>
                                            setOption(index, {
                                                label: e.target.value,
                                            })
                                        }
                                        placeholder="Option label"
                                        className={
                                            option.archived
                                                ? 'opacity-60'
                                                : undefined
                                        }
                                    />
                                    <label className="flex shrink-0 items-center gap-1 text-xs text-muted-foreground">
                                        <Checkbox
                                            checked={option.archived}
                                            onCheckedChange={(c) =>
                                                setOption(index, {
                                                    archived: c === true,
                                                })
                                            }
                                        />
                                        Archived
                                    </label>
                                    {option.key === null && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            onClick={() =>
                                                form.setData(
                                                    'options',
                                                    form.data.options.filter(
                                                        (_, i) => i !== index,
                                                    ),
                                                )
                                            }
                                            aria-label="Remove option"
                                        >
                                            <X className="size-4" />
                                        </Button>
                                    )}
                                </div>
                            ))}
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                className="w-fit"
                                onClick={() =>
                                    form.setData('options', [
                                        ...form.data.options,
                                        {
                                            key: null,
                                            label: '',
                                            archived: false,
                                        },
                                    ])
                                }
                            >
                                <Plus className="size-4" /> Add option
                            </Button>
                        </FormSection>
                    )}

                    {(isNumber || isText) && (
                        <FormSection title="Limits">
                            {isNumber ? (
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <FormField
                                        label="Minimum"
                                        htmlFor="min"
                                        error={errors['validation.min']}
                                    >
                                        <Input
                                            id="min"
                                            type="number"
                                            step="any"
                                            value={form.data.validation.min}
                                            onChange={(e) =>
                                                setValidation(
                                                    'min',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </FormField>
                                    <FormField
                                        label="Maximum"
                                        htmlFor="max"
                                        error={errors['validation.max']}
                                    >
                                        <Input
                                            id="max"
                                            type="number"
                                            step="any"
                                            value={form.data.validation.max}
                                            onChange={(e) =>
                                                setValidation(
                                                    'max',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </FormField>
                                </div>
                            ) : (
                                <FormField
                                    label="Maximum length"
                                    htmlFor="max_length"
                                    error={errors['validation.max_length']}
                                >
                                    <Input
                                        id="max_length"
                                        type="number"
                                        min={1}
                                        max={5000}
                                        value={form.data.validation.max_length}
                                        onChange={(e) =>
                                            setValidation(
                                                'max_length',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </FormField>
                            )}
                        </FormSection>
                    )}

                    <FormSection title="Behaviour">
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.is_required}
                                onCheckedChange={(c) =>
                                    form.setData('is_required', c === true)
                                }
                            />
                            Required when creating or editing a lead (and in
                            imports when the column is mapped)
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.is_filterable}
                                onCheckedChange={(c) =>
                                    form.setData('is_filterable', c === true)
                                }
                            />
                            Can be used as a lead filter
                        </label>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.is_importable}
                                onCheckedChange={(c) =>
                                    form.setData('is_importable', c === true)
                                }
                            />
                            Can be filled from imported files
                        </label>
                        <FormField
                            label="Telecallers can"
                            htmlFor="telecaller_access"
                            error={errors.telecaller_access}
                            className="max-w-xs"
                        >
                            <NativeSelect
                                id="telecaller_access"
                                value={form.data.telecaller_access}
                                onChange={(e) =>
                                    form.setData(
                                        'telecaller_access',
                                        e.target.value,
                                    )
                                }
                            >
                                {accessLevels.map((a) => (
                                    <option key={a.value} value={a.value}>
                                        {a.value === 'hidden'
                                            ? 'Not see it'
                                            : a.value === 'read'
                                              ? 'See it'
                                              : 'See and edit it'}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                    </FormSection>

                    <div className="flex justify-end gap-2">
                        <Button variant="outline" asChild>
                            <Link href={CustomFieldController.index()}>
                                Cancel
                            </Link>
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {field ? 'Save field' : 'Create field'}
                        </Button>
                    </div>
                </form>
            </PageBody>
        </AppLayout>
    );
}
