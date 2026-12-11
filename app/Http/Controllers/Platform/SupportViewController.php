<?php

namespace App\Http\Controllers\Platform;

use App\Enums\CorrectionStatus;
use App\Enums\FollowupStatus;
use App\Enums\LeadAssignmentState;
use App\Enums\ReviewStatus;
use App\Enums\TeamMemberRole;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CustomFieldDefinition;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\LeadCategory;
use App\Models\LeadCorrectionRequest;
use App\Models\LeadFollowup;
use App\Models\LeadImport;
use App\Models\LeadReview;
use App\Models\LeadSource;
use App\Models\LeadStatus;
use App\Models\Organization;
use App\Models\Team;
use App\Models\TeamMember;
use App\Models\User;
use App\Support\Phone\PhoneNormalizer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What Codex support can see inside one organization (decision N, §9). Runs only behind
 * EnterSupportSession: a read-only tenant context, every view audited. Deliberately narrow:
 *  - configuration, users, teams, imports and the audit log, to diagnose set-up problems;
 *  - one lead at a time, looked up by exact ID or mobile number, with contact details masked
 *    and the history shown as events only (no call notes, notes or follow-up text);
 *  - no lead lists, no exports, no changes.
 */
class SupportViewController extends Controller
{
    public const SECTIONS = ['overview', 'users', 'activity', 'lead'];

    public function __construct(private readonly TenantContext $tenant) {}

    public function overview(): Response
    {
        $organization = $this->organization();
        $states = Lead::query()->toBase()->selectRaw('assignment_state, count(*) as total')->groupBy('assignment_state')->pluck('total', 'assignment_state');

        return $this->render('overview', [
            'profile' => [
                'name' => $organization->name,
                'code' => $organization->code,
                'status' => $organization->status->value,
                'timezone' => $organization->timezone,
                'default_country' => $organization->default_country,
                'created_at' => $organization->created_at?->toIso8601String(),
                'settings' => $organization->settings,
            ],
            'counts' => [
                'users_active' => User::query()->where('organization_id', $organization->id)->where('status', UserStatus::Active->value)->count(),
                'users_inactive' => User::query()->where('organization_id', $organization->id)->where('status', '!=', UserStatus::Active->value)->count(),
                'teams' => Team::query()->count(),
                'leads' => (int) $states->sum(),
                'reviews_pending' => LeadReview::query()->where('status', ReviewStatus::Pending->value)->count(),
                'followups_overdue' => LeadFollowup::query()->where('status', FollowupStatus::Pending->value)->where('scheduled_at', '<', now())->count(),
                'corrections_pending' => LeadCorrectionRequest::query()->where('status', CorrectionStatus::Pending->value)->count(),
            ],
            'states' => collect(LeadAssignmentState::cases())->map(fn (LeadAssignmentState $s) => ['label' => $s->label(), 'total' => (int) ($states[$s->value] ?? 0)])->values(),
            'teams' => Team::query()->orderBy('name')->get(['id', 'name', 'is_active'])->map(fn (Team $t) => [
                'name' => $t->name,
                'active' => (bool) $t->is_active,
                'managers' => TeamMember::query()->active()->where('team_id', $t->id)->where('member_role', TeamMemberRole::Manager->value)->count(),
                'telecallers' => TeamMember::query()->active()->where('team_id', $t->id)->where('member_role', TeamMemberRole::Telecaller->value)->count(),
            ])->values(),
            'config' => [
                'statuses' => LeadStatus::query()->orderBy('sort_order')->get(['name', 'stage', 'is_active', 'is_default'])
                    ->map(fn (LeadStatus $s) => ['name' => $s->name, 'detail' => $s->stage->label().($s->is_default ? ' · default' : ''), 'active' => (bool) $s->is_active])->values(),
                'sources' => LeadSource::query()->orderBy('name')->get(['name', 'is_active'])
                    ->map(fn (LeadSource $s) => ['name' => $s->name, 'detail' => null, 'active' => (bool) $s->is_active])->values(),
                'categories' => LeadCategory::query()->orderBy('sort_order')->get(['name', 'is_active'])
                    ->map(fn (LeadCategory $c) => ['name' => $c->name, 'detail' => null, 'active' => (bool) $c->is_active])->values(),
                'fields' => CustomFieldDefinition::query()->orderBy('sort_order')->get()
                    ->map(fn (CustomFieldDefinition $f) => ['name' => $f->label, 'detail' => $f->type->label().($f->is_required ? ' · required' : ''), 'active' => $f->archived_at === null])->values(),
            ],
        ]);
    }

