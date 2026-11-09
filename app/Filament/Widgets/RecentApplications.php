<?php

namespace App\Filament\Widgets;

use App\Enums\OpinionType;
use App\Enums\OpinionValue;
use App\Filament\Resources\ApplicationResource;
use App\Filament\Widgets\Concerns\UsesRecruitmentMetrics;
use App\Models\Application;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class RecentApplications extends TableWidget
{
    use UsesRecruitmentMetrics;

    protected static ?string $heading = 'Candidatures récentes';

    protected static ?int $sort = 5;

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => $this->metrics()->applications()->with(['user', 'jobPost', 'opinions'])->latest()->limit(8))
            ->columns([
                Tables\Columns\TextColumn::make('user.name')->label('Candidat')->weight('semibold'),
                Tables\Columns\TextColumn::make('jobPost.title')->label('Offre')->wrap(),
                Tables\Columns\TextColumn::make('first_opinion')
                    ->label('1er avis')
                    ->badge()
                    ->getStateUsing(fn (Application $record): ?OpinionValue => $record->opinions->firstWhere('type', OpinionType::First)?->value)
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('status')->label('Statut')->badge(),
            ])
            ->recordUrl(fn (Application $record) => ApplicationResource::getUrl('view', ['record' => $record]))
            ->headerActions([
                Tables\Actions\Action::make('all')->label('Tout voir')->link()->url(ApplicationResource::getUrl()),
            ])
            ->paginated(false);
    }
}
