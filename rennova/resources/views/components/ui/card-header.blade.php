@props([
    'title' => null,
    'description' => null,
    'icon' => null,
    'tone' => 'default',
])

@php
    $toneClasses = match ($tone) {
        'primary' => 'border-pino bg-pino text-white',
        'warning' => 'border-resina/20 bg-resina-suave',
        'success' => 'border-musgo/20 bg-musgo-suave',
        'danger' => 'border-tierra/20 bg-tierra-suave',
        default => 'border-arena bg-corteza-suave',
    };

    $titleClasses = match ($tone) {
        'primary' => 'text-white',
        'warning' => 'text-resina',
        'success' => 'text-musgo',
        'danger' => 'text-tierra',
        default => '',
    };
@endphp

<div {{ $attributes->merge(['class' => "flex items-center justify-between gap-3 border-b px-4 py-3 {$toneClasses}"]) }}>
    <div class="min-w-0">
        <h2 class="type-card-title flex items-center gap-2 {{ $titleClasses }}">
            @if ($icon)
                <x-dynamic-component component="flux::icon.{{ $icon }}" class="size-4 shrink-0" />
            @endif
            <span class="truncate">{{ $title ?? $slot }}</span>
        </h2>

        @if ($description)
            <p class="mt-0.5 text-xs text-tinta-suave">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="flex shrink-0 items-center gap-2">
            {{ $actions }}
        </div>
    @endisset
</div>
