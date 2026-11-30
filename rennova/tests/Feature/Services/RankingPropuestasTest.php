<?php

use App\Enums\TaskType;
use App\Models\Carga;
use App\Models\Empleado;
use App\Models\Insumo;
use App\Models\Lote;
use App\Models\MovimientoStock;
use App\Models\ParteDiario;
use App\Models\PropuestaAsignacion;
use App\Services\AsignacionCandidatosService;
use App\Services\HistoricalTaskPerformanceRepository;

function parteConCarga(Lote $lote, string $fecha, float $pesoNeto, array $empleados = [], array $maquinarias = []): void
{
    $pd = ParteDiario::factory()->create([
        'id_lote' => $lote->id_lote,
        'fecha' => $fecha,
        'es_dia_caido' => false,
        'tipo_tarea' => TaskType::TALA_RASA->value,
    ]);

    $carga = Carga::factory()->create([
        'id_lote' => $lote->id_lote,
        'id_parte_diario' => $pd->id_parte_diario,
        'peso_bruto' => $pesoNeto + 10000,
        'tara' => 10000,
        'peso_neto' => $pesoNeto,
    ]);

    if ($empleados !== []) {
        $carga->empleados()->attach($empleados);
    }

    if ($maquinarias !== []) {
        $carga->maquinarias()->attach($maquinarias);
    }
}

function lotePino(): Lote
{
    return Lote::factory()->create(['especie' => 'Pino sp', 'superficie' => 10, 'estado' => 'activo']);
}

test('el ranking de empleados ordena por kg por dia y no por dias de asistencia', function () {
    // S9: el ranking era COUNT(DISTINCT parte_diario): "los mismos de siempre".
    $lote = lotePino();
    $rinde = Empleado::factory()->create(['apellido' => 'Rinde']);
    $asiste = Empleado::factory()->create(['apellido' => 'Asiste']);

    parteConCarga($lote, now()->subDays(10)->toDateString(), 10000, [$rinde->id_empleado]);
    parteConCarga($lote, now()->subDays(9)->toDateString(), 1000, [$asiste->id_empleado]);
    parteConCarga($lote, now()->subDays(8)->toDateString(), 1000, [$asiste->id_empleado]);

    $filas = app(HistoricalTaskPerformanceRepository::class)
        ->topEmployeesForTaskAndSpecies(TaskType::TALA_RASA->value, 'Pino sp', now()->subMonths(24), 10);

    expect($filas)->toHaveCount(2)
        ->and((int) $filas[0]->id_empleado)->toBe((int) $rinde->id_empleado)
        ->and((float) $filas[0]->rendimiento_kg_dia)->toBe(10000.0)
        ->and((int) $filas[1]->days_count)->toBe(2);
});

test('sin pesos cargados el ranking cae a los dias de historial', function () {
    // La produccion no siempre tiene peso: ahi los dias siguen siendo el criterio.
    $lote = lotePino();
    $uno = Empleado::factory()->create();
    $tres = Empleado::factory()->create();

    parteConCarga($lote, now()->subDays(10)->toDateString(), 0, [$uno->id_empleado]);
    foreach ([9, 8] as $dia) {
        parteConCarga($lote, now()->subDays($dia)->toDateString(), 0, [$tres->id_empleado]);
    }

    $filas = app(HistoricalTaskPerformanceRepository::class)
        ->topEmployeesForTaskAndSpecies(TaskType::TALA_RASA->value, 'Pino sp', now()->subMonths(24), 10);

    expect((int) $filas[0]->id_empleado)->toBe((int) $tres->id_empleado);
});

test('el ranking completa con el historico registrado a nivel parte diario', function () {
    // S10: el calculo de estimaciones lee las dos fuentes; el ranking solo
    // carga_empleado y quedaba vacio con cuadrillas cargadas en el parte.
    $lote = lotePino();
    $empleado = Empleado::factory()->create();

    $pd = ParteDiario::factory()->create([
        'id_lote' => $lote->id_lote,
        'fecha' => now()->subDays(5)->toDateString(),
        'es_dia_caido' => false,
        'tipo_tarea' => TaskType::TALA_RASA->value,
    ]);
    $pd->empleados()->attach($empleado->id_empleado);

    $propuesta = PropuestaAsignacion::factory()->create([
        'id_lote' => $lote->id_lote,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'especie' => 'Pino sp',
        'suggested_machinery_count' => 0,
    ]);

    app(AsignacionCandidatosService::class)->populateProposalCandidates(
        $propuesta,
        TaskType::TALA_RASA,
        'Pino sp',
        now()->subMonths(24),
    );

    expect($propuesta->proposedEmployees()->pluck('id_empleado')->all())
        ->toContain($empleado->id_empleado);
});

test('el bonus por tipo de maquinaria no le gana a una maquina con historial', function () {
    // S11: el bonus era +1000 y cualquier grua pasaba al frente.
    $servicio = app(AsignacionCandidatosService::class);

    $gruaSinHistorial = (object) ['tipo_nombre' => 'Grúa', 'modelo' => null, 'days_count' => 0, 'rendimiento_kg_dia' => null];

    expect($servicio->puntajeMaquinaria($gruaSinHistorial))->toBeLessThan(1.0);
});

test('los insumos dados de baja no aparecen como sugerencia', function () {
    // S12: la consulta no filtraba insumos.deleted_at.
    $insumo = Insumo::factory()->create();
    MovimientoStock::factory()->salida()->create([
        'id_insumo' => $insumo->id_insumo,
        'fecha' => now()->subDays(3)->toDateString(),
    ]);
    $insumo->delete();

    $filas = app(HistoricalTaskPerformanceRepository::class)->topInsumosBySalidas(now()->subMonths(24), 10);

    expect(collect($filas)->pluck('id_insumo')->map(fn ($v) => (int) $v)->all())
        ->not->toContain((int) $insumo->id_insumo);
});
