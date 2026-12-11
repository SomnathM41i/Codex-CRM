import AssignmentController from '@/actions/App/Http/Controllers/Organization/AssignmentController';
import {
    AssignDialog,
    ExtendDialog,
    ReassignDialog,
    RevokeDialog,
} from '@/components/assignments/assignment-dialogs';
import {
    ReopenDialog,
    ReviewDecisionDialog,
} from '@/components/assignments/review-dialogs';
import { ReasonDialog } from '@/components/reason-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import type { LeadAssignmentPanel } from '@/types';

/** Assignment actions and the full assignment history of one lead. */
export function AssignmentPanel({
    leadId,
    panel,
    timezone,
}: {
    leadId: number;
    panel: LeadAssignmentPanel;
    timezone?: string;
}) {
    const { abilities, options, history, review } = panel;
    const anyAction = Object.values(abilities).some(Boolean) && options;

    if (
        !anyAction &&
        !abilities.reopen &&
        review === null &&
        (history === null || history.length === 0)
    ) {
        return null;
    }

    return (
        <section className="space-y-3 rounded-xl border p-4 md:p-6">
            <h2 className="font-medium">Assignment</h2>

            {review && (
                <div className="space-y-2 rounded-md bg-muted/50 p-3 text-sm">
                    <div>
                        <span className="font-medium">
                            {review.status === 'on_hold'
                                ? 'On hold'
                                : 'Waiting for review'}
                        </span>{' '}
                        · {review.trigger_label}
                        {review.team ? ` · ${review.team}` : ' · admin queue'}
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {review.previous_user &&
                            `Last with ${review.previous_user} · `}
                        since {formatDateTime(review.since, timezone)}
                        {review.status === 'on_hold' &&
                            review.decided_by &&
                            ` · held by ${review.decided_by}`}
                    </div>
                    {review.reason && (
                        <div className="text-xs">{review.reason}</div>
                    )}
                    {abilities.review && (
                        <div className="flex flex-wrap gap-2 pt-1">
                            <ReviewDecisionDialog
                                trigger={<Button size="sm">Reassign</Button>}
                                action="reassign"
                                reviewIds={[review.id]}
                                options={options}
                            />
                            {review.status === 'pending' ? (
                                <ReviewDecisionDialog
                                    trigger={
                                        <Button size="sm" variant="outline">
                                            Hold
                                        </Button>
                                    }
                                    action="hold"
                                    reviewIds={[review.id]}
                                    options={options}
                                />
                            ) : (
                                <ReviewDecisionDialog
                                    trigger={
                                        <Button size="sm" variant="outline">
                                            Release hold
                                        </Button>
                                    }
                                    action="release"
                                    reviewIds={[review.id]}
                                    options={options}
                                />
                            )}
                            <ReviewDecisionDialog
                                trigger={
                                    <Button size="sm" variant="ghost">
                                        Return to pool
                                    </Button>
                                }
                                action="pool"
                                reviewIds={[review.id]}
                                options={options}
                            />
                        </div>
                    )}
                </div>
            )}

            {abilities.reopen && (
                <ReopenDialog
                    trigger={
                        <Button size="sm" variant="outline">
                            Reopen lead
                        </Button>
                    }
                    leadId={leadId}
                    statuses={panel.reopenStatuses}
                />
            )}

            {anyAction && options && (
                <div className="flex flex-wrap gap-2">
                    {abilities.assign && (
                        <AssignDialog
                            trigger={<Button size="sm">Assign</Button>}
                            leadIds={[leadId]}
                            source="pool"
                            options={options}
                            manual
                        />
                    )}
                    {abilities.distribute && (
                        <AssignDialog
                            trigger={
                                <Button size="sm">Give to a telecaller</Button>
                            }
                            leadIds={[leadId]}
                            source="allocation"
                            options={options}
                            manual
                        />
                    )}
                    {abilities.manage && (
                        <>
                            <ExtendDialog
                                trigger={
                                    <Button size="sm" variant="outline">
                                        Extend
                                    </Button>
                                }
                                leadId={leadId}
                                options={options}
                            />
                            <ReassignDialog
                                trigger={
                                    <Button size="sm" variant="outline">
                                        Reassign
                                    </Button>
                                }
                                leadId={leadId}
                                options={options}
                            />
                            <RevokeDialog
                                trigger={
                                    <Button size="sm" variant="ghost">
                                        Revoke
                                    </Button>
                                }
                                leadId={leadId}
                            />
                        </>
                    )}
                    {abilities.returnAllocation && (
                        <ReasonDialog
                            trigger={
                                <Button size="sm" variant="ghost">
                                    Return to pool
                                </Button>
                            }
                            title="Return this lead to the pool?"
                            description="The allocation ends and the lead becomes available to assign again."
                            url={
                                AssignmentController.returnAllocation(leadId)
                                    .url
                            }
                            confirmLabel="Return to pool"
                        />
                    )}
                </div>
            )}

            {history !== null && history.length > 0 && (
                <ol className="space-y-3 text-sm">
                    {history.map((item) => (
                        <li key={item.id} className="border-l pl-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="font-medium">
                                    {item.assignee ?? '—'}
                                </span>
                                {item.kind === 'manager_allocation' && (
                                    <Badge variant="outline">allocation</Badge>
                                )}
                                <Badge
                                    variant={
                                        item.status === 'active'
                                            ? 'default'
                                            : 'secondary'
                                    }
                                >
                                    {item.status_label}
                                </Badge>
                            </div>
                            <div className="text-xs text-muted-foreground">
                                {item.team && `${item.team} · `}
                                from{' '}
                                {formatDateTime(item.assigned_at, timezone)}
                                {item.assigned_by && ` by ${item.assigned_by}`}
                            </div>
                            {item.expires_at && (
                                <div className="text-xs text-muted-foreground">
                                    {item.status === 'active'
                                        ? 'Expires'
                                        : 'Was due'}{' '}
                                    {formatDateTime(item.expires_at, timezone)}
                                    {item.extensions > 0 &&
                                        ` (extended ${item.extensions}×, originally ${formatDateTime(item.original_expires_at, timezone)})`}
                                </div>
                            )}
                            {item.ended_at && (
                                <div className="text-xs text-muted-foreground">
                                    Ended{' '}
                                    {formatDateTime(item.ended_at, timezone)}
                                    {item.end_reason && ` · ${item.end_reason}`}
                                    {item.ended_by && ` · by ${item.ended_by}`}
                                </div>
                            )}
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}
