<?php

namespace App\Services;

use App\Enums\CapacidadCuadrilla;
use App\Enums\TaskType;
use App\Models\Empleado;
use App\Models\Maquinaria;
use App\Models\PropuestaAsignacion;
use App\Models\PropuestaAsignacionEmpleado;
use App\Models\PropuestaAsignacionInsumo;
use App\Models\PropuestaAsignacionMaquinaria;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Servicio de Selección de Candidatos
 *
 * Responsable de seleccionar empleados, maquinarias e insumos para propuestas
 */
class AsignacionCandidatosService
{
    public function __construct(
        private readonly HistoricalTaskPerformanceRepository $repo
    ) {}

    /**
     * Popula candidatos (empleados, maquinarias, insumos) para una propuesta
     */
    public function populateProposalCandidates(
        PropuestaAsignacion $proposal,
        TaskType $taskType,
        ?string $species,
        \Carbon\Carbon $since,
        ?array $plan = null
    ): void {
        if ($plan !== null && ! empty($plan['requerimientos'])) {
            $this->populateFromPlan($proposal, $taskType, $species, $since, $plan);
            $this->populateInsumos($proposal, $since);

            return;
        }

        $this->populateEmployees($proposal, $taskType, $species, $since);
        $this->populateMachinery($proposal, $taskType, $species, $since);
        $this->populateInsumos($proposal, $since);
    }

    /**
     * Propone recursos siguiendo la cuadrilla planificada.
     *
     * Cada requerimiento pide N unidades de una capacidad: se toman las mejores
     * disponibles de esa capacidad (tn/día) sin repetir un recurso ya elegido.
     * Las líneas de máquina llevan además su operario (1:1).
     *
     * @param  array<string, mixed>  $plan
     */
    private function populateFromPlan(
        PropuestaAsignacion $proposal,
        TaskType $taskType,
        ?string $species,
        \Carbon\Carbon $since,
        array $plan
    ): void {
        $disponibilidad = app(AsignacionDisponibilidadService::class);

        $maquinarias = $this->poolMaquinarias($taskType, $species, $since, $disponibilidad->maquinariasOcupadasIds());
        $empleados = $this->poolEmpleados($taskType, $species, $since, $disponibilidad->empleadosOcupadosIds());

        // Solo se muestran recursos de las capacidades que pide la cuadrilla:
        // listar toda la flota confunde y no se puede aplicar.
        $capacidadesPedidas = array_values(array_unique(array_column($plan['requerimientos'], 'capacidad')));
        $maquinarias = $maquinarias->whereIn('capacidad', $capacidadesPedidas)->values();
        $empleados = $empleados->whereIn('capacidad', $capacidadesPedidas)->values();

        $elegidasMaquinas = [];
        $elegidosEmpleados = [];

        foreach ($plan['requerimientos'] as $requerimiento) {
            $capacidad = $requerimiento['capacidad'];

            $tomados = $empleados
                ->where('capacidad', $capacidad)
                ->reject(fn ($row) => in_array((int) $row->id_empleado, $elegidosEmpleados, true))
                ->take((int) $requerimiento['personas']);

            foreach ($tomados as $row) {
                $elegidosEmpleados[] = (int) $row->id_empleado;
            }

            if ((int) $requerimiento['maquinas'] > 0) {
                // Una maquina sin operario disponible no se preselecciona: queda
                // como candidata para que se vea, pero no se aplica sola.
                $aTomar = min((int) $requerimiento['maquinas'], $tomados->count());

                if ($aTomar > 0) {
                    $elegidas = $maquinarias
                        ->where('capacidad', $capacidad)
                        ->reject(fn ($row) => in_array((int) $row->id_maquinaria, $elegidasMaquinas, true))
                        ->take($aTomar);

                    foreach ($elegidas as $row) {
                        $elegidasMaquinas[] = (int) $row->id_maquinaria;
                    }
                }
            }
        }

        foreach ($maquinarias as $row) {
            PropuestaAsignacionMaquinaria::create([
                'id_allocation_proposal' => $proposal->id_allocation_proposal,
                'id_maquinaria' => (int) $row->id_maquinaria,
                'tipo_sugerido' => $row->tipo_nombre ? (string) $row->tipo_nombre : null,
                'score' => isset($row->days_count) ? (float) $row->days_count : null,
                'rendimiento_tn_dia' => isset($row->rendimiento_tn_dia) ? (float) $row->rendimiento_tn_dia : null,
                'selected' => in_array((int) $row->id_maquinaria, $elegidasMaquinas, true),
            ]);
        }

        foreach ($empleados as $row) {
            PropuestaAsignacionEmpleado::create([
                'id_allocation_proposal' => $proposal->id_allocation_proposal,
                'id_empleado' => (int) $row->id_empleado,
                'rol_sugerido' => $row->rol_nombre ? (string) $row->rol_nombre : null,
                'score' => isset($row->days_count) ? (float) $row->days_count : null,
                'rendimiento_tn_dia' => isset($row->rendimiento_tn_dia) ? (float) $row->rendimiento_tn_dia : null,
                'selected' => in_array((int) $row->id_empleado, $elegidosEmpleados, true),
            ]);
        }
    }

