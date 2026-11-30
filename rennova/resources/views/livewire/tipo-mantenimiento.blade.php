<div class="page-shell">
    <x-ui.page-header title="Tipos de Mantenimiento" icon="wrench" description="Tipos que clasifican las órdenes de mantenimiento.">
        <x-slot:actions>
            @canany(['crear-tipos-mantenimiento', 'editar-tipos-mantenimiento'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nuevo tipo
                </x-ui.button>
            @endcanany
        </x-slot:actions>
    </x-ui.page-header>

    @if (session()->has('message'))
        <x-ui.alert variant="success" class="mb-6">
            {{ session('message') }}
        </x-ui.alert>
    @endif

    <x-ui.card>
        <div class="p-4">
            <div class="mb-4 flex items-center gap-2 rounded-sm border border-arena bg-white px-3 py-2">
                <flux:icon.magnifying-glass class="size-4 shrink-0 text-tinta-suave" />
                <input autocomplete="off" type="text" wire:model.live.debounce.400ms="busqueda" placeholder="Buscar por nombre..."
                    class="flex-1 border-0 bg-transparent text-sm text-tinta placeholder:text-tinta-suave focus:ring-0 focus:outline-none">
            </div>

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombre</th>
                            <th>Comportamiento</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($tipos as $tipo)
                            <tr wire:key="row-{{ $tipo->id_tipo_mantenimiento }}">
                                <td><x-ui.badge variant="neutral">{{ $tipo->id_tipo_mantenimiento }}</x-ui.badge></td>
                                <td class="font-medium text-tinta">{{ $tipo->nombre }}</td>
                                <td>
                                    <x-ui.badge variant="{{ $tipo->comportamiento?->variant() ?? 'neutral' }}">
                                        {{ $tipo->comportamiento?->label() ?? '—' }}
                                    </x-ui.badge>
                                </td>
                                <td class="text-right">
                                    <div class="flex gap-1 justify-end">
                                        @can('editar-tipos-mantenimiento')
                                            <x-ui.button size="sm" variant="secondary" icon="pencil-square" wire:click="editar({{ $tipo->id_tipo_mantenimiento }})" title="Editar" />
                                        @endcan
                                        @can('eliminar-tipos-mantenimiento')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$tipo->id_tipo_mantenimiento]"
                                                mensaje="¿Dar de baja el tipo de mantenimiento «{{ $tipo->nombre }}»?"
                                                etiqueta="Dar de baja"
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="4" message="No hay tipos registrados." icon="wrench" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $tipos->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-tipos-mantenimiento', 'editar-tipos-mantenimiento'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$tipo_id ? 'Editar tipo' : 'Nuevo tipo'"
            :icon="$tipo_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div class="grid grid-cols-1 gap-4">
                    <div>
                        <label for="nombre" class="mb-1.5 block text-sm font-semibold text-tinta">Nombre del Tipo <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" id="nombre" wire:model="nombre"
                            class="form-input @error('nombre') border-tierra bg-tierra-suave @enderror"
                            placeholder="Ej: Service 500 hs, Cambio de aceite">
                        @error('nombre') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="comportamiento" class="mb-1.5 block text-sm font-semibold text-tinta">Comportamiento <span class="text-tierra">*</span></label>
                        <select id="comportamiento" wire:model.live="comportamiento"
                            class="form-input @error('comportamiento') border-tierra bg-tierra-suave @enderror">
                            @foreach (\App\Enums\ComportamientoMantenimiento::cases() as $opcion)
                                <option value="{{ $opcion->value }}">{{ $opcion->label() }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-tinta-suave">
                            {{ \App\Enums\ComportamientoMantenimiento::tryFrom((string) $comportamiento)?->descripcion() }}
                        </p>
                        @error('comportamiento') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $tipo_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
