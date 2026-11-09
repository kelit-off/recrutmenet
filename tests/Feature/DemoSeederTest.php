<?php

use App\Enums\ApplicationStatus;
use App\Enums\Role;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Journal;
use App\Filament\Pages\Synthesis;
use App\Filament\Resources\ApplicationResource;
use App\Models\Application;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->seed(DemoSeeder::class);
});

it('seeds applications in every status without sending real notifications', function () {
    expect(Application::count())->toBe(30)
        ->and(Application::distinct()->pluck('status')->map(fn ($s) => $s->value)->sort()->values()->all())
        ->toBe(collect(ApplicationStatus::cases())->map->value->sort()->values()->all())
        ->and(User::role(Role::Hr->value)->count())->toBe(1)
        ->and(User::role(Role::SectorManager->value)->count())->toBe(3);

    Http::assertNothingSent();
});

it('renders every back-office page with demo data', function () {
    $hr = User::role(Role::Hr->value)->first();
    $this->actingAs($hr);

    $this->get(Dashboard::getUrl())->assertOk();
    $this->get(Synthesis::getUrl())->assertOk();
    $this->get(Journal::getUrl())->assertOk();
    $this->get(ApplicationResource::getUrl())->assertOk();

    Application::all()->each(function (Application $application) {
        $this->get(ApplicationResource::getUrl('view', ['record' => $application]))->assertOk();

        if ($application->interview?->confirmed_slot_id) {
            $this->get(ApplicationResource::getUrl('interview', ['record' => $application]))->assertOk();
        }
    });
});

it('renders the member space with demo data', function () {
    $this->get(route('home'))->assertOk()->assertSee('Développeur·se Backend Laravel');

    Application::with('user')->get()->each(function (Application $application) {
        $this->actingAs($application->user)
            ->get(route('applications.show', $application))
            ->assertOk();
    });
});
