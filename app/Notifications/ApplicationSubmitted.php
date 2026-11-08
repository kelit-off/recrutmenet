<?php

namespace App\Notifications;

class ApplicationSubmitted extends ApplicationNotification
{
    public function title(): string
    {
        return 'Nouvelle candidature';
    }

    public function color(): int
    {
        return 0x5865F2;
    }

    public function audiences(): array
    {
        return [Audience::Sector, Audience::Direction];
    }
}
