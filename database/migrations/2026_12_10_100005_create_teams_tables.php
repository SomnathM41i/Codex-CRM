<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SALES teams (not Spatie "teams") and their membership history.
 * Membership rows are closed with left_at, never deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->string('name', 100);
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            // Round-robin pointer: last telecaller who received a lead from this team's rotation.
            $table->foreignId('rr_last_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['organization_id', 'name']);
        });

        Schema::create('team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('team_id')->constrained('teams');
            $table->foreignId('user_id')->constrained('users');
            $table->string('member_role', 16); // manager | telecaller
            $table->timestamp('joined_at');
            $table->timestamp('left_at')->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('removed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // 1 while the membership is active, NULL once closed. MySQL allows many NULLs in a
            // UNIQUE index, so this permits any amount of history but only one active row.
            $table->unsignedTinyInteger('active_flag')->nullable()
                ->storedAs('IF(`left_at` IS NULL, 1, NULL)');
            // A telecaller may have only ONE active team (decision D).
            $table->unsignedBigInteger('active_telecaller_user_id')->nullable()
                ->storedAs("IF(`member_role` = 'telecaller' AND `left_at` IS NULL, `user_id`, NULL)");

            $table->unique(['team_id', 'user_id', 'active_flag'], 'team_members_one_active_membership_unique');
            $table->unique('active_telecaller_user_id', 'team_members_one_active_team_per_telecaller_unique');
            $table->index(['user_id', 'member_role', 'left_at']);
            $table->index(['team_id', 'member_role', 'left_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('team_members');
        Schema::dropIfExists('teams');
    }
};
