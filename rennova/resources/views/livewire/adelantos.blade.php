<div class="page-shell">
    <x-ui.page-header
        title="Adelantos"
        description="Adelantos de sueldo con su tope legal y descuento en la liquidación."
        icon="banknotes"
    >
        <x-slot:actions>
            @canany(['crear-adelantos', 'editar-adelantos'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nuevo adelanto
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
                    placeholder="Buscar por empleado, monto o fecha..."
                    wire:model.live.debounce.400ms="busqueda">
            </div>

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Empleado</th>
                            <th class="text-right">Monto</th>
                            <th class="text-right">Saldo</th>
                            <th>Fecha Adelanto</th>
                            <th>Estado</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse (($adelantos ?? []) as $adelanto)
                            <tr wire:key="row-{{ $adelanto->id_adelanto }}">
                                <td><x-ui.badge variant="neutral">{{ $adelanto->id_adelanto }}</x-ui.badge></td>
                                <td class="font-medium text-tinta">{{ $adelanto->empleado?->apellido ?? 'N/A' }}, {{ $adelanto->empleado?->nombre ?? '' }}</td>
                                <td class="text-right text-tinta-suave">${{ number_format($adelanto->monto, 2, ',', '.') }}</td>
                                <td class="text-right {{ $adelanto->saldoPendiente() > 0 ? 'font-semibold text-tierra' : 'text-tinta-suave' }}">${{ number_format($adelanto->saldoPendiente(), 2, ',', '.') }}</td>
                                <td class="text-tinta-suave">{{ $adelanto->fecha_emision ? \Carbon\Carbon::parse($adelanto->fecha_emision)->format('d/m/Y') : 'N/A' }}</td>
                                <td>
                                    @if($adelanto->estado === 'pendiente')
                                        <x-ui.badge variant="warning">Pendiente</x-ui.badge>
                                    @elseif($adelanto->estado === 'pagado')
                                        <x-ui.badge variant="success">Pagado</x-ui.badge>
                                    @else
                                        <x-ui.badge variant="neutral">{{ ucfirst($adelanto->estado ?? '—') }}</x-ui.badge>
                                    @endif
                                </td>
                                <td class="text-right">
                                    <div class="inline-flex justify-end gap-1">
                                        @can('editar-adelantos')
                                            <x-ui.button variant="secondary" size="sm" icon="pencil-square"
                                                wire:click="editar({{ $adelanto->id_adelanto }})"
                                                title="Editar" />
                                        @endcan
                                        @can('eliminar-adelantos')
                                            <x-ui.confirmador accion="eliminar" :parametros="[$adelanto->id_adelanto]"
                                                mensaje="¿Eliminar el adelanto de {{ $adelanto->empleado?->apellido }}, {{ $adelanto->empleado?->nombre }}?"
                                                detalle="Monto: ${{ number_format($adelanto->monto, 2, ',', '.') }}."
                                            />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="7" message="No hay adelantos registrados." icon="banknotes" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            <div class="mt-4">
                {{ $adelantos->links() }}
            </div>
        </div>
    </x-ui.card>

    @canany(['crear-adelantos', 'editar-adelantos'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$adelanto_id ? 'Editar adelanto' : 'Nuevo adelanto'"
            :icon="$adelanto_id ? 'pencil-square' : 'plus'"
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
                            @foreach(($empleados ?? []) as $empleado)
                                <option value="{{ $empleado->id_empleado }}" wire:key="option-{{ $empleado->id_empleado }}">{{ $empleado->apellido }}, {{ $empleado->nombre }}</option>
                            @endforeach
                        </select>
                        @error('id_empleado') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="monto" class="mb-1.5 block text-sm font-semibold text-tinta">Monto <span class="text-tierra">*</span></label>
                        <div class="flex items-center">
                            <span class="rounded-l-sm border border-r-0 border-arena bg-corteza-suave px-3 py-2 text-sm font-semibold text-tinta-suave">$</span>
                            <input autocomplete="off" type="number" id="monto" wire:model="monto" step="0.1" min="0"
                                class="form-input rounded-l-none @error('monto') border-tierra bg-tierra-suave @enderror"
                                placeholder="0.00">
                        </div>
                        @error('monto') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="fecha_emision" class="mb-1.5 block text-sm font-semibold text-tinta">Fecha de Adelanto <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="date" id="fecha_emision" wire:model="fecha_emision"
                            class="form-input @error('fecha_emision') border-tierra bg-tierra-suave @enderror">
                        @error('fecha_emision') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $adelanto_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
