@props(['user', 'size' => 'h-9 w-9 text-sm'])
@if ($user->avatar)
    <img src="{{ $user->avatar }}" alt="" {{ $attributes->class([$size, 'rounded-full object-cover']) }}>
@else
    <span aria-hidden="true" {{ $attributes->class([$size, 'flex shrink-0 items-center justify-center rounded-full bg-discord font-semibold text-white']) }}>
        {{ collect(preg_split('/\s+/', trim($user->name)))->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->join('') }}
    </span>
@endif
