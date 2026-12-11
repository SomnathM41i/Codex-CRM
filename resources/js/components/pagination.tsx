import { Link } from '@inertiajs/react';
import type { Paginated } from '@/types';

export function Pagination({ page }: { page: Paginated<unknown> }) {
    if (page.last_page <= 1) {
        return page.total > 0 ? (
            <p className="text-sm text-muted-foreground">{page.total} total</p>
        ) : null;
    }

    return (
        <div className="flex items-center justify-between text-sm">
            <span className="text-muted-foreground">
                {page.from}–{page.to} of {page.total}
            </span>
            <div className="flex gap-4">
                {page.prev_page_url ? (
                    <Link
                        href={page.prev_page_url}
                        preserveScroll
                        className="underline-offset-4 hover:underline"
                    >
                        Previous
                    </Link>
                ) : (
                    <span className="text-muted-foreground">Previous</span>
                )}
                {page.next_page_url ? (
                    <Link
                        href={page.next_page_url}
                        preserveScroll
                        className="underline-offset-4 hover:underline"
                    >
                        Next
                    </Link>
                ) : (
                    <span className="text-muted-foreground">Next</span>
                )}
            </div>
        </div>
    );
}
