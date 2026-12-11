import { useForm } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { useState } from 'react';
import ExportController from '@/actions/App/Http/Controllers/Organization/ExportController';
import { FormField } from '@/components/form-field';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { NativeSelect } from '@/components/ui/native-select';

/**
 * Exports the lead list with the filters currently applied. The server decides the scope
 * (organization or the user's teams), checks the row limit and logs the export.
 */
export function ExportLeadsDialog({
    filters,
    teamOnly,
}: {
    filters: Record<string, unknown>;
    teamOnly: boolean;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm<{ format: 'csv' | 'xlsx' }>({ format: 'xlsx' });
    const errors = form.errors as Record<string, string | undefined>;
    const filtered = Object.keys(filters).some(
        (key) => !['page', 'per_page', 'sort', 'dir'].includes(key),
    );

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.transform((data) => ({ ...data, filters }));
        form.post(ExportController.store().url, {
            onSuccess: () => setOpen(false),
        });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);
                form.clearErrors();
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline">
                    <Download /> Export
                </Button>
            </DialogTrigger>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>Export leads</DialogTitle>
                        <DialogDescription>
                            {filtered
                                ? 'The leads matching the current search and filters'
                                : 'All the leads you can see'}
                            {teamOnly ? ', limited to your teams' : ''}. The
                            file is prepared in the background and appears on
                            the Exports page. Every export is recorded in the
                            audit log.
                        </DialogDescription>
                    </DialogHeader>
                    <FormField
                        label="Format"
                        htmlFor="format"
                        error={errors.format}
                    >
                        <NativeSelect
                            id="format"
                            value={form.data.format}
                            onChange={(e) =>
                                form.setData(
                                    'format',
                                    e.target.value as 'csv' | 'xlsx',
                                )
                            }
                        >
                            <option value="xlsx">Excel (.xlsx)</option>
                            <option value="csv">CSV (.csv)</option>
                        </NativeSelect>
                    </FormField>
                    {errors.export && (
                        <p className="text-sm text-destructive">
                            {errors.export}
                        </p>
                    )}
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            Prepare export
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
