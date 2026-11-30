<div class="page-shell">
    <x-ui.page-header title="Histórico de Costos de Maquinarias" icon="chart-bar" description="Costo por tonelada de cada maquinaria, con su vigencia.">
        <x-slot:actions>
            @canany(['crear-historico-costos-maquinarias', 'editar-historico-costos-maquinarias'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nuevo costo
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
                <input autocomplete="off" type="text" wire:model.live.debounce.400ms="busqueda" placeholder="Buscar por modelo de maquinaria..."
                    class="flex-1 border-0 bg-transparent text-sm text-tinta placeholder:text-tinta-suave focus:ring-0 focus:outline-none">
            </div>

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Maquinaria</th>
                            <th class="text-right">Costo/Ton</th>
                            <th>Inicio Vig.</th>
                            <th>Fin Vig.</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($historicos as $historico)
                            <tr wire:key="row-{{ $historico->id_costo }}">
                                <td><x-ui.badge variant="neutral">{{ $historico->id_costo }}</x-ui.badge></td>
                                <td class="font-medium text-tinta">{{ $historico->maquinaria->modelo ?? 'N/A' }}</td>
                                <td class="text-right text-tinta-suave">${{ number_format($historico->costo_por_tonelada, 2, ',', '.') }}</td>
                                <td class="text-tinta-suave">{{ $historico->fecha_inicio_vigencia ? \Carbon\Carbon::parse($historico->fecha_inicio_vigencia)->format('d/m/Y') : '-' }}</td>
                                <td class="text-tinta-suave">{{ $historico->fecha_fin_vigencia ? \Carbon\Carbon::parse($historico->fecha_fin_vigencia)->format('d/m/Y') : 'Vigente' }}</td>
                                <td class="text-right">
                                    <div class="flex gap-1 justify-end">
                                        @can('editar-historico-costos-maquinarias')
                                            <x-ui.button size="sm" variant="secondary" icon="pencil-square" wire:click="editar({{ $historico->id_costo }})" title="Editar" />
                                        @endcan
                                        @can('eliminar-historico-costos-maquinarias')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$historico->id_costo]"
                                                mensaje="¿Eliminar el costo de «{{ $historico->maquinaria->modelo ?? 'la maquinaria' }}»?"
                                                detalle="El resto del histórico de la maquinaria no se modifica."
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="6" message="No hay historicos registrados." icon="chart-bar" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $historicos->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-historico-costos-maquinarias', 'editar-historico-costos-maquinarias'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$historico_id ? 'Editar costo' : 'Nuevo costo'"
            :icon="$historico_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label for="id_maquinaria" class="mb-1.5 block text-sm font-semibold text-tinta">Maquinaria <span class="text-tierra">*</span></label>
                        <select id="id_maquinaria" wire:model="id_maquinaria"
                            class="form-input @error('id_maquinaria') border-tierra bg-tierra-suave @enderror">
                            <option value="">Seleccione...</option>
                            @foreach($maquinarias as $maq)
                                <option value="{{ $maq->id_maquinaria }}" wire:key="option-{{ $maq->id_maquinaria }}">{{ $maq->modelo }}</option>
                            @endforeach
                        </select>
                        @error('id_maquinaria') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="costo_por_tonelada" class="mb-1.5 block text-sm font-semibold text-tinta">Costo por Tonelada <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="number" id="costo_por_tonelada" wire:model="costo_por_tonelada" step="0.01"
                            class="form-input @error('costo_por_tonelada') border-tierra bg-tierra-suave @enderror"
                            placeholder="0.00">
                        @error('costo_por_tonelada') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="fecha_inicio_vigencia" class="mb-1.5 block text-sm font-semibold text-tinta">Fecha Inicio Vigencia <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="date" id="fecha_inicio_vigencia" wire:model="fecha_inicio_vigencia"
                            class="form-input @error('fecha_inicio_vigencia') border-tierra bg-tierra-suave @enderror">
                        @error('fecha_inicio_vigencia') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="fecha_fin_vigencia" class="mb-1.5 block text-sm font-semibold text-tinta">Fecha Fin Vigencia</label>
                        <input autocomplete="off" type="date" id="fecha_fin_vigencia" wire:model="fecha_fin_vigencia"
                            class="form-input @error('fecha_fin_vigencia') border-tierra bg-tierra-suave @enderror">
                        @error('fecha_fin_vigencia') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                        <small class="mt-1 block text-xs text-tinta-suave">Opcional — dejar en blanco si está vigente actualmente</small>
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $historico_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
