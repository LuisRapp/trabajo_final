@props([
    'title' => null,
    'icon' => null,
    'tone' => 'default',
])

@php
    $toneClasses = match ($tone) {
        'primary' => 'bg-pino text-white',
        default => 'bg-corteza-suave',
    };

    $titleClasses = $tone === 'primary' ? 'text-white' : '';
@endphp

<div {{ $attributes->merge(['class' => "flex items-center justify-between gap-3 border-b border-arena px-4 py-3 {$toneClasses}"]) }}>
    <h2 class="type-card-title flex min-w-0 items-center gap-2 {{ $titleClasses }}">
        @if ($icon)
            <x-dynamic-component component="flux::icon.{{ $icon }}" class="size-4 shrink-0" />
        @endif
        <span class="truncate">{{ $title ?? $slot }}</span>
    </h2>

    @isset($actions)
        <div class="flex shrink-0 items-center gap-2">
            {{ $actions }}
        </div>
    @endisset
</div>
