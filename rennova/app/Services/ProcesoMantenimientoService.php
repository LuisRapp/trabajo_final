<?php

namespace App\Services;

use App\Enums\CapacidadCuadrilla;
use App\Enums\ComportamientoMantenimiento;
use App\Models\Lote;
use App\Models\Mantenimiento;
use App\Models\Maquinaria;
use App\Models\NotificacionSistema;
use App\Models\TipoMantenimiento;
use App\Models\Usuario;
use App\Notifications\MantenimientoProgramadoRecordatorio;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Proceso automático de mantenimiento preventivo (PA-01).
 *
 * Casos de uso del proceso que corre sin intervención humana: verificación
 * diaria de umbrales de producción por maquinaria, generación de órdenes
 * con fecha resuelta por clima, recordatorios de órdenes programadas y
 * marcado de vencidos con notificación interna de respaldo.
 *
 * El ciclo de vida interactivo (crear, aprobar, completar, reprogramar)
 * vive en MantenimientoService; los comandos de consola orquestan este
 * servicio.
 */
class ProcesoMantenimientoService
{
    private const CLIMA_VENTANA_HORAS = 72;

    public function __construct(
        private readonly MantenimientoService $mantenimientoService,
        private readonly ClimaDecisionService $climaDecisionService,
        private readonly PropuestaCompraMantenimientoService $propuestaCompraService,
        private readonly MailMantenimientoService $mailService,
    ) {}

    /**
     * Maquinarias operativas con umbral configurado, candidatas a verificación.
     *
     * @return Collection<int, Maquinaria>
     */
    public function obtenerMaquinariasElegibles(?int $maquinariaId = null): Collection
    {
        return Maquinaria::query()
            ->with('tipoMaquinaria')
            ->whereNotNull('umbral_toneladas')
            ->whereIn('estado', ['disponible', 'asignada'])
            ->when($maquinariaId, fn ($q) => $q->where('id_maquinaria', $maquinariaId))
            ->get();
    }

    /**
     * Tipo de mantenimiento preventivo del catálogo.
     *
     * Tipa las órdenes que el proceso genera por umbral.
     */
    public function obtenerTipoPreventivo(): ?TipoMantenimiento
    {
        return TipoMantenimiento::query()
            ->where('comportamiento', ComportamientoMantenimiento::PREVENTIVO->value)
            ->orderBy('id_tipo_mantenimiento')
            ->first();
    }

    /**
     * Caso de uso del proceso automático por umbral para una maquinaria.
     *
     * Si supera el umbral y no tiene orden abierta: resuelve la fecha por clima,
     * crea la orden en transacción (personal, stock del kit y propuesta de compra)
     * y, ya confirmada la transacción, registra la notificación interna y envía
     * el email con adjuntos. Ambos avisos son best-effort: el invariante es la
     * orden, no el aviso.
     *
     * @param  Maquinaria  $maquinaria  Maquinaria a verificar
     * @param  TipoMantenimiento  $tipoPreventivo  Tipo preventivo del catálogo
     * @return array{generada: bool, motivo?: string, toneladas?: float, umbral?: float, mantenimiento?: Mantenimiento, programacion?: array, falta_stock?: bool, insumos?: array}
     *
     * @throws \Throwable Si falla la transacción de creación de la orden
     */
    public function procesarUmbralMaquinaria(Maquinaria $maquinaria, TipoMantenimiento $tipoPreventivo): array
    {
        $toneladasDesdeUltimo = $this->obtenerToneladasDesdeUltimoMantenimiento($maquinaria);
        $umbral = (float) $maquinaria->umbral_toneladas;

        if ($toneladasDesdeUltimo < $umbral) {
            return [
                'generada' => false,
                'motivo' => 'bajo_umbral',
                'toneladas' => $toneladasDesdeUltimo,
                'umbral' => $umbral,
            ];
        }

        if ($this->tieneOrdenAbierta($maquinaria)) {
            return ['generada' => false, 'motivo' => 'orden_abierta'];
        }

        return $this->crearOrdenPreventiva($maquinaria, $tipoPreventivo);
    }

