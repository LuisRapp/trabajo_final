<div class="page-shell">
    <x-ui.page-header title="Categorías de Madera" icon="tag" description="Categorías que clasifican la madera.">
        <x-slot:actions>
            @canany(['crear-categorias-madera', 'editar-categorias-madera'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nueva categoría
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
            <x-search-input placeholder="Buscar por nombre o descripcion..." />

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Nombre</th>
                            <th>Descripcion</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($categorias as $categoria)
                            <tr wire:key="row-{{ $categoria->id_categoria_madera }}">
                                <td><x-ui.badge variant="neutral">{{ $categoria->id_categoria_madera }}</x-ui.badge></td>
                                <td class="font-medium text-tinta">{{ $categoria->nombre }}</td>
                                <td class="text-tinta-suave">{{ $categoria->descripcion ?? '-' }}</td>
                                <td class="text-right">
                                    <div class="flex gap-1 justify-end">
                                        @can('editar-categorias-madera')
                                            <x-ui.button variant="secondary" size="sm" icon="pencil-square" wire:click="editar({{ $categoria->id_categoria_madera }})" title="Editar" />
                                        @endcan
                                        @can('eliminar-categorias-madera')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$categoria->id_categoria_madera]"
                                                mensaje="¿Eliminar la categoría «{{ $categoria->nombre }}»?"
                                                detalle="Las cargas que la usan no se borran, pero la categoría deja de estar disponible."
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="4" message="No hay categorias registradas." icon="tag" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $categorias->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-categorias-madera', 'editar-categorias-madera'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$categoria_id ? 'Editar categoría' : 'Nueva categoría'"
            :icon="$categoria_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div class="grid grid-cols-1 gap-4">
                    <div>
                        <label for="nombre" class="mb-1.5 block text-sm font-semibold text-tinta">Nombre <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" id="nombre" wire:model="nombre"
                            class="form-input @error('nombre') border-tierra bg-tierra-suave @enderror"
                            placeholder="Nombre de la categoria">
                        @error('nombre') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="descripcion" class="mb-1.5 block text-sm font-semibold text-tinta">Descripcion</label>
                        <textarea id="descripcion" wire:model="descripcion" rows="3"
                            class="form-input @error('descripcion') border-tierra bg-tierra-suave @enderror"
                            placeholder="Descripcion de la categoria"></textarea>
                        @error('descripcion') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $categoria_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
