<?php

namespace App\Filament\Resources;

use App\Enums\JobPostStatus;
use App\Enums\Permission;
use App\Filament\Resources\JobPostResource\Pages;
use App\Models\JobPost;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;

class JobPostResource extends Resource
{
    protected static ?string $model = JobPost::class;

    protected static ?string $navigationIcon = 'heroicon-o-briefcase';

    protected static ?string $navigationGroup = 'Paramétrage';

    protected static ?string $modelLabel = "offre d'emploi";

    protected static ?string $pluralModelLabel = "offres d'emploi";

    protected static ?string $recordTitleAttribute = 'title';

    protected static ?int $navigationSort = 10;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::JobsManage->value) ?? false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Group::make()->columnSpan(['lg' => 2])->schema([
                Forms\Components\Section::make('Offre')->columns(2)->schema([
                    Forms\Components\TextInput::make('title')
                        ->label('Intitulé du poste')
                        ->required()
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation) {
                            if ($operation === 'create' && blank($get('slug'))) {
                                $set('slug', Str::slug((string) $state));
                            }
                        })
                        ->columnSpanFull(),
                    Forms\Components\TextInput::make('slug')
                        ->label('Adresse (slug)')
                        ->required()
                        ->alphaDash()
                        ->maxLength(255)
                        ->unique(ignoreRecord: true)
                        ->prefix('/offres/'),
                    Forms\Components\Select::make('sector_id')
                        ->label('Secteur')
                        ->relationship('sector', 'name')
                        ->required()
                        ->searchable()
                        ->preload(),
                    Forms\Components\TextInput::make('location')
                        ->label('Lieu')
                        ->placeholder('Paris · hybride, full remote…')
                        ->maxLength(255),
                    Forms\Components\Select::make('contract_type')
                        ->label('Type de contrat')
                        ->options(array_combine($contracts = ['CDI', 'CDD', 'Alternance', 'Stage', 'Freelance'], $contracts))
                        ->native(false),
                    Forms\Components\MarkdownEditor::make('description')
                        ->label('Description')
                        ->required()
                        ->toolbarButtons(['bold', 'italic', 'link', 'heading', 'bulletList', 'orderedList', 'codeBlock', 'undo', 'redo'])
                        ->helperText('Missions, stack technique, profil recherché…')
                        ->columnSpanFull(),
                ]),
            ]),
            Forms\Components\Group::make()->schema([
                Forms\Components\Section::make('Publication')->schema([
                    Forms\Components\ToggleButtons::make('status')
                        ->label('Statut')
                        ->options(JobPostStatus::class)
                        ->default(JobPostStatus::Draft)
                        ->inline()
                        ->required(),
                    Forms\Components\TextInput::make('positions_count')
                        ->label('Places disponibles')
                        ->numeric()
                        ->integer()
                        ->minValue(0)
                        ->default(1)
                        ->required()
                        ->helperText('Décrémenté à chaque recrutement ; l\'offre se ferme à 0.'),
                    Forms\Components\DateTimePicker::make('opens_at')
                        ->label('Ouverture des candidatures')
                        ->seconds(false)
                        ->native(false),
                    Forms\Components\DateTimePicker::make('closes_at')
                        ->label('Clôture des candidatures')
                        ->seconds(false)
                        ->native(false)
                        ->after('opens_at'),
                ]),
            ]),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('Offre')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold')
                    ->description(fn (JobPost $record) => collect([$record->contract_type, $record->location])->filter()->join(' · ')),
                Tables\Columns\TextColumn::make('sector.name')->label('Secteur')->badge()->color('gray')->sortable(),
                Tables\Columns\TextColumn::make('status')->label('Statut')->badge()->sortable(),
                Tables\Columns\TextColumn::make('positions_count')->label('Places')->alignCenter()->sortable(),
                Tables\Columns\TextColumn::make('applications_count')->counts('applications')->label('Candidatures')->alignCenter()->sortable(),
                Tables\Columns\TextColumn::make('closes_at')->label('Clôture')->date('d/m/Y')->sortable()->placeholder('—'),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('Statut')->options(JobPostStatus::class),
                Tables\Filters\SelectFilter::make('sector_id')->label('Secteur')->relationship('sector', 'name')->preload(),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\ActionGroup::make([
                    static::duplicateAction(),
                    Tables\Actions\DeleteAction::make(),
                    Tables\Actions\RestoreAction::make(),
                    Tables\Actions\ForceDeleteAction::make(),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\RestoreBulkAction::make(),
                ]),
            ]);
    }

    public static function duplicateAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('duplicate')
            ->label('Dupliquer')
            ->icon('heroicon-o-document-duplicate')
            ->visible(fn (JobPost $record) => auth()->user()->can('replicate', $record))
            ->requiresConfirmation()
            ->modalDescription('Une copie en brouillon sera créée.')
            ->action(function (JobPost $record) {
                abort_unless(auth()->user()->can('replicate', $record), 403);
                $copy = $record->duplicate();

                Notification::make()->success()->title('Offre dupliquée')->send();

                return redirect(static::getUrl('edit', ['record' => $copy]));
            });
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListJobPosts::route('/'),
            'create' => Pages\CreateJobPost::route('/create'),
            'edit' => Pages\EditJobPost::route('/{record}/edit'),
        ];
    }
}
