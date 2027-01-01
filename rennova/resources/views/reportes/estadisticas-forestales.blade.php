@extends('layouts.app')

@section('content')
<div class="page-shell">
    <x-ui.page-header
        title="Estadísticas Forestales"
        description="Análisis de costos, ingresos y rentabilidad por lote."
        icon="chart-bar"
    >
        @if(!empty($rango_label))
            <x-slot:badge>
                <x-ui.badge variant="neutral">{{ $rango_label }}</x-ui.badge>
            </x-slot:badge>
        @endif
        <x-slot:actions>
            @if($lotes->isNotEmpty())
                <form method="GET" action="{{ route('reportes.estadisticas-forestales') }}" class="flex flex-nowrap items-center gap-2">
                    <input type="date" name="desde" value="{{ $filtro_desde ?? '' }}" max="{{ now()->toDateString() }}" aria-label="Desde"
                        class="form-input h-8 w-32 min-w-[8rem] px-2 text-xs" />
                    <span class="text-xs text-arena-oscura">—</span>
                    <input type="date" name="hasta" value="{{ $filtro_hasta ?? '' }}" max="{{ now()->toDateString() }}" aria-label="Hasta"
                        class="form-input h-8 w-32 min-w-[8rem] px-2 text-xs" />
                    <x-ui.button type="submit" size="sm">
                        Aplicar
                    </x-ui.button>
                </form>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if($lotes->isEmpty())
        <x-ui.alert variant="warning" class="mb-6">
            <span class="font-semibold text-tinta">No hay lotes activos.</span> Creá un lote primero para ver estadísticas.
        </x-ui.alert>
    @else
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="type-card-title">Reportes PDF</h2>
                <p class="text-xs text-tinta-suave">Generá reportes por lote o global con rango de fechas.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <x-ui.button type="button" id="openReporteModal" size="sm" icon="document-arrow-down">
                    Generar reporte
                </x-ui.button>
                <x-ui.button variant="secondary" size="sm" href="{{ route('reportes.clima-lluvias.pdf') }}" target="_blank" rel="noopener" icon="document-arrow-down">
                    Reporte de lluvias (PDF)
                </x-ui.button>
            </div>
        </div>

        <div id="reporteModal"
            class="fixed inset-0 z-[9999] items-center justify-center bg-tinta/55 p-4"
            style="display:none;">
            <div class="w-full max-w-2xl rounded-sm border border-arena bg-white p-5 shadow-xl">
                <div class="flex items-center justify-between border-b border-arena pb-3">
                    <h3 class="type-section-title">Generar reporte PDF</h3>
                    <button type="button" id="closeReporteModal" class="text-tinta-suave transition-colors hover:text-tinta">
                        <flux:icon.x-mark class="size-5" />
                    </button>
                </div>

                <form id="reporteForm" method="GET" action="{{ route('reportes.estadisticas-forestales.pdf') }}" target="_blank" class="mt-4 grid gap-4">
                    <div class="rounded-sm border border-arena p-4">
                        <div class="type-caption mb-3">Configuración del reporte</div>
                        <div class="grid gap-3">
                            <div>
                                <label class="mb-1.5 block text-xs font-semibold text-tinta-suave">Lote (opcional)</label>
                                <input type="text" id="loteSearch" list="lotesList" placeholder="Buscar lote por nombre o ID"
                                    class="form-input" />
                                <datalist id="lotesList">
                                    <option value="Todos los lotes"></option>
                                    @foreach($lotes as $lote)
                                        <option value="Lote #{{ $lote->id_lote }} - {{ $lote->ubicacion ?? $lote->propietario ?? 'Sin nombre' }}" data-id="{{ $lote->id_lote }}"></option>
                                    @endforeach
                                </datalist>
                                <input type="hidden" name="id_lote" id="idLoteValue" />
                                <p class="mt-1.5 text-xs text-tinta-suave">Si elegís un lote, se genera el reporte de ese lote. Si lo dejás vacío, es global.</p>
                                <p id="loteSearchStatus" class="mt-1.5 hidden text-xs text-tierra"></p>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="mb-1.5 block text-xs font-semibold text-tinta-suave">Desde</label>
                                    <input type="date" id="fechaDesde" name="desde" class="form-input" />
                                </div>
                                <div>
                                    <label class="mb-1.5 block text-xs font-semibold text-tinta-suave">Hasta</label>
                                    <input type="date" id="fechaHasta" name="hasta" class="form-input" />
                                </div>
                            </div>
                            <p id="dateRangeStatus" class="mt-1 hidden text-xs text-tierra"></p>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2">
                        <x-ui.button type="button" id="cancelReporteModal" variant="secondary" size="sm">
                            Cancelar
                        </x-ui.button>
                        <x-ui.button type="submit" size="sm" icon="document-arrow-down">
                            Generar reporte
                        </x-ui.button>
                    </div>
                </form>
            </div>
        </div>

        <!-- KPIs agrupados -->
        <x-ui.card class="mb-6">
            <div class="grid gap-6 p-4 md:grid-cols-2">
                <div>
                    <p class="type-caption mb-3">Rentabilidad</p>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <p class="text-xs text-tinta-suave">Precio Promedio Venta</p>
                            <p class="type-metric mt-1">${{ number_format($estadisticas_globales['precio_promedio'], 2) }}/tn</p>
                        </div>
                        <div>
                            <p class="text-xs text-tinta-suave">Costo Promedio</p>
                            <p class="type-metric mt-1">${{ number_format($estadisticas_globales['costo_promedio'], 2) }}/tn</p>
                        </div>
                        <div>
                            <p class="text-xs text-tinta-suave">Rentabilidad Promedio</p>
                            <p class="type-metric mt-1 {{ $estadisticas_globales['rentabilidad_promedio'] >= 0 ? 'text-musgo' : 'text-tierra' }}">
                                ${{ number_format($estadisticas_globales['rentabilidad_promedio'], 2) }}/tn
                            </p>
                        </div>
                        <div>
                            <p class="text-xs text-tinta-suave">Margen Bruto</p>
                            <p class="type-metric mt-1 {{ $estadisticas_globales['margen_bruto_pct'] >= 0 ? 'text-musgo' : 'text-tierra' }}">
                                {{ number_format($estadisticas_globales['margen_bruto_pct'], 2) }}%
                            </p>
                        </div>
                    </div>
                </div>
                <div class="md:border-l md:border-arena md:pl-6">
                    <p class="type-caption mb-3">Operación</p>
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <p class="text-xs text-tinta-suave">Ingresos Totales</p>
                            <p class="type-metric mt-1">${{ number_format($estadisticas_globales['ingresos_totales'], 2) }}</p>
                        </div>
                        <div>
                            <p class="text-xs text-tinta-suave">Rendimiento</p>
                            <p class="type-metric mt-1">{{ number_format($estadisticas_globales['rendimiento'], 2) }} tn/ha</p>
                        </div>
                        <div>
                            <p class="text-xs text-tinta-suave">Prod. por Día Operativo</p>
                            <p class="type-metric mt-1">{{ number_format($estadisticas_globales['tn_dia_operativo'], 2) }} tn/día</p>
                        </div>
                        <div>
                            <p class="text-xs text-tinta-suave">Punto de Equilibrio</p>
                            <p class="type-metric mt-1">{{ number_format($estadisticas_globales['punto_equilibrio'], 2) }} tn/día</p>
                        </div>
                    </div>
                </div>
            </div>
        </x-ui.card>

        <!-- GRÁFICO 1: Producción vs Punto de Equilibrio -->
        <div class="mb-6">
            <x-ui.card>
                <x-ui.card-header title="Producción vs Punto de Equilibrio" />
                <div class="p-4">
                    <div id="chartProduccion"></div>
                </div>
            </x-ui.card>
        </div>

        <!-- GRÁFICOS 2 y 3 -->
        <div class="mb-6 grid grid-cols-1 gap-4 lg:grid-cols-2">
            <x-ui.card>
                <x-ui.card-header title="Distribución de Costos" />
                <div class="p-4">
                    <div id="chartDistribucion"></div>
                </div>
            </x-ui.card>

            <x-ui.card>
                <x-ui.card-header title="Evolución Costo por Tonelada" />
                <div class="p-4">
                    <div id="chartEvolucion"></div>
                </div>
            </x-ui.card>
        </div>

        <!-- TABLA: Detalle por Lote -->
        <x-ui.card>
            <x-ui.card-header title="Detalle por Lote" description="{{ $estadisticas_globales['total_lotes'] }} lote(s) activo(s)" />
            <x-ui.table-container>
                <table class="data-table">
                    <colgroup>
                        <col style="width: 20%;">
                        <col style="width: 8%;">
                        <col style="width: 10%;">
                        <col style="width: 10%;">
                        <col style="width: 10%;">
                        <col style="width: 9%;">
                        <col style="width: 8%;">
                        <col style="width: 10%;">
                        <col style="width: 8%;">
                        <col style="width: 15%;">
                    </colgroup>
                    <thead>
                        <tr>
                            <th>Lote</th>
                            <th>Superficie</th>
                            <th>Precio Promedio</th>
                            <th>Costo Promedio</th>
                            <th>Punto Equilibrio</th>
                            <th>Rendimiento</th>
                            <th>tn/Día Op.</th>
                            <th>Rentabilidad</th>
                            <th>Margen %</th>
                            <th>Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($lotes_estadisticas as $stat)
                            <tr>
                                <td class="font-semibold text-tinta break-words">
                                    {{ $stat['nombre'] ?? 'Sin nombre' }}
                                </td>
                                <td class="text-tinta-suave">{{ number_format($stat['hectareas'], 2) }} ha</td>
                                <td class="tabular-nums">${{ number_format($stat['precio_promedio'], 2) }}/tn</td>
                                <td class="tabular-nums text-tinta-suave">${{ number_format($stat['costo_promedio'], 2) }}/tn</td>
                                <td class="tabular-nums text-tinta-suave">{{ number_format($stat['punto_equilibrio'], 2) }} tn/día</td>
                                <td class="tabular-nums text-tinta-suave">{{ number_format($stat['rendimiento'] ?? 0, 2) }} tn/ha</td>
                                <td class="tabular-nums text-tinta-suave">{{ number_format($stat['tn_dia_operativo'] ?? 0, 2) }} tn/día</td>
                                <td class="tabular-nums font-semibold {{ $stat['rentabilidad'] >= 0 ? 'text-musgo' : 'text-tierra' }}">
                                    ${{ number_format($stat['rentabilidad'], 2) }}/tn
                                </td>
                                <td class="tabular-nums {{ ($stat['margen_pct'] ?? 0) >= 0 ? 'text-musgo' : 'text-tierra' }}">
                                    {{ number_format($stat['margen_pct'] ?? 0, 2) }}%
                                </td>
                                <td>
                                    <x-ui.badge variant="{{ $stat['rentabilidad'] >= 0 ? 'success' : 'danger' }}">
                                        {{ $stat['rentabilidad'] >= 0 ? 'Rentable' : 'No Rentable' }}
                                    </x-ui.badge>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-ui.table-container>
        </x-ui.card>

        <!-- Tendencia Mes vs Mes -->
        <x-ui.card class="mt-6">
            <x-ui.card-header
                title="Tendencia Mensual de Producción (meses cerrados)"
                description="La variación se calcula solo entre meses cerrados; el mes en curso se marca como parcial."
            />
            <x-ui.table-container>
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Mes</th>
                            <th>Producción (tn)</th>
                            <th>Variación vs mes anterior</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($tendencia_mensual as $mes)
                            <tr>
                                <td class="font-semibold text-tinta">
                                    {{ $mes['label'] }}{{ $mes['parcial'] ? ' (parcial)' : '' }}
                                </td>
                                <td class="tabular-nums text-tinta-suave">{{ number_format($mes['toneladas'], 2) }} tn</td>
                                <td>
                                    @if($mes['variacion_pct'] === null)
                                        <span class="text-tinta-suave">—</span>
                                    @else
                                        <x-ui.badge variant="{{ $mes['variacion_pct'] >= 0 ? 'success' : 'danger' }}">
                                            {{ $mes['variacion_pct'] >= 0 ? '+' : '' }}{{ number_format($mes['variacion_pct'], 2) }}%
                                        </x-ui.badge>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-ui.table-container>
        </x-ui.card>

        <!-- Ayuda plegable -->
        <x-ui.card class="mt-6">
            <details class="group">
                <summary class="flex cursor-pointer list-none items-center justify-between gap-3 border-b border-transparent px-4 py-3 group-open:border-arena [&::-webkit-details-marker]:hidden">
                    <h2 class="type-card-title">Cómo interpretar los datos</h2>
                    <flux:icon.chevron-down class="size-4 shrink-0 text-tinta-suave transition-transform group-open:rotate-180" />
                </summary>
                <div class="grid gap-6 p-4 md:grid-cols-2">
                    <ul class="space-y-2 text-sm text-tinta-suave">
                        <li><span class="font-semibold text-tinta">Precio Promedio:</span> Precio unitario esperado por tonelada.</li>
                        <li><span class="font-semibold text-tinta">Costo Promedio:</span> Costo operacional por tonelada (insumos + maquinaria + mano de obra).</li>
                        <li><span class="font-semibold text-tinta">Punto de Equilibrio:</span> Toneladas por día necesarias para cubrir costos fijos y variables.</li>
                        <li><span class="font-semibold text-tinta">Rentabilidad:</span> Diferencia entre ingreso y costo (Precio - Costo).</li>
                    </ul>
                    <ul class="space-y-2 text-sm text-tinta-suave">
                        <li>Si rentabilidad &gt; 0: El lote es rentable.</li>
                        <li>Si rentabilidad ≈ 0: Estar atento a variaciones de costo.</li>
                        <li>Si rentabilidad &lt; 0: El lote está perdiendo dinero.</li>
                        <li>Revisar constantemente para optimizar operaciones.</li>
                    </ul>
                </div>
            </details>
        </x-ui.card>
    @endif
