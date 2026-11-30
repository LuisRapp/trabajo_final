<?php

use App\Models\Insumo;
use App\Models\Lote;
use App\Models\OrdenCompra;
use App\Models\PropuestaAsignacion;
use App\Models\PropuestaAsignacionInsumo;
use App\Services\OrdenCompraService;

function propuestaConInsumos(array $filas): PropuestaAsignacion
{
    $lote = Lote::factory()->create();
    $propuesta = PropuestaAsignacion::factory()->for($lote, 'lote')->create(['status' => 'draft']);

    foreach ($filas as $fila) {
        PropuestaAsignacionInsumo::factory()->create(array_merge([
            'id_allocation_proposal' => $propuesta->id_allocation_proposal,
            'selected' => true,
        ], $fila));
    }

    return $propuesta->fresh();
}

test('la orden toma solo los insumos tildados que faltan comprar', function () {
    $compra = Insumo::factory()->create();
    $stock = Insumo::factory()->create();
    $sinTildar = Insumo::factory()->create();

    $propuesta = propuestaConInsumos([
        ['id_insumo' => $compra->id_insumo, 'cantidad_semana_1' => 10, 'stock_disponible' => 2, 'cantidad_a_comprar' => 8, 'selected' => true],
        ['id_insumo' => $stock->id_insumo, 'cantidad_semana_1' => 10, 'stock_disponible' => 10, 'cantidad_a_comprar' => 0, 'selected' => true],
        ['id_insumo' => $sinTildar->id_insumo, 'cantidad_semana_1' => 5, 'stock_disponible' => 0, 'cantidad_a_comprar' => 5, 'selected' => false],
    ]);

    $orden = app(OrdenCompraService::class)->crearDesdePropuesta($propuesta);

    expect($orden)->not->toBeNull()
        ->and($orden->numero)->toStartWith('OC-')
        ->and($orden->items)->toHaveCount(1)
        ->and((int) $orden->items->first()->id_insumo)->toBe((int) $compra->id_insumo)
        ->and((float) $orden->items->first()->cantidad_pedida)->toBe(8.0);
});

test('crear la orden dos veces no duplica', function () {
    $insumo = Insumo::factory()->create();
    $propuesta = propuestaConInsumos([
        ['id_insumo' => $insumo->id_insumo, 'cantidad_a_comprar' => 5, 'cantidad_semana_1' => 5],
    ]);

    $servicio = app(OrdenCompraService::class);
    $primera = $servicio->crearDesdePropuesta($propuesta);
    $segunda = $servicio->crearDesdePropuesta($propuesta);

    expect($segunda->id)->toBe($primera->id)
        ->and(OrdenCompra::count())->toBe(1);
});

test('recibir en dos entregas acumula y promedia el precio real', function () {
    $insumo = Insumo::factory()->create(['costo_unitario' => 10]);
    $propuesta = propuestaConInsumos([
        ['id_insumo' => $insumo->id_insumo, 'cantidad_a_comprar' => 10, 'cantidad_semana_1' => 10],
    ]);

    $orden = app(OrdenCompraService::class)->crearDesdePropuesta($propuesta);
    $item = $orden->items->first();

    expect((float) $item->cantidad_pedida)->toBe(10.0)
        ->and((float) $item->precio_estimado)->toBe(10.0);

    app(OrdenCompraService::class)->registrarRecepcion($orden, $insumo->id_insumo, 6, 10);
    $orden->refresh()->load(['items', 'movimientos']);

    expect($orden->estado)->toBe('recibida_parcial')
        ->and($orden->items->first()->cantidadRecibida($orden->movimientos))->toBe(6.0);

    app(OrdenCompraService::class)->registrarRecepcion($orden, $insumo->id_insumo, 4, 20);
    $orden = $orden->fresh(['items', 'movimientos']);

    // 6 x 10 + 4 x 20 = 140 -> promedio ponderado 14.
    expect($orden->estado)->toBe('recibida')
        ->and($orden->items->first()->cantidadRecibida($orden->movimientos))->toBe(10.0)
        ->and($orden->items->first()->precioReal($orden->movimientos))->toBe(14.0)
        ->and($orden->total_real)->toBe(140.0)
        ->and($orden->total_estimado)->toBe(100.0);
});

test('una orden cerrada no acepta mas recepciones', function () {
    $insumo = Insumo::factory()->create();
    $propuesta = propuestaConInsumos([
        ['id_insumo' => $insumo->id_insumo, 'cantidad_a_comprar' => 5],
    ]);

    $servicio = app(OrdenCompraService::class);
    $orden = $servicio->crearDesdePropuesta($propuesta);
    $servicio->cerrar($orden);

    expect($orden->fresh()->estado)->toBe('cerrada');

    expect(fn () => $servicio->registrarRecepcion($orden->fresh(), $insumo->id_insumo, 1, 10))
        ->toThrow(RuntimeException::class, 'cerrada');
});

test('un ingreso sin orden queda marcado como sin orden', function () {
    $insumo = Insumo::factory()->create();

    $resultado = \App\Services\InventarioService::registrarEntrada($insumo->id_insumo, 3, 10, ['motivo' => 'Compra urgente']);

    expect($resultado['movimiento']->id_orden_compra)->toBeNull();
});

