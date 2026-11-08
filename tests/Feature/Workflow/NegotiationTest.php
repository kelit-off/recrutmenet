<?php

use App\Enums\ApplicationStatus;
use App\Enums\SlotSide;
use App\Enums\SlotStatus;
use App\Exceptions\WorkflowException;
use App\Filament\Resources\ApplicationResource;
use App\Filament\Resources\ApplicationResource\Pages\ViewApplication;
use App\Livewire\Applications\Show as CandidateApplication;
use App\Models\Application;
use App\Models\InterviewSlot;
use App\Models\User;
use App\Services\ApplicationWorkflow;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    config(['services.discord.webhooks.hr' => 'https://discord.test/hr', 'services.discord.webhooks.direction' => 'https://discord.test/direction']);
    Http::fake();

    $this->workflow = app(ApplicationWorkflow::class);
    $this->direction = User::factory()->direction()->create(['discord_id' => '111']);
    $this->candidate = User::factory()->member()->create();
    $this->application = Application::factory()->for($this->candidate)->status(ApplicationStatus::Accepted)->create();
});

function propose(object $test, ?CarbonImmutable $at = null): InterviewSlot
{
    return $test->workflow->proposeInterview(
        $test->application,
        $test->direction,
        $at ?? now()->addDays(3)->setTime(14, 0),
        45,
        'Salon vocal #entretiens',
        [$test->direction->id],
    );
}

it('proposes an interview with participants', function () {
    $slot = propose($this);

    $application = $this->application->fresh();
    expect($application->status)->toBe(ApplicationStatus::InterviewProposed)
        ->and($slot->proposed_by_side)->toBe(SlotSide::Direction)
        ->and($slot->status)->toBe(SlotStatus::Pending)
        ->and($application->interview->participants->pluck('id')->all())->toBe([$this->direction->id])
        ->and($application->interview->location_or_link)->toBe('Salon vocal #entretiens');
});

it('refuses a slot in the past', function () {
    propose($this, now()->subHour());
})->throws(WorkflowException::class, 'Le créneau doit être dans le futur.');

it('refuses participants who cannot run interviews', function () {
    $this->workflow->proposeInterview($this->application, $this->direction, now()->addDay(), 45, null, [$this->candidate->id]);
})->throws(WorkflowException::class);

it('requires a reason when the candidate refuses a slot', function () {
    propose($this);

    $this->workflow->candidateRefuseSlot($this->application->fresh(), $this->candidate, '', now()->addDays(4));
})->throws(WorkflowException::class, 'Le motif du refus est obligatoire.');

it('requires a reason when the direction refuses a counter-proposal', function () {
    propose($this);
    $this->workflow->candidateRefuseSlot($this->application->fresh(), $this->candidate, 'Daily à cette heure-là', now()->addDays(4));

    $this->workflow->refuseCounterProposal($this->application->fresh(), $this->direction, ' ', now()->addDays(5));
})->throws(WorkflowException::class, 'Le motif du refus est obligatoire.');

it('negotiates until the interview is confirmed', function () {
    propose($this);

    $this->workflow->candidateRefuseSlot($this->application->fresh(), $this->candidate, 'Je suis en mise en production ce jour-là', now()->addDays(4)->setTime(10, 0));
    expect($this->application->fresh()->status)->toBe(ApplicationStatus::CounterProposed);

    $this->workflow->refuseCounterProposal($this->application->fresh(), $this->direction, 'Salle indisponible', now()->addDays(5)->setTime(16, 30));
    expect($this->application->fresh()->status)->toBe(ApplicationStatus::InterviewProposed);

    $accepted = $this->workflow->candidateAcceptSlot($this->application->fresh(), $this->candidate);

    $application = $this->application->fresh();
    $slots = $application->interview->slots;

    expect($application->status)->toBe(ApplicationStatus::InterviewConfirmed)
        ->and($application->interview->confirmed_slot_id)->toBe($accepted->id)
        ->and($slots->pluck('status')->all())->toBe([SlotStatus::Refused, SlotStatus::Refused, SlotStatus::Accepted])
        ->and($slots->pluck('proposed_by_side')->all())->toBe([SlotSide::Direction, SlotSide::Candidate, SlotSide::Direction])
        ->and($slots[0]->refusal_reason)->toBe('Je suis en mise en production ce jour-là')
        ->and($slots[1]->refusal_reason)->toBe('Salle indisponible');
});

it('lets the direction accept the candidate time', function () {
    propose($this);
    $counter = $this->workflow->candidateRefuseSlot($this->application->fresh(), $this->candidate, 'Indisponible', now()->addDays(6)->setTime(9, 0));

    $this->workflow->acceptCounterProposal($this->application->fresh(), $this->direction);

    expect($this->application->fresh()->status)->toBe(ApplicationStatus::InterviewConfirmed)
        ->and($counter->fresh()->status)->toBe(SlotStatus::Accepted);
});

it('keeps a single pending slot per interview', function () {
    propose($this);

    expect(InterviewSlot::where('status', SlotStatus::Pending)->count())->toBe(1);

    // La proposition suivante n'est possible que depuis « acceptée » : la policy bloque un second créneau.
    propose($this);
})->throws(AuthorizationException::class);

