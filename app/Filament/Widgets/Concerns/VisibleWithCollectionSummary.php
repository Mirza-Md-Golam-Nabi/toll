<?php

namespace App\Filament\Widgets\Concerns;

use App\Enums\Permission;
use App\Support\Toll;

/**
 * Dashboard widgets that show collection figures (revenue, vehicle counts): which roles see them
 * is chosen by the Super Admin on the role screen.
 */
trait VisibleWithCollectionSummary
{
    public static function canView(): bool
    {
        return Toll::userCan(Permission::ViewCollectionSummary);
    }
}
