<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Complete assignment history. Each row is one person's window on one lead:
 * a manager allocation or a telecaller assignment. Rows are never reactivated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('lead_id')->constrained('leads');
            $table->string('kind', 20); // manager_allocation | telecaller
            $table->foreignId('assignee_id')->constrained('users');
            $table->foreignId('assigned_by')->constrained('users');
            $table->foreignId('team_id')->nullable()->constrained('teams'); // team snapshot at assignment time
            $table->foreignId('batch_id')->nullable()->constrained('lead_assignment_batches');
            $table->foreignId('previous_assignment_id')->nullable()->constrained('lead_assignments');
            $table->unsignedBigInteger('review_id')->nullable(); // FK added with lead_reviews
            $table->unsignedSmallInteger('duration_days')->nullable();
            $table->timestamp('assigned_at');
            $table->timestamp('expires_at')->nullable();          // NULL for manager allocations
            $table->timestamp('original_expires_at')->nullable(); // never changed by extensions
            $table->unsignedSmallInteger('extension_count')->default(0);
            $table->string('status', 24); // see App\Enums\AssignmentStatus
            $table->timestamp('ended_at')->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users');
            $table->string('end_reason', 32)->nullable();
            $table->timestamp('expiry_warning_sent_at')->nullable();
            $table->timestamps();

            // At most ONE open record per lead (open = active or expired_pending_review).
            // Row locks prevent races; this unique index is the database-level safety net.
            $table->unsignedBigInteger('open_lead_id')->nullable()
                ->storedAs("CASE WHEN `status` IN ('active', 'expired_pending_review') THEN `lead_id` END");
            $table->unique('open_lead_id', 'lead_assignments_one_open_per_lead_unique');

            $table->index(['assignee_id', 'kind', 'status', 'expires_at']);
            $table->index(['status', 'expires_at']);
            $table->index(['team_id', 'lead_id']);
            $table->index(['lead_id', 'assigned_at']);
            $table->index(['organization_id', 'assigned_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_assignments');
    }
};
