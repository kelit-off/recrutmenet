@php
    /** @var \App\Models\Application $record */
    $record = $getRecord();
    $entries = $record->activities()->where('log_name', 'workflow')->with('causer')->latest()->latest('id')->get();
    $dot = fn (?string $event) => match ($event) {
        'accepted', 'slot_accepted', 'counter_accepted', 'hired' => 'bg-[#16a34a]',
        'rejected', 'slot_refused', 'counter_refused', 'not_retained', 'withdrawn' => 'bg-[#dc2626]',
        'first_opinion', 'interview_opinion', 'hr_opinion' => 'bg-[#d97706]',
        'interview_proposed', 'counter_proposed', 'report_finalized' => 'bg-accent',
        default => 'bg-[#98a2b3]',
    };
@endphp
<ol class="flex flex-col">
    @forelse ($entries as $entry)
        <li class="flex gap-3">
            <div class="flex flex-col items-center">
                <span class="mt-[5px] h-2.5 w-2.5 shrink-0 rounded-full {{ $dot($entry->event) }}"></span>
                @unless ($loop->last) <span class="min-h-7 w-0.5 flex-1 bg-line-soft"></span> @endunless
            </div>
            <div class="flex min-w-0 flex-col gap-0.5 pb-3.5">
                <span class="text-[13px] font-semibold text-ink">{{ $entry->description }}</span>
                <span class="text-xs text-muted">{{ $entry->causer?->name ?? 'Système' }} · {{ $entry->created_at->format('d/m/Y H:i') }}</span>
            </div>
        </li>
    @empty
        <li class="text-sm text-muted">Aucun événement.</li>
    @endforelse
</ol>
