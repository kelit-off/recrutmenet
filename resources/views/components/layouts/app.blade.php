@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' — ' : '' }}{{ config('app.name') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-canvas font-sans text-ink antialiased">
<div class="flex min-h-screen flex-col">
    <header class="border-b border-line bg-white">
        <div class="mx-auto flex max-w-[1200px] flex-wrap items-center justify-between gap-3 px-4 py-3.5 sm:px-6">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-accent font-bold text-white">R</span>
                <span class="text-base font-bold">{{ config('app.name') }}</span>
            </a>

            <nav aria-label="Navigation" class="flex flex-wrap items-center gap-2">
                <a href="{{ route('home') }}"
                   @class(['flex min-h-11 items-center px-3 text-sm', 'font-semibold text-accent-ink' => request()->routeIs('home', 'jobs.*'), 'text-body hover:text-accent' => ! request()->routeIs('home', 'jobs.*')])>Offres</a>

                @auth
                    @php($user = auth()->user())
                    <a href="{{ route('applications.index') }}"
                       @class(['flex min-h-11 items-center px-3 text-sm', 'font-semibold text-accent-ink' => request()->routeIs('applications.*'), 'text-body hover:text-accent' => ! request()->routeIs('applications.*')])>Mes candidatures</a>

                    @if ($user->canAccessPanel(filament()->getDefaultPanel()))
                        <a href="/admin" class="flex min-h-11 items-center px-3 text-sm text-body hover:text-accent">Back-office</a>
                    @endif

                    <livewire:notification-bell />

                    <div x-data="{ open: false }" class="relative border-l border-line pl-2">
                        <button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="menu"
                                class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg px-1 focus:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                            <x-avatar :user="$user" />
                            <span class="hidden text-sm font-semibold sm:inline">{{ $user->discord_username ? '@'.$user->discord_username : $user->name }}</span>
                        </button>
                        <div x-show="open" x-cloak @click.outside="open = false" @keydown.escape.window="open = false"
                             class="absolute right-0 z-30 mt-2 w-52 rounded-lg border border-line bg-white py-1 shadow-lg" role="menu">
                            <p class="border-b border-line-soft px-4 py-2 text-xs text-muted">{{ $user->name }}</p>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" role="menuitem" class="block w-full cursor-pointer px-4 py-2.5 text-left text-sm text-body hover:bg-canvas">Se déconnecter</button>
                            </form>
                        </div>
                    </div>
                @else
                    <a href="{{ route('login') }}" class="btn-discord">
                        <x-icon.discord class="h-5 w-5" />
                        Se connecter avec Discord
                    </a>
                @endauth
            </nav>
        </div>
    </header>

    <main class="mx-auto flex w-full max-w-[1200px] flex-1 flex-col gap-6 px-4 pt-9 pb-16 sm:px-6">
        @foreach (['success' => 'border-green-200 bg-green-50 text-green-800', 'error' => 'border-red-200 bg-red-50 text-red-800'] as $key => $classes)
            @if (session($key))
                <div role="status" class="rounded-xl border px-5 py-4 text-sm font-medium {{ $classes }}">{{ session($key) }}</div>
            @endif
        @endforeach

        {{ $slot }}
    </main>

    <footer class="border-t border-line bg-white py-4 text-center text-xs text-muted">
        {{ config('app.name') }} · {{ now()->year }}
    </footer>
</div>
@livewireScripts
</body>
</html>
