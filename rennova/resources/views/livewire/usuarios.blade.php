<div class="page-shell">
    <x-ui.page-header title="Usuarios" icon="users" description="Usuarios del sistema con sus datos de contacto.">
        <x-slot:actions>
            @can('crear-usuarios')
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nuevo usuario
                </x-ui.button>
            @endcan
        </x-slot:actions>
    </x-ui.page-header>

    @if (session()->has('message'))
        <x-ui.alert variant="success" class="mb-6">
            {{ session('message') }}
        </x-ui.alert>
    @endif

    <x-ui.card>
        <div class="p-4">
            <x-search-input placeholder="Buscar por nombre, apellido, email..." />

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombre</th>
                            <th>Apellido</th>
                            <th>Email</th>
                            <th>Telefono</th>
                            <th>Estado</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($usuarios as $usuario)
                            <tr wire:key="row-{{ $usuario->id }}">
                                <td><x-ui.badge variant="neutral">{{ $usuario->id }}</x-ui.badge></td>
                                <td class="font-medium text-tinta">{{ $usuario->nombre }}</td>
                                <td class="text-tinta-suave">{{ $usuario->apellido }}</td>
                                <td class="text-tinta-suave">{{ $usuario->email }}</td>
                                <td class="text-tinta-suave">{{ $usuario->telefono ?? '-' }}</td>
                                <td>
                                    @if($usuario->trashed())
                                        <x-ui.badge variant="danger">Inactivo</x-ui.badge>
                                    @else
                                        <x-ui.badge variant="success">Activo</x-ui.badge>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <x-action-buttons
                                        editWireClick="editar({{ $usuario->id }})"
                                        deleteAction="eliminar"
                                        :deleteParams="[$usuario->id]"
                                        deleteMessage="¿Eliminar el usuario «{{ $usuario->name }}»?"
                                        deleteDetalle="El historial de auditoría conserva sus acciones."
                                        :canEdit="auth()->user()->can('editar-usuarios')"
                                        :canDelete="auth()->user()->can('eliminar-usuarios')" />
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="7" message="No hay usuarios registrados." icon="user" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $usuarios->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-usuarios', 'editar-usuarios'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$usuario_id ? 'Editar usuario' : 'Nuevo usuario'"
            :icon="$usuario_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label for="nombre" class="mb-1.5 block text-sm font-semibold text-tinta">Nombre <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" id="nombre" wire:model="nombre"
                            class="form-input @error('nombre') border-tierra bg-tierra-suave @enderror"
                            placeholder="Nombre">
                        @error('nombre') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="apellido" class="mb-1.5 block text-sm font-semibold text-tinta">Apellido <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" id="apellido" wire:model="apellido"
                            class="form-input @error('apellido') border-tierra bg-tierra-suave @enderror"
                            placeholder="Apellido">
                        @error('apellido') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div class="md:col-span-2">
                        <label for="email" class="mb-1.5 block text-sm font-semibold text-tinta">Email <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="email" id="email" wire:model="email"
                            class="form-input @error('email') border-tierra bg-tierra-suave @enderror"
                            placeholder="correo@ejemplo.com">
                        @error('email') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="password" class="mb-1.5 block text-sm font-semibold text-tinta">Contraseña @if(!$usuario_id)<span class="text-tierra">*</span>@endif</label>
                        <input autocomplete="off" type="password" id="password" wire:model="password"
                            class="form-input @error('password') border-tierra bg-tierra-suave @enderror"
                            placeholder="Contraseña">
                        @error('password') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                        @if($usuario_id) <small class="mt-1 block text-xs text-tinta-suave">Opcional — dejar en blanco para mantener la actual</small> @endif
                    </div>

                    <div>
                        <label for="password_confirmation" class="mb-1.5 block text-sm font-semibold text-tinta">Confirmar Contraseña @if(!$usuario_id)<span class="text-tierra">*</span>@endif</label>
                        <input autocomplete="off" type="password" id="password_confirmation" wire:model="password_confirmation"
                            class="form-input" placeholder="Confirmar contraseña">
                    </div>

                    <div>
                        <label for="telefono" class="mb-1.5 block text-sm font-semibold text-tinta">Telefono</label>
                        <input autocomplete="off" type="text" id="telefono" wire:model="telefono"
                            class="form-input" placeholder="Telefono">
                        @error('telefono') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div class="md:col-span-2">
                        <label for="id_empleado" class="mb-1.5 block text-sm font-semibold text-tinta">Empleado</label>
                        <select id="id_empleado" wire:model="id_empleado"
                            class="form-input @error('id_empleado') border-tierra bg-tierra-suave @enderror">
                            <option value="">Sin vincular</option>
                            @foreach($empleadosSinUsuario as $emp)
                                <option value="{{ $emp->id_empleado }}">{{ $emp->apellido }}, {{ $emp->nombre }}</option>
                            @endforeach
                        </select>
                        @error('id_empleado') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                        <small class="mt-1 block text-xs text-tinta-suave">Solo empleados que aún no tienen usuario vinculado.</small>
                    </div>

                    <div>
                        <label for="activo" class="mb-1.5 block text-sm font-semibold text-tinta">Estado <span class="text-tierra">*</span></label>
                        <select id="activo" wire:model="activo"
                            class="form-input @error('activo') border-tierra bg-tierra-suave @enderror">
                            <option value="1">Activo</option>
                            <option value="0">Inactivo</option>
                        </select>
                        @error('activo') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $usuario_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
