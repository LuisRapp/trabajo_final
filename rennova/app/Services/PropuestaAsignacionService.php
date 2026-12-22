<?php

namespace App\Services;

use App\Jobs\GenerateAllocationProposalsForLote;
use App\Models\Empleado;
use App\Models\Maquinaria;
use App\Models\PropuestaAsignacion;
use App\Models\PropuestaAsignacionEmpleado;
use App\Models\PropuestaAsignacionInsumo;
use App\Models\PropuestaAsignacionMaquinaria;
use App\Models\Usuario;
use App\Notifications\OrdenCompraPropuestaNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

class PropuestaAsignacionService
{
    // =========================================================================
    // Instance methods (existing — used by other callers)
    // =========================================================================

    /**
     * Guarda la selección de recursos del usuario para una propuesta.
     *
     * Actualiza los flags de selección de empleados, maquinarias e insumos
     * dentro de una única transacción.
     *
     * @param  int  $proposalId  Identificador de la propuesta
     * @param  array<int|string, bool>  $employeeSelected  Row ID → selected flag
     * @param  array<int|string, bool>  $maquinariaSelected  Row ID → selected flag
     * @param  array<int|string, bool>  $insumoSelected  Row ID → selected flag
     */
    public function guardarSeleccion(int $proposalId, array $employeeSelected, array $maquinariaSelected, array $insumoSelected): void
    {
        DB::transaction(function () use ($proposalId, $employeeSelected, $maquinariaSelected, $insumoSelected) {
            foreach ($employeeSelected as $rowId => $selected) {
                PropuestaAsignacionEmpleado::where('id_allocation_proposal_employee', (int) $rowId)
                    ->where('id_allocation_proposal', $proposalId)
                    ->update(['selected' => (bool) $selected]);
            }

            foreach ($maquinariaSelected as $rowId => $selected) {
                PropuestaAsignacionMaquinaria::where('id_allocation_proposal_maquinaria', (int) $rowId)
                    ->where('id_allocation_proposal', $proposalId)
                    ->update(['selected' => (bool) $selected]);
            }

            foreach ($insumoSelected as $rowId => $selected) {
                PropuestaAsignacionInsumo::where('id_allocation_proposal_insumo', (int) $rowId)
                    ->where('id_allocation_proposal', $proposalId)
                    ->update(['selected' => (bool) $selected]);
            }
        });
    }

    /**
     * Envía la notificación de orden de compra si corresponde.
     *
     * Evita reenvíos si ya fue enviada (registrado en meta.purchase_order.sent_at).
     * Llama a AutomaticAllocationService::ensureWeek1SupplyEstimates() para completar
     * cantidades y costos antes de enviar.
     *
     * @param  int  $proposalId  Identificador de la propuesta
     */
    public function enviarOrdenCompraSiCorresponde(int $proposalId): void
    {
        /** @var PropuestaAsignacion|null $proposal */
        $proposal = PropuestaAsignacion::query()
            ->with([
                'lote',
                'loteTarea',
                'proposedEmployees.empleado.rolLaboral',
                'proposedMaquinarias.maquinaria.tipoMaquinaria',
                'proposedInsumos.insumo.unidadMedida',
            ])
            ->find($proposalId);

        if (! $proposal) {
            return;
        }

        $meta = $proposal->meta ?? [];
        if (! empty($meta['purchase_order']['sent_at'] ?? null)) {
            return;
        }

        app(AutomaticAllocationService::class)->ensureWeek1SupplyEstimates($proposal);
        $proposal->refresh();
        $proposal->load([
            'proposedEmployees.empleado.rolLaboral',
            'proposedMaquinarias.maquinaria.tipoMaquinaria',
            'proposedInsumos.insumo.unidadMedida',
        ]);

        // La orden es el documento que respalda la compra: se crea aunque nadie
        // tenga el email configurado. Es idempotente por propuesta.
        $orden = app(OrdenCompraService::class)->crearDesdePropuesta($proposal);

        $meta['orden_compra'] = [
            'id' => $orden?->id,
            'numero' => $orden?->numero,
        ];

        $emails = self::resolverDestinatariosOrdenCompra($proposal);
        if (empty($emails)) {
            $proposal->meta = $meta;
            $proposal->save();

            return;
        }

        foreach ($emails as $email) {
            Notification::route('mail', $email)->notify(new OrdenCompraPropuestaNotification($proposal, $orden));
        }

        $meta['purchase_order'] = [
            'sent_at' => now()->toISOString(),
            'recipients' => $emails,
        ];
        $proposal->meta = $meta;
        $proposal->save();
    }

