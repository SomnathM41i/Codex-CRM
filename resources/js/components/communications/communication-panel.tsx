import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import CommunicationController from '@/actions/App/Http/Controllers/Organization/CommunicationController';
import {
    FollowupActions,
    ScheduleFollowupDialog,
} from '@/components/communications/followup-dialogs';
import { LogCallDialog } from '@/components/communications/log-call-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime, formatDuration } from '@/lib/format';
import type { FollowupItem, LeadCommunications, NoteItem } from '@/types';

export function CommunicationPanel({
    leadId,
    data,
    timeZone,
}: {
    leadId: number;
    data: LeadCommunications;
    timeZone?: string | null;
}) {
    const { pending, closed } = data.followups;

    return (
        <div className="space-y-6">
            {data.restricted && (
                <p className="text-xs text-muted-foreground">
                    This lead is now with another team: you see its calls, notes
                    and follow-ups up to then.
                </p>
            )}

            <section className="rounded-xl border p-4 md:p-6">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <h2 className="font-medium">Follow-ups</h2>
                    {data.canSchedule && (
                        <ScheduleFollowupDialog
                            leadId={leadId}
                            timeZone={timeZone}
                            trigger={
                                <Button size="sm" variant="outline">
                                    Schedule follow-up
                                </Button>
                            }
                        />
                    )}
                </div>
                {pending.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No pending follow-ups.
                    </p>
                ) : (
                    <ul className="divide-y">
                        {pending.map((f) => (
                            <li
                                key={f.id}
                                className="flex flex-wrap items-start justify-between gap-3 py-3 text-sm"
                            >
                                <div className="min-w-0 space-y-0.5">
                                    <div className="flex items-center gap-2 font-medium">
                                        {formatDateTime(
                                            f.scheduled_at,
                                            timeZone,
                                        )}
                                        {f.overdue && (
                                            <Badge variant="destructive">
                                                Overdue
                                            </Badge>
                                        )}
                                    </div>
                                    {f.notes && (
                                        <p className="break-words whitespace-pre-line">
                                            {f.notes}
                                        </p>
                                    )}
                                    <p className="text-xs text-muted-foreground">
                                        For {f.assigned_to ?? '—'} · scheduled
                                        by {f.created_by ?? '—'}
                                    </p>
                                </div>
                                {data.canLog && (
                                    <FollowupActions
                                        followup={f}
                                        timeZone={timeZone}
                                    />
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                {closed.length > 0 && (
                    <details className="mt-3 text-sm">
                        <summary className="cursor-pointer text-muted-foreground">
                            Earlier follow-ups ({closed.length})
                        </summary>
                        <ul className="mt-2 space-y-2">
                            {closed.map((f) => (
                                <ClosedFollowup
                                    key={f.id}
                                    followup={f}
                                    timeZone={timeZone}
                                />
                            ))}
                        </ul>
                    </details>
                )}
            </section>

            <section className="rounded-xl border p-4 md:p-6">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                    <h2 className="font-medium">Calls</h2>
                    {data.canLog && (
                        <LogCallDialog
                            leadId={leadId}
                            outcomes={data.outcomes}
                            pending={pending}
                            canSchedule={data.canSchedule}
                            timeZone={timeZone}
                            trigger={<Button size="sm">Log call</Button>}
                        />
                    )}
                </div>
                {data.calls.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        No calls logged yet.
                    </p>
                ) : (
                    <ul className="divide-y">
                        {data.calls.map((c) => (
                            <li key={c.id} className="space-y-1 py-3 text-sm">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge variant="secondary">
                                        {c.outcome_label}
                                    </Badge>
                                    <span className="text-muted-foreground">
                                        {formatDateTime(c.called_at, timeZone)}
                                        {c.duration > 0 &&
                                            ` · ${formatDuration(c.duration)}`}
                                        {' · '}
                                        {c.caller ?? '—'}
                                    </span>
                                </div>
                                {c.customer_response && (
                                    <p className="break-words whitespace-pre-line">
                                        <span className="text-muted-foreground">
                                            Customer:{' '}
                                        </span>
                                        {c.customer_response}
                                    </p>
                                )}
                                {c.notes && (
                                    <p className="break-words whitespace-pre-line">
                                        {c.notes}
                                    </p>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <NotesSection
                leadId={leadId}
                notes={data.notes}
                canAdd={data.canLog}
                timeZone={timeZone}
            />
        </div>
    );
}

function ClosedFollowup({
    followup: f,
    timeZone,
}: {
    followup: FollowupItem;
    timeZone?: string | null;
}) {
    return (
        <li className="rounded-md bg-muted/40 p-2">
            <div className="flex flex-wrap items-center gap-2">
                <span>{formatDateTime(f.scheduled_at, timeZone)}</span>
                <Badge variant="outline">
                    {f.status === 'completed' ? 'Completed' : 'Cancelled'}
                </Badge>
            </div>
            {f.notes && <p className="break-words">{f.notes}</p>}
            <p className="text-xs text-muted-foreground">
                {f.status === 'completed'
                    ? `By ${f.completed_by ?? '—'} on ${formatDateTime(f.completed_at, timeZone)}${f.by_call ? ' with a call' : ''}${f.completion_notes ? ` · ${f.completion_notes}` : ''}`
                    : `By ${f.cancelled_by ?? '—'} on ${formatDateTime(f.cancelled_at, timeZone)}${f.cancel_reason ? ` · ${f.cancel_reason}` : ''}`}
            </p>
        </li>
    );
}

function NotesSection({
    leadId,
    notes,
    canAdd,
    timeZone,
}: {
    leadId: number;
    notes: NoteItem[];
    canAdd: boolean;
    timeZone?: string | null;
}) {
    const [correcting, setCorrecting] = useState<NoteItem | null>(null);
    const form = useForm({ body: '', corrects_note_id: null as number | null });

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            corrects_note_id: correcting?.id ?? null,
        }));
        form.submit(CommunicationController.storeNote(leadId), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                setCorrecting(null);
            },
        });
    };

    return (
        <section className="rounded-xl border p-4 md:p-6">
            <h2 className="mb-4 font-medium">Notes</h2>
            {canAdd && (
                <form onSubmit={submit} className="mb-4 space-y-2">
                    {correcting && (
                        <div className="flex items-center justify-between gap-2 rounded-md bg-muted/50 p-2 text-xs">
                            <span className="min-w-0 truncate">
                                Correcting: “{correcting.body.slice(0, 80)}”
                            </span>
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={() => setCorrecting(null)}
                            >
                                Stop
                            </Button>
                        </div>
                    )}
                    <Textarea
                        id="note_body"
                        aria-label={correcting ? 'Correction' : 'New note'}
                        placeholder={
                            correcting
                                ? 'Write the corrected note. The original stays visible.'
                                : 'Add a note…'
                        }
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                        maxLength={5000}
                        required
                    />
                    <InputError
                        message={
                            form.errors.body ?? form.errors.corrects_note_id
                        }
                    />
                    <div className="flex justify-end">
                        <Button
                            type="submit"
                            size="sm"
                            disabled={form.processing || !form.data.body.trim()}
                        >
                            {correcting ? 'Save correction' : 'Add note'}
                        </Button>
                    </div>
                </form>
            )}
            {notes.length === 0 ? (
                <p className="text-sm text-muted-foreground">No notes yet.</p>
            ) : (
                <ul className="divide-y">
                    {notes.map((n) => (
                        <li key={n.id} className="space-y-1 py-3 text-sm">
                            {n.corrects && (
                                <p className="text-xs text-muted-foreground">
                                    Corrects: “{n.corrects.excerpt}”
                                </p>
                            )}
                            <p
                                className={
                                    n.corrected
                                        ? 'break-words whitespace-pre-line text-muted-foreground'
                                        : 'break-words whitespace-pre-line'
                                }
                            >
                                {n.body}
                            </p>
                            <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                <span>
                                    {n.author ?? '—'} ·{' '}
                                    {formatDateTime(n.created_at, timeZone)}
                                </span>
                                {n.corrected && (
                                    <Badge variant="outline">Corrected</Badge>
                                )}
                                {canAdd && (
                                    <button
                                        type="button"
                                        className="underline underline-offset-4"
                                        onClick={() => {
                                            setCorrecting(n);
                                            form.setData('body', n.body);
                                        }}
                                    >
                                        Correct
                                    </button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}
