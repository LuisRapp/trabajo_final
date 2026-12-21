<?php

namespace App\Services;

use App\Models\ClimaDiaLote;
use App\Models\HistoricoRolLaboral;
use App\Models\Lote;
use App\Models\ParteDiario;
use Carbon\Carbon;

/**
 * Servicio de Análisis Climático
 *
 * Responsable de procesar datos climáticos y calcular métricas operativas
 */
class ClimaAnalisisService
{
    const UMBRAL_LLUVIA = 10; // mm

    const UMBRAL_NUBOSIDAD = 60; // %

    /**
     * Códigos WMO de Open-Meteo que indican tormenta: un día con estos códigos
     * no es apto para mantenimiento aunque llueva poco.
     */
    const CODIGOS_TORMENTA = [95, 96, 97, 99];

    /**
     * Mapeo de Días Inactivos
     *
     * Reglas clave para reducir falsos positivos:
     * 1) Granularidad horaria: si precipitación diaria > 10mm, solo es INACTIVO
     *    si la lluvia acumulada entre 06:00 y 18:00 supera 5mm.
     * 2) Saturación de suelo: Saturacion_Index = Lluvia_Hoy + (Lluvia_Ayer * 0.5)
     *    Riesgo si > 12mm.
     * 3) Factor de secado: si viento_max > 15 km/h O ET0 > 4mm, puede ser OPERATIVO
     *    aunque esté nublado. Solo INACTIVO si saturación alta + nubosidad alta + poco viento.
     *
     * @return array [
     *               'dias_detalle' => array de cada día con estado,
     *               'total_dias_perdidos' => int,
     *               'volumen_riesgo' => float,
     *               'dia_cero_index' => int|null (primer día INACTIVO por clima),
     *               'dias_operativos_previos' => int (días operativos antes del Día Cero)
     *               ]
     */
    public function mapearDiasInactivos(array $pronostico, bool $ignorarFinDeSemana = false, ?Lote $lote = null, int $diasPrevios = 0): array
    {
        $fechas = $pronostico['daily']['time'] ?? [];
        $precipitaciones = $pronostico['daily']['precipitation_sum'] ?? [];
        $nubosidades = $pronostico['daily']['cloudcover_mean']
            ?? $pronostico['daily']['cloud_cover_mean']
            ?? [];
        $vientosMax = $pronostico['daily']['wind_speed_10m_max'] ?? [];
        $et0s = $pronostico['daily']['et0_fao_evapotranspiration'] ?? [];
        $weatherCodes = $pronostico['daily']['weather_code'] ?? [];

        $climaConfig = app(ClimaConfiguracionService::class);
        $umbralLluvia = (float) $climaConfig->valor('umbral_lluvia_mm', self::UMBRAL_LLUVIA);
        $umbralNubosidad = (float) $climaConfig->valor('umbral_nubosidad_pct', self::UMBRAL_NUBOSIDAD);
        $saturacionMm = (float) $climaConfig->valor('saturacion_mm', 12);
        $secadoViento = (float) $climaConfig->valor('secado_viento_kmh', 15);
        $secadoEt0 = (float) $climaConfig->valor('secado_et0_mm', 4);
        $umbralMadrugada = (float) $climaConfig->valor('lluvia_madrugada_mm', 2);
        $umbralDiurna = (float) $climaConfig->valor('lluvia_diurna_mm', 5);
        $mantenimientoLluviaMax = (float) $climaConfig->valor('mantenimiento_lluvia_max_mm', 25);

        $horas = $pronostico['hourly']['time'] ?? [];
        $precipitacionHoraria = $pronostico['hourly']['precipitation'] ?? [];

        $diasDetalle = [];
        $diaCeroIndex = null;
        $totalDiasPerdidos = 0;
        $totalDiasAptos = 0;
        $diaApto = null;

        // Pre-procesar lluvia por franjas para evitar O(n^2)
        $lluviaPorFecha = [];
        foreach ($horas as $hIndex => $horaStr) {
            $fechaKey = substr((string) $horaStr, 0, 10);
            $hour = (int) substr((string) $horaStr, 11, 2);
            $mm = $precipitacionHoraria[$hIndex] ?? 0;

            if (! isset($lluviaPorFecha[$fechaKey])) {
                $lluviaPorFecha[$fechaKey] = ['madrugada' => 0, 'diurna' => 0, 'nocturna' => 0];
            }

            if ($hour >= 0 && $hour < 6) {
                $lluviaPorFecha[$fechaKey]['madrugada'] += $mm;
            } elseif ($hour >= 6 && $hour < 18) {
                $lluviaPorFecha[$fechaKey]['diurna'] += $mm;
            } else {
                $lluviaPorFecha[$fechaKey]['nocturna'] += $mm;
            }
        }

        foreach ($fechas as $index => $fechaStr) {
            // Los primeros dias son auxiliares: aportan su lluvia a la
            // saturacion del primer dia pronosticado, pero no se emiten ni
            // cuentan como dias operativos.
            if ($index < $diasPrevios) {
                continue;
            }

            $posicion = $index - $diasPrevios;
            $fecha = Carbon::parse($fechaStr);
            $mm = $precipitaciones[$index] ?? 0;
            $cloudCover = $nubosidades[$index] ?? 0;
            $vientoMax = $vientosMax[$index] ?? 0;
            $et0 = $et0s[$index] ?? 0;
            $esHoy = $fecha->isToday();
            $esFinDeSemana = $fecha->isWeekend(); // Sábado (6) o Domingo (0)

            $fechaKey = $fecha->toDateString();
            $madrugada = $lluviaPorFecha[$fechaKey]['madrugada'] ?? null;
            $lluviaDiurna = $lluviaPorFecha[$fechaKey]['diurna'] ?? null;
            $lluviaNocturna = $lluviaPorFecha[$fechaKey]['nocturna'] ?? null;
            $hasHourly = array_key_exists($fechaKey, $lluviaPorFecha);
            if (! $hasHourly) {
                // Fallback conservador si falta data horaria
                $madrugada = 0;
                $lluviaDiurna = $mm;
                $lluviaNocturna = 0;
            }
            $lluviaAyer = ($index > 0) ? ($precipitaciones[$index - 1] ?? 0) : 0;
            $saturacionIndex = $mm + ($lluviaAyer * 0.5);
            $saturacionAlta = $saturacionIndex > $saturacionMm;
            $secadoActivo = ($vientoMax > $secadoViento) || ($et0 > $secadoEt0);
            $ayerKey = $index > 0 ? Carbon::parse($fechas[$index - 1])->toDateString() : null;
            $madrugadaAyer = $ayerKey ? ($lluviaPorFecha[$ayerKey]['madrugada'] ?? 0) : 0;
            $lluviaDiurnaAyer = $ayerKey ? ($lluviaPorFecha[$ayerKey]['diurna'] ?? 0) : 0;
            $lluviaNocturnaAyer = $ayerKey ? ($lluviaPorFecha[$ayerKey]['nocturna'] ?? 0) : 0;
            // La lluvia de la tarde/noche de ayer tambien deja barro a la
            // manana siguiente: cuenta igual que la de madrugada o diurna.
            $lluviaRealAyer = ($lluviaAyer >= $umbralLluvia)
                && ($madrugadaAyer > $umbralMadrugada || $lluviaDiurnaAyer > $umbralDiurna || $lluviaNocturnaAyer > $umbralDiurna);
            // La lluvia durante la jornada (06-18) alcanza por si sola para un
            // dia no operativo: es la que impide trabajar, aunque el acumulado
            // diario no llegue al umbral. La de madrugada solo cuenta si el dia
            // trae lluvia significativa (evita falsos positivos por rocio).
            $lluviaRealHoy = ($lluviaDiurna > $umbralDiurna)
                || ($mm >= $umbralLluvia && $madrugada > $umbralMadrugada);

            // Analizar estado del día
            $estado = 'OPERATIVO';
            $razon = null;
            $origenInactivo = null;

            // 0. Verificar si es fin de semana (NO cuenta como día perdido, solo es no laboral)
            if ($esFinDeSemana && ! $ignorarFinDeSemana) {
                $estado = 'INACTIVO';
                $razon = 'Fin de semana (no laboral)';
                $origenInactivo = 'no_laboral';
                // NO incrementar totalDiasPerdidos - los fines de semana no generan déficit
            }
            // 1. Lluvia real en ventana operativa
            elseif ($lluviaRealHoy) {
                $estado = 'INACTIVO';
                $razon = ($madrugada > 2)
                    ? "Barro por lluvia de madrugada ({$madrugada} mm)"
                    : 'Lluvia diurna activa';
                $origenInactivo = 'lluvia';

                if ($diaCeroIndex === null) {
                    $diaCeroIndex = $posicion;
                }

                $totalDiasPerdidos++;
            } else {
                // 2. Lluvia nocturna (operativo condicional)
                if ($mm >= $umbralLluvia && $lluviaDiurna <= $umbralDiurna) {
                    $estado = 'OPERATIVO_CONDICIONAL';
                    $razon = 'Lluvia nocturna';
                }
                // 3. Barro por saturación + nubosidad + poco viento (solo si ayer hubo lluvia real)
                elseif ($saturacionAlta && $cloudCover > $umbralNubosidad && ! $secadoActivo && $lluviaRealAyer) {
                    $estado = 'INACTIVO';
                    $razon = 'Saturación alta + nubosidad + poco viento';
                    $origenInactivo = 'barro';

                    if ($diaCeroIndex === null) {
                        $diaCeroIndex = $posicion;
                    }

                    $totalDiasPerdidos++;
                }
            }

            // Día apto para mantenimiento: barro (sin lluvia fuerte ese día) o
            // lluvia moderada (bajo el tope y sin tormenta). El fin de semana
            // no cuenta.
            $esTormenta = in_array((int) ($weatherCodes[$index] ?? 0), self::CODIGOS_TORMENTA, true);
            $aptoMantenimiento = false;
            if ($estado === 'INACTIVO' && $origenInactivo !== 'no_laboral') {
                $aptoMantenimiento = $origenInactivo === 'barro'
                    || ($origenInactivo === 'lluvia' && $mm < $mantenimientoLluviaMax && ! $esTormenta);
            }

            if ($aptoMantenimiento) {
                $totalDiasAptos++;
                if ($diaApto === null) {
                    $diaApto = $fecha->copy();
                }
            }

            $diasDetalle[] = [
                'fecha' => $fecha,
                'fecha_str' => $fecha->format('d/m/Y'),
                'dia_semana' => $fecha->isoFormat('dddd'),
                'es_hoy' => $esHoy,
                'precipitacion_mm' => round($mm, 1),
                'nubosidad' => round($cloudCover, 0),
                'viento_max' => round($vientoMax, 1),
                'et0' => round($et0, 1),
                'lluvia_madrugada_mm' => round((float) $madrugada, 1),
                'lluvia_diurna_mm' => round((float) $lluviaDiurna, 1),
                'lluvia_nocturna_mm' => round((float) $lluviaNocturna, 1),
                'saturacion_index' => round($saturacionIndex, 2),
                'estado' => $estado,
                'razon' => $razon,
                'weather_code' => $weatherCodes[$index] ?? null,
                'apto_mantenimiento' => $aptoMantenimiento,
                'index' => $posicion,
            ];
        }

        // Calcular días operativos previos al Día Cero
        $diasOperativosPrevios = 0;
        $diasOperativosPosterior = 0;
        $totalDiasOperativos = 0;

        if ($diaCeroIndex !== null) {
            // Contar días operativos ANTES del primer día de lluvia
            for ($i = 0; $i < $diaCeroIndex; $i++) {
                if (in_array($diasDetalle[$i]['estado'], ['OPERATIVO', 'OPERATIVO_CONDICIONAL'], true)) {
                    $diasOperativosPrevios++;
                }
            }

            // Contar días operativos DESPUÉS de la ventana de lluvia
            for ($i = $diaCeroIndex + 1; $i < count($diasDetalle); $i++) {
                if (in_array($diasDetalle[$i]['estado'], ['OPERATIVO', 'OPERATIVO_CONDICIONAL'], true)) {
                    $diasOperativosPosterior++;
                }
            }
        }

        // Contar TODOS los días operativos en la ventana de 7 días
        foreach ($diasDetalle as $dia) {
            if (in_array($dia['estado'], ['OPERATIVO', 'OPERATIVO_CONDICIONAL'], true)) {
                $totalDiasOperativos++;
            }
        }

        // Calcular volumen de riesgo (días perdidos × meta diaria DEL LOTE)
        $meta = $this->calcularMetaDiaria($lote);
        $metaDiaria = $meta['valor'];
        $volumenRiesgo = $totalDiasPerdidos * $metaDiaria;

        return [
            'dias_detalle' => $diasDetalle,
            'total_dias_perdidos' => $totalDiasPerdidos,
            'total_dias_aptos_mantenimiento' => $totalDiasAptos,
            'dia_apto_mantenimiento' => $diaApto,
            'volumen_riesgo' => round($volumenRiesgo, 2),
            'meta_diaria' => $metaDiaria,
            'meta_fuente' => $meta['fuente'],
            'dia_cero_index' => $diaCeroIndex,
            'dias_operativos_previos' => $diasOperativosPrevios,
            'dias_operativos_posterior' => $diasOperativosPosterior,
            'total_dias_operativos' => $totalDiasOperativos,
        ];
    }

