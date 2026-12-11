export type ImportStatus =
    | 'uploaded'
    | 'mapping'
    | 'validating'
    | 'ready'
    | 'importing'
    | 'completed'
    | 'failed'
    | 'cancelled';

export type ImportSummary = {
    id: number;
    file: string;
    name: string;
    file_type: string;
    status: ImportStatus;
    status_label: string;
    uploaded_by: string | null;
    source: string | null;
    total_rows: number;
    processed_row: number;
    prepared: boolean;
    valid_rows: number;
    imported_count: number;
    invalid_count: number;
    duplicate_in_file_count: number;
    duplicate_existing_count: number;
    failed_count: number;
    failure_message: string | null;
    created_at: string | null;
    started_at: string | null;
    completed_at: string | null;
    has_problems: boolean;
};

export type ImportTarget = { value: string; label: string; required: boolean };

export type ImportRow = {
    id: number;
    row_number: number;
    name: string | null;
    mobile: string | null;
    email: string | null;
    location: string | null;
    category: string | null;
    errors: string[];
};

/** Badge colour per import status. */
export const importStatusVariant: Record<
    ImportStatus,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    uploaded: 'outline',
    mapping: 'outline',
    validating: 'secondary',
    ready: 'default',
    importing: 'secondary',
    completed: 'secondary',
    failed: 'destructive',
    cancelled: 'outline',
};
