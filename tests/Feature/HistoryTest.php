<?php

use App\Enums\OpinionValue;
use App\Enums\Role;
use App\Filament\Pages\Journal;
use App\Filament\Resources\ApplicationResource;
use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Models\Application;
use App\Models\JobPost;
use App\Models\User;
use App\Services\ApplicationWorkflow;
use App\Support\ActivityPresenter;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Http::fake();
    $this->workflow = app(ApplicationWorkflow::class);
    $this->manager = User::factory()->sectorManager()->create();
    $this->direction = User::factory()->direction()->create();
    $this->hr = User::factory()->hr()->create();
    $this->candidate = User::factory()->member()->create();
    $this->job = JobPost::factory()->create(['positions_count' => 1]);
    $this->job->sector->update(['manager_id' => $this->manager->id]);
});

/** Déroule tout le parcours, avec une boucle de négociation. */
function runFullWorkflow(object $test): Application
{
    $w = $test->workflow;
    $application = $w->submit($test->candidate, $test->job, ['motivation' => 'M', 'experience' => 'E', 'availability' => 'D']);
    $w->giveFirstOpinion($application, $test->manager, OpinionValue::Positive, 'Dossier solide');
    $w->accept($application->fresh(), $test->direction);
    $w->proposeInterview($application->fresh(), $test->direction, now()->addDays(2), 45, 'Discord', [$test->direction->id]);
    $w->candidateRefuseSlot($application->fresh(), $test->candidate, 'Indisponible', now()->addDays(3));
    $w->refuseCounterProposal($application->fresh(), $test->direction, 'Salle prise', now()->addDays(4));
    $w->candidateAcceptSlot($application->fresh(), $test->candidate);
    $w->finalizeReport($application->fresh(), $test->direction, '<p>RAS</p>');
    $w->giveInterviewOpinion($application->fresh(), $test->direction, OpinionValue::Positive, 'Bien');
    $w->giveHrOpinion($application->fresh(), $test->hr, OpinionValue::Positive, 'Validé');
    $w->validateRecruitment($application->fresh(), $test->hr, true);

    return $application->fresh();
}

it('creates a history entry for every transition', function () {
    $application = runFullWorkflow($this);

    $events = $application->activities()->where('log_name', 'workflow')->orderBy('id')->pluck('event')->all();

    expect($events)->toBe([
        'submitted', 'first_opinion', 'accepted', 'interview_proposed', 'counter_proposed',
        'counter_refused', 'slot_accepted', 'report_finalized', 'interview_opinion', 'hr_opinion', 'hired',
    ]);

    $application->activities()->where('log_name', 'workflow')->get()->each(function (Activity $activity) {
        expect($activity->causer_id)->not->toBeNull()
            ->and($activity->description)->not->toBeEmpty();
    });
});

it('records old and new status on each transition', function () {
    $application = Application::factory()->create();
    $this->workflow->accept($application, $this->direction);

    $log = $application->activities()->where('event', 'accepted')->sole();

    expect(ActivityPresenter::changes($log))->toBe([
        ['field' => 'Statut', 'old' => 'En attente', 'new' => 'Acceptée'],
    ]);
});

it('logs model changes with old and new values', function () {
    $this->job->update(['positions_count' => 4, 'title' => 'Lead dev']);

    $log = Activity::where('log_name', 'job_post')->where('event', 'updated')->latest('id')->first();

    expect($log->description)->toBe('Offre modifié(e)')
        ->and($log->properties['old']['positions_count'])->toBe(1)
        ->and($log->properties['attributes']['positions_count'])->toBe(4);
});

it('logs the automatic closing of a job post', function () {
    runFullWorkflow($this);

    expect(Activity::where('log_name', 'job_post')->where('event', 'closed')->exists())->toBeTrue();
});

it('logs role changes made by the DRH', function () {
    $user = User::factory()->member()->create();

    Livewire::actingAs($this->hr)
        ->test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['role_names' => [Role::Member->value, Role::SectorManager->value]])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($user->fresh()->hasRole(Role::SectorManager->value))->toBeTrue();

    $log = Activity::where('event', 'roles_changed')->sole();
    expect($log->description)->toBe('Rôles modifiés : Membre → Membre, Responsable de secteur')
        ->and($log->causer_id)->toBe($this->hr->id);
});

it('does not let the DRH grant the Admin role', function () {
    $user = User::factory()->member()->create();

    Livewire::actingAs($this->hr)
        ->test(EditUser::class, ['record' => $user->getRouteKey()])
        ->fillForm(['role_names' => [Role::Member->value, Role::Admin->value]])
        ->call('save');

    expect($user->fresh()->hasRole(Role::Admin->value))->toBeFalse();
});

it('opens the global journal to the DRH and admins only', function () {
    $this->actingAs($this->hr)->get(Journal::getUrl())->assertOk();
    $this->actingAs(User::factory()->admin()->create())->get(Journal::getUrl())->assertOk();
    $this->actingAs($this->direction)->get(Journal::getUrl())->assertForbidden();
    $this->actingAs($this->manager)->get(Journal::getUrl())->assertForbidden();
});

it('filters the journal by user, action type and period', function () {
    runFullWorkflow($this);
    $candidateLogs = Activity::where('causer_id', $this->candidate->id)->get();
    $hrLogs = Activity::where('causer_id', $this->hr->id)->get();

    Livewire::actingAs($this->hr)
        ->test(Journal::class)
        ->filterTable('causer_id', $this->candidate->id)
        ->assertCanSeeTableRecords($candidateLogs)
        ->assertCanNotSeeTableRecords($hrLogs);

    Livewire::actingAs($this->hr)
        ->test(Journal::class)
        ->filterTable('event', ['hired'])
        ->assertCountTableRecords(1);

    Livewire::actingAs($this->hr)
        ->test(Journal::class)
        ->filterTable('period', ['from' => now()->addDay()->toDateString()])
        ->assertCountTableRecords(0);
});

it('shows the candidate a simplified timeline without opinions', function () {
    $application = runFullWorkflow($this);

    $texts = $application->candidateTimeline()->map(fn (Activity $a) => $a->getExtraProperty('candidate'))->all();

    expect($texts)->toHaveCount(8)
        ->and(implode(' ', $texts))->not->toContain('avis')
        ->and($texts[0])->toBe('Candidature envoyée')
        ->and(end($texts))->toBe('Recrutement validé');

    $this->actingAs($this->candidate)
        ->get(route('applications.show', $application))
        ->assertSee('Historique de ma candidature')
        ->assertDontSee('Dossier solide')
        ->assertDontSee('Premier avis');
});

it('renders the application timeline in the back-office', function () {
    $application = runFullWorkflow($this);

    $this->actingAs($this->hr)
        ->get(ApplicationResource::getUrl('view', ['record' => $application]))
        ->assertOk()
        ->assertSee('Historique')
        ->assertSee('Recrutement validé par le DRH')
        ->assertSee('refusé par le candidat — motif : Indisponible');
});

it('restricts user management to the DRH', function () {
    $this->actingAs($this->hr)->get(UserResource::getUrl())->assertOk();
    $this->actingAs($this->direction)->get(UserResource::getUrl())->assertForbidden();
});
