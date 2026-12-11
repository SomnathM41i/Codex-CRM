import { useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import ReviewController from '@/actions/App/Http/Controllers/Organization/ReviewController';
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
import type { AssignOptions } from '@/types';

export type ReviewAction = 'reassign' | 'hold' | 'release' | 'pool';

const copy: Record<
    ReviewAction,
    { title: string; description: string; confirm: string }
> = {
    reassign: {
        title: 'Reassign',
        description:
            'Each lead gets a new assignment starting now. Pending follow-ups move with the lead.',
        confirm: 'Reassign',
    },
    hold: {
        title: 'Put on hold',
        description:
            'Nobody works these leads until you release, reassign or return them.',
        confirm: 'Put on hold',
    },
    release: {
        title: 'Release the hold',
        description: 'The leads go back to pending review.',
        confirm: 'Release',
    },
    pool: {
        title: 'Return to the pool',
        description:
            'The leads become available to assign again. Pending follow-ups wait for the next telecaller.',
        confirm: 'Return to pool',
    },
};

/** One review decision for one or many reviews. */
export function ReviewDecisionDialog({
    trigger,
    action,
    reviewIds,
    options,
    onDone,
}: {
    trigger: ReactNode;
    action: ReviewAction;
    reviewIds: number[];
    options: AssignOptions | null;
    onDone?: () => void;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        action,
        review_ids: reviewIds,
        kind: 'telecaller' as RecipientValue['kind'],
        recipients: [] as number[],
        team_id: '' as number | '',
        days: (options?.defaultDays ?? 1) as number | '',
        reason: '',
    });
    const text = copy[action];
    const errors = form.errors as Record<string, string | undefined>;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            action,
            review_ids: reviewIds,
            recipients: data.recipients,
            team_id: data.team_id === '' ? null : data.team_id,
            days: action === 'reassign' ? data.days : null,
            reason: data.reason || null,
        }));
        form.submit(ReviewController.decide(), {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
                onDone?.();
            },
        });
    };

    const ready =
        action !== 'reassign' ||
        form.data.recipients.length > 0 ||
        form.data.team_id !== '';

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
                            {text.title}
                            {reviewIds.length > 1
                                ? ` ${reviewIds.length} leads`
                                : ''}
                        </DialogTitle>
                        <DialogDescription>
                            {text.description}
                        </DialogDescription>
                    </DialogHeader>

                    {action === 'reassign' && options && (
                        <>
                            <RecipientPicker
                                options={options}
                                source="pool"
                                allowAllocation={false}
                                value={{
                                    kind: 'telecaller',
                                    recipients: form.data.recipients,
                                    team_id: form.data.team_id,
                                }}
                                onChange={(v) =>
                                    form.setData({
                                        ...form.data,
                                        recipients: v.recipients,
                                        team_id: v.team_id,
                                    })
                                }
                            />
                            <InputError message={errors.recipients} />
                            <InputError message={errors.team_id} />
                            <FormField
                                label="Days"
                                htmlFor="review-days"
                                error={errors.days}
                                hint={`Access ends exactly this many days from now (max ${options.maxDays}).`}
                            >
                                <Input
                                    id="review-days"
                                    type="number"
                                    min={1}
                                    max={options.maxDays}
                                    value={form.data.days}
                                    onChange={(e) =>
                                        form.setData(
                                            'days',
                                            e.target.value
                                                ? Number(e.target.value)
                                                : '',
                                        )
                                    }
                                    required
                                    className="w-32"
                                />
                            </FormField>
                        </>
                    )}

                    {action !== 'release' && (
                        <FormField
                            label={
                                action === 'hold'
                                    ? 'Reason'
                                    : 'Reason (optional)'
                            }
                            htmlFor="review-reason"
                            error={errors.reason}
                            hint="Shown in the lead's history."
                        >
                            <Textarea
                                id="review-reason"
                                value={form.data.reason}
                                onChange={(e) =>
                                    form.setData('reason', e.target.value)
                                }
                                required={action === 'hold'}
                                minLength={action === 'hold' ? 3 : undefined}
                                maxLength={500}
                            />
                        </FormField>
                    )}
                    <InputError message={errors.review_ids} />
                    <InputError message={errors.telecaller_id} />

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
                            {text.confirm}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Reopen a converted or lost lead: it goes on hold in the reopener's review queue. */
export function ReopenDialog({
    trigger,
    leadId,
    statuses,
}: {
    trigger: ReactNode;
    leadId: number;
    statuses: { id: number; name: string }[];
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        lead_status_id: (statuses[0]?.id ?? '') as number | '',
        reason: '',
    });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(ReviewController.reopen(leadId), {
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
                        <DialogTitle>Reopen this lead?</DialogTitle>
                        <DialogDescription>
                            It gets the status you choose and goes on hold in
                            your review queue; from there you can assign it. Its
                            history stays.
                        </DialogDescription>
                    </DialogHeader>
                    <FormField
                        label="New status"
                        htmlFor="reopen-status"
                        error={form.errors.lead_status_id}
                    >
                        <NativeSelect
                            id="reopen-status"
                            value={form.data.lead_status_id}
                            onChange={(e) =>
                                form.setData(
                                    'lead_status_id',
                                    e.target.value
                                        ? Number(e.target.value)
                                        : '',
                                )
                            }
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
                        label="Reason"
                        htmlFor="reopen-reason"
                        error={form.errors.reason}
                        hint="Shown in the lead's history and saved in the audit log."
                    >
                        <Textarea
                            id="reopen-reason"
                            value={form.data.reason}
                            onChange={(e) =>
                                form.setData('reason', e.target.value)
                            }
                            required
                            minLength={3}
                            maxLength={500}
                        />
                    </FormField>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Reopen
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
