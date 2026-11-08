<?php

namespace App\Notifications;

class ReportFinalized extends ApplicationNotification
{
    public function title(): string
    {
        return 'Compte-rendu finalisé — validation DRH attendue';
    }

    public function color(): int
    {
        return 0x7C3AED;
    }

    public function audiences(): array
    {
        return [Audience::Direction];
    }
}