    /**
     * Calcula la meta diaria estimada basada en partes diarios históricos
     */
    /**
     * Produccion diaria promedio del lote (o global si no se indica lote).
     *
     * Se usan los ultimos 30 dias operativos; si no alcanza, todo el historico
     * del lote. Sin produccion devuelve 0 y fuente 'sin_datos': no se inventa
     * un deficit con una meta global.
     *
     * @return array{valor: float, fuente: string}
     */
    public function calcularMetaDiaria(?Lote $lote = null): array
    {
        $base = ParteDiario::query()->whereHas('cargas');

        if ($lote) {
            $base->where('id_lote', $lote->id_lote);
        }

        $reciente = (clone $base)
            ->where('fecha', '>=', Carbon::now()->subDays(30))
            ->withSum('cargas', 'peso_neto')
            ->get()
            ->avg('cargas_sum_peso_neto');

        if ($reciente) {
            return [
                'valor' => round($reciente / 1000.0, 2),
                'fuente' => $lote ? 'lote_30d' : 'global_30d',
            ];
        }

        $historico = $base->withSum('cargas', 'peso_neto')->get()->avg('cargas_sum_peso_neto');

        if ($historico) {
            return [
                'valor' => round($historico / 1000.0, 2),
                'fuente' => $lote ? 'lote_historico' : 'global_historico',
            ];
        }

        return ['valor' => 0.0, 'fuente' => 'sin_datos'];
    }

