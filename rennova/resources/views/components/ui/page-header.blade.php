@props([
    'title',
    'description' => null,
    'icon' => null,
])

<header {{ $attributes->merge(['class' => 'mb-6 flex flex-wrap items-start justify-between gap-x-4 gap-y-3']) }}>
    <div class="min-w-0">
        <h1 class="type-page-title flex items-center gap-2">
            @if ($icon)
                <x-dynamic-component component="flux::icon.{{ $icon }}" class="size-6 shrink-0 text-pino" />
            @endif
            <span class="truncate">{{ $title }}</span>

            @isset($badge)
                <span class="shrink-0">{{ $badge }}</span>
            @endisset
        </h1>

        @if ($description)
            <p class="type-page-subtitle mt-1">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="flex shrink-0 flex-wrap items-center gap-2">
            {{ $actions }}
        </div>
    @endisset
</header>
