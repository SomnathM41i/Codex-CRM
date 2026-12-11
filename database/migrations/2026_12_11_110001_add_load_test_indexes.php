<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 11 load test (200k leads, 400k calls, 500k activities in one organization): covering
 * indexes for the visibility rules, lead counts, and the report/dashboard aggregates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            // Covering for: count(*) of not-deleted leads, group by assignment_state (dashboard), and
            // the assignable pool count (available, open, no current assignment) on the assignments page.
            $table->index(['organization_id', 'assignment_state', 'deleted_at', 'closed_at', 'current_assignment_id'], 'leads_org_state_pool_index');
        });

        Schema::table('lead_assignments', function (Blueprint $table) {
            // VisibleLeadsQuery team rule: lead ids under the manager's teams.
            $table->index(['organization_id', 'team_id', 'lead_id'], 'lead_assignments_org_team_lead_index');
            // PerformanceReport "assigned" per telecaller over a period.
            $table->index(['organization_id', 'kind', 'assigned_at', 'assignee_id'], 'lead_assignments_org_kind_assigned_index');
        });

        Schema::table('lead_reviews', function (Blueprint $table) {
            $table->index(['organization_id', 'team_id', 'lead_id'], 'lead_reviews_org_team_lead_index');
        });

        Schema::table('lead_calls', function (Blueprint $table) {
            // PerformanceReport calls / connected / talk time per user over a period. Replaces the
            // (organization_id, user_id, called_at) index with a covering one: same prefix (per-user
            // lookups unchanged), and the grouped aggregate no longer reads table rows.
            // Create before drop: the organization_id foreign key needs an index starting with it.
            $table->index(['organization_id', 'user_id', 'called_at', 'outcome', 'duration_seconds'], 'lead_calls_org_user_called_report_index');
            $table->dropIndex(['organization_id', 'user_id', 'called_at']);
        });

        Schema::table('lead_followups', function (Blueprint $table) {
            // Follow-ups done per user over a period, and overdue per assignee.
            $table->index(['organization_id', 'status', 'completed_at', 'completed_by'], 'lead_followups_org_status_completed_index');
            $table->index(['organization_id', 'status', 'scheduled_at', 'assigned_to'], 'lead_followups_org_status_scheduled_to_index');
            // Superseded by the index above (same prefix).
            $table->dropIndex(['organization_id', 'status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::table('lead_followups', function (Blueprint $table) {
            $table->index(['organization_id', 'status', 'scheduled_at']);
            $table->dropIndex('lead_followups_org_status_scheduled_to_index');
            $table->dropIndex('lead_followups_org_status_completed_index');
        });
        Schema::table('lead_calls', function (Blueprint $table) {
            $table->index(['organization_id', 'user_id', 'called_at']);
            $table->dropIndex('lead_calls_org_user_called_report_index');
        });
        Schema::table('lead_reviews', fn (Blueprint $table) => $table->dropIndex('lead_reviews_org_team_lead_index'));
        Schema::table('lead_assignments', function (Blueprint $table) {
            $table->dropIndex('lead_assignments_org_kind_assigned_index');
            $table->dropIndex('lead_assignments_org_team_lead_index');
        });
        Schema::table('leads', fn (Blueprint $table) => $table->dropIndex('leads_org_state_pool_index'));
    }
};
