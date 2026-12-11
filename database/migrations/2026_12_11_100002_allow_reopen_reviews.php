<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7: a closed lead that is reopened (OPEN-8) goes on hold through a review that no
 * ended assignment created, so the assignment and the previous telecaller become optional.
 * Every other trigger still fills both (enforced in the actions).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_reviews', function (Blueprint $table) {
            $table->foreignId('assignment_id')->nullable()->change();
            $table->foreignId('previous_user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('lead_reviews', function (Blueprint $table) {
            $table->foreignId('assignment_id')->nullable(false)->change();
            $table->foreignId('previous_user_id')->nullable(false)->change();
        });
    }
};