    /**
     * Crea una orden preventiva completa reusando el flujo automatico: fecha
     * (por clima o la pasada por parametro), asignacion de personal,
     * verificacion de stock del kit, propuesta de compra y avisos.
     *
     * @param  Carbon|null  $fecha  Fecha explicita (dia apto); si es null se resuelve por clima.
     * @return array{generada: bool, mantenimiento?: Mantenimiento, programacion?: array, falta_stock?: bool, insumos?: array}
     */
    public function crearOrdenPreventiva(Maquinaria $maquinaria, TipoMantenimiento $tipoPreventivo, ?Carbon $fecha = null): array
    {
        $toneladasDesdeUltimo = $this->obtenerToneladasDesdeUltimoMantenimiento($maquinaria);

        $programacion = $fecha
            ? [
                'fecha_programada' => $fecha->copy()->startOfDay(),
                'fuente' => 'clima_dia_apto',
                'motivo' => 'dia_apto',
                'lote_id' => null,
                'lluvia_mm' => null,
            ]
            : $this->resolverFechaProgramadaPorClima($maquinaria);

        [$faltaStock, $insumosConProblema, $propuesta, $mantenimiento, $asignacion] = DB::transaction(function () use ($maquinaria, $tipoPreventivo, $programacion) {
            $mantenimiento = $this->mantenimientoService->crearMantenimiento([
                'id_maquinaria' => $maquinaria->id_maquinaria,
                'id_tipo_mantenimiento' => $tipoPreventivo->id_tipo_mantenimiento,
                'fecha_inicio' => $programacion['fecha_programada']->toDateString(),
                'fecha_programada' => $programacion['fecha_programada']->toDateString(),
                'estado' => 'programado',
            ]);

            $asignacion = $this->asignarPersonalAutomatico(
                mantenimiento: $mantenimiento,
                fechaProgramada: $programacion['fecha_programada'],
                programacion: $programacion
            );

            $verificacionStock = $this->mantenimientoService->verificarStockParaAprobacion($mantenimiento->id_mantenimiento);
            $faltaStock = ! $verificacionStock['puede_aprobar'];
            $insumosConProblema = $verificacionStock['insuficientes'];

            $propuesta = null;
            if ($faltaStock) {
                $propuesta = $this->propuestaCompraService->crearPropuesta($mantenimiento, $insumosConProblema);
            }

            return [$faltaStock, $insumosConProblema, $propuesta, $mantenimiento, $asignacion];
        });

        $this->crearNotificacionInterna(
            mantenimiento: $mantenimiento,
            maquinaria: $maquinaria,
            toneladasDesdeUltimo: $toneladasDesdeUltimo,
            programacion: $programacion,
            asignacion: $asignacion
        );

        $this->propuestaCompraService->enviarCorreoOrden($mantenimiento, $propuesta);

        return [
            'generada' => true,
            'mantenimiento' => $mantenimiento,
            'programacion' => $programacion,
            'falta_stock' => $faltaStock,
            'insumos' => $insumosConProblema,
        ];
    }

    /**
     * Crea la orden preventiva sugerida por clima para una maquinaria, usando
     * el dia apto como fecha programada. Es la entrada del boton de la pantalla
     * de sugerencias.
     *
     * @return array{generada: bool, motivo?: string, mantenimiento?: Mantenimiento, programacion?: array, falta_stock?: bool, insumos?: array}
     */
    public function crearOrdenSugerida(int $maquinariaId, ?string $fechaApta): array
    {
        $maquinaria = Maquinaria::findOrFail($maquinariaId);

        $tipoPreventivo = $this->obtenerTipoPreventivo();
        if (! $tipoPreventivo) {
            return ['generada' => false, 'motivo' => 'sin_tipo_preventivo'];
        }

        if ($this->tieneOrdenAbierta($maquinaria)) {
            return ['generada' => false, 'motivo' => 'orden_abierta'];
        }

        $fecha = $fechaApta ? Carbon::parse($fechaApta)->startOfDay() : null;

        return $this->crearOrdenPreventiva($maquinaria, $tipoPreventivo, $fecha);
    }

    /**
     * Mantenimientos programados para hoy.
     *
     * @return Collection<int, Mantenimiento>
     */
    public function obtenerProgramadosDeHoy(): Collection
    {
        return Mantenimiento::with(['maquinaria', 'tipoMantenimiento'])
            ->where('estado', 'programado')
            ->where('fecha_programada', now()->toDateString())
            ->get();
    }