    /**
     * Maquinarias candidatas con su capacidad y tn/día.
     *
     * @param  array<int>  $ocupadas
     */
    private function poolMaquinarias(TaskType $taskType, ?string $species, \Carbon\Carbon $since, array $ocupadas): Collection
    {
        $historico = collect($this->repo->topMaquinariasForTaskAndSpecies($taskType->value, $species, $since, 20))
            ->concat(collect($this->repo->topMaquinariasFromParteDiarios($taskType->value, $species, $since, 20)))
            ->filter(fn ($row) => ! in_array((int) $row->id_maquinaria, $ocupadas, true));

        $historico = $this->descartarDadosDeBaja(Maquinaria::class, 'id_maquinaria', $historico);

        $disponibles = DB::table('maquinarias as m')
            ->leftJoin('tipo_maquinarias as tm', 'tm.id_tipo_maquinaria', '=', 'm.id_tipo_maquinaria')
            ->whereNull('m.deleted_at')
            ->whereNull('tm.deleted_at')
            ->when($ocupadas !== [], fn ($q) => $q->whereNotIn('m.id_maquinaria', $ocupadas))
            ->get([
                'm.id_maquinaria',
                'm.modelo',
                DB::raw('tm.nombre as tipo_nombre'),
                DB::raw('tm.categoria as tipo_categoria'),
                DB::raw('0 as days_count'),
                DB::raw('NULL as rendimiento_tn_dia'),
            ]);

        return $historico
            ->concat($disponibles)
            ->unique('id_maquinaria')
            ->map(function ($row) {
                $row->capacidad = $row->tipo_categoria
                    ?? CapacidadCuadrilla::inferirMaquina($row->tipo_nombre ?? $row->modelo ?? null)?->value;

                return $row;
            })
            ->filter(fn ($row) => $row->capacidad !== null)
            ->sortBy([
                fn ($a, $b) => (float) ($b->rendimiento_tn_dia ?? 0) <=> (float) ($a->rendimiento_tn_dia ?? 0),
                fn ($a, $b) => (int) ($b->days_count ?? 0) <=> (int) ($a->days_count ?? 0),
            ])
            ->values();
    }

    /**
     * Empleados candidatos con su capacidad y tn/día.
     *
     * @param  array<int>  $ocupados
     */
    private function poolEmpleados(TaskType $taskType, ?string $species, \Carbon\Carbon $since, array $ocupados): Collection
    {
        $historico = collect($this->repo->topEmployeesForTaskAndSpecies($taskType->value, $species, $since, 20))
            ->concat(collect($this->repo->topEmployeesFromParteDiarios($taskType->value, $species, $since, 20)))
            ->filter(fn ($row) => ! in_array((int) $row->id_empleado, $ocupados, true));

        $historico = $this->descartarDadosDeBaja(Empleado::class, 'id_empleado', $historico);

        $disponibles = DB::table('empleados as e')
            ->leftJoin('roles_laborales as rl', 'rl.id_rol_laboral', '=', 'e.id_rol_laboral')
            ->whereNull('e.deleted_at')
            ->when($ocupados !== [], fn ($q) => $q->whereNotIn('e.id_empleado', $ocupados))
            ->get([
                'e.id_empleado',
                'e.apellido',
                'e.nombre',
                DB::raw('rl.nombre as rol_nombre'),
                DB::raw('rl.comportamiento as rol_comportamiento'),
                DB::raw('0 as days_count'),
                DB::raw('NULL as rendimiento_tn_dia'),
            ]);

        return $historico
            ->concat($disponibles)
            ->unique('id_empleado')
            ->map(function ($row) {
                $row->capacidad = $row->rol_comportamiento
                    ?? CapacidadCuadrilla::inferirPersona($row->rol_nombre ?? null)?->value;

                return $row;
            })
            ->filter(fn ($row) => $row->capacidad !== null)
            ->sortBy([
                fn ($a, $b) => (float) ($b->rendimiento_tn_dia ?? 0) <=> (float) ($a->rendimiento_tn_dia ?? 0),
                fn ($a, $b) => (int) ($b->days_count ?? 0) <=> (int) ($a->days_count ?? 0),
            ])
            ->values();
    }

