<?php

use App\Enums\Permission;
use App\Services\RolePermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the "Printers" menu permissions (view / manage) and grants them to the Plaza Manager.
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
            ->whereIn('name', [Permission::ViewPrinters->value, Permission::ManagePrinters->value])
            ->delete();
    }
};
