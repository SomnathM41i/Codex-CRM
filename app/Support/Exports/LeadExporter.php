<?php

namespace App\Support\Exports;

use App\Enums\ExportScope;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadCustomFieldValue;
use App\Models\User;
use App\Queries\LeadListQuery;
use App\Queries\VisibleLeadsQuery;
use App\Support\CustomFields\LeadCustomValues;
use App\Support\Leads\LeadFieldAccess;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

/**
 * The lead export (§5.13): the lead list with the filters the user chose, as CSV or XLSX.
 *
 * The rows are exactly what the lead list would show this user (LeadListQuery starts from
 * VisibleLeadsQuery). A team-level export is narrowed further to the teams the user manages.
 * Custom fields follow the same visibility as the lead page.
 */
final class LeadExporter
{
    public const FORMATS = ['csv', 'xlsx'];

    /** Filter keys the lead list understands; anything else in a request is dropped. */
    public const FILTER_KEYS = ['q', 'status', 'source', 'category', 'import', 'stage', 'temperature', 'state', 'assignee', 'created_from', 'created_to', 'cf', 'sort', 'dir'];

    public function __construct(
        private readonly LeadListQuery $list,
        private readonly VisibleLeadsQuery $visibleLeads,
        private readonly LeadFieldAccess $access,
    ) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public static function cleanFilters(array $filters): array
    {
        return array_filter(
            array_intersect_key($filters, array_flip(self::FILTER_KEYS)),
            fn ($value) => $value !== null && $value !== '' && $value !== [],
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Lead>
     */
    public function query(User $user, ExportScope $scope, array $filters): Builder
    {
        $filterable = $this->access->visibleFields($user)->filter(fn (CustomFieldDefinition $f) => $f->is_filterable)->values();
        $query = $this->list->build($user, self::cleanFilters($filters), $filterable);

        if ($scope === ExportScope::Team) {
            $this->visibleLeads->underTeams($query, $user->managedTeamIds(), $user);
        }

        return $query;
    }

    /**
     * Writes the file and returns the number of rows written (never more than $maxRows).
     *
     * @param  Builder<Lead>  $query
     */
    public function write(User $user, Builder $query, string $format, string $absolutePath, string $timezone, int $maxRows): int
    {
        $fields = $this->access->visibleFields($user);
        $writer = $format === 'xlsx' ? new XlsxWriter : new CsvWriter;
        $guard = $format === 'csv';
        $writer->openToFile($absolutePath);
        $writer->addRow(Row::fromValues([...self::headings(), ...$fields->pluck('label')->all()]));

        $written = 0;
        $time = fn (?CarbonInterface $at) => $at?->setTimezone($timezone)->format('Y-m-d H:i') ?? '';

        $query->reorder()
            ->with(['status:id,name,stage', 'source:id,name', 'category:id,name', 'currentAssignment:id,assignee_id,expires_at', 'currentAssignment.assignee:id,name'])
            ->chunkById((int) config('crm.exports.chunk_size'), function (Collection $leads) use ($writer, $fields, $guard, $time, $maxRows, &$written) {
                $values = LeadCustomFieldValue::query()->whereIn('lead_id', $leads->modelKeys())
                    ->whereIn('field_id', $fields->pluck('id')->all())->get()->groupBy('lead_id');

                foreach ($leads as $lead) {
                    /** @var Lead $lead */
                    if ($written >= $maxRows) {
                        return false;
                    }

                    $stored = ($values->get($lead->id) ?? collect())->keyBy('field_id');
                    $cells = [
                        (string) $lead->id,
                        $lead->name,
                        $lead->mobile_e164,
                        $lead->email ?? '',
                        $lead->location ?? '',
                        $lead->status->name ?? '',
                        $lead->status?->stage->label() ?? '',
                        $lead->source->name ?? '',
                        $lead->category->name ?? '',
                        $lead->temperature?->label() ?? '',
                        $lead->assignment_state->label(),
                        $lead->currentAssignment?->assignee->name ?? '',
                        $time($lead->currentAssignment?->expires_at),
                        $time($lead->created_at),
                        $time($lead->last_contacted_at),
                        $time($lead->next_followup_at),
                        $time($lead->closed_at),
                    ];
                    foreach ($fields as $field) {
                        $cells[] = LeadCustomValues::display($field, LeadCustomValues::raw($field, $stored->get($field->id))) ?? '';
                    }

                    $writer->addRow(Row::fromValues($guard ? array_map(self::safeCell(...), $cells) : $cells));
                    $written++;
                }

                return true;
            }, 'leads.id', 'id');

        $writer->close();

        return $written;
    }

    /** @return list<string> */
    public static function headings(): array
    {
        return [
            __('ID'), __('Name'), __('Mobile'), __('Email'), __('Location'), __('Status'), __('Stage'), __('Source'),
            __('Category'), __('Temperature'), __('Assignment state'), __('Assigned to'), __('Assignment expires'),
            __('Created'), __('Last contacted'), __('Next follow-up'), __('Closed'),
        ];
    }

    /**
     * Stops spreadsheet programs from running a CSV cell as a formula (CSV injection).
     * Plain numbers, such as +919876543210 or -12.5, cannot be formulas and are kept as they are.
     */
    public static function safeCell(mixed $value): string
    {
        $value = (string) $value;

        if ($value === '' || preg_match('/^[+-]?\d+(\.\d+)?$/', $value) === 1) {
            return $value;
        }

        return in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
