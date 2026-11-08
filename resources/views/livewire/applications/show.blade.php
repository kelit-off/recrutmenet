<div class="flex flex-col gap-5">
    <nav class="text-[13px] text-muted" aria-label="Fil d'Ariane">
        <a href="{{ route('applications.index') }}" class="text-accent hover:text-accent-dark">Mes candidatures</a> / {{ $application->jobPost->title }}
    </nav>

    <article class="card flex flex-col gap-5 p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex flex-col gap-1">
                <h1 class="text-[22px] font-bold">{{ $application->jobPost->title }}</h1>
                <span class="text-[13px] text-muted">
                    Secteur {{ $application->jobPost->sector->name }} · candidature envoyée le {{ $application->created_at->format('d/m/Y') }}
                </span>
            </div>
            <x-badge :color="$application->status->candidateColor()">{{ $application->status->candidateLabel() }}</x-badge>
        </div>

        <x-candidate-progress :status="$application->status" />

        @if ($application->status === \App\Enums\ApplicationStatus::Rejected && $application->rejection_reason)
            <div class="rounded-xl border border-red-200 bg-red-50 px-5 py-4 text-sm text-red-900">
                <p class="font-semibold">Votre candidature n'a pas été retenue pour un entretien.</p>
                <p class="mt-1">Motif : {{ $application->rejection_reason }}</p>
            </div>
        @elseif ($application->status === \App\Enums\ApplicationStatus::Hired)
            <div role="status" class="rounded-xl border border-[#abefc6] bg-[#f6fef9] px-5 py-4 text-sm font-medium text-[#067647]">
                Félicitations, votre recrutement est validé ! L'équipe vous contactera sur Discord pour la suite.
            </div>
        @elseif ($application->status === \App\Enums\ApplicationStatus::NotRetained)
            <div class="rounded-xl border border-line bg-canvas px-5 py-4 text-sm text-body">
                Merci pour votre temps : votre candidature n'a pas été retenue à l'issue de l'entretien.
            </div>
        @endif

        @include('livewire.applications.partials.interview', ['application' => $application])

        <section class="flex flex-col gap-3">
            <h2 class="text-sm font-semibold text-body">Historique de ma candidature</h2>
            <ol class="flex flex-col">
                @foreach ($timeline->reverse() as $entry)
                    <li class="flex gap-3">
                        <div class="flex flex-col items-center">
                            <span class="mt-1.5 h-2.5 w-2.5 rounded-full {{ $loop->first ? 'bg-accent' : 'bg-field' }}"></span>
                            @unless ($loop->last) <span class="min-h-6 w-0.5 flex-1 bg-line-soft"></span> @endunless
                        </div>
                        <div class="flex flex-col gap-0.5 pb-3.5">
                            <span class="text-[13px] font-semibold">{{ $entry->getExtraProperty('candidate') }}</span>
                            <span class="text-xs text-muted">{{ $entry->created_at->format('d/m/Y à H:i') }}</span>
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>

        @can('withdraw', $application)
            <div x-data="{ confirming: false }" class="flex flex-col items-end gap-3 border-t border-line-soft pt-4">
                <button type="button" x-show="!confirming" @click="confirming = true" class="btn-ghost-danger">Retirer ma candidature</button>
                <div x-show="confirming" x-cloak class="flex flex-wrap items-center justify-end gap-3">
                    <span class="text-sm text-body">Retirer définitivement cette candidature ?</span>
                    <button type="button" @click="confirming = false" class="btn-secondary">Annuler</button>
                    <button type="button" wire:click="withdraw" class="btn bg-red-600 text-white hover:bg-red-700">Oui, retirer</button>
                </div>
            </div>
        @endcan
    </article>
</div>
