<?php

use App\Enums\ApplicationStatus;
use App\Livewire\Applications\Show as ApplicationShow;
use App\Livewire\Jobs\Show as JobShow;
use App\Models\Application;
use App\Models\JobPost;
use App\Models\User;
use Livewire\Livewire;

function applicationForm(): array
{
    return [
        'motivation' => str_repeat('Je veux rejoindre l’équipe plateforme. ', 3),
        'experience' => '3 ans de Laravel et Kubernetes.',
        'availability' => 'Dès janvier',
    ];
}

it('lists only open job posts on the home page', function () {
    $open = JobPost::factory()->create(['title' => 'Développeur·se Backend Laravel']);
    JobPost::factory()->closed()->create(['title' => 'Ingénieur SRE fermé']);
    JobPost::factory()->draft()->create(['title' => 'Data Engineer brouillon']);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee($open->title)
        ->assertDontSee('Ingénieur SRE fermé')
        ->assertDontSee('Data Engineer brouillon');
});

it('asks guests to log in with Discord before applying', function () {
    $job = JobPost::factory()->create();

    $this->get(route('jobs.show', $job))
        ->assertOk()
        ->assertSee('Se connecter pour postuler');
});

it('hides draft job posts', function () {
    $this->get(route('jobs.show', JobPost::factory()->draft()->create()))->assertNotFound();
});

it('lets a member apply to an open job post', function () {
    $member = User::factory()->member()->create();
    $job = JobPost::factory()->create();

    Livewire::actingAs($member)
        ->test(JobShow::class, ['jobPost' => $job])
        ->set(applicationForm())
        ->call('apply')
        ->assertHasNoErrors()
        ->assertRedirect();

    $application = Application::sole();
    expect($application->status)->toBe(ApplicationStatus::Pending)
        ->and($application->user_id)->toBe($member->id)
        ->and($application->candidateTimeline()->first()->getExtraProperty('candidate'))->toBe('Candidature envoyée');
});

it('validates the application form', function () {
    Livewire::actingAs(User::factory()->member()->create())
        ->test(JobShow::class, ['jobPost' => JobPost::factory()->create()])
        ->call('apply')
        ->assertHasErrors(['motivation' => 'required', 'experience' => 'required', 'availability' => 'required']);
});

it('prevents a member from applying twice to the same job post', function () {
    $member = User::factory()->member()->create();
    $job = JobPost::factory()->create();
    Application::factory()->for($member)->for($job)->create();

    Livewire::actingAs($member)
        ->test(JobShow::class, ['jobPost' => $job])
        ->set(applicationForm())
        ->call('apply')
        ->assertHasErrors('apply');

    expect(Application::count())->toBe(1);
});

it('prevents applying to a closed job post', function (array $state) {
    $job = JobPost::factory()->create($state);

    Livewire::actingAs(User::factory()->member()->create())
        ->test(JobShow::class, ['jobPost' => $job])
        ->set(applicationForm())
        ->call('apply')
        ->assertHasErrors('apply');

    expect(Application::count())->toBe(0);
})->with([
    'statut fermé' => [['status' => 'closed']],
    'date de clôture passée' => [['closes_at' => now()->subDay()]],
    'plus de places' => [['positions_count' => 0]],
]);

it('shows the member their own applications only', function () {
    $member = User::factory()->member()->create();
    $mine = Application::factory()->for($member)->create();
    $other = Application::factory()->create();

    $this->actingAs($member)->get(route('applications.index'))
        ->assertOk()
        ->assertSee($mine->jobPost->title)
        ->assertDontSee($other->jobPost->title);

    $this->actingAs($member)->get(route('applications.show', $mine))->assertOk();
    $this->actingAs($member)->get(route('applications.show', $other))->assertForbidden();
});

it('lets the candidate withdraw an application', function () {
    $member = User::factory()->member()->create();
    $application = Application::factory()->for($member)->create();

    Livewire::actingAs($member)
        ->test(ApplicationShow::class, ['application' => $application])
        ->call('withdraw');

    expect($application->fresh()->status)->toBe(ApplicationStatus::Withdrawn);
});

it('refuses to withdraw once the interview is done', function () {
    $member = User::factory()->member()->create();
    $application = Application::factory()->for($member)->status(ApplicationStatus::InterviewDone)->create();

    Livewire::actingAs($member)
        ->test(ApplicationShow::class, ['application' => $application])
        ->call('withdraw')
        ->assertForbidden();

    expect($application->fresh()->status)->toBe(ApplicationStatus::InterviewDone);
});
