<div class="page-shell">
    <x-ui.page-header
        title="Empleados"
        description="Alta, edición y consulta del personal."
        icon="user"
    >
        <x-slot:actions>
            @canany(['crear-empleados', 'editar-empleados'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nuevo empleado
                </x-ui.button>
            @endcanany
        </x-slot:actions>
    </x-ui.page-header>

    @if (session()->has('message'))
        <x-ui.alert variant="success" class="mb-6">
            {{ session('message') }}
        </x-ui.alert>
    @endif

    <x-ui.card class="overflow-hidden">
        <x-ui.card-header title="Listado de Empleados" />
        <div class="p-4">
            <div class="mb-4 flex items-center gap-2 rounded-sm border border-arena bg-white px-3 py-2">
                <flux:icon.magnifying-glass class="size-4 shrink-0 text-tinta-suave" />
                <input autocomplete="off" type="text"
                    class="flex-1 border-0 bg-transparent text-sm text-tinta placeholder:text-tinta-suave focus:ring-0 focus:outline-none"
                    placeholder="Buscar por apellido, nombre, DNI o rol..."
                    wire:model.live.debounce.400ms="busqueda">
            </div>

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>DNI</th>
                            <th>Apellido y Nombre</th>
                            <th>Rol</th>
                            <th>Fecha Nacimiento</th>
                            <th>Fecha Inicio</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($empleados as $empleado)
                            <tr wire:key="row-{{ $empleado->id_empleado }}">
                                <td><x-ui.badge variant="neutral">{{ $empleado->id_empleado }}</x-ui.badge></td>
                                <td class="text-tinta-suave">{{ $empleado->dni }}</td>
                                <td class="font-medium text-tinta">{{ $empleado->apellido }}, {{ $empleado->nombre }}</td>
                                <td class="text-tinta-suave">{{ $empleado->rolLaboral?->nombre ?? 'N/A' }}</td>
                                <td class="text-tinta-suave">{{ $empleado->fecha_nacimiento ? \Carbon\Carbon::parse($empleado->fecha_nacimiento)->format('d/m/Y') : 'N/A' }}</td>
                                <td class="text-tinta-suave">{{ $empleado->fecha_inicio_actividades ? \Carbon\Carbon::parse($empleado->fecha_inicio_actividades)->format('d/m/Y') : 'N/A' }}</td>
                                <td class="text-right">
                                    <div class="inline-flex justify-end gap-1">
                                        @can('editar-empleados')
                                            <x-ui.button variant="secondary" size="sm" icon="pencil-square"
                                                wire:click="editar({{ $empleado->id_empleado }})"
                                                title="Editar" />
                                        @endcan
                                        @can('eliminar-empleados')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$empleado->id_empleado]"
                                                mensaje="¿Eliminar el empleado «{{ $empleado->apellido }}, {{ $empleado->nombre }}»?"
                                                detalle="DNI {{ $empleado->dni }}."
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="7" message="No hay empleados registrados." icon="user" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $empleados->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-empleados', 'editar-empleados'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$empleado_id ? 'Editar empleado' : 'Nuevo empleado'"
            :icon="$empleado_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label for="dni" class="mb-1.5 block text-sm font-semibold text-tinta">DNI @if(!$empleado_id)<span class="text-tierra">*</span>@endif</label>
                        <input autocomplete="off" type="text" id="dni" wire:model="dni"
                            class="form-input @error('dni') border-tierra bg-tierra-suave @enderror"
                            placeholder="12345678" maxlength="8">
                        @error('dni') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                        @if($empleado_id) <small class="mt-1 block text-xs text-tinta-suave">Opcional — dejar en blanco para mantener el actual</small> @endif
                    </div>

                    <div>
                        <label for="id_rol_laboral" class="mb-1.5 block text-sm font-semibold text-tinta">Rol Laboral <span class="text-tierra">*</span></label>
                        <select id="id_rol_laboral" wire:model="id_rol_laboral"
                            class="form-input @error('id_rol_laboral') border-tierra bg-tierra-suave @enderror">
                            <option value="">Seleccione...</option>
                            @foreach($roles as $rol)
                                <option value="{{ $rol->id_rol_laboral }}" wire:key="option-{{ $rol->id_rol_laboral }}">{{ $rol->nombre }}</option>
                            @endforeach
                        </select>
                        @error('id_rol_laboral') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="apellido" class="mb-1.5 block text-sm font-semibold text-tinta">Apellido <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" id="apellido" wire:model="apellido"
                            class="form-input @error('apellido') border-tierra bg-tierra-suave @enderror"
                            placeholder="Apellido">
                        @error('apellido') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="nombre" class="mb-1.5 block text-sm font-semibold text-tinta">Nombre <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" id="nombre" wire:model="nombre"
                            class="form-input @error('nombre') border-tierra bg-tierra-suave @enderror"
                            placeholder="Nombre">
                        @error('nombre') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="fecha_nacimiento" class="mb-1.5 block text-sm font-semibold text-tinta">Fecha Nacimiento <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="date" id="fecha_nacimiento" wire:model="fecha_nacimiento"
                            class="form-input @error('fecha_nacimiento') border-tierra bg-tierra-suave @enderror">
                        @error('fecha_nacimiento') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="fecha_inicio_actividades" class="mb-1.5 block text-sm font-semibold text-tinta">Fecha Inicio <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="date" id="fecha_inicio_actividades" wire:model="fecha_inicio_actividades"
                            class="form-input @error('fecha_inicio_actividades') border-tierra bg-tierra-suave @enderror">
                        @error('fecha_inicio_actividades') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="fecha_fin_actividades" class="mb-1.5 block text-sm font-semibold text-tinta">Fecha Fin</label>
                        <input autocomplete="off" type="date" id="fecha_fin_actividades" wire:model="fecha_fin_actividades"
                            class="form-input @error('fecha_fin_actividades') border-tierra bg-tierra-suave @enderror">
                        <small class="mt-1 block text-xs text-tinta-suave">Opcional</small>
                        @error('fecha_fin_actividades') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $empleado_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
