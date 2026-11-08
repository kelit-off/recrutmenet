<?php

namespace App\Filament\Resources\JobPostResource\Pages;

use App\Filament\Resources\JobPostResource;
use App\Models\JobPost;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditJobPost extends EditRecord
{
    protected static string $resource = JobPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('view_public')
                ->label('Voir la page publique')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url(fn (JobPost $record) => route('jobs.show', $record), shouldOpenInNewTab: true),
            Actions\Action::make('duplicate')
                ->label('Dupliquer')
                ->icon('heroicon-o-document-duplicate')
                ->color('gray')
                ->visible(fn (JobPost $record) => auth()->user()->can('replicate', $record))
                ->requiresConfirmation()
                ->action(function (JobPost $record) {
                    abort_unless(auth()->user()->can('replicate', $record), 403);
                    $copy = $record->duplicate();
                    Notification::make()->success()->title('Offre dupliquée')->send();

                    return redirect(JobPostResource::getUrl('edit', ['record' => $copy]));
                }),
            Actions\DeleteAction::make(),
            Actions\RestoreAction::make(),
            Actions\ForceDeleteAction::make(),
        ];
    }
}
