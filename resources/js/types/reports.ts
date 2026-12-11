export type ReportLevel = 'organization' | 'team' | 'own' | 'none';

export type PerformanceMetrics = {
    assigned: number;
    calls: number;
    connected: number;
    talk_seconds: number;
    followups_done: number;
    overdue: number;
    converted: number;
    lost: number;
};

export type PerformanceRow = PerformanceMetrics & {
    user_id: number;
    name: string;
    active: boolean;
};

export type PerformanceReport = {
    rows: PerformanceRow[];
    totals: PerformanceMetrics;
};

export type PipelineCount = { name?: string; label?: string; total: number };

export type PipelineReport = {
    total: number;
    stages: { open: number; won: number; lost: number };
    statuses: {
        id: number;
        name: string;
        color: string | null;
        stage: string;
        total: number;
    }[];
    sources: { id: number; name: string; total: number }[];
    temperatures: { key: string; label: string; total: number }[];
};

export type ExportStatus =
    'pending' | 'processing' | 'completed' | 'failed' | 'expired';

export type ExportItem = {
    id: number;
    type: string;
    scope: 'organization' | 'team';
    format: 'csv' | 'xlsx';
    filters: Record<string, unknown>;
    status: ExportStatus;
    rows: number | null;
    size: number | null;
    requested_by: string | null;
    mine: boolean;
    created_at: string | null;
    completed_at: string | null;
    expires_at: string | null;
    downloads: number;
    can_download: boolean;
};
