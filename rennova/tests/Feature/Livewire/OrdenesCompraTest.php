<?php

use App\Http\Livewire\OrdenesCompra;
use App\Models\Insumo;
use App\Models\OrdenCompra;
use App\Models\OrdenCompraItem;
use Livewire\Livewire;

function ordenConItem(): array
{
    $insumo = Insumo::factory()->create(['nombre' => 'Aceite de cadena', 'costo_unitario' => 10]);

    $orden = OrdenCompra::create([
        'origen_tipo' => 'manual',
        'fecha_envio' => now(),
    ]);
    $orden->update(['numero' => 'OC-000001']);

    OrdenCompraItem::create([
        'id_orden_compra' => $orden->id,
        'id_insumo' => $insumo->id_insumo,
        'cantidad_pedida' => 10,
        'precio_estimado' => 10,
    ]);

    return [$orden, $insumo];
}

test('usuario con permiso ve el listado de ordenes', function () {
    [$orden] = ordenConItem();

    Livewire::actingAs(usuarioConPermisos(['ver-ordenes-compra']))
        ->test(OrdenesCompra::class)
        ->assertStatus(200)
        ->assertSee('OC-000001');
});

test('sin permiso no puede registrar una recepcion', function () {
    [$orden, $insumo] = ordenConItem();

    Livewire::actingAs(usuarioConPermisos(['ver-ordenes-compra']))
        ->test(OrdenesCompra::class)
        ->call('seleccionar', $orden->id)
        ->set('cantidades.'.$insumo->id_insumo, 4)
        ->call('recibir', $insumo->id_insumo)
        ->assertForbidden();
});

test('sin gestionar no puede cerrar ni reabrir', function () {
    [$orden] = ordenConItem();

    Livewire::actingAs(usuarioConPermisos(['ver-ordenes-compra']))
        ->test(OrdenesCompra::class)
        ->call('seleccionar', $orden->id)
        ->call('cerrar')
        ->assertForbidden();

    expect($orden->fresh()->estado)->not->toBe('cerrada');
});

test('reabre una orden cerrada desde la pantalla', function () {
    [$orden] = ordenConItem();
    app(\App\Services\OrdenCompraService::class)->cerrar($orden);

    Livewire::actingAs(usuarioConPermisos(['ver-ordenes-compra', 'gestionar-ordenes-compra']))
        ->test(OrdenesCompra::class)
        ->call('seleccionar', $orden->id)
        ->call('reabrir')
        ->assertSee('Orden reabierta');

    expect($orden->fresh()->estado)->not->toBe('cerrada');
});

test('registra una recepcion desde la pantalla', function () {
    [$orden, $insumo] = ordenConItem();

    Livewire::actingAs(usuarioConPermisos(['ver-ordenes-compra', 'gestionar-ordenes-compra']))
        ->test(OrdenesCompra::class)
        ->call('seleccionar', $orden->id)
        ->assertSee('Aceite de cadena')
        ->set('cantidades.'.$insumo->id_insumo, 4)
        ->set('precios.'.$insumo->id_insumo, 12)
        ->call('recibir', $insumo->id_insumo)
        ->assertSee('Recepción registrada');

    $orden = $orden->fresh(['items', 'movimientos']);

    expect($orden->items->first()->cantidadRecibida($orden->movimientos))->toBe(4.0)
        ->and($orden->estado)->toBe('recibida_parcial');
});

test('cerrar la orden la deja cerrada', function () {
    [$orden] = ordenConItem();

    Livewire::actingAs(usuarioConPermisos(['ver-ordenes-compra', 'gestionar-ordenes-compra']))
        ->test(OrdenesCompra::class)
        ->call('seleccionar', $orden->id)
        ->call('cerrar')
        ->assertSee('Orden cerrada');

    expect($orden->fresh()->estado)->toBe('cerrada');
});

test('filtra las ordenes por estado', function () {
    [$enviada] = ordenConItem();

    $otra = OrdenCompra::create([
        'origen_tipo' => 'manual',
        'fecha_envio' => now(),
    ]);
    $otra->update(['numero' => 'OC-000002']);
    app(\App\Services\OrdenCompraService::class)->cerrar($otra);

    Livewire::actingAs(usuarioConPermisos(['ver-ordenes-compra']))
        ->test(OrdenesCompra::class)
        ->assertSee($enviada->numero)
        ->assertSee($otra->numero)
        ->set('estado', 'cerrada')
        ->assertSee($otra->numero)
        ->assertDontSee($enviada->numero)
        ->set('estado', 'enviada')
        ->assertSee($enviada->numero)
        ->assertDontSee($otra->numero);
});
