<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\UsesRecruitmentMetrics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class RecruitmentStats extends StatsOverviewWidget
{
    use UsesRecruitmentMetrics;

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected function getColumns(): int
    {
        return 4;
    }

    protected function getStats(): array
    {
        $k = $this->metrics()->kpis();
        $days = fn (?float $value) => $value === null ? '—' : number_format($value, 1, ',', ' ').' j';

        return [
            Stat::make('Candidatures', $k['total'])
                ->description($k['awaiting_validation'].' à valider par le DRH')
                ->icon('heroicon-o-inbox-stack'),
            Stat::make('En attente de 1er avis', $k['awaiting_first_opinion'])
                ->description('Responsables de secteur')
                ->color($k['awaiting_first_opinion'] ? 'warning' : 'gray'),
            Stat::make('En attente de décision', $k['awaiting_decision'])
                ->description('Direction'),
            Stat::make('Entretiens à venir (7 j)', $k['upcoming_interviews'])
                ->description($k['negotiating'].' en négociation')
                ->descriptionColor('warning'),
            Stat::make('Recrutés ce mois', $k['hired_this_month'])
                ->description($k['remaining_positions'].' places restantes')
                ->descriptionColor('success'),
            Stat::make('Offres ouvertes', $k['open_jobs']),
            Stat::make("Taux d'acceptation", $k['acceptance_rate'] === null ? '—' : $k['acceptance_rate'].' %')
                ->description('Acceptées / décidées'),
            Stat::make('Délai moyen de décision', $days($k['avg_decision_days']))
                ->description('Candidature → décision'),
        ];
    }
}
