import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import type { AssignOptions, AssignSource } from '@/types';

export type RecipientValue = {
    kind: 'telecaller' | 'manager_allocation';
    recipients: number[];
    team_id: number | '';
};

/**
 * Choose who receives leads: telecallers (one or more, or a whole team in round-robin), or a
 * manager when allocating. The server checks every choice again.
 */
export function RecipientPicker({
    options,
    source,
    value,
    onChange,
    allowAllocation = true,
}: {
    options: AssignOptions;
    source: AssignSource;
    value: RecipientValue;
    onChange: (value: RecipientValue) => void;
    allowAllocation?: boolean;
}) {
    const telecallers = options.telecallers.filter(
        (t) => source === 'pool' || t.managed,
    );
    const teams = options.teams.filter((t) => source === 'pool' || t.managed);
    const canAllocate =
        allowAllocation && source === 'pool' && options.allocate;
    const byTeam = teams
        .map((team) => ({
            ...team,
            members: telecallers.filter((t) => t.team_id === team.id),
        }))
        .filter((team) => team.members.length > 0);

    const toggle = (id: number, checked: boolean) =>
        onChange({
            ...value,
            team_id: '',
            recipients: checked
                ? [...value.recipients, id]
                : value.recipients.filter((r) => r !== id),
        });

    return (
        <div className="space-y-3">
            {canAllocate && (
                <div className="flex gap-4 text-sm">
                    <label className="flex items-center gap-2">
                        <input
                            type="radio"
                            name="recipient-kind"
                            checked={value.kind === 'telecaller'}
                            onChange={() =>
                                onChange({
                                    kind: 'telecaller',
                                    recipients: [],
                                    team_id: '',
                                })
                            }
                        />
                        Assign to telecallers
                    </label>
                    <label className="flex items-center gap-2">
                        <input
                            type="radio"
                            name="recipient-kind"
                            checked={value.kind === 'manager_allocation'}
                            onChange={() =>
                                onChange({
                                    kind: 'manager_allocation',
                                    recipients: [],
                                    team_id: '',
                                })
                            }
                        />
                        Allocate to a manager
                    </label>
                </div>
            )}

            {value.kind === 'manager_allocation' ? (
                <div className="grid gap-2">
                    <Label htmlFor="manager">Manager</Label>
                    <NativeSelect
                        id="manager"
                        value={value.recipients[0] ?? ''}
                        onChange={(e) =>
                            onChange({
                                ...value,
                                recipients: e.target.value
                                    ? [Number(e.target.value)]
                                    : [],
                            })
                        }
                    >
                        <option value="">Choose a manager…</option>
                        {options.managers.map((m) => (
                            <option key={m.id} value={m.id}>
                                {m.name} ({m.teams})
                            </option>
                        ))}
                    </NativeSelect>
                    <p className="text-xs text-muted-foreground">
                        The manager hands the leads to their telecallers.
                        Allocations do not expire.
                    </p>
                </div>
            ) : byTeam.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    No active telecallers to assign to. Add telecallers to an
                    active sales team first.
                </p>
            ) : (
                <div className="space-y-3">
                    <div className="grid gap-2">
                        <Label htmlFor="rotation-team">
                            Whole team, in turn (round-robin)
                        </Label>
                        <NativeSelect
                            id="rotation-team"
                            value={value.team_id}
                            onChange={(e) =>
                                onChange({
                                    ...value,
                                    recipients: [],
                                    team_id: e.target.value
                                        ? Number(e.target.value)
                                        : '',
                                })
                            }
                        >
                            <option value="">
                                No — I choose the telecallers
                            </option>
                            {byTeam.map((team) => (
                                <option key={team.id} value={team.id}>
                                    {team.name} ({team.members.length}{' '}
                                    telecallers)
                                </option>
                            ))}
                        </NativeSelect>
                    </div>

                    {value.team_id === '' && (
                        <div className="max-h-64 space-y-3 overflow-y-auto rounded-md border p-3">
                            {byTeam.map((team) => (
                                <fieldset key={team.id} className="space-y-2">
                                    <legend className="text-xs font-medium text-muted-foreground">
                                        {team.name}
                                    </legend>
                                    {team.members.map((t) => (
                                        <label
                                            key={t.id}
                                            className="flex items-center gap-2 text-sm"
                                        >
                                            <Checkbox
                                                checked={value.recipients.includes(
                                                    t.id,
                                                )}
                                                onCheckedChange={(c) =>
                                                    toggle(t.id, c === true)
                                                }
                                            />
                                            {t.name}
                                        </label>
                                    ))}
                                </fieldset>
                            ))}
                        </div>
                    )}
                    {value.recipients.length > 1 && (
                        <p className="text-xs text-muted-foreground">
                            Leads are shared out in turn between the{' '}
                            {value.recipients.length} chosen telecallers.
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}
