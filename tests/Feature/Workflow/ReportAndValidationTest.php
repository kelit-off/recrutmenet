<?php

use App\Enums\ApplicationStatus;
use App\Enums\JobPostStatus;
use App\Enums\OpinionType;
use App\Enums\OpinionValue;
use App\Exceptions\WorkflowException;
use App\Filament\Resources\ApplicationResource;
use App\Filament\Resources\ApplicationResource\Pages\ManageInterview;
use App\Filament\Resources\ApplicationResource\Pages\ViewApplication;
use App\Models\Application;
use App\Models\JobPost;
use App\Models\User;
use App\Services\ApplicationWorkflow;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    Http::fake();
    $this->workflow = app(ApplicationWorkflow::class);

    $this->direction = User::factory()->direction()->create();
    $this->otherDirector = User::factory()->direction()->create();
    $this->hr = User::factory()->hr()->create();
    $this->candidate = User::factory()->member()->create();
    $this->job = JobPost::factory()->create(['positions_count' => 1]);

    $this->application = Application::factory()->for($this->candidate)->for($this->job)->status(ApplicationStatus::Accepted)->create();
    $this->workflow->proposeInterview($this->application, $this->direction, now()->addDay(), 45, 'Discord vocal', [$this->direction->id]);
    $this->workflow->candidateAcceptSlot($this->application->fresh(), $this->candidate);
    $this->application->refresh();
});

function finalize(object $test, string $report = '<p>Questions sur Laravel et Kubernetes : réponses solides.</p>'): void
{
    $test->workflow->finalizeReport($test->application->fresh(), $test->direction, $report);
    $test->application->refresh();
}

it('autosaves the report draft for participants', function () {
    Livewire::actingAs($this->direction)
        ->test(ManageInterview::class, ['record' => $this->application->id])
        ->assertSee('Sauvegarde automatique toutes les 10 s')
        ->set('data.report', '<p>14:00 — présentation du poste</p>')
        ->call('autosave')
        ->assertSet('savedReport', '<p>14:00 — présentation du poste</p>');

    expect($this->application->interview->fresh()->report)->toBe('<p>14:00 — présentation du poste</p>')
        ->and($this->application->fresh()->status)->toBe(ApplicationStatus::InterviewConfirmed);
});

it('polls every 10 seconds', function () {
    Livewire::actingAs($this->direction)
        ->test(ManageInterview::class, ['record' => $this->application->id])
        ->assertSeeHtml('wire:poll.10s="autosave"');
});

it('does not let non-participants write the report', function () {
    Livewire::actingAs($this->otherDirector)
        ->test(ManageInterview::class, ['record' => $this->application->id])
        ->set('data.report', '<p>Intrusion</p>')
        ->call('autosave')
        ->assertActionHidden('finalize');

    expect($this->application->interview->fresh()->report)->toBeNull();

    $this->workflow->saveReportDraft($this->application, $this->otherDirector, '<p>Intrusion</p>');
})->throws(AuthorizationException::class);

it('finalizes the report and marks the interview as done', function () {
    Livewire::actingAs($this->direction)
        ->test(ManageInterview::class, ['record' => $this->application->id])
        ->set('data.report', '<p>Très bon échange technique.</p>')
        ->callAction('finalize');

    $application = $this->application->fresh();
    expect($application->status)->toBe(ApplicationStatus::InterviewDone)
        ->and($application->interview->report_finalized_at)->not->toBeNull()
        ->and($application->interview->report)->toBe('<p>Très bon échange technique.</p>');

    expect(fn () => $this->workflow->saveReportDraft($application, $this->direction, 'modif'))->toThrow(AuthorizationException::class);
});

it('refuses to finalize an empty report', function () {
    finalize($this, '<p></p>');
})->throws(WorkflowException::class, 'Le compte-rendu est vide.');

it('collects interview opinions from participants only', function () {
    $this->workflow->giveInterviewOpinion($this->application, $this->direction, OpinionValue::Positive, 'Solide en architecture.');

    expect($this->application->opinions()->where('type', OpinionType::Interview)->count())->toBe(1);

    $this->workflow->giveInterviewOpinion($this->application, $this->otherDirector, OpinionValue::Negative, 'Pas présent');
})->throws(AuthorizationException::class);

