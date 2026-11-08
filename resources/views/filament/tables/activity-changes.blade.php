@php($changes = \App\Support\ActivityPresenter::changes($getRecord()))
<div class="flex flex-col gap-0.5 px-3 py-2 text-xs">
    @foreach (array_slice($changes, 0, 4) as $change)
        <span class="text-body">
            <span class="font-semibold">{{ $change['field'] }}</span> :
            <span class="text-muted line-through">{{ $change['old'] }}</span> → {{ $change['new'] }}
        </span>
    @endforeach
    @if (count($changes) > 4)
        <span class="text-muted">+ {{ count($changes) - 4 }} autre(s)</span>
    @endif
</div>
