<?php

namespace App\Notifications\Channels;

use App\Notifications\ApplicationNotification;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Envoie un message (embeds) à un webhook Discord.
 * Route attendue : ['url' => ?string, 'audience' => string, 'mention' => ?string].
 */
class DiscordWebhookChannel
{
    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notification instanceof ApplicationNotification) {
            return;
        }

        $route = (array) $notifiable->routeNotificationFor('discord', $notification);
        $url = $route['url'] ?? null;

        if (blank($url)) {
            Log::warning('Webhook Discord non configuré : notification ignorée.', [
                'audience' => $route['audience'] ?? 'inconnue',
                'notification' => $notification::class,
                'application_id' => $notification->application->id,
            ]);

            return;
        }

        Http::timeout(5)
            ->retry(3, 1000)
            ->asJson()
            ->post($url, $notification->toDiscord($route['mention'] ?? null));
    }
}
