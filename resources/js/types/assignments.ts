export type AssignTelecaller = {
    id: number;
    name: string;
    team_id: number;
    team: string;
    /** In a team the current user manages (the only ones a manager may distribute to). */
    managed: boolean;
};

export type AssignManager = { id: number; name: string; teams: string };

export type AssignOptions = {
    pool: boolean;
    allocate: boolean;
    distribute: boolean;
    telecallers: AssignTelecaller[];
    managers: AssignManager[];
    teams: { id: number; name: string; managed: boolean }[];
    defaultDays: number;
    maxDays: number;
    maxLeads: number;
    maxBulkRevoke: number;
};

export type AssignmentHistoryItem = {
    id: number;
    kind: 'telecaller' | 'manager_allocation';
    assignee: string | null;
    team: string | null;
    assigned_by: string | null;
    assigned_at: string;
    expires_at: string | null;
    original_expires_at: string | null;
    extensions: number;
    status: string;
    status_label: string;
    ended_at: string | null;
    ended_by: string | null;
    end_reason: string | null;
};

export type ReviewSummary = {
    id: number;
    status: 'pending' | 'on_hold';
    trigger: string;
    trigger_label: string;
    team: string | null;
    previous_user: string | null;
    since: string | null;
    decided_by: string | null;
    reason: string | null;
};

export type LeadAssignmentPanel = {
    abilities: {
        assign: boolean;
        distribute: boolean;
        manage: boolean;
        returnAllocation: boolean;
        review: boolean;
        reopen: boolean;
    };
    options: AssignOptions | null;
    history: AssignmentHistoryItem[] | null;
    review: ReviewSummary | null;
    reopenStatuses: { id: number; name: string }[];
};

/** Where the leads come from: the organization pool, or the manager's own allocation. */
export type AssignSource = 'pool' | 'allocation';
