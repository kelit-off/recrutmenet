<?php

namespace App\Support;

use App\Enums\ApplicationStatus;
use App\Enums\JobPostStatus;
use App\Enums\OpinionType;
use App\Enums\OpinionValue;
use App\Enums\SlotStatus;
use App\Models\Application;
use App\Models\InterviewSlot;
use App\Models\JobPost;
use App\Models\Opinion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Indicateurs du dashboard et de la synthèse.
 * Toujours restreints au périmètre de l'utilisateur (un responsable de secteur ne voit que ses secteurs),
 * puis aux filtres facultatifs offre / secteur / période (date de candidature).
 */
class RecruitmentMetrics
{
    public function __construct(
        private readonly User $user,
        private readonly ?int $sectorId = null,
        private readonly ?int $jobPostId = null,
        private readonly ?CarbonInterface $from = null,
        private readonly ?CarbonInterface $until = null,
    ) {}

    /** @param array{sector_id?: int|string|null, job_post_id?: int|string|null, from?: string|null, until?: string|null} $filters */
    public static function for(User $user, array $filters = []): self
    {
        return new self(
            $user,
            filled($filters['sector_id'] ?? null) ? (int) $filters['sector_id'] : null,
            filled($filters['job_post_id'] ?? null) ? (int) $filters['job_post_id'] : null,
            filled($filters['from'] ?? null) ? CarbonImmutable::parse($filters['from'])->startOfDay() : null,
            filled($filters['until'] ?? null) ? CarbonImmutable::parse($filters['until'])->endOfDay() : null,
        );
    }

    public function applications(): Builder
    {
        return Application::query()
            ->visibleTo($this->user)
            ->when($this->sectorId, fn (Builder $q) => $q->whereHas('jobPost', fn (Builder $j) => $j->withTrashed()->where('sector_id', $this->sectorId)))
            ->when($this->jobPostId, fn (Builder $q) => $q->where('job_post_id', $this->jobPostId))
            ->when($this->from, fn (Builder $q) => $q->where('created_at', '>=', $this->from))
            ->when($this->until, fn (Builder $q) => $q->where('created_at', '<=', $this->until));
    }

    public function jobPosts(): Builder
    {
        return JobPost::query()
            ->unless($this->user->canSeeAllApplications(), fn (Builder $q) => $q->whereIn('sector_id', $this->user->supervisedSectorIds()))
            ->when($this->sectorId, fn (Builder $q) => $q->where('sector_id', $this->sectorId))
            ->when($this->jobPostId, fn (Builder $q) => $q->whereKey($this->jobPostId));
    }

    /** Créneaux confirmés à venir, pour le dashboard. */
    public function upcomingInterviewSlots(int $days = 7): Builder
    {
        return InterviewSlot::query()
            ->where('status', SlotStatus::Accepted)
            ->whereBetween('starts_at', [now(), now()->addDays($days)])
            ->whereHas('interview', fn (Builder $q) => $q->whereColumn('interviews.confirmed_slot_id', 'interview_slots.id')
                ->whereHas('application', fn (Builder $a) => $a
                    ->whereIn('id', $this->applications()->select('id'))
                    ->where('status', ApplicationStatus::InterviewConfirmed)));
    }

