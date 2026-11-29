<div class="page-shell">
    <x-ui.page-header title="Clientes" icon="users" description="Clientes con su CUIT, dirección y contacto.">
        <x-slot:actions>
            @canany(['crear-clientes', 'editar-clientes'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nuevo cliente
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
            <x-search-input placeholder="Buscar por razon social, CUIT o contacto..." />

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Razon Social</th>
                            <th>CUIT</th>
                            <th>Direccion</th>
                            <th>Contacto</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($clientes as $cliente)
                            <tr wire:key="row-{{ $cliente->id_cliente }}">
                                <td><x-ui.badge variant="neutral">{{ $cliente->id_cliente }}</x-ui.badge></td>
                                <td class="font-medium text-tinta">{{ $cliente->razon_social ?? $cliente->nombre }}</td>
                                <td class="text-tinta-suave">{{ $cliente->cuit }}</td>
                                <td class="text-tinta-suave">{{ $cliente->direccion ?? '-' }}</td>
                                <td class="text-tinta-suave">{{ $cliente->contacto ?? '-' }}</td>
                                <td class="text-right">
                                    <x-action-buttons
                                        editWireClick="editar({{ $cliente->id_cliente }})"
                                        deleteAction="eliminar"
                                        :deleteParams="[$cliente->id_cliente]"
                                        deleteMessage="¿Eliminar el cliente «{{ $cliente->razon_social ?? $cliente->nombre }}»?"
                                        deleteDetalle="Las ventas y cargas asociadas no se borran."
                                        :canEdit="auth()->user()->can('editar-clientes')"
                                        :canDelete="auth()->user()->can('eliminar-clientes')" />
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="6" message="No hay clientes registrados." icon="user" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $clientes->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-clientes', 'editar-clientes'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$cliente_id ? 'Editar cliente' : 'Nuevo cliente'"
            :icon="$cliente_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label for="razon_social" class="mb-1.5 block text-sm font-semibold text-tinta">Razon Social / Nombre <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" id="razon_social" wire:model="razon_social"
                            class="form-input @error('razon_social') border-tierra bg-tierra-suave @enderror"
                            placeholder="Nombre del cliente">
                        @error('razon_social') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="cuit" class="mb-1.5 block text-sm font-semibold text-tinta">CUIT <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" id="cuit" wire:model="cuit"
                            class="form-input @error('cuit') border-tierra bg-tierra-suave @enderror"
                            placeholder="XX-XXXXXXXX-X">
                        @error('cuit') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="direccion" class="mb-1.5 block text-sm font-semibold text-tinta">Direccion</label>
                        <input autocomplete="off" type="text" id="direccion" wire:model="direccion"
                            class="form-input" placeholder="Direccion completa">
                        @error('direccion') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="contacto" class="mb-1.5 block text-sm font-semibold text-tinta">Contacto</label>
                        <input autocomplete="off" type="text" id="contacto" wire:model="contacto"
                            class="form-input" placeholder="Telefono / Email">
                        @error('contacto') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $cliente_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