    /**
     * Calcula el costo estructural de un dia caido: solo la mano de obra
     * (jornales), que se paga igual aunque no se trabaje. La maquinaria
     * alquilada no cuenta: se paga por tonelada producida y en un dia
     * caido no hay produccion.
     */
    public function calcularCostoEstructuralDiario(Lote $lote): float
    {
        $empleados = $lote->empleados()->with('rolLaboral')->get();
        $fecha = now()->toDateString();

        $rolIds = $empleados
            ->map(fn ($empleado) => $empleado->id_rol_laboral ?? $empleado->rolLaboral?->id_rol_laboral)
            ->filter()
            ->unique()
            ->values();

        $jornalesPorRol = [];
        if ($rolIds->isNotEmpty()) {
            // Un solo viaje a historico para todos los roles (evita N+1). El
            // scope vigenteEnFecha ordena por fecha_inicio desc, asi que la
            // primera ocurrencia de cada rol es la vigencia mas reciente.
            HistoricoRolLaboral::query()
                ->whereIn('rol_laboral_id', $rolIds)
                ->vigenteEnFecha($fecha)
                ->get(['rol_laboral_id', 'jornal_diario'])
                ->each(function ($historico) use (&$jornalesPorRol) {
                    $jornalesPorRol[$historico->rol_laboral_id] ??= (float) $historico->jornal_diario;
                });
        }

        $costo = 0.0;

        foreach ($empleados as $empleado) {
            $rol = $empleado->rolLaboral;
            $rolId = $empleado->id_rol_laboral ?? $rol?->id_rol_laboral;

            if (! $rolId) {
                continue;
            }

            // Mismo fallback que EmpleadoPagoService::calcularCostoDia en dia
            // caido: historico vigente -> jornal del rol -> costo diario.
            $costo += (float) ($jornalesPorRol[$rolId]
                ?? $rol?->jornal_diario
                ?? $rol?->costo_diario
                ?? 0);
        }

        return round($costo, 2);
    }

