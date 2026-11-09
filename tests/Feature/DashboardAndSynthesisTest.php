<?php

use App\Enums\ApplicationStatus;
use App\Enums\OpinionType;
use App\Enums\OpinionValue;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Synthesis;
use App\Filament\Widgets\RecentApplications;
use App\Models\Application;
use App\Models\JobPost;
use App\Models\Opinion;
use App\Models\Sector;
use App\Models\User;
use App\Support\RecruitmentMetrics;
use Livewire\Livewire;

beforeEach(function () {
    $this->dev = Sector::factory()->create(['name' => 'Développement']);
    $this->data = Sector::factory()->create(['name' => 'Data & IA']);
    $this->manager = User::factory()->sectorManager()->create();
    $this->dev->update(['manager_id' => $this->manager->id]);
    $this->hr = User::factory()->hr()->create();

    $this->backend = JobPost::factory()->for($this->dev)->create(['title' => 'Développeur·se Backend', 'positions_count' => 1]);
    $this->dataEngineer = JobPost::factory()->for($this->data)->create(['title' => 'Data Engineer']);

    Application::factory()->count(3)->for($this->backend)->create();
    Application::factory()->for($this->backend)->status(ApplicationStatus::Hired)->create(['decided_at' => now(), 'validated_at' => now()]);
    Application::factory()->count(2)->for($this->dataEngineer)->status(ApplicationStatus::Rejected)->create(['decided_at' => now()]);
});

it('computes KPIs within the user scope', function () {
    $all = RecruitmentMetrics::for($this->hr)->kpis();
    $sector = RecruitmentMetrics::for($this->manager)->kpis();

    expect($all['total'])->toBe(6)
        ->and($all['awaiting_first_opinion'])->toBe(3)
        ->and($all['hired_this_month'])->toBe(1)
        ->and($all['acceptance_rate'])->toEqual(33)
        ->and($sector['total'])->toBe(4)
        ->and($sector['open_jobs'])->toBe(1);
});

it('builds the funnel', function () {
    $funnel = collect(RecruitmentMetrics::for($this->hr)->funnel())->pluck('count', 'label');

    expect($funnel['Candidatures'])->toBe(6)
        ->and($funnel['Acceptées pour entretien'])->toBe(1)
        ->and($funnel['Recrutés'])->toBe(1);
});

it('measures the concordance between first opinion and final outcome', function () {
    $hired = Application::where('status', ApplicationStatus::Hired)->first();
    Opinion::factory()->for($hired)->create(['type' => OpinionType::First, 'value' => OpinionValue::Positive]);
    Application::where('status', ApplicationStatus::Rejected)->get()->each(fn ($a, $i) => Opinion::factory()->for($a)->create([
        'type' => OpinionType::First,
        'value' => $i === 0 ? OpinionValue::Negative : OpinionValue::Positive,
    ]));

    $concordance = RecruitmentMetrics::for($this->hr)->concordance();

    expect($concordance['compared'])->toBe(3)
        ->and($concordance['rate'])->toEqual(67)
        ->and($concordance['matrix']['positive'])->toBe(['hired' => 1, 'not_hired' => 1]);
});

it('filters metrics by job post, sector and period', function () {
    expect(RecruitmentMetrics::for($this->hr, ['job_post_id' => $this->dataEngineer->id])->kpis()['total'])->toBe(2)
        ->and(RecruitmentMetrics::for($this->hr, ['sector_id' => $this->dev->id])->kpis()['total'])->toBe(4)
        ->and(RecruitmentMetrics::for($this->hr, ['from' => now()->addDay()->toDateString()])->kpis()['total'])->toBe(0);
});

it('counts positions as remaining plus hired', function () {
    $row = RecruitmentMetrics::for($this->hr)->perJobPost()->firstWhere('title', 'Développeur·se Backend');

    expect($row)->toMatchArray(['positions' => 2, 'applications' => 4, 'hired' => 1, 'remaining' => 1]);
});

it('renders the dashboard for every staff role', function (string $factoryState) {
    $this->actingAs(User::factory()->{$factoryState}()->create())
        ->get(Dashboard::getUrl())
        ->assertOk()
        ->assertSee('Dashboard de suivi');
})->with(['sectorManager', 'direction', 'hr', 'admin']);

it('limits dashboard widgets to the sector of the manager', function () {
    $other = Application::where('job_post_id', $this->dataEngineer->id)->get();

    Livewire::actingAs($this->manager)
        ->test(RecentApplications::class)
        ->assertCanNotSeeTableRecords($other)
        ->assertCountTableRecords(4);
});

it('opens the synthesis to direction and DRH only', function () {
    $this->actingAs($this->hr)->get(Synthesis::getUrl())->assertOk()->assertSee('Entonnoir de recrutement')->assertSee('Data Engineer');
    $this->actingAs(User::factory()->direction()->create())->get(Synthesis::getUrl())->assertOk();
    $this->actingAs($this->manager)->get(Synthesis::getUrl())->assertForbidden();
});

it('exports the synthesis as CSV', function () {
    $response = Livewire::actingAs($this->hr)
        ->test(Synthesis::class)
        ->callAction('export');

    $response->assertFileDownloaded('synthese-recrutement-'.now()->format('Y-m-d').'.csv');

    $csv = (new Synthesis)->exportCsv();
    ob_start();
    $csv->sendContent();
    $content = ob_get_clean();

    expect($content)->toContain('Entonnoir;Nombre;%')
        ->toContain('Candidatures;6;100')
        ->toContain('"Développeur·se Backend";Développement;Ouverte;2;4;0;1;1');
});
