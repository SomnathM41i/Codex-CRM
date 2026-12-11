export type Option = { value: string; label: string };

export type StatusOption = {
    id: number;
    name: string;
    color: string | null;
    stage: 'open' | 'won' | 'lost';
};

export type LeadOptions = {
    statuses: StatusOption[];
    sources: { id: number; name: string }[];
    categories: { id: number; name: string; color: string | null }[];
    temperatures: Option[];
    stages: Option[];
    states: Option[];
};

export type CustomFieldUi = {
    key: string;
    label: string;
    type:
        | 'text'
        | 'textarea'
        | 'number'
        | 'decimal'
        | 'date'
        | 'datetime'
        | 'boolean'
        | 'select'
        | 'multi_select'
        | 'email'
        | 'url'
        | 'phone';
    required: boolean;
    options: Option[];
    validation: { min?: number; max?: number; max_length?: number };
};

export type LeadListItem = {
    id: number;
    name: string;
    mobile: string;
    email: string | null;
    location: string | null;
    status: { name: string; color: string | null; stage: string } | null;
    temperature: string | null;
    category: string | null;
    source: string | null;
    state: string;
    assignee: string | null;
    expires_at: string | null;
    created_at: string | null;
};

export type LeadAbilities = {
    identity: boolean;
    details: boolean;
    status: boolean;
    custom?: string[];
    correction?: boolean;
    reviewCorrections?: boolean;
    delete?: boolean;
};

export type LeadDetail = {
    id: number;
    name: string;
    mobile: string;
    email: string | null;
    location: string | null;
    status: {
        id: number;
        name: string;
        color: string | null;
        stage: string;
    } | null;
    temperature: string | null;
    category: string | null;
    source: string | null;
    state: string;
    state_label: string;
    assignment: {
        assignee: string | null;
        team: string | null;
        kind: string;
        expires_at: string | null;
    } | null;
    origin:
        | { type: 'import'; import_id: number; file: string | null }
        | { type: 'manual'; by: string | null };
    created_at: string | null;
    closed_at: string | null;
    closed_reason: string | null;
    last_contacted_at?: string | null;
    next_followup_at?: string | null;
};

export type TimelineEntry = {
    id: number;
    type: string;
    title: string;
    details: string[];
    user: string | null;
    at: string;
};

export type CorrectionItem = {
    id: number;
    field: string;
    current: string | null;
    proposed: string;
    reason: string;
    status: 'pending' | 'approved' | 'rejected';
    requested_by: string | null;
    reviewed_by: string | null;
    review_note: string | null;
    created_at: string | null;
    reviewed_at?: string | null;
    can_review: boolean;
    lead?: { id: number; name: string | null; mobile: string | null };
};

export const temperatureClass: Record<string, string> = {
    hot: 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-200',
    warm: 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-200',
    cold: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
    junk: 'bg-muted text-muted-foreground',
};
