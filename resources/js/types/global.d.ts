import type { Auth, CurrentOrganization, FlashMessages } from '@/types/auth';
import type { NotificationShared, SupportShared } from '@/types/notifications';

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            organization: CurrentOrganization | null;
            flash: FlashMessages;
            sidebarOpen: boolean;
            notifications: NotificationShared | null;
            support?: SupportShared;
            impersonation: { impersonator: string | null; user: string } | null;
            [key: string]: unknown;
        };
    }
}
