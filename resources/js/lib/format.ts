/** Date-time in the organization's timezone (or the browser's when none is known). */
export function formatDateTime(
    iso: string | null | undefined,
    timeZone?: string | null,
): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: timeZone ?? undefined,
    }).format(new Date(iso));
}

export function formatDate(
    iso: string | null | undefined,
    timeZone?: string | null,
): string {
    if (!iso) {
        return '—';
    }

    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeZone: timeZone ?? undefined,
    }).format(new Date(iso));
}

/**
 * A moment as the value of an <input type="datetime-local"> ("YYYY-MM-DDTHH:mm") in the
 * organization's timezone. The server reads these values in the same timezone.
 */
export function toLocalInput(date: Date, timeZone?: string | null): string {
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: timeZone ?? undefined,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hourCycle: 'h23',
    }).formatToParts(date);
    const get = (type: string) =>
        parts.find((part) => part.type === type)?.value ?? '00';

    return `${get('year')}-${get('month')}-${get('day')}T${get('hour')}:${get('minute')}`;
}

/** "3 min 05 s" / "45 s" for a call duration. */
export function formatDuration(seconds: number): string {
    if (seconds < 60) {
        return `${seconds} s`;
    }

    return `${Math.floor(seconds / 60)} min ${String(seconds % 60).padStart(2, '0')} s`;
}
