<div class="flex flex-col gap-7">
    <div class="flex flex-col gap-2">
        <h1 class="text-[34px] font-bold tracking-tight">Postes ouverts</h1>
        <p class="max-w-2xl text-base leading-relaxed text-muted">
            Choisissez une offre et postulez avec votre compte Discord. Vous suivez ensuite votre candidature et vos rendez-vous depuis votre espace.
        </p>
    </div>

    @if ($sectors->isNotEmpty())
        <div class="flex flex-wrap gap-2" role="group" aria-label="Filtrer par secteur">
            @foreach ([null => 'Tous'] + $sectors->pluck('name', 'id')->all() as $id => $name)
                @php($active = ($id ?: null) === $sector)
                <button type="button" wire:click="selectSector({{ $id ?: 'null' }})" aria-pressed="{{ $active ? 'true' : 'false' }}"
                        @class([
                            'min-h-11 cursor-pointer rounded-full border px-4 text-sm font-semibold',
                            'border-ink bg-ink text-white' => $active,
                            'border-field bg-white text-body hover:bg-canvas' => ! $active,
                        ])>{{ $name }}</button>
            @endforeach
        </div>
    @endif

    <div class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,320px),1fr))] gap-4">
        @forelse ($jobs as $job)
            <article wire:key="job-{{ $job->id }}" class="card flex flex-col gap-3.5 p-[22px]">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-lg leading-snug font-semibold">
                        <a href="{{ route('jobs.show', $job) }}" class="hover:text-accent">{{ $job->title }}</a>
                    </h2>
                    <x-badge color="accent">{{ $job->sector->name }}</x-badge>
                </div>
                <p class="line-clamp-3 text-sm leading-relaxed text-muted">{{ Str::limit(strip_tags(Str::markdown($job->description)), 180) }}</p>
                <div class="flex flex-wrap gap-2">
                    @if ($job->contract_type) <span class="chip">{{ $job->contract_type }}</span> @endif
                    @if ($job->location) <span class="chip">{{ $job->location }}</span> @endif
                    <span class="chip">{{ $job->positions_count }} {{ Str::plural('place', $job->positions_count) }}</span>
                </div>
                <div class="mt-auto flex items-center justify-between gap-3 pt-1.5">
                    <span class="text-xs text-muted">
                        {{ $job->closes_at ? 'Candidatures jusqu’au '.$job->closes_at->format('d/m') : 'Candidatures ouvertes' }}
                    </span>
                    <a href="{{ route('jobs.show', $job) }}" class="btn-primary">Postuler</a>
                </div>
            </article>
        @empty
            <div class="card col-span-full p-10 text-center">
                <p class="font-semibold">Aucune offre ouverte pour le moment.</p>
                <p class="mt-1 text-sm text-muted">Revenez bientôt : les nouvelles offres sont annoncées sur Discord.</p>
            </div>
        @endforelse
    </div>

    {{ $jobs->links() }}
</div>
