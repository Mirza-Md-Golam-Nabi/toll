<?php

namespace App\Policies;

use App\Enums\AppMode;
use App\Enums\Permission;
use App\Models\User;

/**
 * Printers are used by the phones, which connect only to the central server.
 */
class PrinterPolicy extends MasterDataPolicy
{
    protected Permission $viewPermission = Permission::ViewPrinters;

    protected Permission $managePermission = Permission::ManagePrinters;

    public function viewAny(User $user): bool
    {
        return AppMode::isCentral() && parent::viewAny($user);
    }
}
