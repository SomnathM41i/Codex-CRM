import { Head, useForm } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import LeadSettingsController from '@/actions/App/Http/Controllers/Organization/LeadSettingsController';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { PageBody, PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import {
    Table,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AppLayout from '@/layouts/app-layout';

type Status = {
    id: number;
    name: string;
    slug: string;
    stage: string;
    color: string | null;
    sort_order: number;
    is_default: boolean;
    is_system: boolean;
    is_active: boolean;
    leads_count: number;
};
type Source = {
    id: number;
    name: string;
    slug: string;
    is_system: boolean;
    is_active: boolean;
};
type Category = {
    id: number;
    name: string;
    slug: string;
    color: string | null;
    sort_order: number;
    is_active: boolean;
};

type Props = {
    statuses: Status[];
    sources: Source[];
    categories: Category[];
    stages: { value: string; label: string }[];
};

type Kind = 'status' | 'source' | 'category';

type LookupData = {
    name: string;
    stage: string;
    color: string;
    sort_order: number | '';
    is_default: boolean;
    is_active: boolean;
};

const urls = {
    status: {
        store: () => LeadSettingsController.storeStatus.url(),
        update: (id: number) => LeadSettingsController.updateStatus.url(id),
    },
    source: {
        store: () => LeadSettingsController.storeSource.url(),
        update: (id: number) => LeadSettingsController.updateSource.url(id),
    },
    category: {
        store: () => LeadSettingsController.storeCategory.url(),
        update: (id: number) => LeadSettingsController.updateCategory.url(id),
    },
};

export default function LeadSettings({
    statuses,
    sources,
    categories,
    stages,
}: Props) {
    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Lead settings',
                    href: LeadSettingsController.index(),
                },
            ]}
        >
            <Head title="Lead settings" />
            <PageBody>
                <PageHeader
                    title="Lead settings"
                    description="Values are never deleted: deactivate them instead, so existing leads keep their labels."
                />

                <Section
                    title="Statuses"
                    description="Each status belongs to a stage. Won and Lost close the lead and end its assignment."
                    action={
                        <LookupDialog
                            kind="status"
                            stages={stages}
                            trigger={<Button size="sm">Add status</Button>}
                        />
                    }
                >
                    <Table>
                        <TableHeader>
                            <tr>
                                <TableHead>Status</TableHead>
                                <TableHead>Stage</TableHead>
                                <TableHead className="text-right">
                                    Leads
                                </TableHead>
                                <TableHead>State</TableHead>
                                <TableHead />
                            </tr>
                        </TableHeader>
                        <tbody>
                            {statuses.map((s) => (
                                <TableRow key={s.id}>
                                    <TableCell>
                                        <span className="flex items-center gap-2 font-medium">
                                            <Swatch color={s.color} />
                                            {s.name}
                                            {s.is_default && (
                                                <Badge>Default</Badge>
                                            )}
                                            {s.is_system && (
                                                <Badge variant="secondary">
                                                    Built-in
                                                </Badge>
                                            )}
                                        </span>
                                    </TableCell>
                                    <TableCell className="capitalize">
                                        {s.stage}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {s.leads_count}
                                    </TableCell>
                                    <TableCell>
                                        <ActiveBadge active={s.is_active} />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <LookupDialog
                                            kind="status"
                                            stages={stages}
                                            item={s}
                                            trigger={
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                >
                                                    Edit
                                                </Button>
                                            }
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </tbody>
                    </Table>
                </Section>

                <Section
                    title="Sources"
                    description="Where leads come from."
                    action={
                        <LookupDialog
                            kind="source"
                            trigger={<Button size="sm">Add source</Button>}
                        />
                    }
                >
                    <Table>
                        <TableHeader>
                            <tr>
                                <TableHead>Source</TableHead>
                                <TableHead>State</TableHead>
                                <TableHead />
                            </tr>
                        </TableHeader>
                        <tbody>
                            {sources.map((s) => (
                                <TableRow key={s.id}>
                                    <TableCell>
                                        <span className="flex items-center gap-2 font-medium">
                                            {s.name}
                                            {s.is_system && (
                                                <Badge variant="secondary">
                                                    Built-in
                                                </Badge>
                                            )}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <ActiveBadge active={s.is_active} />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <LookupDialog
                                            kind="source"
                                            item={{
                                                ...s,
                                                color: null,
                                                sort_order: 0,
                                            }}
                                            trigger={
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                >
                                                    Edit
                                                </Button>
                                            }
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </tbody>
                    </Table>
                </Section>

                <Section
                    title="Categories"
                    description="One category per lead."
                    action={
                        <LookupDialog
                            kind="category"
                            trigger={<Button size="sm">Add category</Button>}
                        />
                    }
                >
                    <Table>
                        <TableHeader>
                            <tr>
                                <TableHead>Category</TableHead>
                                <TableHead>State</TableHead>
                                <TableHead />
                            </tr>
                        </TableHeader>
                        <tbody>
                            {categories.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={3}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        No categories yet.
                                    </td>
                                </tr>
                            )}
                            {categories.map((c) => (
                                <TableRow key={c.id}>
                                    <TableCell>
                                        <span className="flex items-center gap-2 font-medium">
                                            <Swatch color={c.color} />
                                            {c.name}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <ActiveBadge active={c.is_active} />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <LookupDialog
                                            kind="category"
                                            item={c}
                                            trigger={
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                >
                                                    Edit
                                                </Button>
                                            }
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </tbody>
                    </Table>
                </Section>
            </PageBody>
        </AppLayout>
    );
}

function Section({
    title,
    description,
    action,
    children,
}: {
    title: string;
    description: string;
    action: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="space-y-3">
            <div className="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 className="font-medium">{title}</h2>
                    <p className="text-sm text-muted-foreground">
                        {description}
                    </p>
                </div>
                {action}
            </div>
            {children}
        </section>
    );
}

function Swatch({ color }: { color: string | null }) {
    return (
        <span
            className="inline-block size-3 rounded-full border"
            style={{ backgroundColor: color ?? 'transparent' }}
        />
    );
}

function ActiveBadge({ active }: { active: boolean }) {
    return (
        <Badge variant={active ? 'secondary' : 'outline'}>
            {active ? 'Active' : 'Inactive'}
        </Badge>
    );
}

type Item = {
    id: number;
    name: string;
    stage?: string;
    color: string | null;
    sort_order: number;
    is_default?: boolean;
    is_system?: boolean;
    is_active: boolean;
};

function LookupDialog({
    kind,
    item,
    stages = [],
    trigger,
}: {
    kind: Kind;
    item?: Item;
    stages?: { value: string; label: string }[];
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm<LookupData>({
        name: item?.name ?? '',
        stage: item?.stage ?? 'open',
        color: item?.color ?? '',
        sort_order: item?.sort_order ?? '',
        is_default: item?.is_default ?? false,
        is_active: item?.is_active ?? true,
    });
    const noun =
        kind === 'status'
            ? 'status'
            : kind === 'source'
              ? 'source'
              : 'category';
    const errors = form.errors as Partial<Record<string, string>>;

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((data) => {
            const payload: Record<string, unknown> = {
                name: data.name,
                is_active: data.is_active,
            };

            if (kind !== 'source') {
                payload.color = data.color || null;
                payload.sort_order =
                    data.sort_order === '' ? null : data.sort_order;
            }

            if (kind === 'status') {
                payload.stage = data.stage;
                payload.is_default = data.is_default;
            }

            return payload as LookupData;
        });

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);

                if (!item) {
                    form.reset();
                }
            },
        };

        if (item) {
            form.put(urls[kind].update(item.id), options);
        } else {
            form.post(urls[kind].store(), options);
        }
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);
                form.clearErrors();
            }}
        >
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <form className="space-y-4" onSubmit={submit}>
                    <DialogHeader>
                        <DialogTitle>
                            {item ? `Edit ${noun}` : `Add ${noun}`}
                        </DialogTitle>
                    </DialogHeader>
                    <FormField
                        label="Name"
                        htmlFor={`${kind}-name`}
                        error={errors.name}
                    >
                        <Input
                            id={`${kind}-name`}
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            required
                            maxLength={60}
                        />
                    </FormField>
                    {kind === 'status' && (
                        <FormField
                            label="Stage"
                            htmlFor="stage"
                            error={errors.stage}
                            hint={
                                item?.is_system
                                    ? 'Built-in statuses keep their stage.'
                                    : 'Cannot change while leads use this status.'
                            }
                        >
                            <NativeSelect
                                id="stage"
                                value={form.data.stage}
                                onChange={(e) =>
                                    form.setData('stage', e.target.value)
                                }
                                disabled={item?.is_system}
                            >
                                {stages.map((stage) => (
                                    <option
                                        key={stage.value}
                                        value={stage.value}
                                    >
                                        {stage.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                    )}
                    {kind !== 'source' && (
                        <div className="grid grid-cols-2 gap-4">
                            <FormField
                                label="Colour"
                                htmlFor={`${kind}-color`}
                                error={errors.color}
                            >
                                <Input
                                    id={`${kind}-color`}
                                    type="color"
                                    value={form.data.color || '#9ca3af'}
                                    onChange={(e) =>
                                        form.setData('color', e.target.value)
                                    }
                                    className="h-9 p-1"
                                />
                            </FormField>
                            <FormField
                                label="Order"
                                htmlFor={`${kind}-order`}
                                error={errors.sort_order}
                            >
                                <Input
                                    id={`${kind}-order`}
                                    type="number"
                                    min={0}
                                    value={form.data.sort_order}
                                    onChange={(e) =>
                                        form.setData(
                                            'sort_order',
                                            e.target.value === ''
                                                ? ''
                                                : Number(e.target.value),
                                        )
                                    }
                                />
                            </FormField>
                        </div>
                    )}
                    {kind === 'status' && (
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.is_default}
                                onCheckedChange={(c) =>
                                    form.setData('is_default', c === true)
                                }
                                disabled={item?.is_default}
                            />
                            Default status for new leads
                        </label>
                    )}
                    <InputError message={errors.is_default} />
                    <label className="flex items-center gap-2 text-sm">
                        <Checkbox
                            checked={form.data.is_active}
                            onCheckedChange={(c) =>
                                form.setData('is_active', c === true)
                            }
                            disabled={item?.is_system || item?.is_default}
                        />
                        Active
                    </label>
                    <InputError message={errors.is_active} />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Save
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
