<div class="page-shell">
    <x-ui.page-header title="Choferes" icon="identification" description="Choferes con su cliente, DNI y teléfono.">
        <x-slot:actions>
            @canany(['crear-choferes', 'editar-choferes'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nuevo chofer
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
                    placeholder="Buscar por apellido, nombre, DNI, cliente..."
                    wire:model.live.debounce.400ms="busqueda">
            </div>

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Cliente</th>
                            <th>Apellido y Nombre</th>
                            <th>DNI</th>
                            <th>Teléfono</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($choferes as $c)
                            <tr wire:key="row-{{ $c->id_chofer }}">
                                <td><x-ui.badge variant="neutral">{{ $c->id_chofer }}</x-ui.badge></td>
                                <td class="text-tinta-suave">{{ $c->cliente->razon_social ?? 'N/A' }}</td>
                                <td class="font-medium text-tinta">{{ $c->apellido }}, {{ $c->nombre }}</td>
                                <td class="text-tinta-suave">{{ $c->dni }}</td>
                                <td class="text-tinta-suave">{{ $c->telefono ?? '-' }}</td>
                                <td class="text-right">
                                    <div class="inline-flex justify-end gap-1">
                                        @can('editar-choferes')
                                            <x-ui.button variant="secondary" size="sm" icon="pencil-square"
                                                wire:click="editar({{ $c->id_chofer }})"
                                                title="Editar" />
                                        @endcan
                                        @can('eliminar-choferes')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$c->id_chofer]"
                                                mensaje="¿Eliminar el chofer «{{ $c->apellido }}, {{ $c->nombre }}»?"
                                                detalle="DNI {{ $c->dni }}."
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="6" message="No hay choferes registrados." icon="identification" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $choferes->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-choferes', 'editar-choferes'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$chofer_id ? 'Editar chofer' : 'Nuevo chofer'"
            :icon="$chofer_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <label for="id_cliente" class="mb-1.5 block text-sm font-semibold text-tinta">Cliente <span class="text-tierra">*</span></label>
                        <select id="id_cliente" wire:model="id_cliente"
                            class="form-input @error('id_cliente') border-tierra bg-tierra-suave @enderror">
                            <option value="">Seleccione...</option>
                            @foreach($clientes as $cliente)
                                <option value="{{ $cliente->id_cliente }}" wire:key="option-{{ $cliente->id_cliente }}">{{ $cliente->razon_social }}</option>
                            @endforeach
                        </select>
                        @error('id_cliente') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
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
                        <label for="dni" class="mb-1.5 block text-sm font-semibold text-tinta">DNI <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" id="dni" wire:model="dni"
                            class="form-input @error('dni') border-tierra bg-tierra-suave @enderror"
                            placeholder="12345678">
                        @error('dni') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="telefono" class="mb-1.5 block text-sm font-semibold text-tinta">Teléfono</label>
                        <input autocomplete="off" type="text" id="telefono" wire:model="telefono"
                            class="form-input" placeholder="Teléfono">
                        @error('telefono') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div class="md:col-span-2">
                        <label for="direccion" class="mb-1.5 block text-sm font-semibold text-tinta">Dirección</label>
                        <input autocomplete="off" type="text" id="direccion" wire:model="direccion"
                            class="form-input" placeholder="Dirección">
                        @error('direccion') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $chofer_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
