{{-- Bloc rendez-vous côté candidat : créneau proposé, réponse, créneau confirmé. Jamais de compte-rendu ni d'avis. --}}
@use('App\Enums\ApplicationStatus')
@use('App\Enums\SlotSide')
@php
    $interview = $application->interview;
    $pending = $interview?->slots->firstWhere('status', \App\Enums\SlotStatus::Pending);
    $confirmed = $interview?->confirmed_slot_id ? $interview->slots->firstWhere('id', $interview->confirmed_slot_id) : null;
    $with = $interview?->participants->pluck('name')->join(', ');
@endphp

@error('slot')
    <p role="alert" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</p>
@enderror

@if ($application->status === ApplicationStatus::InterviewProposed && $pending?->proposed_by_side === SlotSide::Direction)
    <div x-data="{ refusing: @js($errors->hasAny(['refusalReason', 'proposedDate', 'proposedTime'])) }"
         class="flex flex-col gap-3.5 rounded-xl border border-[#fec84b] bg-[#fffcf5] p-5">
        <div class="flex flex-wrap items-center gap-3.5">
            <div class="w-[60px] shrink-0 rounded-[10px] border border-[#fedf89] bg-white py-2 text-center">
                <div class="text-xs font-semibold text-[#b54708] uppercase">{{ $pending->starts_at->translatedFormat('D') }}</div>
                <div class="text-[22px] font-bold">{{ $pending->starts_at->format('d') }}</div>
                <div class="text-[11px] text-muted">{{ $pending->starts_at->translatedFormat('M') }}</div>
            </div>
            <div class="flex flex-[1_1_240px] flex-col gap-1">
                <span class="text-base font-semibold">
                    Entretien proposé : {{ $pending->starts_at->translatedFormat('l j F') }},
                    {{ $pending->starts_at->format('H:i') }} – {{ $pending->starts_at->addMinutes($pending->duration_minutes)->format('H:i') }}
                </span>
                <span class="text-[13px] text-muted">
                    {{ $interview->location_or_link ?: 'Lieu communiqué prochainement' }}@if ($with) · avec {{ $with }}@endif
                </span>
            </div>
        </div>

        <div x-show="!refusing" class="flex flex-wrap gap-2.5">
            <button type="button" wire:click="acceptSlot" wire:loading.attr="disabled" class="btn-success">Accepter ce créneau</button>
            <button type="button" @click="refusing = true" class="btn-secondary">Refuser et proposer un autre horaire</button>
        </div>

        <form x-show="refusing" x-cloak wire:submit="refuseSlot" class="flex flex-col gap-3.5 rounded-[10px] border border-line-soft bg-white p-4">
            <label class="label">
                <span>Motif du refus <span class="font-normal text-red-700">(obligatoire)</span></span>
                <textarea wire:model="refusalReason" rows="3" @class(['field py-2.5 font-normal', 'border-red-500' => $errors->has('refusalReason')])
                          placeholder="Ex. : je suis en sprint review ce jour-là."></textarea>
                @error('refusalReason') <span role="alert" class="text-[13px] font-normal text-red-700">{{ $message }}</span> @enderror
            </label>
            <div class="flex flex-wrap gap-3">
                <label class="label">Date proposée
                    <input type="date" wire:model="proposedDate" min="{{ now()->toDateString() }}" class="field font-normal">
                    @error('proposedDate') <span role="alert" class="text-[13px] font-normal text-red-700">{{ $message }}</span> @enderror
                </label>
                <label class="label">Heure
                    <input type="time" wire:model="proposedTime" step="300" class="field font-normal">
                    @error('proposedTime') <span role="alert" class="text-[13px] font-normal text-red-700">{{ $message }}</span> @enderror
                </label>
            </div>
            <div class="flex flex-wrap gap-2.5">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled">Envoyer ma proposition</button>
                <button type="button" @click="refusing = false" class="btn text-body hover:bg-canvas">Annuler</button>
            </div>
        </form>
    </div>
@elseif ($application->status === ApplicationStatus::CounterProposed && $pending)
    <div role="status" class="flex flex-col gap-1 rounded-xl border border-[#b2ccff] bg-[#f5f8ff] px-5 py-4 text-sm font-medium text-accent-ink">
        <span>Proposition envoyée : {{ $pending->longLabel() }}. En attente de la réponse de la direction.</span>
    </div>
@elseif ($confirmed && in_array($application->status, [ApplicationStatus::InterviewConfirmed, ApplicationStatus::InterviewDone], true))
    <div role="status" class="flex flex-col gap-1 rounded-xl border border-[#abefc6] bg-[#f6fef9] px-5 py-4 text-sm text-[#067647]">
        <span class="font-semibold">
            {{ $application->status === ApplicationStatus::InterviewDone ? 'Entretien réalisé' : 'Rendez-vous confirmé' }} :
            {{ $confirmed->longLabel() }}
        </span>
        @if ($interview->location_or_link)
            <span>
                Lieu :
                @if (filter_var($interview->location_or_link, FILTER_VALIDATE_URL))
                    <a href="{{ $interview->location_or_link }}" target="_blank" rel="noopener" class="font-semibold underline">{{ $interview->location_or_link }}</a>
                @else
                    {{ $interview->location_or_link }}
                @endif
            </span>
        @endif
    </div>
@endif

@if ($interview && $interview->slots->count() > 1)
    <details class="text-sm">
        <summary class="min-h-8 cursor-pointer font-semibold text-body">Créneaux échangés ({{ $interview->slots->count() }})</summary>
        <ul class="mt-2 flex flex-col gap-1.5">
            @foreach ($interview->slots as $slot)
                <li class="flex flex-wrap items-center gap-2 text-body">
                    <span class="text-muted">{{ $slot->proposed_by_side === SlotSide::Candidate ? 'Vous' : 'Direction' }} :</span>
                    {{ $slot->longLabel() }}
                    <x-badge :color="$slot->status->getColor()">{{ $slot->status->getLabel() }}</x-badge>
                    @if ($slot->refusal_reason) <span class="basis-full text-xs text-muted">Motif : {{ $slot->refusal_reason }}</span> @endif
                </li>
            @endforeach
        </ul>
    </details>
@endif
