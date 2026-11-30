<div class="page-shell">
    <x-ui.page-header title="Maquinarias" icon="truck" description="Flota de maquinarias y su tipo.">
        <x-slot:actions>
            @canany(['crear-maquinarias', 'editar-maquinarias'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nueva maquinaria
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
                <input autocomplete="off" type="text" wire:model.live.debounce.400ms="busqueda" placeholder="Buscar por tipo, modelo o estado..."
                    class="flex-1 border-0 bg-transparent text-sm text-tinta placeholder:text-tinta-suave focus:ring-0 focus:outline-none">
            </div>

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Tipo</th>
                            <th>Modelo</th>
                            <th>Estado</th>
                            <th>Alquilada</th>
                            <th class="text-right">Toneladas Mantenimiento (t)</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($maquinarias as $maquinaria)
                            <tr wire:key="row-{{ $maquinaria->id_maquinaria }}">
                                <td><x-ui.badge variant="neutral">{{ $maquinaria->id_maquinaria }}</x-ui.badge></td>
                                <td class="text-tinta-suave">{{ $maquinaria->tipoMaquinaria->nombre ?? 'N/A' }}</td>
                                <td class="font-medium text-tinta">{{ $maquinaria->modelo }}</td>
                                <td>
                                    @php
                                        $estadoVariant = match($maquinaria->estado) {
                                            'disponible' => 'success',
                                            'asignada' => 'info',
                                            'en_mantenimiento' => 'warning',
                                            default => 'neutral',
                                        };
                                    @endphp
                                    <x-ui.badge variant="{{ $estadoVariant }}">{{ ucfirst($maquinaria->estado) }}</x-ui.badge>
                                </td>
                                <td class="text-tinta-suave">{{ $maquinaria->es_alquilada ? 'Si' : 'No' }}</td>
                                <td class="text-right text-tinta-suave">{{ number_format($maquinaria->umbral_toneladas, 2, ',', '.') }}</td>
                                <td class="text-right">
                                    <div class="flex gap-1 justify-end">
                                        @can('editar-maquinarias')
                                            <x-ui.button size="sm" variant="secondary" icon="pencil-square" wire:click="editar({{ $maquinaria->id_maquinaria }})" title="Editar" />
                                        @endcan
                                        @can('eliminar-maquinarias')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$maquinaria->id_maquinaria]"
                                                mensaje="¿Eliminar la maquinaria «{{ $maquinaria->modelo }}»?"
                                                detalle="Si tiene kits o mantenimientos asociados, dejan de estar disponibles."
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="7" message="No hay maquinarias registradas." icon="truck" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $maquinarias->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-maquinarias', 'editar-maquinarias'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$maquinaria_id ? 'Editar maquinaria' : 'Nueva maquinaria'"
            :icon="$maquinaria_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label for="id_tipo_maquinaria" class="mb-1.5 block text-sm font-semibold text-tinta">Tipo de Maquinaria <span class="text-tierra">*</span></label>
                        <select id="id_tipo_maquinaria" wire:model="id_tipo_maquinaria"
                            class="form-input @error('id_tipo_maquinaria') border-tierra bg-tierra-suave @enderror">
                            <option value="">Seleccione...</option>
                            @foreach($tipos as $tipo)
                                <option value="{{ $tipo->id_tipo_maquinaria }}" wire:key="option-{{ $tipo->id_tipo_maquinaria }}">{{ $tipo->nombre }}</option>
                            @endforeach
                        </select>
                        @error('id_tipo_maquinaria') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="modelo" class="mb-1.5 block text-sm font-semibold text-tinta">Modelo <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" id="modelo" wire:model="modelo"
                            class="form-input @error('modelo') border-tierra bg-tierra-suave @enderror"
                            placeholder="Modelo de la maquinaria">
                        @error('modelo') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="estado" class="mb-1.5 block text-sm font-semibold text-tinta">Estado <span class="text-tierra">*</span></label>
                        <select id="estado" wire:model="estado"
                            class="form-input @error('estado') border-tierra bg-tierra-suave @enderror">
                            <option value="">Seleccione...</option>
                            <option value="disponible">Disponible</option>
                            <option value="asignada">Asignada</option>
                            <option value="en_mantenimiento">En Mantenimiento</option>
                        </select>
                        @error('estado') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="es_alquilada" class="mb-1.5 block text-sm font-semibold text-tinta">Es alquilada?</label>
                        <select id="es_alquilada" wire:model="es_alquilada" class="form-input @error('es_alquilada') border-tierra bg-tierra-suave @enderror">
                            <option value="0">No</option>
                            <option value="1">Si</option>
                        </select>
                        @error('es_alquilada') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="fecha_inicio_actividades" class="mb-1.5 block text-sm font-semibold text-tinta">Fecha Inicio Actividades <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="date" id="fecha_inicio_actividades" wire:model="fecha_inicio_actividades"
                            class="form-input @error('fecha_inicio_actividades') border-tierra bg-tierra-suave @enderror">
                        @error('fecha_inicio_actividades') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="umbral_toneladas" class="mb-1.5 block text-sm font-semibold text-tinta">Toneladas Mantenimiento</label>
                        <input autocomplete="off" type="number" id="umbral_toneladas" wire:model="umbral_toneladas" step="0.01"
                            class="form-input @error('umbral_toneladas') border-tierra bg-tierra-suave @enderror"
                            placeholder="Ej: 1000">
                        @error('umbral_toneladas') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                        <small class="mt-1 block text-xs text-tinta-suave">
                            Opcional. Al alcanzar este acumulado de toneladas se genera una orden de mantenimiento preventivo.
                        </small>
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $maquinaria_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
