<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use Filament\Pages\Dashboard as BaseDashboard;

class Dashboard extends BaseDashboard
{
    protected static ?string $title = 'Dashboard de suivi';

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::DashboardView->value) ?? false;
    }
}