</div>

<!-- ApexCharts CDN -->
<script src="https://cdn.jsdelivr.net/npm/apexcharts@latest/dist/apexcharts.min.js"></script>

<script>
    const openReporteModal = document.getElementById('openReporteModal');
    const closeReporteModal = document.getElementById('closeReporteModal');
    const cancelReporteModal = document.getElementById('cancelReporteModal');
    const reporteModal = document.getElementById('reporteModal');

    if (openReporteModal && closeReporteModal && cancelReporteModal && reporteModal) {
        const closeModal = () => {
            reporteModal.style.display = 'none';
        };

        openReporteModal.addEventListener('click', () => {
            reporteModal.style.display = 'flex';
        });

        closeReporteModal.addEventListener('click', closeModal);
        cancelReporteModal.addEventListener('click', closeModal);

        reporteModal.addEventListener('click', (event) => {
            if (event.target === reporteModal) {
                closeModal();
            }
        });
    }

    const loteSearch = document.getElementById('loteSearch');
    const idLoteValue = document.getElementById('idLoteValue');
    const lotesList = document.getElementById('lotesList');
    const loteSearchStatus = document.getElementById('loteSearchStatus');
    const reporteForm = document.getElementById('reporteForm');
    const fechaDesde = document.getElementById('fechaDesde');
    const fechaHasta = document.getElementById('fechaHasta');
    const dateRangeStatus = document.getElementById('dateRangeStatus');

    const getTodayIso = () => new Date().toISOString().split('T')[0];
    const applyMaxDate = () => {
        const today = getTodayIso();
        if (fechaDesde) fechaDesde.max = today;
        if (fechaHasta) fechaHasta.max = today;
    };

    applyMaxDate();

    if (loteSearch && idLoteValue && lotesList && loteSearchStatus) {
        const setIdFromValue = () => {
            const value = loteSearch.value.trim();
            if (value === '' || value.toLowerCase() === 'todos los lotes') {
                idLoteValue.value = '';
                loteSearchStatus.style.display = 'none';
                return;
            }

            const option = Array.from(lotesList.options).find(opt => opt.value === value);
            if (option && option.dataset.id) {
                idLoteValue.value = option.dataset.id;
                loteSearchStatus.style.display = 'none';
            } else {
                idLoteValue.value = '';
                loteSearchStatus.textContent = 'No se encontró el lote seleccionado.';
                loteSearchStatus.style.display = 'block';
            }
        };

        loteSearch.addEventListener('change', setIdFromValue);
        loteSearch.addEventListener('blur', setIdFromValue);
    }

    if (reporteForm && fechaDesde && fechaHasta && dateRangeStatus) {
        const validateDates = () => {
            const today = getTodayIso();
            const desde = fechaDesde.value;
            const hasta = fechaHasta.value;

            let message = '';
            if (desde && desde > today) {
                message = 'La fecha "Desde" no puede ser futura.';
            } else if (hasta && hasta > today) {
                message = 'La fecha "Hasta" no puede ser futura.';
            }

            if (message) {
                dateRangeStatus.textContent = message;
                dateRangeStatus.style.display = 'block';
                return false;
            }

            dateRangeStatus.textContent = '';
            dateRangeStatus.style.display = 'none';
            return true;
        };

        fechaDesde.addEventListener('change', validateDates);
        fechaHasta.addEventListener('change', validateDates);

        reporteForm.addEventListener('submit', (event) => {
            applyMaxDate();
            if (!validateDates()) {
                event.preventDefault();
                return;
            }

            if (reporteModal) {
                reporteModal.style.display = 'none';
            }
        });
    }

    const puntoEquilibrio = {{ $estadisticas_globales['punto_equilibrio'] }};
    const colorPino = '#2f5233';
    const colorMusgo = '#3f6212';
    const colorResina = '#b45309';
    const colorTierra = '#991b1b';
    const colorCorteza = '#5d4e37';

    // ========== GRÁFICO 1: Producción vs Punto de Equilibrio ==========
    const optionsProduccion = {
        chart: {
            type: 'bar',
            height: 300,
            toolbar: { show: true, tools: { download: true, selection: true, zoom: true, zoomin: true, zoomout: true, pan: true, reset: true } }
        },
        colors: [colorMusgo],
        plotOptions: {
            bar: {
                columnWidth: '70%',
                dataLabels: { position: 'top' }
            }
        },
        dataLabels: {
            enabled: true,
            formatter: (val) => `${val.toFixed(1)}tn`,
            offsetY: -20,
            style: { fontSize: '11px', fontWeight: 600 }
        },
        xaxis: {
            categories: @json($fechas_30_dias),
            title: { text: 'Fechas ({{ $rango_label ?? '' }})' }
        },
        yaxis: {
            title: { text: 'Toneladas' },
            min: 0
        },
        stroke: { show: true, width: 2, colors: ['transparent'] },
        fill: { opacity: 0.8 },
        tooltip: {
            y: {
                formatter: (val) => `${val.toFixed(1)} tn`
            }
        },
        annotations: {
            yaxis: [
                {
                    y: puntoEquilibrio,
                    borderColor: colorTierra,
                    label: {
                        borderColor: colorTierra,
                        style: {
                            color: '#ffffff',
                            background: colorTierra,
                            fontSize: '12px',
                            fontWeight: 600
                        },
                        text: `Punto de Equilibrio: ${puntoEquilibrio.toFixed(2)} tn`,
                        position: 'right'
                    }
                }
            ]
        }
    };

    const seriesProduccion = [
        {
            name: 'Producción (tn)',
            data: @json($produccion_30_dias)
        }
    ];

    const chartProduccion = new ApexCharts(document.querySelector("#chartProduccion"),
        { ...optionsProduccion, series: seriesProduccion });
    chartProduccion.render();

    // ========== GRÁFICO 2: Distribución de Costos (Donut) ==========
    const distribucionData = @json($distribucion_costos);
    const categoriasCostos = distribucionData.map(d => d.name);
    const valoresCostos = distribucionData.map(d => parseFloat(d.value));

    const optionsDistribucion = {
        chart: {
            type: 'donut',
            height: 300
        },
        colors: [colorResina, colorTierra, colorPino],
        labels: categoriasCostos,
        plotOptions: {
            pie: {
                donut: {
                    size: '65%',
                    labels: {
                        show: true,
                        name: {
                            fontSize: '14px',
                            fontWeight: 600
                        },
                        value: {
                            fontSize: '16px',
                            fontWeight: 600,
                            formatter: (val) => `$${parseFloat(val).toFixed(2)}`
                        },
                        total: {
                            show: true,
                            label: 'Costo Total',
                            fontSize: '14px',
                            formatter: function() {
                                return '$' + valoresCostos.reduce((a, b) => a + b, 0).toFixed(2);
                            }
                        }
                    }
                }
            }
        },
        tooltip: {
            y: {
                formatter: (val) => `$${val.toFixed(2)}`
            }
        },
        legend: {
            position: 'bottom',
            fontSize: '13px'
        }
    };

    const chartDistribucion = new ApexCharts(document.querySelector("#chartDistribucion"),
        { ...optionsDistribucion, series: valoresCostos });
    chartDistribucion.render();

    // ========== GRÁFICO 3: Evolución Costo por Tonelada (Área) ==========
    const optionsEvolucion = {
        chart: {
            type: 'area',
            height: 300,
            toolbar: { show: true },
            zoom: { enabled: true }
        },
        colors: [colorPino],
        dataLabels: { enabled: false },
        stroke: {
            curve: 'smooth',
            width: 3
        },
        xaxis: {
            categories: @json($fechas_6_meses),
            title: { text: 'Período ({{ $rango_label ?? '' }})' }
        },
        yaxis: {
            title: { text: 'Costo por Tonelada ($/tn)' }
        },
        fill: {
            type: 'gradient',
            gradient: {
                shadeIntensity: 1,
                opacityFrom: 0.7,
                opacityTo: 0.1,
                stops: [0, 100]
            }
        },
        tooltip: {
            y: {
                formatter: (val) => `$${val.toFixed(2)}/tn`
            }
        },
        legend: {
            position: 'top'
        }
    };

    const seriesEvolucion = [
        {
            name: 'Costo Promedio',
            data: @json($evolucion_6_meses)
        }
    ];

    const chartEvolucion = new ApexCharts(document.querySelector("#chartEvolucion"),
        { ...optionsEvolucion, series: seriesEvolucion });
    chartEvolucion.render();
</script>

@endsection
