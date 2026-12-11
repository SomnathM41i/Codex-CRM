import { Head, Link, useForm } from '@inertiajs/react';
import TeamController from '@/actions/App/Http/Controllers/Organization/TeamController';
import { FormField, FormSection } from '@/components/form-field';
import { PageBody, PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';

type Props = {
    team: {
        id: number;
        name: string;
        description: string | null;
        is_active: boolean;
    } | null;
};

export default function TeamForm({ team }: Props) {
    const form = useForm({
        name: team?.name ?? '',
        description: team?.description ?? '',
        is_active: team?.is_active ?? true,
    });
    const title = team ? `Edit ${team.name}` : 'New sales team';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Sales teams', href: TeamController.index() },
                {
                    title,
                    href: team
                        ? TeamController.edit(team.id)
                        : TeamController.create(),
                },
            ]}
        >
            <Head title={title} />
            <PageBody>
                <PageHeader title={title} />
                <form
                    className="space-y-6"
                    onSubmit={(e) => {
                        e.preventDefault();

                        if (team) {
                            form.put(TeamController.update.url(team.id));
                        } else {
                            form.post(TeamController.store.url());
                        }
                    }}
                >
                    <FormSection
                        title="Team"
                        description="Inactive teams keep their members and history but cannot receive new leads."
                    >
                        <FormField
                            label="Name"
                            htmlFor="name"
                            error={form.errors.name}
                        >
                            <Input
                                id="name"
                                value={form.data.name}
                                onChange={(e) =>
                                    form.setData('name', e.target.value)
                                }
                                required
                                maxLength={100}
                            />
                        </FormField>
                        <FormField
                            label="Description"
                            htmlFor="description"
                            error={form.errors.description}
                        >
                            <Textarea
                                id="description"
                                value={form.data.description}
                                onChange={(e) =>
                                    form.setData('description', e.target.value)
                                }
                                rows={2}
                                maxLength={255}
                            />
                        </FormField>
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={form.data.is_active}
                                onCheckedChange={(checked) =>
                                    form.setData('is_active', checked === true)
                                }
                            />
                            Active
                        </label>
                    </FormSection>
                    <div className="flex justify-end gap-2">
                        <Button variant="outline" asChild>
                            <Link
                                href={
                                    team
                                        ? TeamController.show(team.id)
                                        : TeamController.index()
                                }
                            >
                                Cancel
                            </Link>
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {team ? 'Save team' : 'Create team'}
                        </Button>
                    </div>
                </form>
            </PageBody>
        </AppLayout>
    );
}
