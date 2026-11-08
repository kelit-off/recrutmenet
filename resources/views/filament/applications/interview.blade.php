@php
    /** @var \App\Models\Application $record */
    $record = $getRecord();
    $interview = $record->interview->load(['participants', 'slots.proposer', 'slots.responder']);
@endphp
<div class="flex flex-col gap-3.5">
    <dl class="grid grid-cols-1 gap-3 text-sm md:grid-cols-2">
        <div class="flex flex-col gap-0.5">
            <dt class="text-xs font-semibold text-muted">Participants</dt>
            <dd class="text-body">{{ $interview->participants->pluck('name')->join(', ') ?: '—' }}</dd>
        </div>
        <div class="flex flex-col gap-0.5">
            <dt class="text-xs font-semibold text-muted">Lieu ou lien</dt>
            <dd class="break-all text-body">{{ $interview->location_or_link ?: '—' }}</dd>
        </div>
    </dl>

    <ol class="flex flex-col gap-2.5">
        @foreach ($interview->slots as $slot)
            <li @class([
                'flex flex-wrap items-center gap-3 rounded-[10px] border px-3.5 py-3',
                'border-[#abefc6] bg-[#f6fef9]' => $slot->status === \App\Enums\SlotStatus::Accepted,
                'border-[#fec84b] bg-[#fffcf5]' => $slot->status === \App\Enums\SlotStatus::Pending,
                'border-line-soft bg-white' => $slot->status === \App\Enums\SlotStatus::Refused,
            ])>
                <span class="min-w-[130px] text-xs font-semibold text-muted">Proposé par : {{ $slot->proposed_by_side->getLabel() }}</span>
                <span class="flex-[1_1_200px] text-sm font-semibold text-ink">{{ ucfirst($slot->longLabel()) }}</span>
                <x-filament::badge :color="$slot->status->getColor()">{{ $slot->status->getLabel() }}</x-filament::badge>
                @if ($slot->refusal_reason)
                    <span class="basis-full text-[13px] text-body">Motif du refus : {{ $slot->refusal_reason }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</div>
