<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Filament\Resources\ApplicationResource;
use App\Models\Application;
use App\Models\User;
use App\Support\ActivityPresenter;
use Filament\Forms;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;

/**
 * Journal global de toutes les actions (DRH / Admin).
 */
class Journal extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-clock';

    protected static ?string $navigationGroup = 'Administration';

    protected static ?string $title = 'Journal global';

    protected static ?string $slug = 'journal';

    protected static ?int $navigationSort = 30;

    protected static string $view = 'filament.pages.journal';

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::HistoryViewGlobal->value) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Activity::query()->with(['causer', 'subject']))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('Date')->dateTime('d/m/Y H:i')->sortable(),
                Tables\Columns\TextColumn::make('causer.name')->label('Utilisateur')->placeholder('Système')->searchable(),
                Tables\Columns\TextColumn::make('log_name')
                    ->label('Type')
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (?string $state) => ActivityPresenter::logLabel($state)),
                Tables\Columns\TextColumn::make('event')
                    ->label('Action')
                    ->formatStateUsing(fn (?string $state) => ActivityPresenter::eventLabel($state)),
                Tables\Columns\TextColumn::make('description')->label('Description')->wrap()->searchable(),
                Tables\Columns\ViewColumn::make('changes')->label('Ancien → nouveau')->view('filament.tables.activity-changes'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('causer_id')
                    ->label('Utilisateur')
                    ->options(fn () => User::query()
                        ->whereIn('id', Activity::query()->where('causer_type', (new User)->getMorphClass())->select('causer_id'))
                        ->orderBy('name')
                        ->pluck('name', 'id'))
                    ->searchable(),
                Tables\Filters\SelectFilter::make('log_name')->label('Type')->options(ActivityPresenter::LOGS),
                Tables\Filters\SelectFilter::make('event')->label('Action')->options(ActivityPresenter::EVENTS)->multiple(),
                Tables\Filters\Filter::make('period')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('Du')->native(false),
                        Forms\Components\DatePicker::make('until')->label('Au')->native(false),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('created_at', '<=', $date)))
                    ->indicateUsing(fn (array $data) => array_filter([
                        ($data['from'] ?? null) ? 'Du '.Carbon::parse($data['from'])->format('d/m/Y') : null,
                        ($data['until'] ?? null) ? 'Au '.Carbon::parse($data['until'])->format('d/m/Y') : null,
                    ])),
            ])
            ->filtersFormColumns(2)
            ->recordUrl(fn (Activity $record) => $record->subject instanceof Application
                ? ApplicationResource::getUrl('view', ['record' => $record->subject])
                : null)
            ->paginated([25, 50, 100]);
    }
}
