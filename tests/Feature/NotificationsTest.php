<?php

use App\Enums\OpinionValue;
use App\Models\Application;
use App\Models\JobPost;
use App\Models\Sector;
use App\Models\User;
use App\Notifications\ApplicationAccepted;
use App\Notifications\ApplicationRejected;
use App\Services\ApplicationWorkflow;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

const HR_HOOK = 'https://discord.test/api/webhooks/hr';
const DIRECTION_HOOK = 'https://discord.test/api/webhooks/direction';
const SECTORS_HOOK = 'https://discord.test/api/webhooks/sectors';

beforeEach(function () {
    config([
        'services.discord.webhooks.hr' => HR_HOOK,
        'services.discord.webhooks.direction' => DIRECTION_HOOK,
        'services.discord.webhooks.sectors' => SECTORS_HOOK,
        'services.discord.webhooks.candidates' => null,
    ]);
    Http::fake();

    $this->workflow = app(ApplicationWorkflow::class);
    $this->direction = User::factory()->direction()->create();
});

function sentTo(string $url): int
{
    return collect(Http::recorded())->filter(fn ($pair) => $pair[0]->url() === $url)->count();
}

it('notifies the sector, the direction and the DRH of a new application', function () {
    $job = JobPost::factory()->create();

    $this->workflow->submit(User::factory()->member()->create(), $job, [
        'motivation' => 'Motivation', 'experience' => 'Expérience', 'availability' => 'Dispo',
    ]);

    expect(sentTo(SECTORS_HOOK))->toBe(1)
        ->and(sentTo(DIRECTION_HOOK))->toBe(1)
        ->and(sentTo(HR_HOOK))->toBe(1);

    Http::assertSent(fn (Request $request) => $request->url() === HR_HOOK
        && $request['embeds'][0]['title'] === 'Nouvelle candidature'
        && collect($request['embeds'][0]['fields'])->pluck('name')->contains('Candidat'));
});

it('prefers the sector webhook over the global one', function () {
    $sector = Sector::factory()->create(['discord_webhook_url' => 'https://discord.test/api/webhooks/dev']);

    $this->workflow->submit(User::factory()->member()->create(), JobPost::factory()->for($sector)->create(), [
        'motivation' => 'M', 'experience' => 'E', 'availability' => 'D',
    ]);

    expect(sentTo('https://discord.test/api/webhooks/dev'))->toBe(1)
        ->and(sentTo(SECTORS_HOOK))->toBe(0);
});

it('copies every triage notification to the DRH webhook', function () {
    $manager = User::factory()->sectorManager()->create();
    $application = Application::factory()->create();
    $application->jobPost->sector->update(['manager_id' => $manager->id]);

    $this->workflow->giveFirstOpinion($application, $manager, OpinionValue::Positive, 'OK');
    $this->workflow->accept($application->fresh(), $this->direction);

    $rejected = Application::factory()->create();
    $this->workflow->reject($rejected, $this->direction, 'Stack trop éloignée');

    expect(sentTo(HR_HOOK))->toBe(3);
    Http::assertSent(fn (Request $request) => $request->url() === HR_HOOK
        && (collect($request['embeds'][0]['fields'])->firstWhere('name', 'Motif')['value'] ?? null) === 'Stack trop éloignée');
});

it('sends a single message when the DRH and direction share a webhook', function () {
    config(['services.discord.webhooks.direction' => HR_HOOK]);
    $manager = User::factory()->sectorManager()->create();
    $application = Application::factory()->create();
    $application->jobPost->sector->update(['manager_id' => $manager->id]);

    $this->workflow->giveFirstOpinion($application, $manager, OpinionValue::Positive, 'OK');

    expect(sentTo(HR_HOOK))->toBe(1);
});

it('notifies the candidate in-app with the reason', function () {
    $application = Application::factory()->create();

    $this->workflow->reject($application, $this->direction, 'Poste pourvu en interne');

    $notification = $application->user->notifications()->sole();
    expect($notification->type)->toBe(ApplicationRejected::class)
        ->and($notification->data['body'])->toContain('Poste pourvu en interne')
        ->and($notification->data['url'])->toBe(route('applications.show', $application));
});

it('mentions the candidate on the candidates channel when configured', function () {
    config(['services.discord.webhooks.candidates' => 'https://discord.test/api/webhooks/candidats']);
    $application = Application::factory()->create();

    $this->workflow->accept($application, $this->direction);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://discord.test/api/webhooks/candidats'
        && $request['content'] === '<@'.$application->user->discord_id.'> '.(new ApplicationAccepted($application))->candidateMessage()
        && $request['allowed_mentions']['users'] === [$application->user->discord_id]);
});

it('logs a warning and does not fail when a webhook is missing', function () {
    config(['services.discord.webhooks.hr' => null, 'services.discord.webhooks.direction' => null]);
    Log::spy();
    $application = Application::factory()->create();

    $this->workflow->accept($application, $this->direction);

    Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => str_contains($message, 'Webhook Discord non configuré') && $context['audience'] === 'hr');
    Http::assertNothingSent();
});
