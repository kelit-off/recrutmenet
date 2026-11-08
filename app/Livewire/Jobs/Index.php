<?php

namespace App\Livewire\Jobs;

use App\Models\JobPost;
use App\Models\Sector;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Postes ouverts')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'secteur', history: true)]
    public ?int $sector = null;

    public function selectSector(?int $sector): void
    {
        $this->sector = $sector;
        $this->resetPage();
    }

    public function render(): View
    {
        $jobs = JobPost::query()
            ->open()
            ->with('sector')
            ->when($this->sector, fn ($q) => $q->where('sector_id', $this->sector))
            ->orderByRaw('closes_at IS NULL, closes_at')
            ->latest('id')
            ->paginate(12);

        $sectors = Sector::query()
            ->whereHas('jobPosts', fn ($q) => $q->open())
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('livewire.jobs.index', compact('jobs', 'sectors'));
    }
}
