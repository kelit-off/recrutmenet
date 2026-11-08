@php
    /** @var \App\Models\Application $record */
    $record = $getRecord();
    $candidate = $record->user;
@endphp
<div class="flex flex-wrap items-center gap-4">
    @if ($candidate->avatar)
        <img src="{{ $candidate->avatar }}" alt="" class="h-14 w-14 rounded-full object-cover">
    @else
        <span aria-hidden="true" class="flex h-14 w-14 items-center justify-center rounded-full bg-[#5865f2] text-xl font-bold text-white">
            {{ collect(preg_split('/\s+/', trim($candidate->name)))->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->join('') }}
        </span>
    @endif
    <div class="flex min-w-0 flex-col gap-1">
        <div class="flex flex-wrap items-center gap-2.5">
            <span class="text-[22px] font-bold text-ink">{{ $candidate->name }}</span>
            <x-filament::badge :color="$record->status->getColor()">{{ $record->status->getLabel() }}</x-filament::badge>
        </div>
        <span class="text-sm text-muted">
            {{ $record->jobPost->title }}
            · Secteur {{ $record->jobPost->sector->name }}
            @if ($candidate->discord_username) · Discord {{ '@'.$candidate->discord_username }} @endif
            · candidature du {{ $record->created_at->format('d/m/Y') }}
        </span>
    </div>
</div>