it('lets only the DRH validate, after giving an opinion', function () {
    finalize($this);

    expect(fn () => $this->workflow->validateRecruitment($this->application, $this->direction, true))
        ->toThrow(AuthorizationException::class);

    expect(fn () => $this->workflow->validateRecruitment($this->application, $this->hr, true))
        ->toThrow(AuthorizationException::class);

    $this->workflow->giveHrOpinion($this->application, $this->hr, OpinionValue::Positive, 'Compte-rendu et avis concordants.');
    $this->workflow->validateRecruitment($this->application->fresh(), $this->hr, true);

    expect($this->application->fresh())
        ->status->toBe(ApplicationStatus::Hired)
        ->validated_by->toBe($this->hr->id);
});

it('cannot validate before the interview is done', function () {
    $this->workflow->giveHrOpinion($this->application, $this->hr, OpinionValue::Positive, 'Trop tôt');
})->throws(AuthorizationException::class);

it('decrements positions and closes the job post at zero', function () {
    finalize($this);
    $this->workflow->giveHrOpinion($this->application, $this->hr, OpinionValue::Positive, 'OK');
    $this->workflow->validateRecruitment($this->application->fresh(), $this->hr, true);

    expect($this->job->fresh())
        ->positions_count->toBe(0)
        ->status->toBe(JobPostStatus::Closed);
});

it('keeps the job post open while positions remain', function () {
    $this->job->update(['positions_count' => 3]);
    finalize($this);
    $this->workflow->giveHrOpinion($this->application, $this->hr, OpinionValue::Positive, 'OK');
    $this->workflow->validateRecruitment($this->application->fresh(), $this->hr, true);

    expect($this->job->fresh())
        ->positions_count->toBe(2)
        ->status->toBe(JobPostStatus::Open);
});

it('does not consume a position when the candidate is not retained', function () {
    finalize($this);
    $this->workflow->giveHrOpinion($this->application, $this->hr, OpinionValue::Negative, 'Manque d’autonomie');
    $this->workflow->validateRecruitment($this->application->fresh(), $this->hr, false);

    expect($this->application->fresh()->status)->toBe(ApplicationStatus::NotRetained)
        ->and($this->job->fresh()->positions_count)->toBe(1);
});

it('validates from the application page', function () {
    finalize($this);

    Livewire::actingAs($this->hr)
        ->test(ViewApplication::class, ['record' => $this->application->getRouteKey()])
        ->assertActionHidden('validate')
        ->callAction('hrOpinion', ['value' => OpinionValue::Positive->value, 'comment' => 'Recrutement recommandé'])
        ->assertActionVisible('validate')
        ->callAction('validate', ['decision' => 'hired']);

    expect($this->application->fresh()->status)->toBe(ApplicationStatus::Hired);
});

it('never shows the report or opinions to the candidate', function () {
    finalize($this, '<p>REMARQUE-CONFIDENTIELLE</p>');
    $this->workflow->giveInterviewOpinion($this->application, $this->direction, OpinionValue::Reserved, 'AVIS-CONFIDENTIEL');

    $this->actingAs($this->candidate)
        ->get(route('applications.show', $this->application))
        ->assertOk()
        ->assertSee('Entretien réalisé')
        ->assertDontSee('REMARQUE-CONFIDENTIELLE')
        ->assertDontSee('AVIS-CONFIDENTIEL')
        ->assertDontSee('Avis d\'entretien');

    $this->actingAs($this->candidate)->get(ApplicationResource::getUrl('view', ['record' => $this->application]))->assertForbidden();
    $this->actingAs($this->candidate)->get(ApplicationResource::getUrl('interview', ['record' => $this->application]))->assertForbidden();
});

it('shows the report and every opinion to the DRH', function () {
    finalize($this, '<p>Live coding réussi</p>');
    $this->workflow->giveInterviewOpinion($this->application, $this->direction, OpinionValue::Positive, 'Très à l’aise');

    $this->actingAs($this->hr)
        ->get(ApplicationResource::getUrl('view', ['record' => $this->application]))
        ->assertOk()
        ->assertSee('Live coding réussi')
        ->assertSee('Très à l’aise')
        ->assertSee('Validation finale');
});
