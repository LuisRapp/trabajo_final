<div class="page-shell">
    <x-ui.page-header title="Cargas" icon="truck" description="Cargas registradas con su lote, categoría y chofer.">
        <x-slot:actions>
            @canany(['crear-cargas', 'editar-cargas'])
                <x-ui.button variant="primary" icon="plus" wire:click="nuevo">
                    Nueva carga
                </x-ui.button>
            @endcanany
        </x-slot:actions>
    </x-ui.page-header>

    @if (session()->has('message'))
        <x-ui.alert variant="success" class="mb-5">
            {{ session('message') }}
        </x-ui.alert>
    @endif

    <x-ui.card class="overflow-hidden">
        <div class="p-4">
            <div class="mb-4 flex items-center gap-2 rounded-sm border border-arena bg-white px-3 py-2">
                <flux:icon.magnifying-glass class="size-4 shrink-0 text-tinta-suave" />
                <input autocomplete="off" type="text" wire:model.live.debounce.400ms="busqueda"
                    class="flex-1 border-0 bg-transparent text-sm text-tinta placeholder:text-tinta-suave focus:ring-0 focus:outline-none"
                    placeholder="Buscar por lote, ticket, cliente, chofer o fecha...">
            </div>

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Lote</th>
                            <th>Categoría</th>
                            <th>Chofer</th>
                            <th>Parte Diario</th>
                            <th>Ticket</th>
                            <th class="text-right">Bruto</th>
                            <th class="text-right">Tara (kg)</th>
                            <th class="text-right">Neto</th>
                            <th>Destino</th>
                            <th>Fecha</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($cargas as $carga)
                            <tr wire:key="row-{{ $carga->id_carga }}">
                                <td><x-ui.badge variant="neutral">{{ $carga->id_carga }}</x-ui.badge></td>
                                <td class="text-tinta-suave">{{ $carga->lote->propietario ?? ('Lote #'.$carga->lote->id_lote) }}</td>
                                <td class="text-tinta-suave">{{ $carga->categoriaMadera->nombre ?? '-' }}</td>
                                <td class="text-tinta-suave">
                                    @if($carga->chofer)
                                        {{ $carga->chofer->apellido }} {{ $carga->chofer->nombre }}
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="text-tinta-suave">{{ $carga->id_parte_diario ?? '-' }}</td>
                                <td class="text-tinta-suave">{{ $carga->ticket ?? '-' }}</td>
                                <td class="text-right text-tinta-suave">{{ number_format($carga->peso_bruto ?? 0, 2) }}</td>
                                <td class="text-right text-tinta-suave">{{ number_format($carga->tara ?? 0, 2) }}</td>
                                <td class="text-right font-semibold text-tinta">{{ number_format($carga->peso_neto ?? 0, 2) }}</td>
                                <td class="text-tinta-suave">{{ $carga->cliente->razon_social ?? '-' }}</td>
                                <td class="text-tinta-suave">{{ \Carbon\Carbon::parse($carga->fecha_carga)->format('d/m/Y') }}</td>
                                <td class="text-right">
                                    <div class="inline-flex items-center justify-end gap-1">
                                        @can('editar-cargas')
                                        <x-ui.button variant="secondary" size="sm" icon="pencil-square" wire:click="editar({{ $carga->id_carga }})" title="Editar" />
                                        @endcan
                                        @can('eliminar-cargas')
                                        <x-ui.confirmador accion="eliminar" :parametros="[$carga->id_carga]"
                                            mensaje="¿Eliminar la carga del {{ \Carbon\Carbon::parse($carga->fecha_carga)->format('d/m/Y') }}?"
                                            detalle="El movimiento queda registrado en la auditoría."
                                        />
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <x-empty-state :colspan="12" message="No hay cargas registradas." icon="truck" />
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>

            @if($cargas->hasPages())
                <div class="mt-6 flex items-center justify-between">
                    <div class="text-sm text-tinta-suave">
                        Mostrando <span class="font-semibold">{{ $cargas->firstItem() }}</span> a
                        <span class="font-semibold">{{ $cargas->lastItem() }}</span> de
                        <span class="font-semibold">{{ $cargas->total() }}</span> cargas
                    </div>
                    <nav class="flex gap-1">
                        @if ($cargas->onFirstPage())
                            <span class="rounded-sm bg-corteza-suave px-3 py-2 text-sm text-tinta-suave">Anterior</span>
                        @else
                            <button wire:click="previousPage" class="rounded-sm border border-arena bg-blanco px-3 py-2 text-sm text-tinta transition-colors hover:bg-corteza-suave">Anterior</button>
                        @endif

                        @foreach ($cargas->getUrlRange(1, $cargas->lastPage()) as $page => $url)
                            @if ($page == $cargas->currentPage())
                                <span class="rounded-sm bg-pino px-3 py-2 text-sm text-blanco" wire:key="page-{{ $page }}">{{ $page }}</span>
                            @else
                                <button wire:click="gotoPage({{ $page }})" class="rounded-sm border border-arena bg-blanco px-3 py-2 text-sm text-tinta transition-colors hover:bg-corteza-suave" wire:key="page-{{ $page }}">{{ $page }}</button>
                            @endif
                        @endforeach

                        @if ($cargas->hasMorePages())
                            <button wire:click="nextPage" class="rounded-sm border border-arena bg-blanco px-3 py-2 text-sm text-tinta transition-colors hover:bg-corteza-suave">Siguiente</button>
                        @else
                            <span class="rounded-sm bg-corteza-suave px-3 py-2 text-sm text-tinta-suave">Siguiente</span>
                        @endif
                    </nav>
                </div>
            @endif
        </div>
    </x-ui.card>

    @canany(['crear-cargas', 'editar-cargas'])
        <x-ui.slide-over
            :show="$tab_activo === 'nuevo'"
            :title="$carga_id ? 'Editar carga' : 'Nueva carga'"
            :icon="$carga_id ? 'pencil-square' : 'plus'"
            size="xl"
            close="cerrarPanel"
        >
            <form autocomplete="off" wire:submit.prevent="guardar">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label for="id_lote" class="mb-1.5 block text-sm font-semibold text-tinta">Lote <span class="text-tierra">*</span></label>
                        <x-ui.combobox modelo="id_lote" :opciones="$opcionesLotes" :seleccion="$id_lote"
                            placeholder="{{ $lotes->isEmpty() ? 'No hay lotes en proceso' : 'Elegí el lote...' }}" />
                        @error('id_lote') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="id_categoria_madera" class="mb-1.5 block text-sm font-semibold text-tinta">Categoría Madera</label>
                        <x-ui.combobox modelo="id_categoria_madera" :opciones="$opcionesCategorias" :seleccion="$id_categoria_madera"
                            placeholder="Elegí la categoría..." />
                        @error('id_categoria_madera') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="id_cliente" class="mb-1.5 block text-sm font-semibold text-tinta">Cliente</label>
                        <x-ui.combobox modelo="id_cliente" :opciones="$opcionesClientes" :seleccion="$id_cliente"
                            placeholder="Elegí el cliente..." />
                        @error('id_cliente') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="id_chofer" class="mb-1.5 block text-sm font-semibold text-tinta">Chofer</label>
                        <x-ui.combobox modelo="id_chofer" :opciones="$opcionesChoferes" :seleccion="$id_chofer"
                            :deshabilitado="! $id_cliente"
                            placeholder="{{ $id_cliente ? 'Elegí el chofer...' : 'Primero elegí el cliente' }}" />
                        @error('id_chofer') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="id_parte_diario" class="mb-1.5 block text-sm font-semibold text-tinta">Parte Diario</label>
                        <x-ui.combobox modelo="id_parte_diario" :opciones="$opcionesPartes" :seleccion="$id_parte_diario"
                            placeholder="Sin parte asociado" />
                        @error('id_parte_diario') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="ticket" class="mb-1.5 block text-sm font-semibold text-tinta">Ticket</label>
                        <input autocomplete="off" type="text" id="ticket" wire:model="ticket" maxlength="20"
                            class="form-input @error('ticket') border-tierra bg-tierra-suave @enderror">
                        @error('ticket') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>

                    <div class="md:col-span-2">
                        <label for="fecha_carga" class="mb-1.5 block text-sm font-semibold text-tinta">Fecha Carga <span class="text-tierra">*</span></label>
                        <input autocomplete="off" type="date" id="fecha_carga" wire:model="fecha_carga" max="{{ now()->toDateString() }}"
                            class="form-input @error('fecha_carga') border-tierra bg-tierra-suave @enderror">
                        @error('fecha_carga') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div>
                        <label for="peso_bruto" class="mb-1.5 block text-sm font-semibold text-tinta">Peso Bruto (kg)</label>
                        <input autocomplete="off" type="number" id="peso_bruto" wire:model.live.debounce.400ms="peso_bruto" step="0.1" min="0"
                            class="form-input @error('peso_bruto') border-tierra bg-tierra-suave @enderror">
                        @error('peso_bruto') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="tara" class="mb-1.5 block text-sm font-semibold text-tinta">Tara (kg)</label>
                        <input autocomplete="off" type="number" id="tara" wire:model.live.debounce.400ms="tara" step="0.1" min="0"
                            class="form-input @error('tara') border-tierra bg-tierra-suave @enderror">
                        @error('tara') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="peso_neto" class="mb-1.5 block text-sm font-semibold text-pino">Peso Neto (kg) <span class="text-xs font-normal">calculado</span></label>
                        <input autocomplete="off" type="text" id="peso_neto" readonly
                            value="{{ is_numeric($peso_neto) ? number_format((float) $peso_neto, 2, '.', '') : '0.00' }}"
                            class="form-input cursor-not-allowed bg-corteza-suave font-semibold text-tinta">
                        @error('peso_neto') <p class="mt-1 text-xs text-tierra">{{ $message }}</p> @enderror
                    </div>
                </div>
            </form>

            <x-slot:footer>
                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarPanel">
                    Cancelar
                </x-ui.button>
                <x-ui.button variant="primary" icon="check" wire:click="guardar">
                    {{ $carga_id ? 'Actualizar' : 'Guardar' }}
                </x-ui.button>
            </x-slot:footer>
        </x-ui.slide-over>
    @endcanany
</div>
