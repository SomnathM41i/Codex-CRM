export type NotificationItem = {
    id: string;
    type: string | null;
    title: string;
    body: string | null;
    url: string;
    read: boolean;
    created_at: string | null;
};

export type NotificationShared = { unread: number; poll: number };

export type SupportShared = {
    id: number;
    organization: string | null;
    expires_at: string;
};
