<?php

namespace App\Notifications;

class FirstOpinionGiven extends ApplicationNotification
{
    public function title(): string
    {
        return 'Premier avis donné';
    }

    public function color(): int
    {
        return 0x4338CA;
    }

    public function audiences(): array
    {
        return [Audience::Direction];
    }
}
