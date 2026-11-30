<?php

use App\Enums\TaskType;
use App\Models\Lote;
use App\Models\LoteTarea;
use App\Services\PropuestaAsignacionService;
use App\Services\PropuestasConfiguracionService;

beforeEach(fn () => PropuestasConfiguracionService::limpiarCache());
afterEach(fn () => PropuestasConfiguracionService::limpiarCache());

function loteConTareaParaPropuestas(array $atributosLote = [], array $atributosTarea = []): array
{
    $lote = Lote::factory()->create(array_merge([
        'estado' => 'activo',
        'especie' => 'Pino sp',
        'superficie' => 10,
        'main_task_type' => TaskType::TALA_RASA->value,
    ], $atributosLote));

    $tarea = LoteTarea::factory()->create(array_merge([
        'id_lote' => $lote->id_lote,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'estado' => 'planificada',
        'superficie_afectada_ha' => 10,
    ], $atributosTarea));

    return [$lote, $tarea];
}

test('sin historico arma la cuadrilla de la plantilla y la dimensiona al objetivo', function () {
    // Plantilla de tala sin historico ni recursos: 1 extraccion + 1 carga +
    // 1 corte (cae a manual) + 2 apoyo, a 5 dias por hectarea. 10 ha = 50 dias.
    [$lote] = loteConTareaParaPropuestas();

    $resultado = PropuestaAsignacionService::generar($lote->id_lote);
    $propuesta = collect($resultado['proposals'])->first();

    expect($resultado['error'])->toBeNull()
        ->and($propuesta)->not->toBeNull()
        ->and((int) $propuesta->suggested_team_size)->toBe(5)
        ->and((int) $propuesta->suggested_machinery_count)->toBe(2)
        ->and((float) $propuesta->estimated_duration_days)->toBe(50.0)
        ->and((float) $propuesta->estimated_person_days)->toBe(250.0)
        ->and((float) $propuesta->estimated_machine_days)->toBe(100.0)
        ->and($propuesta->meta['cuadrilla']['cuadrillas'])->toBe(1)
        ->and($propuesta->meta['cuadrilla']['dias_por_ha_origen'])->toBe('plantilla')
        ->and($propuesta->meta['confidence'])->toBe('low');
});

test('reparte el trabajo en varias cuadrillas cuando hay recursos y el objetivo lo pide', function () {
    // 10 ha a 5 dias/ha = 50 dias con una cuadrilla. Objetivo 10 dias y taller
    // suficiente: 5 cuadrillas, 10 dias y todos los recursos.
    [$lote] = loteConTareaParaPropuestas();

    config(['propuestas.objetivo_dias' => 10]);

    foreach (['extraccion', 'carga', 'corte_mecanico'] as $capacidad) {
        $tipo = \App\Models\TipoMaquinaria::factory()->create([
            'nombre' => 'Tipo '.$capacidad,
            'categoria' => $capacidad,
        ]);
        \App\Models\Maquinaria::factory()->count(5)->create(['id_tipo_maquinaria' => $tipo->id_tipo_maquinaria]);

        $rol = \App\Models\RolLaboral::factory()->create([
            'nombre' => 'Rol '.$capacidad,
            'comportamiento' => $capacidad,
        ]);
        \App\Models\Empleado::factory()->count(5)->create(['id_rol_laboral' => $rol->id_rol_laboral]);
    }

    $rolApoyo = \App\Models\RolLaboral::factory()->create(['nombre' => 'Peón', 'comportamiento' => 'apoyo']);
    \App\Models\Empleado::factory()->count(10)->create(['id_rol_laboral' => $rolApoyo->id_rol_laboral]);

    $resultado = PropuestaAsignacionService::generar($lote->id_lote);
    $propuesta = collect($resultado['proposals'])->first();

    expect($propuesta->meta['cuadrilla']['cuadrillas_necesarias'])->toBe(5)
        ->and($propuesta->meta['cuadrilla']['cuadrillas_disponibles'])->toBe(5)
        ->and($propuesta->meta['cuadrilla']['cuadrillas'])->toBe(5)
        ->and((float) $propuesta->estimated_duration_days)->toBe(10.0)
        ->and((int) $propuesta->suggested_machinery_count)->toBe(15)
        ->and((int) $propuesta->suggested_team_size)->toBe(25);
});

