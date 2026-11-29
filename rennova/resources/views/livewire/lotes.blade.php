<div class="page-shell">
    <x-ui.page-header title="Lotes" icon="map-pin" description="Lotes forestales con su propietario, especie y superficie.">
        <x-slot:actions>
            @canany(['crear-lotes', 'editar-lotes'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nuevo lote
                </x-ui.button>
            @endcanany
        </x-slot:actions>
    </x-ui.page-header>

    <x-flash-messages />

    <x-ui.card>
        <div class="p-4">
            <div class="mb-4 flex items-center gap-2 rounded-sm border border-arena bg-white px-3 py-2">
                <flux:icon.magnifying-glass class="size-4 shrink-0 text-tinta-suave" />
                <input autocomplete="off" type="text" wire:model.live.debounce.400ms="busqueda"
                    class="flex-1 border-0 bg-transparent text-sm text-tinta placeholder:text-tinta-suave focus:ring-0 focus:outline-none"
                    placeholder="Buscar por propietario, ubicación o especie...">
            </div>

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="text-center">ID</th>
                            <th>Propietario</th>
                            <th>Ubicación</th>
                            <th>Especie</th>
                            <th class="text-right">Superficie (ha)</th>
                            <th>Coordenadas GPS</th>
                            <th>Condición</th>
                            <th>Estado</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($lotes as $lote)
                            <tr wire:key="row-{{ $lote->id_lote }}">
                                <td class="text-center">
                                    <x-ui.badge variant="neutral">{{ $lote->id_lote }}</x-ui.badge>
                                </td>
                                <td class="font-medium text-tinta">{{ $lote->propietario }}</td>
                                <td class="text-tinta-suave">{{ $lote->ubicacion }}</td>
                                <td class="text-tinta-suave">{{ $lote->especie ?? '-' }}</td>
                                <td class="text-right tabular-nums">{{ number_format($lote->superficie ?? 0, 2) }}</td>
                                <td>
                                    @if($lote->latitud && $lote->longitud)
                                        <a href="https://www.google.com/maps?q={{ $lote->latitud }},{{ $lote->longitud }}" target="_blank"
                                            class="inline-flex items-center gap-2 text-sm text-pino hover:text-pino-oscuro">
                                            <flux:icon.map-pin class="size-4" />
                                            <span class="tabular-nums">{{ number_format($lote->latitud, 6) }}, {{ number_format($lote->longitud, 6) }}</span>
                                        </a>
                                    @else
                                        <span class="text-tinta-suave">Sin coordenadas</span>
                                    @endif
                                </td>
                                <td>
                                    @if($lote->condicion_compra)
                                        @php
                                            $condicionLabel = $lote->condicion_compra === 'propio'
                                                ? 'Vuelo Forestal'
                                                : 'Compra por tonelada';
                                        @endphp
                                        <x-ui.badge variant="{{ $lote->condicion_compra == 'propio' ? 'success' : 'info' }}">
                                            {{ $condicionLabel }}
                                        </x-ui.badge>
                                    @else
                                        <span class="text-tinta-suave">-</span>
                                    @endif
                                </td>
                                <td>
                                    @php
                                        $estadoRaw = $lote->estado;
                                        if (is_object($estadoRaw) && property_exists($estadoRaw, 'value')) {
                                            $estadoRaw = $estadoRaw->value;
                                        }
                                        $estado = strtolower(trim((string) $estadoRaw));
                                        $estado = preg_replace('/\s+/', '_', $estado);
                                        $estado = str_replace('-', '_', $estado);

                                        $estadoVariant = match($estado) {
                                            'activo' => 'success',
                                            'en_proceso' => 'warning',
                                            'cerrado' => 'info',
                                            default => 'neutral',
                                        };

                                        $esActivo = $estado === 'activo';
                                        $esInactivo = $estado === 'inactivo';
                                        $esCerrado = $estado === 'cerrado';
                                        $esEnProceso = $estado === 'en_proceso';
                                    @endphp
                                    <x-ui.badge variant="{{ $estadoVariant }}">
                                        {{ ucfirst(str_replace('_', ' ', $lote->estado)) }}
                                    </x-ui.badge>
                                </td>
                                <td class="text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        @if($esCerrado)
                                            <x-ui.badge variant="success" class="h-8 items-center">Finalizado</x-ui.badge>
                                        @elseif($esInactivo)
                                            <x-ui.badge variant="neutral" class="h-8 items-center">Pausado</x-ui.badge>
                                        @endif

                                        @can('ver-lotes')
                                        <x-ui.button variant="secondary" size="sm" icon="arrow-right"
                                            href="{{ route('lotes.ficha', ['loteId' => $lote->id_lote]) }}"
                                            title="Abrir lote">
                                            Abrir
                                        </x-ui.button>
                                        @endcan

                                        @can('editar-lotes')
                                            <x-ui.button size="sm" variant="secondary" icon="pencil-square"
                                                wire:click="editar({{ $lote->id_lote }})" title="Editar" />
                                        @endcan
                                        @can('eliminar-lotes')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$lote->id_lote]"
                                                mensaje="¿Eliminar el lote «{{ $lote->propietario ?? '#'.$lote->id_lote }}»?"
                                                detalle="Se quitan sus asignaciones y sus cargas dejan de estar disponibles." />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="9" message="No hay lotes registrados." icon="map-pin" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $lotes->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-lotes', 'editar-lotes'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$lote_id ? 'Modificar lote' : 'Nuevo lote'"
            :icon="$lote_id ? 'pencil-square' : 'plus'"
            size="xl"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar" class="space-y-5">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-tinta">Propietario <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" wire:model="propietario"
                            class="form-input {{ $errors->has('propietario') ? 'ring-2 ring-tierra' : '' }}"
                            placeholder="Nombre del propietario">
                        @error('propietario') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-tinta">Ubicación <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="text" wire:model="ubicacion"
                            class="form-input {{ $errors->has('ubicacion') ? 'ring-2 ring-tierra' : '' }}"
                            placeholder="Ubicación del lote">
                        @error('ubicacion') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-semibold text-tinta">Especie</label>
                        <input autocomplete="off" type="text" wire:model="especie"
                            class="form-input {{ $errors->has('especie') ? 'ring-2 ring-tierra' : '' }}"
                            placeholder="Especie de madera">
                        @error('especie') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-tinta">Superficie (ha)</label>
                        <input autocomplete="off" type="number" wire:model="superficie" step="0.1" min="0"
                            class="form-input {{ $errors->has('superficie') ? 'ring-2 ring-tierra' : '' }}"
                            placeholder="0.00">
                        @error('superficie') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-semibold text-tinta">Condición de compra</label>
                        <select wire:model="condicion_compra"
                            class="form-input {{ $errors->has('condicion_compra') ? 'ring-2 ring-tierra' : '' }}">
                            <option value="">Seleccione...</option>
                            <option value="propio">Vuelo Forestal</option>
                            <option value="alquilado">Compra por tonelada</option>
                        </select>
                        @error('condicion_compra') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-tinta">Estado</label>
                        <select wire:model="estado"
                            class="form-input {{ $errors->has('estado') ? 'ring-2 ring-tierra' : '' }}">
                            <option value="activo">Activo</option>
                            <option value="en_proceso">En Explotación</option>
                            <option value="inactivo">Inactivo</option>
                            <option value="cerrado">Cerrado</option>
                            <option value="baja">Baja</option>
                        </select>
                        @error('estado') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div class="md:col-span-2">
                        <label class="mb-1 block text-sm font-semibold text-tinta">Tarea principal <span class="text-tierra">*</span></label>
                        <select wire:model="main_task_type"
                            class="form-input {{ $errors->has('main_task_type') ? 'ring-2 ring-tierra' : '' }}">
                            <option value="">Seleccione...</option>
                            @foreach($this->taskTypes as $tt)
                                <option value="{{ $tt->value }}" wire:key="option-{{ $tt->value }}">{{ $tt->label() }}</option>
                            @endforeach
                        </select>
                        @error('main_task_type') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>

                <x-ui.alert variant="info" dismissible="false">
                    <div>
                        <strong>Coordenadas GPS (Opcional)</strong>
                        <p class="mt-1">
                            Agregá las coordenadas para habilitar pronóstico de lluvia y alertas climáticas.
                            <a href="https://www.google.com/maps" target="_blank" class="font-medium underline hover:text-pino-oscuro">Buscar coordenadas</a>
                        </p>
                    </div>
                </x-ui.alert>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-tinta">Latitud</label>
                        <input autocomplete="off" type="number" wire:model="latitud" step="0.00000001" min="-90" max="90"
                            class="form-input {{ $errors->has('latitud') ? 'ring-2 ring-tierra' : '' }}"
                            placeholder="-27.469771">
                        @error('latitud') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                        <p class="mt-1 text-xs text-tinta-suave">Ejemplo: -27.469771 (entre -90 y 90)</p>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-semibold text-tinta">Longitud</label>
                        <input autocomplete="off" type="number" wire:model="longitud" step="0.00000001" min="-180" max="180"
                            class="form-input {{ $errors->has('longitud') ? 'ring-2 ring-tierra' : '' }}"
                            placeholder="-58.832443">
                        @error('longitud') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                        <p class="mt-1 text-xs text-tinta-suave">Ejemplo: -58.832443 (entre -180 y 180)</p>
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $lote_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
