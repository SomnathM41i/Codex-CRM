<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 10: per-user e-mail choices for notifications, and a marker so each lead entering the
 * review queue is announced to its reviewers once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('notification_preferences')->nullable()->after('last_login_ip');
        });

        Schema::table('lead_reviews', function (Blueprint $table) {
            $table->timestamp('notified_at')->nullable()->after('new_assignment_id');
            $table->index(['status', 'notified_at']);
        });
    }

    public function down(): void
    {
        Schema::table('lead_reviews', function (Blueprint $table) {
            $table->dropIndex(['status', 'notified_at']);
            $table->dropColumn('notified_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notification_preferences');
        });
    }
};
