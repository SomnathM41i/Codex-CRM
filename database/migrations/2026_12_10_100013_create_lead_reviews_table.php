<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manager review queue. A row is created when a telecaller assignment ends without a
 * successor (expiry, revoke, user deactivated). Also adds the deferred foreign keys
 * between leads, lead_assignments and lead_reviews.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('lead_id')->constrained('leads');
            $table->foreignId('assignment_id')->unique()->constrained('lead_assignments'); // the assignment that ended
            $table->string('trigger', 20); // expired | revoked | user_deactivated
            $table->foreignId('team_id')->nullable()->constrained('teams'); // NULL = Client Admin queue
            $table->foreignId('previous_user_id')->constrained('users');
            $table->string('status', 20)->default('pending'); // pending | on_hold | reassigned | returned_to_pool | closed
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->foreignId('new_assignment_id')->nullable()->constrained('lead_assignments');
            $table->timestamps();

            $table->index(['organization_id', 'team_id', 'status']);
            $table->index(['lead_id', 'created_at']);
        });

        Schema::table('lead_assignments', function (Blueprint $table) {
            $table->foreign('review_id')->references('id')->on('lead_reviews');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->foreign('current_assignment_id')->references('id')->on('lead_assignments');
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropForeign(['current_assignment_id']);
        });

        Schema::table('lead_assignments', function (Blueprint $table) {
            $table->dropForeign(['review_id']);
        });

        Schema::dropIfExists('lead_reviews');
    }
};
