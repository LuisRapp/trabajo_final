<div class="page-shell">
    <x-ui.page-header title="Roles Laborales" icon="briefcase" description="Roles de trabajo con su estado.">
        <x-slot:actions>
            @canany(['crear-roles-laborales', 'editar-roles-laborales'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nuevo rol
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
                <input autocomplete="off" type="text"
                    class="flex-1 border-0 bg-transparent text-sm text-tinta placeholder:text-tinta-suave focus:ring-0 focus:outline-none"
                    placeholder="Buscar por nombre..."
                    wire:model.live.debounce.400ms="busqueda">
            </div>

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombre</th>
                            <th>Capacidad</th>
                            <th>Estado</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($roles as $rol)
                            <tr wire:key="row-{{ $rol->id_rol_laboral }}">
                                <td><x-ui.badge variant="neutral">{{ $rol->id_rol_laboral }}</x-ui.badge></td>
                                <td class="font-medium text-tinta">{{ $rol->nombre }}</td>
                                <td>
                                    @if($rol->comportamiento)
                                        <x-ui.badge variant="info">{{ \App\Enums\CapacidadCuadrilla::etiqueta($rol->comportamiento) }}</x-ui.badge>
                                    @else
                                        <x-ui.badge variant="neutral">Sin definir</x-ui.badge>
                                    @endif
                                </td>
                                <td>
                                    @if($rol->trashed())
                                        <x-ui.badge variant="neutral">Inactivo</x-ui.badge>
                                    @else
                                        <x-ui.badge variant="success">Activo</x-ui.badge>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <div class="inline-flex justify-end gap-1">
                                        @can('editar-roles-laborales')
                                            <x-ui.button variant="secondary" size="sm" icon="pencil-square"
                                                wire:click="editar({{ $rol->id_rol_laboral }})"
                                                title="Editar" />
                                        @endcan
                                        @can('eliminar-roles-laborales')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$rol->id_rol_laboral]"
                                                mensaje="¿Eliminar el rol «{{ $rol->nombre }}»?"
                                                detalle="Los empleados con este rol no se eliminan."
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="4" message="No hay roles registrados." icon="briefcase" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $roles->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-roles-laborales', 'editar-roles-laborales'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$rol_id ? 'Editar rol' : 'Nuevo rol'"
            :icon="$rol_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div>
                    <label for="nombre" class="mb-1.5 block text-sm font-semibold text-tinta">Nombre del Rol <span class="text-tierra">*</span></label>
                    <input autocomplete="off" type="text" id="nombre" wire:model="nombre"
                        class="form-input @error('nombre') border-tierra bg-tierra-suave @enderror"
                        placeholder="Ej: Operario, Supervisor, Encargado">
                    @error('nombre') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                </div>

                <div class="mt-4">
                    <label for="comportamiento" class="mb-1.5 block text-sm font-semibold text-tinta">Capacidad en la cuadrilla</label>
                    <select id="comportamiento" wire:model="comportamiento"
                        class="form-input @error('comportamiento') border-tierra bg-tierra-suave @enderror">
                        <option value="">Sin definir</option>
                        @foreach (\App\Enums\CapacidadCuadrilla::cases() as $opcion)
                            <option value="{{ $opcion->value }}">{{ $opcion->label() }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-tinta-suave">Un operario de carga cubre la carga igual que una grúa; el motosierrista es corte manual y el operario de procesadora, corte mecánico.</p>
                    @error('comportamiento') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $rol_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