    /**
     * Selecciona empleados candidatos basado en histórico y roles
     */
    private function populateEmployees(
        PropuestaAsignacion $proposal,
        TaskType $taskType,
        ?string $species,
        \Carbon\Carbon $since
    ): void {
        // Ranking simple: frecuencia histórica de participación en cargas.
        $employees = collect($this->repo->topEmployeesForTaskAndSpecies(
            taskType: $taskType->value,
            species: $species,
            since: $since,
            limit: 10
        ));

        $busyEmployees = $this->busyEmployeeIds();

        $employees = $this->descartarDadosDeBaja(Empleado::class, 'id_empleado', $employees);

        $employees = $employees
            ->filter(fn ($row) => ! in_array((int) $row->id_empleado, $busyEmployees, true))
            ->values();

        // El calculo de estimaciones lee cargas y partes diarios; el ranking
        // solo leia carga_empleado y quedaba vacio cuando la cuadrilla se
        // registra a nivel parte diario.
        if ($employees->count() < 10) {
            $extras = collect($this->repo->topEmployeesFromParteDiarios(
                taskType: $taskType->value,
                species: $species,
                since: $since,
                limit: 10,
                excluirIds: $employees->pluck('id_empleado')->map(fn ($v) => (int) $v)->all(),
            ));

            $extras = $this->descartarDadosDeBaja(Empleado::class, 'id_empleado', $extras)
                ->filter(fn ($row) => ! in_array((int) $row->id_empleado, $busyEmployees, true))
                ->values();

            $employees = $employees->concat($extras)->values();
        }

        $teamSize = $this->resolveTeamSize($proposal);
        $needsCorteWorkers = $this->taskNeedsCorte($taskType);
        $chainsawCount = $needsCorteWorkers ? max(1, (int) ceil($teamSize * 0.4)) : 0;
        // Asegurar al menos 1 operador si hay maquinarias sugeridas (gruista para grúas, etc)
        $machineryCount = (int) ($proposal->suggested_machinery_count ?? 0);
        $operatorCount = $machineryCount > 0 ? max(1, $machineryCount) : 0;

        $chainsawKeywords = ['motosierra', 'motosierr', 'moto sierra', 'motosierrista'];
        $operatorKeywords = ['operario', 'maquinista', 'tractorista', 'operador', 'gruista'];

        $selectedEmployeeIds = [];

        $chainsawCandidates = $employees->filter(fn ($row) => $this->roleMatches($row->rol_nombre ?? null, $chainsawKeywords))->values();
        $operatorCandidates = $employees->filter(fn ($row) => $this->roleMatches($row->rol_nombre ?? null, $operatorKeywords))->values();
        $generalCandidates = $employees->filter(fn ($row) => ! $this->roleMatches($row->rol_nombre ?? null, $chainsawKeywords)
            && ! $this->roleMatches($row->rol_nombre ?? null, $operatorKeywords)
        )->values();

        foreach ($chainsawCandidates->take($chainsawCount) as $row) {
            $selectedEmployeeIds[] = (int) $row->id_empleado;
        }

        foreach ($operatorCandidates as $row) {
            if (count($selectedEmployeeIds) >= ($chainsawCount + $operatorCount)) {
                break;
            }
            $selectedEmployeeIds[] = (int) $row->id_empleado;
        }

        foreach ($generalCandidates as $row) {
            if (count($selectedEmployeeIds) >= max(1, $teamSize)) {
                break;
            }
            $selectedEmployeeIds[] = (int) $row->id_empleado;
        }

        // Fallback: si no hay candidatos en histórico, buscar empleados por rol
        if ($employees->isEmpty()) {
            $fallback = collect();
            if ($chainsawCount > 0) {
                $fallback = $fallback->merge($this->fallbackEmployeesByRole($chainsawKeywords, $busyEmployees, $chainsawCount));
            }
            if ($operatorCount > 0) {
                $fallback = $fallback->merge($this->fallbackEmployeesByRole($operatorKeywords, $busyEmployees, $operatorCount));
            }
            $fallback = $fallback->merge($this->fallbackEmployeesByRole([], $busyEmployees, max(1, $teamSize)));
            $employees = $fallback->unique('id_empleado')->values();
            $selectedEmployeeIds = $employees->take(max(1, $teamSize))->pluck('id_empleado')->map(fn ($v) => (int) $v)->all();
        }

        // Fallback adicional: si faltan operadores y hay maquinarias, buscar operadores específicamente
        if ($operatorCount > 0 && $operatorCandidates->count() < $operatorCount) {
            $missingOperators = $operatorCount - $operatorCandidates->count();
            $additionalOperators = $this->fallbackEmployeesByRole($operatorKeywords, $busyEmployees, $missingOperators);
            foreach ($additionalOperators as $row) {
                if (! $employees->contains('id_empleado', $row->id_empleado)) {
                    $employees->push($row);
                    if (count($selectedEmployeeIds) < ($chainsawCount + $operatorCount)) {
                        $selectedEmployeeIds[] = (int) $row->id_empleado;
                    }
                }
            }
        }

        foreach ($employees as $row) {
            PropuestaAsignacionEmpleado::create([
                'id_allocation_proposal' => $proposal->id_allocation_proposal,
                'id_empleado' => (int) $row->id_empleado,
                'rol_sugerido' => $row->rol_nombre ? (string) $row->rol_nombre : null,
                'score' => isset($row->days_count) ? (float) $row->days_count : null,
                'rendimiento_tn_dia' => isset($row->rendimiento_tn_dia) ? (float) $row->rendimiento_tn_dia : null,
                'selected' => in_array((int) $row->id_empleado, $selectedEmployeeIds, true),
            ]);
        }
    }

