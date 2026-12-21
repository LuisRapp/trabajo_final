<div class="page-shell">
    <x-ui.page-header
        title="Sugerencias de mantenimiento"
        description="Máquinas al 90% o más del umbral en un día apto. Creá la orden para aprovechar el día no operativo."
        icon="wrench-screwdriver"
    />

    @if (session()->has('message'))
        <x-ui.alert variant="success" class="mb-6">{{ session('message') }}</x-ui.alert>
    @endif

    @if (session()->has('error'))
        <x-ui.alert variant="danger" class="mb-6" :dismissible="false">{{ session('error') }}</x-ui.alert>
    @endif

    <x-ui.card class="overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-arena px-5 py-4">
            <div>
                <h2 class="type-card-title">{{ $notificacion->lote?->nombre ?? $notificacion->lote?->propietario ?? 'Lote' }}</h2>
                <p class="mt-0.5 text-xs text-tinta-suave">
                    @if ($diaApto)
                        Día apto: <span class="font-semibold text-tinta">{{ \Carbon\Carbon::parse($diaApto)->format('d/m/Y') }}</span>
                    @else
                        Sin día apto en la ventana actual.
                    @endif
                </p>
            </div>
        </div>

        @if (count($maquinarias) > 0)
            <div class="p-0">
                <x-ui.table-container>
                    <table class="data-table">
                        <tbody class="divide-y divide-arena">
                            @foreach ($maquinarias as $maquina)
                                <tr wire:key="maquina-{{ $maquina['id_maquinaria'] }}" class="bg-white">
                                    <td class="px-4 py-3">
                                        <h6 class="type-card-title">{{ $maquina['nombre'] }}</h6>
                                        <p class="text-xs text-tinta-suave">{{ $maquina['motivo'] }}</p>
                                    </td>
                                    <td class="px-3 py-3 text-right">
                                        <x-ui.badge variant="warning">{{ $maquina['porcentaje'] }}%</x-ui.badge>
                                    </td>
                                    <td class="px-3 py-3 text-right">
                                        @can('crear-mantenimientos')
                                            <x-ui.button
                                                variant="primary"
                                                size="sm"
                                                icon="plus"
                                                wire:click="crearOrden({{ $maquina['id_maquinaria'] }})"
                                            >
                                                Crear orden
                                            </x-ui.button>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-ui.table-container>
            </div>
        @else
            <x-empty-state message="No hay máquinas pendientes de mantenimiento en este lote." icon="wrench-screwdriver" />
        @endif
    </x-ui.card>
</div>
