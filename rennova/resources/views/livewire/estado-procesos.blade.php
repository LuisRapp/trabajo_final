<div class="page-shell" wire:poll.60s="refrescar">
    @if (session()->has('message'))
        <x-ui.alert variant="success" class="mb-4">{{ session('message') }}</x-ui.alert>
    @endif

    @if (session()->has('error'))
        <x-ui.alert variant="danger" class="mb-4" :dismissible="false">{{ session('error') }}</x-ui.alert>
    @endif

    <x-ui.card class="mb-6">
        <x-ui.card-header title="Automatizaciones programadas" icon="bolt">
            <x-slot:actions>
                <a href="{{ route('configuracion-mantenimiento.index') }}" class="text-xs font-medium text-pino hover:underline">
                    Editar frecuencias
                </a>
            </x-slot:actions>
        </x-ui.card-header>

        <x-ui.table-container>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Tarea</th>
                        <th>Frecuencia</th>
                        <th>Próxima / Última ejecución</th>
                        <th>Resultado</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($procesos as $proceso)
                        <tr wire:key="proceso-{{ $proceso['comando'] }}">
                            <td>
                                <div class="font-medium text-tinta">{{ $proceso['nombre'] }}</div>
                                <div class="text-xs text-tinta-suave">{{ $proceso['descripcion'] }}</div>
                                @if (! empty($proceso['detalle']))
                                    <div class="text-xs text-tinta-suave">{{ $proceso['detalle'] }}</div>
                                @endif
                                <div class="font-mono text-xs text-arena-oscura">{{ $proceso['comando'] }}</div>
                            </td>
                            <td class="whitespace-nowrap">
                                <code class="rounded-sm bg-corteza-suave px-1.5 py-0.5 font-mono text-xs text-tinta">{{ $proceso['cron'] }}</code>
                                @if ($proceso['editable'])
                                    <span class="ml-1 inline-flex items-center rounded-sm bg-pino-suave px-2 py-0.5 text-xs font-semibold text-pino">editable</span>
                                @endif
                            </td>
                            <td class="text-tinta-suave">
                                <div>{{ $proceso['proximo'] ?? '—' }}</div>
                                <div class="text-xs text-arena-oscura">{{ $proceso['ultima_at']?->format('d/m/Y H:i') ?? '—' }}</div>
                            </td>
                            <td>
                                @if ($proceso['ultimo_estado'] === 'ok')
                                    <x-ui.badge variant="success">OK</x-ui.badge>
                                    @if ($proceso['duracion_ms'])
                                        <span class="ml-1 whitespace-nowrap text-xs text-tinta-suave">{{ $proceso['duracion_ms'] }} ms</span>
                                    @endif
                                @elseif ($proceso['ultimo_estado'] === 'error')
                                    <x-ui.badge variant="danger" title="{{ $proceso['ultimo_motivo'] }}">Error</x-ui.badge>
                                    <div class="mt-1 max-w-xs truncate text-xs text-tierra" title="{{ $proceso['ultimo_motivo'] }}">
                                        {{ $proceso['ultimo_motivo'] }}
                                    </div>
                                @elseif ($proceso['ultimo_estado'] === 'skipped')
                                    <x-ui.badge variant="neutral">Omitida</x-ui.badge>
                                @else
                                    <span class="text-xs text-tinta-suave">Sin ejecuciones</span>
                                @endif
                                @if (! empty($proceso['atrasado']))
                                    <div class="mt-1">
                                        <x-ui.badge variant="warning" title="Última corrida esperada: {{ $proceso['ultima_esperada'] ?? '—' }}">Atrasado</x-ui.badge>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-ui.table-container>
    </x-ui.card>

    <div class="grid gap-6">
        <x-ui.card>
            <x-ui.card-header title="Sincronización climática por lote" icon="cloud" />

            @if (empty($climaPorLote))
                <div class="px-4 py-6 text-sm text-tinta-suave">
                    No hay lotes activos para monitorear.
                </div>
            @else
                <x-ui.table-container>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Lote</th>
                                <th>Estado hoy</th>
                                <th>Decisión</th>
                                <th class="text-right">Días no op. · Déficit</th>
                                <th>Última sync</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($climaPorLote as $fila)
                                <tr wire:key="clima-{{ $fila['lote'] }}">
                                    <td class="text-tinta">{{ $fila['lote'] }}</td>
                                    <td>
                                        @if (! $fila['con_coordenadas'])
                                            <x-ui.badge variant="warning">Sin coordenadas</x-ui.badge>
                                        @elseif ($fila['api_error'])
                                            <x-ui.badge variant="warning" title="{{ $fila['api_error'] }}">{{ $fila['estado_operativo'] ?? 'FALLBACK' }}</x-ui.badge>
                                        @elseif ($fila['estado_operativo'] === 'INACTIVO')
                                            <x-ui.badge variant="danger">INACTIVO</x-ui.badge>
                                        @else
                                            <x-ui.badge variant="success">{{ $fila['estado_operativo'] ?? 'OPERATIVO' }}</x-ui.badge>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($fila['decision_label'])
                                            <x-ui.badge variant="{{ $fila['decision_label'] === 'Priorizar' ? 'danger' : ($fila['decision_label'] === 'Reprogramar' ? 'neutral' : ($fila['decision_label'] === 'Compensar' ? 'warning' : 'success')) }}">
                                                {{ $fila['decision_label'] }}
                                            </x-ui.badge>
                                        @else
                                            <span class="text-xs text-tinta-suave">Sin decisión</span>
                                        @endif
                                    </td>
                                    <td class="text-right tabular-nums text-tinta-suave">
                                        {{ $fila['decision_dias'] ?? '—' }}
                                        <span class="block text-xs text-arena-oscura">
                                            {{ $fila['decision_deficit'] !== null
                                                ? number_format((float) $fila['decision_deficit'], 0, ',', '.').' tn'
                                                : '—' }}
                                        </span>
                                    </td>
                                    <td class="text-tinta-suave">{{ $fila['actualizado'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-ui.table-container>
            @endif
        </x-ui.card>

        <x-ui.card>
            <x-ui.card-header title="Cola de trabajos" icon="queue-list">
                <x-slot:actions>
                    <x-ui.badge variant="{{ $cola['fallidos'] ? 'danger' : 'success' }}">
                        {{ $cola['pendientes'] }} pendientes
                    </x-ui.badge>
                </x-slot:actions>
            </x-ui.card-header>

            @if (empty($cola['fallidos']))
                <div class="flex items-center gap-2 px-4 py-6 text-sm text-tinta-suave">
                    <flux:icon.check-circle class="size-5 text-musgo" />
                    Sin trabajos fallidos. Los procesos encolados se están ejecutando con normalidad.
                </div>
            @else
                <x-ui.table-container>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Trabajo</th>
                                <th>Motivo</th>
                                <th>Fallido</th>
                                <th class="text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($cola['fallidos'] as $job)
                                <tr wire:key="job-{{ $job['uuid'] }}">
                                    <td class="font-mono text-xs text-tinta">
                                        {{ $job['nombre'] ?? 'Job #'.$job['id'] }}
                                    </td>
                                    <td class="text-xs text-tierra" title="{{ $job['error'] }}">
                                        {{ \Illuminate\Support\Str::limit($job['error'], 70) }}
                                    </td>
                                    <td class="text-xs text-tinta-suave">{{ $job['fallido_en'] }}</td>
                                    <td>
                                        <div class="flex justify-end gap-1.5">
                                            <x-ui.button type="button" size="sm" variant="secondary" icon="arrow-path"
                                                wire:click="reintentarJob('{{ $job['uuid'] }}')"
                                                wire:loading.attr="disabled"
                                                title="Reintentar trabajo">
                                                Reintentar
                                            </x-ui.button>
                                            <x-ui.confirmador
                                                accion="descartarJob"
                                                :parametros="[$job['uuid']]"
                                                mensaje="¿Descartar este trabajo fallido?"
                                                detalle="Se borra de la cola de fallidos y no se puede recuperar."
                                                titulo="Descartar trabajo"
                                                etiqueta="Descartar"
                                                texto="Descartar"
                                                variante="danger"
                                                icono="trash"
                                                tituloBoton="Descartar trabajo"
                                            />
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </x-ui.table-container>
            @endif
        </x-ui.card>
    </div>
</div>
