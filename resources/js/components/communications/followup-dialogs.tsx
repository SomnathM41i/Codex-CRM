import { useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import FollowupController from '@/actions/App/Http/Controllers/Organization/FollowupController';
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
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime, toLocalInput } from '@/lib/format';
import type { FollowupItem } from '@/types';

/** Tomorrow at the same time, rounded to the hour: a sensible default. */
function defaultTime(timeZone?: string | null): string {
    const at = new Date(Date.now() + 24 * 60 * 60 * 1000);
    at.setMinutes(0, 0, 0);

    return toLocalInput(at, timeZone);
}

export function FollowupTimeField({
    id,
    value,
    onChange,
    error,
    timeZone,
    label = 'When',
    required = true,
}: {
    id: string;
    value: string;
    onChange: (value: string) => void;
    error?: string;
    timeZone?: string | null;
    label?: string;
    required?: boolean;
}) {
    return (
        <FormField
            label={label}
            htmlFor={id}
            error={error}
            hint={timeZone ? `Times are in ${timeZone}.` : undefined}
        >
            <Input
                id={id}
                type="datetime-local"
                value={value}
                min={toLocalInput(new Date(), timeZone)}
                onChange={(e) => onChange(e.target.value)}
                required={required}
                className="w-60"
            />
        </FormField>
    );
}

export function ScheduleFollowupDialog({
    leadId,
    timeZone,
    trigger,
}: {
    leadId: number;
    timeZone?: string | null;
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ scheduled_at: defaultTime(timeZone), notes: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(FollowupController.store(leadId), {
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

                if (value) {
                    form.setData('scheduled_at', defaultTime(timeZone));
                }
            }}
        >
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Schedule a follow-up</DialogTitle>
                        <DialogDescription>
                            It goes to whoever works this lead now and moves
                            with the lead if it is reassigned.
                        </DialogDescription>
                    </DialogHeader>
                    <FollowupTimeField
                        id="scheduled_at"
                        value={form.data.scheduled_at}
                        onChange={(v) => form.setData('scheduled_at', v)}
                        error={form.errors.scheduled_at}
                        timeZone={timeZone}
                    />
                    <FormField
                        label="What to do"
                        htmlFor="followup_notes"
                        error={form.errors.notes}
                    >
                        <Textarea
                            id="followup_notes"
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                            maxLength={2000}
                        />
                    </FormField>
                    <InputError message={leadError(form.errors)} />
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Schedule
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function CompleteFollowupDialog({
    followup,
    timeZone,
    trigger,
}: {
    followup: FollowupItem;
    timeZone?: string | null;
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ notes: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(FollowupController.complete(followup.id), {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Complete this follow-up?</DialogTitle>
                        <DialogDescription>
                            Scheduled for{' '}
                            {formatDateTime(followup.scheduled_at, timeZone)}.
                            To record a call at the same time, use “Log call”
                            instead and pick this follow-up there.
                        </DialogDescription>
                    </DialogHeader>
                    <FormField
                        label="Outcome (optional)"
                        htmlFor="completion_notes"
                        error={form.errors.notes}
                    >
                        <Textarea
                            id="completion_notes"
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                            maxLength={2000}
                        />
                    </FormField>
                    <InputError message={leadError(form.errors)} />
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Mark complete
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function CancelFollowupDialog({
    followup,
    timeZone,
    trigger,
}: {
    followup: FollowupItem;
    timeZone?: string | null;
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ reason: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(FollowupController.cancel(followup.id), {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Cancel this follow-up?</DialogTitle>
                        <DialogDescription>
                            Scheduled for{' '}
                            {formatDateTime(followup.scheduled_at, timeZone)}.
                            It stays in the lead's history as cancelled.
                        </DialogDescription>
                    </DialogHeader>
                    <FormField
                        label="Reason"
                        htmlFor="cancel_reason"
                        error={form.errors.reason}
                    >
                        <Textarea
                            id="cancel_reason"
                            value={form.data.reason}
                            onChange={(e) =>
                                form.setData('reason', e.target.value)
                            }
                            required
                            minLength={3}
                            maxLength={500}
                        />
                    </FormField>
                    <InputError message={leadError(form.errors)} />
                    <DialogFooter>
                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={form.processing}
                        >
                            Cancel follow-up
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export function RescheduleFollowupDialog({
    followup,
    timeZone,
    trigger,
}: {
    followup: FollowupItem;
    timeZone?: string | null;
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ scheduled_at: defaultTime(timeZone), notes: '' });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(FollowupController.reschedule(followup.id), {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset();
            },
        });
    };

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Reschedule</DialogTitle>
                        <DialogDescription>
                            The follow-up of{' '}
                            {formatDateTime(followup.scheduled_at, timeZone)} is
                            cancelled as “rescheduled” and a new one is created.
                        </DialogDescription>
                    </DialogHeader>
                    <FollowupTimeField
                        id="reschedule_at"
                        value={form.data.scheduled_at}
                        onChange={(v) => form.setData('scheduled_at', v)}
                        error={form.errors.scheduled_at}
                        timeZone={timeZone}
                        label="New time"
                    />
                    <FormField
                        label="What to do"
                        htmlFor="reschedule_notes"
                        error={form.errors.notes}
                        hint="Leave empty to keep the current notes."
                    >
                        <Textarea
                            id="reschedule_notes"
                            value={form.data.notes}
                            placeholder={followup.notes ?? ''}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                            maxLength={2000}
                        />
                    </FormField>
                    <InputError message={leadError(form.errors)} />
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Reschedule
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

/** Errors about the lead or follow-up as a whole (not a single field). */
export function leadError(
    errors: Record<string, string | undefined>,
): string | undefined {
    return errors.followup ?? errors.lead;
}

export function FollowupActions({
    followup,
    timeZone,
}: {
    followup: FollowupItem;
    timeZone?: string | null;
}) {
    return (
        <div className="flex flex-wrap gap-1">
            <CompleteFollowupDialog
                followup={followup}
                timeZone={timeZone}
                trigger={
                    <Button size="sm" variant="outline">
                        Complete
                    </Button>
                }
            />
            <RescheduleFollowupDialog
                followup={followup}
                timeZone={timeZone}
                trigger={
                    <Button size="sm" variant="ghost">
                        Reschedule
                    </Button>
                }
            />
            <CancelFollowupDialog
                followup={followup}
                timeZone={timeZone}
                trigger={
                    <Button size="sm" variant="ghost">
                        Cancel
                    </Button>
                }
            />
        </div>
    );
}
