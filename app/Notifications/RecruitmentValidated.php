<?php

namespace App\Notifications;

use App\Enums\ApplicationStatus;

class RecruitmentValidated extends ApplicationNotification
{
    public function title(): string
    {
        return $this->application->status === ApplicationStatus::Hired ? 'Recrutement validé' : 'Candidat non retenu';
    }

    public function color(): int
    {
        return $this->application->status === ApplicationStatus::Hired ? 0x16A34A : 0x667085;
    }

    public function audiences(): array
    {
        return [];
    }

    public function candidateMessage(): ?string
    {
        return $this->application->status === ApplicationStatus::Hired ? 'Félicitations, votre recrutement est validé ! L\'équipe vous contactera pour la suite.' : 'Merci pour votre temps : votre candidature n\'a pas été retenue à l\'issue de l\'entretien.';
    }
}
