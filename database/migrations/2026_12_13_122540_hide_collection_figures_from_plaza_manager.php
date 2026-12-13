<?php

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use App\Services\RolePermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Adds the "ticket totals and shift cash reconciliation" permission (granted to the Booth Operator,
 * not the Plaza Manager) and takes the dashboard collection summary and charts away from the
 * Plaza Manager. Nothing is deleted: the Super Admin can grant either back on the role screen.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(RolePermissionService::class)->install();

        Role::findByName(UserRole::PlazaManager->value, config('auth.defaults.guard'))
            ->revokePermissionTo(Permission::ViewCollectionSummary->value);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Role::findByName(UserRole::PlazaManager->value, config('auth.defaults.guard'))
            ->givePermissionTo(Permission::ViewCollectionSummary->value);

        DB::table(config('permission.table_names.permissions'))
            ->where('name', Permission::ViewCollectionTotals->value)
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
