<div class="page-shell">
    <x-ui.page-header title="Unidades de Medida" icon="scale" description="Unidades de medida disponibles para los insumos.">
        <x-slot:actions>
            @canany(['crear-unidades-medida', 'editar-unidades-medida'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nueva unidad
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
            <x-search-input placeholder="Buscar por nombre o abreviatura..." />

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombre</th>
                            <th>Abreviatura</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($unidades as $unidad)
                            <tr wire:key="row-{{ $unidad->id_unidad_medida }}">
                                <td><x-ui.badge variant="neutral">{{ $unidad->id_unidad_medida }}</x-ui.badge></td>
                                <td class="font-medium text-tinta">{{ $unidad->nombre }}</td>
                                <td><x-ui.badge variant="info">{{ $unidad->abreviatura }}</x-ui.badge></td>
                                <td class="text-right">
                                    <div class="flex gap-1 justify-end">
                                        @can('editar-unidades-medida')
                                            <x-ui.button variant="secondary" size="sm" icon="pencil-square" wire:click="editar({{ $unidad->id_unidad_medida }})" title="Editar" />
                                        @endcan
                                        @can('eliminar-unidades-medida')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$unidad->id_unidad_medida]"
                                                mensaje="¿Eliminar la unidad «{{ $unidad->nombre }}»?"
                                                detalle="Abreviatura: {{ $unidad->abreviatura }}."
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="4" message="No hay unidades registradas." icon="scale" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $unidades->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-unidades-medida', 'editar-unidades-medida'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$unidad_id ? 'Editar unidad' : 'Nueva unidad'"
            :icon="$unidad_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <div class="md:col-span-2">
                        <label for="nombre" class="mb-1.5 block text-sm font-semibold text-tinta">Nombre <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" id="nombre" wire:model="nombre"
                            class="form-input @error('nombre') border-tierra bg-tierra-suave @enderror"
                            placeholder="Nombre de la unidad de medida">
                        @error('nombre') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="abreviatura" class="mb-1.5 block text-sm font-semibold text-tinta">Abreviatura <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" id="abreviatura" wire:model="abreviatura"
                            class="form-input @error('abreviatura') border-tierra bg-tierra-suave @enderror"
                            placeholder="Ej: kg, lt, m3">
                        @error('abreviatura') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $unidad_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
