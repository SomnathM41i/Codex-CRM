<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per uploaded Excel/CSV file: import history, mapping and progress counters.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('uploaded_by')->constrained('users');
            $table->foreignId('lead_source_id')->nullable()->constrained('lead_sources');
            $table->string('original_filename');
            $table->string('stored_path'); // private disk
            $table->char('file_hash', 64);
            $table->string('file_type', 8); // csv | xlsx | xls
            $table->string('status', 16)->default('uploaded');
            $table->json('column_mapping')->nullable();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('imported_count')->default(0);
            $table->unsignedInteger('duplicate_in_file_count')->default(0);
            $table->unsignedInteger('duplicate_existing_count')->default(0);
            $table->unsignedInteger('invalid_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->unsignedInteger('last_processed_row')->default(0); // resume point for chunked jobs
            $table->string('batch_id', 36)->nullable(); // job_batches.id
            $table->text('failure_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
            $table->index(['organization_id', 'status']);
            $table->index(['organization_id', 'file_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_imports');
    }
};
