<?php

use App\Services\AsignacionMetricasService;

function registroParteDiario(string $fecha, int $empleados, int $maquinas, float $superficie = 10.0, string $tipo = 'tala_rasa', ?int $idTarea = 1): object
{
    return (object) [
        'id_parte_diario' => crc32($fecha) % 100000,
        'id_lote' => 1,
        'id_lote_tarea' => $idTarea,
        'fecha' => $fecha,
        'tipo_tarea' => $tipo,
        'especie' => 'Pino sp',
        'superficie' => $superficie,
        'empleados_count' => $empleados,
        'maquinarias_count' => $maquinas,
    ];
}

test('el cuantil interpola linealmente entre valores ordenados', function () {
    $servicio = new AsignacionMetricasService();

    expect($servicio->quantile(collect([1, 2, 3, 4]), 0.5))->toBe(2.5)
        ->and($servicio->quantile(collect([10]), 0.5))->toBe(10.0)
        ->and($servicio->quantile(collect([]), 0.5))->toBeNull();
});

test('corta un run cuando el gap supera los dias configurados', function () {
    $servicio = new AsignacionMetricasService();

    $records = collect([
        registroParteDiario('2026-01-01', 4, 0),
        registroParteDiario('2026-01-02', 4, 0),
        registroParteDiario('2026-01-20', 4, 0),
    ]);

    $runs = $servicio->buildRuns($records, 7);

    expect($runs)->toHaveCount(2)
        ->and($runs[0]['duration_days'])->toBe(2)
        ->and($runs[1]['duration_days'])->toBe(1);
});

test('un run sin maquinaria sugiere cero maquinas y al menos una persona', function () {
    $servicio = new AsignacionMetricasService();

    $records = collect([
        registroParteDiario('2026-01-01', 6, 0),
        registroParteDiario('2026-01-02', 6, 0),
        registroParteDiario('2026-01-03', 4, 0),
    ]);

    $metricas = $servicio->computeMetrics($servicio->buildRuns($records, 7));

    expect($metricas['suggested_machinery_count'])->toBe(0)
        ->and($metricas['suggested_team_size'])->toBeGreaterThanOrEqual(1);
});

test('un run con dos maquinas sugiere dos maquinas', function () {
    $servicio = new AsignacionMetricasService();

    $records = collect([
        registroParteDiario('2026-01-01', 6, 2),
        registroParteDiario('2026-01-02', 6, 2),
    ]);

    $metricas = $servicio->computeMetrics($servicio->buildRuns($records, 7));

    expect($metricas['suggested_machinery_count'])->toBe(2);
});

test('sin registros las metricas quedan en null', function () {
    $servicio = new AsignacionMetricasService();

    $metricas = $servicio->computeMetrics(collect());

    expect($metricas['suggested_team_size'])->toBeNull()
        ->and($metricas['suggested_machinery_count'])->toBeNull()
        ->and($metricas['kpi']['person_days_per_ha']['n'])->toBe(0);
});