    /**
     * @return array<string, int|float|null>
     */
    public function kpis(): array
    {
        $statusCounts = $this->statusCounts();
        $count = fn (ApplicationStatus ...$statuses) => array_sum(array_map(fn ($s) => $statusCounts[$s->value] ?? 0, $statuses));

        $decided = $this->applications()->whereNotNull('decided_at')->get(['status', 'created_at', 'decided_at']);
        $accepted = $decided->reject(fn (Application $a) => $a->status === ApplicationStatus::Rejected)->count();

        return [
            'total' => array_sum($statusCounts),
            'awaiting_first_opinion' => $count(ApplicationStatus::Pending),
            'awaiting_decision' => $count(ApplicationStatus::Pending, ApplicationStatus::FirstOpinionGiven),
            'negotiating' => $count(ApplicationStatus::InterviewProposed, ApplicationStatus::CounterProposed),
            'awaiting_validation' => $count(ApplicationStatus::InterviewDone),
            'upcoming_interviews' => $this->upcomingInterviewSlots()->count(),
            'hired_this_month' => $this->applications()
                ->where('status', ApplicationStatus::Hired)
                ->whereBetween('validated_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count(),
            'open_jobs' => (clone $this->jobPosts())->open()->count(),
            'remaining_positions' => (int) (clone $this->jobPosts())->open()->sum('positions_count'),
            'acceptance_rate' => $decided->isEmpty() ? null : round($accepted / $decided->count() * 100),
            'avg_decision_days' => $this->averageDays($decided, 'created_at', 'decided_at'),
        ];
    }

    /** @return array<string, int> statut => nombre */
    public function statusCounts(): array
    {
        return $this->applications()
            ->toBase()
            ->selectRaw('status, count(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /** @return array<string, int> date Y-m-d => nombre, sur les N derniers jours */
    public function applicationsPerDay(int $days = 30): array
    {
        $start = now()->subDays($days - 1)->startOfDay();
        $dates = $this->applications()->where('created_at', '>=', $start)->pluck('created_at');

        $series = [];
        for ($day = CarbonImmutable::parse($start); $day->lte(now()); $day = $day->addDay()) {
            $series[$day->format('Y-m-d')] = 0;
        }

        foreach ($dates as $date) {
            $key = CarbonImmutable::parse($date)->timezone(config('app.timezone'))->format('Y-m-d');
            if (isset($series[$key])) {
                $series[$key]++;
            }
        }

        return $series;
    }

    /**
     * Entonnoir : candidatures → premier avis → acceptées → entretiens → recrutés.
     *
     * @return list<array{label: string, count: int, percent: int}>
     */
    public function funnel(): array
    {
        $ids = $this->applications()->select('id');
        $total = $this->applications()->count();

        $steps = [
            'Candidatures' => $total,
            'Premier avis donné' => Opinion::query()->where('type', OpinionType::First)->whereIn('application_id', $ids)->distinct()->count('application_id'),
            'Acceptées pour entretien' => $this->applications()->whereNotNull('decided_at')->where('status', '!=', ApplicationStatus::Rejected)->count(),
            'Entretiens confirmés' => $this->applications()->whereHas('interview', fn (Builder $q) => $q->whereNotNull('confirmed_slot_id'))->count(),
            'Recrutés' => $this->applications()->where('status', ApplicationStatus::Hired)->count(),
        ];

        return collect($steps)
            ->map(fn (int $count, string $label) => [
                'label' => $label,
                'count' => $count,
                'percent' => $total > 0 ? (int) round($count / $total * 100) : 0,
            ])
            ->values()
            ->all();
    }

    /**
     * Répartition des avis par type.
     *
     * @return array<string, array{label: string, total: int, values: array<string, array{count: int, percent: int}>}>
     */
    public function opinionDistribution(): array
    {
        $rows = Opinion::query()
            ->whereIn('application_id', $this->applications()->select('id'))
            ->toBase()
            ->selectRaw('type, value, count(*) as aggregate')
            ->groupBy('type', 'value')
            ->get();

        $result = [];
        foreach (OpinionType::cases() as $type) {
            $forType = $rows->where('type', $type->value);
            $total = (int) $forType->sum('aggregate');

            $result[$type->value] = [
                'label' => $type->getLabel(),
                'total' => $total,
                'values' => collect(OpinionValue::cases())->mapWithKeys(function (OpinionValue $value) use ($forType, $total) {
                    $count = (int) $forType->where('value', $value->value)->sum('aggregate');

                    return [$value->value => ['count' => $count, 'percent' => $total ? (int) round($count / $total * 100) : 0]];
                })->all(),
            ];
        }

        return $result;
    }

    /**
     * Concordance premier avis / issue finale.
     * Concordant : premier avis Positif → recruté, ou Négatif → refusé / non retenu. « Sous réserve » est exclu du taux.
     *
     * @return array{matrix: array<string, array<string, int>>, rate: int|null, compared: int}
     */
    public function concordance(): array
    {
        $outcomes = [
            'hired' => [ApplicationStatus::Hired],
            'not_hired' => [ApplicationStatus::Rejected, ApplicationStatus::NotRetained],
        ];

        $applications = $this->applications()
            ->whereIn('status', [ApplicationStatus::Hired, ApplicationStatus::Rejected, ApplicationStatus::NotRetained])
            ->with(['opinions' => fn ($q) => $q->where('type', OpinionType::First)])
            ->get(['id', 'status']);

        $matrix = collect(OpinionValue::cases())->mapWithKeys(fn (OpinionValue $v) => [$v->value => ['hired' => 0, 'not_hired' => 0]])->all();

        foreach ($applications as $application) {
            foreach ($application->opinions as $opinion) {
                $outcome = in_array($application->status, $outcomes['hired'], true) ? 'hired' : 'not_hired';
                $matrix[$opinion->value->value][$outcome]++;
            }
        }

        $concordant = $matrix['positive']['hired'] + $matrix['negative']['not_hired'];
        $compared = array_sum($matrix['positive']) + array_sum($matrix['negative']);

        return [
            'matrix' => $matrix,
            'rate' => $compared ? (int) round($concordant / $compared * 100) : null,
            'compared' => $compared,
        ];
    }

    /**
     * Délais moyens (en jours) entre étapes et nombre moyen d'allers-retours de créneaux.
     *
     * @return array<string, float|null>
     */
    public function delays(): array
    {
        $applications = $this->applications()
            ->with([
                'opinions' => fn ($q) => $q->where('type', OpinionType::First),
                'interview.slots',
                'interview.confirmedSlot',
            ])
            ->get();

        $firstOpinion = $applications->map(fn (Application $a) => [$a->created_at, $a->opinions->min('created_at')]);
        $decision = $applications->map(fn (Application $a) => [$a->created_at, $a->decided_at]);
        $confirmation = $applications->map(fn (Application $a) => [$a->interview?->slots->min('created_at'), $a->interview?->confirmedSlot?->responded_at]);
        $validation = $applications->map(fn (Application $a) => [$a->interview?->confirmedSlot?->starts_at, $a->validated_at]);

        $negotiated = $applications->filter(fn (Application $a) => $a->interview?->confirmed_slot_id !== null);

        return [
            'application_to_first_opinion' => $this->averagePairs($firstOpinion),
            'application_to_decision' => $this->averagePairs($decision),
            'proposal_to_confirmation' => $this->averagePairs($confirmation),
            'interview_to_validation' => $this->averagePairs($validation),
            'negotiation_round_trips' => $negotiated->isEmpty() ? null : round($negotiated->avg(
                fn (Application $a) => $a->interview->slots->where('status', SlotStatus::Refused)->count()
            ), 1),
        ];
    }

    /**
     * Tableau par offre : places, candidatures, entretiens, recrutés, places restantes.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function perJobPost(): Collection
    {
        $applicationIds = $this->applications()->select('id');

        return $this->jobPosts()
            ->withTrashed()
            ->with('sector')
            ->withCount([
                'applications' => fn (Builder $q) => $q->whereIn('id', $applicationIds),
                'applications as interviews_count' => fn (Builder $q) => $q->whereIn('id', $applicationIds)
                    ->whereHas('interview', fn (Builder $i) => $i->whereNotNull('confirmed_slot_id')),
                'applications as hired_count' => fn (Builder $q) => $q->whereIn('id', $applicationIds)->where('status', ApplicationStatus::Hired),
            ])
            ->orderBy('title')
            ->get()
            ->filter(fn (JobPost $job) => $job->applications_count > 0 || ! $job->trashed())
            ->map(fn (JobPost $job) => [
                'title' => $job->title,
                'sector' => $job->sector->name,
                'status' => $job->trashed() ? 'Supprimée' : $job->status->getLabel(),
                'status_color' => $job->trashed() ? 'gray' : $job->status->getColor(),
                // Les places sont décrémentées à chaque recrutement : total = restantes + recrutés (toutes périodes).
                'positions' => $job->positions_count + $job->applications()->where('status', ApplicationStatus::Hired)->count(),
                'applications' => $job->applications_count,
                'interviews' => $job->interviews_count,
                'hired' => $job->hired_count,
                'remaining' => $job->positions_count,
                'is_open' => $job->status === JobPostStatus::Open && ! $job->trashed(),
            ])
            ->values();
    }

    /**
     * @param  Collection<int, array{0: mixed, 1: mixed}>  $pairs
     */
    private function averagePairs(Collection $pairs): ?float
    {
        $diffs = $pairs
            ->filter(fn (array $pair) => $pair[0] !== null && $pair[1] !== null)
            ->map(fn (array $pair) => CarbonImmutable::parse($pair[0])->diffInSeconds(CarbonImmutable::parse($pair[1])) / 86400)
            ->filter(fn (float $days) => $days >= 0);

        return $diffs->isEmpty() ? null : round($diffs->avg(), 1);
    }

    /**
     * @param  Collection<int, Application>  $applications
     */
    private function averageDays(Collection $applications, string $from, string $to): ?float
    {
        return $this->averagePairs($applications->map(fn (Application $a) => [$a->{$from}, $a->{$to}]));
    }
}
