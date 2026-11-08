<x-filament-panels::page>
    @php
        $interview = $this->record->interview;
        $slot = $interview->confirmedSlot;
    @endphp

    <x-filament::section>
        <dl class="grid grid-cols-1 gap-4 text-sm md:grid-cols-3">
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs font-semibold text-muted">Offre</dt>
                <dd class="text-body">{{ $this->record->jobPost->title }} · {{ $this->record->jobPost->sector->name }}</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs font-semibold text-muted">Créneau</dt>
                <dd class="text-body">{{ $slot ? ucfirst($slot->longLabel()) : 'Non confirmé' }}</dd>
            </div>
            <div class="flex flex-col gap-0.5">
                <dt class="text-xs font-semibold text-muted">Participants</dt>
                <dd class="text-body">{{ $interview->participants->pluck('name')->join(', ') }}</dd>
            </div>
        </dl>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Compte-rendu de l'entretien</x-slot>
        <x-slot name="headerEnd">
            @if ($interview->isReportFinalized())
                <span class="text-xs font-semibold text-[#067647]">Finalisé le {{ $interview->report_finalized_at->format('d/m à H:i') }}</span>
            @elseif ($this->canWrite())
                <span class="text-xs text-muted" wire:loading.remove wire:target="autosave">
                    Sauvegarde automatique toutes les 10 s{{ $lastSavedAt ? ' · enregistré à '.$lastSavedAt : '' }}
                </span>
                <span class="text-xs text-muted" wire:loading wire:target="autosave">Enregistrement…</span>
            @endif
        </x-slot>

        @if ($this->canWrite())
            <div wire:poll.10s="autosave">
                {{ $this->form }}
            </div>
        @elseif (filled($interview->report))
            <div class="fi-prose prose max-w-none text-sm">{!! str($interview->report)->sanitizeHtml() !!}</div>
        @else
            <p class="text-sm text-muted">Aucun compte-rendu pour le moment. Seuls les participants peuvent le rédiger.</p>
        @endif
    </x-filament::section>
</x-filament-panels::page>