    /**
     * Órdenes ya vencidas, pendientes de reprogramar o completar.
     *
     * @return Collection<int, Mantenimiento>
     */
    public function obtenerVencidos(): Collection
    {
        return Mantenimiento::with(['maquinaria', 'tipoMantenimiento'])
            ->where('estado', 'vencido')
            ->orderBy('fecha_programada')
            ->get();
    }

    /**
     * Notificaciones de umbral pendientes de programar con fecha límite cercana.
     *
     * @param  string  $limiteAviso  Fecha límite máxima para el aviso
     * @return Collection<int, NotificacionSistema>
     */
    public function obtenerPendientesDeProgramar(string $limiteAviso): Collection
    {
        return NotificacionSistema::query()
            ->with(['mantenimiento.maquinaria', 'mantenimiento.tipoMantenimiento'])
            ->where('tipo', 'umbral_alcanzado')
            ->whereNotNull('fecha_limite')
            ->where('fecha_limite', '<=', $limiteAviso)
            ->where(function ($q) {
                $q->where('accionada', false)->orWhereNull('accionada');
            })
            ->whereHas('mantenimiento', function ($q) {
                $q->where('estado', 'programado')->whereNull('fecha_programada');
            })
            ->orderByDesc('created_at')
            ->get()
            ->unique('mantenimiento_id')
            ->values();
    }

    /**
     * Marca como vencidos los mantenimientos no confirmados cuya fecha pasó y
     * crea la notificación interna de respaldo para los usuarios configurados.
     *
     * El cambio de estado es transaccional; la notificación se crea después del
     * commit y es best-effort: si falla, la orden queda vencida igual.
     *
     * @param  string  $hoy  Fecha de hoy (Y-m-d)
     * @return Collection<int, Mantenimiento> Mantenimientos marcados como vencidos
     */
    public function marcarMantenimientosVencidos(string $hoy): Collection
    {
        $vencidos = Mantenimiento::query()
            ->where('estado', 'programado')
            ->where('fecha_programada', '<', $hoy)
            ->get();

        if ($vencidos->isEmpty()) {
            return $vencidos;
        }

        DB::transaction(function () use ($vencidos) {
            foreach ($vencidos as $mantenimiento) {
                $mantenimiento->update(['estado' => 'vencido']);

                Log::warning('Mantenimiento vencido', [
                    'id_mantenimiento' => $mantenimiento->id_mantenimiento,
                    'id_maquinaria' => $mantenimiento->id_maquinaria,
                    'fecha_programada' => $mantenimiento->fecha_programada,
                ]);
            }
        });

        foreach ($vencidos as $mantenimiento) {
            $this->crearNotificacionVencido($mantenimiento);
        }

        return $vencidos;
    }

    /**
     * Re-aviso diario de las órdenes ya vencidas (notificación interna),
     * hasta que se reprogramen o completen. Best-effort por orden.
     *
     * @param  Collection<int, Mantenimiento>  $vencidos
     */
    public function reavisarVencidos(Collection $vencidos): void
    {
        foreach ($vencidos as $mantenimiento) {
            $this->crearNotificacionVencido($mantenimiento);
        }
    }

