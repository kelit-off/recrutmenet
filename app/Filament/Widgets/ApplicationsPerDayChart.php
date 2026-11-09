<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\UsesRecruitmentMetrics;
use Carbon\CarbonImmutable;
use Filament\Widgets\ChartWidget;

class ApplicationsPerDayChart extends ChartWidget
{
    use UsesRecruitmentMetrics;

    protected static ?string $heading = 'Candidatures reçues — 30 derniers jours';

    protected static ?int $sort = 2;

    protected static ?string $maxHeight = '260px';

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $series = $this->metrics()->applicationsPerDay(30);

        return [
            'datasets' => [[
                'label' => 'Candidatures',
                'data' => array_values($series),
                'backgroundColor' => '#4338CA',
                'borderRadius' => 4,
            ]],
            'labels' => array_map(fn (string $day) => CarbonImmutable::parse($day)->format('d/m'), array_keys($series)),
        ];
    }

    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['display' => false]],
            'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        ];
    }
}
