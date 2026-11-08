<?php

namespace App\Livewire\Applications;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Mes candidatures')]
class Index extends Component
{
    public function render(): View
    {
        $applications = auth()->user()
            ->applications()
            ->with(['jobPost.sector', 'interview.pendingSlot', 'interview.confirmedSlot'])
            ->latest()
            ->get();

        return view('livewire.applications.index', compact('applications'));
    }
}
