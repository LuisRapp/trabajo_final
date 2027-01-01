@php use App\Enums\EstadoPropuesta; @endphp
<div class="page-shell">
    @if(!empty($loteId))
        @php $loteActual = $this->loteParaGenerar; @endphp
        <x-ui.page-header
            title="Sugerencias de asignación"
            :description="'Lote #' . $loteId . '. El lote tiene que estar activo: al confirmar una propuesta pasa a en proceso.'"
            icon="sparkles"
        >
            <x-slot:actions>
                <a class="btn-secondary" href="{{ route('lotes.ficha', ['loteId' => $loteId]) }}">
                    <flux:icon.arrow-left class="size-4" />
                    Volver al lote
                </a>
            </x-slot:actions>
        </x-ui.page-header>

        @if ($loteActual && $loteActual->estado !== 'activo')
            <p class="mb-4 text-xs text-tierra">
                El lote está {{ str_replace('_', ' ', $loteActual->estado) }}: no se pueden generar propuestas nuevas.
            </p>
        @endif
    @endif

    @if(empty($loteId))
        <x-ui.page-header
            title="Propuestas de asignación"
            description="Se generan a partir del histórico. Confirmá una para cargar las asignaciones del lote."
            icon="sparkles"
        />

        <x-tab-nav :tabs="[
            ['value' => true, 'label' => 'Propuestas', 'icon' => 'bolt', 'set' => ['mostrar_listado', true]],
            ['value' => false, 'label' => 'Detalle / Confirmar', 'icon' => 'clipboard-document-list', 'set' => ['mostrar_listado', false], 'disabled' => ! $selected_proposal_id],
        ]" :activeTab="$mostrar_listado" tabProperty="mostrar_listado" />
    @endif

    @if (session()->has('message'))
        <x-ui.alert variant="success" class="mb-5">
            {{ session('message') }}
        </x-ui.alert>
    @endif
    @if (session()->has('error'))
        <x-ui.alert variant="danger" class="mb-5">
            {{ session('error') }}
        </x-ui.alert>
    @endif

    <div>
        <div class="{{ $mostrar_listado ? '' : 'hidden' }}">
            <x-ui.card class="overflow-hidden">
                <x-ui.card-header title="Propuestas Automáticas" icon="sparkles">
                    <x-slot:actions>
                        @if(empty($loteId))
                            <a class="btn-secondary" href="{{ route('asignaciones-lote.index') }}">
                                <flux:icon.arrow-left class="size-4" />
                                Volver a Asignación manual
                            </a>
                            @canany(['crear-propuestas-asignacion', 'editar-propuestas-asignacion'])
                            <x-ui.button variant="ghost" size="sm" icon="arrow-path" wire:click="refreshProposals" :disabled="$guardando">
                                Refrescar
                            </x-ui.button>
                            @endcanany
                        @endif
                    </x-slot:actions>
                </x-ui.card-header>

                <div class="p-6">
                    @if(empty($loteId))
                    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-4">
                        <div class="md:col-span-2">
                            <label class="block text-sm font-semibold text-tinta mb-1.5">Lote</label>
                            <select class="form-input" wire:model.live="filter_lote_id">
                                <option value="">Todos</option>
                                @foreach($lotes as $l)
                                    <option value="{{ $l->id_lote }}" wire:key="option-{{ $l->id_lote }}">Lote #{{ $l->id_lote }} - {{ $l->ubicacion }} ({{ $l->estado }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-tinta mb-1.5">Estado</label>
                            <select class="form-input" wire:model.live="filter_status">
                                <option value="">Todos</option>
                                <option value="{{ EstadoPropuesta::DRAFT->value }}">{{ EstadoPropuesta::DRAFT->label() }}</option>
                                <option value="{{ EstadoPropuesta::CONFIRMED->value }}">{{ EstadoPropuesta::CONFIRMED->label() }}</option>
                                <option value="{{ EstadoPropuesta::APPLIED->value }}">{{ EstadoPropuesta::APPLIED->label() }}</option>
                            </select>
                        </div>
                        <div class="flex items-end">
                            <div class="text-tinta-suave text-sm">
                                Mostrando {{ is_countable($proposals) ? count($proposals) : 0 }} propuestas
                            </div>
                        </div>
                    </div>
                    @endif

                    @if (($aceptacion['con_metrica'] ?? 0) > 0)
                        <p class="mb-3 text-xs text-tinta-suave">
                            Aceptación (últimos 90 días):
                            <strong class="text-tinta">{{ $aceptacion['sin_cambios'] }} de {{ $aceptacion['con_metrica'] }}</strong>
                            propuestas aplicadas se confirmaron sin cambios ({{ $aceptacion['porcentaje'] }}%).
                        </p>
                    @endif

                    <x-ui.table-container>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Lote</th>
                                    <th>Tarea</th>
                                    <th>Estimación</th>
                                    <th>Estado</th>
                                    <th>Creada</th>
                                    <th class="text-center">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($proposals as $p)
                                    <tr wire:key="row-{{ $p->id_allocation_proposal }}">
                                        <td><strong>#{{ $p->id_allocation_proposal }}</strong></td>
                                        <td>
                                            <div><strong>Lote #{{ $p->id_lote }}</strong></div>
                                            <div class="text-tinta-suave text-xs">{{ $p->lote->ubicacion ?? '' }}</div>
                                        </td>
                                        <td>
                                            <x-ui.badge variant="neutral">{{ $p->tipo_tarea }}</x-ui.badge>
                                            @if($p->id_lote_tarea)
                                                <x-ui.badge variant="info">Tarea #{{ $p->id_lote_tarea }}</x-ui.badge>
                                            @endif
                                        </td>
                                        <td class="text-xs text-tinta-suave">
                                            <div>Persona-día: <strong>{{ $p->estimated_person_days ?? 'N/A' }}</strong></div>
                                            <div>Máquina-día: <strong>{{ $p->estimated_machine_days ?? 'N/A' }}</strong></div>
                                            <div>Duración: <strong>{{ $p->estimated_duration_days ?? 'N/A' }}</strong></div>
                                        </td>
                                        <td>
                                            @php
                                                $statusVariant = match($p->status) {
                                                    'applied' => 'success',
                                                    'confirmed' => 'info',
                                                    'closed' => 'neutral',
                                                    default => 'warning',
                                                };
                                            @endphp
                                            <x-ui.badge variant="{{ $statusVariant }}">{{ EstadoPropuesta::etiqueta($p->status) }}</x-ui.badge>
                                        </td>
                                        <td class="text-xs text-tinta-suave">{{ $p->created_at }}</td>
                                        <td class="text-center">
                                            <x-ui.button variant="ghost" size="sm" icon="eye" wire:click="seleccionar({{ $p->id_allocation_proposal }})" title="Ver" />
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center py-12 text-tinta-suave">
                                            No hay propuestas para los filtros seleccionados.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </x-ui.table-container>

                    <x-ui.alert variant="info" class="mt-4" dismissible="false">
                        Estas propuestas se generan en base a histórico (persona-día / máquina-día). Podés confirmar y aplicar para cargar asignaciones del lote.
                    </x-ui.alert>
                </div>
            </x-ui.card>
        </div>

        <div class="{{ !$mostrar_listado ? '' : 'hidden' }}">
            <x-ui.card class="overflow-hidden">
                <x-ui.card-header title="Detalle de Propuesta" icon="clipboard-document-list">
                    <x-slot:actions>
                        @if ($selectedProposal?->status === 'draft')
                            @canany(['crear-propuestas-asignacion', 'editar-propuestas-asignacion'])
                                <x-ui.button variant="ghost" size="sm" icon="arrow-path"
                                    wire:click="generarAhora({{ $selectedProposal->id_lote }})"
                                    :disabled="$guardando"
                                    title="Vuelve a calcular la sugerencia con los recursos libres de ahora">
                                    Volver a generar
                                </x-ui.button>
                            @endcanany
                        @endif
                        @if(empty($loteId))
                            <x-ui.button variant="secondary" icon="arrow-left" wire:click="volver">
                                Volver
                            </x-ui.button>
                        @endif
                    </x-slot:actions>
                </x-ui.card-header>

                <div class="p-6">
                    @if(!$selectedProposal)
                        <x-ui.alert variant="info" dismissible="false">
                            @if(!empty($loteId))
                                Todavía no hay sugerencias para este lote.
                                @canany(['crear-propuestas-asignacion', 'editar-propuestas-asignacion'])
                                    @if ($loteActual?->estado === 'activo')
                                        <div class="mt-3">
                                            <x-ui.button variant="primary" icon="bolt" wire:click="generarAhora" :disabled="$guardando">
                                                Generar sugerencias
                                            </x-ui.button>
                                        </div>
                                    @endif
                                @endcanany
                            @else
                                Seleccioná una propuesta desde la pestaña "Propuestas".
                            @endif
                        </x-ui.alert>
                    @else
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
                            <x-ui.card class="p-4">
                                <div class="flex justify-between">
                                    <div>
                                        <div class="font-semibold text-tinta">Propuesta #{{ $selectedProposal->id_allocation_proposal }}</div>
                                        <div class="text-tinta-suave text-xs">Lote #{{ $selectedProposal->id_lote }} - {{ $selectedProposal->lote->ubicacion ?? '' }}</div>
                                        <div class="text-tinta-suave text-xs">Generada el {{ $selectedProposal->created_at?->format('d/m/Y H:i') }}</div>
                                    </div>
                                    <div>
                                        @php
                                            $statusVariant = match($selectedProposal->status) {
                                                'applied' => 'success',
                                                'confirmed' => 'info',
                                                'closed' => 'neutral',
                                                default => 'warning',
                                            };
                                        @endphp
                                        <x-ui.badge variant="{{ $statusVariant }}">{{ EstadoPropuesta::etiqueta($selectedProposal->status) }}</x-ui.badge>
                                    </div>
                                </div>

                                <hr class="border-arena my-2">
                                <div class="text-sm text-tinta-suave">
                                    <div>Tarea: <x-ui.badge variant="neutral">{{ $selectedProposal->tipo_tarea }}</x-ui.badge></div>
                                    <div>Especie: <strong class="text-tinta">{{ $selectedProposal->especie ?? 'N/A' }}</strong></div>
                                    <div>Superficie: <strong class="text-tinta">{{ $selectedProposal->superficie_ha ?? 'N/A' }}</strong> ha</div>
                                </div>
                            </x-ui.card>

                            <x-ui.card class="p-4">
                                <div class="font-semibold text-tinta mb-2">Qué se propone</div>

                                @php
                                    $cuadrilla = $selectedProposal->meta['cuadrilla'] ?? null;
                                    $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
                                @endphp

                                @if (is_array($cuadrilla))
                                    <div class="flex items-baseline gap-2">
                                        <span class="text-2xl font-semibold text-tinta">{{ $fmt($cuadrilla['duracion_dias'] ?? 0) }}</span>
                                        <span class="text-sm text-tinta-suave">días estimados de trabajo</span>
                                    </div>
                                    <p class="mt-1 text-xs text-tinta-suave">
                                        {{ $cuadrilla['cuadrillas'] ?? 1 }} {{ ($cuadrilla['cuadrillas'] ?? 1) === 1 ? 'cuadrilla' : 'cuadrillas' }}
                                        de {{ $fmt($cuadrilla['personas_dia'] ?? 0) }} personas y {{ $fmt($cuadrilla['maquinas_dia'] ?? 0) }} máquinas.
                                        Cada hectárea toma {{ $fmt($cuadrilla['dias_por_ha'] ?? 0) }} días
                                        ({{ ($cuadrilla['dias_por_ha_origen'] ?? '') === 'historico' ? 'según el histórico de tareas parecidas' : 'según la plantilla de la tarea' }}).
                                    </p>

                                    <ul class="mt-3 space-y-1 text-sm text-tinta">
                                        @foreach (($cuadrilla['requerimientos'] ?? []) as $requerimiento)
                                            <li class="flex items-start gap-2">
                                                <span class="text-tinta-suave">•</span>
                                                <span>
                                                    <strong>{{ $requerimiento['personas'] }}</strong>
                                                    {{ \App\Enums\CapacidadCuadrilla::etiqueta($requerimiento['capacidad']) }}
                                                    @if ($requerimiento['maquinas'] > 0)
                                                        <span class="text-tinta-suave">({{ $requerimiento['maquinas'] }} máquina{{ $requerimiento['maquinas'] === 1 ? '' : 's' }} + operario)</span>
                                                    @else
                                                        <span class="text-tinta-suave">(sin máquina)</span>
                                                    @endif
                                                    @if (($requerimiento['origen'] ?? '') === 'respaldo')
                                                        <span class="text-tinta-suave">· no hay procesadora</span>
                                                    @endif
                                                </span>
                                            </li>
                                        @endforeach
                                    </ul>

                                    @if (! empty($cuadrilla['faltantes']))
                                        <p class="mt-3 rounded-sm bg-tierra-suave px-3 py-2 text-xs text-tierra">
                                            No alcanza con lo disponible: {{ implode(' · ', $cuadrilla['faltantes']) }}.
                                            Se usa todo lo que hay y el trabajo va a tardar más que lo previsto.
                                        </p>
                                    @endif
                                @else
                                    <div class="flex items-baseline gap-2">
                                        <span class="text-2xl font-semibold text-tinta">{{ $fmt($selectedProposal->estimated_duration_days ?? 0) }}</span>
                                        <span class="text-sm text-tinta-suave">días estimados de trabajo</span>
                                    </div>
                                    <p class="mt-1 text-xs text-tinta-suave">
                                        Estimación vieja, sin cuadrilla detallada.
                                        {{ $fmt($selectedProposal->estimated_person_days ?? 0) }} persona-día y
                                        {{ $fmt($selectedProposal->estimated_machine_days ?? 0) }} máquina-día en total.
                                    </p>
                                @endif
                            </x-ui.card>
                        </div>

                        @if (! empty($selectedProposal->meta['orden_compra']['numero']))
                            <p class="mb-4 text-xs text-tinta-suave">
                                Orden de compra generada:
                                <strong class="text-tinta">{{ $selectedProposal->meta['orden_compra']['numero'] }}</strong>
                                · el costo real queda al registrar el ingreso en <a class="underline" href="{{ route('modulos.operaciones.gestionstock') }}">Stock → Órdenes de compra</a>.
                            </p>
                        @endif

                        @if (! empty($selectedProposal->meta['review_required']))
                            <x-ui.alert variant="warning" class="mb-4" dismissible="false">
                                <strong>Estimación por defecto.</strong>
                                No hay histórico suficiente para estimar este lote y tarea
                                (fallback: {{ $selectedProposal->meta['fallback_used'] ?? 'N/A' }}).
                                Revisá cantidades y recursos antes de confirmar.
                            </x-ui.alert>
                        @endif

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <x-ui.card class="overflow-hidden border-arena">
                                <div class="bg-tinta text-blanco px-6 py-4 flex justify-between items-center">
                                    <strong class="flex items-center gap-2">
                                        <flux:icon.users class="size-5" />
                                        Empleados sugeridos
                                    </strong>
                                    <x-ui.badge variant="neutral" class="bg-blanco/20 text-blanco">{{ $selectedProposal->proposedEmployees->count() }}</x-ui.badge>
                                </div>
                                <div class="p-6">
                                    @if($selectedProposal->proposedEmployees->isEmpty())
                                        <div class="text-tinta-suave text-sm">Sin sugerencias (falta histórico/pivotes).</div>
                                    @else
                                        <div class="max-h-[320px] overflow-y-auto border border-arena rounded-sm p-3">
                                            @foreach($selectedProposal->proposedEmployees as $row)
                                                <div class="flex items-center gap-2 py-1" wire:key="emp-{{ $row->id_allocation_proposal_employee }}">
                                                    <input autocomplete="off"
                                                        class="rounded border-arena text-pino focus:ring-pino"
                                                        type="checkbox"
                                                        id="ape-{{ $row->id_allocation_proposal_employee }}"
                                                        wire:model.live="employeeSelected.{{ $row->id_allocation_proposal_employee }}"
                                                        @if($guardando) disabled @endif
                                                    >
                                                    <label class="text-sm text-tinta" for="ape-{{ $row->id_allocation_proposal_employee }}">
                                                        {{ $row->empleado->apellido ?? '' }}, {{ $row->empleado->nombre ?? '' }}
                                                        @if ((int) $this->encargadoId === (int) $row->empleado->id_empleado)
                                                            <x-ui.badge variant="warning">Encargado</x-ui.badge>
                                                        @endif
                                                        <small class="text-tinta-suave">- {{ $row->rol_sugerido ?? ($row->empleado->rolLaboral->nombre ?? 'Sin rol') }}</small>
                                                        <x-ui.historial-score :valor="$row->score" :rendimiento="$row->rendimiento_tn_dia" />
                                                    </label>
                                                    @if (collect($this->employeeSelected)->get($row->id_allocation_proposal_employee, false))
                                                        <input type="radio" name="encargadoId" value="{{ $row->empleado->id_empleado }}"
                                                               wire:model="encargadoId"
                                                               @if ((int) $this->encargadoId === (int) $row->empleado->id_empleado) checked @endif
                                                               class="rounded border-arena text-pino focus:ring-pino">
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </x-ui.card>

                            <x-ui.card class="overflow-hidden border-pino/30">
                                <div class="bg-pino text-blanco px-6 py-4 flex justify-between items-center">
                                    <strong class="flex items-center gap-2">
                                        <flux:icon.truck class="size-5" />
                                        Maquinarias sugeridas
                                    </strong>
                                    <x-ui.badge variant="neutral" class="bg-blanco/20 text-blanco">{{ $selectedProposal->proposedMaquinarias->count() }}</x-ui.badge>
                                </div>
                                <div class="p-6">
                                    @if($selectedProposal->proposedMaquinarias->isEmpty())
                                        <div class="text-tinta-suave text-sm">Sin sugerencias (falta histórico/pivotes).</div>
                                    @else
                                        <div class="max-h-[320px] overflow-y-auto border border-arena rounded-sm p-3">
                                            @foreach($selectedProposal->proposedMaquinarias as $row)
                                                <div class="flex items-center gap-2 py-1" wire:key="maq-{{ $row->id_allocation_proposal_maquinaria }}">
                                                    <input autocomplete="off"
                                                        class="rounded border-arena text-pino focus:ring-pino"
                                                        type="checkbox"
                                                        id="apm-{{ $row->id_allocation_proposal_maquinaria }}"
                                                        wire:model.live="maquinariaSelected.{{ $row->id_allocation_proposal_maquinaria }}"
                                                        @if($guardando) disabled @endif
                                                    >
                                                    <label class="text-sm text-tinta" for="apm-{{ $row->id_allocation_proposal_maquinaria }}">
                                                        {{ $row->maquinaria->modelo ?? '' }}
                                                        <small class="text-tinta-suave">- {{ $row->tipo_sugerido ?? ($row->maquinaria->tipoMaquinaria->nombre ?? 'N/A') }}</small>
                                                        <x-ui.historial-score :valor="$row->score" :rendimiento="$row->rendimiento_tn_dia" />
                                                    </label>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </x-ui.card>

                            <x-ui.card class="overflow-hidden border-musgo/30">
                                <div class="bg-musgo text-blanco px-6 py-4 flex justify-between items-center">
                                    <strong class="flex items-center gap-2">
                                        <flux:icon.cube class="size-5" />
                                        Insumos (semana 1)
                                    </strong>
                                    <x-ui.badge variant="neutral" class="bg-blanco/20 text-blanco">{{ $selectedProposal->proposedInsumos->count() }}</x-ui.badge>
                                </div>
                                <div class="p-6">
                                    <p class="mb-3 text-xs text-tinta-suave">
                                        Los insumos con más salidas en los últimos 24 meses. Marcá los que
                                        necesita este lote: solo los tildados entran en la orden de compra.
                                    </p>
                                    @if($selectedProposal->proposedInsumos->isEmpty())
                                        <div class="text-tinta-suave text-sm">Sin sugerencias.</div>
                                    @else
                                        <div class="max-h-[320px] overflow-y-auto border border-arena rounded-sm p-3">
                                            @foreach($selectedProposal->proposedInsumos as $row)
                                                <div class="flex items-start gap-2 py-1" wire:key="insumo-{{ $row->id_allocation_proposal_insumo }}">
                                                    <div class="pt-0.5">
                                                        <input autocomplete="off"
                                                            class="rounded border-arena text-pino focus:ring-pino"
                                                            type="checkbox"
                                                            id="api-{{ $row->id_allocation_proposal_insumo }}"
                                                            wire:model.live="insumoSelected.{{ $row->id_allocation_proposal_insumo }}"
                                                            @if($guardando) disabled @endif
                                                        >
                                                    </div>
                                                    <label class="w-full text-sm" for="api-{{ $row->id_allocation_proposal_insumo }}">
                                                        <div class="font-semibold text-tinta">{{ $row->insumo->nombre ?? '' }}</div>
                                                        <div class="text-xs text-tinta-suave">
                                                            @php $unidad = $row->insumo->unidadMedida->nombre ?? ''; @endphp
                                                            @if(!is_null($row->cantidad_semana_1))
                                                                · necesita: <strong>{{ rtrim(rtrim(number_format((float) $row->cantidad_semana_1, 2, ',', '.'), '0'), ',') }}</strong> {{ $unidad }}
                                                                · en stock: <strong>{{ rtrim(rtrim(number_format((float) ($row->stock_disponible ?? 0), 2, ',', '.'), '0'), ',') }}</strong>
                                                                @if((float) ($row->cantidad_a_comprar ?? 0) > 0)
                                                                    · a comprar: <strong class="text-tierra">{{ rtrim(rtrim(number_format((float) $row->cantidad_a_comprar, 2, ',', '.'), '0'), ',') }}</strong>
                                                                @else
                                                                    · <strong class="text-pino">cubierto por stock, se retira</strong>
                                                                @endif
                                                            @else
                                                                · sin consumo histórico: no se puede estimar
                                                            @endif

                                                            @if(!is_null($row->costo_estimado_semana_1))
                                                                · costo estimado: <strong>${{ rtrim(rtrim(number_format((float) $row->costo_estimado_semana_1, 2, ',', '.'), '0'), ',') }}</strong>
                                                            @endif
                                                        </div>
                                                    </label>
                                                </div>
                                            @endforeach
                                        </div>
                                        @if ($selectedProposal->status === 'draft')
                                            @canany(['crear-propuestas-asignacion', 'editar-propuestas-asignacion'])
                                                <div class="mt-3">
                                                    <x-ui.button variant="secondary" size="sm" icon="pencil-square"
                                                        wire:click="abrirCantidades" :disabled="$guardando">
                                                        Cargar cantidades
                                                    </x-ui.button>
                                                </div>
                                            @endcanany
                                        @endif
                                    @endif
                                </div>
                            </x-ui.card>
                        </div>

                        @php
                            $hayCandidatos = $selectedProposal->proposedEmployees->isNotEmpty() || $selectedProposal->proposedMaquinarias->isNotEmpty();
                            $haySeleccion = collect($employeeSelected)->contains(true) || collect($maquinariaSelected)->contains(true);
                        @endphp

                        @if (!$hayCandidatos)
                            <x-ui.alert variant="info" class="mb-2" dismissible="false">
                                No hay recursos disponibles para este lote: los que hay están asignados a otros lotes en proceso. Finalizá otro lote para liberarlos.
                            </x-ui.alert>
                        @endif

                        <x-ui.slide-over
                            :show="$panelCantidades"
                            title="Cantidades de insumos (semana 1)"
                            icon="cube"
                            size="lg"
                            close="cerrarCantidades"
                        >
                            <p class="mb-4 text-xs text-tinta-suave">
                                La cantidad se estima con el consumo de la tarea en los últimos 24 meses.
                                Si no hay histórico, cargala a mano. Al guardar se recalcula el stock,
                                lo que falta comprar y el costo.
                            </p>

                            @forelse ($selectedProposal->proposedInsumos as $row)
                                @php $unidad = $row->insumo->unidadMedida->nombre ?? ''; @endphp
                                <div class="flex items-start gap-3 border-b border-arena py-3"
                                    wire:key="panel-insumo-{{ $row->id_allocation_proposal_insumo }}">
                                    <div class="pt-1">
                                        <input autocomplete="off" type="checkbox"
                                            class="rounded border-arena text-pino focus:ring-pino"
                                            id="panel-api-{{ $row->id_allocation_proposal_insumo }}"
                                            wire:model.live="insumoSelected.{{ $row->id_allocation_proposal_insumo }}">
                                    </div>

                                    <label class="min-w-0 flex-1 text-sm" for="panel-api-{{ $row->id_allocation_proposal_insumo }}">
                                        <span class="block font-semibold text-tinta">{{ $row->insumo->nombre ?? '' }}</span>
                                        <span class="block text-xs text-tinta-suave">
                                            @if(!is_null($row->cantidad_semana_1))
                                                en stock {{ rtrim(rtrim(number_format((float) ($row->stock_disponible ?? 0), 2, ',', '.'), '0'), ',') }} {{ $unidad }}
                                                @if((float) ($row->cantidad_a_comprar ?? 0) > 0)
                                                    · comprar {{ rtrim(rtrim(number_format((float) $row->cantidad_a_comprar, 2, ',', '.'), '0'), ',') }} {{ $unidad }}
                                                @else
                                                    · cubierto por stock
                                                @endif
                                            @else
                                                sin consumo histórico: cargá la cantidad
                                            @endif
                                        </span>
                                    </label>

                                    <div class="w-28 shrink-0">
                                        <input autocomplete="off" type="number" step="0.01" min="0"
                                            class="form-input text-sm"
                                            placeholder="Cantidad"
                                            wire:model="cantidadesInsumos.{{ $row->id_allocation_proposal_insumo }}"
                                            @if($guardando) disabled @endif>
                                        <div class="mt-1 text-center text-xs text-tinta-suave">{{ $unidad }}</div>
                                    </div>
                                </div>
                            @empty
                                <p class="text-sm text-tinta-suave">Sin insumos sugeridos.</p>
                            @endforelse

                            <x-slot:footer>
                                <x-ui.button variant="secondary" icon="x-mark" wire:click="cerrarCantidades">
                                    Cancelar
                                </x-ui.button>
                                <x-ui.button variant="primary" icon="check" wire:click="guardarCantidades" :disabled="$guardando">
                                    Guardar cantidades
                                </x-ui.button>
                            </x-slot:footer>
                        </x-ui.slide-over>

                        <div class="flex flex-wrap gap-2 mt-6">
                            @canany(['crear-propuestas-asignacion', 'editar-propuestas-asignacion'])
                            <x-ui.button variant="primary" icon="check-circle" wire:click="confirmar" :disabled="$guardando || ! $hayCandidatos || ! $haySeleccion">
                                Confirmar y aplicar al lote
                            </x-ui.button>
                            @endcanany
                        </div>

                        <x-ui.alert variant="warning" class="mt-4" dismissible="false">
                            Confirmar reemplaza las asignaciones actuales del lote por la selección de esta propuesta.
                        </x-ui.alert>
                    @endif
                </div>
            </x-ui.card>
        </div>
    </div>
</div>
