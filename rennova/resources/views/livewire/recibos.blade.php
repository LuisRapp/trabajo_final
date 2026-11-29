<div class="page-shell">
    <x-ui.page-header title="Recibos" icon="document-text" description="Recibos de sueldo con bruto, descuentos y neto.">
        <x-slot:actions>
            @canany(['crear-recibos', 'editar-recibos'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nuevo recibo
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
                    placeholder="Buscar por empleado..."
                    wire:model.live.debounce.400ms="busqueda">
            </div>

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Empleado</th>
                            <th>Fecha</th>
                            <th class="text-right">Bruto</th>
                            <th class="text-right">Descuentos</th>
                            <th class="text-right">Neto</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recibos as $recibo)
                            <tr wire:key="row-{{ $recibo->id_recibo }}">
                                <td><x-ui.badge variant="neutral">{{ $recibo->id_recibo }}</x-ui.badge></td>
                                <td class="font-medium text-tinta">{{ $recibo->empleado?->apellido }}, {{ $recibo->empleado?->nombre }}</td>
                                <td class="text-tinta-suave">{{ \Carbon\Carbon::parse($recibo->fecha_emision)->format('d/m/Y') }}</td>
                                <td class="text-right text-tinta-suave">${{ number_format($recibo->monto_bruto, 2, ',', '.') }}</td>
                                <td class="text-right text-tinta-suave">${{ number_format($recibo->descuentos ?? 0, 2, ',', '.') }}</td>
                                <td class="text-right font-semibold text-tinta">${{ number_format($recibo->monto, 2, ',', '.') }}</td>
                                <td class="text-right">
                                    <div class="inline-flex justify-end gap-1">
                                        @can('ver-recibos')
                                            <x-ui.button variant="secondary" size="sm" icon="eye"
                                                href="{{ route('recibos.pdf', $recibo->id_recibo) }}"
                                                target="_blank" rel="noopener"
                                                title="Ver recibo" />
                                        @endcan
                                        @can('editar-recibos')
                                            <x-ui.button variant="secondary" size="sm" icon="pencil-square"
                                                wire:click="editar({{ $recibo->id_recibo }})"
                                                title="Editar" />
                                        @endcan
                                        @can('eliminar-recibos')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$recibo->id_recibo]"
                                                mensaje="¿Eliminar el recibo de {{ $recibo->empleado?->apellido }}, {{ $recibo->empleado?->nombre }}?"
                                                detalle="Neto: ${{ number_format($recibo->monto, 2, ',', '.') }}."
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="7" message="No hay recibos registrados." icon="document-text" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $recibos->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-recibos', 'editar-recibos'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$recibo_id ? 'Editar recibo' : 'Nuevo recibo'"
            :icon="$recibo_id ? 'pencil-square' : 'plus'"
            size="lg"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <label for="id_empleado" class="mb-1.5 block text-sm font-semibold text-tinta">Empleado <span class="text-tierra">*</span></label>
                        <select id="id_empleado" wire:model="id_empleado"
                            class="form-input @error('id_empleado') border-tierra bg-tierra-suave @enderror">
                            <option value="">Seleccione...</option>
                            @foreach($empleados as $emp)
                                <option value="{{ $emp->id_empleado }}" wire:key="option-{{ $emp->id_empleado }}">{{ $emp->apellido }}, {{ $emp->nombre }}</option>
                            @endforeach
                        </select>
                        @error('id_empleado') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="fecha_emision" class="mb-1.5 block text-sm font-semibold text-tinta">Fecha Emisión <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="date" id="fecha_emision" wire:model="fecha_emision"
                            class="form-input @error('fecha_emision') border-tierra bg-tierra-suave @enderror">
                        @error('fecha_emision') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="monto_bruto" class="mb-1.5 block text-sm font-semibold text-tinta">Monto Bruto <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="number" id="monto_bruto" wire:model.live="monto_bruto" step="0.01"
                            class="form-input @error('monto_bruto') border-tierra bg-tierra-suave @enderror"
                            placeholder="0.00">
                        @error('monto_bruto') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="descuentos" class="mb-1.5 block text-sm font-semibold text-tinta">Descuentos</label>
                        <input autocomplete="off" type="number" id="descuentos" wire:model.live="descuentos" step="0.01"
                            class="form-input @error('descuentos') border-tierra bg-tierra-suave @enderror"
                            placeholder="0.00" value="0">
                        @error('descuentos') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="monto" class="mb-1.5 block text-sm font-semibold text-tinta">Monto Neto</label>
                        <input autocomplete="off" type="text" id="monto"
                            class="form-input border-arena bg-corteza-suave font-semibold text-tinta"
                            value="{{ isset($monto) ? '$' . number_format($monto, 2, ',', '.') : '' }}" readonly>
                    </div>

                    <div class="md:col-span-2">
                        <label for="observaciones" class="mb-1.5 block text-sm font-semibold text-tinta">Observaciones</label>
                        <textarea id="observaciones" wire:model="observaciones" rows="2"
                            class="form-input @error('observaciones') border-tierra bg-tierra-suave @enderror"
                            placeholder="Observaciones"></textarea>
                        @error('observaciones') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $recibo_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