test('si no alcanza con lo disponible usa todo y lo informa', function () {
    // Objetivo 5 dias para 10 ha (50 dias de una cuadrilla): necesita 10 y hay 1.
    [$lote] = loteConTareaParaPropuestas();

    config(['propuestas.objetivo_dias' => 5]);

    foreach (['extraccion', 'carga'] as $capacidad) {
        $tipo = \App\Models\TipoMaquinaria::factory()->create([
            'nombre' => 'Tipo '.$capacidad,
            'categoria' => $capacidad,
        ]);
        \App\Models\Maquinaria::factory()->create(['id_tipo_maquinaria' => $tipo->id_tipo_maquinaria]);

        $rol = \App\Models\RolLaboral::factory()->create([
            'nombre' => 'Rol '.$capacidad,
            'comportamiento' => $capacidad,
        ]);
        \App\Models\Empleado::factory()->create(['id_rol_laboral' => $rol->id_rol_laboral]);
    }

    $resultado = PropuestaAsignacionService::generar($lote->id_lote);
    $propuesta = collect($resultado['proposals'])->first();

    expect($propuesta->meta['cuadrilla']['cuadrillas_necesarias'])->toBe(10)
        ->and($propuesta->meta['cuadrilla']['cuadrillas'])->toBe(1)
        ->and((float) $propuesta->estimated_duration_days)->toBe(50.0)
        ->and($propuesta->meta['cuadrilla']['faltantes'])->not->toBeEmpty();
});

test('sin superficie propia la tarea usa la del lote sin marcarse como dudosa', function () {
    // Regla: la superficie se carga al crear el lote. Si no se rectifica en la
    // tarea, se usa la del lote y no es una estimacion de baja confianza.
    [$lote] = loteConTareaParaPropuestas(
        ['superficie' => 80],
        ['superficie_afectada_ha' => null],
    );

    $resultado = PropuestaAsignacionService::generar($lote->id_lote);
    $propuesta = collect($resultado['proposals'])->first();

    expect($propuesta->meta['area_source'])->toBe('lote_total')
        ->and($propuesta->meta['review_required'])->toBeTrue() // sigue siendo baja confianza por falta de historico
        ->and((float) $propuesta->superficie_ha)->toBe(80.0);
});

test('con historico, la superficie del lote no marca la propuesta como dudosa', function () {
    // review_required tiene que salir solo por falta de historico, no por usar
    // la superficie del lote.
    [$lote, $tarea] = loteConTareaParaPropuestas(
        ['superficie' => 80],
        ['superficie_afectada_ha' => null],
    );

    $empleado = \App\Models\Empleado::factory()->create();

    // 5 corridas separadas por mas de 7 dias: la cascada llega a task+species.
    foreach ([100, 80, 60, 40, 20] as $dias) {
        $pd = \App\Models\ParteDiario::factory()->create([
            'id_lote' => $lote->id_lote,
            'id_lote_tarea' => $tarea->id_lote_tarea,
            'fecha' => now()->subDays($dias)->toDateString(),
            'es_dia_caido' => false,
            'tipo_tarea' => TaskType::TALA_RASA->value,
        ]);
        $pd->empleados()->attach($empleado->id_empleado);
    }

    $resultado = PropuestaAsignacionService::generar($lote->id_lote);
    $propuesta = collect($resultado['proposals'])->first();

    expect($propuesta->meta['fallback_used'])->toBe('task+species')
        ->and($propuesta->meta['samples']['runs'])->toBe(5)
        ->and($propuesta->meta['area_source'])->toBe('lote_total')
        ->and($propuesta->meta['review_required'])->toBeFalse();
});

test('la generacion guarda la seleccion propuesta para medir aceptacion', function () {
    [$lote] = loteConTareaParaPropuestas();

    $resultado = \App\Services\PropuestaAsignacionService::generar($lote->id_lote);
    $propuesta = collect($resultado['proposals'])->first();

    expect($propuesta->meta['seleccion_inicial'])->toBeArray()
        ->and($propuesta->meta['seleccion_inicial'])->toHaveKeys(['empleados', 'maquinarias', 'insumos']);
});

test('no preselecciona una maquina si no hay operario disponible', function () {
    // Una grua sin operario libre no se aplica sola: queda como candidata y se
    // informa el motivo.
    [$lote] = loteConTareaParaPropuestas();

    $tipo = \App\Models\TipoMaquinaria::factory()->create(['nombre' => 'Grúa', 'categoria' => 'carga']);
    \App\Models\Maquinaria::factory()->create(['id_tipo_maquinaria' => $tipo->id_tipo_maquinaria]);

    $resultado = PropuestaAsignacionService::generar($lote->id_lote);
    $propuesta = collect($resultado['proposals'])->first();

    expect($propuesta->proposedMaquinarias->where('selected', true))->toHaveCount(0)
        ->and($propuesta->meta['cuadrilla']['faltantes'])->toContain('Carga (sin operario libre)');
});

test('los insumos sugeridos se persisten sin seleccionar', function () {
    // S8: se guardaban con selected = true y una orden de compra de 10 insumos
    // salia sin que el usuario eligiera nada.
    [$lote] = loteConTareaParaPropuestas();

    \App\Models\MovimientoStock::factory()->salida()->create([
        'fecha' => now()->subDays(5)->toDateString(),
    ]);

    $resultado = PropuestaAsignacionService::generar($lote->id_lote);
    $propuesta = collect($resultado['proposals'])->first();

    expect($propuesta->proposedInsumos)->not->toBeEmpty()
        ->and($propuesta->proposedInsumos->where('selected', true))->toHaveCount(0);
});
