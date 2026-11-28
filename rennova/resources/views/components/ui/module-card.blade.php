@props([
    'titulo',
    'descripcion' => null,
    'icono',
    'href',
    'accion' => 'Gestionar',
])

<x-ui.card {{ $attributes->merge(['class' => 'flex flex-col p-5']) }}>
    <div class="mb-3 flex items-center gap-3">
        <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-pino-suave text-pino">
            <x-dynamic-component component="flux::icon.{{ $icono }}" class="size-5" />
        </span>
        <h2 class="type-section-title min-w-0 truncate">{{ $titulo }}</h2>
    </div>

    @if ($descripcion)
        <p class="type-support mb-4">{{ $descripcion }}</p>
    @endif

    <a href="{{ $href }}" class="btn-primary mt-auto w-full">{{ $accion }}</a>
</x-ui.card>
