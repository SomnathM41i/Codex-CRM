<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Header row and a few sample rows, read when the file is uploaded, so the mapping
 * screen never has to re-open a large spreadsheet.
 *
 * prepared_path / prepared_offset: the file is read once into a plain internal CSV; the
 * validation jobs resume from a byte offset in it instead of re-reading the spreadsheet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_imports', function (Blueprint $table) {
            $table->json('headers')->nullable()->after('status');
            $table->json('sample_rows')->nullable()->after('headers');
            $table->string('csv_delimiter', 1)->nullable()->after('file_type');
            $table->string('prepared_path')->nullable()->after('stored_path');
            $table->unsignedBigInteger('prepared_offset')->default(0)->after('last_processed_row');
        });

        Schema::table('lead_import_rows', function (Blueprint $table) {
            $table->foreignId('lead_category_id')->nullable()->after('location')->constrained('lead_categories');
        });
    }

    public function down(): void
    {
        Schema::table('lead_import_rows', function (Blueprint $table) {
            $table->dropConstrainedForeignId('lead_category_id');
        });

        Schema::table('lead_imports', function (Blueprint $table) {
            $table->dropColumn(['headers', 'sample_rows', 'csv_delimiter', 'prepared_path', 'prepared_offset']);
        });
    }
};
