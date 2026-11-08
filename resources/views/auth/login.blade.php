<x-layouts.app title="Connexion">
    <div class="card mx-auto w-full max-w-md p-8 text-center">
        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-accent text-xl font-bold text-white">R</span>
        <h1 class="mt-4 text-2xl font-bold">Connexion</h1>
        <p class="mt-2 text-sm leading-relaxed text-muted">
            Connectez-vous avec votre compte Discord pour postuler et suivre vos candidatures.
            Votre compte est créé automatiquement à la première connexion. Aucun mot de passe n'est nécessaire.
        </p>

        <a href="{{ route('auth.discord.redirect') }}" class="btn-discord mt-6 w-full">
            <x-icon.discord class="h-5 w-5" />
            Se connecter avec Discord
        </a>

        @if (app()->environment('local'))
            <p class="mt-6 text-xs text-muted">
                Environnement local : <a href="{{ route('dev.users') }}" class="font-semibold text-accent hover:text-accent-dark">connexion rapide sans Discord</a>
            </p>
        @endif
    </div>
</x-layouts.app>
