<?php

namespace App\Notifications;

class InterviewProposed extends ApplicationNotification
{
    public function title(): string
    {
        return 'Entretien proposé';
    }

    public function color(): int
    {
        return 0xD97706;
    }

    public function audiences(): array
    {
        return [];
    }

    public function candidateMessage(): ?string
    {
        return 'Un entretien vous est proposé le '.$this->slot->longLabel().'. Acceptez-le ou proposez un autre horaire.';
    }
}
