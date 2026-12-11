import { useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import AssignmentController from '@/actions/App/Http/Controllers/Organization/AssignmentController';
import type { RecipientValue } from '@/components/assignments/recipient-picker';
import { RecipientPicker } from '@/components/assignments/recipient-picker';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import type { AssignOptions, AssignSource } from '@/types';

function useDialog() {
    const [open, setOpen] = useState(false);

    return { open, setOpen };
}

function DaysField({
    value,
    onChange,
    error,
    max,
    label = 'Days',
    hint,
}: {
    value: number | '';
    onChange: (value: number | '') => void;
    error?: string;
    max: number;
    label?: string;
    hint?: string;
}) {
    return (
        <FormField label={label} htmlFor="days" error={error} hint={hint}>
            <Input
                id="days"
                type="number"
                min={1}
                max={max}
                value={value}
                onChange={(e) =>
                    onChange(e.target.value ? Number(e.target.value) : '')
                }
                required
                className="w-32"
            />
        </FormField>
    );
}

function ReasonField({
    value,
    onChange,
    error,
}: {
    value: string;
    onChange: (value: string) => void;
    error?: string;
}) {
    return (
        <FormField
            label="Reason"
            htmlFor="reason"
            error={error}
            hint="Shown in the lead's history and saved in the audit log."
        >
            <Textarea
                id="reason"
                value={value}
                onChange={(e) => onChange(e.target.value)}
                required
                minLength={3}
                maxLength={500}
            />
        </FormField>
    );
}

/** Assign, allocate or distribute the given leads. */
export function AssignDialog({
    trigger,
    leadIds,
    source,
    options,
    manual = false,
    onDone,
}: {
    trigger: ReactNode;
    leadIds: number[];
    source: AssignSource;
    options: AssignOptions;
    manual?: boolean;
    onDone?: () => void;
}) {
    const { open, setOpen } = useDialog();
    const form = useForm({
        kind: 'telecaller' as RecipientValue['kind'],
        source,
        mode: 'selection',
        lead_ids: leadIds,
        recipients: [] as number[],
        team_id: '' as number | '',
        days: options.defaultDays as number | '',
        manual,
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            source,
            lead_ids: leadIds,
            team_id: data.team_id === '' ? null : data.team_id,
            days: data.kind === 'telecaller' ? data.days : null,
        }));
        form.submit(AssignmentController.store(), {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
                onDone?.();
            },
        });
    };

    const ready = form.data.recipients.length > 0 || form.data.team_id !== '';
    const count = leadIds.length;

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);
                form.clearErrors();
            }}
        >
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="sm:max-w-lg">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {source === 'allocation'
                                ? 'Give to telecallers'
                                : 'Assign leads'}
                        </DialogTitle>
                        <DialogDescription>
                            {count === 1 ? '1 lead' : `${count} leads`}{' '}
                            selected. Leads someone else takes in the meantime
                            are skipped.
                        </DialogDescription>
                    </DialogHeader>
                    <RecipientPicker
                        options={options}
                        source={source}
                        value={{
                            kind: form.data.kind,
                            recipients: form.data.recipients,
                            team_id: form.data.team_id,
                        }}
                        onChange={(v) =>
                            form.setData({
                                ...form.data,
                                kind: v.kind,
                                recipients: v.recipients,
                                team_id: v.team_id,
                            })
                        }
                    />
                    <InputError message={form.errors.recipients} />
                    <InputError message={form.errors.team_id} />
                    <InputError message={form.errors.lead_ids} />
                    {form.data.kind === 'telecaller' && (
                        <DaysField
                            value={form.data.days}
                            onChange={(v) => form.setData('days', v)}
                            error={form.errors.days}
                            max={options.maxDays}
                            hint={`The telecaller loses access exactly this many days from now. Up to ${options.maxDays}.`}
                        />
                    )}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            disabled={form.processing || !ready}
                        >
                            {form.data.kind === 'manager_allocation'
                                ? 'Allocate'
                                : 'Assign'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

const destinations = [
    {
        value: 'review',
        label: 'Review queue',
        hint: "The team's managers decide what happens next.",
    },
    {
        value: 'hold',
        label: 'On hold',
        hint: 'Kept aside under your name; nobody works it.',
    },
    {
        value: 'pool',
        label: 'Back to the pool',
        hint: 'Available to assign again straight away.',
    },
];

/** Revoke one lead's assignment (url) or many (leadIds with the bulk url). */
export function RevokeDialog({
    trigger,
    leadId,
    leadIds,
    onDone,
}: {
    trigger: ReactNode;
    leadId?: number;
    leadIds?: number[];
    onDone?: () => void;
}) {
    const { open, setOpen } = useDialog();
    const form = useForm({ reason: '', destination: 'review' });
    const bulk = leadId === undefined;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) =>
            bulk ? { ...data, lead_ids: leadIds } : data,
        );
        form.submit(
            bulk
                ? AssignmentController.revokeMany()
                : AssignmentController.revoke(leadId),
            {
                preserveScroll: true,
                onSuccess: () => {
                    setOpen(false);
                    form.reset();
                    onDone?.();
                },
            },
        );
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
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {bulk
                                ? `Revoke ${leadIds?.length ?? 0} assignments?`
                                : 'Revoke this assignment?'}
                        </DialogTitle>
                        <DialogDescription>
                            The telecaller loses access immediately. Pending
                            follow-ups stay with the lead for its next
                            telecaller.
                        </DialogDescription>
                    </DialogHeader>
                    <fieldset className="space-y-2">
                        <legend className="mb-1 text-sm font-medium">
                            Where does the lead go?
                        </legend>
                        {destinations.map((d) => (
                            <label key={d.value} className="flex gap-2 text-sm">
                                <input
                                    type="radio"
                                    name="destination"
                                    value={d.value}
                                    checked={form.data.destination === d.value}
                                    onChange={() =>
                                        form.setData('destination', d.value)
                                    }
                                    className="mt-1"
                                />
                                <span>
                                    {d.label}
                                    <span className="block text-xs text-muted-foreground">
                                        {d.hint}
                                    </span>
                                </span>
                            </label>
                        ))}
                    </fieldset>
                    <ReasonField
                        value={form.data.reason}
                        onChange={(v) => form.setData('reason', v)}
                        error={form.errors.reason}
                    />
                    <InputError message={errorOf(form.errors, 'lead_ids')} />
                    <InputError message={errorOf(form.errors, 'lead')} />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={form.processing}
                        >
                            Revoke
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function ExtendDialog({
    trigger,
    leadId,
    options,
}: {
    trigger: ReactNode;
    leadId: number;
    options: AssignOptions;
}) {
    const { open, setOpen } = useDialog();
    const form = useForm({ days: 1 as number | '', reason: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(AssignmentController.extend(leadId), {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });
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
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Extend the assignment</DialogTitle>
                        <DialogDescription>
                            Adds days to the current expiry (or to now, if it
                            has already passed). The original expiry stays on
                            record.
                        </DialogDescription>
                    </DialogHeader>
                    <DaysField
                        label="Extra days"
                        value={form.data.days}
                        onChange={(v) => form.setData('days', v)}
                        error={form.errors.days}
                        max={options.maxDays}
                    />
                    <ReasonField
                        value={form.data.reason}
                        onChange={(v) => form.setData('reason', v)}
                        error={form.errors.reason}
                    />
                    <InputError message={errorOf(form.errors, 'lead')} />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Extend
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function ReassignDialog({
    trigger,
    leadId,
    options,
}: {
    trigger: ReactNode;
    leadId: number;
    options: AssignOptions;
}) {
    const { open, setOpen } = useDialog();
    const form = useForm({
        telecaller_id: '' as number | '',
        days: options.defaultDays as number | '',
        reason: '',
    });
    // Managers reassign within the teams they manage; the admin to anyone.
    const telecallers = options.pool
        ? options.telecallers
        : options.telecallers.filter((t) => t.managed);

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(AssignmentController.reassign(leadId), {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });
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
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Reassign the lead</DialogTitle>
                        <DialogDescription>
                            The current telecaller loses access now. The new
                            assignment starts today, and pending follow-ups move
                            to the new telecaller.
                        </DialogDescription>
                    </DialogHeader>
                    <FormField
                        label="New telecaller"
                        htmlFor="telecaller"
                        error={form.errors.telecaller_id}
                    >
                        <NativeSelect
                            id="telecaller"
                            value={form.data.telecaller_id}
                            onChange={(e) =>
                                form.setData(
                                    'telecaller_id',
                                    e.target.value
                                        ? Number(e.target.value)
                                        : '',
                                )
                            }
                            required
                        >
                            <option value="">Choose…</option>
                            {telecallers.map((t) => (
                                <option key={t.id} value={t.id}>
                                    {t.name} ({t.team})
                                </option>
                            ))}
                        </NativeSelect>
                    </FormField>
                    <DaysField
                        value={form.data.days}
                        onChange={(v) => form.setData('days', v)}
                        error={form.errors.days}
                        max={options.maxDays}
                    />
                    <ReasonField
                        value={form.data.reason}
                        onChange={(v) => form.setData('reason', v)}
                        error={form.errors.reason}
                    />
                    <InputError message={errorOf(form.errors, 'lead')} />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Reassign
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Errors for keys the form does not hold, e.g. "lead" (no active assignment any more). */
function errorOf(errors: object, key: string): string | undefined {
    return (errors as Record<string, string | undefined>)[key];
}