it('logs the refused slot in readable French', function () {
    propose($this, now()->addDays(3)->setTime(14, 0));
    $this->workflow->candidateRefuseSlot($this->application->fresh(), $this->candidate, 'Démo client', now()->addDays(4)->setTime(9, 30));

    $log = $this->application->activities()->where('event', 'counter_proposed')->sole();
    $date = now()->addDays(3)->format('d/m');

    expect($log->description)->toStartWith("Créneau du {$date} à 14h refusé par le candidat — motif : Démo client")
        ->and($log->causer_id)->toBe($this->candidate->id);
});

it('notifies the DRH at every step and mentions participants on confirmation', function () {
    propose($this);
    $this->workflow->candidateRefuseSlot($this->application->fresh(), $this->candidate, 'Indisponible', now()->addDays(4));
    $this->workflow->acceptCounterProposal($this->application->fresh(), $this->direction);

    expect(collect(Http::recorded())->filter(fn ($pair) => $pair[0]->url() === 'https://discord.test/hr'))->toHaveCount(3);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://discord.test/direction'
        && $request['embeds'][0]['title'] === 'Entretien confirmé'
        && $request['content'] === '<@111>');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://discord.test/hr'
        && $request['embeds'][0]['title'] === 'Contre-proposition du candidat'
        && collect($request['embeds'][0]['fields'])->contains(fn ($f) => $f['name'] === 'Motif' && $f['value'] === 'Indisponible'));
});

describe('back-office', function () {
    it('proposes an interview from the application page', function () {
        Livewire::actingAs($this->direction)
            ->test(ViewApplication::class, ['record' => $this->application->getRouteKey()])
            ->assertActionVisible('proposeInterview')
            ->callAction('proposeInterview', [
                'starts_at' => now()->addDays(2)->setTime(11, 0)->format('Y-m-d H:i:s'),
                'duration_minutes' => 60,
                'location_or_link' => 'https://meet.example.com/abc',
                'participants' => [$this->direction->id],
            ])
            ->assertHasNoActionErrors();

        expect($this->application->fresh()->status)->toBe(ApplicationStatus::InterviewProposed);
    });

    it('requires a reason to refuse the candidate time', function () {
        propose($this);
        $this->workflow->candidateRefuseSlot($this->application->fresh(), $this->candidate, 'Indisponible', now()->addDays(4));

        Livewire::actingAs($this->direction)
            ->test(ViewApplication::class, ['record' => $this->application->getRouteKey()])
            ->assertActionVisible('acceptCounterProposal')
            ->callAction('refuseCounterProposal', [
                'reason' => '',
                'starts_at' => now()->addDays(5)->format('Y-m-d H:i:s'),
                'duration_minutes' => 45,
            ])
            ->assertHasActionErrors(['reason' => 'required']);
    });
});

describe('candidate space', function () {
    it('accepts the proposed slot', function () {
        propose($this);

        Livewire::actingAs($this->candidate)
            ->test(CandidateApplication::class, ['application' => $this->application])
            ->assertSee('Accepter ce créneau')
            ->call('acceptSlot')
            ->assertRedirect();

        expect($this->application->fresh()->status)->toBe(ApplicationStatus::InterviewConfirmed);
    });

    it('requires a reason to refuse and propose another time', function () {
        propose($this);

        Livewire::actingAs($this->candidate)
            ->test(CandidateApplication::class, ['application' => $this->application])
            ->set('proposedDate', now()->addDays(5)->toDateString())
            ->set('proposedTime', '10:00')
            ->call('refuseSlot')
            ->assertHasErrors(['refusalReason' => 'required']);

        expect($this->application->fresh()->status)->toBe(ApplicationStatus::InterviewProposed);
    });

    it('refuses and proposes another time', function () {
        propose($this);

        Livewire::actingAs($this->candidate)
            ->test(CandidateApplication::class, ['application' => $this->application])
            ->set('refusalReason', 'Je suis en déplacement chez un client')
            ->set('proposedDate', now()->addDays(5)->toDateString())
            ->set('proposedTime', '10:00')
            ->call('refuseSlot')
            ->assertHasNoErrors();

        $pending = $this->application->fresh()->interview->pendingSlot;
        expect($this->application->fresh()->status)->toBe(ApplicationStatus::CounterProposed)
            ->and($pending->proposed_by_side)->toBe(SlotSide::Candidate)
            ->and($pending->starts_at->format('H:i'))->toBe('10:00');
    });

    it('forbids another member to answer the slot', function () {
        propose($this);

        Livewire::actingAs(User::factory()->member()->create())
            ->test(CandidateApplication::class, ['application' => $this->application])
            ->assertForbidden();
    });
});

it('renders the negotiation on both sides', function () {
    propose($this);
    $this->workflow->candidateRefuseSlot($this->application->fresh(), $this->candidate, 'Rétro de sprint', now()->addDays(4)->setTime(11, 0));

    $this->actingAs($this->direction)
        ->get(ApplicationResource::getUrl('view', ['record' => $this->application]))
        ->assertOk()
        ->assertSee('Entretien — négociation du créneau')
        ->assertSee('Motif du refus : Rétro de sprint')
        ->assertSee('Salon vocal #entretiens');

    $this->actingAs($this->candidate)
        ->get(route('applications.show', $this->application))
        ->assertOk()
        ->assertSee('En attente de la réponse de la direction');
});
