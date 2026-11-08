<?php

namespace App\Services;

use App\Notifications\ApplicationNotification;
use App\Notifications\Audience;
use Illuminate\Support\Facades\Notification;

/**
 * Point d'envoi unique des notifications de recrutement.
 *
 * Règle centrale : chaque notification part aussi vers le webhook DRH, quelle que soit sa liste de salons.
 * Le candidat concerné reçoit la notification en base (cloche) et, si un salon candidat est configuré,
 * une mention Discord.
 */
class DiscordNotifier
{
    public function send(ApplicationNotification $notification): void
    {
        $application = $notification->application->loadMissing(['jobPost.sector', 'user']);

        $routes = collect($notification->audiences())
            ->push(Audience::Hr)
            ->unique()
            ->map(fn (Audience $audience) => ['audience' => $audience->value, 'url' => $this->webhookFor($audience, $notification)])
            // Deux salons qui partagent le même webhook ne reçoivent qu'un message ; les URL vides restent (warning dans le canal).
            ->unique(fn (array $route) => $route['url'] ?: 'empty:'.$route['audience']);

        foreach ($routes as $route) {
            Notification::route('discord', $route)->notify($notification);
        }

        if ($notification->candidateMessage() === null) {
            return;
        }

        $candidate = $application->user;
        $candidate->notify($notification);

        $candidateWebhook = config('services.discord.webhooks.candidates');
        if (filled($candidateWebhook) && filled($candidate->discord_id)) {
            Notification::route('discord', [
                'audience' => 'candidate',
                'url' => $candidateWebhook,
                'mention' => $candidate->discord_id,
            ])->notify($notification);
        }
    }

    public function webhookFor(Audience $audience, ApplicationNotification $notification): ?string
    {
        return match ($audience) {
            Audience::Hr => config('services.discord.webhooks.hr'),
            Audience::Direction => config('services.discord.webhooks.direction'),
            Audience::Sector => $notification->application->jobPost->sector->discord_webhook_url
                ?: config('services.discord.webhooks.sectors'),
        };
    }
}