    /**
     * Extrae solo días inactivos del análisis
     */
    public function extraerDiasInactivos(array $diasDetalle): array
    {
        return array_filter($diasDetalle, fn ($dia) => $dia['estado'] === 'INACTIVO');
    }

    /**
     * Tasa de acierto del pronostico: compara lo pronosticado contra lo real
     * ya persistido por lote/dia, normalizando a "trabajable" vs "no
     * trabajable" y excluyendo fines de semana (no laborales: no son fallos
     * del pronostico, sino dias sin operacion).
     *
     * @return array{aciertos: int, total: int, porcentaje: ?int}
     */
    public function tasaAcierto(Lote $lote, int $dias = 30): array
    {
        $desde = Carbon::now()->subDays($dias);

        $registros = ClimaDiaLote::query()
            ->where('id_lote', $lote->id_lote)
            ->whereDate('fecha', '>=', $desde)
            ->whereNotNull('estado_pronostico')
            ->whereNotNull('estado_real')
            ->orderBy('fecha')
            ->get(['fecha', 'estado_pronostico', 'estado_real']);

        $aciertos = 0;
        $total = 0;

        foreach ($registros as $registro) {
            if ($registro->fecha->isWeekend()) {
                continue;
            }

            $total++;

            if ($this->esEstadoOperativo($registro->estado_pronostico) === $this->esEstadoOperativo($registro->estado_real)) {
                $aciertos++;
            }
        }

        if ($total === 0) {
            return ['aciertos' => 0, 'total' => 0, 'porcentaje' => null];
        }

        return [
            'aciertos' => $aciertos,
            'total' => $total,
            'porcentaje' => (int) round($aciertos / $total * 100),
        ];
    }

    /**
     * Un estado es trabajable si es operativo pleno o condicional (lluvia
     * nocturna); INACTIVO (lluvia/barro) es no trabajable.
     */
    private function esEstadoOperativo(string $estado): bool
    {
        return in_array(strtoupper($estado), ['OPERATIVO', 'OPERATIVO_CONDICIONAL'], true);
    }
}