    /**
     * Deja una sola orden abierta por maquinaria: conserva por prioridad
     * (en curso > programado > la vencido mas antigua) y borra logicamente
     * las de mas. Idempotente; nunca toca ordenes completadas.
     *
     * @return array{borradas: int, detalle: array<int, array{id_maquinaria: int, conservada: int, estado_conservada: string, borradas: array<int, int>}>}
     */
    public function limpiarOrdenesDuplicadas(): array
    {
        $prioridad = ['en curso' => 0, 'programado' => 1, 'vencido' => 2];

        // Solo ordenes abiertas: conjunto acotado por la regla de una orden
        // por maquina. La prioridad se resuelve en PHP (sin SQL crudo).
        $grupos = Mantenimiento::query()->abiertas()->get()
            ->groupBy('id_maquinaria')
            ->filter(fn ($ordenes) => $ordenes->count() > 1);

        $borradas = 0;
        $detalle = [];

        if ($grupos->isNotEmpty()) {
            DB::transaction(function () use ($grupos, $prioridad, &$borradas, &$detalle) {
                foreach ($grupos as $idMaquinaria => $ordenes) {
                    $ordenadas = $ordenes->sortBy([
                        fn ($a, $b) => $prioridad[$a->estado] <=> $prioridad[$b->estado],
                        fn ($a, $b) => strcmp((string) $a->fecha_programada, (string) $b->fecha_programada),
                        fn ($a, $b) => $a->id_mantenimiento <=> $b->id_mantenimiento,
                    ])->values();

                    $conservada = $ordenadas->first();
                    $idsBorradas = [];

                    foreach ($ordenadas->slice(1) as $duplicada) {
                        $duplicada->delete();
                        $idsBorradas[] = $duplicada->id_mantenimiento;
                    }

                    $borradas += count($idsBorradas);
                    $detalle[] = [
                        'id_maquinaria' => (int) $idMaquinaria,
                        'conservada' => $conservada->id_mantenimiento,
                        'estado_conservada' => $conservada->estado,
                        'borradas' => $idsBorradas,
                    ];
                }
            });
        }

        return ['borradas' => $borradas, 'detalle' => $detalle];
    }

