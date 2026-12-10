<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per bulk assignment / allocation action (reports, grouped notifications).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_assignment_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('created_by')->constrained('users');
            $table->string('method', 16); // manual | selection | quantity | round_robin | allocation
            $table->unsignedSmallInteger('duration_days')->nullable();
            $table->unsignedInteger('lead_count')->default(0);
            $table->json('filters')->nullable();
            $table->string('status', 16)->default('completed'); // pending | processing | completed | failed
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_assignment_batches');
    }
};
