{{-- Pastille colorée : mêmes couleurs que les maquettes, nommées comme les couleurs Filament. --}}
@props(['color' => 'gray'])
<span {{ $attributes->class(['pill', match ($color) {
    'success' => 'bg-[#dcfce7] text-[#166534]',
    'warning' => 'bg-[#fef3c7] text-[#92400e]',
    'danger' => 'bg-[#fee2e2] text-[#991b1b]',
    'info' => 'bg-[#dbeafe] text-[#1e40af]',
    'primary' => 'bg-[#e0e7ff] text-[#3730a3]',
    'accent' => 'bg-accent-soft text-accent-ink',
    default => 'bg-[#f2f4f7] text-body',
}]) }}>{{ $slot }}</span>