    /**
     * Selecciona maquinarias candidatas basado en histórico y categorías
     */
    private function populateMachinery(
        PropuestaAsignacion $proposal,
        TaskType $taskType,
        ?string $species,
        \Carbon\Carbon $since
    ): void {
        $targetMachines = max(0, (int) ($proposal->suggested_machinery_count ?? 0));
        // Sin maquinas sugeridas no hay candidatos: la tarea se hace a mano.
        if ($targetMachines === 0) {
            return;
        }

        $maquinarias = collect($this->repo->topMaquinariasForTaskAndSpecies(
            taskType: $taskType->value,
            species: $species,
            since: $since,
            limit: 10
        ));

        $busyMaquinarias = $this->busyMaquinariaIds();

        $maquinarias = $this->descartarDadosDeBaja(Maquinaria::class, 'id_maquinaria', $maquinarias);

        // Fallback: si no hay histórico, buscar maquinarias disponibles
        if ($maquinarias->isEmpty()) {
            $maquinarias = collect(DB::table('maquinarias as m')
                ->leftJoin('tipo_maquinarias as tm', 'tm.id_tipo_maquinaria', '=', 'm.id_tipo_maquinaria')
                ->whereNull('m.deleted_at')
                ->whereNotIn('m.id_maquinaria', $busyMaquinarias)
                ->select([
                    'm.id_maquinaria',
                    'm.modelo',
                    DB::raw('tm.nombre as tipo_nombre'),
                    DB::raw('tm.categoria as tipo_categoria'),
                    DB::raw('0 as days_count'),
                ])
                ->get());
        }
        // Filtrar maquinarias ocupadas
        $maquinarias = $maquinarias->filter(fn ($row) => ! in_array((int) $row->id_maquinaria, $busyMaquinarias, true));

        if ($maquinarias->count() < 10) {
            $extras = collect($this->repo->topMaquinariasFromParteDiarios(
                taskType: $taskType->value,
                species: $species,
                since: $since,
                limit: 10,
                excluirIds: $maquinarias->pluck('id_maquinaria')->map(fn ($v) => (int) $v)->all(),
            ));

            $extras = $this->descartarDadosDeBaja(Maquinaria::class, 'id_maquinaria', $extras)
                ->filter(fn ($row) => ! in_array((int) $row->id_maquinaria, $busyMaquinarias, true))
                ->values();

            $maquinarias = $maquinarias->concat($extras)->values();
        }

        // Orden dentro de cada tipo: toneladas por día; los días desempatan.
        // La variedad de tipos la resuelve la selección de abajo, no el orden.
        $sortedMaquinarias = $maquinarias->sortBy([
            fn ($a, $b) => (float) ($b->rendimiento_tn_dia ?? 0) <=> (float) ($a->rendimiento_tn_dia ?? 0),
            fn ($a, $b) => (int) ($b->days_count ?? 0) <=> (int) ($a->days_count ?? 0),
        ])->values();

        $sortedMaquinarias = $sortedMaquinarias
            ->filter(fn ($row) => ! in_array((int) $row->id_maquinaria, $busyMaquinarias, true))
            ->values();

        $needsCorte = $this->taskNeedsCorte($taskType);
        $selectedMachineryIds = [];

        // Categorizar con la capacidad declarada en el catalogo. El nombre es
        // solo respaldo para los tipos que todavia no estan categorizados.
        $categories = $sortedMaquinarias->mapWithKeys(function ($row) {
            return [(int) $row->id_maquinaria => $this->categoriaMaquinaria($row)];
        });

        // Orden de cobertura según el tipo de tarea: para tala/raleo/poda el
        // trío extracción + corte mecánico + carga; para el resto, extracción y
        // carga. Con una sola máquina, la grúa es la que carga al camión.
        $ordenCategorias = match (true) {
            $needsCorte && $targetMachines >= 3 => ['extraccion', 'corte_mecanico', 'carga'],
            $targetMachines >= 2 => ['extraccion', 'carga', 'corte_mecanico'],
            default => ['carga', 'extraccion', 'corte_mecanico'],
        };

        // 1. Una máquina por tipo: la grúa carga, el skidder saca los árboles
        // del monte. Dos grúas (o dos skidders) no aportan nada a un lote.
        foreach ($ordenCategorias as $categoria) {
            if (count($selectedMachineryIds) >= $targetMachines) {
                break;
            }

            $candidata = $sortedMaquinarias->first(fn ($row) => ($categories[(int) $row->id_maquinaria] ?? null) === $categoria
                && ! in_array((int) $row->id_maquinaria, $selectedMachineryIds, true));
            if ($candidata) {
                $selectedMachineryIds[] = (int) $candidata->id_maquinaria;
            }
        }

        // 2. Máquinas sin tipo reconocido: entran al final, hasta completar el
        // objetivo. No se repite un tipo conocido: dos grúas para el mismo lote
        // no aportan (una carga, la otra mira).
        foreach ($sortedMaquinarias as $row) {
            if (count($selectedMachineryIds) >= $targetMachines) {
                break;
            }
            if (($categories[(int) $row->id_maquinaria] ?? null) !== null) {
                continue;
            }
            if (! in_array((int) $row->id_maquinaria, $selectedMachineryIds, true)) {
                $selectedMachineryIds[] = (int) $row->id_maquinaria;
            }
        }

        foreach ($sortedMaquinarias as $row) {
            PropuestaAsignacionMaquinaria::create([
                'id_allocation_proposal' => $proposal->id_allocation_proposal,
                'id_maquinaria' => (int) $row->id_maquinaria,
                'tipo_sugerido' => $row->tipo_nombre ? (string) $row->tipo_nombre : null,
                'score' => isset($row->days_count) ? (float) $row->days_count : null,
                'rendimiento_tn_dia' => isset($row->rendimiento_tn_dia) ? (float) $row->rendimiento_tn_dia : null,
                'selected' => in_array((int) $row->id_maquinaria, $selectedMachineryIds, true),
            ]);
        }
    }

