import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import LeadController from '@/actions/App/Http/Controllers/Organization/LeadController';
import { FormField, FormSection } from '@/components/form-field';
import type { CustomValue } from '@/components/leads/custom-field-input';
import { CustomFieldInput } from '@/components/leads/custom-field-input';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/app-layout';
import type {
    CustomFieldUi,
    LeadAbilities,
    LeadDetail,
    LeadOptions,
} from '@/types';

type EditableLead = LeadDetail & {
    lead_status_id: number;
    lead_source_id: number;
    lead_category_id: number | null;
    mobile_raw: string;
    custom: Record<string, CustomValue>;
};

type FormData = {
    name: string;
    mobile: string;
    email: string;
    location: string;
    lead_source_id: number | '';
    lead_category_id: number | '';
    lead_status_id: number | '';
    temperature: string;
    custom: Record<string, CustomValue>;
};

export default function LeadForm({
    lead,
    options,
    customFields,
    abilities,
    defaultStatusId,
    defaultSourceId,
}: {
    lead: EditableLead | null;
    options: LeadOptions;
    customFields: CustomFieldUi[];
    abilities: LeadAbilities;
    defaultStatusId?: number | null;
    defaultSourceId?: number | null;
}) {
    const creating = lead === null;
    const form = useForm<FormData>({
        name: lead?.name ?? '',
        mobile: lead?.mobile ?? '',
        email: lead?.email ?? '',
        location: lead?.location ?? '',
        lead_source_id: lead?.lead_source_id ?? defaultSourceId ?? '',
        lead_category_id: lead?.lead_category_id ?? '',
        lead_status_id: lead?.lead_status_id ?? defaultStatusId ?? '',
        temperature: lead?.temperature ?? '',
        custom: Object.fromEntries(
            customFields.map((f) => [f.key, lead?.custom[f.key] ?? null]),
        ),
    });
    const errors = form.errors as Record<string, string | undefined>;
    const statuses = creating
        ? options.statuses.filter((s) => s.stage === 'open')
        : options.statuses;
    const closed = lead?.closed_at != null;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => {
            const out: Record<string, unknown> = { custom: data.custom };

            if (abilities.identity) {
                Object.assign(out, {
                    name: data.name,
                    mobile: data.mobile,
                    email: data.email || null,
                });
            }

            if (abilities.details) {
                Object.assign(out, {
                    location: data.location || null,
                    lead_source_id: data.lead_source_id,
                    lead_category_id: data.lead_category_id || null,
                });
            }

            if (abilities.status) {
                out.temperature = data.temperature || null;

                if (!closed) {
                    out.lead_status_id = data.lead_status_id;
                }
            }

            return out as FormData;
        });
        form.submit(
            creating ? LeadController.store() : LeadController.update(lead.id),
        );
    };

    const title = creating ? 'New lead' : `Edit ${lead.name}`;

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Leads', href: LeadController.index() },
                ...(creating
                    ? [{ title: 'New lead', href: LeadController.create() }]
                    : [
                          {
                              title: lead.name,
                              href: LeadController.show(lead.id),
                          },
                          { title: 'Edit', href: LeadController.edit(lead.id) },
                      ]),
            ]}
        >
            <Head title={title} />
            <PageBody>
                <PageHeader
                    title={title}
                    description={
                        creating
                            ? 'The lead goes to the pool, ready to be assigned.'
                            : 'Only the fields you are allowed to change are shown.'
                    }
                />
                <form onSubmit={submit} className="space-y-6">
                    <FormSection
                        title="Contact"
                        description={
                            abilities.identity
                                ? 'The mobile number must be unique in your organization. Numbers from other countries need their + country code.'
                                : 'You cannot change these. Use “Request a correction” on the lead page.'
                        }
                    >
                        <FormField
                            label="Name"
                            htmlFor="name"
                            error={errors.name}
                        >
                            <Input
                                id="name"
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                disabled={!abilities.identity}
                                required
                                maxLength={150}
                            />
                        </FormField>
                        <FormField
                            label="Mobile"
                            htmlFor="mobile"
                            error={errors.mobile}
                        >
                            <Input
                                id="mobile"
                                type="tel"
                                value={form.data.mobile}
                                onChange={(e) =>
                                    form.setData('mobile', e.target.value)
                                }
                                disabled={!abilities.identity}
                                required
                            />
                        </FormField>
                        <FormField
                            label="Email"
                            htmlFor="email"
                            error={errors.email}
                        >
                            <Input
                                id="email"
                                type="email"
                                value={form.data.email}
                                onChange={(e) =>
                                    form.setData('email', e.target.value)
                                }
                                disabled={!abilities.identity}
                            />
                        </FormField>
                    </FormSection>

                    {abilities.details && (
                        <FormSection title="Details">
                            <FormField
                                label="Location"
                                htmlFor="location"
                                error={errors.location}
                            >
                                <Input
                                    id="location"
                                    value={form.data.location}
                                    onChange={(e) =>
                                        form.setData('location', e.target.value)
                                    }
                                    maxLength={191}
                                />
                            </FormField>
                            <FormField
                                label="Source"
                                htmlFor="source"
                                error={errors.lead_source_id}
                            >
                                <NativeSelect
                                    id="source"
                                    value={form.data.lead_source_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'lead_source_id',
                                            e.target.value
                                                ? Number(e.target.value)
                                                : '',
                                        )
                                    }
                                    required
                                >
                                    <option value="">Choose…</option>
                                    {options.sources.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>
                            <FormField
                                label="Category"
                                htmlFor="category"
                                error={errors.lead_category_id}
                            >
                                <NativeSelect
                                    id="category"
                                    value={form.data.lead_category_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'lead_category_id',
                                            e.target.value
                                                ? Number(e.target.value)
                                                : '',
                                        )
                                    }
                                >
                                    <option value="">None</option>
                                    {options.categories.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>
                        </FormSection>
                    )}

                    {abilities.status && (
                        <FormSection
                            title="Progress"
                            description={
                                closed
                                    ? 'This lead is closed, so its status cannot change.'
                                    : 'Choosing a won or lost status closes the lead.'
                            }
                        >
                            <FormField
                                label="Status"
                                htmlFor="status"
                                error={errors.lead_status_id}
                            >
                                <NativeSelect
                                    id="status"
                                    value={form.data.lead_status_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'lead_status_id',
                                            Number(e.target.value),
                                        )
                                    }
                                    disabled={closed}
                                    required
                                >
                                    {statuses.map((s) => (
                                        <option key={s.id} value={s.id}>
                                            {s.name}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>
                            <FormField
                                label="Temperature"
                                htmlFor="temperature"
                                error={errors.temperature}
                            >
                                <NativeSelect
                                    id="temperature"
                                    value={form.data.temperature}
                                    onChange={(e) =>
                                        form.setData(
                                            'temperature',
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="">Not rated</option>
                                    {options.temperatures.map((t) => (
                                        <option key={t.value} value={t.value}>
                                            {t.label}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </FormField>
                        </FormSection>
                    )}

                    {customFields.length > 0 && (
                        <FormSection title="More details">
                            {customFields.map((field) => (
                                <FormField
                                    key={field.key}
                                    label={`${field.label}${field.required ? ' *' : ''}`}
                                    htmlFor={`custom-${field.key}`}
                                    error={errors[`custom.${field.key}`]}
                                >
                                    <CustomFieldInput
                                        id={`custom-${field.key}`}
                                        field={field}
                                        value={
                                            form.data.custom[field.key] ?? null
                                        }
                                        onChange={(value) =>
                                            form.setData('custom', {
                                                ...form.data.custom,
                                                [field.key]: value,
                                            })
                                        }
                                    />
                                </FormField>
                            ))}
                        </FormSection>
                    )}

                    <div className="flex justify-end gap-2">
                        <Button variant="outline" asChild>
                            <Link
                                href={
                                    creating
                                        ? LeadController.index()
                                        : LeadController.show(lead.id)
                                }
                            >
                                Cancel
                            </Link>
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing && <Spinner />}
                            {creating ? 'Create lead' : 'Save'}
                        </Button>
                    </div>
                </form>
            </PageBody>
        </AppLayout>
    );
}
