<?php

namespace App\Filament\Resources;

use App\Enums\ApplicationStatus;
use App\Enums\OpinionType;
use App\Enums\OpinionValue;
use App\Enums\Permission;
use App\Filament\Resources\ApplicationResource\Pages;
use App\Models\Application;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ApplicationResource extends Resource
{
    protected static ?string $model = Application::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-stack';

    protected static ?string $navigationGroup = 'Recrutement';

    protected static ?string $modelLabel = 'candidature';

    protected static ?string $pluralModelLabel = 'candidatures';

    protected static ?int $navigationSort = 10;

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Application::class) ?? false;
    }

    /** Le responsable de secteur ne voit que les candidatures de ses secteurs. */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->visibleTo(auth()->user())
            ->with(['user', 'jobPost.sector', 'opinions']);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()
            ->whereIn('status', [ApplicationStatus::Pending, ApplicationStatus::FirstOpinionGiven, ApplicationStatus::CounterProposed, ApplicationStatus::InterviewDone])
            ->count();

        return $count ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Candidatures en attente d\'une action';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('user.name')
                    ->label('Candidat')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold')
                    ->description(fn (Application $record) => $record->user->discord_username ? '@'.$record->user->discord_username : null),
                Tables\Columns\TextColumn::make('jobPost.title')->label('Offre')->searchable()->sortable()->wrap(),
                Tables\Columns\TextColumn::make('jobPost.sector.name')->label('Secteur')->badge()->color('gray'),
                Tables\Columns\TextColumn::make('first_opinion')
                    ->label('1er avis')
                    ->badge()
                    ->getStateUsing(fn (Application $record): ?OpinionValue => $record->opinions->firstWhere('type', OpinionType::First)?->value)
                    ->placeholder('—'),
                Tables\Columns\TextColumn::make('status')->label('Statut')->badge()->sortable(),
                Tables\Columns\TextColumn::make('created_at')->label('Reçue le')->date('d/m/Y')->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('Statut')->options(ApplicationStatus::class)->multiple(),
                Tables\Filters\SelectFilter::make('sector')
                    ->label('Secteur')
                    ->relationship('jobPost.sector', 'name')
                    ->preload(),
                Tables\Filters\SelectFilter::make('job_post_id')
                    ->label('Offre')
                    ->relationship('jobPost', 'title', fn (Builder $query) => $query->withTrashed())
                    ->searchable()
                    ->preload(),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
            ])
            ->recordUrl(fn (Application $record) => static::getUrl('view', ['record' => $record]));
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()
                ->schema([
                    Infolists\Components\ViewEntry::make('header')
                        ->hiddenLabel()
                        ->view('filament.applications.header'),
                ]),
            Infolists\Components\Grid::make(['default' => 1, 'lg' => 3])->schema([
                Infolists\Components\Group::make()->columnSpan(['lg' => 2])->schema([
                    Infolists\Components\Section::make('Dossier de candidature')
                        ->columns(['default' => 1, 'md' => 3])
                        ->schema([
                            Infolists\Components\TextEntry::make('motivation')->label('Motivation')->prose(),
                            Infolists\Components\TextEntry::make('experience')->label('Expérience')->prose(),
                            Infolists\Components\TextEntry::make('availability')->label('Disponibilités')->prose(),
                        ]),
                    Infolists\Components\Section::make('Décision de la direction')
                        ->visible(fn (Application $record) => $record->decided_at !== null)
                        ->columns(3)
                        ->schema([
                            Infolists\Components\TextEntry::make('decider.name')->label('Par'),
                            Infolists\Components\TextEntry::make('decided_at')->label('Le')->dateTime('d/m/Y à H:i'),
                            Infolists\Components\TextEntry::make('rejection_reason')->label('Motif du refus')->placeholder('—'),
                        ]),
                    Infolists\Components\Section::make('Avis')
                        ->description('Pas de note : Positif / Sous réserve / Négatif + commentaire')
                        ->schema([
                            Infolists\Components\ViewEntry::make('opinions')
                                ->hiddenLabel()
                                ->view('filament.applications.opinions'),
                        ]),
                    Infolists\Components\Section::make('Entretien — négociation du créneau')
                        ->visible(fn (Application $record) => $record->interview !== null)
                        ->schema([
                            Infolists\Components\ViewEntry::make('interview')
                                ->hiddenLabel()
                                ->view('filament.applications.interview'),
                        ]),
                    Infolists\Components\Section::make("Compte-rendu de l'entretien")
                        ->visible(fn (Application $record) => filled($record->interview?->report))
                        ->description(fn (Application $record) => $record->interview->isReportFinalized()
                            ? 'Finalisé le '.$record->interview->report_finalized_at->format('d/m/Y à H:i')
                            : 'Brouillon en cours de rédaction')
                        ->schema([
                            Infolists\Components\TextEntry::make('interview.report')
                                ->hiddenLabel()
                                ->html()
                                ->prose(),
                        ]),
                ]),
                Infolists\Components\Group::make()->schema([
                    Infolists\Components\Section::make('Validation finale')
                        ->description('Réservée au DRH, après lecture du compte-rendu et des avis.')
                        ->visible(fn (Application $record) => in_array($record->status, [ApplicationStatus::InterviewDone, ApplicationStatus::Hired, ApplicationStatus::NotRetained], true))
                        ->schema([
                            Infolists\Components\TextEntry::make('status')
                                ->label('Décision')
                                ->badge()
                                ->formatStateUsing(fn (ApplicationStatus $state) => $state === ApplicationStatus::InterviewDone ? 'En attente du DRH' : $state->getLabel()),
                            Infolists\Components\TextEntry::make('validator.name')
                                ->label('Validée par')
                                ->visible(fn (Application $record) => $record->validated_at !== null)
                                ->suffix(fn (Application $record) => ' · '.$record->validated_at?->format('d/m/Y H:i')),
                        ]),
                    Infolists\Components\Section::make('Historique')
                        ->visible(fn () => auth()->user()->can(Permission::HistoryView->value))
                        ->schema([
                            Infolists\Components\ViewEntry::make('history')
                                ->hiddenLabel()
                                ->view('filament.applications.timeline'),
                        ]),
                ]),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApplications::route('/'),
            'view' => Pages\ViewApplication::route('/{record}'),
            'interview' => Pages\ManageInterview::route('/{record}/entretien'),
        ];
    }
}
