<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Email verification is now enforced for the organization area (self-registered admins must
 * confirm their address). Every account that already exists was created by the platform or by
 * an organization administrator, who vouched for the address, so it is marked verified.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')->whereNull('email_verified_at')->update(['email_verified_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        // Not reversible: we cannot tell which addresses were verified before.
    }
};
