<?php

namespace App\Notifications;

class InterviewConfirmed extends ApplicationNotification
{
    public function title(): string
    {
        return 'Entretien confirmé';
    }

    public function color(): int
    {
        return 0x4338CA;
    }

    public function audiences(): array
    {
        return [Audience::Direction];
    }

    public function candidateMessage(): ?string
    {
        return 'Votre entretien est confirmé le '.$this->slot->longLabel().'.';
    }

    /** Les participants sont mentionnés dans le salon direction. */
    public function staffMentions(): array
    {
        return $this->slot->interview->participants()
            ->whereNotNull('discord_id')
            ->pluck('discord_id')
            ->all();
    }
}
