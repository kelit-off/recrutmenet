<div class="flex flex-col gap-5">
    <nav class="text-[13px] text-muted" aria-label="Fil d'Ariane">
        <a href="{{ route('home') }}" class="text-accent hover:text-accent-dark">Offres</a> / {{ $jobPost->title }}
    </nav>

    <div class="flex flex-wrap items-start gap-5">
        <article class="card flex min-w-0 flex-[999_1_520px] flex-col gap-5 p-6">
            <header class="flex flex-col gap-3">
                <div class="flex flex-wrap items-center gap-2.5">
                    <h1 class="text-[28px] leading-tight font-bold">{{ $jobPost->title }}</h1>
                    <x-badge color="accent">{{ $jobPost->sector->name }}</x-badge>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($jobPost->contract_type) <span class="chip">{{ $jobPost->contract_type }}</span> @endif
                    @if ($jobPost->location) <span class="chip">{{ $jobPost->location }}</span> @endif
                    <span class="chip">{{ $jobPost->positions_count }} {{ Str::plural('place', $jobPost->positions_count) }}</span>
                </div>
            </header>

            <div class="rich-text">
                {!! Str::markdown($jobPost->description, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}
            </div>
        </article>

        <aside class="flex min-w-0 flex-[1_1_320px] flex-col gap-5 lg:sticky lg:top-6">
            <section class="card flex flex-col gap-4 p-5">
                <h2 class="text-base font-semibold">Postuler</h2>

                @if ($activeApplication)
                    <p class="text-sm leading-relaxed text-body">Vous avez déjà une candidature en cours pour cette offre.</p>
                    <x-badge :color="$activeApplication->status->candidateColor()" class="self-start">{{ $activeApplication->status->candidateLabel() }}</x-badge>
                    <a href="{{ route('applications.show', $activeApplication) }}" class="btn-secondary">Suivre ma candidature</a>
                @elseif (! $canApply)
                    <p class="text-sm leading-relaxed text-body">Cette offre n'accepte plus de candidatures.</p>
                    <a href="{{ route('home') }}" class="btn-secondary">Voir les autres offres</a>
                @elseif (auth()->guest())
                    <p class="text-sm leading-relaxed text-muted">Connectez-vous avec Discord pour envoyer votre candidature. Votre compte est créé automatiquement.</p>
                    <a href="{{ route('auth.discord.redirect', ['retour' => route('jobs.show', $jobPost, absolute: false)]) }}" class="btn-discord">
                        <x-icon.discord class="h-5 w-5" />
                        Se connecter pour postuler
                    </a>
                @else
                    <form wire:submit="apply" class="flex flex-col gap-4">
                        @error('apply')
                            <p role="alert" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>
                        @enderror

                        <label class="label">Motivation
                            <textarea wire:model="motivation" rows="5" class="field py-2.5" placeholder="Pourquoi ce poste, pourquoi nous ?"></textarea>
                            @error('motivation') <span class="text-[13px] font-normal text-red-700">{{ $message }}</span> @enderror
                        </label>
                        <label class="label">Expérience
                            <textarea wire:model="experience" rows="4" class="field py-2.5" placeholder="Projets, stack, liens GitHub ou portfolio…"></textarea>
                            @error('experience') <span class="text-[13px] font-normal text-red-700">{{ $message }}</span> @enderror
                        </label>
                        <label class="label">Disponibilités
                            <input type="text" wire:model="availability" class="field" placeholder="Ex. : dès janvier, préavis d'un mois">
                            @error('availability') <span class="text-[13px] font-normal text-red-700">{{ $message }}</span> @enderror
                        </label>

                        <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="apply">Envoyer ma candidature</span>
                            <span wire:loading wire:target="apply">Envoi…</span>
                        </button>
                    </form>
                @endif
            </section>

            @if ($jobPost->closes_at)
                <p class="px-1 text-xs text-muted">Candidatures jusqu’au {{ $jobPost->closes_at->translatedFormat('j F Y') }}.</p>
            @endif
        </aside>
    </div>
</div>
