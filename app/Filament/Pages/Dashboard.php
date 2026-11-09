<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Models\Sector;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;

class Dashboard extends BaseDashboard
{
    use HasFiltersForm;

    protected static ?string $title = 'Dashboard de suivi';

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::DashboardView->value) ?? false;
    }

    public function getSubheading(): ?string
    {
        return "Vue d'ensemble des candidatures, entretiens et décisions";
    }

    public function filtersForm(Form $form): Form
    {
        $user = auth()->user();

        return $form->schema([
            Select::make('sector_id')
                ->label('Secteur')
                ->placeholder('Tous les secteurs')
                ->options(fn () => Sector::query()
                    ->unless($user->canSeeAllApplications(), fn ($q) => $q->whereKey($user->supervisedSectorIds()))
                    ->orderBy('name')
                    ->pluck('name', 'id'))
                ->native(false),
        ])->columns(['default' => 1, 'md' => 3]);
    }

    public function getColumns(): int|string|array
    {
        return 2;
    }
}
