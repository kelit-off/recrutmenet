<x-filament-panels::page>
    @php
        $metrics = $this->metrics();
        $funnel = $metrics->funnel();
        $opinions = $metrics->opinionDistribution();
        $concordance = $metrics->concordance();
        $delays = $metrics->delays();
        $jobs = $metrics->perJobPost();
        $days = fn (?float $v) => $v === null ? '—' : number_format($v, 1, ',', ' ').' j';
        $funnelColors = ['#98A2B3', '#7C8CF8', '#6366F1', '#4338CA', '#16A34A'];
        $valueColors = ['positive' => '#16A34A', 'reserved' => '#D97706', 'negative' => '#DC2626'];
    @endphp

    <x-filament::section>
        {{ $this->form }}
    </x-filament::section>

    <x-filament::section heading="Entonnoir de recrutement">
        <div class="flex flex-col gap-3">
            @foreach ($funnel as $i => $step)
                <div class="grid grid-cols-[minmax(0,180px)_1fr_auto] items-center gap-4">
                    <span class="text-sm text-body">{{ $step['label'] }}</span>
                    <div class="h-7 overflow-hidden rounded-md bg-[#f2f4f7]">
                        <div class="h-full rounded-md" style="width: {{ max($step['percent'], 1) }}%; background: {{ $funnelColors[$i] }}"></div>
                    </div>
                    <span class="min-w-24 text-right text-sm"><strong>{{ $step['count'] }}</strong> <span class="text-muted">· {{ $step['percent'] }} %</span></span>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <x-filament::section heading="Répartition des avis">
            <div class="flex flex-col gap-4">
                @foreach ($opinions as $type)
                    <div class="flex flex-col gap-1.5">
                        <span class="text-sm font-medium text-body">{{ $type['label'] }} <span class="font-normal text-muted">({{ $type['total'] }})</span></span>
                        @if ($type['total'])
                            <div class="flex h-7 overflow-hidden rounded-md text-xs font-semibold text-white"
                                 role="img"
                                 aria-label="{{ $type['label'] }} : {{ collect(\App\Enums\OpinionValue::cases())->map(fn ($v) => $type['values'][$v->value]['percent'].' % '.mb_strtolower($v->getLabel()))->join(', ') }}">
                                @foreach ($type['values'] as $value => $data)
                                    @if ($data['count'])
                                        <div class="flex items-center justify-center" style="width: {{ $data['percent'] }}%; background: {{ $valueColors[$value] }}">{{ $data['percent'] }} %</div>
                                    @endif
                                @endforeach
                            </div>
                        @else
                            <span class="text-xs text-muted">Aucun avis</span>
                        @endif
                    </div>
                @endforeach
                <div class="flex flex-wrap gap-4 text-xs text-body">
                    @foreach (\App\Enums\OpinionValue::cases() as $value)
                        <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background: {{ $valueColors[$value->value] }}"></span>{{ $value->getLabel() }}</span>
                    @endforeach
                </div>
            </div>
        </x-filament::section>

        <x-filament::section heading="Délais et négociation">
            <div class="grid grid-cols-2 gap-3">
                @foreach ([
                    'Candidature → 1er avis' => $days($delays['application_to_first_opinion']),
                    'Candidature → décision' => $days($delays['application_to_decision']),
                    'Proposition → RDV confirmé' => $days($delays['proposal_to_confirmation']),
                    'Entretien → validation DRH' => $days($delays['interview_to_validation']),
                    'Allers-retours moyens' => $delays['negotiation_round_trips'] === null ? '—' : number_format($delays['negotiation_round_trips'], 1, ',', ' '),
                ] as $label => $value)
                    <div class="flex flex-col gap-1 rounded-[10px] bg-[#f9fafb] px-4 py-3">
                        <span class="text-xs text-muted">{{ $label }}</span>
                        <span class="text-xl font-bold text-ink">{{ $value }}</span>
                    </div>
                @endforeach
            </div>

            <div class="mt-4 rounded-[10px] bg-accent-soft px-4 py-3 text-sm text-accent-ink">
                <strong>Concordance premier avis → décision finale : {{ $concordance['rate'] === null ? '—' : $concordance['rate'].' %' }}</strong>
                <span class="text-body">({{ $concordance['compared'] }} candidatures comparées)</span>
                <table class="mt-2 w-full text-left text-xs text-body">
                    <thead><tr><th class="py-1 font-semibold">Premier avis</th><th class="py-1 font-semibold">Recrutés</th><th class="py-1 font-semibold">Refusés / non retenus</th></tr></thead>
                    <tbody>
                        @foreach (\App\Enums\OpinionValue::cases() as $value)
                            <tr class="border-t border-line">
                                <td class="py-1">{{ $value->getLabel() }}</td>
                                <td class="py-1">{{ $concordance['matrix'][$value->value]['hired'] }}</td>
                                <td class="py-1">{{ $concordance['matrix'][$value->value]['not_hired'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>

    <x-filament::section heading="Par offre">
        <div class="overflow-x-auto">
            <table class="w-full min-w-[720px] text-left text-sm">
                <thead class="text-muted">
                    <tr>
                        @foreach (['Offre', 'Secteur', 'Places', 'Candidatures', 'Entretiens', 'Recrutés', 'Restantes', 'Statut'] as $heading)
                            <th class="px-2 py-2 font-semibold">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($jobs as $job)
                        <tr class="border-t border-line-soft">
                            <td class="px-2 py-2.5 font-medium text-ink">{{ $job['title'] }}</td>
                            <td class="px-2 py-2.5 text-body">{{ $job['sector'] }}</td>
                            <td class="px-2 py-2.5">{{ $job['positions'] }}</td>
                            <td class="px-2 py-2.5">{{ $job['applications'] }}</td>
                            <td class="px-2 py-2.5">{{ $job['interviews'] }}</td>
                            <td class="px-2 py-2.5">{{ $job['hired'] }}</td>
                            <td class="px-2 py-2.5 font-semibold">{{ $job['remaining'] }}</td>
                            <td class="px-2 py-2.5"><x-filament::badge :color="$job['status_color']">{{ $job['status'] }}</x-filament::badge></td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-2 py-4 text-muted">Aucune offre.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-panels::page>
