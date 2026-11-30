<div class="page-shell">
    <x-ui.page-header title="Tipos de Maquinaria" icon="cog-6-tooth" description="Tipos que agrupan la flota de maquinaria.">
        <x-slot:actions>
            @canany(['crear-tipos-maquinaria', 'editar-tipos-maquinaria'])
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
                            <th>Capacidad</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($tipos as $tipo)
                            <tr wire:key="row-{{ $tipo->id_tipo_maquinaria }}">
                                <td><x-ui.badge variant="neutral">{{ $tipo->id_tipo_maquinaria }}</x-ui.badge></td>
                                <td class="font-medium text-tinta">{{ $tipo->nombre }}</td>
                                <td>
                                    @if($tipo->categoria)
                                        <x-ui.badge variant="info">{{ \App\Enums\CapacidadCuadrilla::etiqueta($tipo->categoria) }}</x-ui.badge>
                                    @else
                                        <x-ui.badge variant="neutral">Sin definir</x-ui.badge>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <div class="flex gap-1 justify-end">
                                        @can('editar-tipos-maquinaria')
                                            <x-ui.button size="sm" variant="secondary" icon="pencil-square" wire:click="editar({{ $tipo->id_tipo_maquinaria }})" title="Editar" />
                                        @endcan
                                        @can('eliminar-tipos-maquinaria')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$tipo->id_tipo_maquinaria]"
                                                mensaje="¿Eliminar el tipo de maquinaria «{{ $tipo->nombre }}»?"
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="3" message="No hay tipos registrados." icon="cog-6-tooth" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $tipos->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-tipos-maquinaria', 'editar-tipos-maquinaria'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$tipo_id ? 'Editar tipo' : 'Nuevo tipo'"
            :icon="$tipo_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div>
                    <label for="nombre" class="mb-1.5 block text-sm font-semibold text-tinta">Nombre del Tipo <span class="text-tierra">*</span></label>
                    <input autocomplete="off" type="text" id="nombre" wire:model="nombre"
                        class="form-input @error('nombre') border-tierra bg-tierra-suave @enderror"
                        placeholder="Ej: Cosechadora, Tractor...">
                    @error('nombre') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                </div>

                <div class="mt-4">
                    <label for="categoria" class="mb-1.5 block text-sm font-semibold text-tinta">Capacidad en la cuadrilla</label>
                    <select id="categoria" wire:model="categoria"
                        class="form-input @error('categoria') border-tierra bg-tierra-suave @enderror">
                        <option value="">Sin definir</option>
                        @foreach (\App\Enums\CapacidadCuadrilla::valuesMaquina() as $valor)
                            <option value="{{ $valor }}">{{ \App\Enums\CapacidadCuadrilla::etiqueta($valor) }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-tinta-suave">Define qué aporta esta máquina a la cuadrilla (no depende del nombre). Otra: la máquina no entra en ninguna cuadrilla (topadora, motoniveladora).</p>
                    @error('categoria') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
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
