<div class="page-shell">
    <x-ui.page-header title="Lista de Precios" icon="currency-dollar" description="Precios por cliente y categoría, con su fecha de vigencia.">
        <x-slot:actions>
            @canany(['crear-lista-precios', 'editar-lista-precios'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nuevo precio
                </x-ui.button>
            @endcanany
        </x-slot:actions>
    </x-ui.page-header>

    @if (session()->has('message'))
        <x-ui.alert variant="success" class="mb-6">
            {{ session('message') }}
        </x-ui.alert>
    @endif

    @if (session()->has('error'))
        <x-ui.alert variant="danger" class="mb-6">
            {{ session('error') }}
        </x-ui.alert>
    @endif

    <x-ui.card>
        <div class="p-4">
            <x-search-input placeholder="Buscar por cliente, categoria..." />

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Cliente</th>
                            <th>Categoria</th>
                            <th>Precio/Ton</th>
                            <th>Desde</th>
                            <th>Hasta</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($precios as $precioItem)
                            <tr wire:key="row-{{ $precioItem->id }}">
                                <td><x-ui.badge variant="neutral">{{ $precioItem->id }}</x-ui.badge></td>
                                <td class="font-medium text-tinta">{{ $precioItem->cliente->razon_social ?? 'N/A' }}</td>
                                <td class="text-tinta-suave">{{ $precioItem->categoriaMadera->nombre ?? 'N/A' }}</td>
                                <td class="text-tinta-suave">${{ number_format($precioItem->precio, 2, ',', '.') }}</td>
                                <td class="text-tinta-suave">{{ $precioItem->fecha_desde ? \Carbon\Carbon::parse($precioItem->fecha_desde)->format('d/m/Y') : '-' }}</td>
                                <td class="text-tinta-suave">{{ $precioItem->fecha_hasta ? \Carbon\Carbon::parse($precioItem->fecha_hasta)->format('d/m/Y') : 'Vigente' }}</td>
                                <td class="text-right">
                                    <div class="flex gap-1 justify-end">
                                        @can('editar-lista-precios')
                                            <x-ui.button variant="secondary" size="sm" icon="pencil-square" wire:click="editar({{ $precioItem->id }})" title="Editar" />
                                        @endcan
                                        @can('eliminar-lista-precios')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$precioItem->id]"
                                                mensaje="¿Eliminar el precio de «{{ $precioItem->categoriaMadera->nombre ?? 'N/A' }}» para {{ $precioItem->cliente->razon_social ?? 'N/A' }}?"
                                                detalle="Esta acción no se puede deshacer."
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="7" message="No hay precios registrados." icon="currency-dollar" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $precios->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-lista-precios', 'editar-lista-precios'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$precio_id ? 'Editar precio' : 'Nuevo precio'"
            :icon="$precio_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-tinta">Cliente <span class="text-tierra">*</span></label>
                        <select wire:model="cliente_id"
                            class="form-input @error('cliente_id') border-tierra bg-tierra-suave @enderror">
                            <option value="">Seleccione...</option>
                            @foreach($clientes as $cliente)
                                <option value="{{ $cliente->id_cliente }}" wire:key="option-{{ $cliente->id_cliente }}">{{ $cliente->razon_social }}</option>
                            @endforeach
                        </select>
                        @error('cliente_id') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-tinta">Categoria <span class="text-tierra">*</span></label>
                        <select wire:model="categoria_id"
                            class="form-input @error('categoria_id') border-tierra bg-tierra-suave @enderror">
                            <option value="">Seleccione...</option>
                            @foreach($categorias as $cat)
                                <option value="{{ $cat->id_categoria_madera }}" wire:key="option-{{ $cat->id_categoria_madera }}">{{ $cat->nombre }}</option>
                            @endforeach
                        </select>
                        @error('categoria_id') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-tinta">Precio <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="number" wire:model="precio" step="0.01"
                            class="form-input @error('precio') border-tierra bg-tierra-suave @enderror"
                            placeholder="0.00">
                        @error('precio') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-tinta">Fecha Desde <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="date" wire:model="fecha_desde"
                            class="form-input @error('fecha_desde') border-tierra bg-tierra-suave @enderror">
                        @error('fecha_desde') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1.5 block text-sm font-semibold text-tinta">Fecha Hasta</label>
                        <input autocomplete="off" type="date" wire:model="fecha_hasta"
                            class="form-input @error('fecha_hasta') border-tierra bg-tierra-suave @enderror">
                        @error('fecha_hasta') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $precio_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
