<x-layouts.app title="Connexion de développement">
    <div class="mx-auto w-full max-w-2xl">
        <h1 class="text-2xl font-bold">Connexion de développement</h1>
        <p class="mt-1 text-sm text-muted">Disponible uniquement quand <code>APP_ENV=local</code>.</p>

        <ul class="card mt-6 divide-y divide-line-soft">
            @forelse ($users as $user)
                <li class="flex items-center justify-between gap-4 px-5 py-3">
                    <div class="flex items-center gap-3">
                        <x-avatar :user="$user" />
                        <div>
                            <p class="text-sm font-semibold">{{ $user->name }}</p>
                            <p class="text-xs text-muted">{{ $user->roles->pluck('name')->join(', ') ?: 'Aucun rôle' }}</p>
                        </div>
                    </div>
                    <a href="{{ route('dev.login', $user) }}" class="btn-secondary">Se connecter</a>
                </li>
            @empty
                <li class="px-5 py-4 text-sm text-muted">Aucun utilisateur. Lancez <code>php artisan db:seed</code>.</li>
            @endforelse
        </ul>
    </div>
</x-layouts.app>