    /**
     * Selecciona insumos candidatos basado en salidas históricas
     */
    private function populateInsumos(PropuestaAsignacion $proposal, \Carbon\Carbon $since): void
    {
        $insumos = $this->repo->topInsumosBySalidas(
            since: $since,
            limit: 10
        );

        foreach ($insumos as $row) {
            PropuestaAsignacionInsumo::create([
                'id_allocation_proposal' => $proposal->id_allocation_proposal,
                'id_insumo' => (int) $row->id_insumo,
                'cantidad_semana_1' => null,
                'costo_estimado_semana_1' => null,
                // Son candidatos: el usuario elige. Tildarlos por defecto inflaba
                // la orden de compra con insumos que el lote no necesariamente usa.
                'selected' => false,
            ]);
        }
    }

    /**
     * Descarta candidatos que esten dados de baja (soft delete): una sugerencia no

    /**
     * Descarta candidatos que esten dados de baja (soft delete): una sugerencia no
     * puede proponer a alguien que ya no esta en la empresa ni una maquina retirada.
     */
    private function descartarDadosDeBaja(string $modelo, string $clave, Collection $filas): Collection
    {
        $ids = $filas->pluck($clave)->map(fn ($valor) => (int) $valor)->unique()->values();

        if ($ids->isEmpty()) {
            return $filas->values();
        }

        $vigentes = $modelo::query()
            ->whereIn($clave, $ids->all())
            ->pluck($clave)
            ->map(fn ($valor) => (int) $valor)
            ->all();

        return $filas
            ->filter(fn ($fila) => in_array((int) $fila->{$clave}, $vigentes, true))
            ->values();
    }

