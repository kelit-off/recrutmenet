{{-- Frise d'avancement côté candidat (maquette « Mes candidatures »). --}}
@props(['status'])
@php
    $steps = ['Candidature envoyée', 'Dossier étudié', 'Entretien planifié', 'Entretien réalisé', 'Décision'];
    $current = $status->candidateStep();
    $stopped = in_array($status, [\App\Enums\ApplicationStatus::Rejected, \App\Enums\ApplicationStatus::Withdrawn, \App\Enums\ApplicationStatus::NotRetained], true);
@endphp
<ol class="flex overflow-x-auto" aria-label="Avancement">
    @foreach ($steps as $i => $label)
        @php
            $n = $i + 1;
            $done = $n < $current || ($n === $current && $n === 5);
            $isCurrent = $n === $current;
        @endphp
        <li class="flex min-w-[120px] flex-1 flex-col gap-2" @if ($isCurrent) aria-current="step" @endif>
            <span @class([
                'mr-1.5 h-1.5 rounded-full',
                'bg-red-500' => $isCurrent && $stopped,
                'bg-accent' => ! ($isCurrent && $stopped) && ($done || $isCurrent),
                'bg-line' => ! $done && ! $isCurrent,
            ])></span>
            <span @class(['text-xs', 'font-semibold text-ink' => $isCurrent, 'text-muted' => ! $isCurrent])>{{ $label }}</span>
        </li>
    @endforeach
</ol>
