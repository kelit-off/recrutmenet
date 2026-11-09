<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ApplicationResource;
use App\Filament\Widgets\Concerns\UsesRecruitmentMetrics;
use App\Models\InterviewSlot;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class UpcomingInterviews extends TableWidget
{
    use UsesRecruitmentMetrics;

    protected static ?string $heading = 'Prochains entretiens';

    protected static ?int $sort = 4;

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => $this->metrics()->upcomingInterviewSlots(7)
                ->with(['interview.application.user', 'interview.application.jobPost', 'interview.participants'])
                ->orderBy('starts_at'))
            ->columns([
                Tables\Columns\TextColumn::make('starts_at')
                    ->label('Date')
                    ->formatStateUsing(fn (InterviewSlot $record) => $record->starts_at->translatedFormat('D d/m').' · '.$record->starts_at->format('H:i').' – '.$record->starts_at->addMinutes($record->duration_minutes)->format('H:i'))
                    ->weight('semibold'),
                Tables\Columns\TextColumn::make('interview.application.user.name')->label('Candidat'),
                Tables\Columns\TextColumn::make('interview.application.jobPost.title')->label('Offre')->wrap(),
                Tables\Columns\TextColumn::make('participants')
                    ->label('Participants')
                    ->getStateUsing(fn (InterviewSlot $record) => $record->interview->participants->pluck('name')->join(', '))
                    ->wrap(),
            ])
            ->recordUrl(fn (InterviewSlot $record) => ApplicationResource::getUrl('view', ['record' => $record->interview->application_id]))
            ->emptyStateHeading('Aucun entretien dans les 7 prochains jours')
            ->paginated(false);
    }
}