    /**
     * Obtiene IDs de empleados ocupados en lotes activos o en proceso
     */
    private function busyEmployeeIds(): array
    {
        return app(AsignacionDisponibilidadService::class)->empleadosOcupadosIds();
    }

    /**
     * Obtiene IDs de maquinarias ocupadas en lotes activos o en proceso
     */
    private function busyMaquinariaIds(): array
    {
        return app(AsignacionDisponibilidadService::class)->maquinariasOcupadasIds();
    }

    /**
     * Resuelve tamaño del equipo desde la propuesta
     */
    private function resolveTeamSize(PropuestaAsignacion $proposal): int
    {
        if (is_numeric($proposal->suggested_team_size)) {
            return max(1, (int) round((float) $proposal->suggested_team_size));
        }

        if (is_numeric($proposal->estimated_person_days) && is_numeric($proposal->estimated_duration_days)) {
            $duration = (float) $proposal->estimated_duration_days;
            if ($duration > 0) {
                return max(1, (int) ceil((float) $proposal->estimated_person_days / $duration));
            }
        }

        return 3;
    }

    /**
     * Verifica si la tarea necesita trabajadores de corte
     */
    private function taskNeedsCorte(TaskType $taskType): bool
    {
        return in_array($taskType->value, ['tala_rasa', 'raleo', 'poda'], true);
    }

    /**
     * Verifica si un rol coincide con keywords
     */
    private function roleMatches(?string $roleName, array $keywords): bool
    {
        if (empty($keywords)) {
            return true;
        }
        $role = mb_strtolower((string) $roleName);
        foreach ($keywords as $kw) {
            if ($kw !== '' && str_contains($role, $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Capacidad de la maquinaria segun el catalogo de tipos.
     *
     * Manda `tipo_maquinarias.categoria`; el nombre es solo respaldo para los
     * tipos que todavia no estan categorizados.
     */
    private function categoriaMaquinaria(object $row): ?string
    {
        $declarada = $row->tipo_categoria ?? null;
        if (is_string($declarada) && $declarada !== '') {
            return $declarada;
        }

        return $this->detectMachineCategory($row->tipo_nombre ?? $row->modelo ?? null);
    }

    /**
     * Respaldo por nombre: detecta la capacidad cuando el tipo no la declara.
     */
    private function detectMachineCategory(?string $name): ?string
    {
        $value = mb_strtolower((string) $name);
        if ($value === '') {
            return null;
        }

        // Priorizar detección de grúa primero (más específico)
        if (str_contains($value, 'grua') || str_contains($value, 'grúa') || str_contains($value, 'carga')) {
            return 'carga';
        }
        if (str_contains($value, 'corte') || str_contains($value, 'procesador')) {
            return 'corte_mecanico';
        }
        if (str_contains($value, 'arrastre') || str_contains($value, 'skid') || str_contains($value, 'skidder')) {
            return 'extraccion';
        }

        return null;
    }

    /**
     * Busca empleados por rol cuando no hay histórico
     */
    private function fallbackEmployeesByRole(array $keywords, array $busyEmployees, int $limit): Collection
    {
        if ($limit <= 0) {
            return collect();
        }

        return collect(DB::table('empleados as e')
            ->leftJoin('roles_laborales as rl', 'rl.id_rol_laboral', '=', 'e.id_rol_laboral')
            ->whereNull('e.deleted_at')
            ->when(! empty($keywords), function ($q) use ($keywords) {
                $q->where(function ($q) use ($keywords) {
                    foreach ($keywords as $kw) {
                        $q->orWhereRaw('LOWER(rl.nombre) LIKE ?', ['%'.$kw.'%']);
                    }
                });
            })
            ->when(! empty($busyEmployees), fn ($q) => $q->whereNotIn('e.id_empleado', $busyEmployees))
            ->select([
                'e.id_empleado',
                'e.apellido',
                'e.nombre',
                DB::raw('rl.nombre as rol_nombre'),
            ])
            ->limit($limit)
            ->get());
    }
}
