<?php

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\PermissionRegistrar;

/**
 * Takes the collection reports (and with them the emailed reports) and the audit trail away from
 * the Plaza Manager. Nothing is deleted: the Super Admin can grant either back on the role screen.
 */
return new class extends Migration
{
    /** @var list<Permission> */
    private array $permissions = [Permission::ViewReports, Permission::ViewAuditLogs];

    public function up(): void
    {
        $this->plazaManager()->revokePermissionTo(array_map(fn (Permission $permission): string => $permission->value, $this->permissions));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $this->plazaManager()->givePermissionTo(array_map(fn (Permission $permission): string => $permission->value, $this->permissions));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function plazaManager(): Role
    {
        return Role::findByName(UserRole::PlazaManager->value, config('auth.defaults.guard'));
    }
};
