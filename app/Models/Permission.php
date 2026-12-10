<?php

namespace App\Models;

use Spatie\Permission\Models\Permission as SpatiePermission;

/**
 * Global catalogue of ORGANIZATION-level permissions, seeded from
 * App\Support\Permissions\PermissionCatalogue. Organizations combine these into roles;
 * they cannot invent new ones. Platform abilities are Laravel Gates, not rows here.
 */
class Permission extends SpatiePermission {}
