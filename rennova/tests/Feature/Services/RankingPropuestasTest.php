<?php

use App\Enums\TaskType;
use App\Models\Carga;
use App\Models\Empleado;
use App\Models\Insumo;
use App\Models\Lote;
use App\Models\Maquinaria;
use App\Models\MovimientoStock;
use App\Models\ParteDiario;
use App\Models\PropuestaAsignacion;
use App\Models\TipoMaquinaria;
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

test('el ranking de empleados ordena por toneladas por dia y no por dias de asistencia', function () {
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
        ->and((float) $filas[0]->rendimiento_tn_dia)->toBe(10.0)
        ->and((int) $filas[1]->days_count)->toBe(2)
        ->and((float) $filas[1]->rendimiento_tn_dia)->toBe(1.0);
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

test('la seleccion de maquinaria propone una de cada tipo y no dos iguales', function () {
    // S11: dos gruas (o dos skidders) no aportan a un lote. La grua carga al
    // camion y el skidder saca los arboles del monte: hacen falta las dos.
    $lote = lotePino();
    $tipoGrua = TipoMaquinaria::factory()->create(['nombre' => 'Grúa']);
    $tipoSkidder = TipoMaquinaria::factory()->create(['nombre' => 'Skidder']);

    Maquinaria::factory()->count(2)->create(['id_tipo_maquinaria' => $tipoGrua->id_tipo_maquinaria]);
    $skidder = Maquinaria::factory()->create(['id_tipo_maquinaria' => $tipoSkidder->id_tipo_maquinaria]);

    $propuesta = PropuestaAsignacion::factory()->create([
        'id_lote' => $lote->id_lote,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'especie' => 'Pino sp',
        'suggested_machinery_count' => 2,
    ]);

    app(AsignacionCandidatosService::class)->populateProposalCandidates(
        $propuesta,
        TaskType::TALA_RASA,
        'Pino sp',
        now()->subMonths(24),
    );

    $ids = $propuesta->proposedMaquinarias()
        ->where('selected', true)
        ->pluck('id_maquinaria')
        ->map(fn ($v) => (int) $v)
        ->all();

    $tiposElegidos = Maquinaria::query()
        ->whereIn('id_maquinaria', $ids)
        ->pluck('id_tipo_maquinaria')
        ->map(fn ($v) => (int) $v)
        ->all();

    expect($ids)->toHaveCount(2)
        ->and($tiposElegidos)->toContain((int) $skidder->id_tipo_maquinaria)
        ->and(array_count_values($tiposElegidos)[(int) $tipoGrua->id_tipo_maquinaria])->toBe(1)
        ->and(array_count_values($tiposElegidos)[(int) $tipoSkidder->id_tipo_maquinaria])->toBe(1);
});

test('la capacidad del catalogo manda sobre el nombre del tipo', function () {
    // Un tipo llamado "Tractor" declarado como carga tiene que entrar como
    // grua; y uno llamado "Grua" declarado extraccion no puede ocupar la carga.
    $lote = lotePino();
    $tipoCarga = TipoMaquinaria::factory()->create(['nombre' => 'Tractor comun', 'categoria' => 'carga']);
    $tipoExtraccion = TipoMaquinaria::factory()->create(['nombre' => 'Grúa', 'categoria' => 'extraccion']);

    $cargadora = Maquinaria::factory()->create(['id_tipo_maquinaria' => $tipoCarga->id_tipo_maquinaria]);
    Maquinaria::factory()->create(['id_tipo_maquinaria' => $tipoExtraccion->id_tipo_maquinaria]);

    $propuesta = PropuestaAsignacion::factory()->create([
        'id_lote' => $lote->id_lote,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'especie' => 'Pino sp',
        'suggested_machinery_count' => 1,
    ]);

    app(AsignacionCandidatosService::class)->populateProposalCandidates(
        $propuesta,
        TaskType::TALA_RASA,
        'Pino sp',
        now()->subMonths(24),
    );

    expect($propuesta->proposedMaquinarias()->where('selected', true)->pluck('id_maquinaria')->all())
        ->toBe([$cargadora->id_maquinaria]);
});

test('una maquina de capacidad otra no entra en la cuadrilla', function () {
    $lote = lotePino();
    $tipoOtra = TipoMaquinaria::factory()->create(['nombre' => 'Topadora', 'categoria' => 'otra']);
    Maquinaria::factory()->create(['id_tipo_maquinaria' => $tipoOtra->id_tipo_maquinaria]);

    $propuesta = PropuestaAsignacion::factory()->create([
        'id_lote' => $lote->id_lote,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'especie' => 'Pino sp',
        'suggested_machinery_count' => 2,
    ]);

    $plan = [
        'requerimientos' => [
            ['capacidad' => 'carga', 'maquinas' => 1, 'personas' => 1, 'origen' => 'principal'],
        ],
    ];

    app(AsignacionCandidatosService::class)->populateProposalCandidates(
        $propuesta,
        TaskType::TALA_RASA,
        'Pino sp',
        now()->subMonths(24),
        $plan,
    );

    expect($propuesta->proposedMaquinarias()->pluck('id_maquinaria')->all())->toBeEmpty();
});

test('con una sola maquina disponible elige la grua antes que nada', function () {
    $lote = lotePino();
    $tipoGrua = TipoMaquinaria::factory()->create(['nombre' => 'Grúa']);
    $grua = Maquinaria::factory()->create(['id_tipo_maquinaria' => $tipoGrua->id_tipo_maquinaria]);

    $propuesta = PropuestaAsignacion::factory()->create([
        'id_lote' => $lote->id_lote,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'especie' => 'Pino sp',
        'suggested_machinery_count' => 1,
    ]);

    app(AsignacionCandidatosService::class)->populateProposalCandidates(
        $propuesta,
        TaskType::TALA_RASA,
        'Pino sp',
        now()->subMonths(24),
    );

    expect($propuesta->proposedMaquinarias()->where('selected', true)->pluck('id_maquinaria')->all())
        ->toBe([$grua->id_maquinaria]);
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
