import { FormField, FormSection } from '@/components/form-field';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';

export type OrganizationSettings = {
    default_assignment_days: number;
    expiry_warning_hours: number;
    followup_reminder_minutes: number;
};

export type OrganizationProfileData = {
    name: string;
    email: string;
    phone: string;
    address: string;
    timezone: string;
    default_country: string;
    settings: OrganizationSettings;
};

type Props<T extends OrganizationProfileData> = {
    data: T;
    errors: Partial<Record<string, string>>;
    setData: <K extends keyof T>(key: K, value: T[K]) => void;
    timezones: string[];
    countries: string[];
    maxAssignmentDays?: number;
};

/** Organization profile + assignment defaults (platform create/edit, Client Admin settings). */
export function OrganizationProfileFields<T extends OrganizationProfileData>({
    data,
    errors,
    setData,
    timezones,
    countries,
    maxAssignmentDays = 365,
}: Props<T>) {
    const setSetting = (key: keyof OrganizationSettings, value: string) =>
        setData('settings', {
            ...data.settings,
            [key]: value === '' ? ('' as unknown as number) : Number(value),
        } as T['settings']);

    return (
        <>
            <FormSection
                title="Profile"
                description="How the organization appears in the CRM."
            >
                <FormField label="Name" htmlFor="name" error={errors.name}>
                    <Input
                        id="name"
                        value={data.name}
                        onChange={(e) =>
                            setData('name', e.target.value as T['name'])
                        }
                        required
                        maxLength={150}
                    />
                </FormField>
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label="Contact email"
                        htmlFor="email"
                        error={errors.email}
                    >
                        <Input
                            id="email"
                            type="email"
                            value={data.email}
                            onChange={(e) =>
                                setData('email', e.target.value as T['email'])
                            }
                        />
                    </FormField>
                    <FormField
                        label="Contact phone"
                        htmlFor="phone"
                        error={errors.phone}
                    >
                        <Input
                            id="phone"
                            value={data.phone}
                            onChange={(e) =>
                                setData('phone', e.target.value as T['phone'])
                            }
                        />
                    </FormField>
                </div>
                <FormField
                    label="Address"
                    htmlFor="address"
                    error={errors.address}
                >
                    <Textarea
                        id="address"
                        value={data.address}
                        onChange={(e) =>
                            setData('address', e.target.value as T['address'])
                        }
                        rows={2}
                    />
                </FormField>
                <div className="grid gap-4 sm:grid-cols-2">
                    <FormField
                        label="Timezone"
                        htmlFor="timezone"
                        error={errors.timezone}
                        hint="Dates and times are shown in this timezone."
                    >
                        <NativeSelect
                            id="timezone"
                            value={data.timezone}
                            onChange={(e) =>
                                setData(
                                    'timezone',
                                    e.target.value as T['timezone'],
                                )
                            }
                        >
                            {timezones.map((tz) => (
                                <option key={tz} value={tz}>
                                    {tz}
                                </option>
                            ))}
                        </NativeSelect>
                    </FormField>
                    <FormField
                        label="Default phone country"
                        htmlFor="default_country"
                        error={errors.default_country}
                        hint="Used for numbers entered without a country code."
                    >
                        <NativeSelect
                            id="default_country"
                            value={data.default_country}
                            onChange={(e) =>
                                setData(
                                    'default_country',
                                    e.target.value as T['default_country'],
                                )
                            }
                        >
                            {countries.map((code) => (
                                <option key={code} value={code}>
                                    {code}
                                </option>
                            ))}
                        </NativeSelect>
                    </FormField>
                </div>
            </FormSection>

            <FormSection
                title="Assignment defaults"
                description="Used when leads are assigned to telecallers."
            >
                <div className="grid gap-4 sm:grid-cols-3">
                    <FormField
                        label="Assignment length (days)"
                        htmlFor="days"
                        error={errors['settings.default_assignment_days']}
                        hint="3 days = 72 hours."
                    >
                        <Input
                            id="days"
                            type="number"
                            min={1}
                            max={maxAssignmentDays}
                            value={data.settings.default_assignment_days}
                            onChange={(e) =>
                                setSetting(
                                    'default_assignment_days',
                                    e.target.value,
                                )
                            }
                            required
                        />
                    </FormField>
                    <FormField
                        label="Expiry warning (hours before)"
                        htmlFor="warning"
                        error={errors['settings.expiry_warning_hours']}
                    >
                        <Input
                            id="warning"
                            type="number"
                            min={1}
                            max={168}
                            value={data.settings.expiry_warning_hours}
                            onChange={(e) =>
                                setSetting(
                                    'expiry_warning_hours',
                                    e.target.value,
                                )
                            }
                            required
                        />
                    </FormField>
                    <FormField
                        label="Follow-up reminder (minutes before)"
                        htmlFor="reminder"
                        error={errors['settings.followup_reminder_minutes']}
                    >
                        <Input
                            id="reminder"
                            type="number"
                            min={0}
                            max={1440}
                            value={data.settings.followup_reminder_minutes}
                            onChange={(e) =>
                                setSetting(
                                    'followup_reminder_minutes',
                                    e.target.value,
                                )
                            }
                            required
                        />
                    </FormField>
                </div>
            </FormSection>
        </>
    );
}
