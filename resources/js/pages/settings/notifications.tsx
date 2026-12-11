import { Head, useForm } from '@inertiajs/react';
import NotificationSettingsController from '@/actions/App/Http/Controllers/Settings/NotificationSettingsController';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import SettingsLayout from '@/layouts/settings/layout';
import { edit as editNotifications } from '@/routes/notification-settings';

type TypeSetting = {
    type: string;
    label: string;
    mail: boolean;
    required: boolean;
};

export default function NotificationSettings({
    types,
}: {
    types: TypeSetting[];
}) {
    const form = useForm<{ mail: Record<string, boolean> }>({
        mail: Object.fromEntries(types.map((t) => [t.type, t.mail])),
    });

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Notification settings', href: editNotifications() },
            ]}
        >
            <Head title="Notification settings" />
            <h1 className="sr-only">Notification settings</h1>
            <SettingsLayout>
                <form
                    className="space-y-6"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(NotificationSettingsController.update().url, {
                            preserveScroll: true,
                        });
                    }}
                >
                    <Heading
                        variant="small"
                        title="E-mail notifications"
                        description="Everything always appears under the bell. Tick what you also want by e-mail."
                    />
                    <ul className="space-y-3">
                        {types.map((t) => (
                            <li key={t.type} className="flex items-start gap-3">
                                <Checkbox
                                    id={`mail-${t.type}`}
                                    checked={form.data.mail[t.type] ?? false}
                                    disabled={t.required}
                                    onCheckedChange={(value) =>
                                        form.setData('mail', {
                                            ...form.data.mail,
                                            [t.type]: value === true,
                                        })
                                    }
                                />
                                <Label
                                    htmlFor={`mail-${t.type}`}
                                    className="leading-snug font-normal"
                                >
                                    {t.label}
                                    {t.required && (
                                        <span className="block text-xs text-muted-foreground">
                                            Always e-mailed, so you know when
                                            Codex support has access.
                                        </span>
                                    )}
                                </Label>
                            </li>
                        ))}
                    </ul>
                    <Button type="submit" disabled={form.processing}>
                        Save
                    </Button>
                </form>
            </SettingsLayout>
        </AppLayout>
    );
}
