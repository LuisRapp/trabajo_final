<?php

namespace App\Services;

use App\Enums\TaskType;
use App\Models\Lote;
use App\Models\LoteTarea;
use App\Models\PropuestaAsignacion;
use Carbon\Carbon;

/**
 * Servicio de Asignación Automática (Orquestador)
 *
 * Coordina los servicios especializados para generar propuestas de asignación
 * de recursos (empleados, maquinarias, insumos) a lotes y tareas.
 */
class AutomaticAllocationService
{
    public function __construct(
        private readonly HistoricalTaskPerformanceRepository $repo,
        private readonly AsignacionMetricasService $metricasService,
        private readonly AsignacionCandidatosService $candidatosService,
        private readonly AsignacionInsumosService $insumosService,
        private readonly AsignacionCuadrillaService $cuadrillaService
    ) {}

    /**
     * Generate an allocation proposal for a lot and task type.
     *
     * Uses historical production data with a cascading fallback strategy:
     * task+species → task → species → global. Creates the proposal and
     * populates candidate employees, machinery, and inputs.
     *
     * @param  \App\Models\Lote  $lote  The forest lot to generate a proposal for
     * @param  \App\Enums\TaskType  $taskType  The type of task to plan
     * @param  \Carbon\Carbon|null  $since  Start date for historical data (default: 24 months ago)
     * @param  int  $minSamples  Minimum number of production runs required (default: 5)
     * @param  int  $gapDaysForRunSplit  Days gap to split a continuous run (default: 7)
     * @return \App\Models\PropuestaAsignacion The created proposal with candidates
     */
    public function proposeForLotAndTask(
        Lote $lote,
        TaskType $taskType,
        ?Carbon $since = null,
        int $minSamples = 5,
        int $gapDaysForRunSplit = 7
    ): PropuestaAsignacion {
        $since ??= Carbon::today()->subMonths(24);

        $fallbacks = [
            ['task' => $taskType->value, 'species' => $lote->especie, 'label' => 'task+species'],
            ['task' => $taskType->value, 'species' => null, 'label' => 'task'],
            ['task' => null, 'species' => $lote->especie, 'label' => 'species'],
            ['task' => null, 'species' => null, 'label' => 'global'],
        ];

        [$selected, $runs] = $this->findBestFallback($fallbacks, $since, $minSamples, $gapDaysForRunSplit);

        $metrics = $this->metricasService->computeMetrics($runs);
        $useDefault = $this->sinHistorico($metrics);

        $superficie = (float) ($lote->superficie ?? 0);
        $plan = $this->planificar($taskType, $superficie, $metrics);

        $proposal = PropuestaAsignacion::create([
            'id_lote' => $lote->id_lote,
            'id_lote_tarea' => null,
            'tipo_tarea' => $taskType->value,
            'especie' => $lote->especie,
            'superficie_ha' => $lote->superficie,
            'estimated_person_days' => round($plan['personas_dia'] * $plan['duracion_dias'], 2),
            'estimated_machine_days' => round($plan['maquinas_dia'] * $plan['duracion_dias'], 2),
            'estimated_duration_days' => $plan['duracion_dias'],
            'suggested_team_size' => $plan['personas_dia'],
            'suggested_machinery_count' => $plan['maquinas_dia'],
            'meta' => $this->buildMeta($since, $minSamples, $gapDaysForRunSplit, $selected, $runs, $superficie, $metrics, $useDefault, 'lote', $plan),
        ]);

        $this->candidatosService->populateProposalCandidates(
            proposal: $proposal,
            taskType: $taskType,
            species: $lote->especie,
            since: $since,
            plan: $plan
        );

        // La orden de compra cubre la primera semana: se estima ahora para que
        // el detalle muestre las cantidades antes de confirmar.
        $this->insumosService->ensureWeek1SupplyEstimates($proposal);
        $this->registrarSeleccionInicial($proposal);

        return $proposal;
    }

