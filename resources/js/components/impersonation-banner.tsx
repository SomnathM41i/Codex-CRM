import { router, usePage } from '@inertiajs/react';
import { UserRoundCheck } from 'lucide-react';
import ImpersonationController from '@/actions/App/Http/Controllers/Auth/ImpersonationController';
import { Button } from '@/components/ui/button';

/** Shown on every page while a Client Admin is logged in as someone else. */
export function ImpersonationBanner() {
    const { impersonation } = usePage().props;

    if (!impersonation) {
        return null;
    }

    return (
        <div
            role="status"
            className="flex flex-wrap items-center gap-3 border-b border-amber-300 bg-amber-50 px-6 py-2 text-sm text-amber-950 md:px-4 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100"
        >
            <UserRoundCheck className="size-4 shrink-0" aria-hidden />
            <span>
                You are logged in as <strong>{impersonation.user}</strong>
                {impersonation.impersonator
                    ? ` (by ${impersonation.impersonator})`
                    : ''}
                . Everything you do is recorded as done on their behalf.
            </span>
            <Button
                size="sm"
                variant="outline"
                className="ml-auto"
                onClick={() =>
                    router.post(ImpersonationController.destroy.url())
                }
            >
                Return to my account
            </Button>
        </div>
    );
}
