@props([
    'show' => true,
    'title' => null,
    'icon' => null,
    'tone' => 'primary',
    'size' => 'md',
])

@php
    $sizeClasses = match ($size) {
        'sm' => 'max-w-md',
        'lg' => 'max-w-4xl',
        'xl' => 'max-w-6xl',
        default => 'max-w-2xl',
    };
@endphp

@if ($show)
    <div {{ $attributes->merge(['class' => 'fixed inset-0 z-[2050] flex items-center justify-center bg-tinta/60 p-4']) }}>
        <div class="flex max-h-[90vh] w-full flex-col overflow-hidden rounded-sm border border-arena bg-white shadow-xl {{ $sizeClasses }}">
            <x-ui.card-header :title="$title" :icon="$icon" :tone="$tone">
                @isset($actions)
                    <x-slot:actions>{{ $actions }}</x-slot:actions>
                @endisset
            </x-ui.card-header>

            <div class="flex-1 overflow-y-auto p-5">
                {{ $slot }}
            </div>

            @isset($footer)
                <div class="flex items-center justify-end gap-2 border-t border-arena bg-corteza-suave px-4 py-3">
                    {{ $footer }}
                </div>
            @endisset
        </div>
    </div>
@endif
