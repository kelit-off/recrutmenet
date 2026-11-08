<?php

use App\Http\Controllers\Auth\DevLoginController;
use App\Http\Controllers\Auth\DiscordAuthController;
use App\Livewire\Applications\Index as ApplicationsIndex;
use App\Livewire\Applications\Show as ApplicationsShow;
use App\Livewire\Jobs\Index as JobsIndex;
use App\Livewire\Jobs\Show as JobsShow;
use App\Models\User;
use Illuminate\Support\Facades\Route;

Route::get('/', JobsIndex::class)->name('home');
Route::get('/offres/{jobPost:slug}', JobsShow::class)->name('jobs.show');

Route::middleware('guest')->group(function () {
    Route::view('/connexion', 'auth.login')->name('login');
    Route::get('/auth/discord/redirect', [DiscordAuthController::class, 'redirect'])->name('auth.discord.redirect');
    Route::get('/auth/discord/callback', [DiscordAuthController::class, 'callback'])->name('auth.discord.callback');
});

Route::middleware('auth')->group(function () {
    Route::get('/mes-candidatures', ApplicationsIndex::class)->name('applications.index');
    Route::get('/mes-candidatures/{application}', ApplicationsShow::class)->name('applications.show');
    Route::post('/deconnexion', [DiscordAuthController::class, 'logout'])->name('logout');
});

if (app()->environment('local')) {
    Route::get('/dev/login/{user}', DevLoginController::class)->name('dev.login');
    Route::get('/dev/users', fn () => view('auth.dev-users', ['users' => User::with('roles')->orderBy('id')->get()]))->name('dev.users');
}
