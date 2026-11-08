<?php

namespace App\Notifications;

class ApplicationRejected extends ApplicationNotification
{
    public function title(): string
    {
        return 'Candidature refusée';
    }

    public function color(): int
    {
        return 0xDC2626;
    }

    public function audiences(): array
    {
        return [];
    }

    public function candidateMessage(): ?string
    {
        return 'Votre candidature n\'a pas été retenue. Motif : '.$this->reason;
    }
}
