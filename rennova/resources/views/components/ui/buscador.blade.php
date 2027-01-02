@props([
    'busqueda',
    'resultados' => [],
    'modelo' => null,
    'accion' => null,
    'modo' => 'campo',
    'etiqueta' => '',
    'placeholder' => 'Buscar...',
    'limpiar' => false,
])

{{-- Buscador con resultados del servidor: no lista todo el catálogo, filtra
     al escribir (>= 2 letras) y devuelve como mucho unos pocos resultados.
     Ver gestion-stock para el flujo completo. --}}
<div
    x-data="{
        abierto: false,
        elegir(valor) {
            @if ($accion)
                $wire.{{ $accion }}(valor);
            @else
                $wire.set('{{ $modelo }}', valor);
                $wire.set('{{ $busqueda }}', '');
            @endif
            this.abierto = false;
        },
        quitar() {
            @if ($accion)
                $wire.{{ $accion }}('');
            @else
                $wire.set('{{ $modelo }}', '');
            @endif
        }
    }"
    x-on:click.away="abierto = false"
    x-on:keydown.escape.window="abierto = false"
    class="relative"
>
    @if ($modo === 'campo')
        <div class="flex items-center gap-1 rounded-sm border border-arena bg-white focus-within:border-pino">
            <button
                type="button"
                x-on:click="abierto = ! abierto; if (abierto) { $nextTick(() => $refs.buscar?.focus()) }"
                class="form-input flex w-full items-center justify-between gap-2 border-0 text-left shadow-none"
            >
                <span class="truncate {{ $etiqueta !== '' ? 'text-tinta' : 'text-arena-oscura' }}">
                    {{ $etiqueta !== '' ? $etiqueta : $placeholder }}
                </span>
                <flux:icon.chevron-down class="size-4 shrink-0 text-tinta-suave" />
            </button>
            @if ($limpiar && $etiqueta !== '')
                <button type="button" x-on:click="quitar()" class="shrink-0 pr-2 text-tinta-suave hover:text-tinta" title="Quitar">
                    <flux:icon.x-mark class="size-4" />
                </button>
            @endif
        </div>
    @else
        <input
            x-ref="buscar"
            autocomplete="off"
            type="text"
            class="form-input"
            placeholder="{{ $placeholder }}"
            wire:model.live.debounce.300ms="{{ $busqueda }}"
            x-on:focus="abierto = true"
        >
    @endif

    @if ($modo === 'campo' || count($resultados) > 0)
        <div
            x-show="abierto"
            x-cloak
            x-transition.opacity.duration.120ms
            class="absolute z-40 mt-1 w-full overflow-hidden rounded-sm border border-arena bg-white shadow-xl"
        >
            @if ($modo === 'campo')
                <div class="border-b border-arena p-2">
                    <input
                        x-ref="buscar"
                        autocomplete="off"
                        type="text"
                        placeholder="Buscar..."
                        class="form-input"
                        wire:model.live.debounce.300ms="{{ $busqueda }}"
                        x-on:click.stop
                    >
                </div>
            @endif

            @if (count($resultados) > 0)
                <div class="max-h-56 overflow-y-auto p-1">
                    @foreach ($resultados as $opcion)
                        <button
                            type="button"
                            wire:key="opcion-{{ $busqueda }}-{{ $loop->index }}"
                            x-on:click="elegir('{{ $opcion['value'] }}')"
                            class="flex w-full items-start justify-between gap-2 rounded-sm px-2 py-1.5 text-left text-sm text-tinta transition-colors hover:bg-corteza-suave"
                        >
                            <span>
                                {{ $opcion['label'] }}
                                @if (! empty($opcion['detalle']))
                                    <span class="block text-xs text-tinta-suave">{{ $opcion['detalle'] }}</span>
                                @endif
                            </span>
                        </button>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
</div>
