import { Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import CorrectionController from '@/actions/App/Http/Controllers/Organization/CorrectionController';
import LeadController from '@/actions/App/Http/Controllers/Organization/LeadController';
import { FormField } from '@/components/form-field';
import { Badge } from '@/components/ui/badge';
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
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime } from '@/lib/format';
import type { CorrectionItem } from '@/types';

const statusVariant = {
    pending: 'secondary',
    approved: 'default',
    rejected: 'outline',
} as const;

export function CorrectionList({
    items,
    timezone,
    showLead = false,
}: {
    items: CorrectionItem[];
    timezone?: string | null;
    showLead?: boolean;
}) {
    return (
        <ul className="divide-y rounded-xl border">
            {items.map((item) => (
                <li key={item.id} className="space-y-2 p-4 text-sm">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="font-medium">
                            {showLead && item.lead && (
                                <>
                                    <Link
                                        href={LeadController.show(item.lead.id)}
                                        className="underline-offset-4 hover:underline"
                                    >
                                        {item.lead.name}
                                    </Link>
                                    {' · '}
                                </>
                            )}
                            {item.field}
                        </div>
                        <Badge variant={statusVariant[item.status]}>
                            {item.status}
                        </Badge>
                    </div>
                    <div className="grid gap-1 sm:grid-cols-2">
                        <div>
                            <span className="text-muted-foreground">Now: </span>
                            {item.current || '—'}
                        </div>
                        <div>
                            <span className="text-muted-foreground">
                                Proposed:{' '}
                            </span>
                            <strong>{item.proposed}</strong>
                        </div>
                    </div>
                    <div className="text-muted-foreground">
                        “{item.reason}” — {item.requested_by ?? '—'},{' '}
                        {formatDateTime(item.created_at, timezone)}
                    </div>
                    {item.status !== 'pending' && (
                        <div className="text-muted-foreground">
                            {item.status === 'approved'
                                ? 'Approved'
                                : 'Rejected'}{' '}
                            by {item.reviewed_by ?? '—'}
                            {item.review_note ? `: “${item.review_note}”` : ''}
                        </div>
                    )}
                    {item.can_review && <ReviewButtons item={item} />}
                </li>
            ))}
        </ul>
    );
}

function ReviewButtons({ item }: { item: CorrectionItem }) {
    return (
        <div className="flex gap-2">
            <ReviewDialog item={item} decision="approve" />
            <ReviewDialog item={item} decision="reject" />
        </div>
    );
}

function ReviewDialog({
    item,
    decision,
}: {
    item: CorrectionItem;
    decision: 'approve' | 'reject';
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({ decision, review_note: '' });
    const approve = decision === 'approve';

    const submit = (event: FormEvent) => {
        event.preventDefault();
        form.submit(CorrectionController.review(item.id), {
            preserveScroll: true,
            onSuccess: () => setOpen(false),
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
            <DialogTrigger asChild>
                <Button size="sm" variant={approve ? 'default' : 'outline'}>
                    {approve ? 'Approve' : 'Reject'}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>
                            {approve
                                ? 'Approve this correction?'
                                : 'Reject this correction?'}
                        </DialogTitle>
                        <DialogDescription>
                            {item.field}: {item.current || '—'} →{' '}
                            {item.proposed}
                            {approve &&
                                '. The lead is changed straight away and the change is recorded in its history.'}
                        </DialogDescription>
                    </DialogHeader>
                    <FormField
                        label={
                            approve ? 'Note (optional)' : 'Why it is rejected'
                        }
                        htmlFor={`note-${item.id}-${decision}`}
                        error={form.errors.review_note}
                    >
                        <Textarea
                            id={`note-${item.id}-${decision}`}
                            value={form.data.review_note}
                            onChange={(e) =>
                                form.setData('review_note', e.target.value)
                            }
                            required={!approve}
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
                            {approve ? 'Approve' : 'Reject'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
