<?php

use App\Enums\ApplicationStatus;
use App\Enums\OpinionType;
use App\Enums\OpinionValue;
use App\Exceptions\WorkflowException;
use App\Filament\Resources\ApplicationResource;
use App\Filament\Resources\ApplicationResource\Pages\ListApplications;
use App\Filament\Resources\ApplicationResource\Pages\ViewApplication;
use App\Models\Application;
use App\Models\JobPost;
use App\Models\Sector;
use App\Models\User;
use App\Services\ApplicationWorkflow;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    Http::fake();
    $this->workflow = app(ApplicationWorkflow::class);

    $this->sector = Sector::factory()->create(['name' => 'Développement']);
    $this->manager = User::factory()->sectorManager()->create();
    $this->sector->update(['manager_id' => $this->manager->id]);
    $this->direction = User::factory()->direction()->create();

    $this->application = Application::factory()
        ->for(JobPost::factory()->for($this->sector))
        ->create();
});

it('records the first opinion of the sector manager', function () {
    $opinion = $this->workflow->giveFirstOpinion($this->application, $this->manager, OpinionValue::Positive, 'Bon profil Laravel.');

    expect($opinion->type)->toBe(OpinionType::First)
        ->and($this->application->fresh()->status)->toBe(ApplicationStatus::FirstOpinionGiven);
});

it('updates the same first opinion instead of creating a second one', function () {
    $this->workflow->giveFirstOpinion($this->application, $this->manager, OpinionValue::Positive, 'Premier jet');
    $this->workflow->giveFirstOpinion($this->application->fresh(), $this->manager, OpinionValue::Reserved, 'Après relecture');

    expect($this->application->opinions()->count())->toBe(1)
        ->and($this->application->opinions()->first()->value)->toBe(OpinionValue::Reserved);
});

it('forbids the first opinion to a manager of another sector', function () {
    $otherManager = User::factory()->sectorManager()->create();
    Sector::factory()->create(['manager_id' => $otherManager->id]);

    $this->workflow->giveFirstOpinion($this->application, $otherManager, OpinionValue::Positive, 'Hors périmètre');
})->throws(AuthorizationException::class);

it('lets the direction accept an application without first opinion', function () {
    $this->workflow->accept($this->application, $this->direction);

    $application = $this->application->fresh();
    expect($application->status)->toBe(ApplicationStatus::Accepted)
        ->and($application->decided_by)->toBe($this->direction->id)
        ->and($application->decided_at)->not->toBeNull();
});

it('requires a reason to reject', function () {
    $this->workflow->reject($this->application, $this->direction, '   ');
})->throws(WorkflowException::class, 'Le motif du refus est obligatoire.');

it('rejects with a reason', function () {
    $this->workflow->reject($this->application, $this->direction, 'Profil trop junior pour ce poste.');

    expect($this->application->fresh())
        ->status->toBe(ApplicationStatus::Rejected)
        ->rejection_reason->toBe('Profil trop junior pour ce poste.');
});

it('refuses to decide twice', function () {
    $this->workflow->accept($this->application, $this->direction);
    $this->workflow->reject($this->application->fresh(), $this->direction, 'Trop tard');
})->throws(AuthorizationException::class);

it('refuses a transition from the wrong state even when the policy is bypassed', function () {
    $this->application->forceFill(['status' => ApplicationStatus::Hired])->save();

    // Appel direct de la méthode protégée : l'état de départ est vérifié par le service lui-même.
    $transition = (new ReflectionMethod(ApplicationWorkflow::class, 'transition'));
    $transition->invoke($this->workflow, $this->application, ApplicationStatus::Pending, ApplicationStatus::Accepted, $this->direction, 'accepted', 'x');
})->throws(WorkflowException::class);

it('forbids sector managers to decide', function () {
    $this->workflow->accept($this->application, $this->manager);
})->throws(AuthorizationException::class);

describe('back-office', function () {
    it('shows sector managers only the applications of their sector', function () {
        $other = Application::factory()->create();

        Livewire::actingAs($this->manager)
            ->test(ListApplications::class)
            ->assertCanSeeTableRecords([$this->application])
            ->assertCanNotSeeTableRecords([$other]);

        $this->actingAs($this->manager)
            ->get(ApplicationResource::getUrl('view', ['record' => $other]))
            ->assertForbidden();

        $this->actingAs($this->manager)
            ->get(ApplicationResource::getUrl('view', ['record' => $this->application]))
            ->assertOk();
    });

    it('shows the direction every application', function () {
        $other = Application::factory()->create();

        Livewire::actingAs($this->direction)
            ->test(ListApplications::class)
            ->assertCanSeeTableRecords([$this->application, $other]);
    });

    it('forbids the applications list to members', function () {
        $this->actingAs(User::factory()->member()->create())
            ->get(ApplicationResource::getUrl())
            ->assertForbidden();
    });

    it('shows actions according to status and permission', function () {
        Livewire::actingAs($this->manager)
            ->test(ViewApplication::class, ['record' => $this->application->getRouteKey()])
            ->assertActionVisible('firstOpinion')
            ->assertActionHidden('accept')
            ->assertActionHidden('reject');

        Livewire::actingAs($this->direction)
            ->test(ViewApplication::class, ['record' => $this->application->getRouteKey()])
            ->assertActionHidden('firstOpinion')
            ->assertActionVisible('accept')
            ->assertActionVisible('reject');
    });

    it('gives the first opinion from the application page', function () {
        Livewire::actingAs($this->manager)
            ->test(ViewApplication::class, ['record' => $this->application->getRouteKey()])
            ->callAction('firstOpinion', ['value' => OpinionValue::Reserved->value, 'comment' => 'À creuser en entretien'])
            ->assertHasNoActionErrors();

        expect($this->application->fresh()->status)->toBe(ApplicationStatus::FirstOpinionGiven);
    });

    it('requires a reason when rejecting from the application page', function () {
        Livewire::actingAs($this->direction)
            ->test(ViewApplication::class, ['record' => $this->application->getRouteKey()])
            ->callAction('reject', ['reason' => ''])
            ->assertHasActionErrors(['reason' => 'required']);

        expect($this->application->fresh()->status)->toBe(ApplicationStatus::Pending);
    });

    it('accepts from the application page', function () {
        Livewire::actingAs($this->direction)
            ->test(ViewApplication::class, ['record' => $this->application->getRouteKey()])
            ->callAction('accept');

        expect($this->application->fresh()->status)->toBe(ApplicationStatus::Accepted);
    });
});
