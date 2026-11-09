<?php

namespace App\Filament\Widgets;

use App\Enums\ApplicationStatus;
use App\Filament\Widgets\Concerns\UsesRecruitmentMetrics;
use Filament\Widgets\ChartWidget;

class StatusDistributionChart extends ChartWidget
{
    use UsesRecruitmentMetrics;

    protected static ?string $heading = 'Répartition par statut';

    protected static ?int $sort = 3;

    protected static ?string $maxHeight = '260px';

    /** Couleurs des maquettes, alignées sur les badges de statut. */
    private const COLORS = [
        'gray' => '#98A2B3',
        'info' => '#3B82F6',
        'primary' => '#4338CA',
        'warning' => '#D97706',
        'success' => '#16A34A',
        'danger' => '#DC2626',
    ];

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $counts = $this->metrics()->statusCounts();
        $statuses = array_values(array_filter(ApplicationStatus::cases(), fn (ApplicationStatus $s) => ($counts[$s->value] ?? 0) > 0));

        return [
            'datasets' => [[
                'label' => 'Candidatures',
                'data' => array_map(fn (ApplicationStatus $s) => $counts[$s->value], $statuses),
                'backgroundColor' => array_map(fn (ApplicationStatus $s) => self::COLORS[$s->getColor()], $statuses),
                'borderRadius' => 4,
            ]],
            'labels' => array_map(fn (ApplicationStatus $s) => $s->getLabel(), $statuses),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'indexAxis' => 'y',
            'plugins' => ['legend' => ['display' => false]],
            'scales' => ['x' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        ];
    }
}
