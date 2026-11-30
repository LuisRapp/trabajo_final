<?php

use App\Enums\TaskType;
use App\Models\Lote;
use App\Models\LoteTarea;
use App\Services\PropuestaAsignacionService;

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

test('sin historico la propuesta no sugiere maquinaria ni estima maquina-dia', function () {
    // S5: suggestFromRuns forzaba max(1) tambien para maquinarias, y el default
    // ponia 5 maquina-dia por hectarea aunque no hubiera una sola maquina.
    [$lote] = loteConTareaParaPropuestas();

    $resultado = PropuestaAsignacionService::generar($lote->id_lote);
    $propuesta = collect($resultado['proposals'])->first();

    expect($resultado['error'])->toBeNull()
        ->and($propuesta)->not->toBeNull()
        ->and((int) $propuesta->suggested_machinery_count)->toBe(0)
        ->and($propuesta->estimated_machine_days)->toBeNull()
        ->and($propuesta->estimated_person_days)->not->toBeNull()
        ->and($propuesta->proposedMaquinarias)->toHaveCount(0)
        ->and($propuesta->meta['default_rates']['machine_days_per_ha'])->toBeNull();
});

test('una tarea sin superficie propia queda marcada como estimada sobre el lote', function () {
    // S7: sin superficie de tarea se usaba la superficie total del lote y las
    // metricas por hectarea quedaban infladas en silencio.
    [$lote] = loteConTareaParaPropuestas(
        ['superficie' => 80],
        ['superficie_afectada_ha' => null],
    );

    $resultado = PropuestaAsignacionService::generar($lote->id_lote);
    $propuesta = collect($resultado['proposals'])->first();

    expect($propuesta->meta['area_source'])->toBe('lote_total')
        ->and($propuesta->meta['review_required'])->toBeTrue()
        ->and((float) $propuesta->superficie_ha)->toBe(80.0);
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
