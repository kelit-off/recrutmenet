<?php

namespace App\Filament\Resources;

use App\Enums\Permission;
use App\Enums\Role;
use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'Administration';

    protected static ?string $modelLabel = 'utilisateur';

    protected static ?string $pluralModelLabel = 'utilisateurs';

    protected static ?int $navigationSort = 10;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::UsersManage->value) ?? false;
    }

    /**
     * Le rôle Admin (gestion des droits) ne peut être attribué que par un administrateur.
     *
     * @return array<string, string>
     */
    public static function assignableRoles(): array
    {
        return collect(Role::cases())
            ->reject(fn (Role $role) => $role === Role::Admin && ! auth()->user()->can(Permission::RolesManage->value))
            ->mapWithKeys(fn (Role $role) => [$role->value => $role->getLabel()])
            ->all();
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Compte Discord')
                ->description('Synchronisé à chaque connexion.')
                ->columns(3)
                ->schema([
                    Forms\Components\TextInput::make('name')->label('Nom')->disabled(),
                    Forms\Components\TextInput::make('discord_username')->label('Pseudo Discord')->prefix('@')->disabled(),
                    Forms\Components\TextInput::make('email')->label('E-mail')->disabled(),
                ]),
            Forms\Components\Section::make('Droits')
                ->columns(2)
                ->schema([
                    Forms\Components\CheckboxList::make('role_names')
                        ->label('Rôles')
                        ->options(fn () => static::assignableRoles())
                        ->descriptions([
                            Role::Member->value => 'Postuler et suivre ses candidatures',
                            Role::SectorManager->value => 'Premier avis sur les candidatures de son secteur',
                            Role::Direction->value => 'Tri, entretiens, offres et secteurs',
                            Role::Hr->value => 'Validation finale, utilisateurs, copie des notifications',
                            Role::Admin->value => 'Rôles et droits (Shield)',
                        ])
                        ->required(),
                    Forms\Components\Select::make('sector_id')
                        ->label('Secteur de rattachement')
                        ->relationship('sector', 'name')
                        ->preload()
                        ->helperText('Un responsable de secteur voit les candidatures de ce secteur.'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\ImageColumn::make('avatar')->label('')->circular()->size(32),
                Tables\Columns\TextColumn::make('name')
                    ->label('Nom')
                    ->searchable()
                    ->sortable()
                    ->weight('semibold')
                    ->description(fn (User $record) => $record->discord_username ? '@'.$record->discord_username : null),
                Tables\Columns\TextColumn::make('roles.name')->label('Rôles')->badge()->color(fn (string $state) => match ($state) {
                    Role::Hr->value, Role::Admin->value => 'danger',
                    Role::Direction->value => 'primary',
                    Role::SectorManager->value => 'warning',
                    default => 'gray',
                }),
                Tables\Columns\TextColumn::make('sector.name')->label('Secteur')->placeholder('—'),
                Tables\Columns\TextColumn::make('created_at')->label('Inscrit le')->date('d/m/Y')->sortable(),
            ])
            ->defaultSort('name')
            ->filters([
                Tables\Filters\SelectFilter::make('role')
                    ->label('Rôle')
                    ->options(collect(Role::cases())->mapWithKeys(fn (Role $r) => [$r->value => $r->getLabel()]))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'], fn ($q, $role) => $q->role($role))),
                Tables\Filters\SelectFilter::make('sector_id')->label('Secteur')->relationship('sector', 'name'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