test('recibir de mas se permite y queda como recibida', function () {
    $insumo = Insumo::factory()->create();
    $propuesta = propuestaConInsumos([
        ['id_insumo' => $insumo->id_insumo, 'cantidad_a_comprar' => 10, 'cantidad_semana_1' => 10],
    ]);

    $servicio = app(OrdenCompraService::class);
    $orden = $servicio->crearDesdePropuesta($propuesta);

    $servicio->registrarRecepcion($orden, $insumo->id_insumo, 12, 10);
    $orden = $orden->fresh(['items', 'movimientos']);

    expect($orden->estado)->toBe('recibida')
        ->and($orden->items->first()->cantidadRecibida($orden->movimientos))->toBe(12.0)
        ->and($orden->total_real)->toBe(120.0);
});

test('el bloqueo de la orden cerrada vive en el servidor', function () {
    $insumo = Insumo::factory()->create();
    $propuesta = propuestaConInsumos([
        ['id_insumo' => $insumo->id_insumo, 'cantidad_a_comprar' => 5],
    ]);

    $servicio = app(OrdenCompraService::class);
    $orden = $servicio->crearDesdePropuesta($propuesta);
    $servicio->cerrar($orden);

    // Aun llamando directo al inventario, con la orden cerrada no entra.
    expect(fn () => \App\Services\InventarioService::registrarEntrada(
        $insumo->id_insumo,
        1,
        10,
        ['id_orden_compra' => $orden->id]
    ))->toThrow(RuntimeException::class, 'cerrada');
});

test('reabrir la orden vuelve a aceptar recepciones', function () {
    $insumo = Insumo::factory()->create();
    $propuesta = propuestaConInsumos([
        ['id_insumo' => $insumo->id_insumo, 'cantidad_a_comprar' => 5],
    ]);

    $servicio = app(OrdenCompraService::class);
    $orden = $servicio->crearDesdePropuesta($propuesta);
    $servicio->cerrar($orden);
    $servicio->reabrir($orden->fresh());

    expect($orden->fresh()->estado)->not->toBe('cerrada');

    $servicio->registrarRecepcion($orden->fresh(), $insumo->id_insumo, 2, 10);

    expect($orden->fresh(['items', 'movimientos'])->estado)->toBe('recibida_parcial');
});

test('un ingreso con orden sin precio se rechaza', function () {
    $insumo = Insumo::factory()->create();
    $propuesta = propuestaConInsumos([
        ['id_insumo' => $insumo->id_insumo, 'cantidad_a_comprar' => 5],
    ]);

    $orden = app(OrdenCompraService::class)->crearDesdePropuesta($propuesta);

    expect(fn () => app(OrdenCompraService::class)->registrarRecepcion($orden, $insumo->id_insumo, 1, 0))
        ->toThrow(RuntimeException::class, 'precio');
});

test('un movimiento de ajuste no modifica la orden', function () {
    // Una recepcion mal cargada se corrige con un movimiento de ajuste: la orden
    // conserva lo declarado recibido y el ajuste queda con su propia trazabilidad.
    $insumo = Insumo::factory()->create();
    $propuesta = propuestaConInsumos([
        ['id_insumo' => $insumo->id_insumo, 'cantidad_a_comprar' => 10],
    ]);

    $servicio = app(OrdenCompraService::class);
    $orden = $servicio->crearDesdePropuesta($propuesta);
    $servicio->registrarRecepcion($orden, $insumo->id_insumo, 10, 10);

    // Ajuste de stock: salida, sin orden asociada.
    \App\Services\InventarioService::registrarSalida($insumo->id_insumo, 2, 'Ajuste de recepción', now()->toDateString());

    $orden = $orden->fresh(['items', 'movimientos']);

    expect($orden->estado)->toBe('recibida')
        ->and($orden->total_real)->toBe(100.0)
        ->and($orden->items->first()->cantidadRecibida($orden->movimientos))->toBe(10.0);
});

test('recibida exige que todos los items esten completos', function () {
    $uno = Insumo::factory()->create();
    $dos = Insumo::factory()->create();

    $propuesta = propuestaConInsumos([
        ['id_insumo' => $uno->id_insumo, 'cantidad_a_comprar' => 5],
        ['id_insumo' => $dos->id_insumo, 'cantidad_a_comprar' => 5],
    ]);

    $servicio = app(OrdenCompraService::class);
    $orden = $servicio->crearDesdePropuesta($propuesta);

    $servicio->registrarRecepcion($orden, $uno->id_insumo, 5, 10);
    expect($orden->fresh(['items', 'movimientos'])->estado)->toBe('recibida_parcial');

    $servicio->registrarRecepcion($orden, $dos->id_insumo, 5, 10);
    expect($orden->fresh(['items', 'movimientos'])->estado)->toBe('recibida');
});

test('cuando llega todo la orden se cierra sola y no acepta mas ingresos', function () {
    $insumo = Insumo::factory()->create();
    $propuesta = propuestaConInsumos([
        ['id_insumo' => $insumo->id_insumo, 'cantidad_a_comprar' => 10],
    ]);

    $servicio = app(OrdenCompraService::class);
    $orden = $servicio->crearDesdePropuesta($propuesta);

    $servicio->registrarRecepcion($orden, $insumo->id_insumo, 10, 10);
    $orden = $orden->fresh(['items', 'movimientos']);

    expect($orden->estado)->toBe('recibida')
        ->and($orden->estaCerrada())->toBeTrue()
        ->and($orden->pendiente)->toBeFalse()
        ->and($orden->fecha_cierre)->toBeNull();

    // Mercadería extra: se registra sin orden, no contra una orden completa.
    expect(fn () => $servicio->registrarRecepcion($orden, $insumo->id_insumo, 1, 10))
        ->toThrow(RuntimeException::class, 'cerrada');
});
