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

test('sin historico la propuesta estima con los parametros por defecto', function () {
    // Sin historico se usan los parametros de fabrica (config/propuestas.php),
    // ajustables desde la pantalla de parametros de propuestas.
    [$lote] = loteConTareaParaPropuestas();

    $resultado = PropuestaAsignacionService::generar($lote->id_lote);
    $propuesta = collect($resultado['proposals'])->first();

    expect($resultado['error'])->toBeNull()
        ->and($propuesta)->not->toBeNull()
        ->and((int) $propuesta->suggested_team_size)->toBe(3)
        ->and((int) $propuesta->suggested_machinery_count)->toBe(2)
        ->and((float) $propuesta->estimated_person_days)->toBe(50.0)
        ->and((float) $propuesta->estimated_machine_days)->toBe(50.0)
        ->and((float) $propuesta->estimated_duration_days)->toBe(50.0)
        ->and($propuesta->meta['confidence'])->toBe('low')
        ->and((int) $propuesta->meta['defaults']['team_size'])->toBe(3)
        ->and((float) $propuesta->meta['default_rates']['machine_days_per_ha'])->toBe(5.0);
});

test('sin historico respeta los parametros ajustados por el usuario', function () {
    // Mismo patron que los parametros climaticos: el usuario define los
    // valores por defecto en vez de quedar atado a numeros fijos.
    [$lote] = loteConTareaParaPropuestas();

    app(PropuestasConfiguracionService::class)->guardar([
        'equipo_sugerido' => 7,
        'maquinarias_sugeridas' => 1,
        'personas_por_ha' => 4,
        'maquinarias_por_ha' => 2,
        'dias_por_ha' => 2,
    ]);

    $resultado = PropuestaAsignacionService::generar($lote->id_lote);
    $propuesta = collect($resultado['proposals'])->first();

    expect((int) $propuesta->suggested_team_size)->toBe(7)
        ->and((int) $propuesta->suggested_machinery_count)->toBe(1)
        ->and((float) $propuesta->estimated_person_days)->toBe(40.0)
        ->and((float) $propuesta->estimated_machine_days)->toBe(20.0)
        ->and((float) $propuesta->estimated_duration_days)->toBe(20.0)
        ->and((float) $propuesta->meta['default_rates']['person_days_per_ha'])->toBe(4.0);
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
