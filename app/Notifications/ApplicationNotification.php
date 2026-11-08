<?php

namespace App\Notifications;

use App\Filament\Resources\ApplicationResource;
use App\Models\Application;
use App\Models\InterviewSlot;
use App\Models\User;
use App\Notifications\Channels\DiscordWebhookChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Événement de recrutement notifié sur Discord (salons) et, côté candidat, en base (cloche).
 * Toujours envoyé via App\Services\DiscordNotifier, qui ajoute la copie DRH.
 */
abstract class ApplicationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Application $application,
        public ?InterviewSlot $slot = null,
        public ?string $reason = null,
    ) {
        $this->afterCommit();
    }

    abstract public function title(): string;

    /** Couleur de l'embed (entier RGB). */
    abstract public function color(): int;

    /**
     * Salons notifiés en plus du DRH.
     *
     * @return list<Audience>
     */
    abstract public function audiences(): array;

    /** Message affiché au candidat ; null = le candidat n'est pas notifié. */
    public function candidateMessage(): ?string
    {
        return null;
    }

    /**
     * Identifiants Discord des membres de l'équipe à mentionner dans les salons internes.
     *
     * @return list<string>
     */
    public function staffMentions(): array
    {
        return [];
    }

    public function via(object $notifiable): array
    {
        return $notifiable instanceof User ? ['database'] : [DiscordWebhookChannel::class];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDiscord(?string $mention = null): array
    {
        $application = $this->application->loadMissing(['jobPost.sector', 'user']);
        $candidate = $application->user;

        $fields = [
            ['name' => 'Offre', 'value' => $application->jobPost->title, 'inline' => true],
            ['name' => 'Secteur', 'value' => $application->jobPost->sector->name, 'inline' => true],
            ['name' => 'Candidat', 'value' => $candidate->name.($candidate->discord_username ? ' (@'.$candidate->discord_username.')' : ''), 'inline' => true],
            ['name' => 'Statut', 'value' => $mention ? $application->status->candidateLabel() : $application->status->getLabel(), 'inline' => true],
        ];

        if ($this->slot) {
            $fields[] = ['name' => 'Créneau', 'value' => $this->slot->longLabel(), 'inline' => true];
            if ($location = $this->slot->interview->location_or_link) {
                $fields[] = ['name' => 'Lieu / lien', 'value' => $location, 'inline' => true];
            }
        }

        if (filled($this->reason)) {
            $fields[] = ['name' => 'Motif', 'value' => mb_strimwidth($this->reason, 0, 1000, '…'), 'inline' => false];
        }

        $payload = [
            'username' => config('app.name'),
            'embeds' => [[
                'title' => $this->title(),
                'color' => $this->color(),
                'fields' => $fields,
                'url' => $mention ? route('applications.show', $application) : ApplicationResource::getUrl('view', ['record' => $application], panel: 'admin'),
                'timestamp' => now()->toIso8601String(),
            ]],
            'allowed_mentions' => ['parse' => []],
        ];

        if (! $mention && ($staff = $this->staffMentions()) !== []) {
            $payload['content'] = collect($staff)->map(fn (string $id) => '<@'.$id.'>')->join(' ');
            $payload['allowed_mentions'] = ['users' => $staff];
        }

        // Salon candidat : on mentionne la personne (le ping ne fonctionne que dans `content`).
        if ($mention) {
            $payload['content'] = '<@'.$mention.'> '.$this->candidateMessage();
            $payload['allowed_mentions'] = ['users' => [$mention]];
            $payload['embeds'][0]['description'] = $this->candidateMessage();
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(User $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => $this->candidateMessage(),
            'application_id' => $this->application->id,
            'url' => route('applications.show', $this->application),
        ];
    }
}
