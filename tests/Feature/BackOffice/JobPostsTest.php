<?php

use App\Enums\JobPostStatus;
use App\Filament\Resources\JobPostResource;
use App\Filament\Resources\JobPostResource\Pages\CreateJobPost;
use App\Filament\Resources\JobPostResource\Pages\EditJobPost;
use App\Filament\Resources\JobPostResource\Pages\ListJobPosts;
use App\Filament\Resources\SectorResource;
use App\Models\JobPost;
use App\Models\Sector;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->direction = User::factory()->direction()->create();
});

it('lets the direction manage job posts and sectors', function () {
    $this->actingAs($this->direction);

    $this->get(JobPostResource::getUrl('index'))->assertOk();
    $this->get(SectorResource::getUrl('index'))->assertOk();
});

it('forbids job posts and sectors to sector managers', function () {
    $this->actingAs(User::factory()->sectorManager()->create());

    $this->get(JobPostResource::getUrl('index'))->assertForbidden();
    $this->get(SectorResource::getUrl('index'))->assertForbidden();
});

it('creates a job post with its author', function () {
    $sector = Sector::factory()->create(['name' => 'Plateforme & Cloud']);

    Livewire::actingAs($this->direction)
        ->test(CreateJobPost::class)
        ->fillForm([
            'title' => 'Ingénieur·e DevOps',
            'slug' => 'ingenieur-devops',
            'sector_id' => $sector->id,
            'description' => 'Kubernetes, Terraform, GitLab CI.',
            'positions_count' => 2,
            'status' => JobPostStatus::Open->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $job = JobPost::sole();
    expect($job->created_by)->toBe($this->direction->id)
        ->and($job->status)->toBe(JobPostStatus::Open);
});

it('duplicates a job post as a draft', function () {
    $job = JobPost::factory()->create(['title' => 'Développeur·se Frontend Vue']);

    Livewire::actingAs($this->direction)
        ->test(EditJobPost::class, ['record' => $job->getRouteKey()])
        ->callAction('duplicate');

    $copy = JobPost::whereKeyNot($job->id)->sole();
    expect($copy->title)->toBe('Développeur·se Frontend Vue (copie)')
        ->and($copy->status)->toBe(JobPostStatus::Draft)
        ->and($copy->slug)->not->toBe($job->slug);
});

it('soft deletes and restores a job post', function () {
    $job = JobPost::factory()->create();

    Livewire::actingAs($this->direction)
        ->test(ListJobPosts::class)
        ->callTableAction('delete', $job);

    expect($job->fresh()->trashed())->toBeTrue();

    Livewire::actingAs($this->direction)
        ->test(ListJobPosts::class)
        ->filterTable('trashed', false)
        ->callTableAction('restore', $job->fresh());

    expect($job->fresh()->trashed())->toBeFalse();
});

it('renders the job post and sector forms', function () {
    $this->actingAs($this->direction);
    $job = JobPost::factory()->create();

    $this->get(JobPostResource::getUrl('create'))->assertOk();
    $this->get(JobPostResource::getUrl('edit', ['record' => $job]))->assertOk();
    $this->get(SectorResource::getUrl('create'))->assertOk();
    $this->get(SectorResource::getUrl('edit', ['record' => $job->sector]))->assertOk();
});
