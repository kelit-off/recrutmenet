@php
    /** @var \App\Models\Application $record */
    $record = $getRecord();
    $opinions = $record->opinions()->with('user')->get()
        ->sortBy(fn ($o) => [array_search($o->type, \App\Enums\OpinionType::cases(), true), $o->created_at]);
@endphp
<div class="flex flex-col gap-3">
    @forelse ($opinions as $opinion)
        <div class="flex flex-wrap items-start gap-3.5 rounded-[10px] border border-line-soft px-3.5 py-3">
            <div class="flex min-w-[150px] flex-col gap-1.5">
                <span class="text-[11px] font-bold tracking-wide text-muted uppercase">{{ $opinion->type->getLabel() }}</span>
                <x-filament::badge :color="$opinion->value->getColor()" class="self-start">{{ $opinion->value->getLabel() }}</x-filament::badge>
            </div>
            <div class="flex min-w-0 flex-1 flex-col gap-1">
                <span class="text-[13px] font-semibold text-ink">
                    {{ $opinion->user->name }}
                    <span class="font-normal text-muted">· {{ $opinion->updated_at->format('d/m/Y H:i') }}</span>
                </span>
                <p class="text-sm leading-relaxed whitespace-pre-line text-body">{{ $opinion->comment }}</p>
            </div>
        </div>
    @empty
        <p class="text-sm text-muted">Aucun avis pour le moment.</p>
    @endforelse
</div>
