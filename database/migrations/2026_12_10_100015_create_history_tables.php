<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Append-only history: the lead timeline, the system audit log, and logged exports.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('lead_id')->constrained('leads');
            $table->foreignId('user_id')->nullable()->constrained('users'); // NULL = system
            $table->foreignId('assignment_id')->nullable()->constrained('lead_assignments');
            $table->foreignId('team_id')->nullable()->constrained('teams'); // snapshot, for manager visibility
            $table->string('type', 40); // see App\Enums\LeadActivityType
            $table->nullableMorphs('subject'); // the call / note / follow-up / assignment / review
            $table->json('properties')->nullable(); // old/new values, reason …
            $table->foreignId('support_session_id')->nullable()->constrained('support_sessions');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['lead_id', 'created_at']);
            $table->index(['organization_id', 'type', 'created_at']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->nullable()->constrained('organizations'); // NULL = platform-level
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->foreignId('support_session_id')->nullable()->constrained('support_sessions');
            $table->string('action', 80);
            $table->nullableMorphs('auditable');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['organization_id', 'created_at']);
            $table->index(['action', 'created_at']);
        });

        Schema::create('data_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('requested_by')->constrained('users');
            $table->string('type', 40);
            $table->string('scope', 16); // organization | team
            $table->json('filters')->nullable();
            $table->string('status', 16)->default('pending'); // pending | processing | completed | failed | expired
            $table->unsignedInteger('row_count')->nullable();
            $table->string('file_path')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('download_count')->default(0);
            $table->timestamp('last_downloaded_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_exports');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('lead_activities');
    }
};
