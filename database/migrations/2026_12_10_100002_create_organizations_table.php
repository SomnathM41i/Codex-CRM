<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenants. Also links users to organizations and enforces that every user is
 * either organization staff or platform staff — never both, never neither.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_type_id')->constrained('business_types');
            $table->string('name', 150);
            $table->string('code', 30)->unique(); // immutable short code
            $table->string('email')->nullable();
            $table->string('phone', 32)->nullable();
            $table->text('address')->nullable();
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->char('default_country', 2)->default('IN');
            // Organization-level settings (default assignment days, expiry-warning hours, …).
            $table->json('settings')->nullable();
            $table->string('status', 16)->default('active'); // active | suspended | terminated
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('terminated_at')->nullable();
            $table->timestamp('purge_after')->nullable(); // retention policy for terminated organizations
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreign('organization_id')->references('id')->on('organizations');
        });

        DB::statement(
            'ALTER TABLE users ADD CONSTRAINT users_org_xor_platform_role_check '
            .'CHECK ((organization_id IS NULL) <> (platform_role IS NULL))'
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_org_xor_platform_role_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['organization_id']);
        });

        Schema::dropIfExists('organizations');
    }
};