    // =========================================================================
    // Static methods (extracted from Lotes.php)
    // =========================================================================

    /**
     * Carga todas las propuestas de un lote con sus relaciones precargadas.
     *
     * @return array<PropuestaAsignacion>
     */
    public static function cargar(int $loteId): array
    {
        try {
            return PropuestaAsignacion::query()
                ->with([
                    'proposedInsumos.insumo.unidadMedida',
                    'proposedEmployees.empleado.rolLaboral',
                    'proposedMaquinarias.maquinaria.tipoMaquinaria',
                ])
                ->where('id_lote', $loteId)
                ->orderByDesc('id_allocation_proposal')
                ->get()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Genera propuestas de asignación para un lote.
     *
     * Cierra primero los borradores existentes y luego dispara la generación en síncrono.
     *
     * @return array{proposals: array<PropuestaAsignacion>, error: ?string}
     */
    public static function generar(int $loteId): array
    {
        $lote = \App\Models\Lote::find($loteId);
        if (! $lote) {
            return ['proposals' => [], 'error' => 'No se encontró el lote seleccionado.'];
        }

        if ($lote->estado !== 'activo') {
            // Solo un lote activo recibe propuestas: uno en proceso ya tiene sus
            // recursos asignados y confirmar una propuesta lo reemplazaria.
            $error = $lote->estado === 'en_proceso'
                ? 'El lote está en proceso y ya tiene recursos asignados. Finalizá el lote para generar propuestas nuevas.'
                : "El lote está {$lote->estado}. Activá el lote para generar propuestas de asignación.";

            return ['proposals' => [], 'error' => $error];
        }

        try {
            DB::table('allocation_proposals')
                ->where('id_lote', $lote->id_lote)
                ->whereNull('deleted_at')
                ->where('status', 'draft')
                ->update(['status' => 'closed']);

            GenerateAllocationProposalsForLote::dispatchSync(
                $loteId,
                months: 24,
                minSamples: 5,
                gapDaysForRunSplit: 7,
                skipIfAlreadyGeneratedToday: true,
            );

            $proposals = self::cargar($loteId);

            if (empty($proposals)) {
                return ['proposals' => [], 'error' => 'No se generaron propuestas de asignación. Planificá tareas o intentá nuevamente.'];
            }

            return ['proposals' => $proposals, 'error' => null];
        } catch (\Throwable $e) {
            return ['proposals' => [], 'error' => 'No se pudieron generar las propuestas de asignación.'];
        }
    }

    /**
     * Confirma y aplica una propuesta de forma atómica.
     *
     * Devuelve:
     *  - error: por qué no se aplicó (la transacción se revirtió).
     *  - message: aviso informativo cuando sí se aplicó (o ya estaba aplicada).
     *
     * La orden de compra se dispara fuera de la transacción y de este try/catch:
     * un fallo de email no puede convertir una aplicación exitosa en un error.
     *
     * @return array{error: ?string, message: ?string}
     */
    public static function confirmar(int $proposalId, ?int $encargadoId = null): array
    {
        $message = null;

        try {
            DB::transaction(function () use ($proposalId, $encargadoId, &$message) {
                /** @var PropuestaAsignacion $proposal */
                $proposal = PropuestaAsignacion::query()
                    ->with(['lote', 'proposedEmployees', 'proposedMaquinarias', 'proposedInsumos'])
                    ->lockForUpdate()
                    ->findOrFail((int) $proposalId);

                if ($proposal->status === 'applied') {
                    $message = 'La propuesta ya fue aplicada. Si la asignación del lote cambió, generá sugerencias nuevas.';

                    return;
                }

                if ($proposal->status === 'closed') {
                    throw new \RuntimeException('La propuesta está cerrada y no puede aplicarse.');
                }

                $lote = $proposal->lote;
                if (! $lote) {
                    throw new \RuntimeException('La propuesta no tiene lote asociado.');
                }

                // Regla del ciclo de vida: solo se asignan recursos a lotes
                // operativos. Un lote inactivo, cerrado o de baja no recibe
                // asignaciones (la propuesta no puede reabrirlo).
                if (! in_array($lote->estado, ['activo', 'en_proceso'], true)) {
                    throw new \RuntimeException("El lote está {$lote->estado} y no puede recibir asignaciones.");
                }

                $meta = $proposal->meta ?? [];
                if (self::esBajaConfianza($meta)) {
                    // La confirmacion del usuario ES la revision: se aplica en un
                    // solo paso y queda marcada para auditar despues.
                    $meta['review_required'] = true;
                    $meta['reviewed_at'] = now()->toISOString();
                    $proposal->meta = $meta;
                    $message = 'Propuesta aplicada con estimación por defecto: no hay histórico suficiente. Revisá las cantidades con el capataz.';
                }

                $empleadosIds = $proposal->proposedEmployees
                    ->where('selected', true)
                    ->pluck('id_empleado')
                    ->map(fn ($v) => (int) $v)
                    ->values()
                    ->toArray();

                $maquinariasIds = $proposal->proposedMaquinarias
                    ->where('selected', true)
                    ->pluck('id_maquinaria')
                    ->map(fn ($v) => (int) $v)
                    ->values()
                    ->toArray();

                // Serializa la asignación concurrente del mismo recurso: bloquea
                // las filas de empleados y maquinarias antes de verificar
                // ocupación, igual que el flujo manual (AsignacionLoteService).
                self::bloquearRecursos($empleadosIds, $maquinariasIds);

                $busyEmployees = self::buscarEmpleadosOcupados($empleadosIds, (int) $lote->id_lote);
                if (! empty($busyEmployees)) {
                    throw new \RuntimeException('Algunos empleados ya estan asignados a otros lotes en proceso.');
                }

                $busyMaquinarias = self::buscarMaquinariasOcupadas($maquinariasIds, (int) $lote->id_lote);
                if (! empty($busyMaquinarias)) {
                    throw new \RuntimeException('Algunas maquinarias ya estan asignadas a otros lotes en proceso.');
                }

                $insumosIds = $proposal->proposedInsumos
                    ->where('selected', true)
                    ->pluck('id_insumo')
                    ->map(fn ($v) => (int) $v)
                    ->values()
                    ->toArray();

                // Medicion de aceptacion: se compara lo aplicado con lo que el
                // sistema habia propuesto al generar la propuesta.
                $meta['aplicacion'] = self::resumirAplicacion(
                    $meta['seleccion_inicial'] ?? null,
                    $empleadosIds,
                    $maquinariasIds,
                    $insumosIds
                );
                $proposal->meta = $meta;

                self::cerrarPropuestasCompetidoras($proposal);

                $lote->empleados()->sync($empleadosIds);
                $lote->maquinarias()->sync($maquinariasIds);

                // Designar encargado de cuadrilla si se indica uno
                if ($encargadoId !== null) {
                    DB::table('lote_empleado')
                        ->where('id_lote', $lote->id_lote)
                        ->where('es_encargado', true)
                        ->update(['es_encargado' => false]);
                    DB::table('lote_empleado')
                        ->where('id_lote', $lote->id_lote)
                        ->where('id_empleado', $encargadoId)
                        ->update(['es_encargado' => true]);
                }

                $proposal->status = 'applied';
                if (! $proposal->confirmed_at) {
                    $proposal->confirmed_at = now();
                }
                $proposal->applied_at = now();
                $proposal->save();

                // Regla del ciclo de vida: solo un lote activo pasa a en_proceso,
                // y únicamente si la propuesta asigna al menos un recurso.
                if ($lote->estado === 'activo' && ($empleadosIds !== [] || $maquinariasIds !== [])) {
                    $lote->update(['estado' => 'en_proceso']);
                }
            });
        } catch (\Throwable $e) {
            \Log::error('Error al confirmar la propuesta: '.$e->getMessage(), [
                'proposalId' => $proposalId,
                'exception' => get_class($e),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'error' => 'No se pudo aplicar la propuesta. Intente nuevamente o contacte al administrador.',
                'message' => null,
            ];
        }

        try {
            app(PropuestaAsignacionService::class)->enviarOrdenCompraSiCorresponde($proposalId);
        } catch (\Throwable $e) {
            \Log::error('No se pudo enviar la orden de compra de la propuesta '.$proposalId.': '.$e->getMessage());
        }

        return [
            'error' => null,
            'message' => $message,
        ];
    }

    /**
     * Actualiza los datos de la propuesta y las selecciones de recursos.
     *
     * @param  array<string, mixed>  $editData  Validated estimation fields
     * @param  array<int, array<string, mixed>>  $editEmployees  Employee rows with id, selected
     * @param  array<int, array<string, mixed>>  $editMaquinarias  Machinery rows with id, selected
     * @param  array<int, array<string, mixed>>  $editInsumos  Input rows with id, selected, cantidad_semana_1
     * @return array{error: ?string}
     */
    public static function editar(int $proposalId, array $editData, array $editEmployees, array $editMaquinarias, array $editInsumos): array
    {
        $proposal = PropuestaAsignacion::find((int) $proposalId);
        if (! $proposal) {
            return ['error' => 'No se encontró la propuesta seleccionada.'];
        }

        if ($proposal->status === 'applied') {
            return ['error' => 'No se pueden editar propuestas que ya han sido aplicadas.'];
        }

        // Validate that selected employees are not already assigned to other applied proposals
        $empleadosSeleccionados = collect($editEmployees)
            ->filter(fn ($e) => $e['selected'])
            ->pluck('id_empleado')
            ->toArray();

        if (! empty($empleadosSeleccionados)) {
            $empleadosDuplicados = DB::table('allocation_proposal_employees as ape')
                ->join('allocation_proposals as ap', 'ape.id_allocation_proposal', '=', 'ap.id_allocation_proposal')
                ->where('ap.id_lote', $proposal->id_lote)
                ->where('ap.status', 'applied')
                ->where('ap.id_allocation_proposal', '!=', $proposal->id_allocation_proposal)
                ->where('ape.selected', true)
                ->whereIn('ape.id_empleado', $empleadosSeleccionados)
                ->pluck('ape.id_empleado')
                ->unique()
                ->toArray();

            if (! empty($empleadosDuplicados)) {
                return ['error' => 'Algunos empleados ya están asignados en otras propuestas aplicadas del mismo lote.'];
            }
        }

        try {
            DB::transaction(function () use ($proposal, $editData, $editEmployees, $editMaquinarias, $editInsumos) {
                $proposal->update($editData);

                foreach ($editEmployees as $emp) {
                    DB::table('allocation_proposal_employees')
                        ->where('id_allocation_proposal_employee', $emp['id'])
                        ->update(['selected' => $emp['selected']]);
                }

                foreach ($editMaquinarias as $maq) {
                    DB::table('allocation_proposal_maquinarias')
                        ->where('id_allocation_proposal_maquinaria', $maq['id'])
                        ->update(['selected' => $maq['selected']]);
                }

                foreach ($editInsumos as $ins) {
                    DB::table('allocation_proposal_insumos')
                        ->where('id_allocation_proposal_insumo', $ins['id'])
                        ->update([
                            'selected' => $ins['selected'],
                            'cantidad_semana_1' => $ins['cantidad_semana_1'],
                        ]);
                }
            });

            return ['error' => null];
        } catch (\Throwable $e) {
            return ['error' => 'Error al actualizar la propuesta. Intente nuevamente o contacte al administrador.'];
        }
    }

    /**
     * Ajusta a mano la cantidad de la semana 1 de cada insumo.
     *
     * Se usa cuando no hay histórico de consumo. Recalcula el stock y lo que
     * falta comprar, y el costo de la orden.
     *
     * @param  array<int|string, mixed>  $cantidades  Row ID => cantidad (o null)
     * @return array{error: ?string}
     */
    public static function actualizarCantidadesInsumos(int $proposalId, array $cantidades): array
    {
        $proposal = PropuestaAsignacion::find($proposalId);

        if (! $proposal) {
            return ['error' => 'No se encontró la propuesta seleccionada.'];
        }

        if ($proposal->status !== 'draft') {
            return ['error' => 'Solo se pueden editar las cantidades de una propuesta en borrador.'];
        }

        $repo = app(HistoricalTaskPerformanceRepository::class);

        try {
            DB::transaction(function () use ($proposal, $cantidades, $repo) {
                $proposal->loadMissing('proposedInsumos');

                foreach ($proposal->proposedInsumos as $row) {
                    $clave = $row->id_allocation_proposal_insumo;

                    if (! array_key_exists($clave, $cantidades)) {
                        continue;
                    }

                    $valor = $cantidades[$clave];
                    $cantidad = ($valor === null || $valor === '') ? null : max(0, round((float) $valor, 2));
                    $stock = round((float) InventarioService::stockDisponible((int) $row->id_insumo), 2);

                    // Sin cantidad no hay nada que comprar ni costear.
                    $aComprar = $cantidad === null ? null : max(0.0, round($cantidad - $stock, 2));
                    $precio = $repo->unitPriceForInsumo((int) $row->id_insumo);

                    $row->cantidad_semana_1 = $cantidad;
                    $row->stock_disponible = $stock;
                    $row->cantidad_a_comprar = $aComprar;
                    $row->costo_estimado_semana_1 = ($aComprar !== null && $precio !== null)
                        ? round($aComprar * $precio, 2)
                        : null;

                    $row->save();
                }
            });

            return ['error' => null];
        } catch (\Throwable $e) {
            return ['error' => 'No se pudieron guardar las cantidades.'];
        }
    }

    /**
     * Elimina una propuesta en borrador.
     *
     * @return array{error: ?string, message: ?string}
     */
    public static function eliminar(int $proposalId): array
    {
        $proposal = PropuestaAsignacion::find($proposalId);
        if (! $proposal) {
            return ['error' => 'No se encontró la propuesta seleccionada.', 'message' => null];
        }

        if ($proposal->status !== 'draft') {
            return ['error' => 'Solo se pueden eliminar propuestas en borrador.', 'message' => null];
        }

        try {
            $proposal->delete();

            return ['error' => null, 'message' => 'Propuesta eliminada correctamente.'];
        } catch (\Throwable $e) {
            return ['error' => 'No se pudo eliminar la propuesta.', 'message' => null];
        }
    }

    /**
     * Elimina todas las propuestas en borrador de un lote.
     *
     * @return array{error: ?string, message: ?string}
     */
    public static function eliminarBorradores(?int $loteId): array
    {
        if (! $loteId) {
            return ['error' => 'No se encontró el lote seleccionado.', 'message' => null];
        }

        try {
            $count = PropuestaAsignacion::query()
                ->where('id_lote', $loteId)
                ->where('status', 'draft')
                ->delete();

            if ($count > 0) {
                return ['error' => null, 'message' => "Se eliminaron {$count} propuesta(s) en borrador."];
            }

            return ['error' => null, 'message' => 'No hay propuestas en borrador para eliminar.'];
        } catch (\Throwable $e) {
            return ['error' => 'No se pudieron eliminar las propuestas.', 'message' => null];
        }
    }

    // =========================================================================
    // Public static helpers (shared across AllocationProposals, services)
    // =========================================================================

    /**
     * Determina si una propuesta tiene baja confianza según sus metadatos.
     */
    public static function esBajaConfianza($meta): bool
    {
        if (! is_array($meta)) {
            return false;
        }

        if (! empty($meta['review_required'])) {
            return true;
        }

        $reason = $meta['default_rates']['reason'] ?? null;

        return $reason === 'sin_historico';
    }

    /**
     * Compara lo aplicado contra lo propuesto y resume los cambios.
     *
     * @param  array<string, mixed>|null  $inicial
     * @param  array<int>  $empleados
     * @param  array<int>  $maquinarias
     * @param  array<int>  $insumos
     * @return array<string, mixed>
     */
    public static function resumirAplicacion(?array $inicial, array $empleados, array $maquinarias, array $insumos): array
    {
        $final = [
            'empleados' => array_values(array_map('intval', $empleados)),
            'maquinarias' => array_values(array_map('intval', $maquinarias)),
            'insumos' => array_values(array_map('intval', $insumos)),
        ];

        if ($inicial === null) {
            // Propuesta generada antes de existir la medicion.
            return ['empleados' => $final['empleados'], 'maquinarias' => $final['maquinarias'], 'insumos' => $final['insumos'], 'modificada' => null];
        }

        $cambios = [];
        $modificada = false;

        foreach ($final as $recurso => $ids) {
            $previos = array_map('intval', (array) ($inicial[$recurso] ?? []));
            $agregados = array_values(array_diff($ids, $previos));
            $quitados = array_values(array_diff($previos, $ids));

            $cambios[$recurso] = ['agregados' => count($agregados), 'quitados' => count($quitados)];
            $modificada = $modificada || $agregados !== [] || $quitados !== [];
        }

        return [
            'empleados' => $final['empleados'],
            'maquinarias' => $final['maquinarias'],
            'insumos' => $final['insumos'],
            'modificada' => $modificada,
            'cambios' => $cambios,
        ];
    }

    /**
     * Resumen de aceptación de las propuestas aplicadas.
     *
     * Mide el proceso, no a la persona: cuántas propuestas se confirmaron tal
     * cual las propuso el sistema.
     *
     * @return array{total: int, con_metrica: int, sin_cambios: int, con_cambios: int, porcentaje: ?float}
     */
    public static function resumenAceptacion(int $dias = 90): array
    {
        $aplicadas = PropuestaAsignacion::query()
            ->whereNotNull('applied_at')
            ->where('applied_at', '>=', now()->subDays($dias))
            ->get(['id_allocation_proposal', 'meta']);

        $conMetrica = $aplicadas->filter(fn ($p) => data_get($p->meta, 'aplicacion.modificada') !== null);
        $sinCambios = $conMetrica->filter(fn ($p) => data_get($p->meta, 'aplicacion.modificada') === false)->count();
        $total = $conMetrica->count();

        return [
            'total' => $aplicadas->count(),
            'con_metrica' => $total,
            'sin_cambios' => $sinCambios,
            'con_cambios' => $total - $sinCambios,
            'porcentaje' => $total > 0 ? round($sinCambios * 100 / $total, 1) : null,
        ];
    }

    /**
     * Cierra las propuestas competidoras del mismo lote/tarea al aplicar una.
     *
     * Las propuestas ya aplicadas son terminales: no se cierran aca. Si se
     * cerraran, applied_at quedaria huerfano y no habria forma de saber que
     * propuesta genero las asignaciones vigentes del lote.
     */
    public static function cerrarPropuestasCompetidoras(PropuestaAsignacion $proposal): void
    {
        $query = PropuestaAsignacion::query()
            ->where('id_lote', $proposal->id_lote)
            ->where('id_allocation_proposal', '!=', $proposal->id_allocation_proposal);

        if (! empty($proposal->id_lote_tarea)) {
            $query->where('id_lote_tarea', $proposal->id_lote_tarea);
        } else {
            $query->whereNull('id_lote_tarea')
                ->where('tipo_tarea', $proposal->tipo_tarea);
        }

        $query->where(function ($q) {
            $q->whereNull('status')
                ->orWhereIn('status', ['draft', 'confirmed']);
        })->update(['status' => 'closed']);
    }

    /**
     * Bloquea las filas de los recursos a asignar para serializar asignaciones
     * concurrentes del mismo empleado o maquinaria (igual que el flujo manual).
     *
     * @param  array<int>  $empleadosIds
     * @param  array<int>  $maquinariasIds
     */
    private static function bloquearRecursos(array $empleadosIds, array $maquinariasIds): void
    {
        if ($empleadosIds !== []) {
            Empleado::query()
                ->whereIn('id_empleado', $empleadosIds)
                ->orderBy('id_empleado')
                ->lockForUpdate()
                ->get(['id_empleado']);
        }

        if ($maquinariasIds !== []) {
            Maquinaria::query()
                ->whereIn('id_maquinaria', $maquinariasIds)
                ->orderBy('id_maquinaria')
                ->lockForUpdate()
                ->get(['id_maquinaria']);
        }
    }

    /**
     * Busca empleados ya asignados a otros lotes activos o en proceso.
     *
     * @param  array<int>  $empleadosIds
     * @return array<int>
     */
    public static function buscarEmpleadosOcupados(array $empleadosIds, int $loteActualId): array
    {
        if (empty($empleadosIds)) {
            return [];
        }

        return DB::table('lote_empleado as le')
            ->join('lotes as l', 'l.id_lote', '=', 'le.id_lote')
            ->whereNull('l.deleted_at')
            ->whereIn('l.estado', ['activo', 'en_proceso'])
            ->where('l.id_lote', '!=', $loteActualId)
            ->whereIn('le.id_empleado', $empleadosIds)
            ->pluck('le.id_empleado')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Busca maquinarias ya asignadas a otros lotes activos o en proceso.
     *
     * @param  array<int>  $maquinariasIds
     * @return array<int>
     */
    public static function buscarMaquinariasOcupadas(array $maquinariasIds, int $loteActualId): array
    {
        if (empty($maquinariasIds)) {
            return [];
        }

        return DB::table('lote_maquinaria as lm')
            ->join('lotes as l', 'l.id_lote', '=', 'lm.id_lote')
            ->whereNull('l.deleted_at')
            ->whereIn('l.estado', ['activo', 'en_proceso'])
            ->where('l.id_lote', '!=', $loteActualId)
            ->whereIn('lm.id_maquinaria', $maquinariasIds)
            ->pluck('lm.id_maquinaria')
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Resuelve los destinatarios de email para la notificación de orden de compra.
     *
     * Orden de prioridad:
     * 1. Usuarios configurados en Parámetros de propuestas
     * 2. purchase_order_emails configurados en el servidor
     * 3. admin_email (último recurso)
     *
     * No se usan los empleados de la propuesta: sus emails son personales y la
     * orden es una decisión de la empresa.
     *
     * @return array<string>
     */
    public static function resolverDestinatariosOrdenCompra(PropuestaAsignacion $proposal): array
    {
        $emails = [];

        $idsConfigurados = app(PropuestasConfiguracionService::class)->destinatariosOrdenCompra();
        if ($idsConfigurados !== []) {
            $emailsUsuarios = Usuario::query()
                ->whereIn('id', $idsConfigurados)
                ->pluck('email')
                ->map(fn ($email) => trim((string) $email))
                ->filter()
                ->all();

            if ($emailsUsuarios !== []) {
                return array_values(array_unique($emailsUsuarios));
            }
        }

        foreach ((array) config('mail.purchase_order_emails', []) as $e) {
            $e = trim((string) $e);
            if ($e !== '') {
                $emails[] = $e;
            }
        }

        if (empty($emails)) {
            $admin = trim((string) config('mail.admin_email', ''));
            if ($admin !== '') {
                $emails[] = $admin;
            }
        }

        return array_values(array_unique(array_filter($emails)));
    }
}
