<?php

use App\Models\Insumo;
use App\Models\KitMantenimientoPreventivo;
use App\Models\Mantenimiento;
use App\Models\Maquinaria;
use App\Models\OrdenCompra;
use App\Models\TipoMantenimiento;
use App\Services\InventarioService;
use App\Services\MantenimientoService;
use App\Services\OrdenCompraService;
use App\Services\PropuestaCompraMantenimientoService;

/**
 * Orden preventiva con un kit de un insumo obligatorio sin stock.
 */
function mantenimientoConKitFaltante(): array
{
    $tipo = TipoMantenimiento::factory()->preventivo()->create();
    $maquinaria = Maquinaria::factory()->create();
    $mantenimiento = Mantenimiento::factory()->programado()->create([
        'id_maquinaria' => $maquinaria->id_maquinaria,
        'id_tipo_mantenimiento' => $tipo->id_tipo_mantenimiento,
    ]);
    $insumo = Insumo::factory()->create();
    KitMantenimientoPreventivo::factory()->create([
        'id_tipo_maquinaria' => $maquinaria->id_tipo_maquinaria,
        'id_insumo' => $insumo->id_insumo,
        'cantidad_requerida' => 10,
        'es_obligatorio' => true,
    ]);

    return [$mantenimiento, $insumo];
}

test('la propuesta de compra de mantenimiento genera una orden de compra real', function () {
    [$mantenimiento, $insumo] = mantenimientoConKitFaltante();

    $resultado = app(MantenimientoService::class)->aprobarMantenimiento($mantenimiento->id_mantenimiento);

    expect($resultado['success'])->toBeTrue();

    $orden = OrdenCompra::query()->first();

    expect($orden)->not->toBeNull()
        ->and($orden->origen_tipo)->toBe('propuesta_compra_mantenimiento')
        ->and($orden->numero)->toStartWith('OC-')
        ->and($orden->items)->toHaveCount(1)
        ->and($orden->items->first()->id_insumo)->toBe($insumo->id_insumo)
        ->and((float) $orden->items->first()->cantidad_pedida)->toBe(10.0)
        ->and($orden->estado)->toBe('enviada');
});

test('la orden de compra de mantenimiento es idempotente ante regeneracion', function () {
    [$mantenimiento, $insumo] = mantenimientoConKitFaltante();
    $servicio = app(PropuestaCompraMantenimientoService::class);
    $faltantes = [[
        'insumo_id' => $insumo->id_insumo,
        'insumo' => $insumo->nombre,
        'requerido' => 10,
        'disponible' => 0,
        'faltante' => 10,
    ]];

    $servicio->crearPropuesta($mantenimiento, $faltantes);
    $servicio->crearPropuesta($mantenimiento, $faltantes);

    expect(OrdenCompra::query()->count())->toBe(1);
});

test('la orden de compra de mantenimiento se recibe desde stock y se cierra sola', function () {
    [$mantenimiento, $insumo] = mantenimientoConKitFaltante();
    app(MantenimientoService::class)->aprobarMantenimiento($mantenimiento->id_mantenimiento);

    $orden = OrdenCompra::query()->first();
    app(OrdenCompraService::class)->registrarRecepcion($orden, $insumo->id_insumo, 10, 100);

    $orden = $orden->fresh(['items', 'movimientos']);

    expect($orden->estado)->toBe('recibida')
        ->and($orden->estaCerrada())->toBeTrue()
        ->and((float) $insumo->fresh()->stock)->toBe(10.0);
});

test('sin faltantes de kit no se genera orden de compra', function () {
    [$mantenimiento, $insumo] = mantenimientoConKitFaltante();
    InventarioService::registrarEntrada($insumo->id_insumo, 20, 50);

    $resultado = app(MantenimientoService::class)->aprobarMantenimiento($mantenimiento->id_mantenimiento);

    expect($resultado['success'])->toBeTrue()
        ->and($resultado['compra_generada'])->toBeFalse()
        ->and(OrdenCompra::query()->count())->toBe(0);
});
