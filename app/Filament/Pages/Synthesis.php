<?php

namespace App\Filament\Pages;

use App\Enums\OpinionValue;
use App\Enums\Permission;
use App\Models\JobPost;
use App\Models\Sector;
use App\Support\RecruitmentMetrics;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * @property Form $form
 */
class Synthesis extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar-square';

    protected static ?string $navigationGroup = 'Recrutement';

    protected static ?string $title = 'Synthèse';

    protected static ?string $slug = 'synthese';

    protected static ?int $navigationSort = 30;

    protected static string $view = 'filament.pages.synthesis';

    /** @var array{job_post_id?: int|null, sector_id?: int|null, from?: string|null, until?: string|null} */
    public ?array $filters = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can(Permission::SynthesisView->value) ?? false;
    }

    public function getSubheading(): ?string
    {
        return 'Bilan du recrutement sur la période choisie';
    }

    public function mount(): void
    {
        $this->form->fill([
            'from' => now()->subMonths(3)->startOfMonth()->toDateString(),
            'until' => now()->toDateString(),
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('job_post_id')
                    ->label('Offre')
                    ->placeholder('Toutes les offres')
                    ->options(fn () => JobPost::withTrashed()->orderBy('title')->pluck('title', 'id'))
                    ->searchable()
                    ->live(),
                Forms\Components\Select::make('sector_id')
                    ->label('Secteur')
                    ->placeholder('Tous')
                    ->options(fn () => Sector::orderBy('name')->pluck('name', 'id'))
                    ->live(),
                Forms\Components\DatePicker::make('from')->label('Du')->native(false)->displayFormat('d/m/Y')->live(),
                Forms\Components\DatePicker::make('until')->label('Au')->native(false)->displayFormat('d/m/Y')->live()->afterOrEqual('from'),
            ])
            ->columns(['default' => 1, 'sm' => 2, 'xl' => 4])
            ->statePath('filters');
    }

    public function metrics(): RecruitmentMetrics
    {
        return RecruitmentMetrics::for(auth()->user(), $this->filters ?? []);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label('Exporter CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn () => $this->exportCsv()),
        ];
    }

    public function exportCsv(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);

        $metrics = $this->metrics();
        $filename = 'synthese-recrutement-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($metrics) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM : accents corrects dans Excel.
            $row = fn (array $cells) => fputcsv($out, $cells, ';', '"', '');

            $row(['Synthèse du recrutement', 'Du '.($this->filters['from'] ?? '—'), 'Au '.($this->filters['until'] ?? '—')]);
            $row([]);

            $row(['Entonnoir', 'Nombre', '%']);
            foreach ($metrics->funnel() as $step) {
                $row([$step['label'], $step['count'], $step['percent']]);
            }
            $row([]);

            $row(['Avis', ...array_map(fn (OpinionValue $v) => $v->getLabel(), OpinionValue::cases()), 'Total']);
            foreach ($metrics->opinionDistribution() as $type) {
                $row([$type['label'], ...array_column($type['values'], 'count'), $type['total']]);
            }
            $row([]);

            $labels = [
                'application_to_first_opinion' => 'Candidature → premier avis (j)',
                'application_to_decision' => 'Candidature → décision (j)',
                'proposal_to_confirmation' => 'Proposition → RDV confirmé (j)',
                'interview_to_validation' => 'Entretien → validation DRH (j)',
                'negotiation_round_trips' => 'Allers-retours moyens de créneau',
            ];
            $row(['Délais', 'Moyenne']);
            foreach ($metrics->delays() as $key => $value) {
                $row([$labels[$key], $value === null ? '' : str_replace('.', ',', (string) $value)]);
            }
            $row([]);

            $row(['Offre', 'Secteur', 'Statut', 'Places', 'Candidatures', 'Entretiens', 'Recrutés', 'Places restantes']);
            foreach ($metrics->perJobPost() as $job) {
                $row([$job['title'], $job['sector'], $job['status'], $job['positions'], $job['applications'], $job['interviews'], $job['hired'], $job['remaining']]);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
