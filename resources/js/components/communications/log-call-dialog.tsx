import { useForm } from '@inertiajs/react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import CommunicationController from '@/actions/App/Http/Controllers/Organization/CommunicationController';
import {
    FollowupTimeField,
    leadError,
} from '@/components/communications/followup-dialogs';
import { FormField } from '@/components/form-field';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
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
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime, toLocalInput } from '@/lib/format';
import type { FollowupItem, Option } from '@/types';

/**
 * Log a call. The caller is always the signed-in user. The same form can complete one of the
 * lead's pending follow-ups and schedule the next one.
 */
export function LogCallDialog({
    leadId,
    outcomes,
    pending,
    canSchedule,
    timeZone,
    trigger,
}: {
    leadId: number;
    outcomes: Option[];
    pending: FollowupItem[];
    canSchedule: boolean;
    timeZone?: string | null;
    trigger: ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const [scheduleNext, setScheduleNext] = useState(false);
    const form = useForm({
        called_at: '',
        minutes: '' as number | '',
        seconds: '' as number | '',
        outcome: '',
        customer_response: '',
        notes: '',
        complete_followup_id: '' as number | '',
        next_followup_at: '',
        next_followup_notes: '',
    });

    const reset = () => {
        form.reset();
        form.clearErrors();
        form.setData((data) => ({
            ...data,
            called_at: toLocalInput(new Date(), timeZone),
            complete_followup_id:
                pending.find((f) => f.overdue)?.id ?? pending[0]?.id ?? '',
        }));
        setScheduleNext(false);
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            called_at: data.called_at || null,
            duration_seconds:
                Number(data.minutes || 0) * 60 + Number(data.seconds || 0),
            outcome: data.outcome,
            customer_response: data.customer_response || null,
            notes: data.notes || null,
            complete_followup_id: data.complete_followup_id || null,
            next_followup_at: scheduleNext ? data.next_followup_at : null,
            next_followup_notes: scheduleNext
                ? data.next_followup_notes || null
                : null,
        }));
        form.submit(CommunicationController.storeCall(leadId), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
        });
    };

    const errors = form.errors as Record<string, string | undefined>;

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);

                if (value) {
                    reset();
                }
            }}
        >
            <DialogTrigger asChild>{trigger}</DialogTrigger>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Log a call</DialogTitle>
                        <DialogDescription>
                            Calls are kept in the lead's history and cannot be
                            edited later.
                        </DialogDescription>
                    </DialogHeader>

                    <FormField
                        label="Outcome"
                        htmlFor="outcome"
                        error={form.errors.outcome}
                    >
                        <NativeSelect
                            id="outcome"
                            value={form.data.outcome}
                            onChange={(e) =>
                                form.setData('outcome', e.target.value)
                            }
                            required
                        >
                            <option value="" disabled>
                                Choose…
                            </option>
                            {outcomes.map((o) => (
                                <option key={o.value} value={o.value}>
                                    {o.label}
                                </option>
                            ))}
                        </NativeSelect>
                    </FormField>

                    <div className="flex flex-wrap gap-4">
                        <FormField
                            label="When"
                            htmlFor="called_at"
                            error={form.errors.called_at}
                        >
                            <Input
                                id="called_at"
                                type="datetime-local"
                                value={form.data.called_at}
                                max={toLocalInput(new Date(), timeZone)}
                                onChange={(e) =>
                                    form.setData('called_at', e.target.value)
                                }
                                className="w-60"
                            />
                        </FormField>
                        <FormField
                            label="Duration"
                            htmlFor="minutes"
                            error={errors.duration_seconds}
                        >
                            <div className="flex items-center gap-2 text-sm">
                                <Input
                                    id="minutes"
                                    type="number"
                                    min={0}
                                    value={form.data.minutes}
                                    onChange={(e) =>
                                        form.setData(
                                            'minutes',
                                            e.target.value
                                                ? Number(e.target.value)
                                                : '',
                                        )
                                    }
                                    className="w-20"
                                    aria-label="Minutes"
                                />
                                min
                                <Input
                                    type="number"
                                    min={0}
                                    max={59}
                                    value={form.data.seconds}
                                    onChange={(e) =>
                                        form.setData(
                                            'seconds',
                                            e.target.value
                                                ? Number(e.target.value)
                                                : '',
                                        )
                                    }
                                    className="w-20"
                                    aria-label="Seconds"
                                />
                                s
                            </div>
                        </FormField>
                    </div>

                    <FormField
                        label="What the customer said"
                        htmlFor="customer_response"
                        error={form.errors.customer_response}
                    >
                        <Textarea
                            id="customer_response"
                            value={form.data.customer_response}
                            onChange={(e) =>
                                form.setData(
                                    'customer_response',
                                    e.target.value,
                                )
                            }
                            maxLength={2000}
                        />
                    </FormField>
                    <FormField
                        label="Notes"
                        htmlFor="call_notes"
                        error={form.errors.notes}
                    >
                        <Textarea
                            id="call_notes"
                            value={form.data.notes}
                            onChange={(e) =>
                                form.setData('notes', e.target.value)
                            }
                            maxLength={5000}
                        />
                    </FormField>

                    {pending.length > 0 && (
                        <FormField
                            label="This call completes"
                            htmlFor="complete_followup_id"
                            error={errors.complete_followup_id}
                        >
                            <NativeSelect
                                id="complete_followup_id"
                                value={form.data.complete_followup_id}
                                onChange={(e) =>
                                    form.setData(
                                        'complete_followup_id',
                                        e.target.value
                                            ? Number(e.target.value)
                                            : '',
                                    )
                                }
                            >
                                <option value="">No follow-up</option>
                                {pending.map((f) => (
                                    <option key={f.id} value={f.id}>
                                        {formatDateTime(
                                            f.scheduled_at,
                                            timeZone,
                                        )}
                                        {f.overdue ? ' (overdue)' : ''}
                                        {f.notes
                                            ? ` · ${f.notes.slice(0, 40)}`
                                            : ''}
                                    </option>
                                ))}
                            </NativeSelect>
                        </FormField>
                    )}

                    {canSchedule && (
                        <div className="space-y-3 rounded-lg border p-3">
                            <div className="flex items-center gap-2">
                                <Checkbox
                                    id="schedule_next"
                                    checked={scheduleNext}
                                    onCheckedChange={(v) =>
                                        setScheduleNext(v === true)
                                    }
                                />
                                <Label htmlFor="schedule_next">
                                    Schedule the next follow-up
                                </Label>
                            </div>
                            {scheduleNext && (
                                <>
                                    <FollowupTimeField
                                        id="next_followup_at"
                                        value={form.data.next_followup_at}
                                        onChange={(v) =>
                                            form.setData('next_followup_at', v)
                                        }
                                        error={form.errors.next_followup_at}
                                        timeZone={timeZone}
                                    />
                                    <FormField
                                        label="What to do"
                                        htmlFor="next_followup_notes"
                                        error={form.errors.next_followup_notes}
                                    >
                                        <Textarea
                                            id="next_followup_notes"
                                            value={
                                                form.data.next_followup_notes
                                            }
                                            onChange={(e) =>
                                                form.setData(
                                                    'next_followup_notes',
                                                    e.target.value,
                                                )
                                            }
                                            maxLength={2000}
                                        />
                                    </FormField>
                                </>
                            )}
                        </div>
                    )}

                    <InputError message={leadError(errors)} />
                    <DialogFooter>
                        <Button type="submit" disabled={form.processing}>
                            Log call
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
