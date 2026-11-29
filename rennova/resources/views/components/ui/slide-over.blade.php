@props([
    'show' => false,
    'title' => null,
    'icon' => null,
    'size' => 'md',
    'close',
])

@php
    $sizeClasses = match ($size) {
        'sm' => 'max-w-md',
        'lg' => 'max-w-2xl',
        'xl' => 'max-w-4xl',
        default => 'max-w-xl',
    };
@endphp

@if ($show)
    <div x-data x-on:keydown.escape.window="$wire.{{ $close }}()">
        <div class="fixed inset-0 z-40 bg-tinta/40 backdrop-blur-[1px]" wire:click="{{ $close }}"></div>

        <aside
            role="dialog"
            aria-modal="true"
            aria-label="{{ $title }}"
            {{ $attributes->merge(['class' => "fixed inset-y-0 right-0 z-50 flex w-full flex-col bg-white shadow-2xl {$sizeClasses}"]) }}
        >
            <x-ui.card-header :title="$title" :icon="$icon">
                <x-slot:actions>
                    <button type="button" class="text-tinta-suave transition-colors hover:text-tinta"
                        wire:click="{{ $close }}" aria-label="Cerrar">
                        <flux:icon.x-mark class="size-5" />
                    </button>
                </x-slot:actions>
            </x-ui.card-header>

            <div class="flex-1 overflow-y-auto p-5">
                {{ $slot }}
            </div>

            @isset($footer)
                <div class="flex items-center justify-end gap-2 border-t border-arena bg-corteza-suave px-4 py-3">
                    {{ $footer }}
                </div>
            @endisset
        </aside>
    </div>
@endif
