<?php

namespace App\Notifications;

/** Destinataires « salon » d'une notification. Le DRH est ajouté d'office par DiscordNotifier. */
enum Audience: string
{
    case Sector = 'sector';
    case Direction = 'direction';
    case Hr = 'hr';
}
