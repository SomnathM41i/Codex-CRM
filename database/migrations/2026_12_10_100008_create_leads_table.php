<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The customer record. The lead owns its whole history (calls, notes, follow-ups,
 * activities); people only get time-limited access through assignments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('lead_import_id')->nullable()->constrained('lead_imports')->nullOnDelete();
            $table->foreignId('lead_source_id')->constrained('lead_sources');
            $table->foreignId('lead_category_id')->nullable()->constrained('lead_categories');
            $table->foreignId('lead_status_id')->constrained('lead_statuses');
            $table->string('temperature', 8)->nullable(); // hot | warm | cold | junk (NULL = not rated)

            $table->string('name', 150);
            $table->string('mobile_e164', 16); // normalized business key, e.g. +919876543210
            $table->char('mobile_country', 2);
            $table->string('mobile_raw', 40); // as provided
            $table->string('email')->nullable();
            $table->string('location', 191)->nullable();

            // Denormalized assignment pointer — changed only by assignment Actions, in the same
            // transaction as the lead_assignments change. FK added in the lead_reviews migration.
            $table->string('assignment_state', 16)->default('available');
            $table->unsignedBigInteger('current_assignment_id')->nullable();
            $table->foreignId('held_by')->nullable()->constrained('users');

            $table->timestamp('closed_at')->nullable();
            $table->string('closed_reason', 16)->nullable(); // converted | lost
            $table->timestamp('converted_at')->nullable();
            $table->timestamp('last_contacted_at')->nullable();
            $table->timestamp('next_followup_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
            $table->softDeletes();

            // Duplicate detection is per organization; soft-deleted leads still count (decision I).
            $table->unique(['organization_id', 'mobile_e164']);
            $table->index(['organization_id', 'assignment_state', 'created_at']);
            $table->index(['organization_id', 'lead_status_id']);
            $table->index(['organization_id', 'temperature']);
            $table->index(['organization_id', 'lead_category_id']);
            $table->index(['organization_id', 'email']);
            $table->index(['organization_id', 'next_followup_at']);
            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leads');
    }
};
