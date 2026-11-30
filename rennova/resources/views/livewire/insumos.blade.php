<div class="page-shell">
    <x-ui.page-header
        title="Insumos"
        description="Control de inventario de insumos y materiales."
        icon="cube"
    >
        <x-slot:actions>
            @canany(['crear-insumos', 'editar-insumos'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nuevo insumo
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
            <x-search-input placeholder="Buscar por nombre, descripcion, proveedor, unidad o costo..." />

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombre</th>
                            <th>Descripcion</th>
                            <th>Unidad</th>
                            <th>Proveedor</th>
                            <th class="text-right">Stock Actual</th>
                            <th class="text-right">Precio Promedio</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($insumos as $insumo)
                            <tr wire:key="row-{{ $insumo->id_insumo }}">
                                <td><x-ui.badge variant="neutral">{{ $insumo->id_insumo }}</x-ui.badge></td>
                                <td class="font-medium text-tinta">{{ $insumo->nombre }}</td>
                                <td class="text-tinta-suave">{{ $insumo->descripcion ?? 'N/A' }}</td>
                                <td>
                                    @if($insumo->unidadMedida)
                                        <span class="text-tinta-suave">{{ $insumo->unidadMedida->nombre }}</span>
                                        <x-ui.badge variant="info" class="ml-1">{{ $insumo->unidadMedida->abreviatura }}</x-ui.badge>
                                    @else
                                        <span class="text-arena-oscura">N/A</span>
                                    @endif
                                </td>
                                <td class="text-tinta-suave">{{ $insumo->proveedor?->razon_social ?? 'N/A' }}</td>
                                <td class="text-right">
                                    <x-ui.badge variant="{{ $insumo->stock > 0 ? 'success' : 'warning' }}">
                                        {{ number_format($insumo->stock, 2) }}
                                    </x-ui.badge>
                                </td>
                                <td class="text-right text-tinta-suave">
                                    @if($insumo->precio_promedio > 0)
                                        ${{ number_format($insumo->precio_promedio, 2, ',', '.') }}
                                    @else
                                        <span class="text-arena-oscura">-</span>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <div class="flex gap-1 justify-end">
                                        @can('editar-insumos')
                                            <x-ui.button variant="secondary" size="sm" icon="pencil-square" wire:click="editar({{ $insumo->id_insumo }})" title="Editar" />
                                        @endcan
                                        @can('eliminar-insumos')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$insumo->id_insumo]"
                                                mensaje="¿Eliminar el insumo «{{ $insumo->nombre }}»?"
                                                detalle="El historial de movimientos del inventario se conserva."
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="8" message="No hay insumos registrados." icon="archive-box" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $insumos->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-insumos', 'editar-insumos'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$insumo_id ? 'Editar insumo' : 'Nuevo insumo'"
            :icon="$insumo_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <label for="nombre" class="mb-1.5 block text-sm font-semibold text-tinta">Nombre <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" id="nombre" wire:model="nombre"
                            class="form-input @error('nombre') border-tierra bg-tierra-suave @enderror"
                            placeholder="Nombre del insumo">
                        @error('nombre') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="id_unidad_medida" class="mb-1.5 block text-sm font-semibold text-tinta">Unidad de Medida <span class="text-tierra">*</span></label>
                        <select id="id_unidad_medida" wire:model="id_unidad_medida"
                            class="form-input @error('id_unidad_medida') border-tierra bg-tierra-suave @enderror">
                            <option value="">Seleccione...</option>
                            @foreach($unidades as $unidad)
                                <option value="{{ $unidad->id_unidad_medida }}" wire:key="option-{{ $unidad->id_unidad_medida }}">{{ $unidad->nombre }} ({{ $unidad->abreviatura }})</option>
                            @endforeach
                        </select>
                        @error('id_unidad_medida') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="id_proveedor" class="mb-1.5 block text-sm font-semibold text-tinta">Proveedor Principal <span class="text-tierra">*</span></label>
                        <select id="id_proveedor" wire:model="id_proveedor"
                            class="form-input @error('id_proveedor') border-tierra bg-tierra-suave @enderror">
                            <option value="">Seleccione...</option>
                            @foreach($proveedores as $proveedor)
                                <option value="{{ $proveedor->id_proveedor }}" wire:key="option-{{ $proveedor->id_proveedor }}">{{ $proveedor->razon_social }}</option>
                            @endforeach
                        </select>
                        @error('id_proveedor') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div class="md:col-span-2">
                        <label for="descripcion" class="mb-1.5 block text-sm font-semibold text-tinta">Descripcion</label>
                        <textarea id="descripcion" wire:model="descripcion" rows="2"
                            class="form-input resize-none @error('descripcion') border-tierra bg-tierra-suave @enderror"
                            placeholder="Descripcion del insumo"></textarea>
                        @error('descripcion') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>

                <x-ui.alert variant="info" dismissible="false" class="mt-4">
                    Precio promedio calculado automaticamente segun los lotes ingresados.
                </x-ui.alert>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $insumo_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
