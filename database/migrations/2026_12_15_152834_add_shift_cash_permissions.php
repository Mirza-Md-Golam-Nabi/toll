<?php

use App\Enums\Permission;
use App\Services\RolePermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Adds "enter the cash collected from a closed shift" (granted to the Plaza Manager) and
 * "see the cash difference of shifts" (Super Admin only). The Super Admin can change either
 * on the role screen.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(RolePermissionService::class)->install();
    }

    public function down(): void
    {
        DB::table(config('permission.table_names.permissions'))
            ->whereIn('name', [Permission::RecordShiftCash->value, Permission::ViewCashDifference->value])
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
