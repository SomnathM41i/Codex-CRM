<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-row staging for imports (replaces lead_import_errors). Drives the full-file preview
 * and the error report. Problem rows are kept permanently; valid rows are pruned after import.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_import_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('lead_import_id')->constrained('lead_imports')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->json('raw_data');
            $table->string('name', 150)->nullable();
            $table->string('mobile_raw', 40)->nullable();
            $table->string('mobile_e164', 16)->nullable();
            $table->char('mobile_country', 2)->nullable();
            $table->string('email')->nullable();
            $table->string('location', 191)->nullable();
            $table->json('custom_values')->nullable(); // mapped custom-field values, keyed by field key
            $table->string('status', 20); // valid | invalid | duplicate_in_file | duplicate_existing | imported | failed
            $table->json('errors')->nullable();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->timestamps();

            $table->unique(['lead_import_id', 'row_number']);
            $table->index(['lead_import_id', 'status']);
            $table->index(['lead_import_id', 'mobile_e164']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_import_rows');
    }
};
