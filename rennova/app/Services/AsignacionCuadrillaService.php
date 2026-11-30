<?php

namespace App\Services;

use App\Enums\CapacidadCuadrilla;
use App\Enums\TaskType;

/**
 * Planificador de cuadrillas.
 *
 * Una cuadrilla es una plantilla con cantidades (por tipo de tarea): dice qué
 * capacidades hacen falta, cuántas y con qué se cubren. Su rendimiento (días
 * por hectárea) es de la plantilla, no del tipo de tarea.
 *
 * La cantidad de cuadrillas sale de los días objetivo: las necesarias para
 * terminar a tiempo, con tope en lo disponible. Si el objetivo no se alcanza,
 * usa todo lo que hay y lo informa.
 */
class AsignacionCuadrillaService
{
    /**
     * Plantilla de último recurso si el tipo de tarea no tiene una declarada.
     *
     * @var array{dias_por_ha: float, lineas: array<int, array<string, mixed>>}
     */
    private const PLANTILLA_MINIMA = [
        'dias_por_ha' => 5,
        'lineas' => [
            ['capacidad' => 'apoyo', 'cantidad' => 2, 'provision' => 'persona'],
        ],
    ];

    public function __construct(
        private readonly AsignacionDisponibilidadService $disponibilidad
    ) {}

    /**
     * @return array{
     *     dias_por_ha: float,
     *     dias_por_ha_origen: string,
     *     objetivo_dias: int,
     *     base_dias: float,
     *     cuadrillas_necesarias: int,
     *     cuadrillas_disponibles: int,
     *     cuadrillas: int,
     *     duracion_dias: float,
     *     personas_dia: int,
     *     maquinas_dia: int,
     *     requerimientos: array<int, array{capacidad: string, maquinas: int, personas: int, origen: string}>,
     *     faltantes: array<int, string>
     * }
     */
    public function planificar(TaskType $tipoTarea, float $superficie, ?float $diasPorHa = null): array
    {
        $plantillas = app(PropuestasConfiguracionService::class)->plantillas();
        $plantilla = (array) ($plantillas[$tipoTarea->value] ?? self::PLANTILLA_MINIMA);
        $objetivo = max(1, (int) config('propuestas.objetivo_dias', 30));

        $diasPorHaOrigen = ($diasPorHa !== null && $diasPorHa > 0) ? 'historico' : 'plantilla';
        $diasPorHa = $diasPorHaOrigen === 'historico'
            ? (float) $diasPorHa
            : (float) ($plantilla['dias_por_ha'] ?? self::PLANTILLA_MINIMA['dias_por_ha']);

        $base = round($diasPorHa * max(0.0, $superficie), 2);
        $necesarias = $base > 0 ? (int) ceil($base / $objetivo) : 1;

        $maquinas = $this->disponibilidad->maquinasPorCapacidad();
        $personas = $this->disponibilidad->personasPorCapacidad();

        [$lineas, $faltantes] = $this->resolverLineas(
            (array) ($plantilla['lineas'] ?? self::PLANTILLA_MINIMA['lineas']),
            $maquinas,
            $personas
        );

        $disponibles = $this->cuadrillasPosibles($lineas, $maquinas, $personas);
        $cuadrillas = max(1, min($necesarias, max(1, $disponibles)));
        $duracion = $base > 0 ? round($base / $cuadrillas, 2) : 0.0;

        $requerimientos = [];
        foreach ($lineas as $linea) {
            $cantidad = (int) $linea['cantidad'] * $cuadrillas;
            $esMaquina = $linea['provision'] === 'maquina';

            $requerimientos[] = [
                'capacidad' => (string) $linea['capacidad'],
                // Un operario por maquina: si la linea es de maquina, tambien
                // lleva la persona que la maneja.
                'maquinas' => $esMaquina ? $cantidad : 0,
                'personas' => $cantidad,
                'origen' => (string) ($linea['origen'] ?? 'principal'),
            ];
        }

        $personasDia = array_sum(array_column($requerimientos, 'personas'));
        $maquinasDia = array_sum(array_column($requerimientos, 'maquinas'));

        return [
            'personas_dia' => $personasDia,
            'maquinas_dia' => $maquinasDia,
            'dias_por_ha' => round($diasPorHa, 2),
            'dias_por_ha_origen' => $diasPorHaOrigen,
            'objetivo_dias' => $objetivo,
            'base_dias' => $base,
            'cuadrillas_necesarias' => $necesarias,
            'cuadrillas_disponibles' => $disponibles,
            'cuadrillas' => $cuadrillas,
            'duracion_dias' => $duracion,
            'requerimientos' => $requerimientos,
            'faltantes' => $faltantes,
        ];
    }

    /**
     * Resuelve los respaldos: una linea de máquina sin disponibilidad pasa a
     * su alternativa (por ejemplo corte mecánico -> corte manual).
     *
     * @param  array<int, array<string, mixed>>  $lineas
     * @param  array<string, int>  $maquinas
     * @param  array<string, int>  $personas
     * @return array{0: array<int, array<string, mixed>>, 1: array<int, string>}
     */
    private function resolverLineas(array $lineas, array $maquinas, array $personas): array
    {
        $resueltas = [];
        $faltantes = [];

        foreach ($lineas as $linea) {
            $linea['origen'] = 'principal';

            if ($linea['provision'] === 'maquina' && ($maquinas[$linea['capacidad']] ?? 0) === 0 && isset($linea['respaldo'])) {
                $linea = array_merge($linea['respaldo'], ['origen' => 'respaldo']);
            }

            $cantidad = (int) $linea['cantidad'];
            $disponibleMaquina = $linea['provision'] === 'maquina' ? ($maquinas[$linea['capacidad']] ?? 0) : null;
            $disponiblePersona = $personas[$linea['capacidad']] ?? 0;

            // Una maquina sin operario de su capacidad no se puede usar.
            $motivo = null;
            if ($disponibleMaquina !== null && $disponibleMaquina < $cantidad) {
                $motivo = 'sin máquina libre';
            } elseif ($disponiblePersona < $cantidad) {
                $motivo = $disponibleMaquina === null ? 'sin personal libre' : 'sin operario libre';
            }

            if ($motivo !== null) {
                $faltantes[] = CapacidadCuadrilla::etiqueta((string) $linea['capacidad']).' ('.$motivo.')';
            }

            $resueltas[] = $linea;
        }

        return [$resueltas, array_values(array_unique($faltantes))];
    }

    /**
     * Cuántas cuadrillas completas se pueden armar con lo disponible.
     *
     * @param  array<int, array<string, mixed>>  $lineas
     * @param  array<string, int>  $maquinas
     * @param  array<string, int>  $personas
     */
    private function cuadrillasPosibles(array $lineas, array $maquinas, array $personas): int
    {
        $posibles = null;

        foreach ($lineas as $linea) {
            $cantidad = max(1, (int) $linea['cantidad']);
            $personasDisponibles = $personas[$linea['capacidad']] ?? 0;

            $porLinea = $linea['provision'] === 'maquina'
                ? min(
                    intdiv($maquinas[$linea['capacidad']] ?? 0, $cantidad),
                    intdiv($personasDisponibles, $cantidad)
                )
                : intdiv($personasDisponibles, $cantidad);

            $posibles = $posibles === null ? $porLinea : min($posibles, $porLinea);
        }

        return (int) ($posibles ?? 0);
    }
}
