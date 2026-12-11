import type { Option } from './leads';

export type CallItem = {
    id: number;
    called_at: string;
    duration: number;
    outcome: string;
    outcome_label: string;
    customer_response: string | null;
    notes: string | null;
    caller: string | null;
};

export type NoteItem = {
    id: number;
    body: string;
    author: string | null;
    created_at: string | null;
    /** A later note corrects this one (both stay visible). */
    corrected: boolean;
    corrects: { id: number; excerpt: string } | null;
};

export type FollowupItem = {
    id: number;
    lead_id: number;
    scheduled_at: string;
    overdue: boolean;
    notes: string | null;
    status: 'pending' | 'completed' | 'cancelled';
    assigned_to: string | null;
    created_by: string | null;
    completed_at: string | null;
    completed_by: string | null;
    completion_notes: string | null;
    cancelled_at: string | null;
    cancelled_by: string | null;
    cancel_reason: string | null;
    by_call: boolean;
};

export type LeadCommunications = {
    canLog: boolean;
    canSchedule: boolean;
    restricted: boolean;
    outcomes: Option[];
    calls: CallItem[];
    notes: NoteItem[];
    followups: { pending: FollowupItem[]; closed: FollowupItem[] };
};

export type FollowupListItem = FollowupItem & {
    lead: {
        id: number | null;
        name: string | null;
        mobile: string | null;
        state: string | null;
    };
    can_act: boolean;
};

export type FollowupTab = 'overdue' | 'today' | 'upcoming' | 'parked';
