<div class="flex flex-col gap-5">
    <h1 class="text-[28px] font-bold">Mes candidatures</h1>

    @forelse ($applications as $application)
        @php($pending = $application->interview?->pendingSlot)
        <article wire:key="application-{{ $application->id }}" class="card flex flex-col gap-4 p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex flex-col gap-1">
                    <h2 class="text-lg font-semibold">
                        <a href="{{ route('applications.show', $application) }}" class="hover:text-accent">{{ $application->jobPost->title }}</a>
                    </h2>
                    <span class="text-[13px] text-muted">
                        Secteur {{ $application->jobPost->sector->name }} · candidature envoyée le {{ $application->created_at->format('d/m/Y') }}
                    </span>
                </div>
                <x-badge :color="$application->status->candidateColor()">{{ $application->status->candidateLabel() }}</x-badge>
            </div>

            <x-candidate-progress :status="$application->status" />

            @if ($pending && $pending->proposed_by_side === \App\Enums\SlotSide::Direction)
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#fec84b] bg-[#fffcf5] px-4 py-3">
                    <span class="text-sm font-semibold">Entretien proposé : {{ $pending->longLabel() }}</span>
                    <a href="{{ route('applications.show', $application) }}" class="btn-primary">Répondre</a>
                </div>
            @endif

            <div class="flex justify-end">
                <a href="{{ route('applications.show', $application) }}" class="text-sm font-semibold text-accent hover:text-accent-dark">Voir le détail</a>
            </div>
        </article>
    @empty
        <div class="card p-10 text-center">
            <p class="font-semibold">Vous n'avez encore envoyé aucune candidature.</p>
            <a href="{{ route('home') }}" class="btn-primary mt-4">Voir les postes ouverts</a>
        </div>
    @endforelse
</div>
