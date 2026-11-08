<?php

namespace App\Notifications;

class CounterProposed extends ApplicationNotification
{
    public function title(): string
    {
        return 'Contre-proposition du candidat';
    }

    public function color(): int
    {
        return 0xEA580C;
    }

    public function audiences(): array
    {
        return [Audience::Direction];
    }
}
