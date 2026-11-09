<?php

namespace App\Filament\Widgets\Concerns;

use App\Enums\Permission;
use App\Support\RecruitmentMetrics;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/**
 * Widgets du dashboard : indicateurs restreints au périmètre de l'utilisateur et au filtre secteur de la page.
 */
trait UsesRecruitmentMetrics
{
    use InteractsWithPageFilters;

    public static function canView(): bool
    {
        return auth()->user()?->can(Permission::DashboardView->value) ?? false;
    }

    protected function metrics(): RecruitmentMetrics
    {
        return RecruitmentMetrics::for(auth()->user(), ['sector_id' => $this->filters['sector_id'] ?? null]);
    }
}
