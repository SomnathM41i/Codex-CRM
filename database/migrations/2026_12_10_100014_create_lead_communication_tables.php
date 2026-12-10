<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Communication history. Every row belongs to the LEAD (never copied on reassignment);
 * authors are immutable. assignment_id records which assignment a record was made under.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_calls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('lead_id')->constrained('leads');
            $table->foreignId('assignment_id')->nullable()->constrained('lead_assignments');
            $table->foreignId('user_id')->constrained('users'); // caller
            $table->timestamp('called_at');
            $table->unsignedInteger('duration_seconds')->default(0);
            $table->string('outcome', 20); // see App\Enums\CallOutcome
            $table->text('customer_response')->nullable();
            $table->text('notes')->nullable();
            // Reserved for a future telephony integration (not used in the MVP).
            $table->string('provider', 50)->nullable();
            $table->string('external_call_id', 100)->nullable();
            $table->string('recording_url', 500)->nullable();
            $table->timestamps();

            $table->index(['lead_id', 'called_at']);
            $table->index(['organization_id', 'user_id', 'called_at']);
        });

        Schema::create('lead_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('lead_id')->constrained('leads');
            $table->foreignId('assignment_id')->nullable()->constrained('lead_assignments');
            $table->foreignId('user_id')->constrained('users'); // author
            $table->text('body');
            // Notes are immutable; a correction is a new note pointing at the one it corrects.
            $table->foreignId('corrects_note_id')->nullable()->constrained('lead_notes');
            $table->timestamps();

            $table->index(['lead_id', 'created_at']);
        });

        Schema::create('lead_followups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('lead_id')->constrained('leads');
            $table->foreignId('origin_assignment_id')->nullable()->constrained('lead_assignments'); // immutable
            $table->foreignId('assignment_id')->nullable()->constrained('lead_assignments');        // current
            $table->foreignId('created_by')->constrained('users');                                  // immutable
            $table->foreignId('assigned_to')->constrained('users');                                 // current
            $table->timestamp('scheduled_at');                                                      // immutable
            $table->text('notes')->nullable();                                                      // immutable
            $table->string('status', 16)->default('pending'); // pending | completed | cancelled ("overdue" is computed)
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users');
            $table->text('completion_notes')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->string('cancel_reason', 255)->nullable();
            $table->foreignId('lead_call_id')->nullable()->constrained('lead_calls');
            $table->timestamp('reminder_sent_at')->nullable();
            $table->timestamp('overdue_notified_at')->nullable();
            $table->timestamps();

            $table->index(['assigned_to', 'status', 'scheduled_at']);
            $table->index(['lead_id', 'status']);
            $table->index(['organization_id', 'status', 'scheduled_at']);
        });

        Schema::create('lead_followup_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('followup_id')->constrained('lead_followups');
            $table->foreignId('lead_id')->constrained('leads');
            $table->foreignId('from_user_id')->constrained('users');
            $table->foreignId('to_user_id')->constrained('users');
            $table->foreignId('from_assignment_id')->nullable()->constrained('lead_assignments');
            $table->foreignId('to_assignment_id')->constrained('lead_assignments');
            $table->foreignId('review_id')->nullable()->constrained('lead_reviews');
            $table->foreignId('transferred_by')->constrained('users');
            $table->timestamp('transferred_at');
            $table->string('reason', 500)->nullable();

            $table->index('followup_id');
            $table->index(['lead_id', 'transferred_at']);
        });

        Schema::create('lead_correction_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('lead_id')->constrained('leads');
            $table->foreignId('requested_by')->constrained('users');
            $table->string('field', 80); // name | mobile | email | custom:{key}
            $table->text('current_value')->nullable();
            $table->text('proposed_value');
            $table->string('reason', 500);
            $table->string('status', 16)->default('pending'); // pending | approved | rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'status']);
            $table->index(['lead_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_correction_requests');
        Schema::dropIfExists('lead_followup_transfers');
        Schema::dropIfExists('lead_followups');
        Schema::dropIfExists('lead_notes');
        Schema::dropIfExists('lead_calls');
    }
};
