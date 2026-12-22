<?php

use App\Enums\Permission;
use App\Services\RolePermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the "Delete the tickets of a closed shift" permission. It is granted to the Super Admin only;
 * other roles receive it from the role screen if the admin chooses.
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
            ->where('name', Permission::DeleteTransactions->value)
            ->delete();
    }
};
