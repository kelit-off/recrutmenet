<?php

namespace App\Notifications;

class ApplicationAccepted extends ApplicationNotification
{
    public function title(): string
    {
        return 'Candidature acceptée';
    }

    public function color(): int
    {
        return 0x16A34A;
    }

    public function audiences(): array
    {
        return [];
    }

    public function candidateMessage(): ?string
    {
        return 'Bonne nouvelle : votre candidature est retenue pour un entretien. Un créneau vous sera proposé prochainement.';
    }
}
