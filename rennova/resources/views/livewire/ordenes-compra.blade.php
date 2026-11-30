<div class="page-shell">
    <x-ui.page-header
        title="Órdenes de compra"
        description="El documento que respalda la compra de insumos. Al registrar el ingreso, el stock queda imputado a la orden y se conoce el costo real."
        icon="shopping-cart"
    />

    @if (session()->has('message'))
        <x-ui.alert variant="success" class="mb-4">{{ session('message') }}</x-ui.alert>
    @endif

    @if (session()->has('error'))
        <x-ui.alert variant="danger" class="mb-4" :dismissible="false">{{ session('error') }}</x-ui.alert>
    @endif

    @php
        $fmt = fn ($v) => number_format((float) $v, 2, ',', '.');
        $variante = fn ($estado) => match ($estado) {
            'enviada' => 'info',
            'recibida_parcial' => 'warning',
            'recibida' => 'success',
            'cerrada' => 'neutral',
            default => 'neutral',
        };
    @endphp

    @if (!$ordenSeleccionada)
        <x-ui.card class="overflow-hidden">
            <x-ui.card-header title="Últimas órdenes" icon="shopping-cart" />

            <div class="border-b border-arena px-6 py-4">
                <div class="w-full sm:w-64">
                    <label for="estado" class="mb-1.5 block text-sm font-semibold text-tinta">Estado</label>
                    <select id="estado" class="form-input" wire:model.live="estado">
                        <option value="">Todas</option>
                        @foreach (\App\Models\OrdenCompra::estados() as $valor => $etiqueta)
                            <option value="{{ $valor }}">{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Número</th>
                            <th>Origen</th>
                            <th>Proveedor</th>
                            <th>Enviada</th>
                            <th>Estado</th>
                            <th class="text-right">Estimado</th>
                            <th class="text-right">Real</th>
                            <th class="text-center">Ver</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($ordenes as $orden)
                            <tr wire:key="oc-{{ $orden->id }}">
                                <td><strong>{{ $orden->numero ?? '#'.$orden->id }}</strong></td>
                                <td class="text-xs text-tinta-suave">
                                    {{ $orden->origen_tipo === 'propuesta_asignacion' ? 'Propuesta #'.$orden->origen_id : ucfirst(str_replace('_', ' ', $orden->origen_tipo)) }}
                                </td>
                                <td class="text-xs">{{ $orden->proveedor->nombre ?? '-' }}</td>
                                <td class="text-xs text-tinta-suave">{{ $orden->fecha_envio?->format('d/m/Y') }}</td>
                                <td><x-ui.badge variant="{{ $variante($orden->estado) }}">{{ $orden->estado_label }}</x-ui.badge></td>
                                <td class="text-right text-xs">${{ $fmt($orden->total_estimado) }}</td>
                                <td class="text-right text-xs">{{ $orden->total_real > 0 ? '$'.$fmt($orden->total_real) : '-' }}</td>
                                <td class="text-center">
                                    <x-ui.button size="sm" variant="ghost" icon="eye" wire:click="seleccionar({{ $orden->id }})" title="Ver" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-12 text-center text-tinta-suave">
                                    No hay órdenes para el filtro seleccionado.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </x-ui.table-container>
        </x-ui.card>
    @else
        <x-ui.card class="overflow-hidden">
            <x-ui.card-header
                :title="'Orden '.($ordenSeleccionada->numero ?? '#'.$ordenSeleccionada->id)"
                icon="shopping-cart"
            >
                <x-slot:actions>
                    <x-ui.button variant="secondary" size="sm" icon="arrow-left" wire:click="volver">Volver</x-ui.button>
                </x-slot:actions>
            </x-ui.card-header>

            <div class="space-y-4 p-6">
                <div class="grid gap-4 sm:grid-cols-4">
                    <div>
                        <div class="text-xs text-tinta-suave">Estado</div>
                        <div class="mt-1"><x-ui.badge variant="{{ $variante($ordenSeleccionada->estado) }}">{{ $ordenSeleccionada->estado_label }}</x-ui.badge></div>
                    </div>
                    <div>
                        <div class="text-xs text-tinta-suave">Proveedor</div>
                        <div class="text-sm font-medium text-tinta">{{ $ordenSeleccionada->proveedor->nombre ?? 'Sin definir' }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-tinta-suave">Total estimado</div>
                        <div class="text-sm font-medium text-tinta">${{ $fmt($ordenSeleccionada->total_estimado) }}</div>
                    </div>
                    <div>
                        <div class="text-xs text-tinta-suave">Total real (ingresado)</div>
                        <div class="text-sm font-medium {{ $ordenSeleccionada->total_real > 0 && $ordenSeleccionada->total_real > $ordenSeleccionada->total_estimado ? 'text-tierra' : 'text-tinta' }}">
                            {{ $ordenSeleccionada->total_real > 0 ? '$'.$fmt($ordenSeleccionada->total_real) : 'Sin ingresos' }}
                        </div>
                    </div>
                </div>

                <div>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Insumo</th>
                                <th class="text-right">Pedido</th>
                                <th class="text-right">Recibido</th>
                                <th class="text-right">Pendiente</th>
                                <th class="text-right">Precio est.</th>
                                <th class="text-right">Precio real</th>
                                <th class="w-64">Registrar ingreso</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($ordenSeleccionada->items as $item)
                                @php
                                    $recibida = $item->cantidadRecibida($ordenSeleccionada->movimientos);
                                    $precioReal = $item->precioReal($ordenSeleccionada->movimientos);
                                    $pendiente = max(0, (float) $item->cantidad_pedida - $recibida);
                                    $unidad = $item->insumo->unidadMedida->nombre ?? '';
                                @endphp
                                <tr wire:key="oc-item-{{ $item->id }}">
                                    <td class="font-medium text-tinta">{{ $item->insumo->nombre ?? 'Insumo' }}</td>
                                    <td class="text-right text-xs">{{ $fmt($item->cantidad_pedida) }} {{ $unidad }}</td>
                                    <td class="text-right text-xs">{{ $fmt($recibida) }} {{ $unidad }}</td>
                                    <td class="text-right text-xs {{ $pendiente > 0 ? 'text-tierra' : 'text-pino' }}">
                                        {{ $pendiente > 0 ? $fmt($pendiente) : 'completo' }}
                                    </td>
                                    <td class="text-right text-xs">{{ $item->precio_estimado !== null ? '$'.$fmt($item->precio_estimado) : '-' }}</td>
                                    <td class="text-right text-xs">{{ $precioReal !== null ? '$'.$fmt($precioReal) : '-' }}</td>
                                    <td>
                                        @if ($pendiente > 0 && ! $ordenSeleccionada->estaCerrada())
                                            <div class="flex items-end gap-1">
                                                <div class="w-20">
                                                    <input autocomplete="off" type="number" step="0.01" min="0.01"
                                                        class="form-input text-xs"
                                                        placeholder="Cant."
                                                        wire:model="cantidades.{{ $item->id_insumo }}">
                                                </div>
                                                <div class="w-24">
                                                    <input autocomplete="off" type="number" step="0.01" min="0"
                                                        class="form-input text-xs"
                                                        placeholder="Precio"
                                                        wire:model="precios.{{ $item->id_insumo }}">
                                                </div>
                                                <x-ui.button size="sm" variant="secondary" icon="arrow-down-tray"
                                                    wire:click="recibir({{ $item->id_insumo }})"
                                                    wire:loading.attr="disabled">Ingresar</x-ui.button>
                                            </div>
                                        @elseif ($ordenSeleccionada->estaCerrada())
                                            <span class="text-xs text-tinta-suave">Orden cerrada</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="flex items-center justify-between gap-3">
                    <p class="text-xs text-tinta-suave">
                        Lo recibido y el precio real salen de los ingresos de stock imputados a esta orden.
                        El precio real es el promedio ponderado de todas las entregas.
                    </p>

                    @can('gestionar-ordenes-compra')
                        @if (! $ordenSeleccionada->estaCerrada())
                            <x-ui.confirmador
                                accion="cerrar"
                                mensaje="¿Cerrar la orden {{ $ordenSeleccionada->numero }}?"
                                detalle="No se van a poder registrar más ingresos contra esta orden."
                                titulo="Cerrar orden"
                                etiqueta="Cerrar orden"
                                texto="Cerrar orden"
                                variante="secondary"
                                icono="lock-closed"
                                tituloBoton="Cerrar la orden"
                            />
                        @else
                            <x-ui.confirmador
                                accion="reabrir"
                                mensaje="¿Reabrir la orden {{ $ordenSeleccionada->numero }}?"
                                detalle="Vuelve a aceptar ingresos contra esta orden."
                                titulo="Reabrir orden"
                                etiqueta="Reabrir orden"
                                texto="Reabrir orden"
                                variante="secondary"
                                icono="arrow-uturn-left"
                                tituloBoton="Reabrir la orden"
                            />
                        @endif
                    @endcan
                </div>
            </div>
        </x-ui.card>
    @endif
</div>