    public function users(): Response
    {
        $users = User::query()->where('organization_id', $this->tenant->id())->orderBy('name')->get();
        $teams = TeamMember::query()->active()->with('team:id,name')->whereIn('user_id', $users->modelKeys())->get()->groupBy('user_id');

        return $this->render('users', [
            'users' => $users->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'status' => $u->status->value,
                'roles' => $u->getRoleNames()->values(),
                'teams' => ($teams->get($u->id) ?? collect())->map(fn (TeamMember $m) => ($m->team->name ?? '?').' ('.$m->member_role->value.')')->values(),
                'two_factor' => $u->two_factor_confirmed_at !== null,
                'last_login_at' => $u->last_login_at?->toIso8601String(),
            ])->values(),
        ]);
    }

    public function activity(): Response
    {
        $imports = LeadImport::query()->with('uploader:id,name')->latest('id')->limit(25)->get();
        $logs = AuditLog::query()->where('organization_id', $this->tenant->id())->latest('id')->limit(100)->get();
        $names = User::query()->withTrashed()->where('organization_id', $this->tenant->id())->whereIn('id', $logs->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        return $this->render('activity', [
            'imports' => $imports->map(fn (LeadImport $i) => [
                'id' => $i->id,
                'file' => $i->original_filename,
                'status' => $i->status->value,
                'rows' => $i->total_rows,
                'imported' => $i->imported_count,
                'problems' => $i->invalid_count + $i->failed_count + $i->duplicate_existing_count + $i->duplicate_in_file_count,
                'by' => $i->uploader?->name,
                'message' => $i->failure_message,
                'created_at' => $i->created_at?->toIso8601String(),
            ])->values(),
            // Actions only: the old/new values can hold customer data and are left out.
            'logs' => $logs->map(fn (AuditLog $l) => [
                'id' => $l->id,
                'action' => $l->action,
                'actor' => $l->user_id === null ? __('System') : ($names[$l->user_id] ?? __('Codex support')),
                'subject' => $l->auditable_type === null ? null : $l->auditable_type.' #'.$l->auditable_id,
                'created_at' => $l->created_at->toIso8601String(),
            ])->values(),
        ]);
    }

    public function lead(Request $request, PhoneNormalizer $phones): Response
    {
        $term = trim((string) $request->query('q', ''));
        $lead = null;

        if ($term !== '') {
            $organization = $this->organization();
            $phone = $phones->normalize($term, $organization->default_country);
            $lead = Lead::withTrashed()
                ->where(function ($q) use ($term, $phone) {
                    if (ctype_digit($term) && strlen($term) <= 9) {
                        $q->orWhere('id', (int) $term);
                    }
                    if ($phone !== null) {
                        $q->orWhere('mobile_e164', $phone->e164);
                    }
                    $q->orWhereRaw('1 = 0');
                })
                ->with(['status:id,name,stage', 'source:id,name', 'currentAssignment:id,assignee_id,expires_at,kind', 'currentAssignment.assignee:id,name'])
                ->first();
        }

        return $this->render('lead', [
            'q' => $term,
            'lead' => $lead === null ? null : [
                'id' => $lead->id,
                'name' => $lead->name,
                'mobile' => self::maskPhone($lead->mobile_e164),
                'email' => self::maskEmail($lead->email),
                'status' => $lead->status?->name,
                'stage' => $lead->status?->stage->label(),
                'source' => $lead->source?->name,
                'state' => $lead->assignment_state->label(),
                'assignee' => $lead->currentAssignment?->assignee?->name,
                'expires_at' => $lead->currentAssignment?->expires_at?->toIso8601String(),
                'created_at' => $lead->created_at?->toIso8601String(),
                'last_contacted_at' => $lead->last_contacted_at?->toIso8601String(),
                'next_followup_at' => $lead->next_followup_at?->toIso8601String(),
                'closed_at' => $lead->closed_at?->toIso8601String(),
                'deleted' => $lead->trashed(),
                'history' => LeadActivity::query()->where('lead_id', $lead->id)->latest('id')
                    ->limit((int) config('crm.support.lead_timeline_limit'))->with('user:id,name')->get()
                    ->map(fn (LeadActivity $a) => [
                        'id' => $a->id,
                        'event' => $a->type->label(),
                        'by' => $a->user_id === null ? __('System') : ($a->user->name ?? __('Codex support')),
                        'at' => $a->created_at->toIso8601String(),
                    ])->values(),
            ],
        ]);
    }

    public static function maskPhone(string $e164): string
    {
        $digits = strlen($e164);

        return $digits <= 6 ? str_repeat('•', $digits) : substr($e164, 0, 3).str_repeat('•', $digits - 7).substr($e164, -4);
    }

    public static function maskEmail(?string $email): ?string
    {
        if ($email === null || ! str_contains($email, '@')) {
            return $email === null ? null : '•••';
        }
        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 1).'•••@'.$domain;
    }

    /**
     * @param  array<string, mixed>  $props
     */
    private function render(string $section, array $props): Response
    {
        return Inertia::render('platform/support/show', ['section' => $section, ...$props]);
    }

    private function organization(): Organization
    {
        return Organization::query()->findOrFail($this->tenant->id());
    }
}