    /**
     * Generate an allocation proposal for a specific LoteTarea.
     *
     * Same fallback strategy as proposeForLotAndTask() but scoped to a
     * specific task record with its own surface area.
     *
     * @param  \App\Models\LoteTarea  $tarea  The lot task to generate a proposal for
     * @param  \Carbon\Carbon|null  $since  Start date for historical data
     * @param  int  $minSamples  Minimum production runs required
     * @param  int  $gapDaysForRunSplit  Days gap to split continuous runs
     * @return \App\Models\PropuestaAsignacion The created proposal
     *
     * @throws \InvalidArgumentException If the task has no associated lot or invalid task type
     */
    public function proposeForLoteTarea(
        LoteTarea $tarea,
        ?Carbon $since = null,
        int $minSamples = 5,
        int $gapDaysForRunSplit = 7
    ): PropuestaAsignacion {
        $since ??= Carbon::today()->subMonths(24);

        $lote = $tarea->lote()->first();
        if (! $lote) {
            throw new \InvalidArgumentException('La tarea no tiene lote asociado.');
        }

        $taskType = TaskType::tryFrom((string) $tarea->tipo_tarea);
        if (! $taskType) {
            throw new \InvalidArgumentException('tipo_tarea inválido en lote_tareas: '.(string) $tarea->tipo_tarea);
        }

        $fallbacks = [
            ['task' => $taskType->value, 'species' => $lote->especie, 'label' => 'task+species'],
            ['task' => $taskType->value, 'species' => null, 'label' => 'task'],
            ['task' => null, 'species' => $lote->especie, 'label' => 'species'],
            ['task' => null, 'species' => null, 'label' => 'global'],
        ];

        [$selected, $runs] = $this->findBestFallback($fallbacks, $since, $minSamples, $gapDaysForRunSplit);

        $metrics = $this->metricasService->computeMetrics($runs);
        $useDefault = $this->sinHistorico($metrics);

        $superficie = (float) ($tarea->superficie_afectada_ha ?? $lote->superficie ?? 0);
        // Sin superficie propia se usa la del lote, que es la regla: se cargo
        // cuando se creo el lote. Queda registrado el origen en meta.
        $areaSource = $tarea->superficie_afectada_ha === null ? 'lote_total' : 'tarea';
        $plan = $this->planificar($taskType, $superficie, $metrics);

        $proposal = PropuestaAsignacion::create([
            'id_lote' => $lote->id_lote,
            'id_lote_tarea' => $tarea->id_lote_tarea,
            'tipo_tarea' => $taskType->value,
            'especie' => $lote->especie,
            'superficie_ha' => $superficie,
            'estimated_person_days' => round($plan['personas_dia'] * $plan['duracion_dias'], 2),
            'estimated_machine_days' => round($plan['maquinas_dia'] * $plan['duracion_dias'], 2),
            'estimated_duration_days' => $plan['duracion_dias'],
            'suggested_team_size' => $plan['personas_dia'],
            'suggested_machinery_count' => $plan['maquinas_dia'],
            'meta' => $this->buildMeta($since, $minSamples, $gapDaysForRunSplit, $selected, $runs, $superficie, $metrics, $useDefault, $areaSource, $plan),
        ]);

        $this->candidatosService->populateProposalCandidates(
            proposal: $proposal,
            taskType: $taskType,
            species: $lote->especie,
            since: $since,
            plan: $plan
        );

        // La orden de compra cubre la primera semana: se estima ahora para que
        // el detalle muestre las cantidades antes de confirmar.
        $this->insumosService->ensureWeek1SupplyEstimates($proposal);
        $this->registrarSeleccionInicial($proposal);

        return $proposal;
    }

    /**
     * Ensure week-1 supply estimates are calculated for a proposal.
     *
     * Delegates to AsignacionInsumosService to estimate input quantities
     * needed for the first week of work based on historical consumption rates.
     *
     * @param  \App\Models\PropuestaAsignacion  $proposal  The proposal to estimate supplies for
     * @param  \Carbon\Carbon|null  $since  Start date for historical data
     */
    public function ensureWeek1SupplyEstimates(PropuestaAsignacion $proposal, ?Carbon $since = null): void
    {
        $this->insumosService->ensureWeek1SupplyEstimates($proposal, $since);
    }

