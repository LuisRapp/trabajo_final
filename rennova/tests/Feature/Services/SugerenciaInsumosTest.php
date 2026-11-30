<?php

use App\Enums\TaskType;
use App\Models\Insumo;
use App\Models\Lote;
use App\Models\LoteInventario;
use App\Models\LoteTarea;
use App\Models\MovimientoStock;
use App\Models\ParteDiario;
use App\Models\PropuestaAsignacion;
use App\Models\PropuestaAsignacionInsumo;
use App\Services\AsignacionInsumosService;

/**
 * Crea un parte diario con una salida de insumo imputada.
 */
function consumoEnParte(Lote $lote, LoteTarea $tarea, Insumo $insumo, string $fecha, float $cantidad): void
{
    $pd = ParteDiario::factory()->create([
        'id_lote' => $lote->id_lote,
        'id_lote_tarea' => $tarea->id_lote_tarea,
        'fecha' => $fecha,
        'es_dia_caido' => false,
        'tipo_tarea' => TaskType::TALA_RASA->value,
    ]);

    MovimientoStock::factory()->salida()->create([
        'id_insumo' => $insumo->id_insumo,
        'id_parte_diario' => $pd->id_parte_diario,
        'fecha' => $fecha,
        'cantidad' => $cantidad,
    ]);
}

test('la cantidad sale del consumo de partes anteriores de esa tarea y descuenta el stock', function () {
    // Mediana diaria 20 -> 7 días = 140. Hay 50 en stock -> comprar 90.
    $lote = Lote::factory()->create(['especie' => 'Pino sp', 'superficie' => 10]);
    $tarea = LoteTarea::factory()->create([
        'id_lote' => $lote->id_lote,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'estado' => 'planificada',
        'superficie_afectada_ha' => 10,
    ]);

    $insumo = Insumo::factory()->create(['nombre' => 'Aceite de cadena', 'costo_unitario' => 10]);

    consumoEnParte($lote, $tarea, $insumo, now()->subDays(30)->toDateString(), 10);
    consumoEnParte($lote, $tarea, $insumo, now()->subDays(29)->toDateString(), 20);
    consumoEnParte($lote, $tarea, $insumo, now()->subDays(28)->toDateString(), 30);

    LoteInventario::factory()->create([
        'id_insumo' => $insumo->id_insumo,
        'cantidad_inicial' => 50,
        'cantidad_disponible' => 50,
        'agotado' => false,
    ]);

    $propuesta = PropuestaAsignacion::factory()->create([
        'id_lote' => $lote->id_lote,
        'id_lote_tarea' => $tarea->id_lote_tarea,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'especie' => 'Pino sp',
    ]);

    $fila = PropuestaAsignacionInsumo::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_insumo' => $insumo->id_insumo,
        'cantidad_semana_1' => null,
        'costo_estimado_semana_1' => null,
        'selected' => true,
    ]);

    app(AsignacionInsumosService::class)->ensureWeek1SupplyEstimates($propuesta->fresh());

    $fila->refresh();

    expect((float) $fila->cantidad_semana_1)->toBe(140.0)
        ->and((float) $fila->stock_disponible)->toBe(50.0)
        ->and((float) $fila->cantidad_a_comprar)->toBe(90.0)
        ->and((float) $fila->costo_estimado_semana_1)->toBe(900.0);
});

test('si el stock cubre la semana no hay nada que comprar', function () {
    $lote = Lote::factory()->create(['especie' => 'Pino sp', 'superficie' => 10]);
    $tarea = LoteTarea::factory()->create([
        'id_lote' => $lote->id_lote,
        'tipo_tarea' => TaskType::TALA_RASA->value,
        'estado' => 'planificada',
        'superficie_afectada_ha' => 10,
    ]);

    $insumo = Insumo::factory()->create(['costo_unitario' => 10]);
    consumoEnParte($lote, $tarea, $insumo, now()->subDays(10)->toDateString(), 2);

    LoteInventario::factory()->create([
        'id_insumo' => $insumo->id_insumo,
        'cantidad_inicial' => 100,
        'cantidad_disponible' => 100,
        'agotado' => false,
    ]);

    $propuesta = PropuestaAsignacion::factory()->create([
        'id_lote' => $lote->id_lote,
        'id_lote_tarea' => $tarea->id_lote_tarea,
        'tipo_tarea' => TaskType::TALA_RASA->value,
    ]);

    $fila = PropuestaAsignacionInsumo::factory()->create([
        'id_allocation_proposal' => $propuesta->id_allocation_proposal,
        'id_insumo' => $insumo->id_insumo,
        'cantidad_semana_1' => null,
        'costo_estimado_semana_1' => null,
        'selected' => true,
    ]);

    app(AsignacionInsumosService::class)->ensureWeek1SupplyEstimates($propuesta->fresh());

    $fila->refresh();

    expect((float) $fila->cantidad_semana_1)->toBe(14.0)
        ->and((float) $fila->cantidad_a_comprar)->toBe(0.0)
        ->and((float) $fila->costo_estimado_semana_1)->toBe(0.0);
});
