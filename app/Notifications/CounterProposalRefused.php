<?php

namespace App\Notifications;

class CounterProposalRefused extends ApplicationNotification
{
    public function title(): string
    {
        return 'Contre-proposition refusée — nouveau créneau';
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
        return 'Votre proposition d\'horaire n\'a pas pu être retenue (motif : '.$this->reason.'). Un nouveau créneau vous est proposé le '.$this->slot->longLabel().'.';
    }
}
