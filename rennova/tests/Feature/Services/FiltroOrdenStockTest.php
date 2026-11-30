<?php

use App\Models\Insumo;
use App\Models\OrdenCompra;
use App\Models\OrdenCompraItem;
use App\Services\InventarioService;

test('el lote muestra su orden y se filtra por ella', function () {
    $insumo = Insumo::factory()->create();

    $orden = OrdenCompra::create(['origen_tipo' => 'manual', 'fecha_envio' => now()]);
    $orden->update(['numero' => 'OC-000009']);
    OrdenCompraItem::create([
        'id_orden_compra' => $orden->id,
        'id_insumo' => $insumo->id_insumo,
        'cantidad_pedida' => 5,
        'precio_estimado' => 10,
    ]);

    // Ingreso con orden y compra sin orden.
    InventarioService::registrarEntrada($insumo->id_insumo, 5, 10, ['id_orden_compra' => $orden->id]);
    InventarioService::registrarEntrada($insumo->id_insumo, 3, 10, ['motivo' => 'Compra urgente']);

    $conOrden = InventarioService::consultaLotesFiltrados(['estado' => 'todos', 'orden' => $orden->id])->get();
    $sinOrden = InventarioService::consultaLotesFiltrados(['estado' => 'todos', 'orden' => 'sin'])->get();

    expect($conOrden)->toHaveCount(1)
        ->and($conOrden->first()->orden_numero)->toBe('OC-000009')
        ->and($sinOrden)->toHaveCount(1)
        ->and($sinOrden->first()->orden_numero)->toBeNull();
});
