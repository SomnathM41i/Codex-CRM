import { Head, Link, router, usePage } from '@inertiajs/react';
import NotificationController from '@/actions/App/Http/Controllers/NotificationController';
import { PageBody, PageHeader } from '@/components/page-header';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import AppLayout from '@/layouts/app-layout';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { edit as editNotificationSettings } from '@/routes/notification-settings';
import type { NotificationItem, Paginated } from '@/types';

type Props = {
    notifications: Paginated<NotificationItem>;
    filter: 'all' | 'unread';
    unread: number;
};

export default function NotificationsIndex({
    notifications,
    filter,
    unread,
}: Props) {
    const { organization } = usePage().props;

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Notifications',
                    href: NotificationController.index(),
                },
            ]}
        >
            <Head title="Notifications" />
            <PageBody>
                <PageHeader
                    title="Notifications"
                    description={
                        <>
                            Read notifications are deleted after 90 days. Choose
                            which ones you also get by e-mail in{' '}
                            <Link
                                className="underline underline-offset-4"
                                href={editNotificationSettings()}
                            >
                                Settings
                            </Link>
                            .
                        </>
                    }
                    actions={
                        unread > 0 && (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        NotificationController.readAll().url,
                                    )
                                }
                            >
                                Mark all as read
                            </Button>
                        )
                    }
                />
                <ToggleGroup
                    type="single"
                    variant="outline"
                    value={filter}
                    onValueChange={(value) =>
                        value &&
                        router.get(
                            NotificationController.index().url,
                            {
                                filter:
                                    value === 'unread' ? 'unread' : undefined,
                            },
                            { replace: true },
                        )
                    }
                >
                    <ToggleGroupItem value="all">All</ToggleGroupItem>
                    <ToggleGroupItem value="unread">
                        Unread ({unread})
                    </ToggleGroupItem>
                </ToggleGroup>

                <ul className="divide-y rounded-md border">
                    {notifications.data.length === 0 && (
                        <li className="p-6 text-center text-sm text-muted-foreground">
                            {filter === 'unread'
                                ? 'Nothing unread.'
                                : 'You have no notifications.'}
                        </li>
                    )}
                    {notifications.data.map((item) => (
                        <li key={item.id}>
                            <a
                                href={NotificationController.open(item.id).url}
                                className={cn(
                                    'flex gap-3 p-4 hover:bg-muted',
                                    !item.read && 'bg-muted/40',
                                )}
                            >
                                <span
                                    aria-label={
                                        item.read ? undefined : 'Unread'
                                    }
                                    className={cn(
                                        'mt-1.5 size-2 shrink-0 rounded-full',
                                        item.read
                                            ? 'bg-transparent'
                                            : 'bg-primary',
                                    )}
                                />
                                <span className="min-w-0 flex-1">
                                    <span className="block font-medium">
                                        {item.title}
                                    </span>
                                    {item.body && (
                                        <span className="block text-sm text-muted-foreground">
                                            {item.body}
                                        </span>
                                    )}
                                </span>
                                <span className="shrink-0 text-xs whitespace-nowrap text-muted-foreground">
                                    {formatDateTime(
                                        item.created_at,
                                        organization?.timezone,
                                    )}
                                </span>
                            </a>
                        </li>
                    ))}
                </ul>
                <Pagination page={notifications} />
            </PageBody>
        </AppLayout>
    );
}