    /**
     * Envía el recordatorio de mantenimientos de hoy, pendientes de programar
     * y vencidas por email a los usuarios configurados (con reintentos).
     *
     * @param  Collection<int, Mantenimiento>  $mantenimientosHoy
     * @param  Collection<int, NotificacionSistema>|null  $pendientesProgramar
     * @param  Collection<int, Mantenimiento>|null  $vencidos
     */
    public function enviarRecordatorioProgramados(Collection $mantenimientosHoy, ?Collection $pendientesProgramar = null, ?Collection $vencidos = null): void
    {
        try {
            $pendientesProgramar = $pendientesProgramar ?? collect();
            $vencidos = $vencidos ?? collect();

            if ($mantenimientosHoy->isEmpty() && $pendientesProgramar->isEmpty() && $vencidos->isEmpty()) {
                return;
            }

            $idsUsuarios = app(NotificacionService::class)->cargarConfiguracionMantenimiento()['recordatorio'];

            if (empty($idsUsuarios)) {
                $correoAdmin = config('mail.admin_email', 'admin@example.com');
                $this->mailService->enviar(function () use ($correoAdmin, $mantenimientosHoy, $pendientesProgramar, $vencidos) {
                    Notification::route('mail', $correoAdmin)
                        ->notify(new MantenimientoProgramadoRecordatorio($mantenimientosHoy, $pendientesProgramar, $vencidos));
                });
                Log::info("Recordatorio de mantenimientos enviado a {$correoAdmin} (fallback)");

                return;
            }

            $usuarios = Usuario::whereIn('id', $idsUsuarios)->get();

            foreach ($usuarios as $usuario) {
                $this->mailService->enviar(function () use ($usuario, $mantenimientosHoy, $pendientesProgramar, $vencidos) {
                    $usuario->notify(new MantenimientoProgramadoRecordatorio($mantenimientosHoy, $pendientesProgramar, $vencidos));
                });
            }

            Log::info("Recordatorio de mantenimientos enviado a {$usuarios->count()} usuario(s)");
        } catch (\Throwable $e) {
            Log::error('Error enviando recordatorio de mantenimientos', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Toneladas procesadas por la maquinaria desde su último mantenimiento cerrado.
     */
    private function obtenerToneladasDesdeUltimoMantenimiento(Maquinaria $maquinaria): float
    {
        $ultimoMantenimiento = Mantenimiento::query()
            ->where('id_maquinaria', $maquinaria->id_maquinaria)
            ->whereNotNull('toneladas_snapshot')
            ->orderByDesc('fecha_fin')
            ->orderByDesc('id_mantenimiento')
            ->first();

        if (! $ultimoMantenimiento) {
            return (float) $maquinaria->toneladas_acumuladas;
        }

        return (float) $maquinaria->toneladas_acumuladas - (float) $ultimoMantenimiento->toneladas_snapshot;
    }

    /**
     * Si la maquinaria ya tiene una orden de mantenimiento abierta.
     */
    private function tieneOrdenAbierta(Maquinaria $maquinaria): bool
    {
        return Mantenimiento::query()
            ->where('id_maquinaria', $maquinaria->id_maquinaria)
            ->abiertas()
            ->exists();
    }

    /**
     * Resuelve la fecha programada del mantenimiento según el clima del lote.
     *
     * Regla:
     * - Si hay lluvia dentro de 72h -> usar ese dia exacto (se trabaja igual por clima).
     * - Si no hay lluvia o faltan datos -> fallback al dia siguiente.
     *
     * @return array{fecha_programada: Carbon, fuente: string, motivo: string, lote_id: ?int, lluvia_mm: ?float}
     */
    private function resolverFechaProgramadaPorClima(Maquinaria $maquinaria): array
    {
        $fallbackDate = now()->addDay()->startOfDay();
        $limite = now()->addHours(self::CLIMA_VENTANA_HORAS);

        $lote = Lote::query()
            ->whereIn('estado', ['activo', 'en_proceso'])
            ->whereHas('maquinarias', function ($q) use ($maquinaria) {
                $q->where('maquinarias.id_maquinaria', $maquinaria->id_maquinaria);
            })
            ->first();

        if (! $lote) {
            Log::warning('Fallback clima: maquinaria sin lote activo/en_proceso', [
                'maquinaria_id' => $maquinaria->id_maquinaria,
                'fallback_fecha' => $fallbackDate->toDateString(),
            ]);

            return [
                'fecha_programada' => $fallbackDate,
                'fuente' => 'fallback',
                'motivo' => 'sin_lote_asociado',
                'lote_id' => null,
                'lluvia_mm' => null,
            ];
        }

        $clima = $this->climaDecisionService->analizarYRecomendar($lote);
        $dias = $clima['pronostico'] ?? $clima['dias_detalle'] ?? [];

        if (! ($clima['success'] ?? false) || empty($dias)) {
            Log::warning('Fallback clima: sin datos validos de pronostico', [
                'maquinaria_id' => $maquinaria->id_maquinaria,
                'lote_id' => $lote->id_lote,
                'error' => $clima['error'] ?? null,
                'fallback_fecha' => $fallbackDate->toDateString(),
            ]);

            return [
                'fecha_programada' => $fallbackDate,
                'fuente' => 'fallback',
                'motivo' => 'sin_datos_clima',
                'lote_id' => $lote->id_lote,
                'lluvia_mm' => null,
            ];
        }

        foreach ($dias as $dia) {
            $fechaRaw = $dia['fecha'] ?? null;
            $fecha = $fechaRaw instanceof Carbon ? $fechaRaw->copy() : Carbon::parse((string) $fechaRaw);
            $mm = (float) ($dia['precipitacion_mm'] ?? 0);
            $estado = strtoupper((string) ($dia['estado'] ?? ''));

            if ($fecha->lt(now()->startOfDay()) || $fecha->gt($limite)) {
                continue;
            }

            // INACTIVO por clima (lluvia/barro): se consume la decision ya
            // calculada por mapearDiasInactivos, no se re-deriva el umbral.
            // El fin de semana es INACTIVO "no laboral": no es un dia de lluvia.
            if ($estado === 'INACTIVO' && ! $fecha->isWeekend()) {
                return [
                    'fecha_programada' => $fecha->startOfDay(),
                    'fuente' => 'clima',
                    'motivo' => 'lluvia_detectada',
                    'lote_id' => $lote->id_lote,
                    'lluvia_mm' => $mm,
                ];
            }
        }

        Log::warning('Fallback clima: sin lluvia en ventana de 72h', [
            'maquinaria_id' => $maquinaria->id_maquinaria,
            'lote_id' => $lote->id_lote,
            'fallback_fecha' => $fallbackDate->toDateString(),
        ]);

        return [
            'fecha_programada' => $fallbackDate,
            'fuente' => 'fallback',
            'motivo' => 'sin_lluvia_72h',
            'lote_id' => $lote->id_lote,
            'lluvia_mm' => null,
        ];
    }

    /**
     * Asigna automáticamente personal a la orden generada.
     *
     * Solo hay dos caminos:
     *  - Preventivo en día no productivo (lluvia/barro): asigna al encargado
     *    de la cuadrilla del lote de la máquina, si su capacidad coincide.
     *  - Cualquier otro caso: no auto-asigna nadie (null).
     *
     * Se elimina la cadena antigua mantenimiento → administrativo → cualquiera
     * activo; el preventivo en día productivo y el correctivo no asignan.
     *
     * @return array{empleado_id: ?int, rol_origen: ?string, nombre?: string}
     */
    private function asignarPersonalAutomatico(
        Mantenimiento $mantenimiento,
        Carbon $fechaProgramada,
        array $programacion
    ): array {
        $mantenimiento->load('tipoMantenimiento');

        if ($this->esDiaNoProductivo($programacion)
            && $mantenimiento->tipoMantenimiento->comportamiento === ComportamientoMantenimiento::PREVENTIVO) {
            return $this->asignarEncargadoCuadrilla($mantenimiento);
        }

        return [
            'empleado_id' => null,
            'rol_origen' => null,
        ];
    }

    /**
     * Detecta si la fecha programada es un día no productivo (lluvia/barro)
     * resuelto por la fuente de programación por clima.
     */
    private function esDiaNoProductivo(array $programacion): bool
    {
        return $programacion['fuente'] === 'clima' && $programacion['motivo'] === 'lluvia_detectada';
    }

    /**
     * Asigna al encargado de la cuadrilla del lote de la máquina como
     * responsable del mantenimiento preventivo.
     *
     * El encargado es el empleado con pivot es_encargado = true en el lote
     * de la máquina, y debe tener una capacidad que coincida con la de la
     * máquina (regla: un operario por máquina, misma capacidad).
     */
    private function asignarEncargadoCuadrilla(Mantenimiento $mantenimiento): array
    {
        $mantenimiento->load('maquinaria.tipoMaquinaria');
        $maquinaria = $mantenimiento->maquinaria;

        $lote = Lote::query()
            ->whereIn('estado', ['activo', 'en_proceso'])
            ->whereHas('maquinarias', function ($q) use ($maquinaria) {
                $q->where('maquinarias.id_maquinaria', $maquinaria->id_maquinaria);
            })
            ->first();

        if (! $lote) {
            $this->logSinEncargado($mantenimiento, $maquinaria, null, 'maquinaria_sin_lote');

            return [
                'empleado_id' => null,
                'rol_origen' => null,
            ];
        }

        $encargado = $lote->empleados()->wherePivot('es_encargado', true)->with('usuario')->first();

        if (! $encargado) {
            $this->logSinEncargado($mantenimiento, $maquinaria, $lote, 'sin_encargado_en_lote');

            return [
                'empleado_id' => null,
                'rol_origen' => null,
            ];
        }

        $encargado->load('rolLaboral');

        $capacidadMaquina = $maquinaria->tipoMaquinaria->categoria
            ?? CapacidadCuadrilla::inferirMaquina($maquinaria->tipoMaquinaria->nombre)?->value;

        $capacidadEncargado = $encargado->rolLaboral->comportamiento
            ?? CapacidadCuadrilla::inferirPersona($encargado->rolLaboral->nombre)?->value;

        if (! $capacidadMaquina || ! $capacidadEncargado || $capacidadMaquina !== $capacidadEncargado) {
            $this->logSinEncargado($mantenimiento, $maquinaria, $lote, 'capacidad_no_coincide');

            return [
                'empleado_id' => null,
                'rol_origen' => null,
            ];
        }

        $mantenimiento->empleados()->syncWithoutDetaching([
            $encargado->id_empleado => ['rol_origen' => 'encargado'],
        ]);

        return [
            'empleado_id' => (int) $encargado->id_empleado,
            'rol_origen' => 'encargado',
            'nombre' => trim($encargado->apellido.' '.$encargado->nombre),
        ];
    }

    /**
     * Registra un aviso cuando no se puede auto-asignar el encargado de
     * cuadrilla para un mantenimiento preventivo.
     */
    private function logSinEncargado(Mantenimiento $mantenimiento, Maquinaria $maquinaria, ?Lote $lote, string $motivo): void
    {
        Log::warning('No se pudo auto-asignar encargado de cuadrilla para mantenimiento preventivo', [
            'id_mantenimiento' => $mantenimiento->id_mantenimiento,
            'id_maquinaria' => $maquinaria->id_maquinaria,
            'id_lote' => $lote?->id_lote,
            'motivo' => $motivo,
        ]);
    }

    /**
     * Crea la notificación interna de umbral alcanzado (canal de registro)
     * para los usuarios configurados.
     *
     * Best-effort: corre fuera de la transacción de la orden y cualquier fallo
     * se registra con el contexto necesario para reprocesarlo a mano.
     */
    private function crearNotificacionInterna(
        Mantenimiento $mantenimiento,
        Maquinaria $maquinaria,
        float $toneladasDesdeUltimo,
        array $programacion,
        array $asignacion
    ): void {
        try {
            $idsUsuarios = app(NotificacionService::class)
                ->cargarConfiguracionMantenimiento()['umbral'];

            if (empty($idsUsuarios)) {
                Log::warning('No hay usuarios configurados para notificacion interna de umbral.', [
                    'id_mantenimiento' => $mantenimiento->id_mantenimiento,
                    'id_maquinaria' => $maquinaria->id_maquinaria,
                ]);

                return;
            }

            $fechaLimite = now()->addDays(7)->toDateString();
            $fechaProgramada = $programacion['fecha_programada']->toDateString();
            $origen = $programacion['fuente'];
            $asignado = $asignacion['nombre'] ?? 'Sin asignacion';

            $titulo = "Mantenimiento Preventivo - Maquinaria {$maquinaria->id_maquinaria}";
            $mensaje = "Se genero la orden #{$mantenimiento->id_mantenimiento}. ".
                "Toneladas detectadas: {$toneladasDesdeUltimo} (umbral {$maquinaria->umbral_toneladas}). ".
                "Fecha programada: {$fechaProgramada} (fuente {$origen}). ".
                "Personal asignado: {$asignado}.";

            foreach ($idsUsuarios as $idUsuario) {
                NotificacionSistema::create([
                    'user_id' => $idUsuario,
                    'mantenimiento_id' => $mantenimiento->id_mantenimiento,
                    'tipo' => 'umbral_alcanzado',
                    'titulo' => $titulo,
                    'mensaje' => $mensaje,
                    'fecha_limite' => $fechaLimite,
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Error creando notificacion interna de umbral alcanzado', [
                'id_mantenimiento' => $mantenimiento->id_mantenimiento,
                'id_maquinaria' => $maquinaria->id_maquinaria,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Crea la notificación interna de mantenimiento vencido (respaldo del
     * recordatorio por email) para los usuarios configurados.
     *
     * Best-effort: corre fuera de la transacción de estado y cualquier fallo se
     * registra con el contexto necesario para reprocesarlo a mano.
     */
    private function crearNotificacionVencido(Mantenimiento $mantenimiento): void
    {
        try {
            $maquinaria = $mantenimiento->maquinaria;

            if (! $maquinaria) {
                return;
            }

            $destinatarios = app(NotificacionService::class)
                ->destinatariosMantenimiento($maquinaria);

            $idsUsuarios = $destinatarios['usuarios'];

            if (empty($idsUsuarios)) {
                return;
            }

            $titulo = "Mantenimiento Vencido - Orden #{$mantenimiento->id_mantenimiento}";
            $mensaje = "La orden #{$mantenimiento->id_mantenimiento} programada para {$mantenimiento->fecha_programada} ".
                'no fue confirmada y quedo marcada como vencida. Requiere reprogramacion.';

            foreach ($idsUsuarios as $idUsuario) {
                NotificacionSistema::create([
                    'user_id' => $idUsuario,
                    'mantenimiento_id' => $mantenimiento->id_mantenimiento,
                    'tipo' => 'mantenimiento_vencido',
                    'titulo' => $titulo,
                    'mensaje' => $mensaje,
                    'fecha_limite' => now()->addDays(7)->toDateString(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Error creando notificacion de mantenimiento vencido', [
                'id_mantenimiento' => $mantenimiento->id_mantenimiento,
                'id_maquinaria' => $mantenimiento->id_maquinaria,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
