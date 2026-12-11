<?php

namespace App\Queries;

use App\Enums\AssignmentStatus;
use App\Enums\CustomFieldType;
use App\Enums\LeadAssignmentState;
use App\Enums\LeadStage;
use App\Enums\LeadTemperature;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\User;
use App\Support\Leads\LeadMobile;
use App\Support\Phone\PhoneNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Search, filters and sorting for the lead list. Always starts from VisibleLeadsQuery, so a
 * filter can only narrow what the user may see. Unknown filter values are ignored.
 */
final class LeadListQuery
{
    public const SORTS = ['created_at', 'updated_at', 'name', 'last_contacted_at', 'next_followup_at'];

    public const PER_PAGE = [25, 50, 100];

    public function __construct(
        private readonly VisibleLeadsQuery $visibleLeads,
        private readonly PhoneNormalizer $phones,
        private readonly LeadMobile $mobile,
    ) {}

    /**
     * @param  array<string, mixed>  $filters  the request's query string
     * @param  Collection<int, CustomFieldDefinition>  $fields  filterable fields this user may see
     * @return Builder<Lead>
     */
    public function build(User $user, array $filters, Collection $fields): Builder
    {
        $query = $this->visibleLeads->for($user);

        $this->search($query, trim((string) ($filters['q'] ?? '')));

        foreach (['status' => 'lead_status_id', 'source' => 'lead_source_id', 'category' => 'lead_category_id', 'import' => 'lead_import_id'] as $key => $column) {
            $ids = array_values(array_filter(array_map('intval', Arr::wrap($filters[$key] ?? []))));
            if ($ids !== []) {
                $query->whereIn("leads.{$column}", $ids);
            }
        }

        if (($stage = LeadStage::tryFrom((string) ($filters['stage'] ?? ''))) !== null) {
            $query->whereIn('leads.lead_status_id', fn (QueryBuilder $q) => $q->select('id')->from('lead_statuses')
                ->whereColumn('lead_statuses.organization_id', 'leads.organization_id')->where('stage', $stage->value));
        }

        $temperatures = Arr::wrap($filters['temperature'] ?? []);
        $values = array_values(array_filter(array_map(fn ($t) => LeadTemperature::tryFrom((string) $t)?->value, $temperatures)));
        if (in_array('none', $temperatures, true)) {
            $query->where(fn (Builder $q) => $q->whereNull('leads.temperature')->when($values !== [], fn ($q) => $q->orWhereIn('leads.temperature', $values)));
        } elseif ($values !== []) {
            $query->whereIn('leads.temperature', $values);
        }

        $states = array_values(array_filter(array_map(fn ($s) => LeadAssignmentState::tryFrom((string) $s)?->value, Arr::wrap($filters['state'] ?? []))));
        if ($states !== []) {
            $query->whereIn('leads.assignment_state', $states);
        }

        // Current holder of an active assignment or allocation (e.g. a telecaller who left a team, OPEN-5).
        $assignee = (int) ($filters['assignee'] ?? 0);
        if ($assignee > 0) {
            $query->whereIn('leads.current_assignment_id', fn (QueryBuilder $q) => $q->select('id')->from('lead_assignments')
                ->whereColumn('lead_assignments.organization_id', 'leads.organization_id')
                ->where('assignee_id', $assignee)->where('status', AssignmentStatus::Active->value));
        }

        if (($from = self::date($filters['created_from'] ?? null)) !== null) {
            $query->where('leads.created_at', '>=', $from.' 00:00:00');
        }
        if (($to = self::date($filters['created_to'] ?? null)) !== null) {
            $query->where('leads.created_at', '<=', $to.' 23:59:59');
        }

        $custom = is_array($filters['cf'] ?? null) ? $filters['cf'] : [];
        foreach ($fields as $field) {
            if (array_key_exists($field->key, $custom)) {
                $this->customFilter($query, $field, $custom[$field->key]);
            }
        }

        $sort = in_array($filters['sort'] ?? null, self::SORTS, true) ? $filters['sort'] : 'created_at';
        $direction = ($filters['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy("leads.{$sort}", $direction)->orderBy('leads.id', $direction);
    }

    /**
     * @param  Builder<Lead>  $query
     */
    private function search(Builder $query, string $term): void
    {
        if ($term === '') {
            return;
        }

        $phone = $this->phones->normalize($term, $this->mobile->defaultCountry());
        $digits = preg_replace('/\D+/', '', $term) ?? '';
        $like = '%'.addcslashes($term, '%_\\').'%';

        $query->where(function (Builder $q) use ($phone, $digits, $like, $term) {
            if ($phone !== null) {
                $q->orWhere('leads.mobile_e164', $phone->e164);
            }
            if (strlen($digits) >= 4) {
                $q->orWhere('leads.mobile_e164', 'like', '%'.$digits.'%');
            }
            $q->orWhere('leads.name', 'like', $like);
            if (str_contains($term, '@') || strlen($term) >= 3) {
                $q->orWhere('leads.email', 'like', addcslashes(mb_strtolower($term), '%_\\').'%');
            }
        });
    }

    /**
     * @param  Builder<Lead>  $query
     */
    private function customFilter(Builder $query, CustomFieldDefinition $field, mixed $value): void
    {
        $exists = fn (callable $condition) => $query->whereExists(fn (QueryBuilder $q) => $condition(
            $q->selectRaw('1')->from('lead_custom_field_values as cfv')
                ->whereColumn('cfv.lead_id', 'leads.id')->where('cfv.field_id', $field->id)
        ));

        switch ($field->type) {
            case CustomFieldType::Select:
                if (is_string($value) && $value !== '') {
                    $exists(fn (QueryBuilder $q) => $q->where('cfv.value_string', $value));
                }
                break;

            case CustomFieldType::MultiSelect:
                if (is_string($value) && $value !== '') {
                    $exists(fn (QueryBuilder $q) => $q->whereJsonContains('cfv.value_json', $value));
                }
                break;

            case CustomFieldType::Boolean:
                if ($value === '1' || $value === '0') {
                    $exists(fn (QueryBuilder $q) => $q->where('cfv.value_boolean', $value === '1'));
                }
                break;

            case CustomFieldType::Number:
            case CustomFieldType::Decimal:
                $min = is_array($value) && is_numeric($value['min'] ?? null) ? (float) $value['min'] : null;
                $max = is_array($value) && is_numeric($value['max'] ?? null) ? (float) $value['max'] : null;
                if ($min !== null || $max !== null) {
                    $exists(fn (QueryBuilder $q) => $q->when($min !== null, fn ($q) => $q->where('cfv.value_number', '>=', $min))
                        ->when($max !== null, fn ($q) => $q->where('cfv.value_number', '<=', $max)));
                }
                break;

            case CustomFieldType::Date:
            case CustomFieldType::Datetime:
                $column = $field->type === CustomFieldType::Date ? 'cfv.value_date' : 'cfv.value_datetime';
                $from = is_array($value) ? self::date($value['from'] ?? null) : null;
                $to = is_array($value) ? self::date($value['to'] ?? null) : null;
                if ($from !== null || $to !== null) {
                    $exists(fn (QueryBuilder $q) => $q->when($from !== null, fn ($q) => $q->where($column, '>=', $from))
                        ->when($to !== null, fn ($q) => $q->where($column, '<=', $field->type === CustomFieldType::Date ? $to : $to.' 23:59:59')));
                }
                break;

            default: // text-like: "contains"
                if (is_string($value) && trim($value) !== '') {
                    $column = $field->type === CustomFieldType::Textarea ? 'cfv.value_text' : 'cfv.value_string';
                    $exists(fn (QueryBuilder $q) => $q->where($column, 'like', '%'.addcslashes(trim($value), '%_\\').'%'));
                }
        }
    }

    private static function date(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : null;
    }
}
