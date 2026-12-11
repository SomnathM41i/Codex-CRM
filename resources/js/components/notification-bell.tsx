import { Link, router, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useCallback, useEffect, useState } from 'react';
import NotificationController from '@/actions/App/Http/Controllers/NotificationController';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { NotificationItem } from '@/types';

/**
 * The bell: unread count from the page, refreshed by polling a small JSON endpoint while the
 * tab is visible (§11), and the newest notifications when opened.
 */
export function NotificationBell() {
    const { notifications, organization } = usePage().props;
    const pageUnread = notifications?.unread ?? 0;
    // The latest polled count, remembered with the page count it replaced: a new page visit wins.
    const [polled, setPolled] = useState<{
        base: number;
        unread: number;
    } | null>(null);
    const unread =
        polled !== null && polled.base === pageUnread
            ? polled.unread
            : pageUnread;
    const [items, setItems] = useState<NotificationItem[] | null>(null);

    const refresh = useCallback(async () => {
        try {
            const response = await fetch(NotificationController.summary().url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                return;
            }

            const data = (await response.json()) as {
                unread: number;
                items: NotificationItem[];
            };
            setPolled({ base: pageUnread, unread: data.unread });
            setItems(data.items);
        } catch {
            // Offline or signed out: try again on the next tick.
        }
    }, [pageUnread]);

    useEffect(() => {
        if (!notifications) {
            return;
        }

        const timer = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                void refresh();
            }
        }, notifications.poll * 1000);

        return () => window.clearInterval(timer);
    }, [notifications, refresh]);

    if (!notifications) {
        return null;
    }

    return (
        <DropdownMenu onOpenChange={(open) => open && void refresh()}>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="relative"
                    aria-label={
                        unread > 0
                            ? `Notifications, ${unread} unread`
                            : 'Notifications'
                    }
                >
                    <Bell />
                    {unread > 0 && (
                        <span className="absolute -top-0.5 -right-0.5 min-w-4 rounded-full bg-destructive px-1 text-center text-[10px] leading-4 font-semibold text-white tabular-nums">
                            {unread > 99 ? '99+' : unread}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-80 p-0">
                <div className="flex items-center justify-between px-3 py-2">
                    <DropdownMenuLabel className="p-0">
                        Notifications
                    </DropdownMenuLabel>
                    {unread > 0 && (
                        <button
                            type="button"
                            className="text-xs text-muted-foreground underline-offset-4 hover:underline"
                            onClick={() =>
                                router.post(
                                    NotificationController.readAll().url,
                                    {},
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => void refresh(),
                                    },
                                )
                            }
                        >
                            Mark all as read
                        </button>
                    )}
                </div>
                <DropdownMenuSeparator className="m-0" />
                <div className="max-h-96 overflow-y-auto">
                    {items === null && (
                        <p className="px-3 py-6 text-center text-sm text-muted-foreground">
                            Loading…
                        </p>
                    )}
                    {items?.length === 0 && (
                        <p className="px-3 py-6 text-center text-sm text-muted-foreground">
                            You have no notifications.
                        </p>
                    )}
                    {items?.map((item) => (
                        <a
                            key={item.id}
                            href={NotificationController.open(item.id).url}
                            className={cn(
                                'block border-b px-3 py-2 text-sm last:border-b-0 hover:bg-muted',
                                !item.read && 'bg-muted/50',
                            )}
                        >
                            <span className="flex items-start gap-2">
                                {!item.read && (
                                    <span
                                        aria-label="Unread"
                                        className="mt-1.5 size-2 shrink-0 rounded-full bg-primary"
                                    />
                                )}
                                <span className="min-w-0">
                                    <span className="block font-medium">
                                        {item.title}
                                    </span>
                                    {item.body && (
                                        <span className="line-clamp-2 block text-xs text-muted-foreground">
                                            {item.body}
                                        </span>
                                    )}
                                    <span className="block text-xs text-muted-foreground">
                                        {formatDateTime(
                                            item.created_at,
                                            organization?.timezone,
                                        )}
                                    </span>
                                </span>
                            </span>
                        </a>
                    ))}
                </div>
                <DropdownMenuSeparator className="m-0" />
                <Link
                    href={NotificationController.index()}
                    className="block px-3 py-2 text-center text-sm font-medium hover:bg-muted"
                >
                    All notifications
                </Link>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
