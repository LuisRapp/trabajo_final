<div class="page-shell">
    <x-ui.page-header
        title="Parámetros de propuestas"
        description="Valores que usa el proceso automático cuando no hay histórico suficiente para estimar una tarea."
        icon="sparkles"
    />

    @if (session()->has('message'))
        <x-ui.alert variant="success" class="mb-4">{{ session('message') }}</x-ui.alert>
    @endif

    @if (session()->has('error'))
        <x-ui.alert variant="danger" class="mb-4" :dismissible="false">{{ session('error') }}</x-ui.alert>
    @endif

    <form autocomplete="off" wire:submit.prevent="guardar" class="space-y-4">
        <x-ui.card class="p-5">
            <div class="mb-4">
                <h2 class="type-card-title">Recursos sugeridos sin histórico</h2>
                <p class="mt-0.5 text-xs text-tinta-suave">
                    Con histórico manda el dato real: si la tarea se hizo a mano, la propuesta no sugiere máquinas.
                    Estos valores solo se usan cuando todavía no hay registros para la tarea y la especie.
                </p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="equipo_sugerido" class="mb-1.5 block text-sm font-semibold text-tinta">Equipo por día (personas)</label>
                    <input autocomplete="off" type="number" id="equipo_sugerido" wire:model="equipo_sugerido" step="1" min="1"
                        class="form-input @error('equipo_sugerido') border-tierra bg-tierra-suave @enderror">
                    <p class="mt-1 text-xs text-tinta-suave">Tamaño de cuadrilla que se propone cuando no hay historial.</p>
                    @error('equipo_sugerido') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="maquinarias_sugeridas" class="mb-1.5 block text-sm font-semibold text-tinta">Máquinas sugeridas</label>
                    <input autocomplete="off" type="number" id="maquinarias_sugeridas" wire:model="maquinarias_sugeridas" step="1" min="0"
                        class="form-input @error('maquinarias_sugeridas') border-tierra bg-tierra-suave @enderror">
                    <p class="mt-1 text-xs text-tinta-suave">Una por tipo (carga, arrastre, corte). Puede ser 0 para tareas manuales.</p>
                    @error('maquinarias_sugeridas') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                </div>
            </div>
        </x-ui.card>

        <x-ui.card class="p-5">
            <div class="mb-4">
                <h2 class="type-card-title">Rendimiento por hectárea</h2>
                <p class="mt-0.5 text-xs text-tinta-suave">
                    Se multiplican por la superficie de la tarea para estimar el total. La duración por hectárea
                    define también en cuántas jornadas se reparte ese trabajo.
                </p>
            </div>
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label for="personas_por_ha" class="mb-1.5 block text-sm font-semibold text-tinta">Persona-día por ha</label>
                    <input autocomplete="off" type="number" id="personas_por_ha" wire:model="personas_por_ha" step="0.01" min="0"
                        class="form-input @error('personas_por_ha') border-tierra bg-tierra-suave @enderror">
                    @error('personas_por_ha') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="maquinarias_por_ha" class="mb-1.5 block text-sm font-semibold text-tinta">Máquina-día por ha</label>
                    <input autocomplete="off" type="number" id="maquinarias_por_ha" wire:model="maquinarias_por_ha" step="0.01" min="0"
                        class="form-input @error('maquinarias_por_ha') border-tierra bg-tierra-suave @enderror">
                    @error('maquinarias_por_ha') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="dias_por_ha" class="mb-1.5 block text-sm font-semibold text-tinta">Días por ha</label>
                    <input autocomplete="off" type="number" id="dias_por_ha" wire:model="dias_por_ha" step="0.01" min="0.01"
                        class="form-input @error('dias_por_ha') border-tierra bg-tierra-suave @enderror">
                    @error('dias_por_ha') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                </div>
            </div>
        </x-ui.card>

        <x-ui.card class="p-5">
            <div class="mb-4">
                <h2 class="type-card-title">Destinatarios de la orden de compra</h2>
                <p class="mt-0.5 text-xs text-tinta-suave">
                    Usuarios que reciben el email con los insumos tildados de una propuesta.
                    Si no marcás ninguno, el aviso va al capataz seleccionado y, si no hay,
                    al administrador configurado en el servidor.
                </p>
            </div>

            @if ($usuarios->isEmpty())
                <p class="text-sm text-tinta-suave">No hay usuarios cargados.</p>
            @else
                <div class="divide-y divide-arena rounded-sm border border-arena">
                    @foreach ($usuarios as $usuario)
                        <label class="flex cursor-pointer items-center gap-3 px-4 py-2.5 hover:bg-corteza-suave/60"
                            wire:key="destinatario-{{ $usuario->id }}">
                            <input autocomplete="off" type="checkbox"
                                class="rounded border-arena text-pino focus:ring-pino/20"
                                wire:model="destinatarios" value="{{ (string) $usuario->id }}">
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-medium text-tinta">{{ $usuario->name }}</span>
                                <span class="block truncate text-xs text-tinta-suave">{{ $usuario->email }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
            @endif

            @error('destinatarios.*') <p class="mt-2 text-xs text-tierra">{{ $message }}</p> @enderror
        </x-ui.card>

        <div class="flex flex-wrap items-center justify-end gap-2">
            <x-ui.confirmador
                accion="restaurar"
                mensaje="¿Restaurar los parámetros de propuestas por defecto?"
                detalle="Se descartan los valores editados."
                titulo="Restaurar parámetros"
                etiqueta="Restaurar"
                texto="Restaurar valores por defecto"
                variante="secondary"
                icono="arrow-uturn-left"
                tituloBoton="Restaurar valores por defecto"
            />
            <x-ui.button type="submit" icon="check">Guardar parámetros</x-ui.button>
        </div>
    </form>
</div>
