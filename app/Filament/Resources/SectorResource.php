<?php

namespace App\Filament\Resources;

use App\Enums\Permission;
use App\Filament\Resources\SectorResource\Pages;
use App\Models\Sector;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SectorResource extends Resource
{
    protected static ?string $model = Sector::class;

    protected static ?string $navigationIcon = 'heroicon-o-squares-2x2';

    protected static ?string $navigationGroup = 'Paramétrage';

    protected static ?string $modelLabel = 'secteur';

    protected static ?string $pluralModelLabel = 'secteurs';

    protected static ?int $navigationSort = 20;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::SectorsManage->value) ?? false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\TextInput::make('name')
                    ->label('Nom')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                Forms\Components\Select::make('manager_id')
                    ->label('Responsable de secteur')
                    ->relationship(
                        'manager',
                        'name',
                        fn (Builder $query) => $query->permission(Permission::OpinionsFirst->value),
                    )
                    ->searchable()
                    ->preload()
                    ->helperText('Utilisateurs ayant le droit de donner un premier avis.'),
                Forms\Components\Textarea::make('description')
                    ->label('Description')
                    ->rows(3)
                    ->columnSpanFull(),
                Forms\Components\TextInput::make('discord_webhook_url')
                    ->label('Webhook Discord du secteur')
                    ->url()
                    ->prefixIcon('heroicon-o-link')
                    ->placeholder('https://discord.com/api/webhooks/…')
                    ->helperText('Facultatif : prioritaire sur DISCORD_WEBHOOK_SECTORS.')
                    ->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Nom')->searchable()->sortable()->weight('semibold'),
                Tables\Columns\TextColumn::make('manager.name')->label('Responsable')->placeholder('—'),
                Tables\Columns\TextColumn::make('job_posts_count')->counts('jobPosts')->label('Offres')->sortable(),
                Tables\Columns\TextColumn::make('applications_count')->counts('applications')->label('Candidatures')->sortable(),
                Tables\Columns\IconColumn::make('discord_webhook_url')
                    ->label('Webhook dédié')
                    ->boolean()
                    ->getStateUsing(fn (Sector $record) => filled($record->discord_webhook_url)),
            ])
            ->defaultSort('name')
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSectors::route('/'),
            'create' => Pages\CreateSector::route('/create'),
            'edit' => Pages\EditSector::route('/{record}/edit'),
        ];
    }
}
