<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Typed custom-field values: one row per lead per field, stored in the column matching
 * the field type so each field can be filtered with an index (PROJECT_ARCHITECTURE.md §8).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_custom_field_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->foreignId('lead_id')->constrained('leads');
            $table->foreignId('field_id')->constrained('custom_field_definitions');
            $table->string('value_string')->nullable();      // text, email, url, phone, select key
            $table->text('value_text')->nullable();          // textarea
            $table->decimal('value_number', 18, 4)->nullable(); // number, decimal
            $table->date('value_date')->nullable();
            $table->timestamp('value_datetime')->nullable();
            $table->boolean('value_boolean')->nullable();
            $table->json('value_json')->nullable();          // multi_select
            $table->timestamps();

            $table->unique(['lead_id', 'field_id']);
            $table->index(['field_id', 'value_string']);
            $table->index(['field_id', 'value_number']);
            $table->index(['field_id', 'value_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_custom_field_values');
    }
};