    /**
     * Busca el mejor fallback con datos suficientes
     */
    private function findBestFallback(array $fallbacks, Carbon $since, int $minSamples, int $gapDaysForRunSplit): array
    {
        $selected = null;
        $runs = collect();

        foreach ($fallbacks as $fb) {
            $records = $this->repo->fetchDailyProductionRecords(
                taskType: $fb['task'],
                species: $fb['species'],
                since: $since
            );

            $runs = $this->metricasService->buildRuns($records, $gapDaysForRunSplit);
            $runs = $runs->filter(fn ($r) => ($r['superficie'] ?? 0) > 0);

            if ($runs->count() >= $minSamples) {
                $selected = $fb;
                break;
            }
        }

        if ($selected === null) {
            $selected = end($fallbacks);
        }

        return [$selected, $runs];
    }

    /**
     * Guarda qué propuso el sistema, para poder medir después si el usuario lo
     * aceptó tal cual o lo corrigió.
     */
    private function registrarSeleccionInicial(PropuestaAsignacion $proposal): void
    {
        $proposal->load(['proposedEmployees', 'proposedMaquinarias', 'proposedInsumos']);

        $meta = $proposal->meta ?? [];
        $meta['seleccion_inicial'] = [
            'empleados' => $proposal->proposedEmployees->where('selected', true)->pluck('id_empleado')->map(fn ($v) => (int) $v)->values()->all(),
            'maquinarias' => $proposal->proposedMaquinarias->where('selected', true)->pluck('id_maquinaria')->map(fn ($v) => (int) $v)->values()->all(),
            'insumos' => $proposal->proposedInsumos->where('selected', true)->pluck('id_insumo')->map(fn ($v) => (int) $v)->values()->all(),
        ];
        $proposal->meta = $meta;
        $proposal->save();
    }

    /**
     * Sin historico: no hay corridas para calcular el rendimiento.
     */
    private function sinHistorico(array $metrics): bool
    {
        return ($metrics['kpi']['person_days_per_ha']['n'] ?? 0) === 0
            || ($metrics['kpi']['machine_days_per_ha']['n'] ?? 0) === 0
            || ($metrics['kpi']['days_per_ha']['n'] ?? 0) === 0;
    }

    /**
     * Arma la cuadrilla: cuantas y con que se cubre cada capacidad.
     *
     * El rendimiento sale del historico cuando existe; si no, de la plantilla.
     */
    private function planificar(TaskType $taskType, float $superficie, array $metrics): array
    {
        $diasPorHa = $metrics['kpi']['days_per_ha']['median'] ?? null;

        return $this->cuadrillaService->planificar(
            $taskType,
            $superficie,
            is_numeric($diasPorHa) ? (float) $diasPorHa : null
        );
    }

    /**
     * Construye el array de metadatos para la propuesta
     */
    private function buildMeta(Carbon $since, int $minSamples, int $gapDaysForRunSplit, array $selected, $runs, float $superficie, array $metrics, bool $useDefault, string $areaSource = 'lote', ?array $plan = null): array
    {
        return [
            'since' => $since->toDateString(),
            'min_samples' => $minSamples,
            'gap_days_for_run_split' => $gapDaysForRunSplit,
            'fallback_used' => $selected['label'],
            'samples' => [
                'runs' => $runs->count(),
            ],
            'scaled_by_superficie_ha' => $superficie,
            'area_source' => $areaSource,
            'kpi' => $metrics['kpi'],
            'cuadrilla' => $plan,
            'confidence' => $useDefault ? 'low' : 'normal',
            'review_required' => $useDefault,
            'default_rates' => $useDefault && $plan !== null ? [
                'dias_por_ha' => $plan['dias_por_ha'],
                'origen' => $plan['dias_por_ha_origen'],
                'reason' => 'sin_historico',
            ] : null,
        ];
    }
}
